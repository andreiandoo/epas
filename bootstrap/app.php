<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        channels: __DIR__.'/../routes/channels.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Configure rate limiters for seating API
            RateLimiter::for('seating_query', fn () => Limit::perMinute(config('seating.rate_limits.query_per_minute')));
            RateLimiter::for('seating_hold', fn () => Limit::perMinute(config('seating.rate_limits.hold_per_minute')));
            RateLimiter::for('seating_release', fn () => Limit::perMinute(config('seating.rate_limits.release_per_minute')));
            RateLimiter::for('seating_confirm', fn () => Limit::perMinute(config('seating.rate_limits.confirm_per_minute')));

            // Activities module (bilete.online): same group and prefix as
            // routes/api.php; every route in the file is gated by
            // marketplace.microservice:activities-module.
            Route::middleware('api')->prefix('api')->group(base_path('routes/activities.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust all proxies (behind reverse proxy / load balancer)
        // This ensures Laravel detects HTTPS from X-Forwarded-Proto headers
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR |
                     Request::HEADER_X_FORWARDED_HOST |
                     Request::HEADER_X_FORWARDED_PORT |
                     Request::HEADER_X_FORWARDED_PROTO |
                     Request::HEADER_X_FORWARDED_AWS_ELB,
        );

        // Exclude webhook routes from CSRF verification
        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
        ]);

        // Register middleware aliases
        $middleware->alias([
            'seating.session' => \App\Http\Middleware\SeatingSessionMiddleware::class,
            'set.locale' => \App\Http\Middleware\SetLocale::class,
            'tenant.auth' => \App\Http\Middleware\TenantAuthentication::class,
            'api.tenant' => \App\Http\Middleware\AuthenticateTenantApi::class,
            'admin.auth' => \App\Http\Middleware\AuthenticateAdmin::class,
            'webhook.verify' => \App\Http\Middleware\VerifyWebhookSignature::class,
            'api.key' => \App\Http\Middleware\VerifyApiKey::class,
            'tenant.client.cors' => \App\Http\Middleware\TenantClientCors::class,
            'marketplace.auth' => \App\Http\Middleware\MarketplaceClientAuth::class,
            'marketplace.closed' => \App\Http\Middleware\ClosedMarketplaceRoute::class,
            'marketplace.pos-owner' => \App\Http\Middleware\EnsurePosOrderOwner::class,
            'tixello.app.auth' => \App\Http\Middleware\TixelloAppAuth::class,
            'tixello.widget' => \App\Http\Middleware\AuthenticateTixelloWidget::class,
            'vendor.auth' => \App\Http\Middleware\AuthenticateVendor::class,
            'web-template.domain' => \App\Http\Middleware\WebTemplateDomainMapping::class,
            'cashless.active' => \App\Http\Middleware\EnsureCashlessActive::class,
            'venue.owner' => \App\Http\Middleware\EnsureVenueOwner::class,
            'extended.artist' => \App\Http\Middleware\RequireExtendedArtist::class,
            'partner.auth' => \App\Http\Middleware\PartnerApiAuth::class,
            'marketplace.microservice' => \App\Http\Middleware\EnsureMarketplaceMicroservice::class,
        ]);

        // Add global middleware for API routes
        $middleware->api(append: [
            \App\Http\Middleware\AddRateLimitHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Upload calls aimed at a Livewire component without file fields (e.g.
        // Filament's notifications) are crafted requests, not real use. Answer
        // 400 and keep them out of the logs.
        $exceptions->dontReport(\Livewire\Features\SupportFileUploads\MissingFileUploadsTraitException::class);
        $exceptions->render(fn (\Livewire\Features\SupportFileUploads\MissingFileUploadsTraitException $e) => response('', 400));

        // Mirror unhandled exceptions into system_errors so the admin error
        // dashboard sees them alongside Log:: entries. Returning null lets
        // Laravel proceed with its normal report+render pipeline; we just
        // observe.
        $exceptions->report(function (\Throwable $e): ?bool {
            try {
                $app = \Illuminate\Container\Container::getInstance();
                if (!$app || !$app->bound(\App\Logging\SystemErrorRecorder::class)) {
                    return null;
                }

                // Drop scanner / bot traffic targeting Livewire endpoints. The
                // /livewire/update route is browser-only — any non-browser UA
                // hitting it is a probe sending malformed payloads (which surface
                // as TypeErrors during Livewire hydration). Logging these spams
                // the system_errors dashboard with noise we cannot fix in code.
                try {
                    $request = $app->bound('request') ? $app->make('request') : null;
                    if ($request) {
                        $path = '/' . ltrim((string) $request->path(), '/');
                        if (str_starts_with($path, '/livewire/') || str_contains($path, 'livewire/update')) {
                            $ua = (string) $request->userAgent();
                            $botRegex = '/(python-requests|curl|wget|libwww-perl|Go-http-client|Java\/|okhttp|node-fetch|axios|Scrapy|HeadlessChrome|HTTPClient|httpie|Postman)/i';
                            $hasBrowserMarker = $ua !== '' && preg_match('/(Mozilla|AppleWebKit|Chrome|Safari|Firefox|Edge|Opera)/i', $ua);
                            if (preg_match($botRegex, $ua) || !$hasBrowserMarker) {
                                return null;
                            }
                        }
                    }
                } catch (\Throwable $filterFail) {
                    // Filter must never block the recorder — fall through.
                }

                /** @var \App\Logging\SystemErrorRecorder $recorder */
                $recorder = $app->make(\App\Logging\SystemErrorRecorder::class);

                // Map common Throwable classes to Monolog severity levels.
                $level = match (true) {
                    $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                        => $e->getStatusCode() >= 500 ? 400 : 300,
                    $e instanceof \Illuminate\Auth\AuthenticationException,
                    $e instanceof \Illuminate\Auth\Access\AuthorizationException,
                    $e instanceof \Illuminate\Session\TokenMismatchException,
                    $e instanceof \Illuminate\Validation\ValidationException
                        => 300,
                    default => 400,
                };

                $recorder->recordThrowable($e, level: $level, channel: 'exception_handler', source: 'exception');
            } catch (\Throwable $inner) {
                @error_log('[SystemErrors] exception reporter failed: ' . $inner->getMessage());
            }
            return null; // do not stop default reporting
        });
    })->create();
