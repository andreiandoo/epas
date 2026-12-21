<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\PublicApi\SeatingController;
use App\Http\Controllers\Api\PublicDataController;
use App\Http\Controllers\Api\AffiliateController;
use App\Http\Controllers\Api\TrackingController;
use App\Http\Controllers\Api\PlatformTrackingController;
use App\Http\Controllers\Api\MarketplaceTrackingController;
use App\Http\Controllers\Api\TicketTemplateController;
use App\Http\Controllers\Api\InviteController;
use App\Http\Controllers\Api\InsuranceController;
use App\Http\Controllers\Api\AccountingController;
use App\Http\Controllers\Api\EFacturaController;
use App\Http\Controllers\Api\WhatsAppController;
use App\Http\Controllers\Api\MicroservicesController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Api\FeatureFlagController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\TenantClient\DomainVerificationController;
use App\Http\Controllers\Api\TenantClient\PackageController;
use App\Http\Controllers\Api\TenantClient\BootstrapController;
use App\Http\Controllers\Api\TenantClient\EventsController;
use App\Http\Controllers\Api\TenantClient\AuthController;
use App\Http\Controllers\Api\TenantClient\AccountController;
use App\Http\Controllers\Api\TenantClient\CartController;
use App\Http\Controllers\Api\TenantClient\CheckoutController;
use App\Http\Controllers\Api\TenantClient\DemoCheckoutController;
use App\Http\Controllers\Api\TenantClient\LeisureController;
use App\Http\Controllers\Api\TenantClient\OperatorController;
use App\Http\Controllers\Api\TenantClient\SubscriptionController;
use App\Http\Controllers\Api\TenantClient\CustomerAccountController as TenantAccountController;
use App\Http\Controllers\Api\TenantClient\AdminController;
use App\Http\Controllers\Api\TenantClient\ThemeController;
use App\Http\Controllers\Api\TenantClient\PagesController;
use App\Http\Controllers\Api\TenantClient\CookieConsentController;
use App\Http\Controllers\Api\TenantClient\BlogController;
use App\Http\Controllers\Api\TenantClient\ShopProductController;
use App\Http\Controllers\Api\TenantClient\ShopCartController;
use App\Http\Controllers\Api\TenantClient\ShopOrderController;
use App\Http\Controllers\Api\TenantClient\ShopReviewController;
use App\Http\Controllers\Api\TenantClient\ShopEventProductController;
use App\Http\Controllers\Api\TenantClient\ShopCheckoutController;
use App\Http\Controllers\Api\TenantClient\ShopWishlistController;
use App\Http\Controllers\Api\TenantClient\ShopStockAlertController;
use App\Http\Controllers\Api\TenantClient\GamificationController;
use App\Http\Controllers\Api\TenantClient\AffiliateController as TenantClientAffiliateController;
use App\Http\Controllers\Api\TenantClient\TaxController;
use App\Http\Controllers\Api\DocSearchController;
use App\Http\Controllers\Api\TenantClientController;

/*
|--------------------------------------------------------------------------
| Tenant Client Public API (for tenant domains)
|--------------------------------------------------------------------------
|
| Public endpoints called by tenant SPA - no auth required
| CORS enabled for tenant domains
|
*/

// Site-urile de tenant găzduite de noi (resources/tenant-sites): configurația după host.
// Se cere server-side, de pe serverul site-urilor, cu cache de un minut acolo.
Route::get('/tenant-site/config', [\App\Http\Controllers\Api\TenantSiteController::class, 'config'])
    ->middleware('throttle:600,1')
    ->name('api.tenant-site.config');
Route::get('/tenant-site/demos', [\App\Http\Controllers\Api\TenantSiteController::class, 'demos'])
    ->middleware('throttle:600,1')
    ->name('api.tenant-site.demos');

Route::prefix('tenant-client')->middleware(['throttle:120,1', 'tenant.client.cors', \App\Http\Middleware\TenantClientLocale::class])->group(function () {
    // Handle OPTIONS preflight requests
    Route::options('/{any}', fn () => response('', 200))
        ->where('any', '.*')
        ->name('api.tenant-client-public.options');

    Route::get('/config', [TenantClientController::class, 'config'])
        ->name('api.tenant-client-public.config');

    Route::get('/events', [TenantClientController::class, 'events'])
        ->name('api.tenant-client-public.events');

    Route::get('/events/featured', [TenantClientController::class, 'featuredEvents'])
        ->name('api.tenant-client-public.events.featured');

    Route::get('/events/past', [EventsController::class, 'pastEvents'])
        ->name('api.tenant-client-public.events.past');

    Route::get('/events/{slug}', [TenantClientController::class, 'event'])
        ->name('api.tenant-client-public.event');
    // Programul unui festival: zile, scene, cine cântă unde și când (site-urile de tenant)
    Route::get('/events/{slug}/lineup', [\App\Http\Controllers\Api\TenantClient\FestivalLineupController::class, 'show'])
        ->name('api.tenant-client-public.event.lineup');
    // Galele de lupte: fight card-ul unei gale și luptătorii tenantului
    Route::get('/events/{slug}/fight-card', [\App\Http\Controllers\Api\TenantClient\FightCardController::class, 'show'])
        ->name('api.tenant-client-public.event.fight-card');
    Route::get('/fighters', [\App\Http\Controllers\Api\TenantClient\FightCardController::class, 'fighters'])
        ->name('api.tenant-client-public.fighters');
    // Agenții de artiști: rosterul, pagina unui artist (cu concertele lui) și cererile de booking
    Route::get('/roster', [\App\Http\Controllers\Api\TenantClient\RosterController::class, 'index'])
        ->name('api.tenant-client-public.roster');
    Route::get('/roster/{slug}', [\App\Http\Controllers\Api\TenantClient\RosterController::class, 'show'])
        ->name('api.tenant-client-public.roster.show');
    Route::post('/booking-requests', [\App\Http\Controllers\Api\TenantClient\RosterController::class, 'booking'])
        ->middleware('throttle:5,1')->name('api.tenant-client-public.booking-requests');
    // Newsletterul tenantului (fanii unui artist …): abonare din site, dezabonare din linkul din email
    Route::post('/newsletter/subscribe', [\App\Http\Controllers\Api\TenantClient\NewsletterController::class, 'subscribe'])
        ->middleware('throttle:8,1')->name('api.tenant-client-public.newsletter.subscribe');
    Route::post('/newsletter/unsubscribe', [\App\Http\Controllers\Api\TenantClient\NewsletterController::class, 'unsubscribe'])
        ->middleware('throttle:20,1')->name('api.tenant-client-public.newsletter.unsubscribe');

    Route::get('/categories', [TenantClientController::class, 'categories'])
        ->name('api.tenant-client-public.categories');

    // Checkout DEMO (site-uri de test): creează comandă + inițiază plata simulată
    Route::post('/demo-checkout', [DemoCheckoutController::class, 'store'])
        ->name('api.tenant-client-public.demo-checkout');
    Route::post('/demo-checkout/quote', [DemoCheckoutController::class, 'quote'])
        ->name('api.tenant-client-public.demo-checkout.quote');

    // Contul de client + descărcarea biletelor pentru site-urile demo (adrese proprii:
    // /account/orders și /account/tickets există de două ori mai jos, cu răspunsuri diferite)
    Route::get('/storefront/orders', [\App\Http\Controllers\Api\TenantClient\DemoStorefrontController::class, 'orders'])
        ->name('api.tenant-client-public.storefront.orders');
    Route::get('/storefront/orders/{id}', [\App\Http\Controllers\Api\TenantClient\DemoStorefrontController::class, 'order'])
        ->whereNumber('id')->name('api.tenant-client-public.storefront.order');
    Route::get('/storefront/tickets', [\App\Http\Controllers\Api\TenantClient\DemoStorefrontController::class, 'tickets'])
        ->name('api.tenant-client-public.storefront.tickets');
    Route::get('/storefront/tickets.pdf', [\App\Http\Controllers\Api\TenantClient\DemoStorefrontController::class, 'ticketsPdf'])
        ->name('api.tenant-client-public.storefront.tickets-pdf');
    Route::post('/storefront/password-link', [\App\Http\Controllers\Api\TenantClient\DemoStorefrontController::class, 'passwordLink'])
        ->middleware('throttle:6,1')->name('api.tenant-client-public.storefront.password-link');
    Route::post('/storefront/password-set', [\App\Http\Controllers\Api\TenantClient\DemoStorefrontController::class, 'passwordSet'])
        ->middleware('throttle:10,1')->name('api.tenant-client-public.storefront.password-set');

    // Rezumat comandă pentru pagina de confirmare (thank-you)
    Route::get('/order-summary', [TenantClientController::class, 'orderSummary'])
        ->name('api.tenant-client-public.order-summary');

    // Planuri de abonament active
    Route::get('/subscriptions', [TenantClientController::class, 'subscriptions'])
        ->name('api.tenant-client-public.subscriptions');

    // Achiziție + gestionare abonamente client (necesită bearer token)
    Route::post('/subscribe', [SubscriptionController::class, 'store'])
        ->name('api.tenant-client-public.subscribe');
    Route::get('/my-subscriptions', [SubscriptionController::class, 'mine'])
        ->name('api.tenant-client-public.my-subscriptions');
    Route::post('/subscriptions/{id}/redeem', [SubscriptionController::class, 'redeem'])
        ->name('api.tenant-client-public.subscriptions.redeem');

    // Metode de plată disponibile (inclusiv card cultural dacă Netopia activ)
    Route::get('/payment-methods', [TenantClientController::class, 'paymentMethods'])
        ->name('api.tenant-client-public.payment-methods');

    // Cont client tenant (necesită bearer CustomerToken)
    Route::get('/account/stats', [TenantAccountController::class, 'stats'])->name('api.tenant-client-public.account.stats');
    Route::get('/account/orders', [TenantAccountController::class, 'orders'])->name('api.tenant-client-public.account.orders');
    Route::get('/account/orders/{id}', [TenantAccountController::class, 'orderDetail'])->name('api.tenant-client-public.account.order');
    Route::get('/account/tickets', [TenantAccountController::class, 'tickets'])->name('api.tenant-client-public.account.tickets');
    Route::post('/account/profile', [TenantAccountController::class, 'updateProfile'])->name('api.tenant-client-public.account.profile');
    Route::post('/account/avatar', [TenantAccountController::class, 'updateAvatar'])->name('api.tenant-client-public.account.avatar');
    Route::delete('/account/avatar', [TenantAccountController::class, 'deleteAvatar'])->name('api.tenant-client-public.account.avatar.delete');
    Route::post('/account/password', [TenantAccountController::class, 'changePassword'])->name('api.tenant-client-public.account.password');
    Route::post('/account/delete', [TenantAccountController::class, 'deleteAccount'])->name('api.tenant-client-public.account.delete');
    Route::get('/account/favorites', [TenantAccountController::class, 'favorites'])->name('api.tenant-client-public.account.favorites');
    Route::post('/account/favorites/toggle', [TenantAccountController::class, 'toggleFavorite'])->name('api.tenant-client-public.account.favorites.toggle');
    Route::get('/account/reviews', [TenantAccountController::class, 'reviews'])->name('api.tenant-client-public.account.reviews');
    Route::get('/account/reviews/eligible', [TenantAccountController::class, 'reviewsEligible'])->name('api.tenant-client-public.account.reviews.eligible');
    Route::post('/account/reviews', [TenantAccountController::class, 'submitReview'])->name('api.tenant-client-public.account.reviews.submit');
    Route::get('/account/notifications', [TenantAccountController::class, 'notifications'])->name('api.tenant-client-public.account.notifications');
    Route::get('/account/beneficiaries', [TenantAccountController::class, 'beneficiaries'])->name('api.tenant-client-public.account.beneficiaries');
    Route::post('/account/beneficiaries', [TenantAccountController::class, 'addBeneficiary'])->name('api.tenant-client-public.account.beneficiaries.add');
    Route::delete('/account/beneficiaries/{id}', [TenantAccountController::class, 'removeBeneficiary'])->name('api.tenant-client-public.account.beneficiaries.remove');
    Route::get('/account/payment-methods', [TenantAccountController::class, 'paymentMethods'])->name('api.tenant-client-public.account.payment-methods');
    Route::post('/account/payment-methods', [TenantAccountController::class, 'addPaymentMethod'])->name('api.tenant-client-public.account.payment-methods.add');
    Route::post('/account/payment-methods/{id}/default', [TenantAccountController::class, 'setDefaultPaymentMethod'])->name('api.tenant-client-public.account.payment-methods.default');
    Route::delete('/account/payment-methods/{id}', [TenantAccountController::class, 'removePaymentMethod'])->name('api.tenant-client-public.account.payment-methods.remove');
    Route::get('/account/gift-cards', [TenantAccountController::class, 'giftCards'])->name('api.tenant-client-public.account.gift-cards');
    Route::post('/account/gift-cards/redeem', [TenantAccountController::class, 'redeemGiftCard'])->name('api.tenant-client-public.account.gift-cards.redeem');
    Route::post('/account/gift-cards/purchase', [TenantAccountController::class, 'purchaseGiftCard'])->name('api.tenant-client-public.account.gift-cards.purchase');
    Route::get('/gift-cards/{code}', [TenantAccountController::class, 'checkGiftCard'])->middleware('throttle:20,1')->name('api.tenant-client-public.gift-cards.check');

    // Leisure public (tenant_type=leisure). 404 pentru orice alt tenant, deci
    // nu schimbă nimic pentru tenanții existenți. Consumate de storefront-ul
    // starter-kit (kind `leisure`): catalog, calendar, slot-uri, închirieri.
    Route::get('/leisure/bookables', [LeisureController::class, 'bookables'])
        ->name('api.tenant-client-public.leisure.bookables');
    Route::get('/leisure/availability', [LeisureController::class, 'availability'])
        ->name('api.tenant-client-public.leisure.availability');
    Route::get('/leisure/slots', [LeisureController::class, 'slots'])
        ->name('api.tenant-client-public.leisure.slots');
    Route::get('/leisure/rentals', [LeisureController::class, 'rentals'])
        ->name('api.tenant-client-public.leisure.rentals');

    // Operator panel for a leisure tenant's OWN site (parc.tixello.ro/operator),
    // the tenant-scoped counterpart of Ambilet's /organizator/leisure-*. Login is
    // public and tenant-scoped; everything after it needs the Sanctum token it
    // returns, and the tenant is derived from that token, never from a param.
    Route::post('/operator/login', [OperatorController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('api.tenant-client-public.operator.login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/operator/me', [OperatorController::class, 'me'])
            ->name('api.tenant-client-public.operator.me');
        Route::post('/operator/logout', [OperatorController::class, 'logout'])
            ->name('api.tenant-client-public.operator.logout');
        Route::get('/operator/dashboard', [OperatorController::class, 'dashboard'])
            ->name('api.tenant-client-public.operator.dashboard');

        // Cashier shift — every POS sale is stamped with the open one.
        Route::get('/operator/cashier', [OperatorController::class, 'cashierCurrent'])
            ->name('api.tenant-client-public.operator.cashier');
        Route::post('/operator/cashier/open', [OperatorController::class, 'cashierOpen'])
            ->name('api.tenant-client-public.operator.cashier.open');
        Route::post('/operator/cashier/close', [OperatorController::class, 'cashierClose'])
            ->name('api.tenant-client-public.operator.cashier.close');

        // POS
        Route::get('/operator/catalog', [OperatorController::class, 'catalog'])
            ->name('api.tenant-client-public.operator.catalog');
        Route::post('/operator/sale', [OperatorController::class, 'sale'])
            ->middleware('throttle:120,1')
            ->name('api.tenant-client-public.operator.sale');

        // Check-in
        Route::post('/operator/scan', [OperatorController::class, 'scan'])
            ->middleware('throttle:600,1')
            ->name('api.tenant-client-public.operator.scan');

        // Rentals
        Route::get('/operator/rentals', [OperatorController::class, 'rentals'])
            ->name('api.tenant-client-public.operator.rentals');
        Route::post('/operator/rentals/start', [OperatorController::class, 'rentalStart'])
            ->name('api.tenant-client-public.operator.rentals.start');
        Route::post('/operator/rentals/{rental}/end', [OperatorController::class, 'rentalEnd'])
            ->whereNumber('rental')
            ->name('api.tenant-client-public.operator.rentals.end');
    });

    // Sold puncte pentru skin-ul demo (auth via CustomerToken) — path distinct
    // ca să nu intre în conflict cu /gamification/balance (api_token) din grupul SPA.
    Route::get('/gamification-balance', [GamificationController::class, 'skinBalance'])
        ->name('api.tenant-client-public.gamification.skin-balance');
    Route::get('/gamification-history', [GamificationController::class, 'skinHistory'])
        ->name('api.tenant-client-public.gamification.skin-history');

    Route::get('/artists', [TenantClientController::class, 'artists'])
        ->name('api.tenant-client-public.artists');

    Route::get('/artists/{slug}', [TenantClientController::class, 'artist'])
        ->name('api.tenant-client-public.artist');

    Route::get('/pages/terms', [TenantClientController::class, 'terms'])
        ->name('api.tenant-client-public.pages.terms');

    Route::get('/pages/privacy', [TenantClientController::class, 'privacy'])
        ->name('api.tenant-client-public.pages.privacy');

    Route::get('/pages/{slug}', [TenantClientController::class, 'page'])
        ->name('api.tenant-client-public.pages.show');

    // Theme API
    Route::get('/theme', [ThemeController::class, 'show'])
        ->name('api.tenant-client-public.theme');
    Route::get('/theme/fonts', [ThemeController::class, 'fonts'])
        ->name('api.tenant-client-public.theme.fonts');

    // Pages API (page builder)
    Route::get('/builder/pages', [PagesController::class, 'index'])
        ->name('api.tenant-client-public.builder.pages');
    Route::get('/builder/pages/{slug}', [PagesController::class, 'show'])
        ->name('api.tenant-client-public.builder.pages.show');
    Route::get('/builder/blocks', [PagesController::class, 'blocks'])
        ->name('api.tenant-client-public.builder.blocks');
});

/*
|--------------------------------------------------------------------------
| Documentation Search API (Public - no auth required)
|--------------------------------------------------------------------------
*/

Route::prefix('docs')->group(function () {
    Route::get('/autocomplete', [DocSearchController::class, 'autocomplete'])->name('api.docs.autocomplete');
    Route::get('/search', [DocSearchController::class, 'search'])->name('api.docs.search');
    Route::get('/suggestions', [DocSearchController::class, 'suggestions'])->name('api.docs.suggestions');
});

/*
|--------------------------------------------------------------------------
| Public Data API Routes (for WordPress/external integrations)
|--------------------------------------------------------------------------
|
| Secured with API key authentication
|
*/

Route::prefix('v1/public')->middleware(['api.key'])->group(function () {
    Route::get('/data', [PublicDataController::class, 'data'])->name('api.public.data');
    Route::get('/stats', [PublicDataController::class, 'stats'])->name('api.public.stats');
    Route::get('/venues', [PublicDataController::class, 'venues'])->name('api.public.venues');
    Route::get('/venues/{slug}', [PublicDataController::class, 'venue'])->name('api.public.venue');
    Route::get('/venue-types', [PublicDataController::class, 'venueTypes'])->name('api.public.venue-types');
    Route::get('/artists', [PublicDataController::class, 'artists'])->name('api.public.artists');
    Route::get('/artists/{slug}', [PublicDataController::class, 'artist'])->name('api.public.artist');
    Route::get('/artists/{slug}/stats', [PublicDataController::class, 'artistStats'])->name('api.public.artist.stats');
    Route::get('/artists/{slug}/youtube', [PublicDataController::class, 'artistYoutubeStats'])->name('api.public.artist.youtube');
    Route::get('/artists/{slug}/spotify', [PublicDataController::class, 'artistSpotifyStats'])->name('api.public.artist.spotify');
    Route::get('/tenants', [PublicDataController::class, 'tenants'])->name('api.public.tenants');
    Route::get('/tenants/{slug}', [PublicDataController::class, 'tenant'])->name('api.public.tenant');
    Route::get('/summary', [PublicDataController::class, 'summary'])->name('api.public.summary');
    Route::get('/venues-map', [PublicDataController::class, 'venuesMap'])->name('api.public.venues-map');
    Route::get('/events', [PublicDataController::class, 'events'])->name('api.public.events');
    Route::get('/events/{slug}', [PublicDataController::class, 'event'])->name('api.public.event');

    // Changelog API - for tixello.com integration
    Route::prefix('changelog')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\ChangelogController::class, 'index'])->name('api.public.changelog');
        Route::get('/summary', [\App\Http\Controllers\Api\ChangelogController::class, 'summary'])->name('api.public.changelog.summary');
        Route::get('/grouped', [\App\Http\Controllers\Api\ChangelogController::class, 'grouped'])->name('api.public.changelog.grouped');
        Route::get('/modules', [\App\Http\Controllers\Api\ChangelogController::class, 'modules'])->name('api.public.changelog.modules');
        Route::get('/{hash}', [\App\Http\Controllers\Api\ChangelogController::class, 'show'])->name('api.public.changelog.show');
    });
});

/*
|--------------------------------------------------------------------------
| Public Analytics API — for partner integrations (Etapa B)
|--------------------------------------------------------------------------
|
| Live analytics endpoints for artist + venue dashboards. Behind the
| existing api.key middleware but with an explicit scope requirement
| (read.analytics.artist / read.analytics.venue) and the per-key rate
| limiter registered on 'apikey' (falls back to 60/min).
|
| All PII (buyer names/emails/birth dates) is masked in the service
| layer before it leaves the platform — see App\Support\PiiMask.
|
| Legacy /v1/public routes above stay untouched. New keys generated
| with the analytics scopes only reach this group; legacy keys with
| NULL scopes column also pass (VerifyApiKey short-circuits scope
| enforcement when the key predates the scope column).
|
*/
Route::prefix('v1/public/analytics/artists')
    ->middleware(['api.key:read.analytics.artist', 'throttle:apikey'])
    ->group(function () {
        $ctrl = \App\Http\Controllers\Api\PublicAnalytics\ArtistAnalyticsController::class;
        Route::get('/{artist}/overview', [$ctrl, 'overview'])->name('api.public.analytics.artists.overview');
        Route::get('/{artist}/audience', [$ctrl, 'audience'])->name('api.public.analytics.artists.audience');
        Route::get('/{artist}/performance', [$ctrl, 'performance'])->name('api.public.analytics.artists.performance');
        Route::get('/{artist}/upcoming', [$ctrl, 'upcoming'])->name('api.public.analytics.artists.upcoming');
    });

Route::prefix('v1/public/analytics/venues')
    ->middleware(['api.key:read.analytics.venue', 'throttle:apikey'])
    ->group(function () {
        $ctrl = \App\Http\Controllers\Api\PublicAnalytics\VenueAnalyticsController::class;
        Route::get('/{venue}/overview', [$ctrl, 'overview'])->name('api.public.analytics.venues.overview');
        Route::get('/{venue}/events', [$ctrl, 'events'])->name('api.public.analytics.venues.events');
        Route::get('/{venue}/revenue', [$ctrl, 'revenue'])->name('api.public.analytics.venues.revenue');
        Route::get('/{venue}/audience', [$ctrl, 'audience'])->name('api.public.analytics.venues.audience');
        Route::get('/{venue}/programming', [$ctrl, 'programming'])->name('api.public.analytics.venues.programming');
        Route::get('/{venue}/actions', [$ctrl, 'actions'])->name('api.public.analytics.venues.actions');
        Route::get('/{venue}/forecast', [$ctrl, 'forecast'])->name('api.public.analytics.venues.forecast');
        Route::post('/{venue}/simulate', [$ctrl, 'simulate'])->name('api.public.analytics.venues.simulate');
    });

/*
|--------------------------------------------------------------------------
| Seating API Routes - Public
|--------------------------------------------------------------------------
|
| Public-facing seating APIs with rate limiting and session management
|
*/

// Public Ticket Status API (no auth, rate limited)
Route::get('/public/ticket/{code}', [\App\Http\Controllers\Api\PublicApi\TicketStatusController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('api.public.ticket.status');

Route::prefix('public')->middleware(['seating.session'])->group(function () {

    // Get seating layout and metadata for an event
    Route::get('/events/{eventId}/seating', [SeatingController::class, 'getSeating'])
        ->name('api.seating.get-layout')
        ->middleware('throttle:seating_query');

    // Get seat availability and pricing
    Route::get('/events/{eventId}/seats', [SeatingController::class, 'getSeats'])
        ->name('api.seating.get-seats')
        ->middleware('throttle:seating_query');

    // Hold seats for session (10 minute TTL)
    Route::post('/seats/hold', [SeatingController::class, 'holdSeats'])
        ->name('api.seating.hold')
        ->middleware('throttle:seating_hold');

    // Release held seats
    Route::delete('/seats/hold', [SeatingController::class, 'releaseSeats'])
        ->name('api.seating.release')
        ->middleware('throttle:seating_release');

    // Confirm purchase (mark as sold)
    Route::post('/seats/confirm', [SeatingController::class, 'confirmPurchase'])
        ->name('api.seating.confirm')
        ->middleware('throttle:seating_confirm');

    // Get session's current holds
    Route::get('/seats/holds', [SeatingController::class, 'getSessionHolds'])
        ->name('api.seating.get-holds')
        ->middleware('throttle:seating_query');
});

/*
|--------------------------------------------------------------------------
| Affiliate Tracking API Routes
|--------------------------------------------------------------------------
|
| API endpoints for affiliate tracking and management
|
*/

// Closed except track-click, used by tenant sites (audit, family A).
Route::prefix('affiliates')->middleware(['throttle:api'])->group(function () {
    // Tenant admin endpoints
    Route::post('/', [AffiliateController::class, 'store'])
        ->middleware('marketplace.closed')->name('api.affiliates.create');

    Route::get('/{id}/dashboard', [AffiliateController::class, 'dashboard'])
        ->middleware('marketplace.closed')->name('api.affiliates.dashboard');

    Route::get('/{id}/export', [AffiliateController::class, 'export'])
        ->middleware('marketplace.closed')->name('api.affiliates.export');

    // Affiliate self-service endpoint
    Route::get('/me', [AffiliateController::class, 'me'])
        ->middleware('marketplace.closed')->name('api.affiliates.me');

    // Tracking endpoints
    Route::post('/track-click', [AffiliateController::class, 'trackClick'])
        ->name('api.affiliates.track-click');

    Route::post('/attribute-order', [AffiliateController::class, 'attributeOrder'])
        ->middleware('marketplace.closed')->name('api.affiliates.attribute-order');

    Route::post('/confirm-order', [AffiliateController::class, 'confirmOrder'])
        ->middleware('marketplace.closed')->name('api.affiliates.confirm-order');

    Route::post('/approve-order', [AffiliateController::class, 'approveOrder'])
        ->middleware('marketplace.closed')->name('api.affiliates.approve-order');

    Route::post('/reverse-order', [AffiliateController::class, 'reverseOrder'])
        ->middleware('marketplace.closed')->name('api.affiliates.reverse-order');
});

/*
|--------------------------------------------------------------------------
| Tracking & Pixels API Routes
|--------------------------------------------------------------------------
|
| API endpoints for tracking configuration and consent management
|
*/

Route::prefix('tracking')->middleware(['throttle:api', 'tenant.client.cors'])->group(function () {
    // Get tracking configuration
    Route::get('/config', [TrackingController::class, 'getConfig'])
        ->name('api.tracking.config');

    // Consent management
    Route::get('/consent', [TrackingController::class, 'getConsent'])
        ->name('api.tracking.consent.get');

    Route::post('/consent', [TrackingController::class, 'updateConsent'])
        ->name('api.tracking.consent.update');

    Route::post('/consent/revoke', [TrackingController::class, 'revokeConsent'])
        ->name('api.tracking.consent.revoke');

    // Admin: Manage integrations
    Route::post('/integrations', [TrackingController::class, 'storeIntegration'])
        ->name('api.tracking.integrations.store');

    // Debug: Preview script injection
    Route::get('/debug/preview', [TrackingController::class, 'debugPreview'])
        ->name('api.tracking.debug.preview');

    // Platform real-time tracking events (from tenant websites)
    Route::post('/events', [PlatformTrackingController::class, 'trackEvents'])
        ->name('api.tracking.events')
        ->withoutMiddleware(['throttle:api'])
        ->middleware('throttle:300,1'); // Higher rate limit for tracking

    // Real-time analytics
    Route::get('/realtime', [PlatformTrackingController::class, 'getRealTimeStats'])
        ->name('api.tracking.realtime');

    Route::get('/active-visitors', [PlatformTrackingController::class, 'getActiveVisitors'])
        ->name('api.tracking.active-visitors');

    Route::get('/events/stream', [PlatformTrackingController::class, 'getEventStream'])
        ->name('api.tracking.events.stream');

    Route::get('/customers/insights', [PlatformTrackingController::class, 'getCustomerInsights'])
        ->name('api.tracking.customers.insights');
});

/*
|--------------------------------------------------------------------------
| Marketplace Tracking API Routes
|--------------------------------------------------------------------------
|
| Public API endpoints for marketplace event tracking.
| No authentication required - uses marketplace_client_id for identification.
| CORS enabled for marketplace client domains.
|
*/

Route::prefix('marketplace-tracking')->middleware(['marketplace.auth', 'throttle:marketplace-tracking'])->group(function () {
    // Track single event
    Route::post('/track', [MarketplaceTrackingController::class, 'track'])
        ->name('api.marketplace-tracking.track');

    // Track multiple events in batch
    Route::post('/batch', [MarketplaceTrackingController::class, 'trackBatch'])
        ->name('api.marketplace-tracking.batch');

    // Tracking pixel (for email opens, etc.)
    Route::get('/pixel', [MarketplaceTrackingController::class, 'pixel'])
        ->name('api.marketplace-tracking.pixel');
});

/*
|--------------------------------------------------------------------------
| Ticket Template API Routes
|--------------------------------------------------------------------------
|
| API endpoints for ticket template customizer (WYSIWYG editor)
|
*/

// Only validate / preview / presets stay open: the /admin ticket editor calls validate and preview (audit, family A).
Route::prefix('tickets/templates')->middleware(['throttle:api'])->group(function () {
    // Get available variables and sample data
    Route::get('/variables', [TicketTemplateController::class, 'getVariables'])
        ->middleware('marketplace.closed')->name('api.tickets.templates.variables');

    // Validate template JSON
    Route::post('/validate', [TicketTemplateController::class, 'validate'])
        ->name('api.tickets.templates.validate');

    // Generate preview image
    Route::post('/preview', [TicketTemplateController::class, 'preview'])
        ->name('api.tickets.templates.preview');

    // Get preset dimensions
    Route::get('/presets', [TicketTemplateController::class, 'getPresets'])
        ->name('api.tickets.templates.presets');

    // List templates for a tenant
    Route::get('/', [TicketTemplateController::class, 'index'])
        ->middleware('marketplace.closed')->name('api.tickets.templates.index');

    // Create a new template
    Route::post('/', [TicketTemplateController::class, 'store'])
        ->middleware('marketplace.closed')->name('api.tickets.templates.store');

    // Get a specific template
    Route::get('/{id}', [TicketTemplateController::class, 'show'])
        ->middleware('marketplace.closed')->name('api.tickets.templates.show');

    // Update a template
    Route::put('/{id}', [TicketTemplateController::class, 'update'])
        ->middleware('marketplace.closed')->name('api.tickets.templates.update');

    // Delete a template
    Route::delete('/{id}', [TicketTemplateController::class, 'destroy'])
        ->middleware('marketplace.closed')->name('api.tickets.templates.destroy');

    // Set template as default
    Route::post('/{id}/set-default', [TicketTemplateController::class, 'setDefault'])
        ->middleware('marketplace.closed')->name('api.tickets.templates.set-default');

    // Create a new version of a template
    Route::post('/{id}/create-version', [TicketTemplateController::class, 'createVersion'])
        ->middleware('marketplace.closed')->name('api.tickets.templates.create-version');
});

/*
|--------------------------------------------------------------------------
| Invitations API Routes
|--------------------------------------------------------------------------
|
| API endpoints for invitation management (zero-value tickets)
|
*/

// Closed except the signed download and the open pixel used in emails (audit TKT-003).
Route::prefix('inv')->middleware(['throttle:api'])->group(function () {
    // Batch management
    Route::post('/batch', [InviteController::class, 'createBatch'])
        ->middleware('marketplace.closed')->name('api.inv.batch.create');

    Route::post('/batch/import', [InviteController::class, 'importRecipients'])
        ->middleware('marketplace.closed')->name('api.inv.batch.import');

    Route::post('/batch/render', [InviteController::class, 'renderBatch'])
        ->middleware('marketplace.closed')->name('api.inv.batch.render');

    Route::get('/batch/{id}/export', [InviteController::class, 'exportBatch'])
        ->middleware('marketplace.closed')->name('api.inv.batch.export');

    Route::get('/batch/{id}/download-zip', [InviteController::class, 'downloadBatchZip'])
        ->middleware('marketplace.closed')->name('api.inv.batch.download-zip');

    // Email sending
    Route::post('/send', [InviteController::class, 'sendEmails'])
        ->middleware('marketplace.closed')->name('api.inv.send');

    // Individual invite management
    Route::get('/{id}', [InviteController::class, 'getInvite'])
        ->middleware('marketplace.closed')->name('api.inv.get');

    Route::post('/{id}/void', [InviteController::class, 'voidInvite'])
        ->middleware('marketplace.closed')->name('api.inv.void');

    Route::post('/{id}/resend', [InviteController::class, 'resend'])
        ->middleware('marketplace.closed')->name('api.inv.resend');

    // Download (signed URL - public access)
    Route::get('/{id}/download', [InviteController::class, 'download'])
        ->name('api.inv.download')
        ->middleware(['signed']);

    // Tracking webhooks
    Route::post('/webhook/open', [InviteController::class, 'trackOpen'])
        ->name('api.inv.webhook.open');
});

/*
|--------------------------------------------------------------------------
| Ticket Insurance API Routes
|--------------------------------------------------------------------------
|
| API endpoints for ticket insurance (optional checkout add-on)
|
*/

Route::prefix('ti')->middleware(['throttle:api'])->group(function () {
    // Quote endpoint
    Route::get('/quote', [InsuranceController::class, 'quote'])
        ->name('api.ti.quote');

    // Policy issuance
    Route::post('/issue', [InsuranceController::class, 'issue'])
        ->name('api.ti.issue');

    // Policy sync with provider
    Route::post('/sync', [InsuranceController::class, 'sync'])
        ->name('api.ti.sync');

    // List policies
    Route::get('/policies', [InsuranceController::class, 'listPolicies'])
        ->name('api.ti.policies');

    // Statistics
    Route::get('/stats', [InsuranceController::class, 'stats'])
        ->name('api.ti.stats');

    // Void policy
    Route::post('/{id}/void', [InsuranceController::class, 'void'])
        ->name('api.ti.void');

    // Refund policy
    Route::post('/{id}/refund', [InsuranceController::class, 'refund'])
        ->name('api.ti.refund');
});

/*
|--------------------------------------------------------------------------
| Accounting Connectors API Routes
|--------------------------------------------------------------------------
*/

// Closed: no caller, and the routes had no authentication (audit FSC-002).
Route::prefix('acc')->middleware(['throttle:api', 'marketplace.closed'])->group(function () {
    Route::post('/connect', [AccountingController::class, 'connect'])
        ->name('api.acc.connect');

    Route::post('/map', [AccountingController::class, 'map'])
        ->name('api.acc.map');

    Route::post('/issue', [AccountingController::class, 'issue'])
        ->name('api.acc.issue');

    Route::post('/credit', [AccountingController::class, 'credit'])
        ->name('api.acc.credit');
});

/*
|--------------------------------------------------------------------------
| eFactura (RO) API Routes
|--------------------------------------------------------------------------
|
| API endpoints for automatic submission of invoices to ANAF SPV
|
*/

// Closed: no caller, and the routes had no authentication (audit FSC-001).
Route::prefix('efactura')->middleware(['throttle:api', 'marketplace.closed'])->group(function () {
    // Queue invoice for submission
    Route::post('/submit', [EFacturaController::class, 'submit'])
        ->name('api.efactura.submit');

    // Manual retry
    Route::post('/retry', [EFacturaController::class, 'retry'])
        ->name('api.efactura.retry');

    // Poll status
    Route::post('/poll', [EFacturaController::class, 'poll'])
        ->name('api.efactura.poll');

    // Get status
    Route::get('/status/{queueId}', [EFacturaController::class, 'status'])
        ->name('api.efactura.status');

    // Download receipt
    Route::get('/download/{queueId}', [EFacturaController::class, 'download'])
        ->name('api.efactura.download');

    // Statistics
    Route::get('/stats/{tenantId}', [EFacturaController::class, 'stats'])
        ->name('api.efactura.stats');

    // Queue list
    Route::get('/queue/{tenantId}', [EFacturaController::class, 'queueList'])
        ->name('api.efactura.queue');
});

/*
|--------------------------------------------------------------------------
| WhatsApp Notifications API Routes
|--------------------------------------------------------------------------
|
| API endpoints for WhatsApp messaging: confirmations, reminders, promos
|
*/

// Closed except the Twilio webhook (signature checked); nothing calls the rest (audit, family A).
Route::prefix('wa')->middleware(['throttle:api'])->group(function () {
    // Template management
    Route::post('/templates', [WhatsAppController::class, 'storeTemplate'])
        ->middleware('marketplace.closed')->name('api.wa.templates.store');

    // Send messages
    Route::post('/send/confirm', [WhatsAppController::class, 'sendConfirmation'])
        ->middleware('marketplace.closed')->name('api.wa.send.confirm');

    Route::post('/schedule/reminders', [WhatsAppController::class, 'scheduleReminders'])
        ->middleware('marketplace.closed')->name('api.wa.schedule.reminders');

    Route::post('/send/promo', [WhatsAppController::class, 'sendPromo'])
        ->middleware('marketplace.closed')->name('api.wa.send.promo');

    // Webhook (with signature verification)
    Route::post('/webhook', [WhatsAppController::class, 'webhook'])
        ->name('api.wa.webhook')
        ->middleware('webhook.verify:twilio')
        ->withoutMiddleware(['throttle:api']); // Webhooks should not be throttled

    // Opt-in management
    Route::post('/optin', [WhatsAppController::class, 'manageOptIn'])
        ->middleware('marketplace.closed')->name('api.wa.optin');

    // Statistics and lists
    Route::get('/stats/{tenantId}', [WhatsAppController::class, 'stats'])
        ->middleware('marketplace.closed')->name('api.wa.stats');

    Route::get('/messages/{tenantId}', [WhatsAppController::class, 'listMessages'])
        ->middleware('marketplace.closed')->name('api.wa.messages');

    Route::get('/schedules/{tenantId}', [WhatsAppController::class, 'listSchedules'])
        ->middleware('marketplace.closed')->name('api.wa.schedules');
});

/*
|--------------------------------------------------------------------------
| Microservices Management API Routes
|--------------------------------------------------------------------------
|
| API endpoints for managing microservices, webhooks, feature flags, and notifications
|
*/

Route::prefix('microservices')->middleware(['throttle:api'])->group(function () {
    // List all available microservices
    Route::get('/', [MicroservicesController::class, 'index'])
        ->name('api.microservices.index');
    
    // Get tenant's active microservices
    Route::get('/tenant/{tenantId}', [MicroservicesController::class, 'tenantMicroservices'])
        ->middleware('marketplace.closed')->name('api.microservices.tenant');
    
    // Activate microservice
    Route::post('/activate', [MicroservicesController::class, 'activate'])
        ->middleware('marketplace.closed')->name('api.microservices.activate');
    
    // Deactivate microservice
    Route::post('/tenant/{tenantId}/{microserviceSlug}/deactivate', [MicroservicesController::class, 'deactivate'])
        ->middleware('marketplace.closed')->name('api.microservices.deactivate');
});

/*
|--------------------------------------------------------------------------
| SMS Delivery Reports (SendSMS.ro callbacks)
|--------------------------------------------------------------------------
*/

Route::get('/sms/delivery-report/{smsLogId}', [\App\Http\Controllers\Api\SmsWebhookController::class, 'deliveryReport'])
    ->name('api.sms.delivery-report')
    ->withoutMiddleware(['throttle:api']);

/*
|--------------------------------------------------------------------------
| Webhooks Management API Routes
|--------------------------------------------------------------------------
*/

Route::prefix('webhooks')->middleware(['throttle:api'])->group(function () {
    // Brevo email-event webhook. MUST be declared BEFORE the /{tenantId}
    // wildcard routes below — otherwise {tenantId} matches "brevo" first and
    // the request is misrouted to WebhookController@store (which 302-redirects
    // to home because there's no tenant "brevo"). See BrevoWebhookController.
    Route::post('/brevo', [\App\Http\Controllers\Api\BrevoWebhookController::class, 'handle'])
        ->name('api.webhooks.brevo')
        ->withoutMiddleware(['throttle:api']);

    // Artee (merch): golește cache-ul ofertei unui eveniment. Înainte de wildcard-ul /{tenantId}.
    Route::post('/artee', \App\Http\Controllers\Api\ArteeWebhookController::class)
        ->name('api.webhooks.artee');

    Route::get('/{tenantId}', [WebhookController::class, 'index'])
        ->middleware('marketplace.closed')->name('api.webhooks.index');
    
    Route::post('/{tenantId}', [WebhookController::class, 'store'])
        ->middleware('marketplace.closed')->name('api.webhooks.store');
    
    Route::put('/{tenantId}/{webhookId}', [WebhookController::class, 'update'])
        ->middleware('marketplace.closed')->name('api.webhooks.update');
    
    Route::delete('/{tenantId}/{webhookId}', [WebhookController::class, 'destroy'])
        ->middleware('marketplace.closed')->name('api.webhooks.destroy');
    
    Route::get('/{tenantId}/{webhookId}/deliveries', [WebhookController::class, 'deliveries'])
        ->middleware('marketplace.closed')->name('api.webhooks.deliveries');
    
    Route::post('/{tenantId}/deliveries/{deliveryId}/retry', [WebhookController::class, 'retryDelivery'])
        ->middleware('marketplace.closed')->name('api.webhooks.retry');
});

/*
|--------------------------------------------------------------------------
| Feature Flags API Routes
|--------------------------------------------------------------------------
*/

// SECURITY FIX: Added auth:sanctum and tenant.admin.auth middleware
// Feature flags management requires admin authentication
Route::prefix('feature-flags')->middleware(['throttle:api', 'auth:sanctum', 'tenant.admin.auth'])->group(function () {
    Route::get('/', [FeatureFlagController::class, 'index'])
        ->name('api.feature-flags.index');

    Route::post('/', [FeatureFlagController::class, 'store'])
        ->name('api.feature-flags.store');

    Route::put('/{featureKey}', [FeatureFlagController::class, 'update'])
        ->name('api.feature-flags.update');

    Route::post('/{featureKey}/enable', [FeatureFlagController::class, 'enable'])
        ->name('api.feature-flags.enable');

    Route::post('/{featureKey}/disable', [FeatureFlagController::class, 'disable'])
        ->name('api.feature-flags.disable');

    // Check endpoint can be accessed by authenticated users (read-only)
    Route::get('/{featureKey}/check', [FeatureFlagController::class, 'check'])
        ->name('api.feature-flags.check');

    Route::post('/{featureKey}/tenant/{tenantId}/enable', [FeatureFlagController::class, 'enableForTenant'])
        ->name('api.feature-flags.enable-tenant');

    Route::post('/{featureKey}/tenant/{tenantId}/disable', [FeatureFlagController::class, 'disableForTenant'])
        ->name('api.feature-flags.disable-tenant');
});

/*
|--------------------------------------------------------------------------
| Notifications API Routes
|--------------------------------------------------------------------------
*/

Route::prefix('notifications')->middleware(['throttle:api'])->group(function () {
    Route::get('/{tenantId}', [NotificationController::class, 'index'])
        ->middleware('marketplace.closed')->name('api.notifications.index');
    
    Route::post('/{tenantId}/{notificationId}/read', [NotificationController::class, 'markAsRead'])
        ->middleware('marketplace.closed')->name('api.notifications.mark-read');
    
    Route::post('/{tenantId}/read-all', [NotificationController::class, 'markAllAsRead'])
        ->middleware('marketplace.closed')->name('api.notifications.mark-all-read');
    
    Route::delete('/{tenantId}/{notificationId}', [NotificationController::class, 'destroy'])
        ->middleware('marketplace.closed')->name('api.notifications.destroy');
});

/*
|--------------------------------------------------------------------------
| Promo Codes API Routes
|--------------------------------------------------------------------------
|
| API endpoints for managing promo/voucher codes
|
*/

Route::prefix('promo-codes')->middleware(['throttle:api'])->group(function () {
    // Tenant admin endpoints
    Route::get('/{tenantId}', [App\Http\Controllers\Api\PromoCodeController::class, 'index'])
        ->middleware('marketplace.closed')->name('api.promo-codes.index');

    Route::post('/{tenantId}', [App\Http\Controllers\Api\PromoCodeController::class, 'store'])
        ->middleware('marketplace.closed')->name('api.promo-codes.store');

    Route::get('/{id}/show', [App\Http\Controllers\Api\PromoCodeController::class, 'show'])
        ->middleware('marketplace.closed')->name('api.promo-codes.show');

    Route::put('/{id}', [App\Http\Controllers\Api\PromoCodeController::class, 'update'])
        ->middleware('marketplace.closed')->name('api.promo-codes.update');

    Route::post('/{id}/deactivate', [App\Http\Controllers\Api\PromoCodeController::class, 'deactivate'])
        ->middleware('marketplace.closed')->name('api.promo-codes.deactivate');

    Route::delete('/{id}', [App\Http\Controllers\Api\PromoCodeController::class, 'destroy'])
        ->middleware('marketplace.closed')->name('api.promo-codes.destroy');

    Route::get('/{id}/stats', [App\Http\Controllers\Api\PromoCodeController::class, 'stats'])
        ->middleware('marketplace.closed')->name('api.promo-codes.stats');

    Route::post('/{id}/duplicate', [App\Http\Controllers\Api\PromoCodeController::class, 'duplicate'])
        ->middleware('marketplace.closed')->name('api.promo-codes.duplicate');

    // Usage history and analytics
    Route::get('/{id}/usage-history', [App\Http\Controllers\Api\PromoCodeController::class, 'usageHistory'])
        ->middleware('marketplace.closed')->name('api.promo-codes.usage-history');

    Route::get('/{id}/fraud-detection', [App\Http\Controllers\Api\PromoCodeController::class, 'fraudDetection'])
        ->middleware('marketplace.closed')->name('api.promo-codes.fraud-detection');

    Route::get('/{id}/usage-timeline', [App\Http\Controllers\Api\PromoCodeController::class, 'usageTimeline'])
        ->middleware('marketplace.closed')->name('api.promo-codes.usage-timeline');

    // Export/Import
    Route::get('/{tenantId}/export', [App\Http\Controllers\Api\PromoCodeController::class, 'export'])
        ->middleware('marketplace.closed')->name('api.promo-codes.export');

    Route::post('/{tenantId}/import', [App\Http\Controllers\Api\PromoCodeController::class, 'import'])
        ->middleware('marketplace.closed')->name('api.promo-codes.import');

    Route::get('/{id}/export-usage', [App\Http\Controllers\Api\PromoCodeController::class, 'exportUsage'])
        ->name('api.promo-codes.export-usage');

    // Bulk operations
    Route::post('/{tenantId}/bulk-create', [App\Http\Controllers\Api\PromoCodeController::class, 'bulkCreate'])
        ->name('api.promo-codes.bulk-create');

    Route::post('/bulk-activate', [App\Http\Controllers\Api\PromoCodeController::class, 'bulkActivate'])
        ->name('api.promo-codes.bulk-activate');

    Route::post('/bulk-deactivate', [App\Http\Controllers\Api\PromoCodeController::class, 'bulkDeactivate'])
        ->name('api.promo-codes.bulk-deactivate');

    Route::post('/bulk-delete', [App\Http\Controllers\Api\PromoCodeController::class, 'bulkDelete'])
        ->name('api.promo-codes.bulk-delete');

    // Public endpoint for validating codes
    Route::post('/{tenantId}/validate', [App\Http\Controllers\Api\PromoCodeController::class, 'validate'])
        ->name('api.promo-codes.validate')
        ->withoutMiddleware(['throttle:api'])
        ->middleware('throttle:60,1'); // 60 requests per minute
});

/*
|--------------------------------------------------------------------------
| Health Check API Routes
|--------------------------------------------------------------------------
*/

Route::get('/health', [App\Http\Controllers\Api\HealthController::class, 'index'])
    ->name('api.health')
    ->withoutMiddleware(['throttle:api']);

Route::get('/ping', [App\Http\Controllers\Api\HealthController::class, 'ping'])
    ->name('api.ping')
    ->withoutMiddleware(['throttle:api']);

/*
|--------------------------------------------------------------------------
| Tenant API Routes (v1)
|--------------------------------------------------------------------------
|
| Authenticated tenant API endpoints with API key authentication
|
*/

Route::prefix('v1/tenant')->middleware(['api.tenant', 'throttle:api'])->group(function () {
    // API Key Management
    Route::prefix('api-keys')->group(function () {
        Route::get('/', [App\Http\Controllers\Api\V1\Tenant\ApiKeyController::class, 'index'])
            ->name('api.v1.tenant.api-keys.index');

        Route::post('/', [App\Http\Controllers\Api\V1\Tenant\ApiKeyController::class, 'store'])
            ->name('api.v1.tenant.api-keys.store');

        Route::get('/scopes', [App\Http\Controllers\Api\V1\Tenant\ApiKeyController::class, 'scopes'])
            ->name('api.v1.tenant.api-keys.scopes');

        Route::get('/{keyId}', [App\Http\Controllers\Api\V1\Tenant\ApiKeyController::class, 'show'])
            ->name('api.v1.tenant.api-keys.show');

        Route::put('/{keyId}', [App\Http\Controllers\Api\V1\Tenant\ApiKeyController::class, 'update'])
            ->name('api.v1.tenant.api-keys.update');

        Route::delete('/{keyId}', [App\Http\Controllers\Api\V1\Tenant\ApiKeyController::class, 'destroy'])
            ->name('api.v1.tenant.api-keys.destroy');

        Route::get('/{keyId}/usage', [App\Http\Controllers\Api\V1\Tenant\ApiKeyController::class, 'usage'])
            ->name('api.v1.tenant.api-keys.usage');
    });

    // Audit Logs
    Route::prefix('audit')->group(function () {
        Route::get('/', [App\Http\Controllers\Api\V1\Tenant\AuditController::class, 'index'])
            ->name('api.v1.tenant.audit.index');

        Route::get('/actions', [App\Http\Controllers\Api\V1\Tenant\AuditController::class, 'actions'])
            ->name('api.v1.tenant.audit.actions');
    });

    // Health Monitoring
    Route::prefix('health')->group(function () {
        Route::get('/', [App\Http\Controllers\Api\V1\Tenant\HealthController::class, 'index'])
            ->name('api.v1.tenant.health.index');

        Route::get('/{service}', [App\Http\Controllers\Api\V1\Tenant\HealthController::class, 'show'])
            ->name('api.v1.tenant.health.show');
    });

    // Usage Metrics
    Route::prefix('metrics')->group(function () {
        Route::get('/', [App\Http\Controllers\Api\V1\Tenant\MetricsController::class, 'index'])
            ->name('api.v1.tenant.metrics.index');

        Route::get('/summary', [App\Http\Controllers\Api\V1\Tenant\MetricsController::class, 'summary'])
            ->name('api.v1.tenant.metrics.summary');

        Route::get('/breakdown', [App\Http\Controllers\Api\V1\Tenant\MetricsController::class, 'breakdown'])
            ->name('api.v1.tenant.metrics.breakdown');
    });

    // Subscriptions
    Route::prefix('subscriptions')->group(function () {
        Route::get('/', [App\Http\Controllers\Api\V1\Tenant\SubscriptionController::class, 'index'])
            ->name('api.v1.tenant.subscriptions.index');

        Route::get('/catalog', [App\Http\Controllers\Api\V1\Tenant\SubscriptionController::class, 'catalog'])
            ->name('api.v1.tenant.subscriptions.catalog');

        Route::get('/{subscriptionId}', [App\Http\Controllers\Api\V1\Tenant\SubscriptionController::class, 'show'])
            ->name('api.v1.tenant.subscriptions.show');
    });
});

/*
|--------------------------------------------------------------------------
| Domain Verification API Routes
|--------------------------------------------------------------------------
|
| API endpoints for domain ownership verification
|
*/

Route::prefix('tenant/domains')->middleware(['throttle:api', 'auth:sanctum'])->group(function () {
    // Initiate domain verification
    Route::post('/{domain}/verify/initiate', [DomainVerificationController::class, 'initiate'])
        ->name('api.tenant.domains.verify.initiate');

    // Get verification status
    Route::get('/{domain}/verify/status', [DomainVerificationController::class, 'status'])
        ->name('api.tenant.domains.verify.status');

    // Trigger verification check
    Route::post('/{domain}/verify', [DomainVerificationController::class, 'verify'])
        ->name('api.tenant.domains.verify');

    // Get instructions for a verification method
    Route::get('/{domain}/verify/instructions', [DomainVerificationController::class, 'instructions'])
        ->name('api.tenant.domains.verify.instructions');

    // Schedule background verification
    Route::post('/{domain}/verify/schedule', [DomainVerificationController::class, 'scheduleVerification'])
        ->name('api.tenant.domains.verify.schedule');

    // Package management
    Route::post('/{domain}/package/generate', [PackageController::class, 'generate'])
        ->name('api.tenant.domains.package.generate');

    Route::get('/{domain}/package/status', [PackageController::class, 'status'])
        ->name('api.tenant.domains.package.status');

    Route::get('/{domain}/packages', [PackageController::class, 'list'])
        ->name('api.tenant.domains.packages');
});

/*
|--------------------------------------------------------------------------
| Package Download Routes (Public with hash verification)
|--------------------------------------------------------------------------
*/

Route::get('/tenant/package/{package}/download/{hash}', [PackageController::class, 'download'])
    ->name('api.tenant.package.download')
    ->middleware('throttle:60,1');

Route::get('/tenant/package/{package}/install-code', [PackageController::class, 'installCode'])
    ->name('api.tenant.package.install-code')
    ->middleware(['throttle:api', 'auth:sanctum']);

Route::post('/tenant/package/{package}/invalidate', [PackageController::class, 'invalidate'])
    ->name('api.tenant.package.invalidate')
    ->middleware(['throttle:api', 'auth:sanctum']);

/*
|--------------------------------------------------------------------------
| Tenant Client API Routes
|--------------------------------------------------------------------------
|
| API endpoints called by the tenant client package (deployed on tenant domains)
| These use custom middleware for request verification and signature checking
|
*/

Route::prefix('tenant-client')->middleware(['throttle:api', 'tenant.client.cors'])->group(function () {
    // Bootstrap
    Route::get('/bootstrap', [BootstrapController::class, 'index'])
        ->name('api.tenant-client.bootstrap');

    // Auth (public)
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])
            ->name('api.tenant-client.auth.register');
        Route::post('/login', [AuthController::class, 'login'])
            ->name('api.tenant-client.auth.login');
        Route::get('/me', [AuthController::class, 'me'])
            ->name('api.tenant-client.auth.me');
        Route::post('/logout', [AuthController::class, 'logout'])
            ->name('api.tenant-client.auth.logout');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
            ->name('api.tenant-client.auth.forgot-password');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])
            ->name('api.tenant-client.auth.reset-password');
        Route::post('/verify-email', [AuthController::class, 'verifyEmail'])
            ->name('api.tenant-client.auth.verify-email');
        Route::post('/resend-verification', [AuthController::class, 'resendVerification'])
            ->name('api.tenant-client.auth.resend-verification');
        Route::post('/super-login', [AuthController::class, 'superAdminLogin'])
            ->name('api.tenant-client.auth.super-login');
    });

    // Account (requires authentication)
    Route::prefix('account')->group(function () {
        Route::get('/orders', [AccountController::class, 'orders'])
            ->name('api.tenant-client.account.orders');
        Route::get('/orders/{orderId}', [AccountController::class, 'orderDetail'])
            ->name('api.tenant-client.account.orders.detail');
        Route::get('/orders/{orderId}/beneficiaries', [AccountController::class, 'orderBeneficiaries'])
            ->name('api.tenant-client.account.orders.beneficiaries');
        Route::put('/orders/{orderId}/beneficiaries', [AccountController::class, 'updateOrderBeneficiaries'])
            ->name('api.tenant-client.account.orders.beneficiaries.update');
        Route::get('/tickets', [AccountController::class, 'tickets'])
            ->name('api.tenant-client.account.tickets');
        Route::get('/profile', [AccountController::class, 'profile'])
            ->name('api.tenant-client.account.profile');
        Route::put('/profile', [AccountController::class, 'updateProfile'])
            ->name('api.tenant-client.account.update-profile');

        // Watchlist routes
        Route::get('/watchlist', [AccountController::class, 'getWatchlist'])
            ->name('api.tenant-client.account.watchlist');
        Route::post('/watchlist/{eventId}', [AccountController::class, 'addToWatchlist'])
            ->name('api.tenant-client.account.watchlist.add');
        Route::delete('/watchlist/{eventId}', [AccountController::class, 'removeFromWatchlist'])
            ->name('api.tenant-client.account.watchlist.remove');
        Route::get('/watchlist/{eventId}/check', [AccountController::class, 'checkWatchlist'])
            ->name('api.tenant-client.account.watchlist.check');

        // Shop orders routes
        Route::get('/shop-orders', [AccountController::class, 'shopOrders'])
            ->name('api.tenant-client.account.shop-orders');
        Route::get('/shop-orders/{orderId}', [AccountController::class, 'shopOrderDetail'])
            ->name('api.tenant-client.account.shop-orders.detail');

        // Gamification / Loyalty points routes
        Route::get('/points', [AccountController::class, 'points'])
            ->name('api.tenant-client.account.points');
        Route::get('/points/history', [AccountController::class, 'pointsHistory'])
            ->name('api.tenant-client.account.points.history');
        Route::get('/points/referrals', [AccountController::class, 'referrals'])
            ->name('api.tenant-client.account.points.referrals');
        Route::get('/points/tier', [AccountController::class, 'tier'])
            ->name('api.tenant-client.account.points.tier');

        // Affiliate status (quick check for account page)
        Route::get('/affiliate', [AccountController::class, 'affiliateStatus'])
            ->name('api.tenant-client.account.affiliate');

        // Delete account
        Route::delete('/delete', [AccountController::class, 'deleteAccount'])
            ->name('api.tenant-client.account.delete');
    });

    // Events (public)
    Route::prefix('events')->group(function () {
        Route::get('/', [EventsController::class, 'index'])
            ->name('api.tenant-client.events.index');
        Route::get('/{slug}', [EventsController::class, 'show'])
            ->name('api.tenant-client.events.show');
        Route::get('/{slug}/tickets', [EventsController::class, 'tickets'])
            ->name('api.tenant-client.events.tickets');
        Route::get('/{slug}/seating', [EventsController::class, 'seating'])
            ->name('api.tenant-client.events.seating');
    });


    // Blog (public - requires blog microservice)
    Route::prefix('blog')->group(function () {
        Route::get('/', [BlogController::class, 'index'])
            ->name('api.tenant-client.blog.index');
        Route::get('/categories', [BlogController::class, 'categories'])
            ->name('api.tenant-client.blog.categories');
        Route::get('/{slug}', [BlogController::class, 'show'])
            ->name('api.tenant-client.blog.show');
    });

    // Shop (public - requires shop microservice)
    Route::prefix('shop')->group(function () {
        // Products
        Route::get('/products', [ShopProductController::class, 'index'])
            ->name('api.tenant-client.shop.products.index');
        Route::get('/products/featured', [ShopProductController::class, 'featured'])
            ->name('api.tenant-client.shop.products.featured');
        Route::get('/products/{slug}', [ShopProductController::class, 'show'])
            ->name('api.tenant-client.shop.products.show');
        Route::get('/categories', [ShopProductController::class, 'categories'])
            ->name('api.tenant-client.shop.categories');

        // Shop Cart
        Route::get('/cart', [ShopCartController::class, 'index'])
            ->name('api.tenant-client.shop.cart.index');
        Route::post('/cart/items', [ShopCartController::class, 'addItem'])
            ->name('api.tenant-client.shop.cart.add');
        Route::put('/cart/items/{itemId}', [ShopCartController::class, 'updateItem'])
            ->name('api.tenant-client.shop.cart.update');
        Route::delete('/cart/items/{itemId}', [ShopCartController::class, 'removeItem'])
            ->name('api.tenant-client.shop.cart.remove');
        Route::delete('/cart', [ShopCartController::class, 'clear'])
            ->name('api.tenant-client.shop.cart.clear');
        Route::post('/cart/coupon', [ShopCartController::class, 'applyCoupon'])
            ->name('api.tenant-client.shop.cart.coupon.apply');
        Route::delete('/cart/coupon', [ShopCartController::class, 'removeCoupon'])
            ->name('api.tenant-client.shop.cart.coupon.remove');
        Route::post('/cart/gift-card', [ShopCartController::class, 'applyGiftCard'])
            ->name('api.tenant-client.shop.cart.gift-card');

        // Shop Orders
        Route::get('/orders', [ShopOrderController::class, 'index'])
            ->name('api.tenant-client.shop.orders.index');
        Route::get('/orders/{orderNumber}', [ShopOrderController::class, 'show'])
            ->name('api.tenant-client.shop.orders.show');
        Route::get('/orders/{orderNumber}/downloads', [ShopOrderController::class, 'downloads'])
            ->name('api.tenant-client.shop.orders.downloads');

        // Reviews
        Route::get('/products/{slug}/reviews', [ShopReviewController::class, 'index'])
            ->name('api.tenant-client.shop.reviews.index');
        Route::post('/products/{slug}/reviews', [ShopReviewController::class, 'store'])
            ->name('api.tenant-client.shop.reviews.store');

        // Event Products (Upsells & Bundles)
        Route::get('/events/{eventId}/upsells', [ShopEventProductController::class, 'upsells'])
            ->name('api.tenant-client.shop.events.upsells');
        Route::get('/ticket-types/{ticketTypeId}/upsells', [ShopEventProductController::class, 'ticketTypeUpsells'])
            ->name('api.tenant-client.shop.ticket-types.upsells');
        Route::get('/ticket-types/{ticketTypeId}/bundles', [ShopEventProductController::class, 'bundles'])
            ->name('api.tenant-client.shop.ticket-types.bundles');

        // Checkout
        Route::get('/checkout/initialize', [ShopCheckoutController::class, 'initialize'])
            ->name('api.tenant-client.shop.checkout.initialize');
        Route::post('/checkout/shipping-methods', [ShopCheckoutController::class, 'shippingMethods'])
            ->name('api.tenant-client.shop.checkout.shipping-methods');
        Route::post('/checkout/validate', [ShopCheckoutController::class, 'validate'])
            ->name('api.tenant-client.shop.checkout.validate');
        Route::post('/checkout/calculate', [ShopCheckoutController::class, 'calculateTotals'])
            ->name('api.tenant-client.shop.checkout.calculate');
        Route::post('/checkout/create-order', [ShopCheckoutController::class, 'createOrder'])
            ->name('api.tenant-client.shop.checkout.create-order');
        Route::post('/checkout/orders/{orderNumber}/confirm-payment', [ShopCheckoutController::class, 'confirmPayment'])
            ->name('api.tenant-client.shop.checkout.confirm-payment');

        // Wishlist
        Route::get('/wishlist', [ShopWishlistController::class, 'index'])
            ->name('api.tenant-client.shop.wishlist.index');
        Route::post('/wishlist/items', [ShopWishlistController::class, 'addItem'])
            ->name('api.tenant-client.shop.wishlist.add');
        Route::delete('/wishlist/items/{itemId}', [ShopWishlistController::class, 'removeItem'])
            ->name('api.tenant-client.shop.wishlist.remove');
        Route::delete('/wishlist/products/{productId}', [ShopWishlistController::class, 'removeByProduct'])
            ->name('api.tenant-client.shop.wishlist.remove-by-product');
        Route::get('/wishlist/check/{productId}', [ShopWishlistController::class, 'check'])
            ->name('api.tenant-client.shop.wishlist.check');
        Route::delete('/wishlist', [ShopWishlistController::class, 'clear'])
            ->name('api.tenant-client.shop.wishlist.clear');
        Route::post('/wishlist/merge', [ShopWishlistController::class, 'merge'])
            ->name('api.tenant-client.shop.wishlist.merge');

        // Stock Alerts
        Route::post('/stock-alerts/subscribe', [ShopStockAlertController::class, 'subscribe'])
            ->name('api.tenant-client.shop.stock-alerts.subscribe');
        Route::delete('/stock-alerts/{alertId}', [ShopStockAlertController::class, 'unsubscribe'])
            ->name('api.tenant-client.shop.stock-alerts.unsubscribe');
        Route::post('/stock-alerts/unsubscribe-by-product', [ShopStockAlertController::class, 'unsubscribeByProduct'])
            ->name('api.tenant-client.shop.stock-alerts.unsubscribe-by-product');
        Route::get('/stock-alerts/my-alerts', [ShopStockAlertController::class, 'myAlerts'])
            ->name('api.tenant-client.shop.stock-alerts.my-alerts');
        Route::get('/stock-alerts/check/{productId}', [ShopStockAlertController::class, 'check'])
            ->name('api.tenant-client.shop.stock-alerts.check');
    });

    // Gamification (loyalty points - requires gamification microservice)
    Route::prefix('gamification')->group(function () {
        // Public endpoints (no auth required)
        Route::get('/config', [GamificationController::class, 'config'])
            ->name('api.tenant-client.gamification.config');
        Route::get('/how-to-earn', [GamificationController::class, 'howToEarn'])
            ->name('api.tenant-client.gamification.how-to-earn');
        Route::post('/referral/{code}/track', [GamificationController::class, 'trackReferral'])
            ->name('api.tenant-client.gamification.referral.track');

        // Authenticated endpoints (customer auth required)
        Route::get('/balance', [GamificationController::class, 'balance'])
            ->name('api.tenant-client.gamification.balance');
        Route::get('/history', [GamificationController::class, 'history'])
            ->name('api.tenant-client.gamification.history');
        Route::get('/referral', [GamificationController::class, 'referral'])
            ->name('api.tenant-client.gamification.referral');

        // Checkout integration
        Route::post('/check-redemption', [GamificationController::class, 'checkRedemption'])
            ->name('api.tenant-client.gamification.check-redemption');
        Route::post('/redeem', [GamificationController::class, 'redeem'])
            ->name('api.tenant-client.gamification.redeem');
    });

    // Affiliate Program (requires affiliates microservice)
    Route::prefix('affiliate')->group(function () {
        // Public endpoints
        Route::get('/program', [TenantClientAffiliateController::class, 'programInfo'])
            ->name('api.tenant-client.affiliate.program');

        // Registration (requires customer auth)
        Route::post('/register', [TenantClientAffiliateController::class, 'register'])
            ->name('api.tenant-client.affiliate.register');

        // Dashboard and stats (requires customer auth + affiliate account)
        Route::get('/dashboard', [TenantClientAffiliateController::class, 'dashboard'])
            ->name('api.tenant-client.affiliate.dashboard');
        Route::get('/conversions', [TenantClientAffiliateController::class, 'conversions'])
            ->name('api.tenant-client.affiliate.conversions');
        Route::get('/clicks', [TenantClientAffiliateController::class, 'clicks'])
            ->name('api.tenant-client.affiliate.clicks');

        // Payment details management
        Route::put('/payment-details', [TenantClientAffiliateController::class, 'updatePaymentDetails'])
            ->name('api.tenant-client.affiliate.payment-details');

        // Withdrawals
        Route::get('/withdrawals', [TenantClientAffiliateController::class, 'withdrawals'])
            ->name('api.tenant-client.affiliate.withdrawals');
        Route::post('/withdrawals', [TenantClientAffiliateController::class, 'requestWithdrawal'])
            ->name('api.tenant-client.affiliate.withdrawals.request');
        Route::delete('/withdrawals/{withdrawalId}', [TenantClientAffiliateController::class, 'cancelWithdrawal'])
            ->name('api.tenant-client.affiliate.withdrawals.cancel');
    });

    // Cart
    Route::prefix('cart')->group(function () {
        Route::get('/', [CartController::class, 'index'])
            ->name('api.tenant-client.cart.index');
        Route::post('/items', [CartController::class, 'addItem'])
            ->name('api.tenant-client.cart.add');
        Route::put('/items/{itemId}', [CartController::class, 'updateItem'])
            ->name('api.tenant-client.cart.update');
        Route::delete('/items/{itemId}', [CartController::class, 'removeItem'])
            ->name('api.tenant-client.cart.remove');
        Route::delete('/', [CartController::class, 'clear'])
            ->name('api.tenant-client.cart.clear');
        Route::post('/promo-code', [CartController::class, 'applyPromoCode'])
            ->name('api.tenant-client.cart.promo-code.apply');
        Route::delete('/promo-code', [CartController::class, 'removePromoCode'])
            ->name('api.tenant-client.cart.promo-code.remove');
    });

    // Payment
    Route::prefix('payment')->group(function () {
        Route::get('/config', [CartController::class, 'getPaymentConfig'])
            ->name('api.tenant-client.payment.config');
        Route::post('/create-intent', [CartController::class, 'createPaymentIntent'])
            ->name('api.tenant-client.payment.create-intent');
    });

    // Checkout
    Route::prefix('checkout')->group(function () {
        Route::post('/init', [CheckoutController::class, 'init'])
            ->name('api.tenant-client.checkout.init');
        Route::post('/submit', [CheckoutController::class, 'submit'])
            ->name('api.tenant-client.checkout.submit');
        Route::get('/order/{orderId}', [CheckoutController::class, 'orderStatus'])
            ->name('api.tenant-client.checkout.order-status');
        Route::post('/insurance-quote', [CheckoutController::class, 'insuranceQuote'])
            ->name('api.tenant-client.checkout.insurance-quote');
    });

    // Orders
    Route::prefix('orders')->group(function () {
        Route::post('/', [\App\Http\Controllers\Api\TenantClient\OrderController::class, 'store'])
            ->name('api.tenant-client.orders.store');
        Route::get('/{orderId}', [\App\Http\Controllers\Api\TenantClient\OrderController::class, 'show'])
            ->name('api.tenant-client.orders.show');
    });

    // Cookie Consent (GDPR compliance)
    Route::prefix('consent')->group(function () {
        Route::get('/', [CookieConsentController::class, 'getConsent'])
            ->name('api.tenant-client.consent.get');
        Route::post('/', [CookieConsentController::class, 'saveConsent'])
            ->name('api.tenant-client.consent.save');
        Route::post('/withdraw', [CookieConsentController::class, 'withdrawConsent'])
            ->name('api.tenant-client.consent.withdraw');
        Route::get('/history', [CookieConsentController::class, 'getConsentHistory'])
            ->name('api.tenant-client.consent.history');

        // Consent Renewal
        Route::get('/renewal-status', [CookieConsentController::class, 'getRenewalStatus'])
            ->name('api.tenant-client.consent.renewal-status');
        Route::post('/renew', [CookieConsentController::class, 'renewConsent'])
            ->name('api.tenant-client.consent.renew');

        // Consent Analytics (Dashboard)
        Route::prefix('analytics')->group(function () {
            Route::get('/overview', [CookieConsentController::class, 'analyticsOverview'])
                ->name('api.tenant-client.consent.analytics.overview');
            Route::get('/trends', [CookieConsentController::class, 'analyticsTrends'])
                ->name('api.tenant-client.consent.analytics.trends');
            Route::get('/geographic', [CookieConsentController::class, 'analyticsGeographic'])
                ->name('api.tenant-client.consent.analytics.geographic');
            Route::get('/devices', [CookieConsentController::class, 'analyticsDevices'])
                ->name('api.tenant-client.consent.analytics.devices');
            Route::get('/sources', [CookieConsentController::class, 'analyticsSources'])
                ->name('api.tenant-client.consent.analytics.sources');
            Route::get('/activity', [CookieConsentController::class, 'analyticsActivity'])
                ->name('api.tenant-client.consent.analytics.activity');
            Route::get('/changes', [CookieConsentController::class, 'analyticsChanges'])
                ->name('api.tenant-client.consent.analytics.changes');
            Route::get('/widget', [CookieConsentController::class, 'analyticsWidget'])
                ->name('api.tenant-client.consent.analytics.widget');
            Route::get('/expiring', [CookieConsentController::class, 'analyticsExpiring'])
                ->name('api.tenant-client.consent.analytics.expiring');
        });
    });

    // Taxes (public - calculates applicable taxes for checkout)
    Route::prefix('taxes')->group(function () {
        Route::get('/applicable', [TaxController::class, 'getApplicableTaxes'])
            ->name('api.tenant-client.taxes.applicable');
        Route::post('/calculate', [TaxController::class, 'calculateTaxes'])
            ->name('api.tenant-client.taxes.calculate');
        Route::get('/effective-rate', [TaxController::class, 'getEffectiveRate'])
            ->name('api.tenant-client.taxes.effective-rate');
        Route::get('/summary', [TaxController::class, 'getSummary'])
            ->name('api.tenant-client.taxes.summary');
        Route::get('/locations', [TaxController::class, 'getLocations'])
            ->name('api.tenant-client.taxes.locations');
        Route::get('/locations/counties', [TaxController::class, 'getCounties'])
            ->name('api.tenant-client.taxes.counties');
        Route::get('/locations/cities', [TaxController::class, 'getCities'])
            ->name('api.tenant-client.taxes.cities');
        Route::get('/checkout', [TaxController::class, 'getCheckoutTaxes'])
            ->name('api.tenant-client.taxes.checkout');
    });

    // Admin (requires admin auth)
    // SECURITY FIX: Added authentication middleware - was previously unprotected!
    Route::prefix('admin')->middleware(['tenant.admin.auth', 'throttle:30,1'])->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard'])
            ->name('api.tenant-client.admin.dashboard');

        // Events management
        Route::get('/events', [AdminController::class, 'events'])
            ->name('api.tenant-client.admin.events');
        Route::post('/events', [AdminController::class, 'createEvent'])
            ->name('api.tenant-client.admin.events.create');
        Route::put('/events/{eventId}', [AdminController::class, 'updateEvent'])
            ->name('api.tenant-client.admin.events.update');

        // Orders
        Route::get('/orders', [AdminController::class, 'orders'])
            ->name('api.tenant-client.admin.orders');
        Route::get('/orders/{orderId}', [AdminController::class, 'orderDetail'])
            ->name('api.tenant-client.admin.orders.detail');

        // Customers
        Route::get('/customers', [AdminController::class, 'customers'])
            ->name('api.tenant-client.admin.customers');

        // Settings
        Route::get('/settings', [AdminController::class, 'settings'])
            ->name('api.tenant-client.admin.settings');
        Route::put('/settings', [AdminController::class, 'updateSettings'])
            ->name('api.tenant-client.admin.settings.update');

        // Theme management
        Route::put('/theme', [ThemeController::class, 'update'])
            ->name('api.tenant-client.admin.theme.update');

        // Page builder management
        Route::post('/pages', [PagesController::class, 'store'])
            ->name('api.tenant-client.admin.pages.store');
        Route::put('/pages/{id}', [PagesController::class, 'update'])
            ->name('api.tenant-client.admin.pages.update');
        Route::delete('/pages/{id}', [PagesController::class, 'destroy'])
            ->name('api.tenant-client.admin.pages.destroy');
    });
});

// Payment callbacks (no tenant.client middleware - called by payment processors)
Route::post('/tenant-client/checkout/callback/{provider}', [CheckoutController::class, 'paymentCallback'])
    ->name('api.tenant-client.checkout.callback')
    ->middleware('throttle:60,1');

/*
|--------------------------------------------------------------------------
| Marketplace Client API Routes
|--------------------------------------------------------------------------
|
| API endpoints for marketplace clients (like AmBilet.ro) that have their
| own custom websites hosted on their own servers. All data flows through
| these endpoints.
|
*/

use App\Http\Controllers\Api\MarketplaceClient\ConfigController as MarketplaceConfigController;
use App\Http\Controllers\Api\MarketplaceClient\MarketplaceEventsController;
use App\Http\Controllers\Api\MarketplaceClient\OrdersController as MarketplaceOrdersController;
use App\Http\Controllers\Api\MarketplaceClient\PaymentController as MarketplacePaymentController;
use App\Http\Controllers\Api\MarketplaceClient\TicketsController as MarketplaceTicketsController;
use App\Http\Controllers\Api\MarketplaceClient\StatisticsController as MarketplaceStatisticsController;
use App\Http\Controllers\Api\MarketplaceClient\NewsletterTrackingController;
use App\Http\Controllers\Api\MarketplaceClient\PromoCodeController as MarketplacePromoCodeController;
use App\Http\Controllers\Api\MarketplaceClient\Customer\FavoritesController as CustomerFavoritesController;
use App\Http\Controllers\Api\MarketplaceClient\SearchController as MarketplaceSearchController;
use App\Http\Controllers\Api\MarketplaceClient\BlogController as MarketplaceBlogController;
use App\Http\Controllers\Api\MarketplaceClient\SystemUpdatesController as MarketplaceSystemUpdatesController;
use App\Http\Controllers\Api\MarketplaceClient\VanityUrlController as MarketplaceVanityUrlController;

// Newsletter tracking + unsubscribe — reached from links and the open pixel
// inside SENT emails, which carry NO API key. Security is per-recipient HMAC
// tokens validated inside the controller (NewsletterTrackingController). These
// MUST stay OUT of the marketplace.auth group, otherwise every email link 401s
// with "API key is required" (the unsubscribe link was broken for exactly this
// reason). The URL paths are unchanged so links in already-sent emails keep
// working.
Route::prefix('marketplace-client')->middleware('throttle:120,1')->group(function () {
    Route::get('/newsletter/track/open', [NewsletterTrackingController::class, 'trackOpen'])
        ->name('api.marketplace-client.newsletter.track.open');
    Route::get('/newsletter/track/click', [NewsletterTrackingController::class, 'trackClick'])
        ->name('api.marketplace-client.newsletter.track.click');
    // GET = user clicks the link in the email body. POST = RFC 8058 one-click
    // from the List-Unsubscribe-Post header (Gmail's "Unsubscribe" button). Both
    // record the unsubscribe in OUR DB only — Brevo never sees it.
    Route::match(['GET', 'POST'], '/newsletter/unsubscribe', [NewsletterTrackingController::class, 'unsubscribe'])
        ->name('api.marketplace-client.newsletter.unsubscribe');
    Route::post('/newsletter/unsubscribe-reason', [NewsletterTrackingController::class, 'submitUnsubscribeReason'])
        ->name('api.marketplace-client.newsletter.unsubscribe.reason');
    Route::get('/newsletter/preferences', [NewsletterTrackingController::class, 'preferences'])
        ->name('api.marketplace-client.newsletter.preferences');
    Route::post('/newsletter/preferences', [NewsletterTrackingController::class, 'updatePreferences'])
        ->name('api.marketplace-client.newsletter.preferences.update');
    // GDPR export download: the link in the "your data is ready" email. Gated by the
    // 60-char export_token + expires_at; a browser click carries no API key.
    Route::get('/customer/gdpr/download/{token}', [\App\Http\Controllers\Api\MarketplaceClient\Customer\DataExportController::class, 'download'])
        ->name('api.marketplace-client.customer.gdpr.download');
});

// throttle:marketplace = per API key + IP (AppServiceProvider); the sites call from one server IP.
Route::prefix('marketplace-client')->middleware(['throttle:marketplace', 'marketplace.auth'])->group(function () {
    // Handle OPTIONS preflight requests
    Route::options('/{any}', fn () => response('', 200))
        ->where('any', '.*')
        ->name('api.marketplace-client.options');

    // Configuration & Authentication
    Route::get('/config', [MarketplaceConfigController::class, 'index'])
        ->name('api.marketplace-client.config');
    Route::post('/contact', [MarketplaceConfigController::class, 'contact'])
        ->name('api.marketplace-client.contact');
    Route::get('/tenants', [MarketplaceConfigController::class, 'tenants'])
        ->name('api.marketplace-client.tenants');
    Route::get('/checkout/features', [MarketplaceConfigController::class, 'checkoutFeatures'])
        ->name('api.marketplace-client.checkout.features');
    Route::get('/status', [\App\Http\Controllers\Api\MarketplaceClient\StatusController::class, 'index'])
        ->name('api.marketplace-client.status');
    // Tixello ecosystem totals (events, customers, tickets, sales) — the same numbers tixello.com shows
    Route::get('/ecosystem-stats', [MarketplaceConfigController::class, 'ecosystemStats'])
        ->name('api.marketplace-client.ecosystem-stats');
    // Live sales screen (site/live/), needs X-Live-Token too; 404 while LIVE_DASHBOARD_TOKEN is unset
    Route::get('/live-dashboard', [\App\Http\Controllers\Api\MarketplaceClient\LiveDashboardController::class, 'feed'])
        ->name('api.marketplace-client.live-dashboard');
    Route::get('/tracking/scripts', [MarketplaceConfigController::class, 'trackingScripts'])
        ->name('api.marketplace-client.tracking.scripts');
    Route::get('/tracking/organizer/{organizerId}/scripts', [MarketplaceConfigController::class, 'organizerTrackingScripts'])
        ->name('api.marketplace-client.tracking.organizer-scripts');

    // Vanity URLs (short URLs / custom slugs)
    Route::get('/vanity/{slug}', [MarketplaceVanityUrlController::class, 'resolve'])
        ->where('slug', '[a-z0-9-]+')
        ->name('api.marketplace-client.vanity.resolve');

    // Global Search
    Route::get('/search', [MarketplaceSearchController::class, 'search'])
        ->name('api.marketplace-client.search');

    // Blog
    Route::get('/blog-articles', [MarketplaceBlogController::class, 'articles'])
        ->name('api.marketplace-client.blog-articles');
    Route::get('/blog-articles/{slug}', [MarketplaceBlogController::class, 'article'])
        ->name('api.marketplace-client.blog-articles.show');
    Route::get('/blog-categories', [MarketplaceBlogController::class, 'categories'])
        ->name('api.marketplace-client.blog-categories');

    // System updates (Noutăți) — marketplace-scoped changelog
    Route::get('/system-updates', [MarketplaceSystemUpdatesController::class, 'index'])
        ->name('api.marketplace-client.system-updates');
    Route::get('/system-updates/{slug}', [MarketplaceSystemUpdatesController::class, 'show'])
        ->name('api.marketplace-client.system-updates.show');
    // Anonymous reaction toggle (session-hash-based; no login).
    Route::post('/system-updates/{slug}/react', [MarketplaceSystemUpdatesController::class, 'react'])
        ->name('api.marketplace-client.system-updates.react');

    // Events
    Route::get('/events', [MarketplaceEventsController::class, 'index'])
        ->name('api.marketplace-client.events');
    Route::get('/events/featured', [MarketplaceEventsController::class, 'featured'])
        ->name('api.marketplace-client.events.featured');
    Route::get('/events/categories', [MarketplaceEventsController::class, 'categories'])
        ->name('api.marketplace-client.events.categories');
    Route::get('/events/cities', [MarketplaceEventsController::class, 'cities'])
        ->name('api.marketplace-client.events.cities');
    Route::get('/events/{event}', [MarketplaceEventsController::class, 'show'])
        ->name('api.marketplace-client.events.show');
    Route::post('/events/{event}/verify-password', [MarketplaceEventsController::class, 'verifyPassword'])
        ->name('api.marketplace-client.events.verify-password');
    Route::get('/events/{event}/availability', [MarketplaceEventsController::class, 'availability'])
        ->name('api.marketplace-client.events.availability');
    Route::get('/events/{event}/share-stats', [MarketplaceEventsController::class, 'shareLinkStats'])
        ->name('api.marketplace-client.events.share-stats');
    Route::post('/events/{event}/track-view', [MarketplaceEventsController::class, 'trackView'])
        ->name('api.marketplace-client.events.track-view');
    Route::post('/events/{event}/toggle-interest', [MarketplaceEventsController::class, 'toggleInterest'])
        ->name('api.marketplace-client.events.toggle-interest');
    Route::get('/events/{event}/check-interest', [MarketplaceEventsController::class, 'checkInterest'])
        ->name('api.marketplace-client.events.check-interest');

    // City × Intent SEO landing pages (bilete.online style /{city}/{intent})
    Route::get('/intents/{intent}/events', [\App\Http\Controllers\Api\MarketplaceClient\IntentEventsController::class, 'index'])
        ->name('api.marketplace-client.intents.global');
    Route::get('/intents/{intent}/cities/{city}/events', [\App\Http\Controllers\Api\MarketplaceClient\IntentEventsController::class, 'index'])
        ->name('api.marketplace-client.intents.city');

// Artist/Venue Favorites (uses CustomerFavoritesController)
    Route::post("/artists/{artist}/toggle-favorite", [CustomerFavoritesController::class, "toggleArtist"])
        ->name("api.marketplace-client.artists.toggle-favorite");
    Route::get("/artists/{artist}/check-favorite", [CustomerFavoritesController::class, "checkArtist"])
        ->name("api.marketplace-client.artists.check-favorite");
    Route::post("/venues/{venue}/toggle-favorite", [CustomerFavoritesController::class, "toggleVenue"])
        ->name("api.marketplace-client.venues.toggle-favorite");
    Route::get("/venues/{venue}/check-favorite", [CustomerFavoritesController::class, "checkVenue"])
        ->name("api.marketplace-client.venues.check-favorite");

    // Tours (public): tour landing page with linked events
    Route::get('/tours/{slug}', [\App\Http\Controllers\Api\MarketplaceClient\ToursController::class, 'show'])
        ->name('api.marketplace-client.tours.show');

    // Activities (public): module gated per marketplace by `activities-module`
    // microservice. Read endpoints return rows directly — marketplaces that
    // haven't activated have no rows, so this is a no-op there. Write
    // endpoints (booking creation) land in A5.
    Route::get('/activities', [\App\Http\Controllers\Api\MarketplaceClient\ActivitiesController::class, 'index'])
        ->name('api.marketplace-client.activities.index');
    Route::get('/activities/{slug}', [\App\Http\Controllers\Api\MarketplaceClient\ActivitiesController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')
        ->name('api.marketplace-client.activities.show');
    Route::get('/activities/{slug}/slots', [\App\Http\Controllers\Api\MarketplaceClient\ActivitiesController::class, 'slots'])
        ->where('slug', '[a-z0-9-]+')
        ->name('api.marketplace-client.activities.slots');
    Route::get('/activities/{slug}/available-dates', [\App\Http\Controllers\Api\MarketplaceClient\ActivitiesController::class, 'availableDates'])
        ->where('slug', '[a-z0-9-]+')
        ->name('api.marketplace-client.activities.available-dates');

    // Attractions (public, F4): points of interest. Read-only. Empty for
    // marketplaces that never seeded any, so this is a no-op there.
    Route::get('/attractions', [\App\Http\Controllers\Api\MarketplaceClient\AttractionsController::class, 'index'])
        ->name('api.marketplace-client.attractions.index');
    // Every visible attraction as a lean map pin, in one packed response (the
    // list above caps per_page at 50, so a 7k-pin map would need ~146 calls).
    // Registered before /{slug} so "map" is not read as a slug.
    Route::get('/attractions/map', [\App\Http\Controllers\Api\MarketplaceClient\AttractionsController::class, 'map'])
        ->name('api.marketplace-client.attractions.map');
    Route::get('/attractions/{slug}', [\App\Http\Controllers\Api\MarketplaceClient\AttractionsController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')
        ->name('api.marketplace-client.attractions.show');

    // List favorites
    Route::get("/customer/favorites/artists", [CustomerFavoritesController::class, "listArtists"])
        ->name("api.marketplace-client.favorites.artists");
    Route::get("/customer/favorites/venues", [CustomerFavoritesController::class, "listVenues"])
        ->name("api.marketplace-client.favorites.venues");
    Route::get("/customer/favorites/summary", [CustomerFavoritesController::class, "summary"])
        ->name("api.marketplace-client.favorites.summary");

    // Orders
    // marketplace.closed: routes the API key alone must not reach (audit SEC-001);
    // no site or app calls them, attempts are logged.
    Route::get('/orders', [MarketplaceOrdersController::class, 'index'])
        ->middleware('marketplace.closed')
        ->name('api.marketplace-client.orders');
    // marketplace.pos-owner: the organizer token must own the order/event (log-only
    // until MARKETPLACE_POS_ENFORCE_OWNER is on).
    Route::post('/orders', [MarketplaceOrdersController::class, 'create'])
        ->middleware('marketplace.pos-owner')
        ->name('api.marketplace-client.orders.create');
    Route::get('/orders/{order}', [MarketplaceOrdersController::class, 'show'])
        ->name('api.marketplace-client.orders.show');
    Route::post('/orders/{order}/cancel', [MarketplaceOrdersController::class, 'cancel'])
        ->middleware('marketplace.closed')
        ->name('api.marketplace-client.orders.cancel');
    Route::post('/orders/{order}/refund', [MarketplaceOrdersController::class, 'refund'])
        ->middleware('marketplace.closed')
        ->name('api.marketplace-client.orders.refund');
    Route::post('/orders/{order}/send-tickets', [MarketplaceOrdersController::class, 'sendTickets'])
        ->middleware('marketplace.pos-owner')
        ->name('api.marketplace-client.orders.send-tickets');
    Route::post('/orders/{order}/pos-complete', [MarketplaceOrdersController::class, 'posComplete'])
        ->middleware('marketplace.pos-owner')
        ->name('api.marketplace-client.orders.pos-complete');
    Route::post('/orders/{order}/generate-claim-url', [MarketplaceOrdersController::class, 'generateClaimUrl'])
        ->middleware('marketplace.pos-owner')
        ->name('api.marketplace-client.orders.generate-claim-url');
    Route::get('/events/{event}/sales-breakdown', [MarketplaceOrdersController::class, 'salesBreakdown'])
        ->middleware('marketplace.pos-owner')
        ->name('api.marketplace-client.events.sales-breakdown');

    // Payment
    // Leisure POS „Via email": plata prin linkul din email (număr comandă + token).
    // Înaintea rutelor cu {order}, ca „pay-by-link" să nu fie citit drept id.
    Route::post('/orders/pay-by-link', [MarketplacePaymentController::class, 'initiateByLink'])
        ->name('api.marketplace-client.orders.pay-by-link');
    Route::post('/orders/{order}/pay', [MarketplacePaymentController::class, 'initiate'])
        ->name('api.marketplace-client.orders.pay');
    Route::get('/orders/{order}/payment-status', [MarketplacePaymentController::class, 'status'])
        ->name('api.marketplace-client.orders.payment-status');

    // Tickets
    Route::get('/orders/{order}/tickets', [MarketplaceTicketsController::class, 'index'])
        ->middleware('marketplace.closed')
        ->name('api.marketplace-client.orders.tickets');
    Route::get('/orders/{order}/tickets/download', [MarketplaceTicketsController::class, 'downloadAll'])
        ->middleware('marketplace.closed')
        ->name('api.marketplace-client.orders.tickets.download');
    Route::get('/tickets/download-pdf', [MarketplaceTicketsController::class, 'downloadPdf'])
        ->name('api.marketplace-client.tickets.download-pdf');
    Route::get('/tickets/{ticket}/download', [MarketplaceTicketsController::class, 'download'])
        ->name('api.marketplace-client.tickets.download');
    Route::get('/tickets/{ticket}/qr', [MarketplaceTicketsController::class, 'qrCode'])
        ->middleware('marketplace.closed')
        ->name('api.marketplace-client.tickets.qr');
    Route::post('/tickets/validate', [MarketplaceTicketsController::class, 'validate'])
        ->middleware('marketplace.closed')
        ->name('api.marketplace-client.tickets.validate');

    // Statistics & Reports
    Route::get('/stats/dashboard', [MarketplaceStatisticsController::class, 'dashboard'])
        ->name('api.marketplace-client.stats.dashboard');
    Route::get('/stats/timeline', [MarketplaceStatisticsController::class, 'salesTimeline'])
        ->name('api.marketplace-client.stats.timeline');
    Route::get('/stats/by-event', [MarketplaceStatisticsController::class, 'salesByEvent'])
        ->name('api.marketplace-client.stats.by-event');
    Route::get('/stats/by-tenant', [MarketplaceStatisticsController::class, 'salesByTenant'])
        ->name('api.marketplace-client.stats.by-tenant');
    Route::get('/stats/commission-report', [MarketplaceStatisticsController::class, 'commissionReport'])
        ->name('api.marketplace-client.stats.commission-report');
    Route::get('/stats/commission-report/export', [MarketplaceStatisticsController::class, 'exportCommissionReport'])
        ->name('api.marketplace-client.stats.commission-report.export');

    // Promo Codes (public endpoints for checkout)
    Route::post('/promo-codes/validate', [MarketplacePromoCodeController::class, 'validate'])
        ->name('api.marketplace-client.promo-codes.validate');
    Route::get('/events/{event}/promo-codes', [MarketplacePromoCodeController::class, 'publicCodes'])
        ->name('api.marketplace-client.events.promo-codes');
});

// Payment callback (no auth middleware - called by payment processors)
Route::post('/marketplace-client/payment/callback/{client}', [MarketplacePaymentController::class, 'callback'])
    ->name('api.marketplace-client.payment.callback')
    ->middleware('throttle:60,1');

/*
|--------------------------------------------------------------------------
| Marketplace Organizer API Routes
|--------------------------------------------------------------------------
|
| API endpoints for marketplace organizers (event creators on a marketplace).
| Organizers can create events, view sales, and manage their profile.
|
*/

use App\Http\Controllers\Api\MarketplaceClient\Organizer\AuthController as OrganizerAuthController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\EventsController as OrganizerEventsController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\DashboardController as OrganizerDashboardController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\PayoutController as OrganizerPayoutController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\PromoCodeController as OrganizerPromoCodeController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\TaxReportController as OrganizerTaxReportController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\Leisure\LeisureController as OrganizerLeisureController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\InvitationsController as OrganizerInvitationsController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\RefundReportController as OrganizerRefundReportController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\ServiceOrderController as OrganizerServiceOrderController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\TeamController as OrganizerTeamController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\BillingController as OrganizerBillingController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\DocumentController as OrganizerDocumentController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\NotificationController as OrganizerNotificationController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\SupportController as OrganizerSupportController;
use App\Http\Controllers\Api\MarketplaceClient\Organizer\ShareLinkController as OrganizerShareLinkController;
use App\Http\Controllers\Api\MarketplaceClient\PublicShareLinkController;

// Public share-link data endpoint — no auth, URL code is the access
// token. POST accepts password body for protected links.
Route::prefix('marketplace-client/share')->middleware(['throttle:300,1', 'marketplace.auth'])->group(function () {
    Route::match(['get', 'post'], '/{code}/data', [PublicShareLinkController::class, 'data'])
        ->where('code', '[A-Za-z0-9]{6,20}')
        ->name('api.marketplace-client.share.data');
});

Route::prefix('marketplace-client/organizer')->middleware(['throttle:120,1', 'marketplace.auth'])->group(function () {
    // Public routes (no organizer auth)
    Route::post('/register', [OrganizerAuthController::class, 'register'])
        ->name('api.marketplace-client.organizer.register');
    Route::post('/login', [OrganizerAuthController::class, 'login'])
        ->name('api.marketplace-client.organizer.login');
    Route::post('/forgot-password', [OrganizerAuthController::class, 'forgotPassword'])
        ->name('api.marketplace-client.organizer.forgot-password');
    Route::post('/reset-password', [OrganizerAuthController::class, 'resetPassword'])
        ->name('api.marketplace-client.organizer.reset-password');
    Route::post('/verify-email', [OrganizerAuthController::class, 'verifyEmail'])
        ->name('api.marketplace-client.organizer.verify-email');
    Route::post('/resend-verification', [OrganizerAuthController::class, 'resendVerification'])
        ->name('api.marketplace-client.organizer.resend-verification');

    // Public team invite acceptance (no auth required)
    Route::get('/team/validate-invite', [OrganizerTeamController::class, 'validateInvite'])
        ->name('api.marketplace-client.organizer.team.validate-invite');
    Route::post('/team/accept-invite', [OrganizerTeamController::class, 'acceptInvitePublic'])
        ->name('api.marketplace-client.organizer.team.accept-invite');

    // Protected routes (require organizer auth)
    Route::middleware('auth:sanctum')->group(function () {
        // Auth
        Route::post('/logout', [OrganizerAuthController::class, 'logout'])
            ->name('api.marketplace-client.organizer.logout');
        Route::get('/me', [OrganizerAuthController::class, 'me'])
            ->name('api.marketplace-client.organizer.me');
        Route::post('/switch-organizer', [OrganizerAuthController::class, 'switchOrganizer'])
            ->name('api.marketplace-client.organizer.switch');
        Route::put('/profile', [OrganizerAuthController::class, 'updateProfile'])
            ->name('api.marketplace-client.organizer.profile.update');
        Route::put('/settings', [OrganizerAuthController::class, 'updateSettings'])
            ->name('api.marketplace-client.organizer.settings.update');
        Route::put('/mobile-settings', [OrganizerAuthController::class, 'updateMobileSettings'])
            ->name('api.marketplace-client.organizer.mobile-settings.update');
        Route::post('/widget-image', [OrganizerAuthController::class, 'uploadWidgetImage'])
            ->name('api.marketplace-client.organizer.widget-image.upload');
        Route::get('/whitelabel-key', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\WhitelabelKeyController::class, 'show'])
            ->name('api.marketplace-client.organizer.whitelabel-key');
        Route::post('/whitelabel-key/regenerate', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\WhitelabelKeyController::class, 'regenerate'])
            ->name('api.marketplace-client.organizer.whitelabel-key.regenerate');
        Route::put('/password', [OrganizerAuthController::class, 'updatePassword'])
            ->name('api.marketplace-client.organizer.password.update');
        Route::put('/payout-details', [OrganizerAuthController::class, 'updatePayoutDetails'])
            ->name('api.marketplace-client.organizer.payout-details.update');
        Route::post('/verify-cui', [OrganizerAuthController::class, 'verifyCui'])
            ->name('api.marketplace-client.organizer.verify-cui');
        Route::get('/contract', [OrganizerAuthController::class, 'contract'])
            ->name('api.marketplace-client.organizer.contract');
        Route::get('/contract/download', [OrganizerAuthController::class, 'downloadContract'])
            ->name('api.marketplace-client.organizer.contract.download');
        Route::post('/contract/sign', [OrganizerAuthController::class, 'signContract'])
            ->name('api.marketplace-client.organizer.contract.sign');
        Route::post('/documents/upload', [OrganizerAuthController::class, 'uploadDocument'])
            ->name('api.marketplace-client.organizer.documents.upload');

        // API Key
        Route::get('/api-key', [OrganizerAuthController::class, 'getApiKey'])
            ->name('api.marketplace-client.organizer.api-key');
        Route::post('/api-key/regenerate', [OrganizerAuthController::class, 'regenerateApiKey'])
            ->name('api.marketplace-client.organizer.api-key.regenerate');

        // Bank Accounts
        Route::get('/bank-accounts', [OrganizerAuthController::class, 'getBankAccounts'])
            ->name('api.marketplace-client.organizer.bank-accounts');
        Route::post('/bank-accounts', [OrganizerAuthController::class, 'addBankAccount'])
            ->name('api.marketplace-client.organizer.bank-accounts.store');
        Route::delete('/bank-accounts/{accountId}', [OrganizerAuthController::class, 'deleteBankAccount'])
            ->name('api.marketplace-client.organizer.bank-accounts.delete');
        Route::post('/bank-accounts/{accountId}/primary', [OrganizerAuthController::class, 'setPrimaryBankAccount'])
            ->name('api.marketplace-client.organizer.bank-accounts.primary');
        Route::put('/bank-accounts/{accountId}', [OrganizerAuthController::class, 'updateBankAccount'])
            ->name('api.marketplace-client.organizer.bank-accounts.update');

        // Team
        Route::get('/team', [OrganizerTeamController::class, 'index'])
            ->name('api.marketplace-client.organizer.team');
        Route::post('/team/invite', [OrganizerTeamController::class, 'invite'])
            ->name('api.marketplace-client.organizer.team.invite');
        Route::post('/team/update', [OrganizerTeamController::class, 'update'])
            ->name('api.marketplace-client.organizer.team.update');
        Route::post('/team/remove', [OrganizerTeamController::class, 'remove'])
            ->name('api.marketplace-client.organizer.team.remove');
        Route::post('/team/resend-invite', [OrganizerTeamController::class, 'resendInvite'])
            ->name('api.marketplace-client.organizer.team.resend-invite');
        Route::post('/team/resend-all-invites', [OrganizerTeamController::class, 'resendAllInvites'])
            ->name('api.marketplace-client.organizer.team.resend-all-invites');
        Route::post('/team/activate', [OrganizerTeamController::class, 'activate'])
            ->name('api.marketplace-client.organizer.team.activate');
        Route::post('/team/reset-password', [OrganizerTeamController::class, 'resetPassword'])
            ->name('api.marketplace-client.organizer.team.reset-password');
        Route::post('/team/set-pin', [OrganizerTeamController::class, 'setPin'])
            ->name('api.marketplace-client.organizer.team.set-pin');
        Route::post('/me/verify-exit', [OrganizerTeamController::class, 'verifyExit'])
            ->middleware('throttle:10,1')
            ->name('api.marketplace-client.organizer.me.verify-exit');

        // Dashboard
        Route::get('/dashboard', [OrganizerDashboardController::class, 'index'])
            ->name('api.marketplace-client.organizer.dashboard');
        Route::get('/dashboard/timeline', [OrganizerDashboardController::class, 'salesTimeline'])
            ->name('api.marketplace-client.organizer.dashboard.timeline');
        Route::get('/dashboard/sales-timeline', [OrganizerDashboardController::class, 'salesTimeline'])
            ->name('api.marketplace-client.organizer.dashboard.sales-timeline');
        Route::get('/dashboard/analytics-timeline', [OrganizerDashboardController::class, 'analyticsTimeline'])
            ->name('api.marketplace-client.organizer.dashboard.analytics-timeline');
        Route::get('/dashboard/recent-orders', [OrganizerDashboardController::class, 'recentOrders'])
            ->name('api.marketplace-client.organizer.dashboard.recent-orders');
        Route::get('/dashboard/payout-summary', [OrganizerDashboardController::class, 'payoutSummary'])
            ->name('api.marketplace-client.organizer.dashboard.payout-summary');

        // Orders
        Route::get('/orders', [OrganizerDashboardController::class, 'orders'])
            ->name('api.marketplace-client.organizer.orders');
        Route::get('/orders/export', [OrganizerDashboardController::class, 'exportOrders'])
            ->name('api.marketplace-client.organizer.orders.export');
        Route::get('/orders/{order}', [OrganizerDashboardController::class, 'orderDetail'])
            ->name('api.marketplace-client.organizer.orders.show');

        // Events
        Route::get('/events', [OrganizerEventsController::class, 'index'])
            ->name('api.marketplace-client.organizer.events');
        Route::post('/events', [OrganizerEventsController::class, 'store'])
            ->name('api.marketplace-client.organizer.events.store');
        Route::get('/events/{event}', [OrganizerEventsController::class, 'show'])
            ->name('api.marketplace-client.organizer.events.show');
        Route::put('/events/{event}', [OrganizerEventsController::class, 'update'])
            ->name('api.marketplace-client.organizer.events.update');
        Route::post('/events/{event}/submit', [OrganizerEventsController::class, 'submit'])
            ->name('api.marketplace-client.organizer.events.submit');
        Route::post('/events/{event}/cancel', [OrganizerEventsController::class, 'cancel'])
            ->name('api.marketplace-client.organizer.events.cancel');
        Route::patch('/events/{event}/status', [OrganizerEventsController::class, 'updateStatus'])
            ->name('api.marketplace-client.organizer.events.status');
        Route::post('/events/{event}/ticket-types/{ticketType}/sold-out', [OrganizerEventsController::class, 'markTicketTypeSoldOut'])
            ->name('api.marketplace-client.organizer.events.ticket-type.sold-out');
        Route::post('/events/{event}/ticket-types/{ticketType}/pos', [OrganizerEventsController::class, 'updatePosTicket'])
            ->name('api.marketplace-client.organizer.events.ticket-type.pos');
        Route::post('/events/{event}/images', [OrganizerEventsController::class, 'uploadImages'])
            ->name('api.marketplace-client.organizer.events.images');
        Route::delete('/events/{event}', [OrganizerEventsController::class, 'destroy'])
            ->name('api.marketplace-client.organizer.events.destroy');
        Route::get('/events/{event}/statistics', [OrganizerEventsController::class, 'statistics'])
            ->name('api.marketplace-client.organizer.events.statistics');
        Route::get('/events/{event}/analytics', [OrganizerEventsController::class, 'analytics'])
            ->name('api.marketplace-client.organizer.events.analytics');
        Route::get('/events/{event}/analytics/sources', [OrganizerEventsController::class, 'analyticsSources'])
            ->name('api.marketplace-client.organizer.events.analytics.sources');
        Route::get('/events/{event}/analytics/insights', [OrganizerEventsController::class, 'analyticsInsights'])
            ->name('api.marketplace-client.organizer.events.analytics.insights');
        Route::get('/events/{event}/staff-report', [OrganizerEventsController::class, 'staffReport'])
            ->name('api.marketplace-client.organizer.events.staff-report');

        // Goals
        Route::get('/events/{event}/goals', [OrganizerEventsController::class, 'goals'])
            ->name('api.marketplace-client.organizer.events.goals');
        Route::post('/events/{event}/goals', [OrganizerEventsController::class, 'storeGoal'])
            ->name('api.marketplace-client.organizer.events.goals.store');
        Route::put('/events/{event}/goals/{goal}', [OrganizerEventsController::class, 'updateGoal'])
            ->name('api.marketplace-client.organizer.events.goals.update');
        Route::delete('/events/{event}/goals/{goal}', [OrganizerEventsController::class, 'deleteGoal'])
            ->name('api.marketplace-client.organizer.events.goals.delete');

        // Milestones / Campaigns
        Route::get('/events/{event}/milestones', [OrganizerEventsController::class, 'milestones'])
            ->name('api.marketplace-client.organizer.events.milestones');
        Route::post('/events/{event}/milestones', [OrganizerEventsController::class, 'storeMilestone'])
            ->name('api.marketplace-client.organizer.events.milestones.store');
        Route::put('/events/{event}/milestones/{milestone}', [OrganizerEventsController::class, 'updateMilestone'])
            ->name('api.marketplace-client.organizer.events.milestones.update');
        Route::delete('/events/{event}/milestones/{milestone}', [OrganizerEventsController::class, 'deleteMilestone'])
            ->name('api.marketplace-client.organizer.events.milestones.delete');

        // Participants / Check-in (All participants across all events)
        Route::get('/participants', [OrganizerEventsController::class, 'allParticipants'])
            ->name('api.marketplace-client.organizer.participants');
        Route::get('/participants/export', [OrganizerEventsController::class, 'exportAllParticipants'])
            ->name('api.marketplace-client.organizer.participants.export');
        Route::post('/participants/checkin', [OrganizerEventsController::class, 'checkInByCode'])
            ->name('api.marketplace-client.organizer.participants.checkin');

        // Activity bookings check-in (A6).
        // Codes can be a confirmation_code (10-char alphanumeric on the
        // ActivityBooking) OR a tickets.code / tickets.barcode value.
        // Same response shape as the event flavour so the gate-scanner UI
        // can talk to either with one client.
        Route::get('/activity-bookings/lookup/{code}', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\ActivityCheckInController::class, 'lookup'])
            ->name('api.marketplace-client.organizer.activity-bookings.lookup');
        Route::post('/activity-bookings/check-in/{code}', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\ActivityCheckInController::class, 'checkIn'])
            ->name('api.marketplace-client.organizer.activity-bookings.check-in');
        Route::delete('/activity-bookings/check-in/{code}', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\ActivityCheckInController::class, 'undoCheckIn'])
            ->name('api.marketplace-client.organizer.activity-bookings.check-in.undo');

        // Participants / Check-in (Per event)
        Route::get('/events/{event}/participants', [OrganizerEventsController::class, 'participants'])
            ->name('api.marketplace-client.organizer.events.participants');
        Route::get('/events/{event}/participants/export', [OrganizerEventsController::class, 'exportParticipants'])
            ->name('api.marketplace-client.organizer.events.participants.export');
        Route::get('/events/{event}/report/export', [OrganizerEventsController::class, 'exportReport'])
            ->name('api.marketplace-client.organizer.events.report.export');
        Route::post('/events/{event}/check-in/{barcode}', [OrganizerEventsController::class, 'checkIn'])
            ->name('api.marketplace-client.organizer.events.check-in');
        Route::delete('/events/{event}/check-in/{barcode}', [OrganizerEventsController::class, 'undoCheckIn'])
            ->name('api.marketplace-client.organizer.events.check-in.undo');

        // Seating map for POS
        Route::get('/events/{event}/seating-map', [OrganizerEventsController::class, 'seatingMap'])
            ->name('api.marketplace-client.organizer.events.seating-map');

        // Mint a signed URL for the mobile WebView to load the canvas-based
        // seating widget (replaces the slow react-native-svg implementation).
        // The route itself stays Sanctum-protected — only the rendered embed
        // page is publicly reachable, and it's bound to event_id by HMAC.
        Route::post('/seating/embed-token', [\App\Http\Controllers\Seating\SeatingEmbedController::class, 'issueToken'])
            ->name('api.marketplace-client.organizer.seating.embed-token');

        // Event form helpers (categories, genres, venues)
        Route::get('/event-categories', [OrganizerEventsController::class, 'categories'])
            ->name('api.marketplace-client.organizer.event-categories');
        Route::get('/event-genres', [OrganizerEventsController::class, 'genres'])
            ->name('api.marketplace-client.organizer.event-genres');
        Route::get('/venues', [OrganizerEventsController::class, 'venues'])
            ->name('api.marketplace-client.organizer.venues');
        Route::get('/artists', [OrganizerEventsController::class, 'artists'])
            ->name('api.marketplace-client.organizer.artists');
        Route::post('/artists', [OrganizerEventsController::class, 'storeArtist'])
            ->name('api.marketplace-client.organizer.artists.store');

        // Venue gates
        Route::get('/venues/{venue_id}/gates', [OrganizerEventsController::class, 'venueGates'])
            ->name('api.marketplace-client.organizer.venue-gates');
        Route::post('/venues/{venue_id}/gates', [OrganizerEventsController::class, 'createVenueGate'])
            ->name('api.marketplace-client.organizer.venue-gates.store');
        Route::put('/venues/{venue_id}/gates/{gate_id}', [OrganizerEventsController::class, 'updateVenueGate'])
            ->name('api.marketplace-client.organizer.venue-gates.update');
        Route::delete('/venues/{venue_id}/gates/{gate_id}', [OrganizerEventsController::class, 'deleteVenueGate'])
            ->name('api.marketplace-client.organizer.venue-gates.delete');

        // Payouts & Balance
        Route::get('/balance', [OrganizerPayoutController::class, 'balance'])
            ->name('api.marketplace-client.organizer.balance');
        Route::get('/finance', [OrganizerPayoutController::class, 'finance'])
            ->name('api.marketplace-client.organizer.finance');
        Route::get('/transactions', [OrganizerPayoutController::class, 'transactions'])
            ->name('api.marketplace-client.organizer.transactions');
        Route::get('/payouts', [OrganizerPayoutController::class, 'payouts'])
            ->name('api.marketplace-client.organizer.payouts');
        Route::post('/payouts', [OrganizerPayoutController::class, 'requestPayout'])
            ->name('api.marketplace-client.organizer.payouts.request');
        Route::get('/payouts/{payout}', [OrganizerPayoutController::class, 'showPayout'])
            ->name('api.marketplace-client.organizer.payouts.show');
        Route::delete('/payouts/{payout}', [OrganizerPayoutController::class, 'cancelPayout'])
            ->name('api.marketplace-client.organizer.payouts.cancel');
        Route::get('/statements', [OrganizerPayoutController::class, 'statements'])
            ->name('api.marketplace-client.organizer.statements');

        // Promo Codes
        Route::get('/promo-codes', [OrganizerPromoCodeController::class, 'index'])
            ->name('api.marketplace-client.organizer.promo-codes');
        Route::post('/promo-codes', [OrganizerPromoCodeController::class, 'store'])
            ->name('api.marketplace-client.organizer.promo-codes.store');
        Route::post('/promo-codes/bulk', [OrganizerPromoCodeController::class, 'bulkCreate'])
            ->name('api.marketplace-client.organizer.promo-codes.bulk');
        Route::get('/promo-codes/{promoCode}', [OrganizerPromoCodeController::class, 'show'])
            ->name('api.marketplace-client.organizer.promo-codes.show');
        Route::put('/promo-codes/{promoCode}', [OrganizerPromoCodeController::class, 'update'])
            ->name('api.marketplace-client.organizer.promo-codes.update');
        Route::delete('/promo-codes/{promoCode}', [OrganizerPromoCodeController::class, 'destroy'])
            ->name('api.marketplace-client.organizer.promo-codes.destroy');
        Route::post('/promo-codes/{promoCode}/activate', [OrganizerPromoCodeController::class, 'activate'])
            ->name('api.marketplace-client.organizer.promo-codes.activate');
        Route::post('/promo-codes/{promoCode}/deactivate', [OrganizerPromoCodeController::class, 'deactivate'])
            ->name('api.marketplace-client.organizer.promo-codes.deactivate');
        Route::get('/promo-codes/{promoCode}/stats', [OrganizerPromoCodeController::class, 'stats'])
            ->name('api.marketplace-client.organizer.promo-codes.stats');
        Route::get('/promo-codes/{promoCode}/usage', [OrganizerPromoCodeController::class, 'usageHistory'])
            ->name('api.marketplace-client.organizer.promo-codes.usage');

        // Tax Reports
        Route::get('/tax/settings', [OrganizerTaxReportController::class, 'settings'])
            ->name('api.marketplace-client.organizer.tax.settings');
        Route::put('/tax/settings', [OrganizerTaxReportController::class, 'updateSettings'])
            ->name('api.marketplace-client.organizer.tax.settings.update');
        Route::get('/tax/annual', [OrganizerTaxReportController::class, 'annualSummary'])
            ->name('api.marketplace-client.organizer.tax.annual');
        Route::get('/tax/quarterly', [OrganizerTaxReportController::class, 'quarterlyReport'])
            ->name('api.marketplace-client.organizer.tax.quarterly');
        Route::get('/tax/document', [OrganizerTaxReportController::class, 'taxDocument'])
            ->name('api.marketplace-client.organizer.tax.document');

        // Leisure venue (display_template === 'leisure_venue')
        // Activate doar pentru evenimente de tip "Locatie de agrement" — celelalte intorc 422.
        Route::get('/events/{event}/leisure/config', [OrganizerLeisureController::class, 'config'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.config');
        Route::get('/events/{event}/leisure/reports/by-issuer', [OrganizerLeisureController::class, 'reportsByIssuer'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.reports.by-issuer');
        Route::put('/events/{event}/leisure/venue-config', [OrganizerLeisureController::class, 'updateVenueConfig'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.venue-config.update');
        // Deconturi/payouts per event (list + PDF url + breakdown ticket)
        Route::get('/events/{event}/leisure/payouts', [OrganizerLeisureController::class, 'payouts'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.payouts');
        // Settlement (compensare AmBilet <-> venue) per period
        Route::get('/events/{event}/leisure/settlement/cumulative', [OrganizerLeisureController::class, 'settlementCumulative'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.settlement.cumulative');
        Route::get('/events/{event}/leisure/settlement', [OrganizerLeisureController::class, 'settlement'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.settlement');
        // Casa POS — sesiuni deschidere/inchidere
        Route::get('/events/{event}/leisure/cashier/current', [OrganizerLeisureController::class, 'cashierCurrent'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.cashier.current');
        Route::post('/events/{event}/leisure/cashier/open', [OrganizerLeisureController::class, 'cashierOpen'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.cashier.open');
        Route::post('/events/{event}/leisure/cashier/close', [OrganizerLeisureController::class, 'cashierClose'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.cashier.close');
        Route::get('/events/{event}/leisure/cashier/sessions', [OrganizerLeisureController::class, 'cashierSessions'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.cashier.sessions');
        Route::get('/events/{event}/leisure/cashier/sales-csv', [OrganizerLeisureController::class, 'cashierDaySalesCsv'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.cashier.sales-csv');
        Route::get('/events/{event}/leisure/sales/range-csv', [OrganizerLeisureController::class, 'salesRangeCsv'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.sales.range-csv');
        Route::get('/events/{event}/leisure/sales/summary', [OrganizerLeisureController::class, 'salesSummary'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.sales.summary');
        Route::get('/events/{event}/leisure/weather', [OrganizerLeisureController::class, 'weather'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.weather');
        Route::get('/events/{event}/leisure/dashboard/compare', [OrganizerLeisureController::class, 'dashboardCompare'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.dashboard.compare');
        // Orders (pagina noua Comenzi + Istoric)
        Route::post('/events/{event}/leisure/tickets/{ticketId}/manual-checkin', [OrganizerLeisureController::class, 'manualCheckin'])
            ->whereNumber('event')
            ->whereNumber('ticketId')
            ->name('api.marketplace-client.organizer.leisure.tickets.manual-checkin');
        Route::get('/events/{event}/leisure/orders/deletion-history', [OrganizerLeisureController::class, 'orderDeletionHistory'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.orders.deletion-history');
        Route::get('/events/{event}/leisure/orders', [OrganizerLeisureController::class, 'ordersIndex'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.orders.index');
        Route::get('/events/{event}/leisure/orders/{orderId}', [OrganizerLeisureController::class, 'orderShow'])
            ->whereNumber('event')
            ->whereNumber('orderId')
            ->name('api.marketplace-client.organizer.leisure.orders.show');
        Route::delete('/events/{event}/leisure/orders/{orderId}', [OrganizerLeisureController::class, 'orderDestroy'])
            ->whereNumber('event')
            ->whereNumber('orderId')
            ->name('api.marketplace-client.organizer.leisure.orders.destroy');
        Route::get('/events/{event}/leisure/invoices', [OrganizerLeisureController::class, 'invoicesIndex'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.invoices.index');
        // Scanari — chart per zi + detalii pe zi
        Route::get('/events/{event}/leisure/scans', [OrganizerLeisureController::class, 'scansOverview'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.scans');
        Route::get('/events/{event}/leisure/scans-detail', [OrganizerLeisureController::class, 'scansDetail'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.scans.detail');
        // Societati emitente (primary + secondary) — edit complet date juridice + numerotare facturi + TVA
        Route::get('/events/{event}/leisure/issuers', [OrganizerLeisureController::class, 'issuersShow'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.issuers.show');
        Route::put('/events/{event}/leisure/issuers', [OrganizerLeisureController::class, 'issuersUpdate'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.issuers.update');
        Route::get('/events/{event}/leisure/participants', [OrganizerLeisureController::class, 'participants'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.participants');
        Route::get('/events/{event}/leisure/sales-timeline', [OrganizerLeisureController::class, 'salesTimeline'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.sales-timeline');
        Route::get('/events/{event}/leisure/dashboard/live', [OrganizerLeisureController::class, 'dashboardLive'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.dashboard.live');
        Route::get('/events/{event}/leisure/raport', [OrganizerLeisureController::class, 'raport'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.raport');
        Route::post('/events/{event}/leisure/pos-sale', [OrganizerLeisureController::class, 'posSale'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.pos-sale');
        Route::get('/events/{event}/leisure/shifts', [OrganizerLeisureController::class, 'shiftsIndex'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.shifts.index');
        Route::post('/events/{event}/leisure/shifts', [OrganizerLeisureController::class, 'shiftStore'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.shifts.store');
        Route::put('/events/{event}/leisure/shifts/{shift}', [OrganizerLeisureController::class, 'shiftUpdate'])
            ->whereNumber('event')->whereNumber('shift')
            ->name('api.marketplace-client.organizer.leisure.shifts.update');
        Route::delete('/events/{event}/leisure/shifts/{shift}', [OrganizerLeisureController::class, 'shiftDestroy'])
            ->whereNumber('event')->whereNumber('shift')
            ->name('api.marketplace-client.organizer.leisure.shifts.destroy');

        // Leisure staff (angajații permanent — Sf. Ana etc.). CRUD + raport check-in + export CSV.
        // QR-ul fix STAFF-{12hex} se generează automat la create și nu poate fi schimbat ulterior.
        Route::get('/leisure/staff', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\Leisure\StaffController::class, 'index'])
            ->name('api.marketplace-client.organizer.leisure.staff.index');
        Route::post('/leisure/staff', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\Leisure\StaffController::class, 'store'])
            ->name('api.marketplace-client.organizer.leisure.staff.store');
        Route::put('/leisure/staff/{id}', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\Leisure\StaffController::class, 'update'])
            ->whereNumber('id')
            ->name('api.marketplace-client.organizer.leisure.staff.update');
        Route::delete('/leisure/staff/{id}', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\Leisure\StaffController::class, 'destroy'])
            ->whereNumber('id')
            ->name('api.marketplace-client.organizer.leisure.staff.destroy');
        Route::get('/leisure/staff-checkins', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\Leisure\StaffController::class, 'checkins'])
            ->name('api.marketplace-client.organizer.leisure.staff.checkins');
        Route::get('/leisure/staff-export', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\Leisure\StaffController::class, 'export'])
            ->name('api.marketplace-client.organizer.leisure.staff.export');

        // Leisure products (TicketType CRUD din panou organizer)
        Route::get('/events/{event}/leisure/products', [OrganizerLeisureController::class, 'productsIndex'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.products.index');
        Route::post('/events/{event}/leisure/products', [OrganizerLeisureController::class, 'productStore'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.products.store');
        Route::post('/events/{event}/leisure/products/reorder', [OrganizerLeisureController::class, 'productsReorder'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.products.reorder');
        Route::put('/events/{event}/leisure/products/{product}', [OrganizerLeisureController::class, 'productUpdate'])
            ->whereNumber('event')->whereNumber('product')
            ->name('api.marketplace-client.organizer.leisure.products.update');
        Route::post('/events/{event}/leisure/products/{product}/duplicate', [OrganizerLeisureController::class, 'productDuplicate'])
            ->whereNumber('event')->whereNumber('product')
            ->name('api.marketplace-client.organizer.leisure.products.duplicate');
        Route::post('/events/{event}/leisure/products/{product}/status', [OrganizerLeisureController::class, 'productSetStatus'])
            ->whereNumber('event')->whereNumber('product')
            ->name('api.marketplace-client.organizer.leisure.products.status');
        Route::delete('/events/{event}/leisure/products/{product}', [OrganizerLeisureController::class, 'productDestroy'])
            ->whereNumber('event')->whereNumber('product')
            ->name('api.marketplace-client.organizer.leisure.products.destroy');
        Route::post('/events/{event}/leisure/upload-image', [OrganizerLeisureController::class, 'uploadProductImage'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.upload-image');

        // F7 — Boats + Rentals
        Route::get('/events/{event}/leisure/boats', [OrganizerLeisureController::class, 'boatsIndex'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.boats.index');
        Route::post('/events/{event}/leisure/boats/sync', [OrganizerLeisureController::class, 'boatsSync'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.boats.sync');
        Route::get('/events/{event}/leisure/active-rentals', [OrganizerLeisureController::class, 'activeRentals'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.rentals.active');
        Route::post('/events/{event}/leisure/boat-rentals/start', [OrganizerLeisureController::class, 'rentalStart'])
            ->whereNumber('event')
            ->name('api.marketplace-client.organizer.leisure.rentals.start');
        Route::post('/events/{event}/leisure/boat-rentals/{rental}/end', [OrganizerLeisureController::class, 'rentalEnd'])
            ->whereNumber('event')->whereNumber('rental')
            ->name('api.marketplace-client.organizer.leisure.rentals.end');
        Route::post('/events/{event}/leisure/boat-rentals/{rental}/finalize', [OrganizerLeisureController::class, 'rentalFinalize'])
            ->whereNumber('event')->whereNumber('rental')
            ->name('api.marketplace-client.organizer.leisure.rentals.finalize');

        // Circuitul Sanius (Sf. Ana): sanii pe tichetul de parcare, tractari offline,
        // plata la iesire. Oprit implicit; vezi SaniusController.
        Route::prefix('/events/{event}/leisure/sanius')->whereNumber('event')->group(function () {
            $c = \App\Http\Controllers\Api\MarketplaceClient\Organizer\Leisure\SaniusController::class;
            $n = 'api.marketplace-client.organizer.leisure.sanius.';
            Route::get('/me', [$c, 'me'])->name($n.'me');
            Route::get('/settings', [$c, 'settingsShow'])->name($n.'settings.show');
            Route::put('/settings', [$c, 'settingsUpdate'])->name($n.'settings.update');
            Route::post('/products/bootstrap', [$c, 'productsBootstrap'])->name($n.'products.bootstrap');
            Route::get('/sleds', [$c, 'sledsIndex'])->name($n.'sleds.index');
            Route::get('/desk/board', [$c, 'deskBoard'])->name($n.'desk.board');
            Route::post('/sleds', [$c, 'sledsStore'])->name($n.'sleds.store');
            Route::put('/sleds/{sled}', [$c, 'sledsUpdate'])->whereNumber('sled')->name($n.'sleds.update');
            Route::post('/tabs/resolve', [$c, 'tabsResolve'])->name($n.'tabs.resolve');
            Route::get('/tabs/lookup', [$c, 'tabsLookup'])->name($n.'tabs.lookup');
            Route::post('/tabs/{tab}/link', [$c, 'tabsLink'])->whereNumber('tab')->name($n.'tabs.link');
            Route::post('/tabs/{tab}/vehicle', [$c, 'tabsVehicle'])->whereNumber('tab')->name($n.'tabs.vehicle');
            Route::post('/tabs/{tab}/settle', [$c, 'tabsSettle'])->whereNumber('tab')->name($n.'tabs.settle');
            Route::post('/rentals/start', [$c, 'rentalsStart'])->name($n.'rentals.start');
            Route::post('/rentals/lookup', [$c, 'rentalsLookup'])->name($n.'rentals.lookup');
            Route::post('/rentals/return', [$c, 'rentalsReturn'])->name($n.'rentals.return');
            Route::get('/rentals/{rental}', [$c, 'rentalsShow'])->whereNumber('rental')->name($n.'rentals.show');
            Route::get('/rentals/{rental}/photo', [$c, 'rentalsPhoto'])->whereNumber('rental')->name($n.'rentals.photo');
            Route::post('/rentals/{rental}/lost', [$c, 'rentalsLost'])->whereNumber('rental')->name($n.'rentals.lost');
            Route::post('/tow/shift/start', [$c, 'towShiftStart'])->name($n.'tow.shift.start');
            Route::post('/tow/shift/end', [$c, 'towShiftEnd'])->name($n.'tow.shift.end');
            Route::post('/tow/ping', [$c, 'towPing'])->name($n.'tow.ping');
            Route::get('/tow/status', [$c, 'towStatus'])->name($n.'tow.status');
            Route::post('/tow/shifts/{shift}/unlock', [$c, 'towShiftUnlock'])->whereNumber('shift')->name($n.'tow.shifts.unlock');
            Route::post('/tow/shifts/{shift}/close', [$c, 'towShiftClose'])->whereNumber('shift')->name($n.'tow.shifts.close');
            Route::get('/reports/overview', [$c, 'reportsOverview'])->name($n.'reports.overview');
            Route::get('/prepay/quote', [$c, 'prepayQuote'])->name($n.'prepay.quote');
            Route::post('/prepay', [$c, 'prepay'])->name($n.'prepay');
            Route::post('/contracts', [$c, 'contractsStore'])->name($n.'contracts.store');
            Route::get('/contracts/pending', [$c, 'contractsPending'])->name($n.'contracts.pending');
            Route::get('/contracts/{contract}', [$c, 'contractsShow'])->whereNumber('contract')->name($n.'contracts.show');
            Route::post('/contracts/{contract}/sign', [$c, 'contractsSign'])->whereNumber('contract')->name($n.'contracts.sign');
            Route::post('/contracts/{contract}/paper', [$c, 'contractsPaper'])->whereNumber('contract')->name($n.'contracts.paper');
            Route::post('/contracts/{contract}/void', [$c, 'contractsVoid'])->whereNumber('contract')->name($n.'contracts.void');
            Route::get('/contracts/{contract}/pdf', [$c, 'contractsPdf'])->whereNumber('contract')->name($n.'contracts.pdf');
        });

        // F11 — Active shift pentru rolul curent
        Route::get('/me/active-shift', [OrganizerLeisureController::class, 'myActiveShift'])
            ->name('api.marketplace-client.organizer.me.active-shift');

        // POS — Generare factura B2B dupa o vanzare POS cu date firma
        Route::post('/orders/{order}/generate-invoice', [OrganizerLeisureController::class, 'generateInvoice'])
            ->whereNumber('order')
            ->name('api.marketplace-client.organizer.orders.generate-invoice');

        // Organizer Documents (Cerere avizare, Declaratie impozite)
        Route::get('/documents', [OrganizerDocumentController::class, 'index'])
            ->name('api.marketplace-client.organizer.documents');
        Route::get('/documents/events', [OrganizerDocumentController::class, 'eventsWithDocuments'])
            ->name('api.marketplace-client.organizer.documents.events');
        Route::get('/documents/event/{eventId}', [OrganizerDocumentController::class, 'forEvent'])
            ->name('api.marketplace-client.organizer.documents.for-event');
        Route::post('/documents/generate', [OrganizerDocumentController::class, 'generate'])
            ->name('api.marketplace-client.organizer.documents.generate');
        Route::get('/documents/{documentId}/download', [OrganizerDocumentController::class, 'download'])
            ->name('api.marketplace-client.organizer.documents.download');
        Route::get('/documents/{documentId}/view', [OrganizerDocumentController::class, 'view'])
            ->name('api.marketplace-client.organizer.documents.view');
        Route::post('/documents/{documentId}/regenerate', [OrganizerDocumentController::class, 'regenerate'])
            ->name('api.marketplace-client.organizer.documents.regenerate');
        // Self-service fiscal documents (cerere vizare, impozit + PV distrugere)
        Route::get('/documents/attention', [OrganizerDocumentController::class, 'attention'])
            ->name('api.marketplace-client.organizer.documents.attention');
        Route::get('/documents/fiscal/{eventId}', [OrganizerDocumentController::class, 'fiscalStatus'])
            ->whereNumber('eventId')
            ->name('api.marketplace-client.organizer.documents.fiscal');
        Route::post('/documents/fiscal/{eventId}/generate', [OrganizerDocumentController::class, 'fiscalGenerate'])
            ->whereNumber('eventId')
            ->name('api.marketplace-client.organizer.documents.fiscal.generate');
        Route::post('/documents/fiscal/{eventId}/filed', [OrganizerDocumentController::class, 'fiscalFiled'])
            ->whereNumber('eventId')
            ->name('api.marketplace-client.organizer.documents.fiscal.filed');
        Route::get('/documents/file/{ref}', [OrganizerDocumentController::class, 'fiscalFile'])
            ->where('ref', '[go][0-9]+')
            ->name('api.marketplace-client.organizer.documents.file');

        // Invitations
        Route::get('/invitations', [OrganizerInvitationsController::class, 'index'])
            ->name('api.marketplace-client.organizer.invitations');
        Route::get('/invitations/csv-template', [OrganizerInvitationsController::class, 'csvTemplate'])
            ->name('api.marketplace-client.organizer.invitations.csv-template');
        Route::post('/invitations/hold-seats', [OrganizerInvitationsController::class, 'holdSeats'])
            ->name('api.marketplace-client.organizer.invitations.hold-seats');
        Route::delete('/invitations/hold-seats', [OrganizerInvitationsController::class, 'releaseSeats'])
            ->name('api.marketplace-client.organizer.invitations.release-seats');
        Route::post('/invitations', [OrganizerInvitationsController::class, 'store'])
            ->name('api.marketplace-client.organizer.invitations.store');
        Route::get('/invitations/{batch}', [OrganizerInvitationsController::class, 'show'])
            ->name('api.marketplace-client.organizer.invitations.show');
        Route::post('/invitations/{batch}/generate', [OrganizerInvitationsController::class, 'generate'])
            ->name('api.marketplace-client.organizer.invitations.generate');
        Route::get('/invitations/{batch}/invites', [OrganizerInvitationsController::class, 'invitations'])
            ->name('api.marketplace-client.organizer.invitations.list');
        Route::post('/invitations/{batch}/send', [OrganizerInvitationsController::class, 'send'])
            ->name('api.marketplace-client.organizer.invitations.send');
        Route::get('/invitations/{batch}/download', [OrganizerInvitationsController::class, 'download'])
            ->name('api.marketplace-client.organizer.invitations.download');
        Route::get('/invitations/{batch}/invites/{invite}/download', [OrganizerInvitationsController::class, 'downloadInvite'])
            ->name('api.marketplace-client.organizer.invitations.download-invite');
        Route::post('/invitations/{batch}/void', [OrganizerInvitationsController::class, 'void'])
            ->name('api.marketplace-client.organizer.invitations.void');
        Route::delete('/invitations/{batch}/invites', [OrganizerInvitationsController::class, 'deleteInvites'])
            ->name('api.marketplace-client.organizer.invitations.delete-invites');
        Route::get('/invitations/{batch}/stats', [OrganizerInvitationsController::class, 'stats'])
            ->name('api.marketplace-client.organizer.invitations.stats');
        Route::delete('/invitations/{batch}', [OrganizerInvitationsController::class, 'destroy'])
            ->name('api.marketplace-client.organizer.invitations.destroy');

        // Refund Reports
        Route::get('/refunds', [OrganizerRefundReportController::class, 'index'])
            ->name('api.marketplace-client.organizer.refunds');
        Route::get('/refunds/statistics', [OrganizerRefundReportController::class, 'statistics'])
            ->name('api.marketplace-client.organizer.refunds.statistics');
        Route::get('/refunds/export', [OrganizerRefundReportController::class, 'export'])
            ->name('api.marketplace-client.organizer.refunds.export');
        Route::get('/refunds/{refund}', [OrganizerRefundReportController::class, 'show'])
            ->name('api.marketplace-client.organizer.refunds.show');

        // Services (Extra Services / Servicii Extra)
        Route::get('/services/pricing', [OrganizerServiceOrderController::class, 'pricing'])
            ->name('api.marketplace-client.organizer.services.pricing');
        Route::get('/services/types', [OrganizerServiceOrderController::class, 'types'])
            ->name('api.marketplace-client.organizer.services.types');
        Route::get('/services/stats', [OrganizerServiceOrderController::class, 'stats'])
            ->name('api.marketplace-client.organizer.services.stats');
        Route::get('/services/email-audiences', [OrganizerServiceOrderController::class, 'emailAudiences'])
            ->name('api.marketplace-client.organizer.services.email-audiences');
        Route::get('/services/orders', [OrganizerServiceOrderController::class, 'index'])
            ->name('api.marketplace-client.organizer.services.orders');
        Route::post('/services/orders', [OrganizerServiceOrderController::class, 'store'])
            ->name('api.marketplace-client.organizer.services.orders.store');
        // Alias so /services/orders/stats resolves to stats() instead of being
        // captured by the {uuid} route (which fed "stats" into a Postgres uuid
        // cast → 22P02 500). Must stay BEFORE the {uuid} routes.
        Route::get('/services/orders/stats', [OrganizerServiceOrderController::class, 'stats'])
            ->name('api.marketplace-client.organizer.services.orders.stats');
        Route::get('/services/orders/{uuid}', [OrganizerServiceOrderController::class, 'show'])
            ->whereUuid('uuid')
            ->name('api.marketplace-client.organizer.services.orders.show');
        Route::post('/services/orders/{uuid}/cancel', [OrganizerServiceOrderController::class, 'cancel'])
            ->whereUuid('uuid')
            ->name('api.marketplace-client.organizer.services.orders.cancel');
        Route::post('/services/orders/{uuid}/pay', [OrganizerServiceOrderController::class, 'pay'])
            ->whereUuid('uuid')
            ->name('api.marketplace-client.organizer.services.orders.pay');
        Route::post('/services/orders/{uuid}/tracking-pixels', [OrganizerServiceOrderController::class, 'updateTrackingPixels'])
            ->whereUuid('uuid')
            ->name('api.marketplace-client.organizer.services.orders.tracking-pixels');

        // Notifications
        Route::get('/notifications', [OrganizerNotificationController::class, 'index'])
            ->name('api.marketplace-client.organizer.notifications');
        Route::get('/notifications/unread-count', [OrganizerNotificationController::class, 'unreadCount'])
            ->name('api.marketplace-client.organizer.notifications.unread-count');
        Route::get('/notifications/recent', [OrganizerNotificationController::class, 'recent'])
            ->name('api.marketplace-client.organizer.notifications.recent');
        Route::get('/notifications/types', [OrganizerNotificationController::class, 'types'])
            ->name('api.marketplace-client.organizer.notifications.types');
        Route::post('/notifications/{id}/read', [OrganizerNotificationController::class, 'markRead'])
            ->name('api.marketplace-client.organizer.notifications.mark-read');
        Route::post('/notifications/read-all', [OrganizerNotificationController::class, 'markAllRead'])
            ->name('api.marketplace-client.organizer.notifications.mark-all-read');
        Route::delete('/notifications/{id}', [OrganizerNotificationController::class, 'destroy'])
            ->name('api.marketplace-client.organizer.notifications.destroy');
        Route::delete('/notifications/clear-read', [OrganizerNotificationController::class, 'clearRead'])
            ->name('api.marketplace-client.organizer.notifications.clear-read');
        Route::post('/notifications/emergency-report', [OrganizerNotificationController::class, 'reportEmergency'])
            ->name('api.marketplace-client.organizer.notifications.emergency-report');

        // Support tickets — beta-gated via config('support.allowed_opener_ids.organizer').
        // The controller enforces the gate; routes stay registered so the
        // 403 explains itself instead of looking like a missing endpoint.
        Route::get('/support/departments', [OrganizerSupportController::class, 'departments'])
            ->name('api.marketplace-client.organizer.support.departments');
        Route::get('/support/tickets', [OrganizerSupportController::class, 'index'])
            ->name('api.marketplace-client.organizer.support.tickets');
        Route::post('/support/tickets', [OrganizerSupportController::class, 'store'])
            ->name('api.marketplace-client.organizer.support.tickets.store');
        Route::get('/support/tickets/{id}', [OrganizerSupportController::class, 'show'])
            ->whereNumber('id')
            ->name('api.marketplace-client.organizer.support.tickets.show');
        Route::post('/support/tickets/{id}/messages', [OrganizerSupportController::class, 'reply'])
            ->whereNumber('id')
            ->name('api.marketplace-client.organizer.support.tickets.reply');
        Route::post('/support/tickets/{id}/close', [OrganizerSupportController::class, 'close'])
            ->whereNumber('id')
            ->name('api.marketplace-client.organizer.support.tickets.close');
        Route::post('/support/tickets/{id}/reopen', [OrganizerSupportController::class, 'reopen'])
            ->whereNumber('id')
            ->name('api.marketplace-client.organizer.support.tickets.reopen');

        // Share links — DB-backed replacement for the proxy.php JSON file
        // that kept disappearing across deploys. Scoped to the
        // authenticated organizer; the public read path is registered
        // separately above under /marketplace-client/share/{code}/data.
        Route::get('/share-links', [OrganizerShareLinkController::class, 'index'])
            ->name('api.marketplace-client.organizer.share-links.index');
        Route::post('/share-links', [OrganizerShareLinkController::class, 'store'])
            ->name('api.marketplace-client.organizer.share-links.store');
        Route::get('/share-links/{code}', [OrganizerShareLinkController::class, 'show'])
            ->where('code', '[A-Za-z0-9]{6,20}')
            ->name('api.marketplace-client.organizer.share-links.show');
        Route::put('/share-links/{code}', [OrganizerShareLinkController::class, 'update'])
            ->where('code', '[A-Za-z0-9]{6,20}')
            ->name('api.marketplace-client.organizer.share-links.update');
        Route::delete('/share-links/{code}', [OrganizerShareLinkController::class, 'destroy'])
            ->where('code', '[A-Za-z0-9]{6,20}')
            ->name('api.marketplace-client.organizer.share-links.destroy');

        // Billing & Invoices
        Route::get('/invoices', [OrganizerBillingController::class, 'invoices'])
            ->name('api.marketplace-client.organizer.invoices');
        // NOTE: must precede /invoices/{invoice} so "export" isn't captured as an id.
        Route::get('/invoices/export', [OrganizerBillingController::class, 'exportInvoices'])
            ->name('api.marketplace-client.organizer.invoices.export');
        Route::get('/invoices/{invoice}', [OrganizerBillingController::class, 'showInvoice'])
            ->name('api.marketplace-client.organizer.invoices.show');
        Route::get('/billing-info', [OrganizerBillingController::class, 'billingInfo'])
            ->name('api.marketplace-client.organizer.billing-info');
        Route::get('/payment-methods', [OrganizerBillingController::class, 'paymentMethods'])
            ->name('api.marketplace-client.organizer.payment-methods');

        // Facturi pe firmă cerute de clienți pentru biletele organizatorului
        Route::get('/company-invoices', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\CompanyInvoiceController::class, 'index'])
            ->name('api.marketplace-client.organizer.company-invoices');
        Route::post('/company-invoices/{id}/upload', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\CompanyInvoiceController::class, 'upload'])
            ->whereNumber('id')
            ->middleware('throttle:30,1')
            ->name('api.marketplace-client.organizer.company-invoices.upload');
        Route::get('/company-invoices/{id}/file', [\App\Http\Controllers\Api\MarketplaceClient\Organizer\CompanyInvoiceController::class, 'file'])
            ->whereNumber('id')
            ->name('api.marketplace-client.organizer.company-invoices.file');
    });
});

/*
|--------------------------------------------------------------------------
| Marketplace Customer API Routes
|--------------------------------------------------------------------------
|
| API endpoints for marketplace customers (ticket buyers on a marketplace).
| Customers can view orders, tickets, and manage their profile.
|
*/

use App\Http\Controllers\Api\MarketplaceClient\Customer\AuthController as CustomerAuthController;
use App\Http\Controllers\Api\MarketplaceClient\Customer\AccountController as CustomerAccountController;
use App\Http\Controllers\Api\MarketplaceClient\Customer\TicketTransferController as CustomerTicketTransferController;
use App\Http\Controllers\Api\MarketplaceClient\Customer\RefundController as CustomerRefundController;
use App\Http\Controllers\Api\MarketplaceClient\Customer\GiftCardController as CustomerGiftCardController;
use App\Http\Controllers\Api\MarketplaceClient\Customer\StatsController as CustomerStatsController;
use App\Http\Controllers\Api\MarketplaceClient\Customer\ReviewsController as CustomerReviewsController;
use App\Http\Controllers\Api\MarketplaceClient\Customer\WatchlistController as CustomerWatchlistController;
use App\Http\Controllers\Api\MarketplaceClient\Customer\RewardsController as CustomerRewardsController;
use App\Http\Controllers\Api\MarketplaceClient\Customer\NotificationsController as CustomerNotificationsController;
use App\Http\Controllers\Api\MarketplaceClient\Customer\ReferralsController as CustomerReferralsController;

// Unified multi-realm detection used by ambilet.ro /autentificare —
// same email + password tried against customer, organizer, and venue-
// owner realms in one request. Returns every role that authenticated
// so the frontend can show a switcher when the same person holds
// multiple accounts on this marketplace. The three per-realm login
// endpoints below stay untouched so existing consumers (organizer
// PHP portal, mobile app) keep working exactly as before.
Route::prefix('marketplace-client/auth')->middleware(['throttle:60,1', 'marketplace.auth'])->group(function () {
    Route::post('/multi-login', [\App\Http\Controllers\Api\MarketplaceClient\MultiAuthController::class, 'login'])
        ->name('api.marketplace-client.auth.multi-login');
});

Route::prefix('marketplace-client/customer')->middleware(['throttle:120,1', 'marketplace.auth'])->group(function () {
    // Public routes (no customer auth)
    Route::post('/register', [CustomerAuthController::class, 'register'])
        ->name('api.marketplace-client.customer.register');
    Route::post('/login', [CustomerAuthController::class, 'login'])
        ->name('api.marketplace-client.customer.login');
    Route::post('/forgot-password', [CustomerAuthController::class, 'forgotPassword'])
        ->name('api.marketplace-client.customer.forgot-password');

    // Order recovery (guest lookup by order number + email). Tighter
    // throttle on top of the group's 120/min to blunt order-number guessing.
    Route::post('/recover-order', [\App\Http\Controllers\Api\MarketplaceClient\Customer\OrderRecoveryController::class, 'recover'])
        ->middleware('throttle:10,1,recover-order:')
        ->name('api.marketplace-client.customer.recover-order');
    Route::post('/reset-password', [CustomerAuthController::class, 'resetPassword'])
        ->name('api.marketplace-client.customer.reset-password');
    Route::post('/verify-email', [CustomerAuthController::class, 'verifyEmail'])
        ->name('api.marketplace-client.customer.verify-email');
    Route::post('/resend-verification', [CustomerAuthController::class, 'resendVerification'])
        ->name('api.marketplace-client.customer.resend-verification');
    Route::post('/newsletter/subscribe', [CustomerAuthController::class, 'subscribeNewsletter'])
        ->name('api.marketplace-client.customer.newsletter.subscribe');

    // Protected routes (require customer auth)
    Route::middleware('auth:sanctum')->group(function () {
        // Auth
        Route::post('/logout', [CustomerAuthController::class, 'logout'])
            ->name('api.marketplace-client.customer.logout');
        Route::get('/me', [CustomerAuthController::class, 'me'])
            ->name('api.marketplace-client.customer.me');

        // Attach a recovered (guest) order to the logged-in account.
        Route::post('/recover-order/attach', [\App\Http\Controllers\Api\MarketplaceClient\Customer\OrderRecoveryController::class, 'attach'])
            ->name('api.marketplace-client.customer.recover-order.attach');

        // Customer support tickets (v1: list + show + create + reply + meta)
        Route::get('/support-meta', [\App\Http\Controllers\Api\MarketplaceClient\Customer\SupportController::class, 'meta'])
            ->name('api.marketplace-client.customer.support.meta');
        Route::get('/support-tickets', [\App\Http\Controllers\Api\MarketplaceClient\Customer\SupportController::class, 'index'])
            ->name('api.marketplace-client.customer.support.index');
        Route::post('/support-tickets', [\App\Http\Controllers\Api\MarketplaceClient\Customer\SupportController::class, 'store'])
            ->middleware('throttle:10,1,support-ticket:')
            ->name('api.marketplace-client.customer.support.store');
        Route::get('/support-tickets/{ticket}', [\App\Http\Controllers\Api\MarketplaceClient\Customer\SupportController::class, 'show'])
            ->whereNumber('ticket')
            ->name('api.marketplace-client.customer.support.show');
        Route::post('/support-tickets/{ticket}/messages', [\App\Http\Controllers\Api\MarketplaceClient\Customer\SupportController::class, 'reply'])
            ->whereNumber('ticket')
            ->middleware('throttle:30,1,support-reply:')
            ->name('api.marketplace-client.customer.support.reply');
        // Saved itineraries from the bilete.online trip planner. The planner itself needs no
        // server -- a plan lives in its URL -- so these only serve the ones kept on an account.
        Route::get('/trip-plans', [\App\Http\Controllers\Api\MarketplaceClient\Customer\TripPlansController::class, 'index'])
            ->name('api.marketplace-client.customer.trip-plans.index');
        Route::post('/trip-plans', [\App\Http\Controllers\Api\MarketplaceClient\Customer\TripPlansController::class, 'store'])
            ->middleware('throttle:60,1,trip-plan:')
            ->name('api.marketplace-client.customer.trip-plans.store');
        Route::get('/trip-plans/{token}', [\App\Http\Controllers\Api\MarketplaceClient\Customer\TripPlansController::class, 'show'])
            ->where('token', '[a-z0-9]{8,32}')
            ->name('api.marketplace-client.customer.trip-plans.show');
        Route::delete('/trip-plans/{token}', [\App\Http\Controllers\Api\MarketplaceClient\Customer\TripPlansController::class, 'destroy'])
            ->where('token', '[a-z0-9]{8,32}')
            ->name('api.marketplace-client.customer.trip-plans.destroy');

        Route::put('/profile', [CustomerAuthController::class, 'updateProfile'])
            ->name('api.marketplace-client.customer.profile.update');
        Route::put('/password', [CustomerAuthController::class, 'updatePassword'])
            ->name('api.marketplace-client.customer.password.update');
        Route::put('/marketing', [CustomerAuthController::class, 'updateMarketingPreferences'])
            ->name('api.marketplace-client.customer.marketing.update');
        Route::put('/settings', [CustomerAuthController::class, 'updateSettings'])
            ->name('api.marketplace-client.customer.settings.update');

        // Account
        // NOTE: these MUST stay on CustomerAccountController (the MarketplaceClient
        // one). TenantAccountController is the tenant-client controller: it has no
        // upcomingTickets/allTickets/ticketDetail/pastEvents at all, and its
        // orders/deleteAccount resolve a TENANT from ?tenant=/hostname, which a
        // marketplace request never sends.
        Route::get('/orders', [CustomerAccountController::class, 'orders'])
            ->name('api.marketplace-client.customer.orders');
        Route::get('/orders/{order}', [CustomerAccountController::class, 'orderDetail'])
            ->name('api.marketplace-client.customer.orders.show');
        Route::get('/company-invoices', [\App\Http\Controllers\Api\MarketplaceClient\Customer\CompanyInvoiceController::class, 'index'])
            ->name('api.marketplace-client.customer.company-invoices');
        Route::post('/orders/{order}/company-invoice', [\App\Http\Controllers\Api\MarketplaceClient\Customer\CompanyInvoiceController::class, 'request'])
            ->middleware('throttle:10,1,company-invoice:')
            ->name('api.marketplace-client.customer.orders.company-invoice');
        Route::get('/orders/{order}/company-invoices/{invoice}/download', [\App\Http\Controllers\Api\MarketplaceClient\Customer\CompanyInvoiceController::class, 'download'])
            ->whereNumber('invoice')
            ->name('api.marketplace-client.customer.orders.company-invoice.download');
        Route::get('/tickets', [CustomerAccountController::class, 'upcomingTickets'])
            ->name('api.marketplace-client.customer.tickets');
        Route::get('/tickets/all', [CustomerAccountController::class, 'allTickets'])
            ->name('api.marketplace-client.customer.tickets.all');
        Route::get('/tickets/{ticket}', [CustomerAccountController::class, 'ticketDetail'])
            ->name('api.marketplace-client.customer.tickets.show');
        Route::get('/past-events', [CustomerAccountController::class, 'pastEvents'])
            ->name('api.marketplace-client.customer.past-events');
        Route::delete('/account', [CustomerAccountController::class, 'deleteAccount'])
            ->name('api.marketplace-client.customer.account.delete');

        // Avatar
        Route::post('/avatar', [CustomerAuthController::class, 'uploadAvatar'])
            ->name('api.marketplace-client.customer.avatar.upload');

        // Dashboard "bundle" — single round-trip that aggregates everything
        // /cont needs. Reduces a 10-call init() down to 1 backend request.
        Route::get('/dashboard-bundle', [\App\Http\Controllers\Api\MarketplaceClient\Customer\DashboardController::class, 'bundle'])
            ->name('api.marketplace-client.customer.dashboard-bundle');

        // Dashboard Stats
        Route::get('/stats', [CustomerStatsController::class, 'index'])
            ->name('api.marketplace-client.customer.stats');
        Route::get('/stats/upcoming-events', [CustomerStatsController::class, 'upcomingEvents'])
            ->name('api.marketplace-client.customer.stats.upcoming-events');

        // Profile Data (rich computed data)
        Route::get('/profile-data', [CustomerStatsController::class, 'profileData'])
            ->name('api.marketplace-client.customer.profile-data');

        // Smart Suggestions (cities, venues from order history for progressive profiling)
        Route::get('/smart-suggestions', [CustomerStatsController::class, 'smartSuggestions'])
            ->name('api.marketplace-client.customer.smart-suggestions');

        // Personalised activity recommendations — server-side ranked using
        // settings.interests + history + family + points; replaces the JS
        // heuristic previously used by /cont/recomandari.
        Route::get('/recommendations', [\App\Http\Controllers\Api\MarketplaceClient\Customer\RecommendationsController::class, 'index'])
            ->name('api.marketplace-client.customer.recommendations');

        // Reviews
        Route::get('/reviews/meta', [CustomerReviewsController::class, 'meta'])
            ->name('api.marketplace-client.customer.reviews.meta');
        Route::get('/reviews', [CustomerReviewsController::class, 'index'])
            ->name('api.marketplace-client.customer.reviews');
        Route::post('/reviews', [CustomerReviewsController::class, 'store'])
            ->name('api.marketplace-client.customer.reviews.store');
        Route::get('/reviews/events-to-review', [CustomerReviewsController::class, 'eventsToReview'])
            ->name('api.marketplace-client.customer.reviews.events-to-review');
        Route::get('/reviews/{review}', [CustomerReviewsController::class, 'show'])
            ->name('api.marketplace-client.customer.reviews.show');
        Route::put('/reviews/{review}', [CustomerReviewsController::class, 'update'])
            ->name('api.marketplace-client.customer.reviews.update');
        Route::delete('/reviews/{review}', [CustomerReviewsController::class, 'destroy'])
            ->name('api.marketplace-client.customer.reviews.destroy');

        // Watchlist
        Route::get('/watchlist', [CustomerWatchlistController::class, 'index'])
            ->name('api.marketplace-client.customer.watchlist');
        Route::post('/watchlist', [CustomerWatchlistController::class, 'store'])
            ->name('api.marketplace-client.customer.watchlist.store');
        Route::put('/watchlist/{event}', [CustomerWatchlistController::class, 'update'])
            ->name('api.marketplace-client.customer.watchlist.update');
        Route::delete('/watchlist/{event}', [CustomerWatchlistController::class, 'destroy'])
            ->name('api.marketplace-client.customer.watchlist.destroy');
        Route::get('/watchlist/check/{event}', [CustomerWatchlistController::class, 'check'])
            ->name('api.marketplace-client.customer.watchlist.check');

        // Rewards & Points
        Route::get('/rewards', [CustomerRewardsController::class, 'index'])
            ->name('api.marketplace-client.customer.rewards');
        Route::get('/rewards/history', [CustomerRewardsController::class, 'history'])
            ->name('api.marketplace-client.customer.rewards.history');
        Route::get('/rewards/badges', [CustomerRewardsController::class, 'badges'])
            ->name('api.marketplace-client.customer.rewards.badges');
        Route::get('/rewards/available', [CustomerRewardsController::class, 'availableRewards'])
            ->name('api.marketplace-client.customer.rewards.available');
        Route::post('/rewards/redeem', [CustomerRewardsController::class, 'redeem'])
            ->name('api.marketplace-client.customer.rewards.redeem');
        Route::get('/rewards/redemptions', [CustomerRewardsController::class, 'redemptions'])
            ->name('api.marketplace-client.customer.rewards.redemptions');

        // Loyalty config (tiers + points-per-lei + redeem caps) — replaces
        // the client-side hardcoded ladder in rewards.php / dashboard / recos
        Route::get('/rewards/config', [CustomerRewardsController::class, 'config'])
            ->name('api.marketplace-client.customer.rewards.config');

        // Notifications
        Route::get('/notifications', [CustomerNotificationsController::class, 'index'])
            ->name('api.marketplace-client.customer.notifications');
        Route::get('/notifications/unread-count', [CustomerNotificationsController::class, 'unreadCount'])
            ->name('api.marketplace-client.customer.notifications.unread-count');
        Route::post('/notifications/mark-read', [CustomerNotificationsController::class, 'markRead'])
            ->name('api.marketplace-client.customer.notifications.mark-read');
        Route::delete('/notifications/{notification}', [CustomerNotificationsController::class, 'destroy'])
            ->name('api.marketplace-client.customer.notifications.destroy');
        Route::get('/notifications/settings', [CustomerNotificationsController::class, 'settings'])
            ->name('api.marketplace-client.customer.notifications.settings');
        Route::put('/notifications/settings', [CustomerNotificationsController::class, 'updateSettings'])
            ->name('api.marketplace-client.customer.notifications.settings.update');

        // Referrals
        Route::get('/referrals', [CustomerReferralsController::class, 'index'])
            ->name('api.marketplace-client.customer.referrals');
        Route::post('/referrals/regenerate', [CustomerReferralsController::class, 'regenerateCode'])
            ->name('api.marketplace-client.customer.referrals.regenerate');
        Route::get('/referrals/leaderboard', [CustomerReferralsController::class, 'leaderboard'])
            ->name('api.marketplace-client.customer.referrals.leaderboard');
        Route::post('/referrals/claim', [CustomerReferralsController::class, 'claimRewards'])
            ->name('api.marketplace-client.customer.referrals.claim');

        // Ticket Transfers
        // Instant customer-to-customer transfer used by /cont/bilete on
        // ambilet + tics. Recipient must already have an account on this
        // marketplace; ownership flips immediately, no pending-accept dance.
        Route::post('/transfers/direct', [CustomerTicketTransferController::class, 'transferDirect'])
            ->name('api.marketplace-client.customer.transfers.direct');
        Route::post('/transfers', [CustomerTicketTransferController::class, 'initiate'])
            ->name('api.marketplace-client.customer.transfers.initiate');
        Route::get('/transfers/outgoing', [CustomerTicketTransferController::class, 'outgoing'])
            ->name('api.marketplace-client.customer.transfers.outgoing');
        Route::get('/transfers/incoming', [CustomerTicketTransferController::class, 'incoming'])
            ->name('api.marketplace-client.customer.transfers.incoming');
        Route::post('/transfers/{transfer}/cancel', [CustomerTicketTransferController::class, 'cancel'])
            ->name('api.marketplace-client.customer.transfers.cancel');
        Route::post('/transfers/{transfer}/accept', [CustomerTicketTransferController::class, 'accept'])
            ->name('api.marketplace-client.customer.transfers.accept');
        Route::post('/transfers/{transfer}/reject', [CustomerTicketTransferController::class, 'reject'])
            ->name('api.marketplace-client.customer.transfers.reject');

        // Refund Requests
        Route::get('/refunds', [CustomerRefundController::class, 'index'])
            ->name('api.marketplace-client.customer.refunds');
        Route::get('/refunds/reasons', [CustomerRefundController::class, 'reasons'])
            ->name('api.marketplace-client.customer.refunds.reasons');
        Route::post('/refunds/check-eligibility', [CustomerRefundController::class, 'checkEligibility'])
            ->name('api.marketplace-client.customer.refunds.check-eligibility');
        Route::post('/refunds', [CustomerRefundController::class, 'store'])
            ->name('api.marketplace-client.customer.refunds.store');
        Route::get('/refunds/{refund}', [CustomerRefundController::class, 'show'])
            ->name('api.marketplace-client.customer.refunds.show');
        Route::post('/refunds/{refund}/cancel', [CustomerRefundController::class, 'cancel'])
            ->name('api.marketplace-client.customer.refunds.cancel');

        // Gift Cards (authenticated - for viewing own gift cards)
        Route::get('/gift-cards', [CustomerGiftCardController::class, 'myGiftCards'])
            ->name('api.marketplace-client.customer.gift-cards');
        Route::post('/gift-cards/claim', [CustomerGiftCardController::class, 'claim'])
            ->name('api.marketplace-client.customer.gift-cards.claim');
        Route::get('/gift-cards/{giftCard}/transactions', [CustomerGiftCardController::class, 'transactions'])
            ->name('api.marketplace-client.customer.gift-cards.transactions');
        Route::post('/gift-cards/{id}/resend', [CustomerGiftCardController::class, 'resend'])
            ->whereNumber('id')
            ->name('api.marketplace-client.customer.gift-cards.resend');

        // === bilete.online /cont/setari extra features (2026-05-30) ===

        // 2FA — setup, confirm, disable, regenerate-codes, status
        Route::get('/2fa/status', [\App\Http\Controllers\Api\MarketplaceClient\Customer\TwoFactorController::class, 'status'])
            ->name('api.marketplace-client.customer.2fa.status');
        Route::post('/2fa/initiate', [\App\Http\Controllers\Api\MarketplaceClient\Customer\TwoFactorController::class, 'initiate'])
            ->name('api.marketplace-client.customer.2fa.initiate');
        Route::post('/2fa/confirm', [\App\Http\Controllers\Api\MarketplaceClient\Customer\TwoFactorController::class, 'confirm'])
            ->name('api.marketplace-client.customer.2fa.confirm');
        Route::post('/2fa/disable', [\App\Http\Controllers\Api\MarketplaceClient\Customer\TwoFactorController::class, 'disable'])
            ->name('api.marketplace-client.customer.2fa.disable');
        Route::post('/2fa/recovery-codes/regenerate', [\App\Http\Controllers\Api\MarketplaceClient\Customer\TwoFactorController::class, 'regenerateRecoveryCodes'])
            ->name('api.marketplace-client.customer.2fa.recovery-codes.regenerate');

        // Sessions (active Sanctum tokens)
        Route::get('/sessions', [\App\Http\Controllers\Api\MarketplaceClient\Customer\SessionsController::class, 'index'])
            ->name('api.marketplace-client.customer.sessions');
        Route::delete('/sessions/{id}', [\App\Http\Controllers\Api\MarketplaceClient\Customer\SessionsController::class, 'destroy'])
            ->whereNumber('id')
            ->name('api.marketplace-client.customer.sessions.destroy');
        Route::delete('/sessions/all', [\App\Http\Controllers\Api\MarketplaceClient\Customer\SessionsController::class, 'destroyAllOthers'])
            ->name('api.marketplace-client.customer.sessions.destroy-others');

        // Beneficiaries (Familie)
        Route::get('/beneficiaries', [\App\Http\Controllers\Api\MarketplaceClient\Customer\BeneficiariesController::class, 'index'])
            ->name('api.marketplace-client.customer.beneficiaries');
        Route::post('/beneficiaries', [\App\Http\Controllers\Api\MarketplaceClient\Customer\BeneficiariesController::class, 'store'])
            ->middleware('throttle:30,1,beneficiary:')
            ->name('api.marketplace-client.customer.beneficiaries.store');
        Route::put('/beneficiaries/{id}', [\App\Http\Controllers\Api\MarketplaceClient\Customer\BeneficiariesController::class, 'update'])
            ->whereNumber('id')
            ->name('api.marketplace-client.customer.beneficiaries.update');
        Route::delete('/beneficiaries/{id}', [\App\Http\Controllers\Api\MarketplaceClient\Customer\BeneficiariesController::class, 'destroy'])
            ->whereNumber('id')
            ->name('api.marketplace-client.customer.beneficiaries.destroy');

        // Payment methods (Stripe saved cards)
        Route::get('/payment-methods', [\App\Http\Controllers\Api\MarketplaceClient\Customer\PaymentMethodsController::class, 'index'])
            ->name('api.marketplace-client.customer.payment-methods');
        Route::post('/payment-methods/setup-intent', [\App\Http\Controllers\Api\MarketplaceClient\Customer\PaymentMethodsController::class, 'createSetupIntent'])
            ->middleware('throttle:20,1,pm-setup:')
            ->name('api.marketplace-client.customer.payment-methods.setup-intent');
        Route::post('/payment-methods/confirm', [\App\Http\Controllers\Api\MarketplaceClient\Customer\PaymentMethodsController::class, 'confirmSetup'])
            ->middleware('throttle:20,1,pm-confirm:')
            ->name('api.marketplace-client.customer.payment-methods.confirm');
        Route::put('/payment-methods/{id}/default', [\App\Http\Controllers\Api\MarketplaceClient\Customer\PaymentMethodsController::class, 'setDefault'])
            ->whereNumber('id')
            ->name('api.marketplace-client.customer.payment-methods.default');
        Route::delete('/payment-methods/{id}', [\App\Http\Controllers\Api\MarketplaceClient\Customer\PaymentMethodsController::class, 'destroy'])
            ->whereNumber('id')
            ->name('api.marketplace-client.customer.payment-methods.destroy');

        // GDPR export
        Route::post('/gdpr/export', [\App\Http\Controllers\Api\MarketplaceClient\Customer\DataExportController::class, 'request'])
            ->middleware('throttle:5,60,gdpr-export:')
            ->name('api.marketplace-client.customer.gdpr.export');
        Route::get('/gdpr/export/status', [\App\Http\Controllers\Api\MarketplaceClient\Customer\DataExportController::class, 'status'])
            ->name('api.marketplace-client.customer.gdpr.export.status');
    });

    // 2FA login step 2 (challenge → token). PUBLIC, no auth required.
    Route::post('/2fa/login', [\App\Http\Controllers\Api\MarketplaceClient\Customer\TwoFactorController::class, 'loginVerify'])
        ->middleware('throttle:10,1,2fa-login:')
        ->name('api.marketplace-client.customer.2fa.login');

    // Public transfer acceptance (by token, no auth required)
    Route::post('/transfers/accept-by-token', [CustomerTicketTransferController::class, 'acceptByToken'])
        ->name('api.marketplace-client.customer.transfers.accept-by-token');

    // Public referral tracking (no auth required)
    Route::post('/referrals/track-click', [CustomerReferralsController::class, 'trackClick'])
        ->name('api.marketplace-client.customer.referrals.track-click');
    Route::get('/referrals/validate', [CustomerReferralsController::class, 'validateCode'])
        ->name('api.marketplace-client.customer.referrals.validate');

    // Cart (public, session-based)
    Route::get('/cart', [App\Http\Controllers\Api\MarketplaceClient\Customer\CartController::class, 'index'])
        ->name('api.marketplace-client.customer.cart');
    Route::post('/cart/items', [App\Http\Controllers\Api\MarketplaceClient\Customer\CartController::class, 'addItem'])
        ->name('api.marketplace-client.customer.cart.add');
    Route::post('/cart/items/with-seats', [App\Http\Controllers\Api\MarketplaceClient\Customer\CartController::class, 'addItemWithSeats'])
        ->name('api.marketplace-client.customer.cart.add-with-seats');
    Route::put('/cart/items/{itemKey}', [App\Http\Controllers\Api\MarketplaceClient\Customer\CartController::class, 'updateItem'])
        ->name('api.marketplace-client.customer.cart.update');
    Route::delete('/cart/items/{itemKey}', [App\Http\Controllers\Api\MarketplaceClient\Customer\CartController::class, 'removeItem'])
        ->name('api.marketplace-client.customer.cart.remove');
    Route::delete('/cart/seats', [App\Http\Controllers\Api\MarketplaceClient\Customer\CartController::class, 'releaseSeats'])
        ->name('api.marketplace-client.customer.cart.release-seats');
    Route::delete('/cart', [App\Http\Controllers\Api\MarketplaceClient\Customer\CartController::class, 'clear'])
        ->name('api.marketplace-client.customer.cart.clear');
    Route::post('/cart/promo-code', [App\Http\Controllers\Api\MarketplaceClient\Customer\CartController::class, 'applyPromoCode'])
        ->name('api.marketplace-client.customer.cart.promo-code');
    Route::delete('/cart/promo-code', [App\Http\Controllers\Api\MarketplaceClient\Customer\CartController::class, 'removePromoCode'])
        ->name('api.marketplace-client.customer.cart.promo-code.remove');

    // Checkout
    Route::get('/checkout/summary', [App\Http\Controllers\Api\MarketplaceClient\Customer\CheckoutController::class, 'summary'])
        ->name('api.marketplace-client.customer.checkout.summary');
    Route::post('/checkout', [App\Http\Controllers\Api\MarketplaceClient\Customer\CheckoutController::class, 'checkout'])
        ->name('api.marketplace-client.customer.checkout');
    // Factură pe persoană juridică: datele firmei după CUI (ANAF), fără cont
    Route::post('/company-invoice/lookup', [App\Http\Controllers\Api\MarketplaceClient\Customer\CompanyInvoiceController::class, 'lookup'])
        ->middleware('throttle:20,1')
        ->name('api.marketplace-client.customer.company-invoice.lookup');

    // Gift Cards (public - for purchasing and checking balance)
    Route::get('/gift-cards/options', [CustomerGiftCardController::class, 'options'])
        ->name('api.marketplace-client.customer.gift-cards.options');
    Route::post('/gift-cards/purchase', [CustomerGiftCardController::class, 'purchase'])
        ->name('api.marketplace-client.customer.gift-cards.purchase');
    Route::post('/gift-cards/complete-purchase', [CustomerGiftCardController::class, 'completePurchase'])
        ->name('api.marketplace-client.customer.gift-cards.complete-purchase');
    Route::post('/gift-cards/check-balance', [CustomerGiftCardController::class, 'checkBalance'])
        ->middleware('throttle:300,1,gc-balance')
        ->name('api.marketplace-client.customer.gift-cards.check-balance');
    Route::post('/gift-cards/redeem', [CustomerGiftCardController::class, 'redeem'])
        ->name('api.marketplace-client.customer.gift-cards.redeem');
});

/*
|--------------------------------------------------------------------------
| Marketplace Admin API Routes
|--------------------------------------------------------------------------
|
| API endpoints for marketplace administrators. Admins can approve events,
| manage organizers, process payouts, and configure platform settings.
|
*/

use App\Http\Controllers\Api\MarketplaceClient\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Api\MarketplaceClient\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\MarketplaceClient\Admin\EventsController as AdminEventsController;
use App\Http\Controllers\Api\MarketplaceClient\Admin\OrganizersController as AdminOrganizersController;
use App\Http\Controllers\Api\MarketplaceClient\Admin\PayoutsController as AdminPayoutsController;
use App\Http\Controllers\Api\MarketplaceClient\Admin\SettingsController as AdminSettingsController;

Route::prefix('marketplace-client/admin')->middleware(['throttle:120,1', 'marketplace.auth'])->group(function () {
    // Public routes (no admin auth)
    Route::post('/login', [AdminAuthController::class, 'login'])
        ->name('api.marketplace-client.admin.login');
    Route::post('/forgot-password', [AdminAuthController::class, 'forgotPassword'])
        ->name('api.marketplace-client.admin.forgot-password');
    Route::post('/reset-password', [AdminAuthController::class, 'resetPassword'])
        ->name('api.marketplace-client.admin.reset-password');

    // Protected routes (require admin auth)
    Route::middleware('auth:sanctum')->group(function () {
        // Auth
        Route::post('/logout', [AdminAuthController::class, 'logout'])
            ->name('api.marketplace-client.admin.logout');
        Route::get('/me', [AdminAuthController::class, 'me'])
            ->name('api.marketplace-client.admin.me');
        Route::put('/profile', [AdminAuthController::class, 'updateProfile'])
            ->name('api.marketplace-client.admin.profile.update');
        Route::put('/password', [AdminAuthController::class, 'updatePassword'])
            ->name('api.marketplace-client.admin.password.update');

        // Admin management
        Route::get('/admins', [AdminAuthController::class, 'listAdmins'])
            ->name('api.marketplace-client.admin.admins');
        Route::post('/admins', [AdminAuthController::class, 'createAdmin'])
            ->name('api.marketplace-client.admin.admins.create');
        Route::put('/admins/{admin}', [AdminAuthController::class, 'updateAdmin'])
            ->name('api.marketplace-client.admin.admins.update');
        Route::delete('/admins/{admin}', [AdminAuthController::class, 'deleteAdmin'])
            ->name('api.marketplace-client.admin.admins.delete');

        // Dashboard
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])
            ->name('api.marketplace-client.admin.dashboard');
        Route::get('/dashboard/timeline', [AdminDashboardController::class, 'salesTimeline'])
            ->name('api.marketplace-client.admin.dashboard.timeline');
        Route::get('/dashboard/activity', [AdminDashboardController::class, 'recentActivity'])
            ->name('api.marketplace-client.admin.dashboard.activity');
        Route::get('/dashboard/top-organizers', [AdminDashboardController::class, 'topOrganizers'])
            ->name('api.marketplace-client.admin.dashboard.top-organizers');
        Route::get('/dashboard/top-events', [AdminDashboardController::class, 'topEvents'])
            ->name('api.marketplace-client.admin.dashboard.top-events');

        // Events management
        Route::get('/events', [AdminEventsController::class, 'index'])
            ->name('api.marketplace-client.admin.events');
        Route::get('/events/pending', [AdminEventsController::class, 'pendingReview'])
            ->name('api.marketplace-client.admin.events.pending');
        Route::get('/events/{event}', [AdminEventsController::class, 'show'])
            ->name('api.marketplace-client.admin.events.show');
        Route::post('/events/{event}/approve', [AdminEventsController::class, 'approve'])
            ->name('api.marketplace-client.admin.events.approve');
        Route::post('/events/{event}/reject', [AdminEventsController::class, 'reject'])
            ->name('api.marketplace-client.admin.events.reject');
        Route::post('/events/{event}/feature', [AdminEventsController::class, 'toggleFeatured'])
            ->name('api.marketplace-client.admin.events.feature');
        Route::post('/events/{event}/suspend', [AdminEventsController::class, 'suspend'])
            ->name('api.marketplace-client.admin.events.suspend');

        // Organizers management
        Route::get('/organizers', [AdminOrganizersController::class, 'index'])
            ->name('api.marketplace-client.admin.organizers');
        Route::get('/organizers/pending', [AdminOrganizersController::class, 'pending'])
            ->name('api.marketplace-client.admin.organizers.pending');
        Route::get('/organizers/{organizer}', [AdminOrganizersController::class, 'show'])
            ->name('api.marketplace-client.admin.organizers.show');
        Route::post('/organizers/{organizer}/approve', [AdminOrganizersController::class, 'approve'])
            ->name('api.marketplace-client.admin.organizers.approve');
        Route::post('/organizers/{organizer}/verify', [AdminOrganizersController::class, 'verify'])
            ->name('api.marketplace-client.admin.organizers.verify');
        Route::post('/organizers/{organizer}/suspend', [AdminOrganizersController::class, 'suspend'])
            ->name('api.marketplace-client.admin.organizers.suspend');
        Route::post('/organizers/{organizer}/reactivate', [AdminOrganizersController::class, 'reactivate'])
            ->name('api.marketplace-client.admin.organizers.reactivate');
        Route::put('/organizers/{organizer}/commission', [AdminOrganizersController::class, 'updateCommission'])
            ->name('api.marketplace-client.admin.organizers.commission');
        Route::get('/organizers/{organizer}/events', [AdminOrganizersController::class, 'events'])
            ->name('api.marketplace-client.admin.organizers.events');
        Route::get('/organizers/{organizer}/transactions', [AdminOrganizersController::class, 'transactions'])
            ->name('api.marketplace-client.admin.organizers.transactions');

        // Payouts management
        Route::get('/payouts', [AdminPayoutsController::class, 'index'])
            ->name('api.marketplace-client.admin.payouts');
        Route::get('/payouts/pending', [AdminPayoutsController::class, 'pending'])
            ->name('api.marketplace-client.admin.payouts.pending');
        Route::get('/payouts/stats', [AdminPayoutsController::class, 'stats'])
            ->name('api.marketplace-client.admin.payouts.stats');
        Route::get('/payouts/{payout}', [AdminPayoutsController::class, 'show'])
            ->name('api.marketplace-client.admin.payouts.show');
        Route::post('/payouts/{payout}/approve', [AdminPayoutsController::class, 'approve'])
            ->name('api.marketplace-client.admin.payouts.approve');
        Route::post('/payouts/{payout}/processing', [AdminPayoutsController::class, 'markProcessing'])
            ->name('api.marketplace-client.admin.payouts.processing');
        Route::post('/payouts/{payout}/complete', [AdminPayoutsController::class, 'complete'])
            ->name('api.marketplace-client.admin.payouts.complete');
        Route::post('/payouts/{payout}/reject', [AdminPayoutsController::class, 'reject'])
            ->name('api.marketplace-client.admin.payouts.reject');

        // Settings
        Route::get('/settings', [AdminSettingsController::class, 'index'])
            ->name('api.marketplace-client.admin.settings');
        Route::put('/settings', [AdminSettingsController::class, 'update'])
            ->name('api.marketplace-client.admin.settings.update');
        Route::put('/settings/commission', [AdminSettingsController::class, 'updateCommission'])
            ->name('api.marketplace-client.admin.settings.commission');
        Route::put('/settings/custom', [AdminSettingsController::class, 'updateSettings'])
            ->name('api.marketplace-client.admin.settings.custom');
        Route::get('/settings/webhooks', [AdminSettingsController::class, 'webhooks'])
            ->name('api.marketplace-client.admin.settings.webhooks');
        Route::put('/settings/webhooks', [AdminSettingsController::class, 'updateWebhooks'])
            ->name('api.marketplace-client.admin.settings.webhooks.update');
        Route::post('/settings/webhooks/test', [AdminSettingsController::class, 'testWebhook'])
            ->name('api.marketplace-client.admin.settings.webhooks.test');
        Route::post('/settings/regenerate-api', [AdminSettingsController::class, 'regenerateApiCredentials'])
            ->name('api.marketplace-client.admin.settings.regenerate-api');
        Route::get('/settings/permissions', [AdminSettingsController::class, 'permissions'])
            ->name('api.marketplace-client.admin.settings.permissions');
    });
});

/*
|--------------------------------------------------------------------------
| Marketplace Events Public API Routes
|--------------------------------------------------------------------------
|
| Public API endpoints for browsing marketplace events (organizer-created events).
| These are separate from tenant events and allow customers to discover events.
|
*/

use App\Http\Controllers\Api\MarketplaceClient\MarketplaceEventsController as PublicMarketplaceEventsController;

Route::prefix('marketplace-client/marketplace-events')->middleware(['throttle:120,1', 'marketplace.auth'])->group(function () {
    Route::get('/', [PublicMarketplaceEventsController::class, 'index'])
        ->name('api.marketplace-client.marketplace-events');
    Route::get('/featured', [PublicMarketplaceEventsController::class, 'featured'])
        ->name('api.marketplace-client.marketplace-events.featured');
    Route::get('/categories', [PublicMarketplaceEventsController::class, 'categories'])
        ->name('api.marketplace-client.marketplace-events.categories');
    Route::get('/cities', [PublicMarketplaceEventsController::class, 'cities'])
        ->name('api.marketplace-client.marketplace-events.cities');
    Route::get('/organizers', [PublicMarketplaceEventsController::class, 'organizers'])
        ->name('api.marketplace-client.marketplace-events.organizers');
    Route::get('/organizers/{identifier}', [PublicMarketplaceEventsController::class, 'organizer'])
        ->name('api.marketplace-client.marketplace-events.organizer');
    Route::post('/organizers/{identifier}/contact', [PublicMarketplaceEventsController::class, 'organizerContact'])
        ->name('api.marketplace-client.marketplace-events.organizer.contact');
    Route::get('/{identifier}', [PublicMarketplaceEventsController::class, 'show'])
        ->name('api.marketplace-client.marketplace-events.show');
    Route::post('/{identifier}/verify-password', [PublicMarketplaceEventsController::class, 'verifyPassword'])
        ->name('api.marketplace-client.marketplace-events.verify-password');
    Route::get('/{event}/availability', [PublicMarketplaceEventsController::class, 'availability'])
        ->name('api.marketplace-client.marketplace-events.availability');
    Route::get('/{identifier}/date-availability', [\App\Http\Controllers\Api\MarketplaceClient\DateAvailabilityController::class, '__invoke'])
        ->name('api.marketplace-client.marketplace-events.date-availability');
    Route::get('/{identifier}/slot-availability', [\App\Http\Controllers\Api\MarketplaceClient\LeisureAvailabilityController::class, 'slotAvailability'])
        ->name('api.marketplace-client.marketplace-events.slot-availability');
    Route::get('/{identifier}/resource-availability', [\App\Http\Controllers\Api\MarketplaceClient\LeisureAvailabilityController::class, 'resourceAvailability'])
        ->name('api.marketplace-client.marketplace-events.resource-availability');
    // Merch oficial Artee pentru eveniment (doar afișare; plata se face pe Artee)
    Route::get('/{identifier}/merch', \App\Http\Controllers\Api\MarketplaceClient\ArteeMerchController::class)
        ->name('api.marketplace-client.marketplace-events.merch');
});

// Organizer's own site pulls its events from here (whitelabel key only, read only)
Route::prefix('marketplace-client/whitelabel/sync')->middleware(['throttle:60,1', 'marketplace.auth'])->group(function () {
    Route::get('/events', [\App\Http\Controllers\Api\MarketplaceClient\WhitelabelSyncController::class, 'index'])
        ->name('api.marketplace-client.whitelabel-sync.events');
    Route::get('/events/{id}', [\App\Http\Controllers\Api\MarketplaceClient\WhitelabelSyncController::class, 'show'])
        ->whereNumber('id')
        ->name('api.marketplace-client.whitelabel-sync.event');
    Route::get('/passes', [\App\Http\Controllers\Api\MarketplaceClient\WhitelabelSyncController::class, 'passes'])
        ->name('api.marketplace-client.whitelabel-sync.passes');
    Route::get('/passes/{id}', [\App\Http\Controllers\Api\MarketplaceClient\WhitelabelSyncController::class, 'pass'])
        ->whereNumber('id')
        ->name('api.marketplace-client.whitelabel-sync.pass');
    Route::get('/sold-passes', [\App\Http\Controllers\Api\MarketplaceClient\WhitelabelSyncController::class, 'soldPasses'])
        ->name('api.marketplace-client.whitelabel-sync.sold-passes');
    Route::get('/sold-passes/{code}', [\App\Http\Controllers\Api\MarketplaceClient\WhitelabelSyncController::class, 'soldPass'])
        ->where('code', '[A-Za-z0-9-]{4,40}')
        ->name('api.marketplace-client.whitelabel-sync.sold-pass');
});

/*
|--------------------------------------------------------------------------
| Marketplace Client Venue Owner API Routes
|--------------------------------------------------------------------------
|
| Read-only API for Tixello tenants of type venue whose venue(s) partner with
| the current marketplace. Venue owners log in from the mobile app, see events
| hosted at their venue, attendees, ticket info, and maintain private notes.
| They cannot check-in, sell tickets, or change ticket state.
|
*/

use App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AuthController as VenueOwnerAuthController;
use App\Http\Controllers\Api\MarketplaceClient\VenueOwner\EventsController as VenueOwnerEventsController;
use App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AttendeesController as VenueOwnerAttendeesController;
use App\Http\Controllers\Api\MarketplaceClient\VenueOwner\TicketsController as VenueOwnerTicketsController;
use App\Http\Controllers\Api\MarketplaceClient\VenueOwner\ScanController as VenueOwnerScanController;
use App\Http\Controllers\Api\MarketplaceClient\VenueOwner\CheckInController as VenueOwnerCheckInController;
use App\Http\Controllers\Api\MarketplaceClient\VenueOwner\OrdersController as VenueOwnerOrdersController;
use App\Http\Controllers\Api\MarketplaceClient\VenueOwner\NotesController as VenueOwnerNotesController;
use App\Http\Controllers\Api\MarketplaceClient\VenueOwner\ExportController as VenueOwnerExportController;

// Public signed-URL download (no auth header — signature is the auth).
// Kept outside the marketplace.auth group so the browser can follow it.
Route::get('/marketplace-client/venue-owner/events/{event}/export/download', [VenueOwnerExportController::class, 'download'])
    ->middleware('signed')
    ->whereNumber('event')
    ->name('api.marketplace-client.venue-owner.events.export.download');

Route::prefix('marketplace-client/venue-owner')->middleware(['throttle:120,1', 'marketplace.auth'])->group(function () {
    Route::post('/login', [VenueOwnerAuthController::class, 'login'])
        ->name('api.marketplace-client.venue-owner.login');
    Route::post('/set-password', [VenueOwnerAuthController::class, 'setPassword'])
        ->name('api.marketplace-client.venue-owner.set-password');

    Route::middleware(['auth:sanctum', 'venue.owner'])->group(function () {
        Route::post('/logout', [VenueOwnerAuthController::class, 'logout'])
            ->name('api.marketplace-client.venue-owner.logout');
        Route::get('/me', [VenueOwnerAuthController::class, 'me'])
            ->name('api.marketplace-client.venue-owner.me');
        Route::post('/change-password', [VenueOwnerAuthController::class, 'changePassword'])
            ->name('api.marketplace-client.venue-owner.change-password');
        Route::get('/link-organizer', [VenueOwnerAuthController::class, 'linkOrganizer'])
            ->name('api.marketplace-client.venue-owner.link-organizer');

        Route::get('/events', [VenueOwnerEventsController::class, 'index'])
            ->name('api.marketplace-client.venue-owner.events');
        Route::get('/events/{event}', [VenueOwnerEventsController::class, 'show'])
            ->whereNumber('event')
            ->name('api.marketplace-client.venue-owner.events.show');
        Route::get('/events/{event}/attendees', [VenueOwnerAttendeesController::class, 'index'])
            ->whereNumber('event')
            ->name('api.marketplace-client.venue-owner.events.attendees');
        Route::post('/events/{event}/export', [VenueOwnerExportController::class, 'request'])
            ->whereNumber('event')
            ->name('api.marketplace-client.venue-owner.events.export');

        Route::get('/tickets/{ticket}', [VenueOwnerTicketsController::class, 'show'])
            ->whereNumber('ticket')
            ->name('api.marketplace-client.venue-owner.tickets.show');

        Route::post('/scan', [VenueOwnerScanController::class, 'lookup'])
            ->name('api.marketplace-client.venue-owner.scan');

        // Check-in (validates the ticket — was read-only lookup before).
        // The venue owner now has the same operational scan capability as the
        // organizer, but only for events at their partnered venues.
        // The /participants/checkin alias mirrors the organizer URL shape so
        // the mobile path-rewriter can reroute organizer screens 1:1.
        Route::post('/check-in', [VenueOwnerCheckInController::class, 'checkInByCode'])
            ->name('api.marketplace-client.venue-owner.check-in');
        Route::post('/participants/checkin', [VenueOwnerCheckInController::class, 'checkInByCode'])
            ->name('api.marketplace-client.venue-owner.participants.checkin');
        Route::delete('/check-in/{barcode}', [VenueOwnerCheckInController::class, 'undoCheckIn'])
            ->where('barcode', '[A-Za-z0-9_-]+')
            ->name('api.marketplace-client.venue-owner.check-in.undo');
        // Per-event check-in (matches organizer URL shape)
        Route::post('/events/{event}/check-in/{barcode}', [VenueOwnerCheckInController::class, 'checkInPerEvent'])
            ->whereNumber('event')
            ->where('barcode', '[A-Za-z0-9_-]+')
            ->name('api.marketplace-client.venue-owner.events.check-in');
        Route::delete('/events/{event}/check-in/{barcode}', [VenueOwnerCheckInController::class, 'undoCheckInPerEvent'])
            ->whereNumber('event')
            ->where('barcode', '[A-Za-z0-9_-]+')
            ->name('api.marketplace-client.venue-owner.events.check-in.undo');

        // Per-event participants (mirrors organizer's listing endpoint).
        // Hit only by the organizer screens through the mobile path-rewriter,
        // so it returns organizer-style rows (ticket_type as a plain string).
        Route::get('/events/{event}/participants', [VenueOwnerAttendeesController::class, 'participants'])
            ->whereNumber('event')
            ->name('api.marketplace-client.venue-owner.events.participants');

        // POS sales. Orders land in the ORGANIZER's books with
        // source='venue_owner_pos' and meta.sold_by='Venue: {tenant}'.
        // Mobile reuses the organizer SalesScreen via path rewriter.
        Route::post('/orders', [VenueOwnerOrdersController::class, 'create'])
            ->name('api.marketplace-client.venue-owner.orders.create');
        Route::post('/orders/{order}/generate-claim-url', [VenueOwnerOrdersController::class, 'generateClaimUrl'])
            ->whereNumber('order')
            ->name('api.marketplace-client.venue-owner.orders.generate-claim-url');
        Route::post('/orders/{order}/pos-complete', [VenueOwnerOrdersController::class, 'posComplete'])
            ->whereNumber('order')
            ->name('api.marketplace-client.venue-owner.orders.pos-complete');
        Route::post('/orders/{order}/send-tickets', [VenueOwnerOrdersController::class, 'sendTickets'])
            ->whereNumber('order')
            ->name('api.marketplace-client.venue-owner.orders.send-tickets');

        // Sales breakdown — same shape as organizer's endpoint so the
        // SalesBreakdownModal renders identically.
        Route::get('/events/{event}/sales-breakdown', [VenueOwnerOrdersController::class, 'salesBreakdown'])
            ->whereNumber('event')
            ->name('api.marketplace-client.venue-owner.events.sales-breakdown');
        // Door takings this venue owes the event organizer (cash + card).
        Route::get('/events/{event}/settlement', [VenueOwnerOrdersController::class, 'settlement'])
            ->whereNumber('event')
            ->name('api.marketplace-client.venue-owner.events.settlement');

        // Seating embed-token (same as organizer; venue owner can scan +
        // sell from the same canvas-based widget).
        Route::post('/seating/embed-token', [\App\Http\Controllers\Seating\SeatingEmbedController::class, 'issueToken'])
            ->name('api.marketplace-client.venue-owner.seating.embed-token');

        Route::get('/notes', [VenueOwnerNotesController::class, 'index'])
            ->name('api.marketplace-client.venue-owner.notes.index');
        Route::post('/notes', [VenueOwnerNotesController::class, 'store'])
            ->name('api.marketplace-client.venue-owner.notes.store');
        Route::patch('/notes/{note}', [VenueOwnerNotesController::class, 'update'])
            ->whereNumber('note')
            ->name('api.marketplace-client.venue-owner.notes.update');
        Route::delete('/notes/{note}', [VenueOwnerNotesController::class, 'destroy'])
            ->whereNumber('note')
            ->name('api.marketplace-client.venue-owner.notes.destroy');

        // Analytics API for the /venue/analiza web shell on ambilet.ro.
        // One endpoint per Filament tab (overview/financial/audience/
        // artists/scheduling/opportunities/promotion/upcoming/actions)
        // so the shell fetches per-tab as the user clicks around, plus
        // four interactive endpoints (simulator, suggestions, creative
        // calendar, event comparison) ported from Filament's Livewire
        // $wire.call methods. All actions consume
        // App\Services\VenueOwner\VenueOwnerAnalyticsService, which is
        // the same VenueAnalyticsMethods trait the tenant Filament page
        // already uses in production — so the numbers match exactly.
        Route::prefix('analytics')->group(function () {
            Route::get('/overview', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'overview'])
                ->name('api.marketplace-client.venue-owner.analytics.overview');
            Route::get('/financial', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'financial'])
                ->name('api.marketplace-client.venue-owner.analytics.financial');
            Route::get('/audience', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'audience'])
                ->name('api.marketplace-client.venue-owner.analytics.audience');
            Route::get('/artists', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'artists'])
                ->name('api.marketplace-client.venue-owner.analytics.artists');
            Route::get('/scheduling', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'scheduling'])
                ->name('api.marketplace-client.venue-owner.analytics.scheduling');
            Route::get('/opportunities', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'opportunities'])
                ->name('api.marketplace-client.venue-owner.analytics.opportunities');
            Route::get('/promotion', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'promotion'])
                ->name('api.marketplace-client.venue-owner.analytics.promotion');
            Route::get('/upcoming', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'upcoming'])
                ->name('api.marketplace-client.venue-owner.analytics.upcoming');
            Route::get('/actions', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'actions'])
                ->name('api.marketplace-client.venue-owner.analytics.actions');
            Route::get('/all', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'all'])
                ->name('api.marketplace-client.venue-owner.analytics.all');

            Route::post('/simulate', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'simulate'])
                ->name('api.marketplace-client.venue-owner.analytics.simulate');
            Route::get('/suggestions', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'suggestions'])
                ->name('api.marketplace-client.venue-owner.analytics.suggestions');
            Route::get('/creative-calendar/{event}', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'creativeCalendar'])
                ->whereNumber('event')
                ->name('api.marketplace-client.venue-owner.analytics.creative-calendar');
            Route::post('/compare', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\AnalyticsController::class, 'compare'])
                ->name('api.marketplace-client.venue-owner.analytics.compare');
        });

        // Venue Usage — mirrors the Filament tenant /tenant/venue-usage
        // page. Feeds the /venue/utilizare web shell page. Single
        // endpoint (no tabs) because the source page is a flat KPI +
        // event-list layout. Filters land as query params so a page
        // reload doesn't lose state.
        Route::get('/usage', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\UsageController::class, 'index'])
            ->name('api.marketplace-client.venue-owner.usage.index');

        // Venues list with per-venue quick stats. Feeds the /venue/locatii
        // page's card grid and the venue picker across the shell.
        Route::get('/venues', [\App\Http\Controllers\Api\MarketplaceClient\VenueOwner\VenuesController::class, 'index'])
            ->name('api.marketplace-client.venue-owner.venues.index');
    });
});

/*
|--------------------------------------------------------------------------
| Marketplace Client Locations API Routes
|--------------------------------------------------------------------------
|
| Public API endpoints for marketplace locations (regions, counties, cities)
|
*/

use App\Http\Controllers\Api\MarketplaceClient\LocationsController as MarketplaceLocationsController;
use App\Http\Controllers\Api\MarketplaceClient\CategoriesController as MarketplaceCategoriesController;

Route::prefix('marketplace-client/locations')->middleware(['throttle:marketplace', 'marketplace.auth'])->group(function () {
    Route::get('/stats', [MarketplaceLocationsController::class, 'stats'])
        ->name('api.marketplace-client.locations.stats');
    Route::get('/cities/featured', [MarketplaceLocationsController::class, 'featuredCities'])
        ->name('api.marketplace-client.locations.cities.featured');
    Route::get('/cities/alphabet', [MarketplaceLocationsController::class, 'alphabet'])
        ->name('api.marketplace-client.locations.cities.alphabet');
    Route::get('/cities', [MarketplaceLocationsController::class, 'cities'])
        ->name('api.marketplace-client.locations.cities');
    Route::get('/cities/{identifier}', [MarketplaceLocationsController::class, 'city'])
        ->name('api.marketplace-client.locations.city');
    Route::get('/countries', [MarketplaceLocationsController::class, 'countries'])
        ->name('api.marketplace-client.locations.countries');
    Route::get('/countries/{identifier}', [MarketplaceLocationsController::class, 'country'])
        ->name('api.marketplace-client.locations.country');
    Route::get('/regions', [MarketplaceLocationsController::class, 'regions'])
        ->name('api.marketplace-client.locations.regions');
    Route::get('/regions/{identifier}', [MarketplaceLocationsController::class, 'region'])
        ->name('api.marketplace-client.locations.region');
});

// Event Categories
Route::prefix('marketplace-client/event-categories')->middleware(['throttle:marketplace', 'marketplace.auth'])->group(function () {
    Route::get('/', [MarketplaceCategoriesController::class, 'index'])
        ->name('api.marketplace-client.event-categories');
    Route::get('/{slug}', [MarketplaceCategoriesController::class, 'show'])
        ->name('api.marketplace-client.event-categories.show');
});

// Organizer Leads — used by the public /devino-partener + /inregistrare-locatie
// funnel on bilete.online (and any leisure marketplace wiring up the same
// pages). `track` is a fire-and-forget anonymous page-view ping; `create`
// is the form submission. Both rate-limited; the create path additionally
// enforces a per-IP per-hour cap inside the controller to keep the
// pipeline clean.
Route::prefix('marketplace-client/leads')->middleware(['throttle:60,1', 'marketplace.auth'])->group(function () {
    Route::post('/', [\App\Http\Controllers\Api\MarketplaceClient\LeadsController::class, 'create'])
        ->name('api.marketplace-client.leads.create');
    Route::post('/track', [\App\Http\Controllers\Api\MarketplaceClient\LeadsController::class, 'track'])
        ->name('api.marketplace-client.leads.track');
});

// Event Types (global taxonomy)
Route::get('/marketplace-client/event-types', [MarketplaceEventsController::class, 'eventTypes'])
    ->middleware(['throttle:120,1', 'marketplace.auth'])
    ->name('api.marketplace-client.event-types');

// Event Genres (supports ?event_type_ids=1,2,3 filter)
Route::get('/marketplace-client/event-genres', [MarketplaceEventsController::class, 'genres'])
    ->middleware(['throttle:120,1', 'marketplace.auth'])
    ->name('api.marketplace-client.event-genres');

// Venue Categories
use App\Http\Controllers\Api\MarketplaceClient\VenueCategoriesController as MarketplaceVenueCategoriesController;

Route::prefix('marketplace-client/venue-categories')->middleware(['throttle:marketplace', 'marketplace.auth'])->group(function () {
    Route::get('/', [MarketplaceVenueCategoriesController::class, 'index'])
        ->name('api.marketplace-client.venue-categories');
    Route::get('/{slug}', [MarketplaceVenueCategoriesController::class, 'show'])
        ->name('api.marketplace-client.venue-categories.show');
});

// Venues
use App\Http\Controllers\Api\MarketplaceClient\VenuesController as MarketplaceVenuesController;

Route::prefix('marketplace-client/venues')->middleware(['throttle:marketplace', 'marketplace.auth'])->group(function () {
    Route::get('/', [MarketplaceVenuesController::class, 'index'])
        ->name('api.marketplace-client.venues');
    Route::get('/featured', [MarketplaceVenuesController::class, 'featured'])
        ->name('api.marketplace-client.venues.featured');
    Route::get('/{slug}', [MarketplaceVenuesController::class, 'show'])
        ->name('api.marketplace-client.venues.show');
    Route::post('/{slug}/contact', [MarketplaceVenuesController::class, 'contact'])
        ->name('api.marketplace-client.venues.contact')
        ->middleware('throttle:5,10'); // 5 requests per 10 minutes
});

// Artists
use App\Http\Controllers\Api\MarketplaceClient\ArtistsController as MarketplaceArtistsController;

Route::prefix('marketplace-client/artists')->middleware(['throttle:120,1', 'marketplace.auth'])->group(function () {
    Route::get('/', [MarketplaceArtistsController::class, 'index'])
        ->name('api.marketplace-client.artists');
    Route::get('/featured', [MarketplaceArtistsController::class, 'featured'])
        ->name('api.marketplace-client.artists.featured');
    Route::get('/trending', [MarketplaceArtistsController::class, 'trending'])
        ->name('api.marketplace-client.artists.trending');
    Route::get('/genre-counts', [MarketplaceArtistsController::class, 'genreCounts'])
        ->name('api.marketplace-client.artists.genre-counts');
    Route::get('/alphabet', [MarketplaceArtistsController::class, 'alphabet'])
        ->name('api.marketplace-client.artists.alphabet');
    Route::get('/{slug}', [MarketplaceArtistsController::class, 'show'])
        ->name('api.marketplace-client.artists.show');
    Route::get('/{slug}/events', [MarketplaceArtistsController::class, 'events'])
        ->name('api.marketplace-client.artists.events');
    // Media-partner articles about the artist (microservice media-partners).
    Route::get('/{slug}/articles', [\App\Http\Controllers\Api\MarketplaceClient\ArtistArticlesController::class, 'index'])
        ->name('api.marketplace-client.artists.articles');
});

// Artist Accounts — self-service auth + profile claim. Distinct from
// /marketplace-client/artists above (which is the public artist content API).
use App\Http\Controllers\Api\MarketplaceClient\Artist\AuthController as ArtistAccountAuthController;
use App\Http\Controllers\Api\MarketplaceClient\Artist\DashboardController as ArtistDashboardController;
use App\Http\Controllers\Api\MarketplaceClient\Artist\ProfileController as ArtistProfileController;
use App\Http\Controllers\Api\MarketplaceClient\Artist\AccountController as ArtistAccountController;
use App\Http\Controllers\Api\MarketplaceClient\Artist\ExtendedArtistController as ArtistExtendedArtistController;
use App\Http\Controllers\Api\MarketplaceClient\Artist\EpkController as ArtistEpkController;
use App\Http\Controllers\Api\MarketplaceClient\Artist\FanCrmController as ArtistFanCrmController;
use App\Http\Controllers\Api\MarketplaceClient\Artist\TourOptimizerController as ArtistTourController;
use App\Http\Controllers\Api\MarketplaceClient\Artist\BookingController as ArtistBookingController;
use App\Http\Controllers\Public\BookingPublicController;

Route::prefix('marketplace-client/artist')->middleware(['throttle:120,1', 'marketplace.auth'])->group(function () {
    // Public — no artist auth required
    Route::post('/register', [ArtistAccountAuthController::class, 'register'])
        ->name('api.marketplace-client.artist.register');
    Route::post('/login', [ArtistAccountAuthController::class, 'login'])
        ->name('api.marketplace-client.artist.login');
    Route::post('/forgot-password', [ArtistAccountAuthController::class, 'forgotPassword'])
        ->name('api.marketplace-client.artist.forgot-password');
    Route::post('/reset-password', [ArtistAccountAuthController::class, 'resetPassword'])
        ->name('api.marketplace-client.artist.reset-password');
    Route::post('/verify-email', [ArtistAccountAuthController::class, 'verifyEmail'])
        ->name('api.marketplace-client.artist.verify-email');
    Route::post('/resend-verification', [ArtistAccountAuthController::class, 'resendVerification'])
        ->name('api.marketplace-client.artist.resend-verification');
    Route::get('/check-claim/{artistSlug}', [ArtistAccountAuthController::class, 'checkClaim'])
        ->name('api.marketplace-client.artist.check-claim');
    Route::get('/search', [ArtistAccountAuthController::class, 'searchArtists'])
        ->name('api.marketplace-client.artist.search');

    // Protected — Sanctum bearer token resolved to MarketplaceArtistAccount
    Route::middleware('auth:sanctum')->group(function () {
        // Auth essentials
        Route::post('/logout', [ArtistAccountAuthController::class, 'logout'])
            ->name('api.marketplace-client.artist.logout');
        Route::get('/me', [ArtistAccountAuthController::class, 'me'])
            ->name('api.marketplace-client.artist.me');

        // Dashboard + events
        Route::get('/dashboard', [ArtistDashboardController::class, 'index'])
            ->name('api.marketplace-client.artist.dashboard');
        Route::get('/events', [ArtistDashboardController::class, 'events'])
            ->name('api.marketplace-client.artist.events');

        // Profile (linked Artist record) — read + write whitelist + media upload
        Route::get('/profile', [ArtistProfileController::class, 'show'])
            ->name('api.marketplace-client.artist.profile');
        Route::put('/profile', [ArtistProfileController::class, 'update'])
            ->name('api.marketplace-client.artist.profile.update');
        Route::post('/profile/image', [ArtistProfileController::class, 'uploadImage'])
            ->name('api.marketplace-client.artist.profile.image');
        Route::get('/profile/taxonomies', [ArtistProfileController::class, 'taxonomies'])
            ->name('api.marketplace-client.artist.profile.taxonomies');
        Route::post('/profile/refresh-social-stats', [ArtistProfileController::class, 'refreshSocialStats'])
            ->name('api.marketplace-client.artist.profile.refresh-social-stats');

        // Account self-service (settings page)
        Route::get('/account', [ArtistAccountController::class, 'show'])
            ->name('api.marketplace-client.artist.account');
        Route::put('/account', [ArtistAccountController::class, 'update'])
            ->name('api.marketplace-client.artist.account.update');
        Route::put('/account/password', [ArtistAccountController::class, 'updatePassword'])
            ->name('api.marketplace-client.artist.account.password');
        Route::delete('/account', [ArtistAccountController::class, 'destroy'])
            ->name('api.marketplace-client.artist.account.delete');

        // Extended Artist (status / pricing / trial / subscribe / cancel)
        Route::prefix('extended-artist')->group(function () {
            Route::get('/status', [ArtistExtendedArtistController::class, 'status'])
                ->name('api.marketplace-client.artist.extended-artist.status');
            Route::get('/pricing', [ArtistExtendedArtistController::class, 'pricing'])
                ->name('api.marketplace-client.artist.extended-artist.pricing');
            Route::post('/start-trial', [ArtistExtendedArtistController::class, 'startTrial'])
                ->name('api.marketplace-client.artist.extended-artist.start-trial');
            Route::post('/subscribe', [ArtistExtendedArtistController::class, 'subscribe'])
                ->name('api.marketplace-client.artist.extended-artist.subscribe');
            Route::post('/cancel', [ArtistExtendedArtistController::class, 'cancel'])
                ->name('api.marketplace-client.artist.extended-artist.cancel');
        });

        // Smart EPK (Modulul 3 din Extended Artist) — gated by extended.artist
        Route::middleware('extended.artist')->prefix('epk')->group(function () {
            Route::get('/', [ArtistEpkController::class, 'index'])
                ->name('api.marketplace-client.artist.epk');
            Route::post('/variants', [ArtistEpkController::class, 'createVariant'])
                ->name('api.marketplace-client.artist.epk.variant.create');
            Route::patch('/variants/{id}', [ArtistEpkController::class, 'updateVariant'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.epk.variant.update');
            Route::delete('/variants/{id}', [ArtistEpkController::class, 'deleteVariant'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.epk.variant.delete');
            Route::post('/variants/{id}/activate', [ArtistEpkController::class, 'activateVariant'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.epk.variant.activate');
            Route::post('/variants/{id}/clone', [ArtistEpkController::class, 'cloneVariant'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.epk.variant.clone');
            Route::post('/variants/{id}/upload', [ArtistEpkController::class, 'uploadImage'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.epk.variant.upload');
            Route::delete('/variants/{id}/upload', [ArtistEpkController::class, 'deleteImage'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.epk.variant.delete-image');
            Route::post('/variants/{id}/upload-rider', [ArtistEpkController::class, 'uploadRider'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.epk.variant.upload-rider');
            Route::get('/variants/{id}/qr', [ArtistEpkController::class, 'qr'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.epk.variant.qr');
            Route::get('/variants/{id}/pdf', [ArtistEpkController::class, 'pdf'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.epk.variant.pdf');
        });

        // Fan CRM (Modulul 1 din Extended Artist) — gated by extended.artist
        Route::middleware('extended.artist')->prefix('fan-crm')->group(function () {
            Route::get('/overview', [ArtistFanCrmController::class, 'overview'])
                ->name('api.marketplace-client.artist.fan-crm.overview');
            Route::get('/map', [ArtistFanCrmController::class, 'mapData'])
                ->name('api.marketplace-client.artist.fan-crm.map');
            Route::get('/segments', [ArtistFanCrmController::class, 'segments'])
                ->name('api.marketplace-client.artist.fan-crm.segments');
            Route::post('/segments', [ArtistFanCrmController::class, 'createSegment'])
                ->name('api.marketplace-client.artist.fan-crm.segment.create');
            Route::patch('/segments/{id}', [ArtistFanCrmController::class, 'updateSegment'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.fan-crm.segment.update');
            Route::delete('/segments/{id}', [ArtistFanCrmController::class, 'deleteSegment'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.fan-crm.segment.delete');
            Route::get('/segments/{id}/preview', [ArtistFanCrmController::class, 'previewSegment'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.fan-crm.segment.preview');
            Route::get('/fans', [ArtistFanCrmController::class, 'fans'])
                ->name('api.marketplace-client.artist.fan-crm.fans');
            Route::get('/fans/export', [ArtistFanCrmController::class, 'exportFans'])
                ->middleware('throttle:5,1')
                ->name('api.marketplace-client.artist.fan-crm.fans.export');
            Route::get('/cohort', [ArtistFanCrmController::class, 'cohort'])
                ->name('api.marketplace-client.artist.fan-crm.cohort');
            Route::get('/demographics', [ArtistFanCrmController::class, 'demographics'])
                ->name('api.marketplace-client.artist.fan-crm.demographics');
            Route::get('/compare', [ArtistFanCrmController::class, 'compare'])
                ->name('api.marketplace-client.artist.fan-crm.compare');
            Route::get('/vip', [ArtistFanCrmController::class, 'vip'])
                ->name('api.marketplace-client.artist.fan-crm.vip');
        });

        // Tour Optimizer (Modulul 3 din Extended Artist)
        Route::middleware('extended.artist')->prefix('tour')->group(function () {
            Route::get('/opportunities', [ArtistTourController::class, 'opportunities'])
                ->name('api.marketplace-client.artist.tour.opportunities');
            Route::get('/predictions', [ArtistTourController::class, 'predictions'])
                ->name('api.marketplace-client.artist.tour.predictions');
            Route::get('/venues', [ArtistTourController::class, 'venuesInCity'])
                ->name('api.marketplace-client.artist.tour.venues');
            Route::get('/cities-list', [ArtistTourController::class, 'citiesList'])
                ->name('api.marketplace-client.artist.tour.cities-list');
            Route::post('/optimize', [ArtistTourController::class, 'optimize'])
                ->middleware('throttle:60,1')
                ->name('api.marketplace-client.artist.tour.optimize');
            Route::get('/scenarios', [ArtistTourController::class, 'listScenarios'])
                ->name('api.marketplace-client.artist.tour.scenarios');
            Route::post('/scenarios', [ArtistTourController::class, 'saveScenario'])
                ->name('api.marketplace-client.artist.tour.scenario.save');
            Route::patch('/scenarios/{id}', [ArtistTourController::class, 'updateScenario'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.tour.scenario.update');
            Route::delete('/scenarios/{id}', [ArtistTourController::class, 'deleteScenario'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.tour.scenario.delete');
            Route::get('/scenarios/compare', [ArtistTourController::class, 'compareScenarios'])
                ->name('api.marketplace-client.artist.tour.scenarios.compare');
        });

        // Booking Marketplace (Modulul 4 din Extended Artist)
        Route::middleware('extended.artist')->prefix('booking')->group(function () {
            Route::get('/listing', [ArtistBookingController::class, 'listing'])
                ->name('api.marketplace-client.artist.booking.listing');
            Route::patch('/listing', [ArtistBookingController::class, 'updateListing'])
                ->name('api.marketplace-client.artist.booking.listing.update');

            Route::get('/inbox', [ArtistBookingController::class, 'inbox'])
                ->name('api.marketplace-client.artist.booking.inbox');
            Route::get('/requests/{id}', [ArtistBookingController::class, 'showRequest'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.booking.request.show');
            Route::post('/requests/{id}/messages', [ArtistBookingController::class, 'postMessage'])
                ->whereNumber('id')
                ->middleware('throttle:60,1')
                ->name('api.marketplace-client.artist.booking.request.message');
            Route::post('/requests/{id}/accept', [ArtistBookingController::class, 'acceptRequest'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.booking.request.accept');
            Route::post('/requests/{id}/reject', [ArtistBookingController::class, 'rejectRequest'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.booking.request.reject');

            Route::get('/contracts', [ArtistBookingController::class, 'contracts'])
                ->name('api.marketplace-client.artist.booking.contracts');

            Route::get('/calendar', [ArtistBookingController::class, 'calendar'])
                ->name('api.marketplace-client.artist.booking.calendar');
            Route::post('/calendar', [ArtistBookingController::class, 'blockDate'])
                ->name('api.marketplace-client.artist.booking.calendar.block');
            Route::delete('/calendar/{id}', [ArtistBookingController::class, 'unblockDate'])
                ->whereNumber('id')
                ->name('api.marketplace-client.artist.booking.calendar.unblock');

            Route::get('/kpis', [ArtistBookingController::class, 'kpis'])
                ->name('api.marketplace-client.artist.booking.kpis');

            Route::get('/ical-token', [ArtistBookingController::class, 'icalToken'])
                ->name('api.marketplace-client.artist.booking.ical-token');
            Route::post('/ical-token/regenerate', [ArtistBookingController::class, 'icalTokenRegenerate'])
                ->name('api.marketplace-client.artist.booking.ical-token.regenerate');
        });
    });
});

// Public Booking endpoints — form submission + guest reply via signed token.
// Foloseste marketplace.auth pentru X-API-Key (consistent cu EPK rider-request).
// Apelate din ambilet via proxy.php (action public.booking.*).
//
// IMPORTANT: toate cererile pleaca de pe IP-ul serverului ambilet (proxy.php),
// deci throttle-ul Laravel ar fi shared global. Bumped la valori mari pentru ca
// un singur burst de vizitatori sa nu blocheze toate. Anti-spam real ar trebui
// facut la nivel de Cloudflare Turnstile / hCaptcha la submit (v2).
Route::middleware(['throttle:600,1', 'marketplace.auth'])->group(function () {
    Route::get('/marketplace-client/public/artist/{slug}/booking-status', [BookingPublicController::class, 'listingStatus'])
        ->name('api.public.artist.booking-status');
    Route::get('/marketplace-client/public/booking/conversation/{token}', [BookingPublicController::class, 'viewConversation'])
        ->name('api.public.booking.conversation.view');
    Route::get('/marketplace-client/public/booking/ical/{token}', [BookingPublicController::class, 'icalFeed'])
        ->where('token', '[A-Za-z0-9]+')
        ->name('api.public.booking.ical');
});
Route::middleware(['throttle:200,1', 'marketplace.auth'])->group(function () {
    Route::post('/marketplace-client/public/artist/{slug}/booking-request', [BookingPublicController::class, 'submitRequest'])
        ->name('api.public.artist.booking-request');
    Route::post('/marketplace-client/public/booking/conversation/{token}/messages', [BookingPublicController::class, 'postGuestMessage'])
        ->name('api.public.booking.conversation.post');
});

// Public EPK rider lead capture (no auth — vizitator anonim al pagini publice).
// Folosește marketplace.auth pentru a forța X-API-Key (consistent cu restul API-ului public).
use App\Http\Controllers\Public\EpkPublicController as PublicEpkController;
Route::prefix('marketplace-client/epk')->middleware(['throttle:30,1', 'marketplace.auth'])->group(function () {
    Route::post('/rider-request', [PublicEpkController::class, 'riderRequest'])
        ->name('api.marketplace-client.epk.rider-request');
});

// Knowledge Base
use App\Http\Controllers\Api\MarketplaceClient\KnowledgeBaseController as MarketplaceKnowledgeBaseController;

Route::prefix('marketplace-client/kb')->middleware(['throttle:marketplace', 'marketplace.auth'])->group(function () {
    Route::get('/categories', [MarketplaceKnowledgeBaseController::class, 'categories'])
        ->name('api.marketplace-client.kb.categories');
    Route::get('/categories/{slug}', [MarketplaceKnowledgeBaseController::class, 'category'])
        ->name('api.marketplace-client.kb.categories.show');
    Route::get('/articles', [MarketplaceKnowledgeBaseController::class, 'articles'])
        ->name('api.marketplace-client.kb.articles');
    Route::get('/articles/search', [MarketplaceKnowledgeBaseController::class, 'search'])
        ->name('api.marketplace-client.kb.articles.search');
    Route::get('/articles/featured', [MarketplaceKnowledgeBaseController::class, 'featured'])
        ->name('api.marketplace-client.kb.articles.featured');
    Route::get('/articles/popular', [MarketplaceKnowledgeBaseController::class, 'popular'])
        ->name('api.marketplace-client.kb.articles.popular');
    Route::get('/articles/{slug}', [MarketplaceKnowledgeBaseController::class, 'article'])
        ->name('api.marketplace-client.kb.articles.show');
    Route::post('/articles/{id}/vote', [MarketplaceKnowledgeBaseController::class, 'vote'])
        ->name('api.marketplace-client.kb.articles.vote');
    Route::get('/faqs', [MarketplaceKnowledgeBaseController::class, 'faqs'])
        ->name('api.marketplace-client.kb.faqs');
});

/*
|--------------------------------------------------------------------------
| Platform Analytics API Routes
|--------------------------------------------------------------------------
|
| REST API endpoints for platform analytics, attribution, churn prediction,
| and customer data management
|
*/

Route::prefix('v1/analytics')->middleware(['throttle:api', 'api.key'])->group(function () {
    // Dashboard and Overview
    Route::get('/dashboard', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'dashboard'])
        ->name('api.analytics.dashboard');

    Route::get('/funnel', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'funnel'])
        ->name('api.analytics.funnel');

    Route::get('/segments', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'segments'])
        ->name('api.analytics.segments');

    Route::get('/cohorts', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'cohorts'])
        ->name('api.analytics.cohorts');

    Route::get('/traffic-sources', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'trafficSources'])
        ->name('api.analytics.traffic-sources');

    Route::get('/geography', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'geography'])
        ->name('api.analytics.geography');

    Route::get('/top-customers', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'topCustomers'])
        ->name('api.analytics.top-customers');

    // Attribution
    Route::get('/attribution/models', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'attributionModels'])
        ->name('api.analytics.attribution.models');

    Route::get('/attribution/comparison', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'attributionComparison'])
        ->name('api.analytics.attribution.comparison');

    Route::get('/attribution/channels', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'channelAttribution'])
        ->name('api.analytics.attribution.channels');

    // Churn Prediction
    Route::get('/churn/dashboard', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'churnDashboard'])
        ->name('api.analytics.churn.dashboard');

    Route::get('/churn/at-risk', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'atRiskCustomers'])
        ->name('api.analytics.churn.at-risk');

    Route::get('/churn/by-segment', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'churnBySegment'])
        ->name('api.analytics.churn.by-segment');

    Route::get('/churn/cohort-analysis', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'cohortChurnAnalysis'])
        ->name('api.analytics.churn.cohort-analysis');

    // Duplicate Detection
    Route::get('/duplicates/stats', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'duplicateStats'])
        ->name('api.analytics.duplicates.stats');

    Route::get('/duplicates', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'duplicates'])
        ->name('api.analytics.duplicates');

    // Customer-specific endpoints
    Route::get('/customers/{customerId}/profile', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'customerProfile'])
        ->name('api.analytics.customer.profile');

    Route::get('/customers/{customerId}/journey', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'customerJourney'])
        ->name('api.analytics.customer.journey');

    Route::get('/customers/{customerId}/churn-prediction', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'predictCustomerChurn'])
        ->name('api.analytics.customer.churn-prediction');

    Route::get('/customers/{customerId}/duplicates', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'customerDuplicates'])
        ->name('api.analytics.customer.duplicates');

    Route::get('/customers/{customerId}/ltv-prediction', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'predictCustomerLtv'])
        ->name('api.analytics.customer.ltv-prediction');

    // LTV Prediction
    Route::get('/ltv/dashboard', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'ltvDashboard'])
        ->name('api.analytics.ltv.dashboard');

    Route::get('/ltv/high-potential', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'highPotentialCustomers'])
        ->name('api.analytics.ltv.high-potential');

    Route::get('/ltv/by-segment', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'ltvBySegment'])
        ->name('api.analytics.ltv.by-segment');

    Route::get('/ltv/by-cohort', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'ltvByCohort'])
        ->name('api.analytics.ltv.by-cohort');

    Route::get('/ltv/tiers', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'ltvTiers'])
        ->name('api.analytics.ltv.tiers');

    // Export - with stricter rate limiting (60 exports per hour)
    Route::get('/export', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'export'])
        ->middleware('throttle:60,60')
        ->name('api.analytics.export');

    Route::get('/export/options', [App\Http\Controllers\Api\Platform\AnalyticsController::class, 'exportOptions'])
        ->name('api.analytics.export.options');
});

/*
|--------------------------------------------------------------------------
| Admin API Routes
|--------------------------------------------------------------------------
|
| Administrative endpoints for system monitoring and management
| Note: Add authentication middleware as needed
|
*/

Route::prefix('admin')->middleware(['throttle:api', 'admin.auth'])->group(function () {
    // System Health
    Route::prefix('health')->group(function () {
        Route::get('/', [App\Http\Controllers\Admin\SystemHealthController::class, 'index'])
            ->name('api.admin.health.index');

        Route::get('/history', [App\Http\Controllers\Admin\SystemHealthController::class, 'history'])
            ->name('api.admin.health.history');

        Route::get('/{service}', [App\Http\Controllers\Admin\SystemHealthController::class, 'service'])
            ->name('api.admin.health.service');
    });

    // Alert Management
    Route::prefix('alerts')->group(function () {
        Route::get('/config', [App\Http\Controllers\Admin\AlertController::class, 'config'])
            ->name('api.admin.alerts.config');

        Route::post('/test', [App\Http\Controllers\Admin\AlertController::class, 'test'])
            ->name('api.admin.alerts.test');
    });

    // Audit Logs
    Route::prefix('audit')->group(function () {
        Route::get('/', [App\Http\Controllers\Admin\AuditController::class, 'index'])
            ->name('api.admin.audit.index');

        Route::get('/stats', [App\Http\Controllers\Admin\AuditController::class, 'stats'])
            ->name('api.admin.audit.stats');

        Route::get('/export', [App\Http\Controllers\Admin\AuditController::class, 'export'])
            ->name('api.admin.audit.export');
    });

    // API Usage Monitoring
    Route::prefix('api-usage')->group(function () {
        Route::get('/', [App\Http\Controllers\Admin\ApiUsageController::class, 'index'])
            ->name('api.admin.api-usage.index');

        Route::get('/by-tenant', [App\Http\Controllers\Admin\ApiUsageController::class, 'byTenant'])
            ->name('api.admin.api-usage.by-tenant');

        Route::get('/rate-limit-violations', [App\Http\Controllers\Admin\ApiUsageController::class, 'rateLimitViolations'])
            ->name('api.admin.api-usage.rate-limit-violations');

        Route::get('/{keyId}', [App\Http\Controllers\Admin\ApiUsageController::class, 'show'])
            ->name('api.admin.api-usage.show');
    });
});


/*
|--------------------------------------------------------------------------
| Organizer Event Analytics API Routes
|--------------------------------------------------------------------------
|
| Analytics endpoints for event organizers to track performance,
| milestones, traffic sources, and buyer journeys
|
*/

Route::prefix('organizer/events/{event}')->middleware(['throttle:120,1', 'auth:sanctum'])->group(function () {
    // Dashboard & Overview
    Route::get('/analytics', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'dashboard'])
        ->name('api.organizer.event.analytics');

    Route::get('/analytics/overview', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'overview'])
        ->name('api.organizer.event.analytics.overview');

    Route::get('/analytics/chart', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'chartData'])
        ->name('api.organizer.event.analytics.chart');

    // Real-time & Live
    Route::get('/analytics/realtime', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'realtime'])
        ->name('api.organizer.event.analytics.realtime');

    Route::get('/analytics/globe', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'globeData'])
        ->name('api.organizer.event.analytics.globe');

    // Breakdowns
    Route::get('/analytics/tickets', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'ticketPerformance'])
        ->name('api.organizer.event.analytics.tickets');

    Route::get('/analytics/traffic', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'trafficSources'])
        ->name('api.organizer.event.analytics.traffic');

    Route::get('/analytics/locations', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'topLocations'])
        ->name('api.organizer.event.analytics.locations');

    Route::get('/analytics/funnel', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'funnel'])
        ->name('api.organizer.event.analytics.funnel');

    // Sales & Journeys
    Route::get('/analytics/sales', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'recentSales'])
        ->name('api.organizer.event.analytics.sales');

    Route::get('/analytics/journey/{order}', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'buyerJourney'])
        ->name('api.organizer.event.analytics.journey');

    // Campaign Performance
    Route::get('/analytics/campaigns', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'campaignComparison'])
        ->name('api.organizer.event.analytics.campaigns');

    // Milestones CRUD
    Route::get('/milestones', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'milestones'])
        ->name('api.organizer.event.milestones');

    Route::post('/milestones', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'createMilestone'])
        ->name('api.organizer.event.milestones.create');

    Route::get('/milestones/{milestone}', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'milestoneDetails'])
        ->name('api.organizer.event.milestones.show');

    Route::put('/milestones/{milestone}', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'updateMilestone'])
        ->name('api.organizer.event.milestones.update');

    Route::delete('/milestones/{milestone}', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'deleteMilestone'])
        ->name('api.organizer.event.milestones.delete');

    // Admin actions
    Route::post('/analytics/recalculate', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'recalculate'])
        ->name('api.organizer.event.analytics.recalculate');

    // Export
    Route::get('/analytics/export/csv', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'exportCsv'])
        ->name('api.organizer.event.analytics.export.csv');

    Route::get('/analytics/export/pdf', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'exportPdf'])
        ->name('api.organizer.event.analytics.export.pdf');

    Route::get('/analytics/export/sales', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'exportSales'])
        ->name('api.organizer.event.analytics.export.sales');

    // Goals CRUD
    Route::get('/goals', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'goals'])
        ->name('api.organizer.event.goals');

    Route::post('/goals', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'createGoal'])
        ->name('api.organizer.event.goals.create');

    Route::put('/goals/{goal}', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'updateGoal'])
        ->name('api.organizer.event.goals.update');

    Route::delete('/goals/{goal}', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'deleteGoal'])
        ->name('api.organizer.event.goals.delete');

    // Report Schedules
    Route::get('/report-schedules', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'reportSchedules'])
        ->name('api.organizer.event.report-schedules');

    Route::post('/report-schedules', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'createReportSchedule'])
        ->name('api.organizer.event.report-schedules.create');

    Route::put('/report-schedules/{schedule}', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'updateReportSchedule'])
        ->name('api.organizer.event.report-schedules.update');

    Route::delete('/report-schedules/{schedule}', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'deleteReportSchedule'])
        ->name('api.organizer.event.report-schedules.delete');

    Route::post('/report-schedules/{schedule}/test', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'sendTestReport'])
        ->name('api.organizer.event.report-schedules.test');
});

// Download route (outside event group)
Route::get('organizer/analytics/download/{filename}', [App\Http\Controllers\Api\OrganizerEventAnalyticsController::class, 'download'])
    ->middleware(['throttle:60,1', 'auth:sanctum'])
    ->name('api.organizer.analytics.download');

/*
|--------------------------------------------------------------------------
| Vendor Portal API (vendor domains — e.g. vendors.festival.com)
|--------------------------------------------------------------------------
*/

// Vendor auth (public)
Route::prefix('vendor')->middleware(['throttle:30,1'])->group(function () {
    Route::post('/login', [App\Http\Controllers\Api\Vendor\AuthController::class, 'login'])
        ->name('api.vendor.login');
});

// Vendor authenticated routes
Route::prefix('vendor')->middleware(['throttle:120,1', 'vendor.auth'])->group(function () {
    Route::get('/me', [App\Http\Controllers\Api\Vendor\AuthController::class, 'me'])
        ->name('api.vendor.me');
    Route::post('/logout', [App\Http\Controllers\Api\Vendor\AuthController::class, 'logout'])
        ->name('api.vendor.logout');

    // Menu management (per edition)
    Route::prefix('editions/{editionId}/menu')->group(function () {
        Route::get('/categories', [App\Http\Controllers\Api\Vendor\MenuController::class, 'categories'])
            ->name('api.vendor.menu.categories');
        Route::post('/categories', [App\Http\Controllers\Api\Vendor\MenuController::class, 'storeCategory'])
            ->name('api.vendor.menu.categories.store');
        Route::put('/categories/{categoryId}', [App\Http\Controllers\Api\Vendor\MenuController::class, 'updateCategory'])
            ->name('api.vendor.menu.categories.update');
        Route::delete('/categories/{categoryId}', [App\Http\Controllers\Api\Vendor\MenuController::class, 'destroyCategory'])
            ->name('api.vendor.menu.categories.destroy');

        Route::get('/products', [App\Http\Controllers\Api\Vendor\MenuController::class, 'products'])
            ->name('api.vendor.menu.products');
        Route::post('/products', [App\Http\Controllers\Api\Vendor\MenuController::class, 'storeProduct'])
            ->name('api.vendor.menu.products.store');
        Route::put('/products/{productId}', [App\Http\Controllers\Api\Vendor\MenuController::class, 'updateProduct'])
            ->name('api.vendor.menu.products.update');
        Route::delete('/products/{productId}', [App\Http\Controllers\Api\Vendor\MenuController::class, 'destroyProduct'])
            ->name('api.vendor.menu.products.destroy');
        Route::post('/products/{productId}/toggle', [App\Http\Controllers\Api\Vendor\MenuController::class, 'toggleAvailability'])
            ->name('api.vendor.menu.products.toggle');
    });

    // Sales dashboard & reports (per edition)
    Route::prefix('editions/{editionId}/sales')->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\Api\Vendor\SalesController::class, 'dashboard'])
            ->name('api.vendor.sales.dashboard');
        Route::get('/', [App\Http\Controllers\Api\Vendor\SalesController::class, 'index'])
            ->name('api.vendor.sales.index');
        Route::get('/report/category', [App\Http\Controllers\Api\Vendor\SalesController::class, 'reportByCategory'])
            ->name('api.vendor.sales.report.category');
        Route::get('/report/product', [App\Http\Controllers\Api\Vendor\SalesController::class, 'reportByProduct'])
            ->name('api.vendor.sales.report.product');
        Route::get('/report/daily', [App\Http\Controllers\Api\Vendor\SalesController::class, 'reportByDay'])
            ->name('api.vendor.sales.report.daily');
        Route::get('/report/hourly', [App\Http\Controllers\Api\Vendor\SalesController::class, 'reportByHour'])
            ->name('api.vendor.sales.report.hourly');
        Route::get('/report/pos-devices', [App\Http\Controllers\Api\Vendor\SalesController::class, 'reportByPosDevice'])
            ->name('api.vendor.sales.report.pos-devices');
    });

    // Employee management
    Route::prefix('employees')->group(function () {
        Route::get('/', [App\Http\Controllers\Api\Vendor\EmployeeController::class, 'index'])
            ->name('api.vendor.employees.index');
        Route::post('/', [App\Http\Controllers\Api\Vendor\EmployeeController::class, 'store'])
            ->name('api.vendor.employees.store');
        Route::put('/{employeeId}', [App\Http\Controllers\Api\Vendor\EmployeeController::class, 'update'])
            ->name('api.vendor.employees.update');
        Route::delete('/{employeeId}', [App\Http\Controllers\Api\Vendor\EmployeeController::class, 'destroy'])
            ->name('api.vendor.employees.destroy');
        Route::post('/auth-pin', [App\Http\Controllers\Api\Vendor\EmployeeController::class, 'authenticateByPin'])
            ->name('api.vendor.employees.auth-pin');
        Route::post('/{employeeId}/end-shift', [App\Http\Controllers\Api\Vendor\EmployeeController::class, 'endShift'])
            ->name('api.vendor.employees.end-shift');
    });

    // Shifts (per edition)
    Route::get('/editions/{editionId}/shifts', [App\Http\Controllers\Api\Vendor\EmployeeController::class, 'shifts'])
        ->name('api.vendor.shifts.index');
});

/*
|--------------------------------------------------------------------------
| Festival Operations API (organizer / staff)
|--------------------------------------------------------------------------
*/

Route::prefix('festival')->middleware(['throttle:120,1', 'api.tenant'])->group(function () {
    // Edition management
    Route::get('/editions', [App\Http\Controllers\Api\Festival\EditionController::class, 'index'])
        ->name('api.festival.editions.index');
    Route::post('/editions', [App\Http\Controllers\Api\Festival\EditionController::class, 'store'])
        ->name('api.festival.editions.store');
    Route::get('/editions/{editionId}', [App\Http\Controllers\Api\Festival\EditionController::class, 'show'])
        ->name('api.festival.editions.show');
    Route::put('/editions/{editionId}', [App\Http\Controllers\Api\Festival\EditionController::class, 'update'])
        ->name('api.festival.editions.update');

    // Vendor management per edition
    Route::get('/editions/{editionId}/vendors', [App\Http\Controllers\Api\Festival\EditionController::class, 'listVendors'])
        ->name('api.festival.editions.vendors.index');
    Route::post('/editions/{editionId}/vendors', [App\Http\Controllers\Api\Festival\EditionController::class, 'storeVendor'])
        ->name('api.festival.editions.vendors.store');
    Route::put('/editions/{editionId}/vendors/{vendorId}', [App\Http\Controllers\Api\Festival\EditionController::class, 'updateVendorEdition'])
        ->name('api.festival.editions.vendors.update');

    // POS device management
    Route::get('/editions/{editionId}/vendors/{vendorId}/pos-devices', [App\Http\Controllers\Api\Festival\EditionController::class, 'listPosDevices'])
        ->name('api.festival.editions.vendors.pos-devices.index');
    Route::post('/editions/{editionId}/vendors/{vendorId}/pos-devices', [App\Http\Controllers\Api\Festival\EditionController::class, 'storePosDevice'])
        ->name('api.festival.editions.vendors.pos-devices.store');

    // Organizer reports
    Route::get('/editions/{editionId}/report/overview', [App\Http\Controllers\Api\Festival\EditionController::class, 'reportOverview'])
        ->name('api.festival.editions.report.overview');
    Route::get('/editions/{editionId}/report/vendors', [App\Http\Controllers\Api\Festival\EditionController::class, 'reportVendorBreakdown'])
        ->name('api.festival.editions.report.vendors');

    // Edition comparison
    Route::post('/editions/compare', [App\Http\Controllers\Api\Festival\EditionController::class, 'compareEditions'])
        ->name('api.festival.editions.compare');
    Route::post('/vendors/{vendorId}/compare', [App\Http\Controllers\Api\Festival\EditionController::class, 'compareVendorAcrossEditions'])
        ->name('api.festival.vendors.compare');

    // Wristband operations
    Route::post('/wristbands/import', [App\Http\Controllers\Api\Festival\WristbandController::class, 'import'])
        ->name('api.festival.wristbands.import');
    Route::get('/wristbands/{uid}', [App\Http\Controllers\Api\Festival\WristbandController::class, 'show'])
        ->name('api.festival.wristbands.show');
    Route::post('/wristbands/{uid}/assign', [App\Http\Controllers\Api\Festival\WristbandController::class, 'assign'])
        ->name('api.festival.wristbands.assign');
    Route::post('/wristbands/{uid}/topup', [App\Http\Controllers\Api\Festival\WristbandController::class, 'topUp'])
        ->name('api.festival.wristbands.topup');
    Route::post('/wristbands/{uid}/charge', [App\Http\Controllers\Api\Festival\WristbandController::class, 'charge'])
        ->name('api.festival.wristbands.charge');
    Route::post('/wristbands/{uid}/refund', [App\Http\Controllers\Api\Festival\WristbandController::class, 'refund'])
        ->name('api.festival.wristbands.refund');
    Route::post('/wristbands/{uid}/transfer', [App\Http\Controllers\Api\Festival\WristbandController::class, 'transfer'])
        ->name('api.festival.wristbands.transfer');
    Route::post('/wristbands/{uid}/cashout', [App\Http\Controllers\Api\Festival\WristbandController::class, 'cashout'])
        ->name('api.festival.wristbands.cashout');
    Route::post('/wristbands/{uid}/disable', [App\Http\Controllers\Api\Festival\WristbandController::class, 'disable'])
        ->name('api.festival.wristbands.disable');
    Route::get('/wristbands/{uid}/transactions', [App\Http\Controllers\Api\Festival\WristbandController::class, 'transactions'])
        ->name('api.festival.wristbands.transactions');

    // QR security endpoints
    Route::post('/wristbands/{uid}/generate-qr', [App\Http\Controllers\Api\Festival\WristbandController::class, 'generateQr'])
        ->name('api.festival.wristbands.generate-qr');
    Route::post('/wristbands/resolve-qr', [App\Http\Controllers\Api\Festival\WristbandController::class, 'resolveQr'])
        ->name('api.festival.wristbands.resolve-qr');

    // PIN management
    Route::post('/wristbands/{uid}/set-pin', [App\Http\Controllers\Api\Festival\WristbandController::class, 'setPin'])
        ->name('api.festival.wristbands.set-pin');
    Route::post('/wristbands/{uid}/remove-pin', [App\Http\Controllers\Api\Festival\WristbandController::class, 'removePin'])
        ->name('api.festival.wristbands.remove-pin');

    // NFC offline sync
    Route::post('/wristbands/sync-offline', [App\Http\Controllers\Api\Festival\WristbandController::class, 'syncOfflineTransactions'])
        ->name('api.festival.wristbands.sync-offline');

    // Check-in (internal + external tickets)
    Route::post('/check-in', [App\Http\Controllers\Api\Festival\CheckInController::class, 'checkInByCode'])
        ->name('api.festival.check-in');
    Route::post('/editions/{edition}/check-in', [App\Http\Controllers\Api\Festival\CheckInController::class, 'checkIn'])
        ->name('api.festival.editions.check-in');
    Route::delete('/editions/{edition}/check-in/{barcode}', [App\Http\Controllers\Api\Festival\CheckInController::class, 'undoCheckIn'])
        ->name('api.festival.editions.check-in.undo');

    // External ticket import & listing (API)
    Route::post('/editions/{edition}/external-tickets', [App\Http\Controllers\Api\Festival\CheckInController::class, 'importExternal'])
        ->name('api.festival.editions.external-tickets.import');
    Route::get('/editions/{edition}/external-tickets', [App\Http\Controllers\Api\Festival\CheckInController::class, 'listExternal'])
        ->name('api.festival.editions.external-tickets.list');
});

/*
|--------------------------------------------------------------------------
| Web Templates — API (public, for Alpine.js / frontend data loading)
|--------------------------------------------------------------------------
*/
Route::prefix('web-templates')->middleware('throttle:120,1')->group(function () {
    Route::get('/{templateSlug}/data/{token?}', [\App\Http\Controllers\WebTemplatePreviewController::class, 'templateData'])
        ->name('api.web-template.data');
});

/* Brevo email webhook moved into the `webhooks` prefix group above, so it is
   declared before the /{tenantId} wildcard that was swallowing it. */

/*
|--------------------------------------------------------------------------
| Cashless API — Operations (POS, admin, stand operators)
|--------------------------------------------------------------------------
|
| Used by POS devices, stand operators, and admin dashboards.
| Auth via vendor API token or sanctum.
|
*/
// Staff / POS operations had no auth (audit, family A): closed until the cashless apps get their own auth.
Route::prefix('cashless')->middleware(['throttle:120,1', 'marketplace.closed', 'cashless.active'])->group(function () {

    // Account operations (stand operators, admin)
    Route::prefix('accounts')->group(function () {
        Route::post('/lookup', [App\Http\Controllers\Api\Cashless\AccountController::class, 'lookup'])
            ->name('api.cashless.accounts.lookup');
        Route::post('/{accountId}/topup', [App\Http\Controllers\Api\Cashless\AccountController::class, 'topUp'])
            ->name('api.cashless.accounts.topup');
        Route::post('/{accountId}/cashout', [App\Http\Controllers\Api\Cashless\AccountController::class, 'cashout'])
            ->name('api.cashless.accounts.cashout');
        Route::post('/{accountId}/freeze', [App\Http\Controllers\Api\Cashless\AccountController::class, 'toggleFreeze'])
            ->name('api.cashless.accounts.freeze');
        Route::get('/{accountId}/history', [App\Http\Controllers\Api\Cashless\AccountController::class, 'history'])
            ->name('api.cashless.accounts.history');
        Route::post('/{accountId}/voucher', [App\Http\Controllers\Api\Cashless\AccountController::class, 'redeemVoucher'])
            ->name('api.cashless.accounts.voucher');
    });

    Route::post('/transfer', [App\Http\Controllers\Api\Cashless\AccountController::class, 'transfer'])
        ->name('api.cashless.transfer');

    // Sales (POS operations)
    Route::post('/sales', [App\Http\Controllers\Api\Cashless\SaleController::class, 'store'])
        ->name('api.cashless.sales.store');
    Route::get('/sales/{saleId}', [App\Http\Controllers\Api\Cashless\SaleController::class, 'show'])
        ->name('api.cashless.sales.show');
    Route::post('/sales/{saleId}/void', [App\Http\Controllers\Api\Cashless\SaleController::class, 'void'])
        ->name('api.cashless.sales.void');
    Route::post('/sales/{saleId}/partial-refund', [App\Http\Controllers\Api\Cashless\SaleController::class, 'partialRefund'])
        ->name('api.cashless.sales.partial-refund');

    // Sales reports
    Route::get('/editions/{editionId}/sales', [App\Http\Controllers\Api\Cashless\SaleController::class, 'index'])
        ->name('api.cashless.editions.sales');
    Route::get('/editions/{editionId}/sales/by-category', [App\Http\Controllers\Api\Cashless\SaleController::class, 'byCategory'])
        ->name('api.cashless.editions.sales.by-category');

    // Refunds (with approval flow)
    Route::post('/refunds', [App\Http\Controllers\Api\Cashless\RefundController::class, 'request'])
        ->name('api.cashless.refunds.request');
    Route::post('/refunds/{refundId}/approve', [App\Http\Controllers\Api\Cashless\RefundController::class, 'approve'])
        ->name('api.cashless.refunds.approve');
    Route::post('/refunds/{refundId}/reject', [App\Http\Controllers\Api\Cashless\RefundController::class, 'reject'])
        ->name('api.cashless.refunds.reject');
    Route::get('/editions/{editionId}/refunds', [App\Http\Controllers\Api\Cashless\RefundController::class, 'index'])
        ->name('api.cashless.refunds.index');

    // Suppliers & Stock
    Route::get('/editions/{editionId}/suppliers', [App\Http\Controllers\Api\Cashless\SupplierController::class, 'index'])
        ->name('api.cashless.suppliers.index');
    Route::get('/editions/{editionId}/suppliers/{supplierId}/products', [App\Http\Controllers\Api\Cashless\SupplierController::class, 'products'])
        ->name('api.cashless.suppliers.products');
    Route::get('/suppliers/{supplierId}/brands', [App\Http\Controllers\Api\Cashless\SupplierController::class, 'brands'])
        ->name('api.cashless.suppliers.brands');

    Route::get('/editions/{editionId}/stock', [App\Http\Controllers\Api\Cashless\StockController::class, 'summary'])
        ->name('api.cashless.stock.summary');
    Route::post('/editions/{editionId}/stock/delivery', [App\Http\Controllers\Api\Cashless\StockController::class, 'delivery'])
        ->name('api.cashless.stock.delivery');
    Route::post('/editions/{editionId}/stock/allocate', [App\Http\Controllers\Api\Cashless\StockController::class, 'allocate'])
        ->name('api.cashless.stock.allocate');
    Route::post('/editions/{editionId}/stock/return', [App\Http\Controllers\Api\Cashless\StockController::class, 'returnStock'])
        ->name('api.cashless.stock.return');
    Route::post('/editions/{editionId}/stock/waste', [App\Http\Controllers\Api\Cashless\StockController::class, 'waste'])
        ->name('api.cashless.stock.waste');
    Route::get('/editions/{editionId}/stock/movements', [App\Http\Controllers\Api\Cashless\StockController::class, 'movements'])
        ->name('api.cashless.stock.movements');

    // Finance
    Route::get('/editions/{editionId}/finance/summaries', [App\Http\Controllers\Api\Cashless\FinanceController::class, 'vendorSummaries'])
        ->name('api.cashless.finance.summaries');
    Route::get('/editions/{editionId}/finance/vendors/{vendorId}', [App\Http\Controllers\Api\Cashless\FinanceController::class, 'vendorTotal'])
        ->name('api.cashless.finance.vendor-total');
    Route::post('/editions/{editionId}/finance/enforce-pricing', [App\Http\Controllers\Api\Cashless\FinanceController::class, 'enforcePricing'])
        ->name('api.cashless.finance.enforce-pricing');

    // Reports API
    Route::prefix('editions/{editionId}/reports')->group(function () {
        Route::get('/live-kpis', [App\Http\Controllers\Api\Cashless\ReportController::class, 'liveKpis'])
            ->name('api.cashless.reports.live');
        Route::get('/sales-overview', [App\Http\Controllers\Api\Cashless\ReportController::class, 'salesOverview'])
            ->name('api.cashless.reports.sales');
        Route::get('/vendors', [App\Http\Controllers\Api\Cashless\ReportController::class, 'vendorReport'])
            ->name('api.cashless.reports.vendors');
        Route::get('/products', [App\Http\Controllers\Api\Cashless\ReportController::class, 'productReport'])
            ->name('api.cashless.reports.products');
        Route::get('/finance', [App\Http\Controllers\Api\Cashless\ReportController::class, 'financeReport'])
            ->name('api.cashless.reports.finance');
        Route::get('/customers', [App\Http\Controllers\Api\Cashless\ReportController::class, 'customerReport'])
            ->name('api.cashless.reports.customers');
        Route::get('/stock', [App\Http\Controllers\Api\Cashless\ReportController::class, 'stockReport'])
            ->name('api.cashless.reports.stock');
    });
});

/*
|--------------------------------------------------------------------------
| Cashless Client API — Customer-facing (mobile app / website)
|--------------------------------------------------------------------------
|
| Auth via Sanctum (customer token).
|
*/
Route::prefix('cashless/client')->middleware(['throttle:60,1', 'auth:sanctum', 'cashless.active'])->group(function () {
    Route::get('/account', [App\Http\Controllers\Api\Cashless\ClientController::class, 'account'])
        ->name('api.cashless.client.account');
    Route::get('/history', [App\Http\Controllers\Api\Cashless\ClientController::class, 'history'])
        ->name('api.cashless.client.history');
    Route::post('/topup/initiate', [App\Http\Controllers\Api\Cashless\ClientController::class, 'initiateTopUp'])
        ->name('api.cashless.client.topup');
    Route::post('/cashout/request', [App\Http\Controllers\Api\Cashless\ClientController::class, 'requestCashout'])
        ->name('api.cashless.client.cashout');
    Route::post('/transfer', [App\Http\Controllers\Api\Cashless\ClientController::class, 'transfer'])
        ->name('api.cashless.client.transfer');
    Route::get('/purchases', [App\Http\Controllers\Api\Cashless\ClientController::class, 'purchases'])
        ->name('api.cashless.client.purchases');
    Route::get('/purchases/{saleId}', [App\Http\Controllers\Api\Cashless\ClientController::class, 'purchaseDetail'])
        ->name('api.cashless.client.purchases.detail');
    Route::get('/spending', [App\Http\Controllers\Api\Cashless\ClientController::class, 'spendingBreakdown'])
        ->name('api.cashless.client.spending');
    Route::post('/voucher/redeem', [App\Http\Controllers\Api\Cashless\ClientController::class, 'redeemVoucher'])
        ->name('api.cashless.client.voucher');
});


// ─────────────────────────────────────────────────────────────────────────
// Leisure tenant public API (E2). Read-only, cacheable, rate-limited per IP.
// Used by calendar picker / embed widget on the tenant's public site.
// ─────────────────────────────────────────────────────────────────────────
Route::prefix('leisure')->middleware(['throttle:60,1'])->group(function () {
    Route::get('tenants/{tenant:slug}/ticket-types/{ticketType}/availability',
        [App\Http\Controllers\Api\Leisure\AvailabilityController::class, 'month'])
        ->name('api.leisure.availability.month');

    Route::get('tenants/{tenant:slug}/ticket-types/{ticketType}/slots',
        [App\Http\Controllers\Api\Leisure\AvailabilityController::class, 'slots'])
        ->name('api.leisure.availability.slots');
});

/*
|--------------------------------------------------------------------------
| Aplicația Tixello (mobil) — API global
|--------------------------------------------------------------------------
|
| Aplicatia Tixello NU apartine unui tenant sau unui marketplace: vinde la tot
| ce e in sistem. De aceea are identitate proprie (`tixello_accounts`), iar
| accesul la lumile partenerilor vine EXCLUSIV din legaturi consimtite
| (`tixello_account_links`).
|
| Spre deosebire de `marketplace-client/*`, aici NU se cere o cheie de API:
| aplicatia e distribuita public, iar o cheie compilata in APK se poate extrage
| din fisier. Cheile partenerilor raman pe server.
|
*/
Route::prefix('app')->middleware('throttle:120,1')->group(function () {
    Route::post('/auth/register', [\App\Http\Controllers\Api\TixelloApp\AuthController::class, 'register'])
        ->middleware('throttle:10,1')->name('api.app.auth.register');
    Route::post('/auth/login', [\App\Http\Controllers\Api\TixelloApp\AuthController::class, 'login'])
        ->middleware('throttle:10,1')->name('api.app.auth.login');
    Route::post('/auth/verify', [\App\Http\Controllers\Api\TixelloApp\AuthController::class, 'verify'])
        ->middleware('throttle:10,1')->name('api.app.auth.verify');
    Route::post('/auth/resend', [\App\Http\Controllers\Api\TixelloApp\AuthController::class, 'resend'])
        ->middleware('throttle:5,1')->name('api.app.auth.resend');

    Route::middleware('tixello.app.auth')->group(function () {
        Route::get('/auth/me', [\App\Http\Controllers\Api\TixelloApp\AuthController::class, 'me'])
            ->name('api.app.auth.me');
        Route::post('/auth/logout', [\App\Http\Controllers\Api\TixelloApp\AuthController::class, 'logout'])
            ->name('api.app.auth.logout');

        /* ---- prieteni ----
           Descoperire DOAR prin cod / link de invitatie: o cautare dupa nume sau
           email ar transforma aplicatia intr-un director de clienti. */
        /* „Cumparam impreuna" — grupurile din aplicatie peste `group_bookings`,
           care pana acum n-aveau nicio ruta de client. */
        Route::get('/groups', [\App\Http\Controllers\Api\TixelloApp\GroupsController::class, 'index'])
            ->name('api.app.groups');
        Route::post('/groups', [\App\Http\Controllers\Api\TixelloApp\GroupsController::class, 'store'])
            ->middleware('throttle:20,1')->name('api.app.groups.store');
        Route::get('/groups/{group}', [\App\Http\Controllers\Api\TixelloApp\GroupsController::class, 'show'])
            ->name('api.app.groups.show');
        Route::post('/groups/{group}/invite', [\App\Http\Controllers\Api\TixelloApp\GroupsController::class, 'invite'])
            ->middleware('throttle:30,1')->name('api.app.groups.invite');
        Route::post('/groups/{group}/cancel', [\App\Http\Controllers\Api\TixelloApp\GroupsController::class, 'cancel'])
            ->name('api.app.groups.cancel');

        Route::get('/friends', [\App\Http\Controllers\Api\TixelloApp\FriendsController::class, 'index'])
            ->name('api.app.friends');
        Route::post('/friends/redeem', [\App\Http\Controllers\Api\TixelloApp\FriendsController::class, 'redeem'])
            ->middleware('throttle:20,1')->name('api.app.friends.redeem');
        Route::post('/friends/invite', [\App\Http\Controllers\Api\TixelloApp\FriendsController::class, 'invite'])
            ->middleware('throttle:20,1')->name('api.app.friends.invite');
        Route::post('/friends/visibility', [\App\Http\Controllers\Api\TixelloApp\FriendsController::class, 'visibility'])
            ->name('api.app.friends.visibility');
        Route::post('/friends/{friendship}/respond', [\App\Http\Controllers\Api\TixelloApp\FriendsController::class, 'respond'])
            ->name('api.app.friends.respond');
        Route::get('/friends/{account}/profile', [\App\Http\Controllers\Api\TixelloApp\FriendsController::class, 'profile'])
            ->name('api.app.friends.profile');
        Route::post('/friends/{account}/block', [\App\Http\Controllers\Api\TixelloApp\FriendsController::class, 'block'])
            ->name('api.app.friends.block');
        Route::delete('/friends/{account}/block', [\App\Http\Controllers\Api\TixelloApp\FriendsController::class, 'unblock'])
            ->name('api.app.friends.unblock');
        Route::delete('/friends/{account}', [\App\Http\Controllers\Api\TixelloApp\FriendsController::class, 'remove'])
            ->name('api.app.friends.remove');

        /* Cine dintre prieteni merge la un eveniment. Sub prefixul de
           evenimente, nu de prieteni: ecranul care intreaba e cel al
           evenimentului. */
        Route::get('/events/{event}/friends', [\App\Http\Controllers\Api\TixelloApp\FriendsController::class, 'attending'])
            ->name('api.app.events.friends');

        Route::post('/reports', [\App\Http\Controllers\Api\TixelloApp\FriendsController::class, 'report'])
            ->middleware('throttle:10,1')->name('api.app.reports');

        /* ---- cumparare de bilete ----
           Delegheaza catre fluxul de marketplace, care e cel folosit in
           productie; vezi CheckoutController pentru de ce nu se rescrie. */
        Route::post('/checkout/order', [\App\Http\Controllers\Api\TixelloApp\CheckoutController::class, 'createOrder'])
            ->middleware('throttle:20,1')->name('api.app.checkout.order');
        Route::post('/checkout/order/{order}/pay', [\App\Http\Controllers\Api\TixelloApp\CheckoutController::class, 'pay'])
            ->middleware('throttle:20,1')->name('api.app.checkout.pay');
        Route::get('/checkout/order/{order}', [\App\Http\Controllers\Api\TixelloApp\CheckoutController::class, 'status'])
            ->name('api.app.checkout.status');

        // ---- organizator ----
        Route::post('/org/connect', [\App\Http\Controllers\Api\TixelloApp\OrganizerController::class, 'connect'])
            ->middleware('throttle:10,1')->name('api.app.org.connect');
        Route::get('/org/events', [\App\Http\Controllers\Api\TixelloApp\OrganizerController::class, 'events'])
            ->name('api.app.org.events');
        Route::get('/org/events/{event}/tickets', [\App\Http\Controllers\Api\TixelloApp\OrganizerController::class, 'tickets'])
            ->name('api.app.org.tickets');
        // loturi de scanuri de la poarta; idempotent dupa client_scan_id
        Route::post('/org/scans', [\App\Http\Controllers\Api\TixelloApp\OrganizerController::class, 'scans'])
            ->middleware('throttle:240,1')->name('api.app.org.scans');

        /* Personalul de la poarta — ACELASI tabel si aceleasi reguli ca in
           aplicatia partenerului: StaffController deleaga catre TeamController,
           ca regulile sa nu se poata desincroniza. */
        Route::get('/org/staff', [\App\Http\Controllers\Api\TixelloApp\StaffController::class, 'index'])
            ->name('api.app.org.staff');
        Route::post('/org/staff', [\App\Http\Controllers\Api\TixelloApp\StaffController::class, 'invite'])
            ->middleware('throttle:20,1')->name('api.app.org.staff.invite');
        Route::post('/org/staff/update', [\App\Http\Controllers\Api\TixelloApp\StaffController::class, 'update'])
            ->name('api.app.org.staff.update');
        Route::post('/org/staff/remove', [\App\Http\Controllers\Api\TixelloApp\StaffController::class, 'remove'])
            ->name('api.app.org.staff.remove');
        Route::post('/org/staff/activate', [\App\Http\Controllers\Api\TixelloApp\StaffController::class, 'activate'])
            ->name('api.app.org.staff.activate');
        Route::post('/org/staff/reset-password', [\App\Http\Controllers\Api\TixelloApp\StaffController::class, 'resetPassword'])
            ->middleware('throttle:20,1')->name('api.app.org.staff.reset-password');

        /* Vanzare la usa. Scrie comanda in lumea partenerului cu
           `source = 'pos_app'`, ca sa intre corect in rapoartele si
           decontarile lui. Idempotent dupa `sale_id`. */
        Route::post('/org/sale', [\App\Http\Controllers\Api\TixelloApp\PosController::class, 'sale'])
            ->middleware('throttle:120,1')->name('api.app.org.sale');
    });
});

/*
|--------------------------------------------------------------------------
| Shorts — vertical short-form video feed (mobile app only)
|--------------------------------------------------------------------------
|
| See docs/plans/shorts.md. Reads are public so the app can browse before
| login; a bearer token, when present, enriches the payload with the viewer's
| like/save state. Interactions live under the authenticated customer prefix.
|
*/

Route::prefix('tenant-client')->middleware(['throttle:120,1', 'tenant.client.cors'])->group(function () {
    Route::get('/shorts', [\App\Http\Controllers\Api\TenantClient\ShortsController::class, 'index'])
        ->name('api.tenant-client.shorts.index');

    /* Fisele publice de catalog pentru aplicatia mobila.
       Sub acelasi prefix ca feed-ul, si din acelasi motiv: aplicatia Tixello nu
       apartine niciunui tenant, iar `/tenant-client/events/{slug}` de mai sus
       rezolva intai un tenant si filtreaza dupa el. Aici se cauta global, dupa
       id sau slug, si se raspunde doar pentru continut public. */
    /* Lista de evenimente proprii (tenanti + marketplace-uri). Declarata
       INAINTEA rutei cu {key}, ca „events" sa nu fie citit ca slug. */
    Route::get('/catalog/events', [\App\Http\Controllers\Api\TenantClient\CatalogController::class, 'events'])
        ->name('api.tenant-client.catalog.events');

    Route::get('/catalog/search', [\App\Http\Controllers\Api\TenantClient\CatalogController::class, 'search'])
        ->name('api.tenant-client.catalog.search');

    /* Trebuie declarata INAINTEA lui `/catalog/events/{key}`, altfel „nearby"
       ar fi citit ca slug de eveniment si ar raspunde 404. */
    Route::get('/catalog/events/nearby', [\App\Http\Controllers\Api\TenantClient\CatalogController::class, 'nearby'])
        ->name('api.tenant-client.catalog.nearby');

    Route::get('/catalog/events/in-bounds', [\App\Http\Controllers\Api\TenantClient\CatalogController::class, 'inBounds'])
        ->name('api.tenant-client.catalog.in-bounds');

    Route::get('/catalog/events/{key}', [\App\Http\Controllers\Api\TenantClient\CatalogController::class, 'event'])
        ->name('api.tenant-client.catalog.event');

    Route::get('/catalog/artists/{key}', [\App\Http\Controllers\Api\TenantClient\CatalogController::class, 'artist'])
        ->name('api.tenant-client.catalog.artist');

    /* Cautare dupa nume, pentru sursele externe (Radar) care n-au id-ul nostru.
       Declarata INAINTEA rutei cu {key}, altfel „lookup" ar fi citit ca slug. */
    Route::get('/catalog/cities', [\App\Http\Controllers\Api\TenantClient\CatalogController::class, 'cities'])
        ->name('api.tenant-client.catalog.cities');

    Route::get('/catalog/venues-lookup', [\App\Http\Controllers\Api\TenantClient\CatalogController::class, 'venueLookup'])
        ->name('api.tenant-client.catalog.venue-lookup');

    Route::get('/catalog/venues/{key}', [\App\Http\Controllers\Api\TenantClient\CatalogController::class, 'venue'])
        ->name('api.tenant-client.catalog.venue');

    // Batched, fire-and-forget telemetry. Higher throttle: the client flushes
    // a queue of events per scroll session, guests included.
    Route::post('/shorts/events', [\App\Http\Controllers\Api\TenantClient\ShortsController::class, 'events'])
        ->middleware('throttle:300,1')
        ->name('api.tenant-client.shorts.events');

    Route::get('/shorts/{short}', [\App\Http\Controllers\Api\TenantClient\ShortsController::class, 'show'])
        ->whereNumber('short')
        ->name('api.tenant-client.shorts.show');

    // CTA click — sent immediately, not batched: it is the last thing the client
    // does before leaving for checkout, and it hands back the offer to honour.
    Route::post('/shorts/{short}/cta-click', [\App\Http\Controllers\Api\TenantClient\ShortsController::class, 'ctaClick'])
        ->whereNumber('short')
        ->name('api.tenant-client.shorts.cta-click');

    Route::get('/events/{slug}/shorts', [\App\Http\Controllers\Api\TenantClient\ShortsController::class, 'forEvent'])
        ->name('api.tenant-client.shorts.by-event');

    Route::get('/artists/{slug}/shorts', [\App\Http\Controllers\Api\TenantClient\ShortsController::class, 'forArtist'])
        ->name('api.tenant-client.shorts.by-artist');
});

Route::prefix('marketplace-client/customer/shorts')
    ->middleware(['throttle:120,1', 'marketplace.auth', 'auth:sanctum'])
    ->group(function () {
        Route::get('/feed', [\App\Http\Controllers\Api\MarketplaceClient\Customer\ShortsController::class, 'feed'])
            ->name('api.marketplace-client.customer.shorts.feed');
        Route::get('/saved', [\App\Http\Controllers\Api\MarketplaceClient\Customer\ShortsController::class, 'saved'])
            ->name('api.marketplace-client.customer.shorts.saved');
        Route::post('/{short}/like', [\App\Http\Controllers\Api\MarketplaceClient\Customer\ShortsController::class, 'toggleLike'])
            ->whereNumber('short')
            ->name('api.marketplace-client.customer.shorts.like');
        Route::post('/{short}/save', [\App\Http\Controllers\Api\MarketplaceClient\Customer\ShortsController::class, 'toggleSave'])
            ->whereNumber('short')
            ->name('api.marketplace-client.customer.shorts.save');
    });

// Direct-upload session for native shorts (organiser/admin). The file goes
// straight to the video provider; only the session hand-off happens here.
Route::post('tenant/shorts/upload-url', [\App\Http\Controllers\Api\Shorts\ShortUploadController::class, 'store'])
    ->middleware(['throttle:30,1', 'auth:sanctum'])
    ->name('api.tenant.shorts.upload-url');

// Provider callback ("asset ready"). Unauthenticated by nature — the shared
// secret is verified inside the controller and the payload is only ever a
// trigger for an authoritative re-read.
Route::post('webhooks/video/{provider}', \App\Http\Controllers\Api\Shorts\VideoWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('api.webhooks.video');

// Shorts — interactiuni de val 1: share (D1), remind/drop (D2), streak (D11).
Route::prefix('marketplace-client/customer/shorts')
    ->middleware(['throttle:120,1', 'marketplace.auth', 'auth:sanctum'])
    ->group(function () {
        Route::post('/{short}/share', [\App\Http\Controllers\Api\MarketplaceClient\Customer\ShortInteractionsController::class, 'share'])
            ->whereNumber('short')
            ->name('api.marketplace-client.customer.shorts.share');
        Route::post('/{short}/remind', [\App\Http\Controllers\Api\MarketplaceClient\Customer\ShortInteractionsController::class, 'remind'])
            ->whereNumber('short')
            ->name('api.marketplace-client.customer.shorts.remind');
        Route::delete('/{short}/remind', [\App\Http\Controllers\Api\MarketplaceClient\Customer\ShortInteractionsController::class, 'forget'])
            ->whereNumber('short')
            ->name('api.marketplace-client.customer.shorts.remind.delete');
        Route::get('/streak', [\App\Http\Controllers\Api\MarketplaceClient\Customer\ShortInteractionsController::class, 'streak'])
            ->name('api.marketplace-client.customer.shorts.streak');
        Route::post('/watched', [\App\Http\Controllers\Api\MarketplaceClient\Customer\ShortInteractionsController::class, 'watched'])
            ->name('api.marketplace-client.customer.shorts.watched');
    });

// Recap-ul anului (story Instagram/Facebook + link public pentru WhatsApp)
Route::prefix('marketplace-client/customer/recap')
    ->middleware(['throttle:60,1,recap-customer:', 'marketplace.auth', 'auth:sanctum'])
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\MarketplaceClient\Recap\RecapController::class, 'show'])
            ->name('api.marketplace-client.customer.recap');
        Route::post('/share', [\App\Http\Controllers\Api\MarketplaceClient\Recap\RecapController::class, 'share'])
            ->middleware('throttle:20,1,recap-share:')
            ->name('api.marketplace-client.customer.recap.share');
    });
Route::prefix('marketplace-client/recap')
    ->middleware(['throttle:120,1,recap-public:', 'marketplace.auth'])
    ->group(function () {
        Route::get('/private/{token}', [\App\Http\Controllers\Api\MarketplaceClient\Recap\RecapController::class, 'privateShow'])
            ->where('token', '[a-z0-9]{16,32}')
            ->name('api.marketplace-client.recap.private');
        Route::post('/private/{token}/share', [\App\Http\Controllers\Api\MarketplaceClient\Recap\RecapController::class, 'privateShare'])
            ->where('token', '[a-z0-9]{16,32}')
            ->middleware('throttle:20,1,recap-private-share:')
            ->name('api.marketplace-client.recap.private.share');
        Route::post('/private/{token}/unsubscribe', [\App\Http\Controllers\Api\MarketplaceClient\Recap\RecapController::class, 'privateUnsubscribe'])
            ->where('token', '[a-z0-9]{16,32}')
            ->middleware('throttle:10,1,recap-unsub:')
            ->name('api.marketplace-client.recap.private.unsubscribe');
        Route::get('/{token}', [\App\Http\Controllers\Api\MarketplaceClient\Recap\RecapController::class, 'public'])
            ->where('token', '[a-z0-9]{8,24}')
            ->name('api.marketplace-client.recap.public');
    });

// Shorts — graful de urmărire din spatele segmentului „Following" (B2).
Route::prefix('marketplace-client/customer/follows')
    ->middleware(['throttle:120,1', 'marketplace.auth', 'auth:sanctum'])
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\MarketplaceClient\Customer\FollowsController::class, 'index'])
            ->name('api.marketplace-client.customer.follows.index');
        Route::post('/', [\App\Http\Controllers\Api\MarketplaceClient\Customer\FollowsController::class, 'toggle'])
            ->name('api.marketplace-client.customer.follows.toggle');
    });

// Shorts — colecții editoriale (B7) + tava de stories (B8). Citiri publice, ca
// restul feed-ului: navigarea se întâmplă înainte de login.
Route::prefix('tenant-client')->middleware(['throttle:120,1', 'tenant.client.cors'])->group(function () {
    Route::get('/short-collections', [\App\Http\Controllers\Api\TenantClient\ShortCollectionsController::class, 'index'])
        ->name('api.tenant-client.short-collections.index');
    Route::get('/short-collections/{slug}', [\App\Http\Controllers\Api\TenantClient\ShortCollectionsController::class, 'show'])
        ->name('api.tenant-client.short-collections.show');
    Route::get('/stories', [\App\Http\Controllers\Api\TenantClient\ShortCollectionsController::class, 'stories'])
        ->name('api.tenant-client.stories');
});

// Shorts — UGC de la participanți verificați (B9) + raportare (§14).
Route::prefix('marketplace-client/customer/shorts')
    ->middleware(['throttle:60,1', 'marketplace.auth', 'auth:sanctum'])
    ->group(function () {
        Route::get('/can-post', [\App\Http\Controllers\Api\MarketplaceClient\Customer\ShortUgcController::class, 'eligibility'])
            ->name('api.marketplace-client.customer.shorts.can-post');
        Route::post('/', [\App\Http\Controllers\Api\MarketplaceClient\Customer\ShortUgcController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('api.marketplace-client.customer.shorts.store');
    });

// Raportarea rămâne deschisă și pentru guest: cine nu e logat vede același feed,
// iar a cere cont ca să raportezi conținut dăunător protejează doar conținutul.
Route::post('tenant-client/shorts/{short}/report', [\App\Http\Controllers\Api\MarketplaceClient\Customer\ShortUgcController::class, 'report'])
    ->whereNumber('short')
    ->middleware(['throttle:20,1', 'tenant.client.cors'])
    ->name('api.tenant-client.shorts.report');

/*
|--------------------------------------------------------------------------
| Widget Tixello (Android) — cifrele întregii platforme
|--------------------------------------------------------------------------
|
| Alimentează widget-ul de pe ecranul telefonului (tixello-widget-android/):
| vânzări, bilete, clienți, venituri din comision — peste TOȚI tenanții și
| TOATE marketplace-urile — plus ultimele comisioane încasate.
|
| Autentificare: token dedicat, cu viață lungă, emis cu
| `php artisan tixello:widget-token "Telefon Andrei"`. Nu folosește nici cheia
| de marketplace, nici sesiunea de admin — telefonul trebuie să poată fi
| revocat separat, fără să pice altceva.
|
| Throttle generos (200/min): un telefon la 15 s face 4 cereri pe minut, dar
| polling-ul se poate suprapune cu refresh-ul manual al widget-ului.
|
*/
Route::prefix('tixello-widget')
    ->middleware(['throttle:200,1', 'tixello.widget'])
    ->group(function () {
        Route::get('/ping', [\App\Http\Controllers\Api\TixelloWidgetController::class, 'ping'])
            ->name('api.tixello-widget.ping');
        Route::get('/summary', [\App\Http\Controllers\Api\TixelloWidgetController::class, 'summary'])
            ->name('api.tixello-widget.summary');
    });

/*
|--------------------------------------------------------------------------
| Live Chat microservice — public widget API
|--------------------------------------------------------------------------
|
| Marketplace-scoped (X-API-Key via `marketplace.auth`). Opener identity, when
| present, is derived from the Sanctum bearer inside the controller; guests are
| allowed. Every endpoint 404s when the `live-chat` microservice is inactive
| for the marketplace. Ownership across polling is enforced by a per-conversation
| session token (X-Chat-Token header / session_token param), not by auth.
|
*/
Route::prefix('marketplace-client/chat')
    ->middleware(['throttle:240,1', 'marketplace.auth'])
    ->group(function () {
        Route::get('/bootstrap', [\App\Http\Controllers\Api\MarketplaceClient\ChatController::class, 'bootstrap'])
            ->name('api.marketplace-client.chat.bootstrap');
        Route::post('/conversations', [\App\Http\Controllers\Api\MarketplaceClient\ChatController::class, 'open'])
            ->name('api.marketplace-client.chat.open');
        Route::get('/conversations/{reference}', [\App\Http\Controllers\Api\MarketplaceClient\ChatController::class, 'show'])
            ->name('api.marketplace-client.chat.show');
        Route::post('/conversations/{reference}/messages', [\App\Http\Controllers\Api\MarketplaceClient\ChatController::class, 'message'])
            ->name('api.marketplace-client.chat.message');
        Route::post('/conversations/{reference}/rating', [\App\Http\Controllers\Api\MarketplaceClient\ChatController::class, 'rating'])
            ->name('api.marketplace-client.chat.rating');
        Route::post('/conversations/{reference}/close', [\App\Http\Controllers\Api\MarketplaceClient\ChatController::class, 'close'])
            ->name('api.marketplace-client.chat.close');
        Route::post('/conversations/{reference}/attachments', [\App\Http\Controllers\Api\MarketplaceClient\ChatController::class, 'upload'])
            ->name('api.marketplace-client.chat.upload');
        Route::get('/conversations/{reference}/attachments/{token}', [\App\Http\Controllers\Api\MarketplaceClient\ChatController::class, 'attachment'])
            ->name('api.marketplace-client.chat.attachment');
    });

/*
|--------------------------------------------------------------------------
| Partner API — microservice media-partners
|--------------------------------------------------------------------------
|
| Read access for external media partners (e.g. the Maximum Rock magazine),
| each with its own scoped key from marketplace_partners. Kept apart from
| /marketplace-client, whose key also reaches orders and stats.
|
*/
Route::prefix('partner/v1')->group(function () {
    Route::middleware('partner.auth:events:read')->group(function () {
        Route::get('/events', [\App\Http\Controllers\Api\Partner\EventsController::class, 'index'])
            ->name('api.partner.events.index');
        Route::get('/events/deleted', [\App\Http\Controllers\Api\Partner\EventsController::class, 'deleted'])
            ->name('api.partner.events.deleted');
        Route::get('/events/{id}', [\App\Http\Controllers\Api\Partner\EventsController::class, 'show'])
            ->whereNumber('id')
            ->name('api.partner.events.show');
    });

    Route::middleware('partner.auth:events:read')->group(function () {
        Route::get('/genres', [\App\Http\Controllers\Api\Partner\GenresController::class, 'index'])
            ->name('api.partner.genres');
    });

    Route::middleware('partner.auth:artists:read')->group(function () {
        Route::get('/artists', [\App\Http\Controllers\Api\Partner\ArtistsController::class, 'index'])
            ->name('api.partner.artists.index');
        Route::get('/artists/{id}', [\App\Http\Controllers\Api\Partner\ArtistsController::class, 'show'])
            ->whereNumber('id')
            ->name('api.partner.artists.show');
    });

    Route::get('/artists/{id}/events', [\App\Http\Controllers\Api\Partner\EventsController::class, 'forArtist'])
        ->whereNumber('id')
        ->middleware('partner.auth:artists:read,events:read')
        ->name('api.partner.artists.events');

    Route::middleware('partner.auth:articles:write')->group(function () {
        Route::put('/external-articles/{source}/{sourceId}', [\App\Http\Controllers\Api\Partner\ArticlesController::class, 'upsert'])
            ->where(['source' => '[a-z0-9_-]+', 'sourceId' => '[A-Za-z0-9_-]{1,64}'])
            ->name('api.partner.articles.upsert');
        Route::delete('/external-articles/{source}/{sourceId}', [\App\Http\Controllers\Api\Partner\ArticlesController::class, 'destroy'])
            ->where(['source' => '[a-z0-9_-]+', 'sourceId' => '[A-Za-z0-9_-]{1,64}'])
            ->name('api.partner.articles.destroy');
        Route::post('/external-articles/{source}/batch', [\App\Http\Controllers\Api\Partner\ArticlesController::class, 'batch'])
            ->where('source', '[a-z0-9_-]+')
            ->name('api.partner.articles.batch');
    });

    Route::post('/ads/stats', [\App\Http\Controllers\Api\Partner\AdStatsController::class, 'store'])
        ->middleware('partner.auth:ads:stats')
        ->name('api.partner.ads.stats');
});

// Carduri cadou: cumpărare cu plată verificată (activarea vine din confirmarea plății)
Route::prefix('marketplace-client/gift-cards/shop')->middleware(['throttle:300,1,gc-shop', 'marketplace.auth'])->group(function () {
    Route::get('/', [\App\Http\Controllers\Api\MarketplaceClient\GiftCardShopController::class, 'options'])
        ->name('api.marketplace-client.gift-cards.shop');
    Route::get('/ideas', [\App\Http\Controllers\Api\MarketplaceClient\GiftCardShopController::class, 'ideas'])
        ->name('api.marketplace-client.gift-cards.shop.ideas');
    Route::get('/cards/{id}', [\App\Http\Controllers\Api\MarketplaceClient\GiftCardShopController::class, 'card'])
        ->whereNumber('id')
        ->middleware('throttle:60,1,gc-reveal')
        ->name('api.marketplace-client.gift-cards.shop.card');
    Route::post('/checkout', [\App\Http\Controllers\Api\MarketplaceClient\GiftCardShopController::class, 'checkout'])
        ->middleware('throttle:120,1,gc-checkout')
        ->name('api.marketplace-client.gift-cards.shop.checkout');
    Route::get('/orders/{orderNumber}', [\App\Http\Controllers\Api\MarketplaceClient\GiftCardShopController::class, 'order'])
        ->name('api.marketplace-client.gift-cards.shop.order');
});

// Abonamente de spectacole (cumpărare fără eveniment)
Route::prefix('marketplace-client/passes')->middleware(['throttle:120,1', 'marketplace.auth'])->group(function () {
    Route::get('/', [\App\Http\Controllers\Api\MarketplaceClient\PassController::class, 'index'])
        ->name('api.marketplace-client.passes.index');
    Route::post('/checkout', [\App\Http\Controllers\Api\MarketplaceClient\PassController::class, 'checkout'])
        ->name('api.marketplace-client.passes.checkout');
    Route::get('/orders/{orderNumber}', [\App\Http\Controllers\Api\MarketplaceClient\PassController::class, 'order'])
        ->name('api.marketplace-client.passes.order');
});

// Abonament fără cont: cod + emailul cumpărătorului (site-urile whitelabel)
Route::prefix('marketplace-client/passes/code')->middleware(['throttle:300,1,pass-code', 'marketplace.auth'])->group(function () {
    Route::post('/', [\App\Http\Controllers\Api\MarketplaceClient\PassCodeController::class, 'show'])
        ->name('api.marketplace-client.passes.code');
    Route::post('/event', [\App\Http\Controllers\Api\MarketplaceClient\PassCodeController::class, 'forEvent'])
        ->name('api.marketplace-client.passes.code.event');
    Route::post('/reservations', [\App\Http\Controllers\Api\MarketplaceClient\PassCodeController::class, 'reserveByCode'])
        ->name('api.marketplace-client.passes.code.reserve');
    Route::post('/reservations/{reservationId}/cancel', [\App\Http\Controllers\Api\MarketplaceClient\PassCodeController::class, 'cancelByCode'])
        ->name('api.marketplace-client.passes.code.cancel');
});

// Abonamentele clientului autentificat și rezervările din ele
Route::prefix('marketplace-client/passes/my')->middleware(['throttle:120,1', 'marketplace.auth', 'auth:sanctum'])->group(function () {
    Route::get('/', [\App\Http\Controllers\Api\MarketplaceClient\PassAccountController::class, 'index'])
        ->name('api.marketplace-client.passes.my');
    Route::get('/event/{eventRef}', [\App\Http\Controllers\Api\MarketplaceClient\PassAccountController::class, 'event'])
        ->name('api.marketplace-client.passes.my.event');
    Route::post('/reservations', [\App\Http\Controllers\Api\MarketplaceClient\PassAccountController::class, 'reserve'])
        ->name('api.marketplace-client.passes.my.reserve');
    Route::post('/reservations/{reservationId}/cancel', [\App\Http\Controllers\Api\MarketplaceClient\PassAccountController::class, 'cancel'])
        ->name('api.marketplace-client.passes.my.cancel');
});
