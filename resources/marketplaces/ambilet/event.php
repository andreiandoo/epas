<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/api.php';

$eventSlug = $_GET['slug'] ?? '';
$isPreview = !empty($_GET['preview']);

// Quick redirect check BEFORE page cache — use short-TTL API cache
// so redirect_url changes propagate within 5 minutes
if ($eventSlug && !$isPreview) {
    $redirectCheck = api_cached('event_redirect_' . $eventSlug, function () use ($eventSlug) {
        return api_get('/events/' . urlencode($eventSlug));
    }, 300); // 5 min cache for redirect check
    $redirectUrl = $redirectCheck['data']['event']['redirect_url'] ?? null;
    if ($redirectUrl) {
        // Invalidate page cache so future requests also redirect
        $pageCacheDir = __DIR__ . '/includes/cache/pages';
        $pageCacheKey = md5($_SERVER['REQUEST_URI'] ?? '/');
        @unlink($pageCacheDir . '/' . $pageCacheKey . '.html');

        // Propagate query string (fbclid, gclid, utm_*, etc.) so ad-click
        // attribution survives this redirect. PHP's header() does NOT do
        // this by default — anything after the original URL's `?` would
        // otherwise be lost on Location.
        $incomingQuery = $_SERVER['QUERY_STRING'] ?? '';
        if ($incomingQuery !== '') {
            // Strip the rewriter's own `slug=…` param so it doesn't get
            // duplicated onto the destination URL.
            parse_str($incomingQuery, $incomingParams);
            unset($incomingParams['slug']);
            $forwardQuery = http_build_query($incomingParams);
            if ($forwardQuery !== '') {
                $sep = (strpos($redirectUrl, '?') === false) ? '?' : '&';
                $redirectUrl .= $sep . $forwardQuery;
            }
        }

        header('Location: ' . $redirectUrl, true, 302);
        exit;
    }
}

// Full-page HTML cache: serves cached HTML on hit (zero API calls)
$pageCacheTTL = 300; // 5 minutes
require_once __DIR__ . '/includes/page-cache.php';

$pageTitle = 'Eveniment';
$pageDescription = 'Detalii eveniment si cumparare bilete';
$bodyClass = 'bg-surface';

// Preview mode: prevent browser from caching the page itself
// AND invalidate all server caches so the next public visit gets fresh data
if ($isPreview) {
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    if ($eventSlug) {
        // 1. Invalidate full-page HTML cache for the public URL. page-cache.php
        //    keys files by path + query params, so a plain md5 of the URI never
        //    matched; drop every cached page that references the slug instead
        //    (same approach as api/cache-bust.php).
        $pageCacheDir = __DIR__ . '/includes/cache/pages';
        if (preg_match('/^[a-z0-9-]+$/i', $eventSlug) && is_dir($pageCacheDir)) {
            foreach (glob($pageCacheDir . '/*.html') ?: [] as $cachedPage) {
                $head = @file_get_contents($cachedPage, false, null, 0, 16384);
                if ($head !== false && stripos($head, $eventSlug) !== false) {
                    @unlink($cachedPage);
                }
            }
        }

        // 2. Invalidate application-level api_cached() entries
        $appCacheDir = sys_get_temp_dir() . '/ambilet_cache';
        @unlink($appCacheDir . '/' . md5('event_preload_' . $eventSlug) . '.json');
        @unlink($appCacheDir . '/' . md5('event_redirect_' . $eventSlug) . '.json');
        foreach ($availableLocalesEv ?? ['ro', 'en', 'hu'] as $loc) {
            @unlink($appCacheDir . '/' . md5('event_preload_' . $eventSlug . '_' . $loc) . '.json');
        }

        // 3. Invalidate proxy API cache for single event endpoint
        $apiCacheDir = __DIR__ . '/cache/api';
        if (is_dir($apiCacheDir)) {
            $apiCacheKey = 'event_' . md5(serialize([]));
            @unlink($apiCacheDir . '/' . $apiCacheKey . '.json');
        }
    }
}

// B7: detectare locale pentru paginile leisure_venue (cookie scoped + URL).
// Pentru evenimente non-leisure, cookie-ul `ambilet_locale_leisure` nu exista,
// deci $eventLocale ramane null si api_get nu trimite ?lang= → EventsController
// foloseste $client->language (comportament identic cu inainte).
$eventLocale = null;
$availableLocalesEv = ['ro', 'en', 'hu'];
if (!empty($_GET['lang']) && in_array($_GET['lang'], $availableLocalesEv, true)) {
    $eventLocale = $_GET['lang'];
} elseif (!empty($_COOKIE['ambilet_locale_leisure']) && in_array($_COOKIE['ambilet_locale_leisure'], $availableLocalesEv, true)) {
    $eventLocale = $_COOKIE['ambilet_locale_leisure'];
}

// Server-side: fetch event data for LCP image preload and SEO meta
$eventPreload = null;
if ($eventSlug) {
    $langSuffix = $eventLocale ? ('&lang=' . urlencode($eventLocale)) : '';
    if ($isPreview) {
        $eventPreload = api_get('/events/' . urlencode($eventSlug) . '?preview=1' . $langSuffix);
    } else {
        // Cache key include locale ca sa nu mixam translations intre vizitatori.
        $cacheKey = 'event_preload_' . $eventSlug . ($eventLocale ? '_' . $eventLocale : '');
        $eventPreload = api_cached($cacheKey, function () use ($eventSlug, $eventLocale) {
            $query = $eventLocale ? ('?lang=' . urlencode($eventLocale)) : '';
            return api_get('/events/' . urlencode($eventSlug) . $query);
        }, 1800); // 30min cache
    }
    $ev = $eventPreload['data']['event'] ?? null;
    if ($ev) {
        $pageTitle = $ev['name'] ?? $ev['title'] ?? $pageTitle;
        $pageDescription = !empty($ev['short_description']) ? mb_substr(strip_tags($ev['short_description']), 0, 160) : $pageDescription;
    }
}

// Leisure venue: delegate to custom template
$displayTemplate = $ev['display_template'] ?? 'standard';
if ($displayTemplate === 'leisure_venue') {
    include __DIR__ . '/leisure-venue.php';
    return;
}

// Build LCP image URLs for preload (hero for desktop, poster for mobile)
$lcpHeroUrl = '';
$lcpPosterUrl = '';
if (!empty($ev)) {
    $heroRaw = $ev['hero_image_url'] ?? $ev['cover_image_url'] ?? $ev['image_url'] ?? $ev['image'] ?? '';
    $posterRaw = $ev['poster_url'] ?? $ev['poster_image_url'] ?? '';
    if ($heroRaw) {
        $lcpHeroUrl = (str_starts_with($heroRaw, 'http') ? '' : STORAGE_URL . '/') . $heroRaw;
    }
    if ($posterRaw) {
        $lcpPosterUrl = (str_starts_with($posterRaw, 'http') ? '' : STORAGE_URL . '/') . $posterRaw;
    }
}
// Fallback: if only one exists, use it for both
$lcpImageUrl = $lcpHeroUrl ?: $lcpPosterUrl;
if (!$lcpPosterUrl) $lcpPosterUrl = $lcpHeroUrl;
if (!$lcpHeroUrl) $lcpHeroUrl = $lcpPosterUrl;
// Eveniment fără nicio poză: cortina AmBilet
if (!empty($ev) && !$lcpHeroUrl) {
    $lcpHeroUrl = $lcpImageUrl = '/assets/images/default-event.jpg';
    $lcpPosterUrl = '/assets/images/default-event-poster.jpg';
}

// Extra head tags: responsive preload (poster on mobile, hero on desktop)
$extraHead = '';
if ($lcpPosterUrl && $lcpHeroUrl && $lcpPosterUrl !== $lcpHeroUrl) {
    $extraHead = '<link rel="preload" as="image" href="' . htmlspecialchars($lcpPosterUrl) . '" media="(max-width: 767px)" fetchpriority="high">'
        . "\n    " . '<link rel="preload" as="image" href="' . htmlspecialchars($lcpHeroUrl) . '" media="(min-width: 768px)" fetchpriority="high">';
} elseif ($lcpImageUrl) {
    $extraHead = '<link rel="preload" as="image" href="' . htmlspecialchars($lcpImageUrl) . '" fetchpriority="high">';
}

// Inject server-fetched data so JS can render immediately (no API roundtrip).
// Strip null / false / empty-array values recursively before serialising —
// the JS in event-single.js already falls back to null/[]/false on missing
// keys (e.g. `apiData.tour_events || []`), so dropping them shrinks the
// inline payload by ~30% and stops leaking internal flags as side effect.
if (!empty($eventPreload['data'])) {
    // Strip nulls, empty strings and empty arrays to shrink the inline
    // payload. We deliberately KEEP `false` because it's a meaningful
    // flag value — e.g. metadata.auto_show_row_labels=false controls
    // whether the seat-map renders the row labels at all. Stripping it
    // made the JS see `undefined` and fall back to "show", which broke
    // the per-section opt-out toggle.
    $stripEmpty = function ($v) use (&$stripEmpty) {
        if (is_array($v)) {
            $cleaned = [];
            foreach ($v as $k => $vv) {
                $vv = $stripEmpty($vv);
                if ($vv === null || $vv === '' || (is_array($vv) && $vv === [])) {
                    continue;
                }
                $cleaned[$k] = $vv;
            }
            return $cleaned;
        }
        return $v;
    };
    $preloadCompact = $stripEmpty($eventPreload['data']);
    $headExtra = '<script>window.__EVENT_PRELOAD__=' . json_encode($preloadCompact, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';</script>';
}

// If the event couldn't be loaded (e.g. still a draft at the time of this
// request), skip writing the HTML to the page cache. Otherwise the shell
// for a "not found" state would stick around for the full 5-min TTL and
// keep showing a blank screen even after the event goes live.
if (empty($ev) || (isset($ev['is_published']) && $ev['is_published'] === false)) {
    $GLOBALS['skipPageCache'] = true;
}

// Check if event is password protected
$isPasswordProtected = !empty($ev['is_password_protected']);

// Venue info for redirect modal
$venue = $eventPreload['data']['venue'] ?? null;
$venueName = $venue['name'] ?? '';
if (is_array($venueName)) $venueName = $venueName['ro'] ?? $venueName['en'] ?? reset($venueName) ?: '';
$venueCity = $venue['city'] ?? '';
$eventDate = '';
if (!empty($ev['event_date'])) {
    $eventDate = date('d.m.Y', strtotime($ev['event_date']));
    if (!empty($ev['start_time'])) $eventDate .= ', ora ' . $ev['start_time'];
} elseif (!empty($ev['starts_at'])) {
    $eventDate = date('d.m.Y, H:i', strtotime($ev['starts_at']));
}
$cssBundle = 'event';

// Layer organizer pixels on top of marketplace pixels when this event belongs
// to a marketplace organizer that has its own tracking integrations configured.
// Server-side: tracking.php picks this up via $organizerTrackingId.
// Client-side: cookie keeps attribution alive through cart → checkout → thank-you,
// even when this page is served from page-cache (which would skip setcookie()).
$organizerTrackingId = !empty($ev['marketplace_organizer_id']) ? (int) $ev['marketplace_organizer_id'] : null;
if ($organizerTrackingId) {
    // __ambOrgTrackingId tells event-single.js the organizer pixels are already in the page
    // (injecting them again doubled the pixel init and the PageView).
    $headExtra = ($headExtra ?? '') . '<script>document.cookie="ambilet_active_organizer=' . $organizerTrackingId . ';path=/;max-age=86400;samesite=Lax";window.__ambOrgTrackingId=' . $organizerTrackingId . ';</script>';
}

// Feed head.php with event-specific data so it can emit Event JSON-LD,
// OpenGraph event:* tags, and the right og:type. Without this the page
// inherits the generic "WebSite" schema and Google never indexes it as
// an event (no rich snippet, no event list).
if (!empty($ev)) {
    $organizerData = $eventPreload['data']['organizer'] ?? null;
    $artistsData = $eventPreload['data']['artists'] ?? [];
    $ticketTypesData = $eventPreload['data']['ticket_types'] ?? [];

    $ticketPrices = array_values(array_filter(array_map(
        fn ($tt) => isset($tt['price']) && is_numeric($tt['price']) ? (float) $tt['price'] : null,
        $ticketTypesData
    )));

    $pageType = 'event';
    $pageImage = ($ev['hero_image_url'] ?? null) ?: ($ev['image_url'] ?? null) ?: ($ev['image'] ?? null) ?: SITE_URL . '/assets/images/default-event.jpg';
    $pageData = [
        'name' => $ev['name'] ?? $pageTitle,
        'description' => $pageDescription,
        'image' => $pageImage,
        'startDate' => $ev['starts_at'] ?? null,
        'endDate' => $ev['ends_at'] ?? null,
        'venue' => [
            'name' => $venueName,
            'address' => $venue['address'] ?? '',
            'city' => $venue['city'] ?? $venueCity,
        ],
        'artists' => array_map(fn ($a) => ['name' => $a['name'] ?? ''], is_array($artistsData) ? $artistsData : []),
        'organizer' => $organizerData['name'] ?? null,
        'organizer_slug' => $organizerData['slug'] ?? null,
        'minPrice' => $ticketPrices ? min($ticketPrices) : null,
        'maxPrice' => $ticketPrices ? max($ticketPrices) : null,
        'saleStart' => null, // not used for event_status; keeps current behaviour
    ];
}

// Page-specific CSS lives in /assets/css/event.css now (was inline). Inject
// it as a stylesheet link via $headExtra so it goes inside <head>, after
// the global stylesheet, so its .btn-primary override still wins.
$headExtra = ($headExtra ?? '') . '<link rel="stylesheet" href="' . asset('assets/css/event.css') . '">';

// Live-chat widget reads this to attach event context to a conversation.
if (!empty($ev['id'])) {
    $headExtra .= '<meta name="ambilet:event-id" content="' . (int) $ev['id'] . '">';
}

require_once __DIR__ . '/includes/head.php';
?>

<?php $mobileCartTimerBar = true; require_once __DIR__ . '/includes/header.php'; ?>

    <!-- Breadcrumb -->
    <div class="bg-white border-b border-border mt-17 mobile:hidden">
        <div class="px-4 py-3 mx-auto max-w-7xl">
            <nav class="flex items-center gap-2 text-sm" id="breadcrumb">
                <a href="/" class="transition-colors text-muted hover:text-primary">Acasă</a>
                <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                <span class="font-medium text-secondary" id="breadcrumb-title"><?= (!empty($pageTitle) && $pageTitle !== 'Eveniment') ? htmlspecialchars($pageTitle) : 'Se încarcă...' ?></span>
            </nav>
        </div>
    </div>

    <!-- Main Content -->
    <main class="px-4 py-8 mx-auto max-w-7xl mobile:p-0 mobile:mt-18" id="main-content">
        <!-- Loading State -->
        <div id="loading-state" class="flex flex-col gap-8 lg:flex-row">
            <div class="lg:w-2/3">
                <div class="mb-8 overflow-hidden bg-white border rounded-3xl border-border">
                    <?php if ($lcpPosterUrl && $lcpHeroUrl && $lcpPosterUrl !== $lcpHeroUrl): ?>
                    <div class="relative overflow-hidden rounded-t-3xl" style="aspect-ratio: 1.904/1;">
                        <picture>
                            <source srcset="<?= htmlspecialchars($lcpPosterUrl) ?>" media="(max-width: 767px)">
                            <img src="<?= htmlspecialchars($lcpHeroUrl) ?>" alt="<?= htmlspecialchars($pageTitle) ?>" class="object-cover w-full h-full" fetchpriority="high" width="800" height="420">
                        </picture>
                    </div>
                    <?php elseif ($lcpImageUrl): ?>
                    <div class="relative overflow-hidden rounded-t-3xl" style="aspect-ratio: 1.904/1;">
                        <img src="<?= htmlspecialchars($lcpImageUrl) ?>" alt="<?= htmlspecialchars($pageTitle) ?>" class="object-cover w-full h-full" fetchpriority="high" width="800" height="420">
                    </div>
                    <?php else: ?>
                    <div class="bg-gray-200 animate-pulse h-72 md:h-[29rem]"></div>
                    <?php endif; ?>
                    <div class="p-6 md:p-8">
                        <?php if (!empty($pageTitle) && $pageTitle !== 'Eveniment'): ?>
                        <h1 class="mb-4 text-2xl font-bold md:text-3xl text-secondary"><?= htmlspecialchars($pageTitle) ?></h1>
                        <?php else: ?>
                        <div class="w-3/4 h-10 mb-4 bg-gray-200 rounded animate-pulse"></div>
                        <?php endif; ?>
                        <div class="grid gap-4 mb-6 sm:grid-cols-2">
                            <div class="h-24 bg-gray-100 animate-pulse rounded-xl"></div>
                            <div class="h-24 bg-gray-100 animate-pulse rounded-xl"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="lg:w-1/3">
                <div class="bg-gray-100 animate-pulse h-96 rounded-3xl"></div>
            </div>
        </div>

        <!-- Event Content (hidden until loaded) -->
        <div id="event-content" class="flex flex-col hidden gap-8 lg:flex-row">
            <?php require_once __DIR__ . '/includes/gift-card-ui.php'; ?>
            <?php if ($gcSoldoutMobile = amb_gc_promo('soldout', ['src' => 'soldout'])): ?>
            <!-- Card cadou la sold-out pe mobil: coloana de bilete e ascunsă acolo -->
            <div id="gcSoldoutMobile" class="gc-so-mobile" hidden><?= $gcSoldoutMobile ?></div>
            <?php endif; ?>
            <!-- Left Column - Event Details -->
            <div class="lg:w-2/3">
                <!-- Event Header -->
                <div class="mb-8 bg-white border rounded-3xl border-border mobile:border-0 mobile:border-b mobile:rounded-none">
                    <!-- Main Image -->
                    <div id="mainImageContainer" class="relative overflow-hidden rounded-t-3xl mobile:rounded-none" style="aspect-ratio: 1.904/1;">
                        <img id="mainImage" src="<?= htmlspecialchars($lcpImageUrl) ?>" alt="<?= htmlspecialchars($pageTitle) ?>" class="object-cover w-full h-full" fetchpriority="high" width="800" height="420">
                        <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
                        <div class="absolute flex gap-2 top-4 left-4" id="event-badges"></div>
                    </div>

                    <!-- Event Info -->
                    <div class="px-0 py-6 mobile:px-0">
                        <h1 id="event-title" class="px-6 mb-4 text-2xl font-extrabold md:text-4xl text-secondary mobile:px-4"></h1>

                        <!-- Key Details -->
                        <div class="grid grid-cols-1 gap-4 px-6 mb-6 mobile:px-4 md:grid-cols-2">
                            <div class="flex items-center gap-3 p-4 bg-surface rounded-xl mobile:rounded-none mobile:p-0 mobile:bg-transparent">
                                <div class="flex-shrink-0 px-3 py-2 text-center text-white date-badge rounded-xl">
                                    <span id="event-day" class="block text-xl font-bold leading-none">--</span>
                                    <span id="event-month" class="block text-[10px] uppercase tracking-wide mt-0.5">---</span>
                                </div>
                                <div class="flex flex-col">
                                    <div class="flex items-center gap-2">
                                        <p id="event-weekday" class="font-semibold text-secondary"></p>
                                        <p id="event-date-full" class="font-semibold text-secondary"></p>
                                    </div>
                                    <div class="flex items-center gap-2 text-sm tracking-tight">
                                        <p id="event-time" class="font-semibold text-secondary"></p>
                                        <p id="event-doors" class="font-semibold text-secondary"></p>
                                    </div>
                                </div>
                            </div>

                            <!-- Location -->
                            <div id="venue-short-display" class="flex items-center gap-3 p-4 bg-surface rounded-xl mobile:rounded-none mobile:p-0 mobile:bg-transparent">
                                <div class="flex items-center justify-center flex-shrink-0 w-12 h-12 bg-primary/10 rounded-xl">
                                    <svg class="w-6 h-6 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                </div>
                                <div class="flex-1">
                                    <p id="venue-name" class="font-semibold text-secondary"></p>
                                    <p id="venue-address" class="text-sm text-muted"></p>
                                </div>
                            </div>
                        </div>

                        <!-- Social Stats -->
                        <div id="social-stats" class="flex flex-wrap items-center gap-4 px-6 mb-8 mobile:justify-between mobile:border-t mobile:border-b border-slate-200 mobile:p-4">
                            <!-- Interested Button -->
                            <button id="interest-btn" onclick="EventPage.toggleInterest()" class="flex items-center gap-2 px-3 py-1.5 text-sm font-medium transition-all rounded-full border border-border hover:border-primary hover:text-primary" aria-label="Arată interes pentru acest eveniment">
                                <svg id="interest-icon" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                                <span id="event-interested">Mă interesează</span>
                            </button>
                            <!-- Views -->
                            <span class="flex items-center gap-2 text-sm text-muted">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                <span id="event-views">0 vizualizări</span>
                            </span>
                            <!-- Share Dropdown -->
                            <div class="relative" id="share-dropdown">
                                <button onclick="EventPage.toggleShareMenu()" class="flex items-center gap-2 px-3 py-1.5 text-sm font-medium transition-colors rounded-full border border-border hover:border-primary hover:text-primary" aria-label="Distribuie acest eveniment">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
                                    <span class="mobile:hidden">Distribuie</span>
                                </button>
                                <div id="share-menu" class="absolute right-0 z-50 hidden w-48 py-2 mt-2 bg-white border shadow-lg rounded-xl border-border">
                                    <a href="#" onclick="EventPage.shareOn('facebook'); return false;" class="flex items-center gap-3 px-4 py-2 text-sm transition-colors hover:bg-surface">
                                        <svg class="w-5 h-5 text-[#1877F2]" fill="currentColor" viewBox="0 0 24 24"><path d="M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878v-6.987h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v6.988C18.343 21.128 22 16.991 22 12z"/></svg>
                                        Facebook
                                    </a>
                                    <a href="#" onclick="EventPage.shareOn('whatsapp'); return false;" class="flex items-center gap-3 px-4 py-2 text-sm transition-colors hover:bg-surface">
                                        <svg class="w-5 h-5 text-[#25D366]" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                                        WhatsApp
                                    </a>
                                    <a href="#" onclick="EventPage.shareOn('email'); return false;" class="flex items-center gap-3 px-4 py-2 text-sm transition-colors hover:bg-surface">
                                        <svg class="w-5 h-5 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                                        Email
                                    </a>
                                    <a href="#" onclick="EventPage.copyLink(); return false;" class="flex items-center gap-3 px-4 py-2 text-sm transition-colors hover:bg-surface">
                                        <svg class="w-5 h-5 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        Copiază link
                                    </a>
                                </div>
                            </div>
                        </div>

                        <div id="event-description" class="px-6 prose prose-slate max-w-none mobile:px-4"></div>
                        <button id="desc-toggle" style="display:none" class="flex items-center gap-2 px-6 pb-4 mx-auto text-sm font-medium transition-colors text-primary hover:text-primary/80 mobile:px-4">
                            <span id="desc-toggle-text">Vezi mai mult</span>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <!-- YouTube embed (populated by event-single.js when event.video_url is set) -->
                        <div id="event-video" class="hidden px-6 pb-6 mobile:px-4">
                            <div class="relative w-full overflow-hidden bg-black rounded-xl" style="padding-top: 56.25%;">
                                <iframe id="event-video-iframe"
                                    class="absolute inset-0 w-full h-full"
                                    src=""
                                    title="Video eveniment"
                                    frameborder="0"
                                    loading="lazy"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                    referrerpolicy="strict-origin-when-cross-origin"
                                    allowfullscreen></iframe>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Right Column - Ticket Selection (Hidden on mobile, shown in drawer) -->
            <div class="lg:w-1/3 sticky-cart-wrapper">
                <div class="sticky-cart">
                    <div class="rounded-3xl ">
                        <div class="hidden p-6 border-b border-border">
                            <h2 class="mb-2 text-xl font-bold text-secondary">Selectează bilete</h2>
                            <p class="text-sm text-muted">Alege tipul de bilet și cantitatea</p>
                        </div>

                        <div class="ev-cd" data-event-countdown hidden></div>
                        <!-- Ticket Types -->
                        <div class="space-y-3" id="ticket-types"></div>

                        <!-- Abonamente valabile la acest eveniment (passes-event.js) -->
                        <div class="mt-4 space-y-3 empty:hidden" data-pass-mine></div>
                        <div class="mt-4 space-y-3 empty:hidden" data-pass-offers></div>

                        <?php require_once __DIR__ . '/includes/gift-card-ui.php'; ?>
                        <?php if ($gcEventLine = amb_gc_promo('event', ['src' => 'eveniment'])): ?>
                        <!-- Card cadou: rândul de sub bilete, sau caseta în locul lor la sold-out -->
                        <div id="gcEvent" class="mt-4" style="margin-bottom:16px" hidden><?= $gcEventLine ?></div>
                        <div id="gcSoldout" class="mt-4" style="margin-bottom:16px" hidden><?= amb_gc_promo('soldout', ['src' => 'soldout']) ?></div>
                        <script>
                        (function () {
                            function check() {
                                var P = window.EventPage;
                                if (!P || !P.event) return;
                                var e = P.event, tts = P.ticketTypes || [];
                                var off = e.is_cancelled || P.eventEnded;
                                var sold = !off && (e.is_sold_out || (tts.length > 0 && tts.every(function (t) { return t.is_sold_out; })));
                                document.getElementById('gcSoldout').hidden = !sold;
                                var soldMobile = document.getElementById('gcSoldoutMobile');
                                if (soldMobile) soldMobile.hidden = !sold;
                                var hideLine = off || sold || tts.length === 0;
                                document.getElementById('gcEvent').hidden = hideLine;
                                var drawerLine = document.getElementById('gcEventDrawer');
                                if (drawerLine) drawerLine.hidden = hideLine;
                            }
                            function start() {
                                var box = document.getElementById('ticket-types');
                                if (!box) return;
                                new MutationObserver(check).observe(box, { childList: true });
                                check();
                            }
                            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
                        })();
                        </script>
                        <?php endif; ?>

                        <!-- Cart Summary -->
                        <div id="cartSummary" class="hidden border-t border-border">
                            <div class="p-4 bg-surface/50">
                                <!-- Points Earned -->
                                <div class="flex items-center justify-between p-3 mb-4 bg-accent/10 rounded-xl">
                                    <div class="flex items-center gap-2">
                                        <?= amb_icon('gift', 'w-5 h-5 text-accent') ?>
                                        <span class="text-sm font-medium text-secondary">Vei câștiga</span>
                                    </div>
                                    <span id="pointsEarned" class="text-lg font-bold text-accent points-counter">0</span>
                                </div>

                                <!-- Summary -->
                                <div class="mb-4 space-y-2">
                                    <!-- Dynamic taxes container -->
                                    <div id="taxesContainer" class="space-y-1">
                                        <!-- Taxes will be rendered here dynamically -->
                                    </div>
                                    <div class="flex justify-between pt-2 text-lg font-bold border-t border-border">
                                        <span>Total:</span>
                                        <span id="totalPrice" class="text-primary">0 lei</span>
                                    </div>
                                </div>
                                <!-- Hidden subtotal for JavaScript calculations -->
                                <span id="subtotal" class="hidden">0 lei</span>

                                <button id="checkoutBtn" onclick="EventPage.handleCheckout()" class="flex items-center justify-center w-full gap-2 py-4 text-lg font-bold text-white btn-primary rounded-xl bg-primary" aria-label="Cumpără bilete pentru acest eveniment">
                                    <svg id="checkoutBtnIcon" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                                    <span id="checkoutBtnText">Cumpără bilete</span>
                                </button>
                            </div>

                            <!-- Trust Badges -->
                            <div class="p-4 mt-4 bg-white border rounded-2xl border-border">
                                <div class="flex items-center justify-center gap-6">
                                    <div class="flex items-center gap-2 text-xs text-muted">
                                        <svg class="w-5 h-5 text-success" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                        Plată securizată
                                    </div>
                                    <div class="flex items-center gap-2 text-xs text-muted">
                                        <svg class="w-5 h-5 text-success" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        Livrare instant
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Empty State -->
                        <div id="emptyCart" class="p-4 text-center border-t border-border">
                            <p class="text-sm text-muted">Selectează cel puțin un bilet pentru a continua</p>
                        </div>

                        <!-- Ticket Terms Section -->
                        <div id="ticket-terms-section" class="mb-4">
                            <div id="ticket-terms-content" class="p-4 text-xs prose text-blue-800 prose-slate max-w-none">
                                <!-- Loaded dynamically by JS -->
                            </div>
                        </div>
                        
                        
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-8 space-y-8 mobile:mt-0 mobile:space-y-0">
            <!-- Merch oficial Artee (populat de artee-merch.js; ascuns dacă evenimentul n-are merch) -->
            <section id="artee-merch" style="display:none;" class="mobile:border-b mobile:border-border"></section>

            <!-- Tour Events Section -->
            <section id="tour-events-section" style="display:none;" class="mobile:border-b mobile:border-border">
                <div class="overflow-hidden bg-white border border-gray-100 shadow-sm rounded-2xl">
                    <div class="flex items-center gap-3 px-6 py-4 border-b border-gray-100 bg-gray-50/50">
                        <span class="flex items-center justify-center w-9 h-9 rounded-xl" style="background: linear-gradient(135deg, #A51C30 0%, #8B1728 100%);">
                            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/>
                            </svg>
                        </span>
                        <div>
                            <h2 id="tour-section-title" class="text-lg font-bold text-secondary">Alte date din serie</h2>
                            <p class="text-sm text-muted"><span id="tour-name-display"></span><span id="tour-name-fallback">Evenimentul face parte dintr-o serie. Alege și alte date.</span></p>
                        </div>
                    </div>
                    <div id="tour-events-list" class="px-2 py-2 divide-y divide-gray-50">
                        <!-- Loaded dynamically by JS -->
                    </div>
                </div>
            </section>

            <!-- Artist Section -->
            <div id="artist-section" style="display:none;" class="mobile:p-0">
                <div id="artist-content" class="mobile:p-4"></div>
            </div>

            <!-- Venue Section -->
            <div id="venue" class="mobile:border-b mobile:border-border">
                <div id="venue-content" class="mobile:p-4"></div>
            </div>
        </div>

        <!-- Bottom button + slide-up drawer — visible on anything below lg (1024px) -->
        <div id="mobileTicketBtn" class="sticky bottom-0 left-0 right-0 z-[105] p-4 bg-primary border-none lg:hidden safe-area-bottom">
            <p id="mobileCountdown" class="ev-cd-bar" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><span></span></p>
            <button onclick="openTicketDrawer()" class="flex items-center justify-center w-full gap-3 py-4 text-lg font-bold bg-white text-primary rounded-xl" aria-label="Cumpără bilete pentru acest eveniment">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                <span>Cumpără bilete</span>
                <span id="mobileMinPrice" class="px-2 py-1 text-sm font-semibold rounded-lg bg-white/20">De la -- lei</span>
            </button>
        </div>
    </main>

    <!-- Sentinel for lazy-loading related events (always visible, zero height) -->
    <div id="related-events-sentinel" aria-hidden="true"></div>

    <!-- Custom Recommended Events (Îți recomandăm) - Premium Section -->
    <section class="relative mt-16 -mx-4 overflow-hidden md:-mx-8 lg:-mx-12" id="custom-related-section" style="display:none;">
        <!-- Premium gradient background -->
        <div class="absolute inset-0 bg-gradient-to-b from-primary to-primary/80"></div>

        <div class="relative px-4 py-12 md:px-8 lg:px-12 md:py-16 max-w-[90%] mx-auto">
            <!-- Section header -->
            <div class="flex flex-col items-center mb-10 text-center">
                <h2 class="mb-3 text-3xl font-extrabold text-white md:text-4xl">Îți recomandăm</h2>
                <p class="max-w-md text-white/90">Evenimente selectate special pentru tine, care nu trebuie ratate</p>
            </div>

            <!-- Premium events grid -->
            <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-5" id="custom-related-events">
                <!-- Premium event cards loaded dynamically -->
            </div>
        </div>
    </section>

    <div class="border-t bg-slate-200 border-slate-300">
        <div class="px-4 pb-8 mx-auto max-w-7xl mobile:px-0 mobile:py-6">
            <!-- Related Events -->
            <section class="mt-8 mobile:px-4 mobile:mb-8 mobile:mt-18" id="related-events-section" style="display:none;">
                <div class="flex items-center justify-between mb-8">
                    <div>
                        <h2 class="text-2xl font-bold text-secondary">Alte evenimente recomandate</h2>
                        <p class="mt-1 text-muted" id="related-category-text">Evenimente similare</p>
                    </div>
                    <a href="/evenimente" id="see-all-link" class="items-center hidden gap-2 font-semibold md:flex text-primary">
                        Vezi toate
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>
                </div>
                <!-- Mobile: horizontal scroll snap, Desktop: grid -->
                <div class="flex gap-4 pb-4 -mx-4 overflow-x-auto snap-x snap-mandatory scroll-px-4 lg:mx-0 lg:pb-0 lg:overflow-visible lg:grid lg:grid-cols-4 lg:gap-5 lg:snap-none related-events-scroll" id="related-events"></div>
            </section>
        </div>
    </div>

    <!-- Mobile Ticket Drawer -->
    <div id="ticketDrawerBackdrop" class="fixed inset-0 z-50 bg-black/50 backdrop-blur-sm lg:hidden" onclick="closeTicketDrawer()" style="visibility:hidden"></div>
    <div id="ticketDrawer" class="fixed bottom-0 left-0 right-0 z-[1000] flex flex-col overflow-hidden bg-white lg:hidden rounded-t-3xl max-h-[85vh]" style="visibility:hidden">
        <!-- Drawer Header -->
        <div class="flex items-center justify-between flex-shrink-0 p-4 bg-white border-b border-border">
            <div>
                <h2 class="text-lg font-bold text-secondary">Selectează bilete</h2>
                <p class="text-sm text-muted">Alege tipul și cantitatea</p>
            </div>
            <button onclick="closeTicketDrawer()" class="flex items-center justify-center w-10 h-10 transition-colors rounded-full bg-surface hover:bg-gray-200" aria-label="Închide selecția de bilete">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <!-- Scrollable area: ticket types + collapsible terms -->
        <div class="flex-1 overflow-y-auto">
            <!-- Drawer Content (will be populated by JS) -->
            <div class="ev-cd ev-cd--drawer" data-event-countdown hidden></div>
            <div id="drawerTicketTypes" class="p-4 space-y-2"></div>
            <div class="px-4 pb-4 space-y-3 empty:hidden" data-pass-mine></div>
            <div class="px-4 pb-4 space-y-3 empty:hidden" data-pass-offers></div>
            <?php if (!empty($gcEventLine)): ?>
            <!-- Card cadou: același rând ca în coloana de pe desktop -->
            <div id="gcEventDrawer" class="px-4 pb-4" hidden><?= $gcEventLine ?></div>
            <?php endif; ?>
            <!-- Drawer Ticket Terms (collapsible) -->
            <div id="drawer-ticket-terms-section" class="px-4 pb-4" style="display: none;">
                <button type="button" onclick="toggleDrawerTerms()" class="flex items-center justify-between w-full px-4 py-3 text-sm font-medium transition-colors rounded-xl text-primary bg-primary/5 hover:bg-primary/10" aria-label="Vezi termenii și condițiile pentru biletele selectate">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        Vezi termeni și condiții
                    </span>
                    <svg id="drawer-terms-chevron" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div id="drawer-ticket-terms-content" class="hidden p-4 mt-2 overflow-y-auto text-xs prose text-blue-800 border prose-slate max-w-none rounded-xl border-primary/10 bg-primary/5 max-h-40">
                    <!-- Loaded dynamically by JS -->
                </div>
            </div>
        </div>
        <!-- Drawer Footer with summary -->
        <div id="drawerCartSummary" class="p-4 border-t border-border bg-surface/50" style="display: none;">
            <!-- Points Earned -->
            <div id="drawerPointsRow" class="flex items-center justify-between p-2 mb-3 rounded-lg bg-accent/10" style="display: none;">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-accent" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                    <span class="text-sm font-medium text-secondary">Vei câștiga</span>
                </div>
                <span id="drawerPointsEarned" class="font-bold text-accent">0</span>
            </div>
            <!-- Summary Details -->
            <div class="mb-3 space-y-2">
                <div class="flex justify-between hidden text-sm">
                    <span class="text-muted">Subtotal:</span>
                    <span id="drawerSubtotal" class="font-medium">0 lei</span>
                </div>
                <!-- Dynamic taxes container -->
                <div id="drawerTaxesContainer" class="space-y-1 text-sm">
                    <!-- Taxes will be synced here dynamically -->
                </div>
                <div class="flex justify-between pt-2 text-lg font-bold border-t border-border">
                    <span>Total:</span>
                    <span id="drawerTotalPrice" class="text-primary">0 lei</span>
                </div>
            </div>
            <button onclick="closeTicketDrawer(); EventPage.handleCheckout();" class="flex items-center justify-center w-full gap-2 py-4 text-lg font-bold text-white btn-primary rounded-xl bg-primary" aria-label="Cumpără bilete pentru acest eveniment">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                Cumpără bilete
            </button>
        </div>
        <div id="drawerEmptyCart" class="p-4 text-center border-t border-border">
            <p class="text-sm text-muted">Selectează cel puțin un bilet pentru a continua</p>
        </div>
    </div>


<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
// Page controller script
$scriptsExtra = '<script defer src="' . asset('assets/js/pages/event-drawer.js') . '"></script>
<script defer src="' . asset('assets/js/pages/event-single.js') . '"></script>
<script defer src="' . asset('assets/js/pages/passes-event.js') . '"></script>
<script defer src="' . asset('assets/js/pages/passes-reserve.js') . '"></script>
<script defer src="' . asset('assets/js/components/artee-merch.js') . '"></script>
<script>document.addEventListener(\'DOMContentLoaded\', () => { EventPage.init(); if (window.ArteeMerch) ArteeMerch.mount(\'artee-merch\', ' . json_encode((string) $eventSlug, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ', \'event\'); });</script>';

// Tracking context — pass event id so EPASTracking.init includes
// marketplaceEventId. This lets the backend resolve the organizer
// for per-organizer Facebook CAPI dispatch (Etapa 4).
$trackingMarketplaceEventId = !empty($ev['id']) ? (int) $ev['id'] : null;
$trackingMarketplaceEventName = $ev['name'] ?? $ev['title'] ?? null;

require_once __DIR__ . '/includes/scripts.php';
