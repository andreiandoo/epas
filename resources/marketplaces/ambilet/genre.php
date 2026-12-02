<?php
/**
 * Genre Page - Events filtered by music genre
 * Based on genre.html template
 */
$pageCacheTTL = 300; // 5 minutes
require_once __DIR__ . '/includes/page-cache.php';

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/category-config.php';

$genreSlug = $_GET['slug'] ?? $_GET['genre'] ?? '';

// Get genre config from centralized file
$genreConfig = getGenre($genreSlug);

if ($genreConfig) {
    $pageTitle = $genreConfig['name'];
    $pageDescription = $genreConfig['description'];
    $genreIcon = $genreConfig['icon'];
    $genreHeroImage = $genreConfig['hero_image'];
    $genreColor = $genreConfig['color'];
    $parentCategory = $genreConfig['category'];
    $parentCategoryConfig = getCategory($parentCategory);
} else {
    $pageTitle = $genreSlug ? ucfirst(str_replace('-', ' ', $genreSlug)) : 'Gen muzical';
    $pageDescription = 'Descopera cele mai tari evenimente din acest gen.';
    $genreIcon = 'music';
    $genreHeroImage = getHeroImage('rock', 'genre');
    $genreColor = '#A51C30';
    $parentCategory = 'concerte';
    $parentCategoryConfig = getCategory('concerte');
}

$currentPage = 'events';
$transparentHeader = false;
$cssBundle = 'listing';
$headExtra = '<link rel="stylesheet" href="' . asset('assets/css/category-showcase.css') . '">';
require_once __DIR__ . '/includes/head.php';
require_once __DIR__ . '/includes/header.php'; ?>

<!-- Hero (compact, same as category pages) -->
<section class="cx-hero">
    <div class="cx-wrap">
        <div class="cx-hero__grid">
            <div class="cx-hero__text">
                <h1 id="pageTitle" class="cx-hero__title"><?= htmlspecialchars($pageTitle) ?></h1>
                <p id="pageDescription" class="cx-hero__lede"><?= htmlspecialchars($pageDescription) ?></p>
            </div>
            <div class="cx-stats">
                <div class="cx-stat">
                    <div class="cx-stat__num" id="eventsCount">--</div>
                    <div class="cx-stat__label">evenimente</div>
                </div>
                <div class="cx-stat" id="artistsStat">
                    <div class="cx-stat__num" id="artistsCount">--</div>
                    <div class="cx-stat__label">artiști</div>
                </div>
                <div class="cx-stat">
                    <div class="cx-stat__num" id="citiesCount">--</div>
                    <div class="cx-stat__label">de orașe</div>
                </div>
            </div>
            <div class="cx-hero__media">
                <img id="genreBanner" src="<?= htmlspecialchars($genreHeroImage) ?>" alt="<?= htmlspecialchars($pageTitle) ?>" fetchpriority="high">
            </div>
        </div>
        <div id="subgenresSection" class="cx-pills" data-cx-pills>
            <button type="button" class="cx-pills__btn cx-pills__btn--prev" aria-label="Subgenurile anterioare"><svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 19l-7-7 7-7"/></svg></button>
            <div id="subgenresPills" class="cx-genres">
                <button type="button" class="genre-pill active" data-subgenre="">Toate</button>
            </div>
            <button type="button" class="cx-pills__btn cx-pills__btn--next" aria-label="Mai multe subgenuri"><svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
        </div>
    </div>
</section>

<!-- Promoted events of this genre (category-promoted events tagged with the genre) -->
<section id="categoryFeaturedSection" class="cx-feat hidden" aria-labelledby="categoryFeaturedTitle">
    <img id="categoryFeaturedBg" class="cx-feat__bg" src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="" aria-hidden="true">
    <div class="cx-feat__shade"></div>
    <div class="cx-feat__glow"></div>
    <div class="cx-wrap cx-feat__inner">
        <div class="cx-feat__head">
            <h2 id="categoryFeaturedTitle" class="cx-feat__title">Nu rata aceste evenimente</h2>
            <span class="cx-feat__label">Promovat</span>
        </div>
        <div id="categoryFeaturedEvents" class="cx-feat__list"></div>
        <div id="categoryFeaturedDots" class="cx-feat__dots" aria-hidden="true"></div>
    </div>
</section>

<!-- Featured Artists -->
<section class="py-10 bg-white border-b border-border" id="artistsSection">
    <div class="px-4 mx-auto max-w-7xl">
        <h2 class="mb-6 text-xl font-bold text-secondary">Artisti populari in acest gen</h2>
        <div class="flex gap-4 px-4 pb-4 -mx-4 overflow-x-auto" style="scrollbar-width: none;" id="artistsScroll">
            <!-- Artists will be loaded dynamically -->
            <div class="flex-shrink-0 w-32">
                <div class="w-20 h-20 mx-auto mb-3 rounded-full skeleton"></div>
                <div class="w-16 mx-auto skeleton skeleton-text"></div>
            </div>
            <div class="flex-shrink-0 w-32">
                <div class="w-20 h-20 mx-auto mb-3 rounded-full skeleton"></div>
                <div class="w-16 mx-auto skeleton skeleton-text"></div>
            </div>
            <div class="flex-shrink-0 w-32">
                <div class="w-20 h-20 mx-auto mb-3 rounded-full skeleton"></div>
                <div class="w-16 mx-auto skeleton skeleton-text"></div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/gift-card-ui.php'; ?>
<?= amb_gc_promo('strip', ['src' => 'listare-banda']) ?>

<!-- Mobile Filters Button -->
<section class="sticky top-[72px] z-20 py-3 bg-white border-b border-gray-200 shadow-sm lg:hidden">
    <div class="flex items-center justify-between gap-3 px-4">
        <button onclick="openGenreFiltersDrawer()" class="flex items-center gap-2 px-4 py-2.5 text-sm font-medium bg-gray-50 border border-gray-200 rounded-xl" aria-label="Deschide filtrele de căutare pentru genul <?= htmlspecialchars($pageTitle) ?>">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
            Filtre
            <span id="mobileFilterCount" class="hidden px-2 py-0.5 text-xs font-bold text-white rounded-full bg-primary">0</span>
        </button>
        <div class="flex items-center gap-3">
            <span class="text-sm text-gray-500">Sortare:</span>
            <select id="sortEventsMobile" class="px-4 py-2.5 pr-10 text-sm font-medium bg-gray-50 border border-gray-200 rounded-xl" onchange="document.getElementById('sortEvents').value = this.value; GenrePage.loadEvents();">
                <option value="date_asc">Data</option>
                <option value="popularity">Popular</option>
                <option value="price_asc">Preț ↑</option>
                <option value="price_desc">Preț ↓</option>
            </select>
        </div>
    </div>
</section>

<!-- Desktop Filters Bar -->
<section class="sticky top-[67px] z-20 py-4 bg-white border-b border-gray-200 shadow-sm hidden lg:block">
    <div class="px-4 mx-auto max-w-7xl">
        <div class="flex flex-wrap items-center gap-3">
            <select id="filterCity" class="px-4 py-2.5 pr-10 text-sm font-medium bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-primary/20 focus:border-primary" onchange="GenrePage.loadEvents()">
                <option value="">Toate orașele</option>
            </select>
            <select id="filterDate" class="px-4 py-2.5 pr-10 text-sm font-medium bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-primary/20 focus:border-primary" onchange="GenrePage.loadEvents()">
                <option value="">Oricând</option>
                <option value="today">Astăzi</option>
                <option value="tomorrow">Mâine</option>
                <option value="weekend">Weekend</option>
                <option value="this_week">Săptămâna asta</option>
                <option value="this_month">Luna asta</option>
            </select>
            <select id="filterPrice" class="px-4 py-2.5 pr-10 text-sm font-medium bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-primary/20 focus:border-primary" onchange="GenrePage.loadEvents()">
                <option value="">Orice preț</option>
                <option value="free">Gratuit</option>
                <option value="0-50">Sub 50 lei</option>
                <option value="50-100">50 - 100 lei</option>
                <option value="100-200">100 - 200 lei</option>
                <option value="200-500">200 - 500 lei</option>
                <option value="500+">Peste 500 lei</option>
            </select>
            <div class="flex items-center gap-2 ml-auto">
                <span class="text-sm text-gray-500">Sortare:</span>
                <select id="sortEvents" class="px-4 py-2.5 pr-10 text-sm font-medium bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-primary/20 focus:border-primary" onchange="GenrePage.loadEvents()">
                    <option value="date_asc">Data (aproape)</option>
                    <option value="date_desc">Data (departe)</option>
                    <option value="price_asc">Preț (mic - mare)</option>
                    <option value="price_desc">Preț (mare - mic)</option>
                    <option value="popularity">Popularitate</option>
                </select>
            </div>
        </div>
    </div>
</section>

<!-- Mobile Filters Drawer -->
<div id="genreFiltersBackdrop" class="fixed inset-0 z-[105] transition-opacity duration-300 bg-black/50 backdrop-blur-sm lg:hidden" style="opacity: 0; visibility: hidden;" onclick="closeGenreFiltersDrawer()"></div>
<div id="genreFiltersDrawer" class="fixed bottom-0 left-0 right-0 z-[110] overflow-hidden transition-transform duration-300 bg-white lg:hidden rounded-t-3xl max-h-[85vh]" style="transform: translateY(100%);">
    <div class="sticky top-0 z-10 flex items-center justify-between p-4 bg-white border-b border-gray-200">
        <h2 class="text-lg font-bold text-gray-900">Filtre</h2>
        <button onclick="closeGenreFiltersDrawer()" aria-label="Închide filtrele" class="flex items-center justify-center w-10 h-10 transition-colors bg-gray-100 rounded-full hover:bg-gray-200" aria-label="Închide filtrele">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>
    <div class="p-4 space-y-4 overflow-y-auto max-h-[60vh]">
        <div>
            <label class="block mb-2 text-sm font-medium text-gray-700">Oraș</label>
            <select id="filterCityMobile" class="w-full px-4 py-3 text-sm font-medium border border-gray-200 bg-gray-50 rounded-xl" onchange="document.getElementById('filterCity').value = this.value;">
                <option value="">Toate orașele</option>
            </select>
        </div>
        <div>
            <label class="block mb-2 text-sm font-medium text-gray-700">Dată</label>
            <select id="filterDateMobile" class="w-full px-4 py-3 text-sm font-medium border border-gray-200 bg-gray-50 rounded-xl" onchange="document.getElementById('filterDate').value = this.value;">
                <option value="">Oricând</option>
                <option value="today">Astăzi</option>
                <option value="tomorrow">Mâine</option>
                <option value="weekend">Weekend</option>
                <option value="this_week">Săptămâna asta</option>
                <option value="this_month">Luna asta</option>
            </select>
        </div>
        <div>
            <label class="block mb-2 text-sm font-medium text-gray-700">Preț</label>
            <select id="filterPriceMobile" class="w-full px-4 py-3 text-sm font-medium border border-gray-200 bg-gray-50 rounded-xl" onchange="document.getElementById('filterPrice').value = this.value;">
                <option value="">Orice preț</option>
                <option value="free">Gratuit</option>
                <option value="0-50">Sub 50 lei</option>
                <option value="50-100">50 - 100 lei</option>
                <option value="100-200">100 - 200 lei</option>
                <option value="200-500">200 - 500 lei</option>
                <option value="500+">Peste 500 lei</option>
            </select>
        </div>
    </div>
    <div class="flex gap-3 p-4 border-t border-gray-200 bg-gray-50">
        <button onclick="clearGenreFilters(); closeGenreFiltersDrawer();" class="flex-1 px-4 py-3 text-sm font-medium text-gray-700 transition-colors bg-white border border-gray-200 rounded-xl hover:bg-gray-50" aria-label="Șterge filtrele">
            Șterge filtre
        </button>
        <button onclick="GenrePage.loadEvents(); closeGenreFiltersDrawer();" class="flex-1 px-4 py-3 text-sm font-bold text-white transition-colors rounded-xl bg-primary hover:bg-primary-dark" aria-label="Aplică filtrele">
            Aplică filtre
        </button>
    </div>
</div>

<script>
function openGenreFiltersDrawer() {
    document.getElementById('genreFiltersBackdrop').style.opacity = '1';
    document.getElementById('genreFiltersBackdrop').style.visibility = 'visible';
    document.getElementById('genreFiltersDrawer').style.transform = 'translateY(0)';
    document.body.style.overflow = 'hidden';
    var fc = document.getElementById('filterCity'), fcm = document.getElementById('filterCityMobile');
    var fd = document.getElementById('filterDate'), fdm = document.getElementById('filterDateMobile');
    var fp = document.getElementById('filterPrice'), fpm = document.getElementById('filterPriceMobile');
    if (fc && fcm) fcm.value = fc.value;
    if (fd && fdm) fdm.value = fd.value;
    if (fp && fpm) fpm.value = fp.value;
}
function closeGenreFiltersDrawer() {
    document.getElementById('genreFiltersBackdrop').style.opacity = '0';
    document.getElementById('genreFiltersBackdrop').style.visibility = 'hidden';
    document.getElementById('genreFiltersDrawer').style.transform = 'translateY(100%)';
    document.body.style.overflow = '';
}
function clearGenreFilters() {
    ['filterCity', 'filterDate', 'filterPrice', 'filterCityMobile', 'filterDateMobile', 'filterPriceMobile'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) el.value = '';
    });
    document.getElementById('sortEvents').value = 'date_asc';
    var sm = document.getElementById('sortEventsMobile');
    if (sm) sm.value = 'date_asc';
    GenrePage.loadEvents();
}
</script>

<!-- Events Content -->
<section class="py-8 md:py-12 mobile:py-6">
    <div class="px-4 mx-auto max-w-7xl">
        <!-- Events Grid (grouped by month) -->
        <div id="eventsGrid" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <!-- Events will be loaded dynamically -->
            <div class="overflow-hidden bg-white border rounded-2xl border-border">
                <div class="h-48 skeleton"></div>
                <div class="p-4">
                    <div class="skeleton skeleton-title"></div>
                    <div class="w-2/3 mt-2 skeleton skeleton-text"></div>
                    <div class="w-1/2 mt-3 skeleton skeleton-text"></div>
                </div>
            </div>
            <div class="overflow-hidden bg-white border rounded-2xl border-border">
                <div class="h-48 skeleton"></div>
                <div class="p-4">
                    <div class="skeleton skeleton-title"></div>
                    <div class="w-2/3 mt-2 skeleton skeleton-text"></div>
                    <div class="w-1/2 mt-3 skeleton skeleton-text"></div>
                </div>
            </div>
            <div class="overflow-hidden bg-white border rounded-2xl border-border">
                <div class="h-48 skeleton"></div>
                <div class="p-4">
                    <div class="skeleton skeleton-title"></div>
                    <div class="w-2/3 mt-2 skeleton skeleton-text"></div>
                    <div class="w-1/2 mt-3 skeleton skeleton-text"></div>
                </div>
            </div>
            <div class="overflow-hidden bg-white border rounded-2xl border-border">
                <div class="h-48 skeleton"></div>
                <div class="p-4">
                    <div class="skeleton skeleton-title"></div>
                    <div class="w-2/3 mt-2 skeleton skeleton-text"></div>
                    <div class="w-1/2 mt-3 skeleton skeleton-text"></div>
                </div>
            </div>
        </div>

        <!-- Load More -->
        <div class="mt-12 text-center" id="loadMoreSection">
            <button id="loadMoreBtn" onclick="GenrePage.loadMore()" class="inline-flex items-center gap-2 px-8 py-4 font-bold transition-all border-2 border-primary text-primary rounded-xl hover:bg-primary hover:text-white" aria-label="Încarcă mai multe evenimente">
                Încarcă mai multe
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </button>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/featured-carousel.php'; ?>

<?php require_once __DIR__ . '/includes/gift-card-ui.php'; ?>
<?= amb_gc_grid_tile('#eventsGrid', 'grila-gen') ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
// Page controller script
$genreSlugJS = json_encode($genreSlug);
$scriptsExtra = '<script src="' . asset('assets/js/components/category-showcase.js') . '"></script>
<script src="' . asset('assets/js/pages/genre-page.js') . '"></script>
<script>document.addEventListener(\'DOMContentLoaded\', () => { GenrePage.init(' . $genreSlugJS . '); FeaturedCarousel.init({ genre: ' . $genreSlugJS . ' }); });</script>';

require_once __DIR__ . '/includes/scripts.php';
