<?php

namespace App\Providers;

use Filament\Tables\Table;
use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Request;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     */
    protected $policies = [
        \App\Models\User::class => \App\Policies\UserPolicy::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Diacritic-insensitive search; must be set before the first connection.
        \Illuminate\Database\Connection::resolverFor('pgsql', fn ($pdo, $database, $prefix, $config) => new \App\Database\PostgresConnection($pdo, $database, $prefix, $config));

        // Register Consent Service for tracking
        $this->app->singleton(
            \App\Services\Tracking\ConsentServiceInterface::class,
            \App\Services\Tracking\SessionConsentService::class
        );

        // System error recorder — single shared instance used by the log
        // listener, exception reporter, observers and the backfill command.
        $this->app->singleton(\App\Logging\SystemErrorRecorder::class, function ($app) {
            return new \App\Logging\SystemErrorRecorder(
                new \App\Logging\ErrorClassifier(),
                new \App\Logging\RequestContextEnricher(),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \App\Support\Marketplace\OrganizerStatsCache::register();

        $helpers = app_path('Support/helpers.php');
        if (file_exists($helpers)) {
            require_once $helpers;
        }

        // Auth provider that only resolves accounts with status "active" (used
        // by the marketplace_admins provider in config/auth.php).
        \Illuminate\Support\Facades\Auth::provider('eloquent-active', function ($app, array $config) {
            return (new \Illuminate\Auth\EloquentUserProvider($app['hash'], $config['model']))
                ->withQuery(fn ($query) => $query->where('status', 'active'));
        });

        // Team-member logins mint their Sanctum token on the parent organizer
        // (name `team-member-{id}`). Once the member is removed or deactivated
        // the token must stop working; otherwise it keeps authenticating as
        // the organizer itself, with owner access.
        \Laravel\Sanctum\Sanctum::authenticateAccessTokensUsing(function ($token, bool $isValid) {
            $name = (string) ($token->name ?? '');
            if (! $isValid || ! str_starts_with($name, 'team-member-')) {
                return $isValid;
            }

            return \App\Models\MarketplaceOrganizerTeamMember::whereKey((int) substr($name, strlen('team-member-')))
                ->where('marketplace_organizer_id', $token->tokenable_id)
                ->where('status', 'active')
                ->exists();
        });

        // Marketplace admin: the menu entries a marketplace hid (Setări → Meniu) leave its sidebar and answer 403,
        // for that marketplace only.
        \App\Support\Marketplace\MarketplaceMenu::boot();

        // Register support-ticket polymorphic aliases (organizer/customer/
        // staff) without strict mode — using ::morphMap() instead of
        // ::enforceMorphMap() so other polymorphic relations in the app
        // (Spatie ActivityLog subject/causer, MarketplaceNotification, etc.)
        // that store full class names keep working as before. enforceMorphMap
        // turns on requireMorphMap site-wide, which broke every unmapped
        // polymorphic on this deploy.
        //
        // Hardcoded (not config()) on purpose — a stale config:cache that
        // doesn't know about config/support.php's morph_map key would
        // register an empty array and break MorphTo eager-loading of every
        // existing support_tickets row, which is exactly the regression
        // we're guarding against.
        \Illuminate\Database\Eloquent\Relations\Relation::morphMap([
            'organizer' => \App\Models\MarketplaceOrganizer::class,
            'customer' => \App\Models\MarketplaceCustomer::class,
            'staff' => \App\Models\MarketplaceAdmin::class,
            // Live-chat opener/author also resolves artist accounts.
            'artist' => \App\Models\MarketplaceArtistAccount::class,
        ]);

        // Register the marketplace-mail notification channel. Notifications
        // that return ['marketplace-mail'] from via() route through the
        // active marketplace's configured SMTP transport instead of the
        // global Laravel mailer (no localhost leakage).
        \Illuminate\Support\Facades\Notification::extend('marketplace-mail', function ($app) {
            return new \App\Notifications\Channels\MarketplaceMailChannel();
        });

        // Ensure all upload directories exist on the public disk
        $this->ensureUploadDirectories();

        // Shared resolver: returns the ApiKey behind this request, or null.
        // The default `api` group runs BEFORE our `api.key` middleware in
        // the pipeline, so the attribute set by VerifyApiKey isn't there
        // yet when RateLimiter::for('api') fires. To fix the mismatch
        // where `throttle:api` overwrote `throttle:apikey`'s per-key limit
        // with the legacy 60/min ceiling, both closures below now resolve
        // the key directly from the X-API-Key header on first sight and
        // cache the result on the request. Two-hit: first here (indexed
        // hash lookup), second in VerifyApiKey (same cached instance).
        $resolveApiKey = function (Request $request): ?\App\Models\ApiKey {
            $cached = $request->attributes->get('api_key');
            if ($cached instanceof \App\Models\ApiKey) {
                return $cached;
            }
            $header = $request->header('X-API-Key') ?? $request->query('api_key');
            if (!$header) {
                return null;
            }
            $apiKey = \App\Models\ApiKey::findByKey($header);
            if ($apiKey) {
                $request->attributes->set('api_key', $apiKey);
            }
            return $apiKey;
        };

        // Default API rate limiter — now api-key-aware. When the request
        // carries a valid X-API-Key, use that key's effective rate_limit
        // and bucket by key id. Otherwise fall back to the historical
        // 60/min per user/IP behavior so routes that don't use api.key
        // auth (session/sanctum/tenant) are unaffected.
        RateLimiter::for('api', function (Request $request) use ($resolveApiKey) {
            $apiKey = $resolveApiKey($request);
            if ($apiKey && method_exists($apiKey, 'effectiveRateLimit')) {
                $limit = $apiKey->effectiveRateLimit(60) ?? 60;
                return Limit::perMinute((int) $limit)->by('apikey:' . $apiKey->id);
            }
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Per-API-key rate limiter, used by routes that opt in with
        // `throttle:apikey`. Same resolution as the api limiter above so
        // the two agree and header order in the response doesn't matter.
        RateLimiter::for('apikey', function (Request $request) use ($resolveApiKey) {
            $apiKey = $resolveApiKey($request);
            $limit = ($apiKey && method_exists($apiKey, 'effectiveRateLimit'))
                ? ($apiKey->effectiveRateLimit(60) ?? 60)
                : 60;
            $bucket = $apiKey?->id ? ('apikey:' . $apiKey->id) : ('ip:' . $request->ip());
            return Limit::perMinute((int) $limit)->by($bucket);
        });

        // Marketplace client API (sites like viaqui.com, bilete.online, Ambilet). Their pages call core from the
        // site's own server, so every visitor and every crawler shares that server's IP: the old `throttle:120,1`
        // per IP made pages fail (and answer 404) whenever Google crawled a few pages a second. Bucketed by key +
        // IP, so a key used straight from browsers is still limited per visitor.
        RateLimiter::for('marketplace', function (Request $request) {
            $key = (string) ($request->header('X-API-Key') ?? '');
            $limit = (int) config('services.marketplace_api.rate_limit', 1200);
            return Limit::perMinute(max(120, $limit))->by('mp:' . sha1($key) . '|' . $request->ip());
        });

        // Tracking events: a site proxy (ambilet.ro, whitelabel sites) sends every visitor's events from one
        // server IP, so a plain per-IP limit capped the whole site at 300 a minute. Runs after marketplace.auth,
        // so VisitorIp trusts X-Visitor-IP and each visitor gets their own bucket per API key.
        RateLimiter::for('marketplace-tracking', function (Request $request) {
            $client = $request->attributes->get('marketplace_client');
            return Limit::perMinute(300)->by('mpt:' . ($client?->id ?? 'none') . '|' . \App\Support\VisitorIp::from($request));
        });

        // Seating API limiters. They are also declared in bootstrap/app.php, but inside the
        // routing `then:` callback, which Laravel skips when routes are cached (route:cache is
        // part of the deploy) — every /api/public seating endpoint then failed with
        // "Rate limiter [seating_query] is not defined". Declared here they always exist.
        foreach (['query' => 60, 'hold' => 30, 'release' => 30, 'confirm' => 10] as $name => $fallback) {
            RateLimiter::for('seating_' . $name, fn () => Limit::perMinute(
                (int) (config("seating.rate_limits.{$name}_per_minute") ?: $fallback)
            ));
        }

        // Increase table search debounce to 2s across all panels
        Table::configureUsing(function (Table $table): void {
            $table->searchDebounce('2000ms');
        });

        // PostgreSQL: make LIKE case-insensitive and accent-insensitive
        if (config('database.default') === 'pgsql' || (app()->bound('db') && \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql')) {
            \Illuminate\Database\Query\Builder::macro('whereLikeUnaccent', function (string $column, string $value) {
                return $this->whereRaw("unaccent(lower({$column}::text)) LIKE unaccent(lower(?))", ["%{$value}%"]);
            });
        }

        // Register observers
        \App\Models\Tenant::observe(\App\Observers\TenantObserver::class);
        \App\Models\Invoice::observe(\App\Observers\InvoiceObserver::class);
        \App\Models\Artist::observe(\App\Observers\ArtistObserver::class);
        \App\Models\Order::observe(\App\Observers\OrderObserver::class);
        \App\Models\Order::observe(\App\Observers\FacebookCapiOrderObserver::class);

        // Panoul marketplace: etichetele câmpurilor, coloanelor, filtrelor, acțiunilor și tab-urilor
        // trec prin __() (traducere din resources/lang/{locale}.json; cheia = textul din cod).
        $translateInMarketplace = function ($component) {
            if (filament()->getCurrentPanel()?->getId() === 'marketplace') {
                $component->translateLabel();
            }
        };
        foreach ([
            \Filament\Forms\Components\Field::class,
            \Filament\Tables\Columns\Column::class,
            \Filament\Tables\Filters\BaseFilter::class,
            \Filament\Infolists\Components\Entry::class,
            \Filament\Actions\Action::class,
        ] as $translatable) {
            if (class_exists($translatable)) {
                $translatable::configureUsing($translateInMarketplace);
            }
        }

        // Colector de texte netraduse în panoul marketplace (doar cât e pornit din config).
        if (config('marketplace_locales.collect_missing')) {
            app('translator')->handleMissingKeysUsing(function ($key, $replace, $locale) {
                try {
                    if (! is_string($key) || filament()->getCurrentPanel()?->getId() !== 'marketplace') {
                        return $key;
                    }
                    $locale = $locale ?: app()->getLocale();
                    if (! in_array($locale, (array) config('marketplace_locales.enabled', []), true)) {
                        return $key;
                    }
                    static $seen = [];
                    if (isset($seen[$locale . '|' . $key])) {
                        return $key;
                    }
                    // Etichete deja traduse, trecute a doua oară prin __(), nu sunt texte lipsă.
                    static $translated = [];
                    if (! isset($translated[$locale])) {
                        $file = lang_path($locale . '.json');
                        $data = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
                        $translated[$locale] = array_flip(array_filter(array_values($data), 'is_string'));
                    }
                    if (isset($translated[$locale][$key])) {
                        return $key;
                    }
                    $seen[$locale . '|' . $key] = true;
                    if (\Illuminate\Support\Facades\Cache::add('i18n-missing:' . $locale . ':' . md5($key), 1, 86400)) {
                        @file_put_contents(
                            storage_path('logs/i18n-missing-' . $locale . '.log'),
                            json_encode($key, JSON_UNESCAPED_UNICODE) . PHP_EOL,
                            FILE_APPEND | LOCK_EX
                        );
                    }
                } catch (\Throwable) {
                }

                return $key;
            });
        }

        // Tab-urile: Filament face cheia (?tab=documente) din etichetă. Păstrăm cheia din textul
        // original, ca linkurile directe spre tab-uri să meargă în orice limbă, și traducem doar eticheta.
        \Filament\Schemas\Components\Tabs\Tab::configureUsing(function (\Filament\Schemas\Components\Tabs\Tab $tab) {
            if (filament()->getCurrentPanel()?->getId() !== 'marketplace') {
                return;
            }
            $raw = $tab->getLabel();
            if (is_string($raw) && $raw !== '') {
                $slug = \Illuminate\Support\Str::slug(\Illuminate\Support\Str::transliterate($raw, strict: true));
                $tab->key(function (\Filament\Schemas\Components\Tabs\Tab $component) use ($slug): string {
                    $statePath = $component->getStatePath();

                    return $slug . '::' . (filled($statePath) ? "{$statePath}::tab" : 'tab');
                }, isInheritable: false);
            }
            $tab->translateLabel();
        });

        // Bara de atenție a operatorilor: semnal Reverb când se schimbă ce afișează.
        foreach ([
            \App\Models\SupportTicket::class,
            \App\Models\MarketplaceTodo::class,
            \App\Models\MarketplaceArtistAccount::class,
            \App\Models\Event::class,
            \App\Models\Chat\ChatConversation::class,
            \App\Models\Chat\ChatMessage::class,
            \App\Models\MarketplaceNotification::class,
            \App\Models\ServiceOrder::class,
        ] as $cockpitModel) {
            $cockpitModel::observe(\App\Observers\OperatorCockpitObserver::class);
        }
        \App\Models\Chat\ChatConversation::observe(\App\Observers\ChatJournalObserver::class);
        \App\Models\ServiceOrder::observe(\App\Observers\ServiceOrderJournalObserver::class);
        /* Cadourile din aplicatie: intentiile scrise la checkout devin
           transferuri abia cand comanda e platita. Vezi GiftPurchaseService. */
        \App\Models\Order::observe(\App\Observers\GiftIntentOrderObserver::class);
        \App\Models\Order::observe(\App\Observers\ServerSidePurchaseOrderObserver::class);
        \App\Models\Order::observe(\App\Observers\ActivityBookingOrderObserver::class);
        \App\Models\Order::observe(\App\Observers\PassOrderObserver::class);
        \App\Models\Order::observe(\App\Observers\GiftCardOrderObserver::class);
        \App\Models\Order::observe(\App\Observers\GiftCardRedemptionObserver::class);
        // Credits the short an order came from, and takes it back on refund
        // (docs/plans/shorts.md B1). Hooked here rather than on an event because
        // orders reach "paid" through several paths and only the model sees all.
        \App\Models\Order::observe(\App\Observers\ShortAttributionOrderObserver::class);
        // Marketplace loyalty points follow the order (paid, never paid, refunded). Inert unless a marketplace switched
        // automatic rewards on (see MarketplaceLoyaltyService).
        \App\Models\Order::observe(\App\Observers\LoyaltyOrderObserver::class);
        // Pays an attendee when their UGC short is approved, and makes sure every
        // short with a poster gets an LQIP. On the model rather than on the panel
        // action, because a short reaches "published" through four different
        // paths and a reward wired to one of them does not exist on the others.
        \App\Models\Short::observe(\App\Observers\ShortObserver::class);

        /* Posterul unui short generat urmeaza imaginea sursei.
           Maturatoarea nocturna nu poate face asta: ea sare peste proprietarii
           care au deja un short, deci o imagine schimbata nu s-ar propaga
           niciodata. Vezi ShortSourceImageObserver. */
        \App\Models\Event::observe(\App\Observers\ShortSourceImageObserver::class);

        /* EventAlerts cache invalidation — flush the cached alert set
           for an event whenever state that could resolve/re-introduce an
           alert changes. Uses inline closures to avoid modifying five
           different model boot() methods just for this concern. The
           EventGeneratedDocument model handles its own invalidation in
           its booted() method because it was already being touched. */
        $flushByEventId = function ($model) {
            if ($eventId = $model->event_id ?? null) {
                \App\Services\EventAlertsService::flushCache((int) $eventId);
            }
        };
        \App\Models\MarketplacePayout::created($flushByEventId);
        \App\Models\MarketplacePayout::deleted($flushByEventId);
        \App\Models\OrganizerDocument::created($flushByEventId);
        \App\Models\OrganizerDocument::deleted($flushByEventId);
        \App\Models\TicketType::created($flushByEventId);
        \App\Models\TicketType::updated($flushByEventId);
        \App\Models\TicketType::deleted($flushByEventId);

        /* A change to what the cerere de vizare declares (price, stock,
           series, discount) may make the organizer's cerere outdated —
           checked a few minutes later, off the request. Sales only touch
           quota_sold and never trigger it. */
        $checkFiscalDocs = function ($tt) {
            if ($tt->wasRecentlyCreated || ! $tt->exists || $tt->wasChanged(\App\Services\Marketplace\OrganizerFiscalDocuments::DECLARED_TICKET_FIELDS)) {
                \App\Jobs\CheckEventFiscalDocumentsJob::schedule($tt->event_id ? (int) $tt->event_id : null);
            }
        };
        \App\Models\TicketType::saved($checkFiscalDocs);
        \App\Models\TicketType::deleted($checkFiscalDocs);
        \App\Models\Invoice::created(function ($inv) {
            if ($inv->marketplace_payout_id) {
                $eventId = \App\Models\MarketplacePayout::whereKey($inv->marketplace_payout_id)->value('event_id');
                if ($eventId) {
                    \App\Services\EventAlertsService::flushCache((int) $eventId);
                }
            }
        });
        \App\Models\Event::updated(function ($event) {
            // Only publish-state changes affect the cerere_avizare alert;
            // any other Event update (title, description, etc.) is
            // irrelevant to alert state.
            if ($event->wasChanged(['is_published', 'is_cancelled', 'event_date', 'range_end_date'])) {
                \App\Services\EventAlertsService::flushCache((int) $event->id);
            }
        });
        \App\Models\Artist::observe(\App\Observers\ShortSourceImageObserver::class);
        \App\Models\Venue::observe(\App\Observers\ShortSourceImageObserver::class);
        // PERF P2/8 — invalidate event_stats:v1:{event_id} cache on ticket
        // status / check-in changes so dashboards see fresh numbers within
        // 60s window (without waiting for the TTL to expire on its own).
        \App\Models\Ticket::observe(\App\Observers\TicketObserver::class);
        \App\Models\Event::observe(\App\Observers\EventObserver::class);
        \App\Models\Event::observe(\App\Observers\MarketplaceEventObserver::class);
        // Organizer's own site (e.g. qfeel.ro) gets told when its events change
        \App\Models\Event::observe(\App\Observers\WhitelabelSiteSyncObserver::class);
        \App\Models\Performance::observe(\App\Observers\WhitelabelSiteSyncObserver::class);
        // ...și când se schimbă abonamentele lui (catalog, stoc, abonamente vândute)
        \App\Models\MarketplacePassProduct::observe(\App\Observers\WhitelabelPassSyncObserver::class);
        \App\Models\MarketplacePassVariant::observe(\App\Observers\WhitelabelPassSyncObserver::class);
        \App\Models\MarketplacePass::observe(\App\Observers\WhitelabelPassSyncObserver::class);
        \App\Models\MarketplaceCustomer::observe(\App\Observers\MarketplaceCustomerObserver::class);
        \App\Models\MarketplaceOrganizer::observe(\App\Observers\MarketplaceOrganizerObserver::class);
        \App\Models\MediaLibrary::observe(\App\Observers\MediaLibraryObserver::class);
        \App\Models\MarketplacePayout::observe(\App\Observers\MarketplacePayoutObserver::class);
        \App\Models\Venue::observe(\App\Observers\VenueObserver::class);

        // Seating layout / section saves bust the marketplace front-end's
        // page-cache + api_cached event_preload entries via cross-host
        // webhook (see App\Services\Cache\AmbiletCacheBuster). No-op when
        // services.ambilet.cache_bust_url is unconfigured.
        \App\Models\Seating\SeatingLayout::observe(\App\Observers\SeatingLayoutBustObserver::class);
        \App\Models\Seating\SeatingSection::observe(\App\Observers\SeatingSectionBustObserver::class);
        \App\Models\MarketplaceHeroBanner::observe(\App\Observers\HeroBannerBustObserver::class);

        // Keep event_seats labels in sync when the underlying layout
        // (section.name / row.label / seat.label) is renamed in the
        // designer. Without these the snapshot taken at event creation
        // drifts silently — see resyncLabelsFromLayout() backfill helper.
        \App\Models\Seating\SeatingSection::observe(\App\Observers\Seating\SeatingSectionObserver::class);
        \App\Models\Seating\SeatingRow::observe(\App\Observers\Seating\SeatingRowObserver::class);
        \App\Models\Seating\SeatingSeat::observe(\App\Observers\Seating\SeatingSeatObserver::class);
        \App\Models\FestivalEdition::observe(\App\Observers\FestivalEditionObserver::class);
        \App\Models\Coupon\CouponCode::observe(\App\Observers\CouponCodeObserver::class);

        // Activities module — keep activity.cheapest_price_cents in sync after every
        // variant write. The scheduled command (activities:refresh-intent-aggregates,
        // hourly) is a belt-and-braces fallback for the case where this observer
        // misses a save (e.g. raw DB::update from a future bulk import).
        \App\Models\ActivityVariant::observe(\App\Observers\ActivityVariantObserver::class);

        // Activity-level observer — auto-syncs Conexiuni siblings for activities
        // sharing the same organizer (Conexiuni tab on the admin form). Only
        // fires on create + on organizer change; manual links survive.
        \App\Models\Activity::observe(\App\Observers\ActivityObserver::class);

        // Phase B series allocations — keep event_ticket_type_promo_series
        // in sync when promos are created/updated/deleted.
        \App\Models\MarketplaceOrganizerPromoCode::observe(
            \App\Observers\MarketplaceOrganizerPromoCodeObserver::class
        );

        // System-error mirroring observers: capture business-domain failures
        // (email send failure, queue job failure, payment status flips) into
        // the system_errors dashboard alongside Log:: entries.
        \App\Models\MarketplaceEmailLog::observe(\App\Observers\MarketplaceEmailLogObserver::class);
        if (class_exists(\App\Models\EmailLog::class)) {
            \App\Models\EmailLog::observe(\App\Observers\EmailLogObserver::class);
        }

        // Mirror application logs into system_errors. Keeps existing file
        // logging untouched; this is a parallel sink for the admin error
        // dashboard. Filtered by level (warning+) and channel allowlist.
        $this->bootSystemErrorsLogListener();

        // Mirror failed queue jobs into system_errors as a single source of truth.
        $this->bootSystemErrorsQueueListener();

        // Register microservices event listeners
        \Illuminate\Support\Facades\Event::listen(
            \App\Events\OrderConfirmed::class,
            \App\Listeners\SendOrderConfirmationListener::class,
        );

        \Illuminate\Support\Facades\Event::listen(
            \App\Events\PaymentCaptured::class,
            [
                \App\Listeners\SubmitEFacturaListener::class,
                \App\Listeners\IssueInvoiceListener::class,
            ]
        );
    }

    /**
     * Ensure all required upload directories exist on the public disk.
     * Uses a stamp file so directory checks only run once per deploy.
     */
    protected function ensureUploadDirectories(): void
    {
        $stampFile = storage_path('app/.upload-dirs-created');
        if (file_exists($stampFile)) {
            return;
        }

        $publicDisk = storage_path('app/public');

        $directories = [
            'artists',
            'artists/logos',
            'artists/portraits',
            'avatars',
            'badges',
            'blog-images',
            'blog-og-images',
            'cities',
            'cities/covers',
            'contracts',
            'counties',
            'downloads',
            'event-categories',
            'events/featured',
            'events/featured/homepage',
            'events/hero',
            'events/posters',
            'gift-card-designs',
            'hero-banners',
            'imports',
            'organizer-documents',
            'seating/backgrounds',
            'seating/zones',
            'shop/categories',
            'shop-products',
            'shop-products/gallery',
            'shop-variants',
            'temp-imports',
            'tenant-branding',
            'venues',
            'venues/gallery',
            'venues/videos',
        ];

        foreach ($directories as $dir) {
            $path = $publicDisk . '/' . $dir;
            if (!is_dir($path)) {
                @mkdir($path, 0755, true);
            }
        }

        // Write stamp so we skip on subsequent requests
        @file_put_contents($stampFile, date('Y-m-d H:i:s'));
    }

    /**
     * Subscribe to Laravel's MessageLogged event and mirror anything at
     * the configured capture level (default WARNING) into system_errors.
     *
     * The recorder swallows all errors internally so a logging-row failure
     * never disrupts the original log call.
     */
    protected function bootSystemErrorsLogListener(): void
    {
        $allowedChannels = (array) config('system_errors.channels', []);
        $minLevel = (int) config('system_errors.capture_level', 300);

        \Illuminate\Support\Facades\Log::listen(function (\Illuminate\Log\Events\MessageLogged $event) use ($allowedChannels, $minLevel) {
            // Channel allow-list (empty list = capture all)
            if (!empty($allowedChannels) && !in_array($event->level, [], true)) {
                $channelName = property_exists($event, 'channel') ? $event->channel : null;
                if ($channelName && !in_array($channelName, $allowedChannels, true)) {
                    return;
                }
            }

            // Translate textual level to Monolog numeric level
            $numericLevel = match (strtolower((string) $event->level)) {
                'emergency' => 600,
                'alert' => 550,
                'critical' => 500,
                'error' => 400,
                'warning' => 300,
                'notice' => 250,
                'info' => 200,
                'debug' => 100,
                default => 0,
            };
            if ($numericLevel < $minLevel) {
                return;
            }

            $context = is_array($event->context) ? $event->context : [];
            $exception = $context['exception'] ?? null;
            unset($context['exception']);

            $trace = $exception instanceof \Throwable ? $exception->getTraceAsString() : self::callerTrace();

            // Reverb's websocket lib (ratchet/rfc6455) sends the version header as an
            // int on 426 replies; harmless vendor deprecation we can't fix here.
            if (!$exception && str_contains((string) $event->message, 'guzzlehttp/psr7')
                && $trace && str_contains(str_replace('\\', '/', $trace), 'ratchet/rfc6455')) {
                return;
            }

            /** @var \App\Logging\SystemErrorRecorder $recorder */
            $recorder = app(\App\Logging\SystemErrorRecorder::class);
            $recorder->record([
                'level' => $numericLevel,
                'level_name' => \App\Logging\SystemErrorRecorder::levelName($numericLevel),
                'channel' => $event->channel ?? null,
                'source' => 'log',
                'message' => (string) $event->message,
                'context' => $context,
                'exception_class' => $exception instanceof \Throwable ? $exception::class : null,
                'exception_file' => $exception instanceof \Throwable ? $exception->getFile() : null,
                'exception_line' => $exception instanceof \Throwable ? $exception->getLine() : null,
                'stack_trace' => $trace,
            ]);
        });
    }

    /**
     * Trace for log records without an exception (deprecations, plain
     * warnings), so we can see who triggered them. Logger frames are skipped.
     */
    protected static function callerTrace(): ?string
    {
        try {
            $frames = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 80);
            $skip = ['/Illuminate/Log/', '/Illuminate/Events/', '/monolog/', 'AppServiceProvider.php'];
            $lines = [];
            $i = 0;
            foreach ($frames as $f) {
                $file = $f['file'] ?? '';
                if ($file !== '' && \Illuminate\Support\Str::contains(str_replace('\\', '/', $file), $skip)) {
                    continue;
                }
                $call = ($f['class'] ?? '') . ($f['type'] ?? '') . ($f['function'] ?? '');
                $lines[] = '#' . $i++ . ' ' . ($file !== '' ? $file . '(' . ($f['line'] ?? '?') . ')' : '[internal]') . ': ' . $call . '()';
                if ($i >= 50) {
                    break;
                }
            }

            return $lines ? implode("\n", $lines) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Capture queue-job failures separately. Laravel writes failed_jobs
     * rows on its own; we mirror them so the dashboard treats them the
     * same as everything else.
     */
    protected function bootSystemErrorsQueueListener(): void
    {
        \Illuminate\Support\Facades\Queue::failing(function (\Illuminate\Queue\Events\JobFailed $event) {
            try {
                /** @var \App\Logging\SystemErrorRecorder $recorder */
                $recorder = app(\App\Logging\SystemErrorRecorder::class);
                $recorder->recordThrowable(
                    $event->exception,
                    level: 400,
                    channel: 'queue',
                    source: 'failed_job',
                    context: [
                        'job_id' => $event->job->getJobId(),
                        'job_name' => $event->job->resolveName(),
                        'connection' => $event->connectionName,
                        'queue' => $event->job->getQueue(),
                        'attempts' => $event->job->attempts(),
                    ],
                );
            } catch (\Throwable $e) {
                @error_log('[SystemErrors] queue listener failed: ' . $e->getMessage());
            }
        });
    }
}
