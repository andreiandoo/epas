<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    // Requests per minute per marketplace API key + IP (limiter `marketplace`, AppServiceProvider).
    'marketplace_api' => [
        'rate_limit' => (int) env('MARKETPLACE_API_RATE_LIMIT', 1200),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'youtube' => [
        'api_key' => env('YOUTUBE_API_KEY'),
    ],

    'spotify' => [
        'client_id' => env('SPOTIFY_CLIENT_ID'),
        'client_secret' => env('SPOTIFY_CLIENT_SECRET'),
    ],

    'google_maps' => [
        'api_key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    'google_places' => [
        'api_key' => env('GOOGLE_PLACES_API_KEY'),
    ],

    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'phone_number' => env('TWILIO_PHONE_NUMBER'),
    ],

    'openweather' => [
        'api_key' => env('OPENWEATHER_API_KEY'),
    ],

    'facebook' => [
        'app_id' => env('FACEBOOK_APP_ID'),
        'app_secret' => env('FACEBOOK_APP_SECRET'),
    ],

    'google_analytics' => [
        'property_id' => env('GOOGLE_ANALYTICS_PROPERTY_ID'),
    ],

    'brevo' => [
        'api_key' => env('BREVO_API_KEY'),
        // Shared secret for the inbound event webhook (/api/webhooks/brevo).
        // When set, the request must present ?token=... (or X-Webhook-Token
        // header) matching this value. Leave empty to accept unauthenticated
        // calls (not recommended).
        'webhook_secret' => env('BREVO_WEBHOOK_SECRET'),
    ],

    'esignature' => [
        'provider' => env('ESIGNATURE_PROVIDER', 'opensign'), // opensign, signrequest, boldsign
        'api_key' => env('ESIGNATURE_API_KEY'),
        'api_url' => env('ESIGNATURE_API_URL', 'https://api.opensignlabs.com/v1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tenant Client Configuration
    |--------------------------------------------------------------------------
    |
    | API URL for tenant client packages. This MUST be set to the core
    | platform URL (e.g., https://core.tixello.com) so that tenant websites
    | can make API calls back to the platform.
    |
    | Falls back to APP_URL if not set.
    |
    */
    'tenant_client' => [
        'api_url' => env('TENANT_CLIENT_API_URL', env('APP_URL', 'http://localhost')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloudflare DNS Management
    |--------------------------------------------------------------------------
    |
    | Configuration for Cloudflare DNS API to manage tenant subdomains.
    | Used for tenants who choose "I don't have a website" option
    | to get a subdomain on your managed base domain.
    |
    */
    'cloudflare' => [
        'api_token' => env('CLOUDFLARE_API_TOKEN'),
        'zone_id' => env('CLOUDFLARE_ZONE_ID'),
        'base_domain' => env('CLOUDFLARE_BASE_DOMAIN', 'tics.ro'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Ambilet Front-end Cache Buster
    |--------------------------------------------------------------------------
    |
    | When unset, AmbiletCacheBuster is a no-op. When set, seating-layout
    | observers POST { token, slugs[] } to cache_bust_url so the front-end
    | can drop page-cache + api_cached entries for the affected events.
    |
    */
    'ambilet' => [
        'cache_bust_url' => env('AMBILET_CACHE_BUST_URL'),
        'cache_bust_token' => env('AMBILET_CACHE_BUST_TOKEN'),
    ],

    // Live sales screen of the marketplaces (/live/ on the site). Off while empty.
    'live_dashboard' => [
        'token' => env('LIVE_DASHBOARD_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mapbox — Tour Optimizer routing
    |--------------------------------------------------------------------------
    |
    | Folosit de RoadRoutingService pentru distanță reală pe rute auto.
    | Free tier: 100k requests/lună. Public token (pk.) e suficient.
    | Endpoint: https://api.mapbox.com/directions/v5/mapbox/driving/...
    |
    */
    'mapbox' => [
        'token' => env('MAPBOX_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Stripe — marketplace customer payment methods (bilete.online)
    |--------------------------------------------------------------------------
    |
    | Global fallback used by MarketplaceStripeService when a marketplace_client
    | doesn't have its own Stripe credentials in settings.stripe.{secret_key,
    | publishable_key}. Used to issue SetupIntents so customers can save cards
    | for re-use at checkout; one-off charges still flow through the existing
    | per-tenant TenantPaymentConfig path.
    |
    */
    'stripe' => [
        'secret'         => env('STRIPE_SECRET'),
        'publishable'    => env('STRIPE_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Managed video pipeline (Shorts)
    |--------------------------------------------------------------------------
    |
    | Native shorts are uploaded straight to a managed provider which transcodes
    | to HLS and serves playback from its own CDN — no ffmpeg and no video egress
    | on this server. Bunny Stream is the chosen provider (docs/plans/shorts.md §C).
    |
    | Without credentials the container falls back to a no-op provider, so dev and
    | CI keep booting; external (embed) shorts are unaffected either way.
    |
    */
    'video' => [
        'driver' => env('VIDEO_DRIVER', 'bunny'),
        // TTL (seconds) for the signed playback/poster URLs handed to the app.
        'signed_url_ttl' => (int) env('VIDEO_SIGNED_URL_TTL', 3600),
    ],

    /*
    | Meta oEmbed Read — Instagram Reels + Facebook video ingestion.
    |
    | TODO(owner): needs a Meta app with the oEmbed Read product approved; the
    | value here is that app's access token. Until it is set, IG/FB links are
    | reported as unsupported rather than half-ingested. Meta's policy on this
    | product has changed repeatedly — confirm availability before app review.
    */
    'meta' => [
        'oembed_token' => env('META_OEMBED_TOKEN'),
    ],

    /*
    | Managed video rendering — turns an event's images into a vertical clip (B3).
    |
    | Without credentials the container binds a null renderer and auto-generation
    | falls back to the "poster short" path: a still-image short the feed plays as
    | a card. That fills the feed today; a real renderer changes nothing else.
    */
    'render' => [
        'driver' => env('RENDER_DRIVER', 'shotstack'),
        'api_key' => env('SHOTSTACK_API_KEY'),
        'environment' => env('SHOTSTACK_ENV', 'stage'),
        'webhook_secret' => env('RENDER_WEBHOOK_SECRET'),
    ],

    /*
    | Automatic captions (B6). Without a driver, GenerateCaptionsJob asks the
    | video provider for captions it may already have and otherwise does nothing.
    */
    'captions' => [
        'driver' => env('CAPTIONS_DRIVER'),
        'api_key' => env('CAPTIONS_API_KEY'),
    ],

    'bunny' => [
        'stream_library_id'     => env('BUNNY_STREAM_LIBRARY_ID'),
        'stream_api_key'        => env('BUNNY_STREAM_API_KEY'),
        'stream_pull_zone'      => env('BUNNY_STREAM_PULL_ZONE'),      // vz-xxxxxxxx-xxx.b-cdn.net
        'stream_token_key'      => env('BUNNY_STREAM_TOKEN_KEY'),      // pull zone token auth key
        'stream_webhook_secret' => env('BUNNY_STREAM_WEBHOOK_SECRET'),
    ],

    // tics.ro (app.tics.ro): pe ce alte platforme se vând evenimentele noastre. Endpoint intern
    // cu cheie (INTERNAL_API_KEY în tics). platforms = marketplace_client_id:slug-platformă-în-tics.
    'tics' => [
        'base_url' => env('TICS_API_URL', 'https://app.tics.ro/api/v1'),
        'key' => env('TICS_INTERNAL_API_KEY'),
        'timeout' => (int) env('TICS_API_TIMEOUT', 8),
        'platforms' => collect(explode(',', (string) env('TICS_LISTINGS_PLATFORMS', '1:ambilet')))
            ->map(fn ($pair) => array_map('trim', explode(':', $pair, 2)))
            ->filter(fn ($pair) => count($pair) === 2 && ctype_digit($pair[0]) && $pair[1] !== '')
            ->mapWithKeys(fn ($pair) => [(int) $pair[0] => $pair[1]])
            ->all(),
    ],

    // Marketplace sites whose home page services:check-status fetches every 5 minutes (public status pages).
    'status_sites' => array_filter(array_map('trim', explode(',', (string) env('STATUS_SITES', 'bilete.online')))),

    // POS routes of the marketplace API (create order, send tickets, complete, claim link, sales breakdown):
    // the organizer token must own the order/event. Off = log only, on = refuse (audit SEC-001).
    'marketplace_pos' => [
        'enforce_owner' => (bool) env('MARKETPLACE_POS_ENFORCE_OWNER', false),
    ],

    // Motion layer of the marketplace panel; per-marketplace mode lives in Setări → Meniu panou.
    'marketplace_motion' => [
        'enabled' => (bool) env('MARKETPLACE_MOTION', true),
    ],

    // Circuitul Sanius: organizatorii la care apare cardul din dashboard (implicit Sf. Ana).
    'sanius' => [
        'organizer_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('SANIUS_ORGANIZER_IDS', '538'))))),
    ],

    // Artee: merch cu versuri pentru artiști (produse la evenimente, citite prin API)
    'artee' => [
        'url' => env('ARTEE_API_URL'),                 // ex. https://x-x.ro
        'token' => env('ARTEE_API_TOKEN'),             // din Artee → Admin → Clienți API
        'webhook_secret' => env('ARTEE_WEBHOOK_SECRET'),
        'source' => env('ARTEE_SOURCE', 'ambilet'),    // cum identifică Artee evenimentele noastre
        'cache_minutes' => (int) env('ARTEE_CACHE_MINUTES', 10),
    ],

];
