<?php
/**
 * Artist Single Page - Ambilet Marketplace
 * Individual artist/performer page with events and details
 */
$pageCacheTTL = 300; // 5 minutes
require_once __DIR__ . '/includes/page-cache.php';

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/api.php';

// Get artist slug from URL
$artistSlug = $_GET['slug'] ?? '';
if (empty($artistSlug)) {
    // Try to get from REQUEST_URI
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    if (preg_match('#/artist/([a-z0-9-]+)#i', $uri, $matches)) {
        $artistSlug = $matches[1];
    }
}

// Fetch the artist's real display name server-side so <title>, meta
// description, og:*, twitter:*, and JSON-LD reflect the actual artist
// (not the literal placeholder "artistului" the JS later overwrites in
// the DOM but Googlebot/social crawlers never see). Cached 5 min in
// /tmp/ambilet_cache — matches the page cache TTL.
$artistName = 'artistului'; // safe RO genitive fallback if API misses
$artistImage = null;
if (!empty($artistSlug)) {
    $artistData = api_cached('artist_meta_' . $artistSlug, function () use ($artistSlug) {
        return api_get('/artists/' . urlencode($artistSlug));
    }, 300);
    if (!empty($artistData['success']) && !empty($artistData['data'])) {
        $d = $artistData['data'];
        if (!empty($d['name'])) {
            $artistName = (string) $d['name'];
        }
        // og:image priority: main hero photo → portrait → logo. The
        // marketplace-client ArtistsController::show emits flat keys
        // (image / portrait / logo) with absolute URLs already
        // resolved by main_image_full_url + friends — no `images.`
        // wrapper. Reading the wrong shape here silently dropped
        // every artist page to og-default.jpg on live.
        $img = $d['image']
            ?? $d['portrait']
            ?? $d['logo']
            ?? null;
        if (!empty($img)) {
            $artistImage = (string) $img;
        }
    }
}


// Page configuration (will be enriched by JS with real data)
$pageTitle = "Evenimentele {$artistName}";
$pageDescription = "Descoperă concertele și evenimentele {$artistName}. Cumpără bilete online pe {$siteName}.";
if ($artistImage) {
    $pageImage = $artistImage;
}
$bodyClass = 'page-artist-single';
$headExtra = '<link rel="stylesheet" href="' . asset('assets/css/artist-page.css') . '">';

// Include head
$cssBundle = 'single';
require_once __DIR__ . '/includes/head.php';

// Include header
require_once __DIR__ . '/includes/header.php';
?>

<div class="ap-root">
<!-- Hero: doar poza, numele și bifa de profil verificat -->
<section class="ap-hero mt-17 mobile:mt-0" id="artistHero">
    <div class="absolute inset-0 bg-gray-200 skeleton-hero animate-pulse"></div>
    <img id="heroImage" src="" alt="" class="ap-hero__img hidden">
    <div class="ap-hero__shade"></div>
    <div class="ap-wrap ap-hero__in hero-content-wrap">
        <div class="ap-hero__name">
            <h1 id="artistName"><span class="ap-hero__ph animate-pulse"></span></h1>
            <div id="verifiedBadge" class="ap-verified hidden" title="Profil verificat" aria-label="Profil verificat">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>
            </div>
        </div>
    </div>
</section>

<!-- Bara: statistici, urmărește, distribuie, rețele -->
<div id="profile-section" class="ap-wrap ap-bar-wrap">
    <div class="ap-bar">
        <div class="ap-bar__top">
            <div id="statsContainer" class="ap-stats">
                <?php for ($i = 0; $i < 4; $i++): ?>
                <div class="ap-stat"><div class="ap-stat__ph animate-pulse"></div></div>
                <?php endfor; ?>
            </div>
            <div class="ap-actions">
                <button type="button" class="ap-btn-icon" aria-label="Distribuie">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                </button>
                <button id="follow-btn" type="button" onclick="ArtistPage.toggleFollow()" class="ap-follow" aria-label="Urmărește artistul" aria-pressed="false">
                    <svg id="follow-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                    <span id="follow-text">Urmărește</span>
                </button>
            </div>
        </div>
        <div class="ap-bar__bottom">
            <div id="socialLinksContainer" class="ap-socials">
                <span class="ap-socials__lbl">Pe rețele</span>
                <a href="#" id="socialInstagram" class="ap-soc hidden" target="_blank" rel="noopener" aria-label="Instagram"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z"/></svg><span>Instagram</span></a>
                <a href="#" id="socialFacebook" class="ap-soc hidden" target="_blank" rel="noopener" aria-label="Facebook"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg><span>Facebook</span></a>
                <a href="#" id="socialYoutube" class="ap-soc hidden" target="_blank" rel="noopener" aria-label="YouTube"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg><span>YouTube</span></a>
                <a href="#" id="socialTiktok" class="ap-soc hidden" target="_blank" rel="noopener" aria-label="TikTok"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"/></svg><span>TikTok</span></a>
                <a href="#" id="socialSpotify" class="ap-soc hidden" target="_blank" rel="noopener" aria-label="Spotify"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 0C5.4 0 0 5.4 0 12s5.4 12 12 12 12-5.4 12-12S18.66 0 12 0zm5.521 17.34c-.24.359-.66.48-1.021.24-2.82-1.74-6.36-2.101-10.561-1.141-.418.122-.779-.179-.899-.539-.12-.421.18-.78.54-.9 4.56-1.021 8.52-.6 11.64 1.32.42.18.479.659.301 1.02zm1.44-3.3c-.301.42-.841.6-1.262.3-3.239-1.98-8.159-2.58-11.939-1.38-.479.12-1.02-.12-1.14-.6-.12-.48.12-1.021.6-1.141C9.6 9.9 15 10.561 18.72 12.84c.361.181.54.78.241 1.2zm.12-3.36C15.24 8.4 8.82 8.16 5.16 9.301c-.6.179-1.2-.181-1.38-.721-.18-.601.18-1.2.72-1.381 4.26-1.26 11.28-1.02 15.721 1.621.539.3.719 1.02.419 1.56-.299.421-1.02.599-1.559.3z"/></svg><span>Spotify</span></a>
                <a href="#" id="socialWebsite" class="ap-soc hidden" target="_blank" rel="noopener" aria-label="Site oficial"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/></svg><span>Site oficial</span></a>
            </div>
            <div id="claimCtaContainer" class="ap-claim hidden"></div>
        </div>
    </div>
</div>

<div id="apMain" class="ap-wrap ap-main">
    <div class="ap-col">
        <!-- Evenimente: turnee, filtre, rânduri cu afiș vertical -->
        <section id="concerte" class="ap-o1" data-section="events">
            <div class="ap-head">
                <h2 id="upcomingEventsTitle" class="ap-h2">Evenimente viitoare</h2>
                <a href="#" id="viewAllEventsLink" class="ap-link">Vezi toate</a>
            </div>
            <div id="eventGroupings"></div>
            <div id="eventFilters" class="ap-filters hidden" role="tablist" aria-label="Filtrează evenimentele"></div>
            <div id="eventsList" class="ap-events">
                <?php for ($i = 0; $i < 3; $i++): ?>
                <div class="ap-ev__ph animate-pulse"></div>
                <?php endfor; ?>
            </div>
            <button type="button" id="eventsMoreBtn" class="ap-more hidden"></button>
            <?php require_once __DIR__ . '/includes/gift-card-ui.php'; ?>
            <?php if ($gcArtist = amb_gc_promo('artist_feature', ['src' => 'artist-' . preg_replace('/[^a-z0-9-]/', '', strtolower($artistSlug)), 'name' => $artistName !== 'artistului' ? $artistName : ''])): ?>
            <div class="ap-gift-slot"><?= $gcArtist ?></div>
            <?php endif; ?>
        </section>

        <!-- Despre -->
        <section id="aboutSection" class="ap-o3">
            <div class="ap-head">
                <h2 id="aboutTitle" class="ap-h2">Despre</h2>
                <div id="aboutTabsSlot"></div>
            </div>
            <div id="aboutCard">
                <div class="ap-about-text">
                    <div class="ap-fact__ph animate-pulse"></div>
                    <div class="ap-fact__ph animate-pulse"></div>
                    <div class="ap-fact__ph animate-pulse" style="width:70%"></div>
                </div>
            </div>
        </section>

        <!-- Videoclipuri -->
        <section id="youtubeVideosSection" class="ap-o7 hidden">
            <div class="ap-head">
                <h2 class="ap-h2">Videoclipuri <span id="youtubeVideosCount" class="ap-count"></span></h2>
                <a href="#" id="youtubeChannelLink" class="ap-link hidden" target="_blank" rel="noopener">Canalul YouTube</a>
            </div>
            <div id="youtubeVideosGrid"></div>
        </section>

        <!-- Galerie (ascunsă, ca până acum) -->
        <section class="hidden">
            <div id="galleryGrid"></div>
        </section>

        <!-- În presă: câte 6 articole, apoi „Vezi mai multe” -->
        <section id="articlesSection" class="ap-o8 hidden">
            <div class="ap-head">
                <h2 class="ap-h2">În presă</h2>
                <span id="articlesTotal" class="ap-count" style="font-size:14px"></span>
            </div>
            <div id="articlesGrid" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 ap-press-grid"></div>
            <button type="button" id="articlesMoreBtn" class="ap-press-more hidden" onclick="ArtistPage.loadArticles(ArtistPage.articlesPage + 1)">Vezi mai multe articole</button>
        </section>
    </div>

    <aside class="ap-aside">
        <!-- Pe scurt: genurile stau aici, nu în hero -->
        <div id="factsCard" class="ap-card ap-o4">
            <h2 class="ap-card__title">Pe scurt</h2>
            <div id="genreTags" class="ap-pills"></div>
            <dl id="factsList" class="ap-facts">
                <?php for ($i = 0; $i < 4; $i++): ?>
                <div class="ap-fact__ph animate-pulse"></div>
                <?php endfor; ?>
            </dl>
        </div>

        <!-- Agenția de booking (apare doar cu date) -->
        <div id="bookingAgencyCard" class="ap-card ap-o5 hidden">
            <div class="ap-card__kicker">Agenția de booking</div>
            <div id="bookingAgencyContent"></div>
        </div>

        <!-- Cere booking (apare doar cu listare activă) -->
        <div id="bookingCtaContainer" class="ap-card ap-o6 hidden">
            <div class="ap-card__kicker">Booking</div>
            <h2 class="ap-agency__name">Cere booking</h2>
            <p id="bookingDescriptionEl" class="hidden mb-4 text-sm leading-relaxed text-gray-700 whitespace-pre-line"></p>
            <div id="bookingEventTypesRow" class="hidden mb-4">
                <p class="mb-1.5 text-[10px] font-bold tracking-wider uppercase text-gray-500">Tipuri evenimente acceptate</p>
                <div id="bookingEventTypesList" class="flex flex-wrap gap-1.5"></div>
            </div>
            <dl id="bookingFactsList" class="space-y-1.5 text-xs mb-4"></dl>
            <div id="bookingConditionsRow" class="hidden mb-5 pt-3 border-t border-gray-100">
                <p class="mb-1.5 text-[10px] font-bold tracking-wider uppercase text-gray-500">Condiții oferite</p>
                <ul id="bookingConditionsList" class="space-y-1 text-xs text-gray-700"></ul>
            </div>
            <button id="bookingCtaBtn" type="button" class="ap-booking-btn">Trimite cerere de booking</button>
            <p id="bookingCtaSubtitle" class="mt-2 text-xs text-center text-gray-500"></p>
        </div>

        <!-- Spotify -->
        <section id="spotifySection" class="ap-spotify ap-o9">
            <h3><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 0C5.4 0 0 5.4 0 12s5.4 12 12 12 12-5.4 12-12S18.66 0 12 0zm5.521 17.34c-.24.359-.66.48-1.021.24-2.82-1.74-6.36-2.101-10.561-1.141-.418.122-.779-.179-.899-.539-.12-.421.18-.78.54-.9 4.56-1.021 8.52-.6 11.64 1.32.42.18.479.659.301 1.02zm1.44-3.3c-.301.42-.841.6-1.262.3-3.239-1.98-8.159-2.58-11.939-1.38-.479.12-1.02-.12-1.14-.6-.12-.48.12-1.021.6-1.141C9.6 9.9 15 10.561 18.72 12.84c.361.181.54.78.241 1.2zm.12-3.36C15.24 8.4 8.82 8.16 5.16 9.301c-.6.179-1.2-.181-1.38-.721-.18-.601.18-1.2.72-1.381 4.26-1.26 11.28-1.02 15.721 1.621.539.3.719 1.02.419 1.56-.299.421-1.02.599-1.559.3z"/></svg>Ascultă pe Spotify</h3>
            <p>Descoperă toate albumele, single-urile și colaborările.</p>
            <span id="spotifyListenersCount" class="hidden"></span>
            <div class="bg-gray-50 rounded-xl ap-spotify__embed"></div>
            <a href="#" target="_blank" rel="noopener" class="ap-spotify__btn">Deschide în Spotify</a>
        </section>

        <!-- Următoarele concerte: rămâne sus la scroll (doar desktop) -->
        <div id="nextConcertsCard" class="ap-next hidden"></div>
    </aside>
</div>

<!-- Artiști similari: bandă separată de pagina artistului -->
<section id="apSimilar" class="ap-similar">
    <div class="ap-wrap ap-similar__in">
        <div id="similarKicker" class="ap-similar__kick">Artiști asemănători</div>
        <h2>Artiști similari</h2>
        <div id="similarArtists" class="ap-similar__grid">
            <?php for ($i = 0; $i < 6; $i++): ?>
            <div class="ap-sim"><span class="ap-sim__img animate-pulse"></span></div>
            <?php endfor; ?>
        </div>
    </div>
</section>

<!-- Video modal -->
<div id="videoModal" class="fixed inset-0 z-[9999] hidden items-center justify-center bg-black/90 backdrop-blur-sm" onclick="ArtistPage.closeVideoModal(event)">
    <button onclick="ArtistPage.closeVideoModal()" class="absolute z-10 flex items-center justify-center w-10 h-10 text-white transition-colors rounded-full top-4 right-4 bg-white/10 hover:bg-white/20" aria-label="Închide videoul" name="closeVideoModal">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
    </button>
    <div class="w-full max-w-5xl px-4 mx-auto" onclick="event.stopPropagation()">
        <div class="relative overflow-hidden shadow-2xl aspect-video rounded-2xl">
            <iframe id="videoModalIframe" class="w-full h-full" src="" title="Video" frameborder="0"
                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                allowfullscreen></iframe>
        </div>
        <p id="videoModalTitle" class="mt-4 text-lg font-semibold text-center text-white"></p>
    </div>
</div>

<!-- Bara fixă de jos pe telefon: următorul concert -->
<a id="apBuyBar" class="ap-buybar" href="#" aria-hidden="true" tabindex="-1"></a>
</div>

<div id="bookingRequestModal" class="fixed inset-0 z-[9998] hidden items-center justify-center px-4 py-6 bg-black/60 backdrop-blur-sm overflow-y-auto">
    <div class="w-full max-w-2xl bg-white rounded-2xl shadow-2xl my-auto" onclick="event.stopPropagation()">
        <div class="flex items-start justify-between gap-3 p-6 border-b border-gray-100">
            <div class="min-w-0">
                <h2 class="text-xl font-bold text-gray-900">Cere booking</h2>
                <p class="mt-1 text-sm text-gray-500">Completează formularul. Artistul va primi cererea pe email și îți va răspunde direct.</p>
            </div>
            <button id="bookingModalClose" type="button" class="p-2 text-gray-400 rounded-lg hover:bg-gray-100 hover:text-gray-700" aria-label="Închide">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="bookingRequestForm" class="p-6 space-y-4">
            <div style="position:absolute; left:-9999px; top:-9999px; width:1px; height:1px; overflow:hidden;" aria-hidden="true">
                <label for="artist_website_url">Website (nu completați)</label>
                <input type="text" name="website_url" id="artist_website_url" tabindex="-1" autocomplete="off" value="">
            </div>
            <!-- Contact -->
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                <div>
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Nume complet *</label>
                    <input type="text" name="guest_name" required maxlength="120" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                </div>
                <div>
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Email *</label>
                    <input type="email" name="guest_email" required maxlength="180" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                </div>
                <div>
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Telefon</label>
                    <input type="tel" name="guest_phone" maxlength="40" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                </div>
                <div>
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Companie / venue</label>
                    <input type="text" name="guest_company" maxlength="180" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                </div>
                <div class="md:col-span-2">
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Tip organizator</label>
                    <select name="guest_company_type" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                        <option value="">— Alege —</option>
                        <option value="organizator">Organizator de evenimente</option>
                        <option value="agentie">Agenție de booking</option>
                        <option value="venue">Venue / club / sală</option>
                        <option value="persoana">Persoană fizică</option>
                    </select>
                </div>
            </div>

            <hr class="border-gray-100">

            <!-- Event details -->
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                <div>
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Dată eveniment *</label>
                    <input type="date" name="event_date" required class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                </div>
                <div>
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Oră (opțional)</label>
                    <input type="time" name="event_time" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                </div>
                <div>
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Oraș *</label>
                    <input type="text" name="event_city" required maxlength="120" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                </div>
                <div>
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Țară</label>
                    <input type="text" name="event_country" maxlength="60" value="RO" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                </div>
                <div class="md:col-span-2">
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Venue / locație</label>
                    <input type="text" name="event_venue_name" maxlength="180" placeholder="Ex: Sala Palatului, Beraria H..." class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                </div>
                <div>
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Tip eveniment *</label>
                    <select name="event_type" required class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                        <option value="">— Alege —</option>
                        <option value="concert">Concert</option>
                        <option value="festival">Festival</option>
                        <option value="private">Eveniment privat</option>
                        <option value="corporate">Corporate</option>
                        <option value="wedding">Nuntă</option>
                        <option value="club">Club / lounge</option>
                    </select>
                </div>
                <div>
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Audiență estimată</label>
                    <input type="number" name="audience_size" min="1" max="200000" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                </div>
            </div>

            <hr class="border-gray-100">

            <!-- Offer -->
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                <div>
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Buget propus (RON) *</label>
                    <input type="number" name="proposed_fee_ron" required min="0" max="10000000" step="500" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                </div>
                <div>
                    <label class="block mb-1 text-xs font-semibold text-gray-700">Set length (min)</label>
                    <input type="number" name="proposed_set_length_min" min="15" max="600" step="5" value="60" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10">
                </div>
            </div>

            <div>
                <label class="block mb-2 text-xs font-semibold text-gray-700">Condiții asigurate</label>
                <div class="grid grid-cols-2 gap-2 md:grid-cols-3">
                    <label class="flex items-center gap-2 p-2 text-sm border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50">
                        <input type="checkbox" name="conditions[]" value="soundcheck" class="rounded">
                        <span>Soundcheck</span>
                    </label>
                    <label class="flex items-center gap-2 p-2 text-sm border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50">
                        <input type="checkbox" name="conditions[]" value="backline" class="rounded">
                        <span>Backline</span>
                    </label>
                    <label class="flex items-center gap-2 p-2 text-sm border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50">
                        <input type="checkbox" name="conditions[]" value="catering" class="rounded">
                        <span>Catering</span>
                    </label>
                    <label class="flex items-center gap-2 p-2 text-sm border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50">
                        <input type="checkbox" name="conditions[]" value="accommodation" class="rounded">
                        <span>Cazare</span>
                    </label>
                    <label class="flex items-center gap-2 p-2 text-sm border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50">
                        <input type="checkbox" name="conditions[]" value="transport" class="rounded">
                        <span>Transport</span>
                    </label>
                </div>
            </div>

            <div>
                <label class="block mb-1 text-xs font-semibold text-gray-700">Mesaj pentru artist *</label>
                <textarea name="initial_message" required minlength="10" maxlength="5000" rows="4" placeholder="Spune-i artistului despre eveniment, atmosferă, ce te-a făcut să te gândești la el/ea..." class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/10"></textarea>
            </div>

            <label class="flex items-start gap-2 p-3 text-sm bg-gray-50 rounded-lg cursor-pointer">
                <input type="checkbox" name="consent" required class="mt-0.5 rounded">
                <span class="text-xs text-gray-700">Sunt de acord cu prelucrarea datelor mele personale conform <a href="/termeni-conditii" target="_blank" class="text-primary hover:underline">termenilor și condițiilor</a> și cu transmiterea cererii către artist. *</span>
            </label>

            <div id="bookingFormError" class="hidden p-3 text-sm font-medium text-red-700 border border-red-200 bg-red-50 rounded-lg"></div>
            <div id="bookingFormSuccess" class="hidden p-3 text-sm font-medium text-emerald-700 border border-emerald-200 bg-emerald-50 rounded-lg"></div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" id="bookingFormCancel" class="px-5 py-2.5 text-sm font-semibold text-gray-700 bg-gray-100 rounded-xl hover:bg-gray-200">Anulează</button>
                <button type="submit" id="bookingFormSubmit" class="px-5 py-2.5 text-sm font-semibold text-white rounded-xl bg-gradient-to-r from-primary to-primary-light hover:-translate-y-0.5 transition-all">Trimite cerere</button>
            </div>
        </form>
    </div>
</div>

<?php
// Include footer
require_once __DIR__ . '/includes/footer.php';

// Pass artist slug (and optional tour-slug filter) to JavaScript
$tourFilterSlug = $_GET['tour_slug'] ?? null;
echo '<script>window.ARTIST_SLUG = ' . json_encode($artistSlug) . ';';
if (!empty($tourFilterSlug)) {
    echo ' window.TOUR_SLUG = ' . json_encode($tourFilterSlug) . ';';
}
echo '</script>';

// Load external artist page controller + claim CTA renderer
$scriptsExtra = '<script src="' . asset('assets/js/pages/artist-single-theater.js') . '"></script>
<script src="' . asset('assets/js/pages/artist-single-comedy.js') . '"></script>
<script src="' . asset('assets/js/pages/artist-single.js') . '"></script>
<script src="' . asset('assets/js/pages/artist-claim.js') . '"></script>
<script src="' . asset('assets/js/pages/artist-booking-modal.js') . '"></script>
<script>document.addEventListener(\'DOMContentLoaded\', () => { ArtistPage.init(); ArtistClaim.init(); BookingRequestModal.init(); });</script>';

require_once __DIR__ . '/includes/scripts.php';
