<?php

namespace App\Http\Middleware;

use App\Models\MarketplaceAppKey;
use App\Models\MarketplaceClient;
use App\Models\MarketplaceWhitelabelKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class MarketplaceClientAuth
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Handle CORS preflight requests before auth check
        if ($request->isMethod('OPTIONS')) {
            $response = response('', 200);
            $origin = $request->header('Origin');
            if ($origin) {
                $response->headers->set('Access-Control-Allow-Origin', $origin);
                $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
                $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-API-Key, X-Requested-With, X-Session-ID');
                $response->headers->set('Access-Control-Allow-Credentials', 'true');
                $response->headers->set('Access-Control-Max-Age', '86400');
            }
            return $response;
        }

        // Get API key from header
        $apiKey = $request->header('X-API-Key')
            ?? $request->header('Authorization');

        // Remove "Bearer " prefix if present
        if ($apiKey && str_starts_with($apiKey, 'Bearer ')) {
            $apiKey = substr($apiKey, 7);
        }

        if (empty($apiKey)) {
            $this->logFailedAttempt($request, 'missing_api_key');
            return response()->json([
                'success' => false,
                'message' => 'API key is required',
            ], 401);
        }

        // Mobile apps (scan / POS): restricted key, handled separately
        if (MarketplaceAppKey::isAppKey($apiKey)) {
            return $this->handleAppKey($request, $next, $apiKey);
        }

        // Whitelabel site of an organizer: restricted key, handled separately
        if (MarketplaceWhitelabelKey::isWhitelabelKey($apiKey)) {
            return $this->handleWhitelabelKey($request, $next, $apiKey);
        }

        // Find marketplace client by API key (cached for 10 minutes); after a rotation the previous key works too
        $client = Cache::remember(
            "marketplace_client_api_{$apiKey}",
            now()->addMinutes(10),
            fn () => MarketplaceClient::where('api_key', $apiKey)->first()
                ?? (self::hasPreviousKeyColumn() ? MarketplaceClient::where('previous_api_key', $apiKey)->first() : null)
        );

        $viaPreviousKey = false;
        if ($client && !hash_equals((string) $client->api_key, (string) $apiKey)) {
            if ($client->hasActivePreviousApiKey() && hash_equals((string) $client->previous_api_key, (string) $apiKey)) {
                $viaPreviousKey = true;
            } else {
                $client = null; // retired or expired previous key, or a stale cache entry
            }
        }

        if (!$client) {
            $this->logFailedAttempt($request, 'invalid_api_key');
            return response()->json([
                'success' => false,
                'message' => 'Invalid API key',
            ], 401);
        }

        if (!$client->isActive()) {
            $this->logFailedAttempt($request, 'inactive_client', $client);
            return response()->json([
                'success' => false,
                'message' => 'Marketplace client account is not active',
            ], 403);
        }

        // Validate IP restriction (if configured)
        if (!$this->validateIpRestriction($request, $client)) {
            $this->logFailedAttempt($request, 'ip_not_allowed', $client);
            return response()->json([
                'success' => false,
                'message' => 'Access denied from this IP address',
            ], 403);
        }

        // Validate domain restriction (if configured)
        if (!$this->validateDomainRestriction($request, $client)) {
            $this->logFailedAttempt($request, 'domain_not_allowed', $client);
            return response()->json([
                'success' => false,
                'message' => 'Access denied from this domain',
            ], 403);
        }

        // Attach client to request for use in controllers
        $request->attributes->set('marketplace_client', $client);

        if ($viaPreviousKey) {
            $this->notePreviousKeyUse($request, $client);
        }

        // Log successful API call
        $this->logApiCall($request, $client);

        // Update API call stats after the response, in one query. Stats only:
        // a lock timeout on this hot row must never surface as an error.
        $clientId = $client->id;
        app()->terminating(function () use ($clientId) {
            try {
                MarketplaceClient::whereKey($clientId)->toBase()->update([
                    'last_api_call_at' => now(),
                    'api_calls_count' => DB::raw('api_calls_count + 1'),
                ]);
            } catch (\Throwable $e) {
                // ignore
            }
        });

        $response = $next($request);

        // Add CORS headers for the client's allowed domains
        $this->addCorsHeaders($request, $response, $client);

        return $response;
    }

    /**
     * Authenticate a request made with an organizer's whitelabel key.
     *
     * The key resolves to its marketplace client, so controllers work as
     * usual, but only the endpoints a whitelabel site needs are let through
     * and only for the organizer's own events (MarketplaceWhitelabelKey::
     * scopeViolation). The client's IP/domain restrictions are not applied:
     * they describe the marketplace's own servers, not the organizer's.
     */
    protected function handleAppKey(Request $request, Closure $next, string $apiKey): Response
    {
        try {
            $key = MarketplaceAppKey::resolve($apiKey);
        } catch (\Throwable $e) {
            $key = null; // table not migrated yet
        }

        if (!$key) {
            $this->logFailedAttempt($request, 'invalid_api_key');
            return response()->json([
                'success' => false,
                'message' => 'Invalid API key',
            ], 401);
        }

        $client = MarketplaceClient::find($key->marketplace_client_id);
        if (!$client || !$client->isActive()) {
            $this->logFailedAttempt($request, 'inactive_client', $client);
            return response()->json([
                'success' => false,
                'message' => 'Marketplace client account is not active',
            ], 403);
        }

        if (!MarketplaceAppKey::allows($request)) {
            Log::channel('marketplace')->warning('App API key used outside its scope', [
                'client_id' => $client->id,
                'app_key_id' => $key->id,
                'ip' => $request->ip(),
                'method' => $request->method(),
                'endpoint' => $request->path(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'This API key is not allowed to access this resource',
            ], 403);
        }

        $request->attributes->set('marketplace_client', $client);
        // The POS routes always check the organizer token for app keys (EnsurePosOrderOwner).
        $request->attributes->set('marketplace_app_key_id', $key->id);

        $this->logApiCall($request, $client);

        if (!$key->last_used_at || $key->last_used_at->lt(now()->subMinutes(10))) {
            $keyId = $key->id;
            app()->terminating(function () use ($keyId) {
                try {
                    MarketplaceAppKey::whereKey($keyId)->toBase()->update(['last_used_at' => now()]);
                } catch (\Throwable $e) {
                    // stats only
                }
            });
        }

        return $next($request);
    }

    protected function handleWhitelabelKey(Request $request, Closure $next, string $apiKey): Response
    {
        $key = MarketplaceWhitelabelKey::resolve($apiKey);

        if (!$key) {
            $this->logFailedAttempt($request, 'invalid_api_key');
            return response()->json([
                'success' => false,
                'message' => 'Invalid API key',
            ], 401);
        }

        $client = MarketplaceClient::find($key->marketplace_client_id);
        $organizer = $key->organizer;

        if (!$client || !$client->isActive() || !$organizer || $organizer->status !== 'active'
            || !($organizer->settings['widget_enabled'] ?? false)) {
            $this->logFailedAttempt($request, 'inactive_client', $client);
            return response()->json([
                'success' => false,
                'message' => 'Whitelabel access is not active',
            ], 403);
        }

        $violation = $key->scopeViolation($request);
        if ($violation !== null) {
            // An unknown event is just a dead link / bot hit, not an access attempt
            Log::log($violation === 'event_not_found' ? 'info' : 'warning', 'Whitelabel API key used outside its scope', [
                'reason' => $violation,
                'organizer_id' => $organizer->id,
                'client_id' => $client->id,
                'ip' => $request->ip(),
                'method' => $request->method(),
                'endpoint' => $request->path(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'This API key is not allowed to access this resource',
            ], 403);
        }

        $request->attributes->set('marketplace_client', $client);
        $request->attributes->set('whitelabel_organizer_id', $organizer->id);

        $this->logApiCall($request, $client);

        if (!$key->last_used_at || $key->last_used_at->lt(now()->subHour())) {
            $key->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $next($request);
    }

    /**
     * Validate IP address restriction.
     */
    protected function validateIpRestriction(Request $request, MarketplaceClient $client): bool
    {
        $allowedIps = $client->settings['allowed_ips'] ?? null;

        // If no IP restriction is set, allow all
        if (empty($allowedIps)) {
            return true;
        }

        // Filter out null/empty values
        $allowedIps = array_filter($allowedIps, fn($ip) => !empty($ip));
        if (empty($allowedIps)) {
            return true;
        }

        $clientIp = $request->ip();

        foreach ($allowedIps as $allowedIp) {
            // Support CIDR notation (e.g., 192.168.1.0/24)
            if (str_contains($allowedIp, '/')) {
                if ($this->ipInCidr($clientIp, $allowedIp)) {
                    return true;
                }
            } elseif ($clientIp === $allowedIp) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate domain/origin restriction.
     */
    protected function validateDomainRestriction(Request $request, MarketplaceClient $client): bool
    {
        $allowedDomains = $client->settings['allowed_domains'] ?? null;

        // If no domain restriction is set, allow all
        if (empty($allowedDomains)) {
            return true;
        }

        // Filter out null/empty values
        $allowedDomains = array_filter($allowedDomains, fn($domain) => !empty($domain));
        if (empty($allowedDomains)) {
            return true;
        }

        $origin = $request->header('Origin');
        $referer = $request->header('Referer');

        // For server-to-server requests (no Origin header), allow if IP is validated
        if (empty($origin) && empty($referer)) {
            return true;
        }

        // Extract domain from Origin or Referer
        $requestDomain = $origin ? parse_url($origin, PHP_URL_HOST) : null;
        if (!$requestDomain && $referer) {
            $requestDomain = parse_url($referer, PHP_URL_HOST);
        }

        if (!$requestDomain) {
            return true; // No domain info, allow (server-to-server)
        }

        foreach ($allowedDomains as $allowedDomain) {
            // Support wildcard subdomains (e.g., *.ambilet.ro)
            if (str_starts_with($allowedDomain, '*.')) {
                $baseDomain = substr($allowedDomain, 2);
                if ($requestDomain === $baseDomain || str_ends_with($requestDomain, '.' . $baseDomain)) {
                    return true;
                }
            } elseif ($requestDomain === $allowedDomain) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if an IP is within a CIDR range.
     */
    protected function ipInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $ip = ip2long($ip);
        $subnet = ip2long($subnet);
        $mask = -1 << (32 - (int) $bits);
        $subnet &= $mask;

        return ($ip & $mask) === $subnet;
    }

    /**
     * Add CORS headers to the response.
     */
    protected function addCorsHeaders(Request $request, Response $response, MarketplaceClient $client): void
    {
        $origin = $request->header('Origin');

        if (!$origin) {
            return;
        }

        $allowedDomains = $client->settings['allowed_domains'] ?? null;

        // If domain restriction is configured, validate origin
        if (!empty($allowedDomains)) {
            $originHost = parse_url($origin, PHP_URL_HOST);
            $isAllowed = false;

            foreach ($allowedDomains as $allowedDomain) {
                if (str_starts_with($allowedDomain, '*.')) {
                    $baseDomain = substr($allowedDomain, 2);
                    if ($originHost === $baseDomain || str_ends_with($originHost, '.' . $baseDomain)) {
                        $isAllowed = true;
                        break;
                    }
                } elseif ($originHost === $allowedDomain) {
                    $isAllowed = true;
                    break;
                }
            }

            if (!$isAllowed) {
                return; // Don't add CORS headers for non-allowed origins
            }
        }

        $response->headers->set('Access-Control-Allow-Origin', $origin);
        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-API-Key, X-Requested-With, X-Session-ID');
        $response->headers->set('Access-Control-Allow-Credentials', 'true');
        $response->headers->set('Access-Control-Max-Age', '86400');
    }

    /**
     * Log a failed authentication attempt.
     *
     * Reasons fall into two buckets:
     *  - benign (missing/invalid API key): typically scanners or
     *    misconfigured clients — log at INFO so they don't pollute
     *    /admin/system-errors. Still recorded in the marketplace log.
     *  - anomalous (inactive_client, ip_not_allowed): someone with a real
     *    key using it from a disallowed context — log at WARNING so they
     *    surface in the system errors dashboard.
     */
    protected function logFailedAttempt(Request $request, string $reason, ?MarketplaceClient $client = null): void
    {
        $payload = [
            'reason' => $reason,
            'ip' => $request->ip(),
            'origin' => $request->header('Origin'),
            'referer' => $request->header('Referer'),
            'user_agent' => $request->userAgent(),
            'endpoint' => $request->path(),
            'client_id' => $client?->id,
            'client_name' => $client?->name,
        ];

        $isAnomalous = in_array($reason, ['inactive_client', 'ip_not_allowed'], true);
        if ($isAnomalous) {
            Log::warning('Marketplace API authentication failed', $payload);
        } else {
            Log::channel('marketplace')->info('Marketplace API authentication failed', $payload);
        }
    }

    /**
     * Log a successful API call.
     */
    private static ?bool $previousKeyColumn = null;

    /** The rotation columns exist (migration ran); never breaks the API if not. */
    private static function hasPreviousKeyColumn(): bool
    {
        if (self::$previousKeyColumn !== null) {
            return self::$previousKeyColumn;
        }
        try {
            if (Cache::get('mpc_previous_api_key_column')) {
                return self::$previousKeyColumn = true;
            }
            $has = \Illuminate\Support\Facades\Schema::hasColumn('marketplace_clients', 'previous_api_key');
            if ($has) {
                Cache::forever('mpc_previous_api_key_column', true);
            }

            return self::$previousKeyColumn = $has;
        } catch (\Throwable $e) {
            return self::$previousKeyColumn = false;
        }
    }

    /**
     * Old key still in use (site or app not updated yet): last use on the client, at most every 10 minutes,
     * and one log line per day per client with where it came from.
     */
    protected function notePreviousKeyUse(Request $request, MarketplaceClient $client): void
    {
        $clientId = $client->id;
        if (Cache::add("mpc_prev_key_used_{$clientId}", 1, now()->addMinutes(10))) {
            app()->terminating(function () use ($clientId) {
                try {
                    MarketplaceClient::whereKey($clientId)->toBase()->update(['previous_api_key_last_used_at' => now()]);
                } catch (\Throwable $e) {
                    // stats only
                }
            });
        }
        if (Cache::add("mpc_prev_key_logged_{$clientId}_" . now()->format('Ymd'), 1, now()->endOfDay())) {
            Log::channel('marketplace')->notice('Previous API key used', [
                'client_id' => $clientId,
                'client_name' => $client->name,
                'ip' => $request->ip(),
                'origin' => $request->header('Origin'),
                'user_agent' => $request->userAgent(),
                'endpoint' => $request->path(),
            ]);
        }
    }

    protected function logApiCall(Request $request, MarketplaceClient $client): void
    {
        // One line per API request was ~1.5 million lines (~270 MB) a day in marketplace.log, read by nothing.
        // Switch on with MARKETPLACE_LOG_API_CALLS=true when debugging a client.
        if (! config('logging.marketplace_api_calls')) {
            return;
        }

        Log::channel('marketplace')->info('Marketplace API call', [
            'client_id' => $client->id,
            'client_name' => $client->name,
            'ip' => $request->ip(),
            'endpoint' => $request->path(),
            'method' => $request->method(),
        ]);
    }
}
