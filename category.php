<?php
/**
 * Category / Events Listing Page
 * Based on category.html template
 *
 * Loads category data from:
 * 1. API cache (nav-cache.php) for dynamic categories from DB
 * 2. Fallback to static category-config.php for defaults
 */
$pageCacheTTL = 300; // 5 minutes
require_once __DIR__ . '/includes/page-cache.php';

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/nav-cache.php';
require_once __DIR__ . '/includes/category-config.php';

$categorySlug = $_GET['type'] ?? $_GET['slug'] ?? '';

// First try to get category from API cache (dynamic DB data)
$apiCategories = getEventCategories();
$apiCategory = null;
foreach ($apiCategories as $cat) {
    if ($cat['slug'] === $categorySlug) {
        $apiCategory = $cat;
        break;
    }
}

if ($apiCategory) {
    // Use API data (from DB)
    $pageTitle = $apiCategory['name'];
    $pageDescription = $apiCategory['description'] ?? 'Descopera evenimentele din aceasta categorie.';
    // Empty values from the admin fall back to category-config.php (image + icon).
    $categoryIcon = ($apiCategory['icon_emoji'] ?? '') ?: amb_category_fallback_icon($categorySlug);
    $categoryHeroImage = ($apiCategory['image'] ?? '') ?: getHeroImage($categorySlug, 'category');
    $categoryColor = $apiCategory['color'] ?? '#A51C30';
} else {
    // Fallback to static config file
    $categoryConfig = getCategory($categorySlug);

    if ($categoryConfig) {
        $pageTitle = $categoryConfig['name'];
        $pageDescription = $categoryConfig['description'];
        $categoryIcon = $categoryConfig['icon'];
        $categoryHeroImage = $categoryConfig['hero_image'];
        $categoryColor = $categoryConfig['color'];
    } else {
        $pageTitle = $categorySlug ? ucfirst(str_replace('-', ' ', $categorySlug)) : 'Toate evenimentele';
        $pageDescription = 'Descopera evenimentele din aceasta categorie.';
        $categoryIcon = 'ticket';
        $categoryHeroImage = getHeroImage('concerte', 'category');
        $categoryColor = '#A51C30';
    }
}

$currentPage = 'events';
$transparentHeader = false;
$cssBundle = 'listing';
$headExtra = '<link rel="stylesheet" href="' . asset('assets/css/category-showcase.css') . '">';
require_once __DIR__ . '/includes/head.php';
require_once __DIR__ . '/includes/header.php'; ?>

<!-- Hero -->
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
                <div class="cx-stat">
                    <div class="cx-stat__num" id="citiesCount">--</div>
                    <div class="cx-stat__label">de orașe</div>
                </div>
                <div class="cx-stat" id="genresStat">
                    <div class="cx-stat__num" id="genresCount">--</div>
                    <div class="cx-stat__label">genuri</div>
                </div>
            </div>
            <div class="cx-hero__media">
                <img id="categoryBanner" src="<?= htmlspecialchars($categoryHeroImage) ?>" alt="<?= htmlspecialchars($pageTitle) ?>" width="1536" height="1024" fetchpriority="high">
            </div>
        </div>
        <div id="genresSection" class="cx-pills" data-cx-pills>
            <button type="button" class="cx-pills__btn cx-pills__btn--prev" aria-label="Stilurile anterioare"><svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 19l-7-7 7-7"/></svg></button>
            <div id="genresPills" class="cx-genres">
                <button type="button" class="genre-pill active" data-genre="">Toate</button>
            </div>
            <button type="button" class="cx-pills__btn cx-pills__btn--next" aria-label="Mai multe stiluri"><svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
        </div>
    </div>
</section>

<!-- Promoted events (is_category_featured): 1 = billboard, 2 = pair, 3 = big + two (rotating), 4+ = grid -->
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

<?php require_once __DIR__ . '/includes/gift-card-ui.php'; ?>
<?= amb_gc_promo('strip', ['src' => 'listare-banda']) ?>

<!-- Mobile Filters Button -->
<section class="sticky top-[72px] z-20 py-3 bg-white border-b border-gray-200 shadow-sm lg:hidden">
    <div class="flex items-center justify-between gap-3 px-4">
        <button onclick="openCatFiltersDrawer()" class="flex items-center gap-2 px-4 py-2.5 text-sm font-medium bg-gray-50 border border-gray-200 rounded-xl"  aria-label="Deschide filtrele">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
            Filtre
            <span id="mobileFilterCount" class="hidden px-2 py-0.5 text-xs font-bold text-white rounded-full bg-primary">0</span>
        </button>
        <div class="flex items-center gap-3">
            <span class="text-sm text-gray-500">Sortare:</span>
            
            <select id="sortEventsMobile" class="px-4 py-2.5 pr-10 text-sm font-medium bg-gray-50 border border-gray-200 rounded-xl" onchange="document.getElementById('sortEvents').value = this.value; CategoryPage.loadEvents();">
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
            <select id="filterCity" class="px-4 py-2.5 pr-10 text-sm font-medium bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-primary/20 focus:border-primary">
                <option value="">Toate orașele</option>
            </select>
            <select id="filterDate" class="px-4 py-2.5 pr-10 text-sm font-medium bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-primary/20 focus:border-primary">
                <option value="">Oricând</option>
                <option value="today">Astăzi</option>
                <option value="tomorrow">Mâine</option>
                <option value="weekend">Weekend</option>
                <option value="this_week">Săptămâna aceasta</option>
                <option value="this_month">Luna aceasta</option>
                <option value="next_month">Luna viitoare</option>
            </select>
            <select id="filterPrice" class="px-4 py-2.5 pr-10 text-sm font-medium bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-primary/20 focus:border-primary">
                <option value="">Orice preț</option>
                <option value="0-50">Sub 50 lei</option>
                <option value="50-100">50 - 100 lei</option>
                <option value="100-200">100 - 200 lei</option>
                <option value="200-500">200 - 500 lei</option>
                <option value="500-">Peste 500 lei</option>
            </select>
            <div class="flex items-center gap-2 ml-auto">
                <span class="text-sm text-gray-500">Sortare:</span>
                <select id="sortEvents" class="px-4 py-2.5 pr-10 text-sm font-medium bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-primary/20 focus:border-primary">
                    <option value="date_asc">Data (aproape)</option>
                    <option value="date_desc">Data (departe)</option>
                    <option value="price_asc">Preț (mic)</option>
                    <option value="price_desc">Preț (mare)</option>
                    <option value="popularity">Popularitate</option>
                </select>
            </div>
        </div>
    </div>
</section>

<!-- Mobile Filters Drawer -->
<div id="catFiltersBackdrop" class="fixed inset-0 z-[105] transition-opacity duration-300 bg-black/50 backdrop-blur-sm lg:hidden" style="opacity: 0; visibility: hidden;" onclick="closeCatFiltersDrawer()"></div>
<div id="catFiltersDrawer" class="fixed bottom-0 left-0 right-0 z-[110] overflow-hidden transition-transform duration-300 bg-white lg:hidden rounded-t-3xl max-h-[85vh]" style="transform: translateY(100%);">
    <div class="sticky top-0 z-10 flex items-center justify-between p-4 bg-white border-b border-gray-200">
        <h2 class="text-lg font-bold text-gray-900">Filtre</h2>
        <button onclick="closeCatFiltersDrawer()" aria-label="Închide filtrele" class="flex items-center justify-center w-10 h-10 transition-colors bg-gray-100 rounded-full hover:bg-gray-200" aria-label="Închide filtrele">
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
                <option value="this_week">Săptămâna aceasta</option>
                <option value="this_month">Luna aceasta</option>
                <option value="next_month">Luna viitoare</option>
            </select>
        </div>
        <div>
            <label class="block mb-2 text-sm font-medium text-gray-700">Preț</label>
            <select id="filterPriceMobile" class="w-full px-4 py-3 text-sm font-medium border border-gray-200 bg-gray-50 rounded-xl" onchange="document.getElementById('filterPrice').value = this.value;">
                <option value="">Orice preț</option>
                <option value="0-50">Sub 50 lei</option>
                <option value="50-100">50 - 100 lei</option>
                <option value="100-200">100 - 200 lei</option>
                <option value="200-500">200 - 500 lei</option>
                <option value="500-">Peste 500 lei</option>
            </select>
        </div>
    </div>
    <div class="flex gap-3 p-4 border-t border-gray-200 bg-gray-50">
        <button onclick="clearCatFilters(); closeCatFiltersDrawer();" class="flex-1 px-4 py-3 text-sm font-medium text-gray-700 transition-colors bg-white border border-gray-200 rounded-xl hover:bg-gray-50" aria-label="Șterge filtre">
            Șterge filtre
        </button>
        <button onclick="CategoryPage.loadEvents(); closeCatFiltersDrawer();" class="flex-1 px-4 py-3 text-sm font-bold text-white transition-colors rounded-xl bg-primary hover:bg-primary-dark" aria-label="Aplică filtre">
            Aplică filtre
        </button>
    </div>
</div>

<script>
function openCatFiltersDrawer() {
    document.getElementById('catFiltersBackdrop').style.opacity = '1';
    document.getElementById('catFiltersBackdrop').style.visibility = 'visible';
    document.getElementById('catFiltersDrawer').style.transform = 'translateY(0)';
    document.body.style.overflow = 'hidden';
    document.getElementById('filterCityMobile').value = document.getElementById('filterCity').value;
    document.getElementById('filterDateMobile').value = document.getElementById('filterDate').value;
    document.getElementById('filterPriceMobile').value = document.getElementById('filterPrice').value;
}
function closeCatFiltersDrawer() {
    document.getElementById('catFiltersBackdrop').style.opacity = '0';
    document.getElementById('catFiltersBackdrop').style.visibility = 'hidden';
    document.getElementById('catFiltersDrawer').style.transform = 'translateY(100%)';
    document.body.style.overflow = '';
}
function clearCatFilters() {
    document.getElementById('filterCity').value = '';
    document.getElementById('filterDate').value = '';
    document.getElementById('filterPrice').value = '';
    document.getElementById('filterCityMobile').value = '';
    document.getElementById('filterDateMobile').value = '';
    document.getElementById('filterPriceMobile').value = '';
    CategoryPage.loadEvents();
}
</script>

<!-- Events Content -->
<section class="py-8 md:py-12 mobile:py-6">
    <div class="px-4 mx-auto max-w-7xl">
        <!-- Events Grid -->
        <div id="eventsGrid" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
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

        <!-- Pagination -->
        <div id="pagination" class="flex items-center justify-center gap-2 mt-12"></div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/featured-carousel.php'; ?>

<?php require_once __DIR__ . '/includes/gift-card-ui.php'; ?>
<?= amb_gc_grid_tile('#eventsGrid', 'grila-categorie') ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
// Page controller script
$categorySlugJS = json_encode($categorySlug);
$scriptsExtra = '<script src="' . asset('assets/js/components/category-showcase.js') . '"></script>
<script src="' . asset('assets/js/pages/category-page.js') . '"></script>
<script>document.addEventListener(\'DOMContentLoaded\', () => { CategoryPage.init(' . $categorySlugJS . '); FeaturedCarousel.init({ category: ' . $categorySlugJS . ' }); });</script>';

require_once __DIR__ . '/includes/scripts.php';
