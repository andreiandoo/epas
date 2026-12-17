<?php
/**
 * API Helper Functions
 * Provides functions to interact with the EPAS Core API
 */

// Prevent direct access
if (!defined('API_BASE_URL') || !defined('API_KEY')) {
    die('Configuration not loaded');
}

/**
 * Make a GET request to the API
 *
 * @param string $endpoint The API endpoint (e.g., '/kb/categories')
 * @param array $params Optional query parameters
 * @return array Response data with 'success' and 'data' keys
 */
function api_get(string $endpoint, array $params = []): array
{
    $url = API_BASE_URL . $endpoint;

    if (!empty($params)) {
        $url .= '?' . http_build_query($params);
    }

    return api_request('GET', $url);
}

/**
 * Make a POST request to the API
 *
 * @param string $endpoint The API endpoint
 * @param array $data The data to send
 * @return array Response data with 'success' and 'data' keys
 */
function api_post(string $endpoint, array $data = []): array
{
    $url = API_BASE_URL . $endpoint;
    return api_request('POST', $url, $data);
}

/**
 * Remember that core could not answer during this render (connection error, unreadable body, rate limit, 5xx,
 * rejected key). A 404 from core is a real "not found" and is not recorded. 404.php reads the flag and answers
 * 503 instead of 404, so a transient upstream failure never tells search engines that a real page is gone.
 */
function api_note_failure(int $httpCode, string $url = ''): void
{
    if ($httpCode === 404 || $httpCode === 410 || $httpCode === 422) {
        return;
    }
    $GLOBALS['v2_api_failed'] = true;
    // what failed, for the X-Upstream header 404.php sends with its 503 (path only: the query may carry search text)
    $GLOBALS['v2_api_failed_what'] = $httpCode . ' ' . (string) parse_url($url, PHP_URL_PATH);
}

/**
 * Circuit breaker. When core cannot be reached at all (timeout, DNS, refused), GET requests stop trying for a short
 * while and fail at once. Otherwise every visitor and crawler waits on its own timeout, the FPM pool fills up and the
 * whole site goes down with core (as on 2026-12-05).
 */
const API_BREAKER_SECONDS = 20;

function api_breaker_file(): string
{
    return sys_get_temp_dir() . '/viaqui_cache/core_down.flag';
}

function api_breaker_open(): bool
{
    $f = api_breaker_file();
    return is_file($f) && (int) @filemtime($f) > time() - API_BREAKER_SECONDS;
}

/**
 * User-Agent for calls to core, so core's access log tells page renders apart from the proxy, and crawler visits
 * (which miss every cache on a site this size) from people.
 */
function api_user_agent(): string
{
    $visitor = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $isBot = $visitor !== '' && preg_match('/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|semrush|ahrefs|mj12|petal|bytespider|gptbot|claude|perplexity|amazonbot|applebot|yandex|baidu/i', $visitor);
    return 'viaqui.com Pages/1.0' . (PHP_SAPI === 'cli' ? ' (cli)' : ($isBot ? ' (bot)' : ''));
}

/**
 * Only "core cannot be reached" opens the breaker: DNS failure, connection refused, or a timeout before the
 * connection was made. A read that was merely slow fails on its own and leaves the rest of the site alone.
 */
function api_is_unreachable($ch): bool
{
    $errno = curl_errno($ch);
    if ($errno === CURLE_COULDNT_RESOLVE_HOST || $errno === CURLE_COULDNT_CONNECT) {
        return true;
    }
    return $errno === CURLE_OPERATION_TIMEDOUT && (float) curl_getinfo($ch, CURLINFO_CONNECT_TIME) == 0.0;
}

function api_breaker_trip(): void
{
    $dir = dirname(api_breaker_file());
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @touch(api_breaker_file());
}

/**
 * Make an API request using cURL
 *
 * @param string $method HTTP method (GET, POST, etc.)
 * @param string $url Full URL to request
 * @param array|null $data Optional data for POST requests
 * @return array Response data
 */
function api_request(string $method, string $url, ?array $data = null): array
{
    // Writes (cart, checkout, account) always try; reads give up at once while core is known to be unreachable.
    if ($method === 'GET' && api_breaker_open()) {
        api_note_failure(0, $url);
        return [
            'success' => false,
            'error' => 'Connection error',
            'data' => [],
        ];
    }

    $ch = curl_init();

    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
        'X-API-Key: ' . API_KEY,
    ];

    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        // core is on the same machine (127.0.0.1 via /etc/hosts): a read that is not back in 5 s means core is
        // overloaded, and waiting longer only keeps this FPM worker busy. Writes keep the longer budget.
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => $method === 'GET' ? 5 : 10,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => api_user_agent(),
    ]);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($data !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
    }

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    $unreachable = $error && api_is_unreachable($ch);
    curl_close($ch);

    // Handle cURL errors
    if ($error) {
        error_log("API Request Error: {$error} for URL: {$url}");
        if ($unreachable) {
            api_breaker_trip();
        }
        api_note_failure(0, $url);
        return [
            'success' => false,
            'error' => 'Connection error',
            'data' => [],
        ];
    }

    // Parse response
    $decoded = json_decode($response, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log("API Response Parse Error: " . json_last_error_msg() . " for URL: {$url}");
        api_note_failure((int) $httpCode >= 400 ? (int) $httpCode : 0, $url);
        return [
            'success' => false,
            'error' => 'Invalid response',
            'data' => [],
        ];
    }

    // Check for API errors
    if ($httpCode >= 400) {
        error_log("API Error ({$httpCode}): " . ($decoded['message'] ?? 'Unknown error') . " for URL: {$url}");
        api_note_failure((int) $httpCode, $url);
        return [
            'success' => false,
            'error' => $decoded['message'] ?? 'API error',
            'data' => [],
        ];
    }

    $result = [
        'success' => true,
        'data' => $decoded['data'] ?? $decoded,
    ];

    // Preserve pagination meta if present
    if (isset($decoded['meta'])) {
        $result['meta'] = $decoded['meta'];
    }

    return $result;
}

/**
 * Cache wrapper for API requests
 * Uses file-based caching with stale-while-revalidate strategy.
 * When cache expires, serves stale data immediately and refreshes in background.
 *
 * @param string $key Cache key
 * @param callable $callback Function to call if cache miss
 * @param int $ttl Cache TTL in seconds (default: 5 minutes)
 * @return mixed Cached or fresh data
 */
function api_cached(string $key, callable $callback, int $ttl = 300)
{
    // Same key twice in one render: answer from memory. This also stops a failed fetch (which is not written to disk)
    // from being tried again by the next include on the same page.
    static $memo = [];
    if (array_key_exists($key, $memo)) {
        return $memo[$key];
    }
    return $memo[$key] = api_cached_load($key, $callback, $ttl);
}

function api_cached_load(string $key, callable $callback, int $ttl)
{
    $cacheDir = sys_get_temp_dir() . '/viaqui_cache';
    $cacheFile = $cacheDir . '/' . md5($key) . '.json';

    // Create cache directory if needed
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }

    // Allow ?preview=1 / ?nocache=1 to bypass the API data cache and force a
    // fresh fetch (the fresh payload then overwrites the cache file below),
    // mirroring how page-cache.php and nav-cache.php treat these flags.
    // Without this, the file cache here keeps serving a stale payload (e.g. a
    // categories response from before the `image` field was added) for the
    // full TTL + stale window, so ?preview=1 appears to "not work".
    $bypassCache = !empty($_GET['preview']) || !empty($_GET['nocache']);

    // Check cache
    $old = null; // an expired copy, kept as a fallback
    if (!$bypassCache && file_exists($cacheFile)) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if ($cached && isset($cached['expires']) && isset($cached['data'])) {
            if ($cached['expires'] > time()) {
                // Fresh cache — return immediately
                return $cached['data'];
            }
            // Stale cache — serve stale data immediately, let next request refresh
            // Allow stale data up to 5x the TTL (e.g., 30min TTL → stale OK for 2.5h)
            // Note: register_shutdown_function blocks response on LiteSpeed/LSAPI,
            // so we don't do background refresh — just serve stale and let it expire.
            $staleLimit = $cached['expires'] + ($ttl * 4);
            if (time() < $staleLimit) {
                return $cached['data'];
            }
            $old = $cached['data'];
        }
    }

    // An expired copy is refreshed by one request at a time; the others keep serving it meanwhile.
    $lock = null;
    if ($old !== null) {
        $lock = @fopen($cacheFile . '.lock', 'c');
        if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return $old;
        }
    }

    // No cache or stale limit exceeded — fetch fresh (blocking)
    $failedBefore = !empty($GLOBALS['v2_api_failed']);
    $data = $callback();
    // Core unreachable or erroring (not a 404) while we still hold an older copy: show that instead of an error.
    if ($old !== null && !$failedBefore && !empty($GLOBALS['v2_api_failed'])) {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $GLOBALS['v2_api_failed'] = false;
        return $old;
    }

    // Skip caching failed API responses. Otherwise a transient upstream
    // error — or, more importantly, fetching an event while it's still a
    // draft — plants a "not found" payload in the cache for the full TTL,
    // leaving the public URL blank until the cache expires or is manually
    // invalidated (e.g. via ?preview=1).
    $shouldCache = true;
    if (is_array($data) && array_key_exists('success', $data) && $data['success'] === false) {
        $shouldCache = false;
    }

    if ($shouldCache) {
        $cacheData = [
            'expires' => time() + $ttl,
            'data' => $data,
        ];
        @file_put_contents($cacheFile, json_encode($cacheData));
    }
    if ($lock) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }

    return $data;
}

/**
 * Parallel variant of api_cached() — runs several independent GET requests
 * CONCURRENTLY via curl_multi instead of one-after-another. Cache semantics are
 * identical to api_cached() (fresh / stale-while-revalidate / skip-failed), but
 * only the cache MISSES are fetched, and those misses share a single wall-clock
 * round-trip instead of summing. Used by the city page, which needs both
 * /events and /activities (two independent upstream calls) on the same render.
 *
 * @param array $jobs  Map of resultKey => [
 *                        'key'      => string  (cache key),
 *                        'endpoint' => string  (e.g. '/events'),
 *                        'params'   => array   (query params),
 *                        'ttl'      => int      (seconds, default 300),
 *                      ]
 * @return array Map of resultKey => api_get-shaped result (['success','data',('meta')]).
 */
function api_cached_many(array $jobs): array
{
    $cacheDir = sys_get_temp_dir() . '/viaqui_cache';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $bypassCache = !empty($_GET['preview']) || !empty($_GET['nocache']);

    $results = [];
    $misses  = []; // resultKey => job
    $old     = []; // resultKey => expired copy, the fallback when core does not answer
    $locks   = []; // resultKey => lock handle while this request refreshes that key

    // 1) Serve everything we can from disk (fresh or stale-within-limit).
    foreach ($jobs as $rk => $job) {
        $ttl       = (int) ($job['ttl'] ?? 300);
        $cacheFile = $cacheDir . '/' . md5($job['key']) . '.json';
        if (!$bypassCache && file_exists($cacheFile)) {
            $cached = json_decode(file_get_contents($cacheFile), true);
            if ($cached && isset($cached['expires'], $cached['data'])) {
                $staleLimit = $cached['expires'] + ($ttl * 4);
                if ($cached['expires'] > time() || time() < $staleLimit) {
                    $results[$rk] = $cached['data'];
                    continue;
                }
                $old[$rk] = $cached['data'];
                // someone else is already refreshing it: keep the old copy
                $lock = @fopen($cacheFile . '.lock', 'c');
                if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
                    fclose($lock);
                    $results[$rk] = $old[$rk];
                    continue;
                }
                if ($lock) {
                    $locks[$rk] = $lock;
                }
            }
        }
        $misses[$rk] = $job;
    }

    $release = function () use (&$locks): void {
        foreach ($locks ?? [] as $l) {
            flock($l, LOCK_UN);
            fclose($l);
        }
        $locks = [];
    };

    if (empty($misses)) {
        return $results;
    }

    // Core known to be unreachable: answer from the old copies (or fail) without waiting on the network.
    if (api_breaker_open()) {
        foreach ($misses as $rk => $job) {
            if (isset($old[$rk])) {
                $results[$rk] = $old[$rk];
            } else {
                api_note_failure(0, API_BASE_URL . $job['endpoint']);
                $results[$rk] = ['success' => false, 'error' => 'Connection error', 'data' => []];
            }
        }
        $release();
        return $results;
    }

    // 2) Fetch all misses concurrently.
    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
        'X-API-Key: ' . API_KEY,
    ];
    $mh = curl_multi_init();
    $handles = [];
    foreach ($misses as $rk => $job) {
        $url = API_BASE_URL . $job['endpoint'];
        if (!empty($job['params'])) {
            $url .= '?' . http_build_query($job['params']);
        }
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => api_user_agent(),
        ]);
        $handles[$rk] = $ch;
        curl_multi_add_handle($mh, $ch);
    }

    // Drive the multi handle to completion.
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running) {
            curl_multi_select($mh, 1.0);
        }
    } while ($running && $status === CURLM_OK);

    // 3) Parse + cache each response (mirrors api_request()/api_cached()).
    foreach ($handles as $rk => $ch) {
        $job      = $misses[$rk];
        $ttl      = (int) ($job['ttl'] ?? 300);
        $response = curl_multi_getcontent($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        // curl_errno() is not set for a multi handle; no connect time at all means core was never reached
        $unreachable = (float) curl_getinfo($ch, CURLINFO_CONNECT_TIME) == 0.0;
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);

        // curl_error() is often empty for a multi handle; HTTP code 0 means nothing came back at all
        if ($error || (int) $httpCode === 0) {
            error_log("API Multi Error: " . ($error ?: 'no response') . " for {$job['endpoint']}");
            if ($unreachable) {
                api_breaker_trip();
            }
            if (isset($old[$rk])) {
                $results[$rk] = $old[$rk];
                continue;
            }
            api_note_failure(0, API_BASE_URL . $job['endpoint']);
            $results[$rk] = ['success' => false, 'error' => 'Connection error', 'data' => []];
            continue;
        }
        $decoded = json_decode((string) $response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            if (isset($old[$rk])) {
                $results[$rk] = $old[$rk];
                continue;
            }
            api_note_failure((int) $httpCode >= 400 ? (int) $httpCode : 0, API_BASE_URL . $job['endpoint']);
            $results[$rk] = ['success' => false, 'error' => 'Invalid response', 'data' => []];
            continue;
        }
        if ($httpCode >= 400) {
            if (isset($old[$rk]) && !in_array((int) $httpCode, [404, 410, 422], true)) {
                $results[$rk] = $old[$rk];
                continue;
            }
            api_note_failure((int) $httpCode, API_BASE_URL . $job['endpoint']);
            $results[$rk] = ['success' => false, 'error' => $decoded['message'] ?? 'API error', 'data' => []];
            continue;
        }

        $result = ['success' => true, 'data' => $decoded['data'] ?? $decoded];
        if (isset($decoded['meta'])) {
            $result['meta'] = $decoded['meta'];
        }
        $results[$rk] = $result;

        // Cache only successful payloads (same rule as api_cached()).
        $cacheFile = $cacheDir . '/' . md5($job['key']) . '.json';
        @file_put_contents($cacheFile, json_encode(['expires' => time() + $ttl, 'data' => $result]));
    }

    curl_multi_close($mh);
    $release();

    return $results;
}

/**
 * Get KB categories with caching
 *
 * @return array Categories array
 */
function get_kb_categories(): array
{
    return api_cached('kb_categories', function () {
        $response = api_get('/kb/categories');
        return $response['data']['categories'] ?? [];
    }, 300); // 5 minute cache
}

/**
 * Get KB category by slug with its articles
 *
 * @param string $slug Category slug
 * @return array|null Category data with articles or null if not found
 */
function get_kb_category(string $slug): ?array
{
    $response = api_get('/kb/categories/' . urlencode($slug));
    return $response['success'] ? $response['data'] : null;
}

/**
 * Get KB article by slug
 *
 * @param string $slug Article slug
 * @return array|null Article data or null if not found
 */
function get_kb_article(string $slug): ?array
{
    $response = api_get('/kb/articles/' . urlencode($slug));
    return $response['success'] ? ($response['data']['article'] ?? null) : null;
}

/**
 * Search KB articles
 *
 * @param string $query Search query
 * @param int $limit Maximum results
 * @return array Search results
 */
function search_kb_articles(string $query, int $limit = 10): array
{
    $response = api_get('/kb/articles/search', [
        'q' => $query,
        'limit' => $limit,
    ]);
    return $response['data']['results'] ?? [];
}

/**
 * Get popular KB articles
 *
 * @param int $limit Maximum results
 * @return array Popular articles
 */
function get_popular_articles(int $limit = 7): array
{
    return api_cached('kb_popular_' . $limit, function () use ($limit) {
        $response = api_get('/kb/articles/popular', ['limit' => $limit]);
        return $response['data']['articles'] ?? [];
    }, 300);
}

/**
 * Get featured KB articles
 *
 * @param int $limit Maximum results
 * @return array Featured articles
 */
function get_featured_articles(int $limit = 5): array
{
    return api_cached('kb_featured_' . $limit, function () use ($limit) {
        $response = api_get('/kb/articles/featured', ['limit' => $limit]);
        return $response['data']['articles'] ?? [];
    }, 300);
}

/**
 * Record article view
 *
 * @param int $articleId Article ID
 * @return bool Success status
 */
function record_article_view(int $articleId): bool
{
    $response = api_post('/kb/articles/' . $articleId . '/view');
    return $response['success'];
}

/**
 * Submit article helpfulness vote
 *
 * @param int $articleId Article ID
 * @param bool $helpful Whether the article was helpful
 * @return bool Success status
 */
function vote_article_helpful(int $articleId, bool $helpful): bool
{
    $response = api_post('/kb/articles/' . $articleId . '/vote', [
        'helpful' => $helpful,
    ]);
    return $response['success'];
}

/**
 * Get marketplace configuration including contact info
 *
 * @return array Marketplace config with contact info
 */
function get_marketplace_config(): array
{
    return api_cached('marketplace_config', function () {
        $response = api_get('/config');
        return $response['data'] ?? [];
    }, 300); // 5 minute cache
}

/**
 * Get marketplace contact info
 *
 * @return array Contact info (email, phone, operating_hours)
 */
function get_contact_info(): array
{
    $config = get_marketplace_config();
    return $config['contact'] ?? [
        'email' => null,
        'phone' => null,
        'operating_hours' => null,
    ];
}
