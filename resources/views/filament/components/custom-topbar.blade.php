@php
    // Using inline SVG flags for consistent rendering across all browsers/systems
    $localeFlags = [
        'en' => '<svg class="w-5 h-5 rounded-sm shadow-sm" viewBox="0 0 60 30" xmlns="http://www.w3.org/2000/svg"><clipPath id="s"><path d="M0,0 v30 h60 v-30 z"/></clipPath><clipPath id="t"><path d="M30,15 h30 v15 z v15 h-30 z h-30 v-15 z v-15 h30 z"/></clipPath><g clip-path="url(#s)"><path d="M0,0 v30 h60 v-30 z" fill="#012169"/><path d="M0,0 L60,30 M60,0 L0,30" stroke="#fff" stroke-width="6"/><path d="M0,0 L60,30 M60,0 L0,30" clip-path="url(#t)" stroke="#C8102E" stroke-width="4"/><path d="M30,0 v30 M0,15 h60" stroke="#fff" stroke-width="10"/><path d="M30,0 v30 M0,15 h60" stroke="#C8102E" stroke-width="6"/></g></svg>',
        'ro' => '<svg class="w-5 h-5 rounded-sm shadow-sm" viewBox="0 0 3 2" xmlns="http://www.w3.org/2000/svg"><rect width="1" height="2" x="0" fill="#002B7F"/><rect width="1" height="2" x="1" fill="#FCD116"/><rect width="1" height="2" x="2" fill="#CE1126"/></svg>',
        'de' => '<svg class="w-5 h-5 rounded-sm shadow-sm" viewBox="0 0 5 3" xmlns="http://www.w3.org/2000/svg"><rect width="5" height="3" y="0" fill="#000"/><rect width="5" height="2" y="1" fill="#D00"/><rect width="5" height="1" y="2" fill="#FFCE00"/></svg>',
        'fr' => '<svg class="w-5 h-5 rounded-sm shadow-sm" viewBox="0 0 3 2" xmlns="http://www.w3.org/2000/svg"><rect width="1" height="2" fill="#002395"/><rect width="1" height="2" x="1" fill="#FFF"/><rect width="1" height="2" x="2" fill="#ED2939"/></svg>',
        'es' => '<svg class="w-5 h-5 rounded-sm shadow-sm" viewBox="0 0 3 2" xmlns="http://www.w3.org/2000/svg"><rect width="3" height="2" fill="#AA151B"/><rect width="3" height="1" y="0.5" fill="#F1BF00"/></svg>',
        'hu' => '<svg class="w-5 h-5 rounded-sm shadow-sm" viewBox="0 0 3 2" xmlns="http://www.w3.org/2000/svg"><rect width="3" height="2" y="0" fill="#CD2A3E"/><rect width="3" height="1.3333" y="0.6667" fill="#FFF"/><rect width="3" height="0.6667" y="1.3333" fill="#436F4D"/></svg>'
    ];
    $localeNames = [
        'en' => 'English',
        'ro' => 'Română',
        'de' => 'Deutsch',
        'fr' => 'Français',
        'es' => 'Español',
        'hu' => 'Magyar'
    ];
    $currentLocale = app()->getLocale();

    // Detect which panel we're in
    $isAdminPanel = request()->is('admin*');
    $isMarketplacePanel = request()->is('marketplace*');
    $isTenantPanel = request()->is('tenant*');

    // Set panel type for data attribute
    $panelType = $isAdminPanel ? 'admin' : ($isMarketplacePanel ? 'marketplace' : 'tenant');

    // Panoul marketplace arată doar limbile activate (config/marketplace_locales.php).
    if ($isMarketplacePanel) {
        $localeNames = array_intersect_key($localeNames, array_flip((array) config('marketplace_locales.enabled', ['ro', 'en'])));
    }

    // Set search placeholder based on panel
    if ($isAdminPanel) {
        $searchPlaceholder = 'Search pages, events, venues, tenants...';
    } elseif ($isMarketplacePanel) {
        $searchPlaceholder = 'Search events, organizers, orders, customers...';
    } else {
        $searchPlaceholder = __('Search pages, events, orders, tickets...');
    }

    // Get tenant slug for search API (tenant panel only)
    $tenantSlug = null;
    if ($isTenantPanel && auth()->check() && auth()->user()->tenant) {
        $tenantSlug = auth()->user()->tenant->slug;
    }

    // Get marketplace client ID for search API (marketplace panel only)
    $marketplaceClientId = null;
    if ($isMarketplacePanel) {
        // Use Filament's auth in panel context, fall back to guard
        $mpUser = filament()->auth()->user() ?? auth('marketplace_admin')->user();
        if ($mpUser && isset($mpUser->marketplace_client_id)) {
            $marketplaceClientId = $mpUser->marketplace_client_id;
        }
    }

    // Check if current user is super-admin from core (for marketplace switcher)
    $isSuperAdminInMarketplace = $isMarketplacePanel && session('marketplace_is_super_admin');
    $marketplaceClients = [];
    $currentMarketplaceClient = null;
    if ($isSuperAdminInMarketplace) {
        $marketplaceClients = \App\Models\MarketplaceClient::where('status', 'active')->orderBy('name')->get();
        $currentMarketplaceClient = \App\Models\MarketplaceClient::find(session('super_admin_marketplace_client_id'));
    } elseif ($isMarketplacePanel && $marketplaceClientId) {
        // Get marketplace client for regular marketplace admins
        $currentMarketplaceClient = \App\Models\MarketplaceClient::find($marketplaceClientId);
    }

    // Determine Public Site URL based on panel
    $publicSiteUrl = url('/' . $currentLocale);
    if ($isMarketplacePanel && $currentMarketplaceClient?->domain) {
        $domain = $currentMarketplaceClient->domain;
        // Ensure it has https:// prefix
        if (!str_starts_with($domain, 'http://') && !str_starts_with($domain, 'https://')) {
            $domain = 'https://' . $domain;
        }
        $publicSiteUrl = $domain;
    } elseif ($isTenantPanel && auth()->check() && auth()->user()->tenant) {
        $tenant = auth()->user()->tenant;
        $tenantDomain = optional($tenant->domains()->where('is_active', true)->orderByDesc('is_primary')->first())->domain
            ?? $tenant->domain;
        if ($tenantDomain) {
            if (!str_starts_with($tenantDomain, 'http://') && !str_starts_with($tenantDomain, 'https://')) {
                $tenantDomain = 'https://' . $tenantDomain;
            }
            $publicSiteUrl = $tenantDomain;
        }
    }
@endphp
@if(session()->has('demo_tenant_id'))
<div class="sticky top-0 z-30 flex items-center justify-between px-4 py-2 text-sm font-medium text-amber-800 bg-amber-100 border-b border-amber-300 dark:bg-amber-900/40 dark:text-amber-200 dark:border-amber-700">
    <div class="flex items-center gap-2">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path></svg>
        <span>{{ __('DEMO MODE — Viewing demo data for') }} <strong>{{ session('demo_parent_tenant_name', 'Tenant') }}</strong></span>
    </div>
    <a href="{{ route('tenant.demo.exit') }}" class="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold text-white transition rounded-md bg-amber-600 hover:bg-amber-700">
        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
        {{ __('Exit Demo') }}
    </a>
</div>
@endif
{{-- wire:ignore: inside a page (tenant panel) a Livewire update would re-render it from /livewire/update, without the panel's data. --}}
<div wire:ignore class="sticky top-0 z-20 px-4 py-3 mb-4 bg-white border-b border-gray-200 fi-custom-topbar dark:bg-gray-900 dark:border-gray-700">
    <div class="flex items-center justify-between max-w-full gap-4 ep-topbar-row" @if($panelType === 'marketplace') x-data="{ searchOpen: false }" @endif>
        {{-- Sidebar toggle. Mobile: open the drawer. Desktop: collapse/expand the
             sidebar to an icon-only rail. Filament's native isOpenDesktop state is
             inert in this build, so we drive a custom `ep-rail-collapsed` class on
             <html> (persisted, CSS below). --}}
        @php
            $epFrameBrand = $panelType === 'marketplace' && \App\Services\OperatorCockpit\AttentionService::isEnabledFor($currentMarketplaceClient);
            $epFrameLogo = null;
            if ($epFrameBrand) {
                // Logo-ul din branding-ul marketplace-ului, altfel cel din public/images/marketplaces/{nume}-logo.*
                $brandingLogo = data_get($currentMarketplaceClient?->settings, 'branding.logo_dark') ?: data_get($currentMarketplaceClient?->settings, 'branding.logo_url');
                if (is_array($brandingLogo)) { $brandingLogo = reset($brandingLogo) ?: null; }
                if ($brandingLogo) {
                    $epFrameLogo = str_starts_with($brandingLogo, 'http') ? $brandingLogo : \Illuminate\Support\Facades\Storage::disk('public')->url($brandingLogo);
                } else {
                    // Candidați: numele (AmBilet.ro → ambilet-ro, ambiletro) și domeniul (ambilet.ro → ambilet).
                    $name = (string) $currentMarketplaceClient?->name;
                    $host = (string) parse_url(str_contains((string) $currentMarketplaceClient?->domain, '//') ? $currentMarketplaceClient->domain : 'https://' . $currentMarketplaceClient?->domain, PHP_URL_HOST);
                    $host = preg_replace('/^www\./', '', $host);
                    $candidates = array_unique(array_filter([
                        \Illuminate\Support\Str::slug($name),
                        \Illuminate\Support\Str::slug(preg_replace('/\.[a-z]{2,4}$/i', '', $name)),
                        $host ? explode('.', $host)[0] : null,
                    ]));
                    foreach ($candidates as $slug) {
                        foreach (['webp', 'svg', 'png'] as $ext) {
                            $path = public_path("images/marketplaces/{$slug}-logo.{$ext}");
                            if (is_file($path)) {
                                $epFrameLogo = asset("images/marketplaces/{$slug}-logo.{$ext}") . '?v=' . filemtime($path);
                                break 2;
                            }
                        }
                    }
                }
            }
        @endphp
        @if($epFrameBrand)
            {{-- În cadrul nou: logo-ul marketplace-ului primul, apoi ☰ în dreapta lui. --}}
            <a href="{{ url('/marketplace') }}" class="ep-frame-brand" aria-label="{{ $currentMarketplaceClient?->name ?? 'Marketplace' }}">
                @if($epFrameLogo)
                    <img src="{{ $epFrameLogo }}" alt="{{ $currentMarketplaceClient?->name }}">
                @else
                    {{ $currentMarketplaceClient?->name ?? 'Marketplace' }}
                @endif
            </a>
        @endif
        <button
            type="button"
            x-data
            x-on:click="window.matchMedia('(min-width: 1024px)').matches ? (document.documentElement.classList.contains('ep-frame') && window.epToggleNavPin ? window.epToggleNavPin() : window.epToggleSidebarRail()) : $store.sidebar.open()"
            class="ep-sidebar-toggle flex items-center justify-center w-10 h-10 text-gray-600 transition rounded-lg shrink-0 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800"
            aria-label="{{ __('Toggle sidebar') }}"
        >
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
            </svg>
        </button>

        {{-- Center: Global Search --}}
        <div class="flex-1 hidden md:block ep-mobile-search" @if($panelType === 'marketplace') x-bind:class="{ 'is-open': searchOpen }" @endif>
            <div class="epas-global-search">
                <input
                    type="text"
                    id="epas-global-search-input"
                    placeholder="{{ $searchPlaceholder }}"
                    class="dark:bg-gray-800 dark:text-white dark:placeholder-gray-400 dark:border-transparent"
                    autocomplete="off"
                    data-panel="{{ $panelType }}"
                    @if($tenantSlug) data-tenant="{{ $tenantSlug }}" @endif
                    @if($marketplaceClientId) data-marketplace="{{ $marketplaceClientId }}" @endif
                >
                <div class="search-icon">
                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </div>
                <div id="epas-search-results" class="hidden epas-search-results"></div>
            </div>
        </div>

        {{-- Right: Marketplace Switcher (for super-admins), Language Selector, Public Site Link & User Menu --}}
        <div class="flex items-center gap-3">
            {{-- Date + clock in the marketplace timezone (marketplace panel, hidden on narrow screens) --}}
            @if($panelType === 'marketplace')
                @php
                    $epTz = \App\Support\MarketplaceTz::tz();
                    $epNow = now($epTz)->locale(app()->getLocale());
                @endphp
                <style>
                    .ep-tb-clock { display: none; align-items: center; gap: 8px; padding: 0 10px; height: 34px; border-radius: 8px; font-size: 13px; color: #4b5563; white-space: nowrap; }
                    .dark .ep-tb-clock { color: #aab3c0; }
                    .ep-tb-clock b { font-weight: 600; color: #111827; font-variant-numeric: tabular-nums; }
                    .dark .ep-tb-clock b { color: #e6e9ee; }
                    .ep-tb-clock i { font-style: normal; color: #d1d5db; }
                    .dark .ep-tb-clock i { color: #4b5563; }
                    @media (min-width: 1100px) { .ep-tb-clock { display: inline-flex; } }
                </style>
                <div class="ep-tb-clock" role="timer" aria-label="{{ __('Data și ora') }}"
                     x-data="{
                        now: new Date(), tz: @js($epTz), loc: @js(app()->getLocale()),
                        // Romanian short months as the panel writes them (noi., not nov.)
                        roMonths: ['ian.', 'feb.', 'mar.', 'apr.', 'mai', 'iun.', 'iul.', 'aug.', 'sept.', 'oct.', 'noi.', 'dec.'],
                        roDays: ['dum.', 'lun.', 'mar.', 'mie.', 'joi', 'vin.', 'sâm.'],
                        part(o) { try { return new Intl.DateTimeFormat('en-GB', Object.assign({ timeZone: this.tz }, o)).format(this.now); } catch (e) { return ''; } },
                        date() {
                            if (this.loc !== 'ro') { try { return new Intl.DateTimeFormat(this.loc, { timeZone: this.tz, weekday: 'short', day: 'numeric', month: 'short' }).format(this.now); } catch (e) { return ''; } }
                            const d = new Date(this.now.toLocaleString('en-US', { timeZone: this.tz }));
                            return this.roDays[d.getDay()] + ' ' + d.getDate() + ' ' + this.roMonths[d.getMonth()];
                        },
                        time() { return this.part({ hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }); }
                     }"
                     x-init="const t = setInterval(() => { if (!$el.isConnected) { clearInterval(t); return; } now = new Date(); }, 1000)">
                    <span x-text="date()">{{ $epNow->isoFormat('ddd D MMM') }}</span><i>|</i><b x-text="time()">{{ $epNow->format('H:i') }}</b>
                </div>
            @endif
            {{-- Search toggle, phones only (marketplace panel) --}}
            @if($panelType === 'marketplace')
                <button
                    type="button"
                    x-on:click="searchOpen = !searchOpen; if (searchOpen) $nextTick(() => document.getElementById('epas-global-search-input')?.focus())"
                    x-bind:aria-expanded="searchOpen"
                    class="items-center justify-center w-10 h-10 text-gray-600 transition rounded-lg ep-mobile-search-btn shrink-0 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800"
                    aria-label="{{ __('Search') }}"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </button>
            @endif

            {{-- Marketplace Switcher (only for super-admins in marketplace panel) --}}
            @if($isSuperAdminInMarketplace && count($marketplaceClients) > 0)
                <div x-data="{ open: false }" class="relative">
                    <button
                        @click="open = !open"
                        type="button"
                        class="ep-tb-btn ep-tb-switch flex items-center gap-2 px-3 py-2 text-sm transition border rounded-lg text-amber-700 bg-amber-50 border-amber-200 hover:bg-amber-100 dark:bg-amber-900/30 dark:text-amber-300 dark:border-transparent"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                        </svg>
                        <span class="font-medium">{{ $currentMarketplaceClient?->name ?? 'Select Marketplace' }}</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>

                    <div
                        x-show="open"
                        @click.away="open = false"
                        x-cloak
                        class="ep-tb-panel absolute right-0 z-50 py-1 mt-2 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg w-72 max-h-96 dark:bg-gray-800 dark:border-gray-700"
                    >
                        <div class="px-4 py-2 text-xs font-semibold tracking-wider text-gray-500 uppercase border-b border-gray-200 dark:border-gray-700 dark:text-gray-400">
                            <div class="flex items-center gap-2">
                                <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                                </svg>
                                {{ __('Super Admin Mode') }}
                            </div>
                        </div>
                        @foreach($marketplaceClients as $client)
                            <a
                                href="{{ url('/marketplace/switch-client/' . $client->id) }}"
                                class="flex items-center gap-3 px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 {{ $currentMarketplaceClient?->id === $client->id ? 'bg-amber-50 dark:bg-amber-900/30 font-semibold' : '' }}"
                            >
                                <div class="flex items-center justify-center flex-shrink-0 w-8 h-8 text-xs font-semibold rounded-full bg-primary-100 text-primary-700">
                                    {{ strtoupper(substr($client->name, 0, 2)) }}
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="font-medium truncate">{{ $client->name }}</div>
                                    <div class="text-xs text-gray-500 truncate">{{ $client->website }}</div>
                                </div>
                                @if($currentMarketplaceClient?->id === $client->id)
                                    <svg class="flex-shrink-0 w-4 h-4 text-amber-600" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path>
                                    </svg>
                                @endif
                            </a>
                        @endforeach
                        <div class="px-4 py-2 border-t border-gray-200 dark:border-gray-700">
                            <a href="{{ url('/admin') }}" class="flex items-center gap-2 text-sm text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-gray-200">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 17l-5-5m0 0l5-5m-5 5h12"></path>
                                </svg>
                                {{ __('Back to Admin Panel') }}
                            </a>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Notifications Dropdown (Marketplace only). Ascuns unde e activă bara de atenție:
                 jurnalul zilei și sunetele trăiesc acolo. --}}
            @if($isMarketplacePanel && ! \App\Services\OperatorCockpit\AttentionService::isEnabledFor($currentMarketplaceClient))
                @livewire('marketplace.notification-dropdown')
            @endif

            {{-- Language Selector with Flags --}}
            <div x-data="{ open: false }" class="relative">
                <button
                    @click="open = !open"
                    type="button"
                    title="{{ __('Language') }}"
                    class="ep-tb-btn ep-tb-lang flex items-center gap-2 px-3 py-2 text-sm text-gray-700 transition rounded-lg dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800"
                >
                    <span class="flex-shrink-0">{!! $localeFlags[$currentLocale] ?? '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>' !!}</span>
                    <span class="font-medium uppercase">{{ $currentLocale }}</span>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>

                <div
                    x-show="open"
                    @click.away="open = false"
                    x-cloak
                    class="ep-tb-panel absolute right-0 z-50 w-48 py-1 mt-2 bg-white border border-gray-200 rounded-lg shadow-lg dark:bg-gray-800 dark:border-gray-700"
                >
                    @foreach($localeNames as $locale => $name)
                        <a
                            href="{{ url()->current() }}?locale={{ $locale }}"
                            class="flex items-center gap-3 px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 {{ $currentLocale === $locale ? 'bg-gray-50 dark:bg-gray-700/50 font-semibold' : '' }}"
                        >
                            <span class="flex-shrink-0">{!! $localeFlags[$locale] !!}</span>
                            <div class="flex-1 font-medium">{{ $name }}</div>
                            @if($currentLocale === $locale)
                                <svg class="w-4 h-4 text-primary-600" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path>
                                </svg>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>

            {{-- Public Site Link --}}
            <a
                href="{{ $publicSiteUrl }}"
                target="_blank"
                rel="noopener"
                class="ep-tb-btn ep-tb-link flex items-center gap-2 px-3 py-2 text-sm text-gray-700 transition rounded-lg dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800"
                title="{{ __('View Public Site') }}"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path>
                </svg>
                <span class="hidden md:inline">{{ __('Public Site') }}</span>
            </a>

            {{-- User Account Menu with Theme Switcher --}}
            @if(filament()->auth()->check())
                <div x-data="{
                    open: false,
                    theme: localStorage.getItem('theme') || 'system',
                    setTheme(newTheme) {
                        this.theme = newTheme;
                        localStorage.setItem('theme', newTheme);
                        this.applyTheme();
                        this.open = false;
                    },
                    applyTheme() {
                        if (this.theme === 'dark' || (this.theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                            document.documentElement.classList.add('dark');
                        } else {
                            document.documentElement.classList.remove('dark');
                        }
                    }
                }" x-init="applyTheme()" class="relative fi-user-menu">
                    <button
                        @click="open = !open"
                        type="button"
                        class="ep-tb-btn ep-tb-user flex items-center gap-2 px-3 py-2 text-sm text-gray-700 transition rounded-lg fi-dropdown-trigger dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800"
                    >
                        <x-filament-panels::avatar.user :user="filament()->auth()->user()" class="w-8 h-8" />
                        <span class="hidden font-medium md:inline">{{ filament()->auth()->user()->name }}</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>

                    <div
                        x-show="open"
                        @click.away="open = false"
                        x-cloak
                        x-transition:enter="transition ease-out duration-100"
                        x-transition:enter-start="opacity-0 scale-95"
                        x-transition:enter-end="opacity-100 scale-100"
                        x-transition:leave="transition ease-in duration-75"
                        x-transition:leave-start="opacity-100 scale-100"
                        x-transition:leave-end="opacity-0 scale-95"
                        class="ep-tb-panel absolute right-0 z-50 w-56 py-1 mt-2 bg-white border border-gray-200 rounded-lg shadow-lg fi-dropdown-panel dark:bg-gray-800 dark:border-gray-700"
                    >
                        {{-- User Info Header --}}
                        <div class="flex items-center gap-3 px-4 py-3 border-b border-gray-200 fi-dropdown-header dark:border-gray-700">
                            <svg class="w-5 h-5 text-gray-500 dark:text-gray-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-5.5-2.5a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0ZM10 12a5.99 5.99 0 0 0-4.793 2.39A6.483 6.483 0 0 0 10 16.5a6.483 6.483 0 0 0 4.793-2.11A5.99 5.99 0 0 0 10 12Z" clip-rule="evenodd"/>
                            </svg>
                            <span class="text-sm font-medium text-gray-900 dark:text-white">{{ filament()->auth()->user()->name }}</span>
                        </div>

                        {{-- Theme Switcher --}}
                        <div class="px-4 py-2 border-b border-gray-200 fi-dropdown-list dark:border-gray-700">
                            <div class="flex items-center justify-center gap-1 fi-theme-switcher">
                                {{-- Light Theme --}}
                                <button
                                    @click="setTheme('light')"
                                    type="button"
                                    :class="{ 'bg-gray-100 dark:bg-gray-700 text-primary-600': theme === 'light' }"
                                    class="p-2 text-gray-500 transition rounded-lg fi-theme-switcher-btn hover:bg-gray-100 dark:hover:bg-gray-700 dark:text-gray-400"
                                    title="{{ __('Enable light theme') }}"
                                >
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                        <path d="M10 2a.75.75 0 0 1 .75.75v1.5a.75.75 0 0 1-1.5 0v-1.5A.75.75 0 0 1 10 2ZM10 15a.75.75 0 0 1 .75.75v1.5a.75.75 0 0 1-1.5 0v-1.5A.75.75 0 0 1 10 15ZM10 7a3 3 0 1 0 0 6 3 3 0 0 0 0-6ZM15.657 5.404a.75.75 0 1 0-1.06-1.06l-1.061 1.06a.75.75 0 0 0 1.06 1.06l1.06-1.06ZM6.464 14.596a.75.75 0 1 0-1.06-1.06l-1.06 1.06a.75.75 0 0 0 1.06 1.06l1.06-1.06ZM18 10a.75.75 0 0 1-.75.75h-1.5a.75.75 0 0 1 0-1.5h1.5A.75.75 0 0 1 18 10ZM5 10a.75.75 0 0 1-.75.75h-1.5a.75.75 0 0 1 0-1.5h1.5A.75.75 0 0 1 5 10ZM14.596 15.657a.75.75 0 0 0 1.06-1.06l-1.06-1.061a.75.75 0 1 0-1.06 1.06l1.06 1.06ZM5.404 6.464a.75.75 0 0 0 1.06-1.06l-1.06-1.06a.75.75 0 1 0-1.061 1.06l1.06 1.06Z"/>
                                    </svg>
                                </button>

                                {{-- Dark Theme --}}
                                <button
                                    @click="setTheme('dark')"
                                    type="button"
                                    :class="{ 'bg-gray-100 dark:bg-gray-700 text-primary-600': theme === 'dark' }"
                                    class="p-2 text-gray-500 transition rounded-lg fi-theme-switcher-btn hover:bg-gray-100 dark:hover:bg-gray-700 dark:text-gray-400"
                                    title="{{ __('Enable dark theme') }}"
                                >
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M7.455 2.004a.75.75 0 0 1 .26.77 7 7 0 0 0 9.958 7.967.75.75 0 0 1 1.067.853A8.5 8.5 0 1 1 6.647 1.921a.75.75 0 0 1 .808.083Z" clip-rule="evenodd"/>
                                    </svg>
                                </button>

                                {{-- System Theme --}}
                                <button
                                    @click="setTheme('system')"
                                    type="button"
                                    :class="{ 'bg-gray-100 dark:bg-gray-700 text-primary-600': theme === 'system' }"
                                    class="p-2 text-gray-500 transition rounded-lg fi-theme-switcher-btn hover:bg-gray-100 dark:hover:bg-gray-700 dark:text-gray-400"
                                    title="{{ __('Enable system theme') }}"
                                >
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M2 4.25A2.25 2.25 0 0 1 4.25 2h11.5A2.25 2.25 0 0 1 18 4.25v8.5A2.25 2.25 0 0 1 15.75 15h-3.105a3.501 3.501 0 0 0 1.1 1.677A.75.75 0 0 1 13.26 18H6.74a.75.75 0 0 1-.484-1.323A3.501 3.501 0 0 0 7.355 15H4.25A2.25 2.25 0 0 1 2 12.75v-8.5Zm1.5 0a.75.75 0 0 1 .75-.75h11.5a.75.75 0 0 1 .75.75v7.5a.75.75 0 0 1-.75.75H4.25a.75.75 0 0 1-.75-.75v-7.5Z" clip-rule="evenodd"/>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        {{-- Profile --}}
                        <div class="fi-dropdown-list border-b border-gray-200 dark:border-gray-700">
                            <a href="{{ filament()->getProfileUrl() }}" class="flex items-center w-full gap-3 px-4 py-2 text-sm text-left text-gray-700 fi-dropdown-list-item dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700">
                                <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                    <path d="M10 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM3.465 14.493a1.23 1.23 0 0 0 .41 1.412A9.957 9.957 0 0 0 10 18c2.31 0 4.438-.784 6.131-2.1.43-.333.604-.903.408-1.41a7.002 7.002 0 0 0-13.074.003Z"/>
                                </svg>
                                <span class="fi-dropdown-list-item-label">{{ __('Profile') }}</span>
                            </a>
                        </div>

                        {{-- Logout --}}
                        <div class="fi-dropdown-list">
                            <form method="POST" action="{{ filament()->getLogoutUrl() }}">
                                @csrf
                                <button type="submit" class="flex items-center w-full gap-3 px-4 py-2 text-sm text-left text-gray-700 fi-dropdown-list-item dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M3 4.25A2.25 2.25 0 0 1 5.25 2h5.5A2.25 2.25 0 0 1 13 4.25v2a.75.75 0 0 1-1.5 0v-2a.75.75 0 0 0-.75-.75h-5.5a.75.75 0 0 0-.75.75v11.5c0 .414.336.75.75.75h5.5a.75.75 0 0 0 .75-.75v-2a.75.75 0 0 1 1.5 0v2A2.25 2.25 0 0 1 10.75 18h-5.5A2.25 2.25 0 0 1 3 15.75V4.25Z" clip-rule="evenodd"/>
                                        <path fill-rule="evenodd" d="M19 10a.75.75 0 0 0-.75-.75H8.704l1.048-.943a.75.75 0 1 0-1.004-1.114l-2.5 2.25a.75.75 0 0 0 0 1.114l2.5 2.25a.75.75 0 1 0 1.004-1.114l-1.048-.943h9.546A.75.75 0 0 0 19 10Z" clip-rule="evenodd"/>
                                    </svg>
                                    <span class="fi-dropdown-list-item-label">{{ __('Sign out') }}</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- Move topbar before .fi-main for marketplace panel --}}
@if($isMarketplacePanel || $isAdminPanel)
<script>
// Topbar positioning + dedupe.
// The topbar is registered via the `panels::page.start` render hook,
// which places it INSIDE the page wrapper. We move it OUT into
// .fi-main-ctn (before .fi-main) so it can be sticky across page
// scroll. But Livewire morphs (after a save / form action) re-render
// the page wrapper without firing `livewire:navigated`, so a fresh
// copy of the topbar appears in its original DOM location while the
// moved copy persists — hence the duplicate the user reported.
//
// Fix: keep the event-based pass for initial loads + Livewire full
// navigations, AND watch the DOM with a MutationObserver scoped to
// .fi-main-ctn so any subsequent insertion of a second topbar is
// caught and deduped immediately, regardless of which Livewire event
// fires (livewire:morphed / livewire:update / livewire:effect / etc).
(function() {
    let scheduled = false;

    function setupTopbar() {
        scheduled = false;
        // Keep only the first topbar, remove duplicates
        const topbars = document.querySelectorAll('.fi-custom-topbar');
        for (let i = 1; i < topbars.length; i++) {
            topbars[i].remove();
        }

        const topbar = document.querySelector('.fi-custom-topbar');
        const mainCtn = document.querySelector('.fi-main-ctn');
        const main = document.querySelector('.fi-main');

        if (topbar && mainCtn && main) {
            if (topbar.parentElement !== mainCtn || topbar.nextElementSibling !== main) {
                mainCtn.insertBefore(topbar, main);
            }
        }
    }

    function scheduleSetup() {
        // Coalesce bursts of mutations into a single dedupe pass per
        // animation frame so we don't spend cycles during big morphs.
        if (scheduled) return;
        scheduled = true;
        requestAnimationFrame(setupTopbar);
    }

    function installObserver() {
        const mainCtn = document.querySelector('.fi-main-ctn');
        if (!mainCtn) return false;
        const observer = new MutationObserver(function (mutations) {
            for (const m of mutations) {
                for (const node of m.addedNodes) {
                    if (!(node instanceof HTMLElement)) continue;
                    if (node.classList?.contains('fi-custom-topbar')
                        || node.querySelector?.('.fi-custom-topbar')
                    ) {
                        scheduleSetup();
                        return;
                    }
                }
            }
        });
        observer.observe(mainCtn, { childList: true, subtree: true });
        return true;
    }

    function boot() {
        setupTopbar();
        if (!installObserver()) {
            // .fi-main-ctn not in DOM yet — retry on next frame until it
            // shows up (Filament hydrates async on some panels).
            requestAnimationFrame(boot);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    // Belt-and-braces: still listen for the common Livewire / nav
    // events. The observer covers most cases but these are cheap.
    document.addEventListener('livewire:navigated', scheduleSetup);
    document.addEventListener('livewire:morphed', scheduleSetup);
    document.addEventListener('livewire:update', scheduleSetup);
})();
</script>
@endif

{{-- Desktop icon-rail sidebar collapse (custom). Filament's native
     sidebarCollapsibleOnDesktop() is inert in this build, so the hamburger in
     the topbar toggles the `ep-rail-collapsed` class on <html>. The sidebar
     width is driven by the `--sidebar-width` CSS var + a flex layout, so
     shrinking it lets the page content expand automatically. Shared by the
     admin, marketplace and tenant panels (this partial renders on all three). --}}
@verbatim
<style>
    /* Phones: the search is hidden by default and opens on its own row. */
    .ep-mobile-search-btn {
        display: none;
    }
    @media (max-width: 767px) {
        body.fi-panel-marketplace .ep-mobile-search-btn {
            display: flex;
        }
        body.fi-panel-marketplace .ep-topbar-row {
            flex-wrap: wrap;
        }
        body.fi-panel-marketplace .ep-mobile-search.is-open {
            display: block !important;
            flex: 1 0 100%;
            order: 3;
        }
        /* Under 16px iOS zooms the page on focus. */
        body.fi-panel-marketplace .ep-mobile-search input {
            font-size: 16px;
        }
    }

    @media (min-width: 1024px) {
        html.ep-rail-collapsed {
            --sidebar-width: 5rem;
        }
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar {
            width: 5rem !important;
            transition: width .2s ease;
        }
        /* Hide text + counters, keep icons — the icon-only rail. */
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-item-label,
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-group-label,
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-item-grouped-border,
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .ep-trigger-arrow,
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-item-badge,
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-item-badge-ctn,
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-badge {
            display: none !important;
        }
        /* Center the icon and make it the only thing in the narrow rail. */
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-item-btn {
            justify-content: center !important;
            padding-left: .5rem !important;
            padding-right: .5rem !important;
        }
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-item-icon {
            margin-left: auto !important;
            margin-right: auto !important;
        }
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-group {
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        /* Keep the brand/header from spilling out of the narrow rail. */
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-header {
            overflow: hidden !important;
        }
        /* Hide the "Need Help?" footer block — it can't fit the narrow rail. */
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-footer {
            display: none !important;
        }
        /* Collapsed-rail scrollbar: fully hidden by default (NO reserved gutter, so
           the icons stay centered under the logo), revealed as a thin 6px bar only
           while hovering the menu. No scrollbar-gutter — that reserved a left gutter
           and pushed the icons off-centre. Applied to the nav scroller and the
           sidebar itself so it works regardless of which element scrolls. */
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar,
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-nav {
            scrollbar-width: none;                       /* Firefox: hidden */
        }
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar:hover,
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-nav:hover {
            scrollbar-width: thin;                                    /* Firefox: on hover */
            scrollbar-color: rgba(156, 163, 175, .55) transparent;
        }
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar::-webkit-scrollbar,
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-nav::-webkit-scrollbar {
            width: 0 !important;                         /* hidden by default */
        }
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar:hover::-webkit-scrollbar,
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-nav:hover::-webkit-scrollbar {
            width: 6px !important;                       /* on hover */
        }
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar::-webkit-scrollbar-thumb,
        html.ep-rail-collapsed .fi-sidebar.fi-main-sidebar .fi-sidebar-nav::-webkit-scrollbar-thumb {
            background-color: rgba(156, 163, 175, .55);
            border-radius: 3px;
        }
    }
</style>
@endverbatim
<script>
    (function () {
        // Toggle + persist the desktop icon-rail state.
        window.epToggleSidebarRail = function () {
            var on = document.documentElement.classList.toggle('ep-rail-collapsed');
            try { localStorage.setItem('ep-rail-collapsed', on ? '1' : '0'); } catch (e) {}
            // Nudge the custom secondary-sidebar flyout to reposition against the
            // new sidebar width, if it is currently open.
            try { window.dispatchEvent(new Event('resize')); } catch (e) {}
        };
        // Restore on load (desktop only), as early as this partial parses to
        // minimise any flash of the full-width sidebar.
        try {
            if (window.matchMedia('(min-width: 1024px)').matches &&
                !document.documentElement.classList.contains('ep-frame') &&
                localStorage.getItem('ep-rail-collapsed') === '1') {
                document.documentElement.classList.add('ep-rail-collapsed');
            }
        } catch (e) {}
    })();
</script>

{{-- Fast hover tooltip for the collapsed desktop icon-rail. Labels are hidden
     (display:none) in the rail, so on hover we read the item's label text and
     show it as a fixed-position pill to the right of the icon — instant, and it
     never widens the sidebar (fixed positioning escapes the sidebar overflow). --}}
<script>
    (function () {
        var tip = null;
        function railActive() {
            return document.documentElement.classList.contains('ep-rail-collapsed') &&
                   window.matchMedia('(min-width: 1024px)').matches;
        }
        function ensureTip() {
            if (!tip) {
                tip = document.createElement('div');
                tip.className = 'ep-rail-tooltip';
                tip.style.cssText = 'position:fixed;z-index:100000;pointer-events:none;' +
                    'background:#1f2937;color:#fff;padding:4px 10px;border-radius:6px;' +
                    'font-size:13px;line-height:1.2;white-space:nowrap;' +
                    'box-shadow:0 6px 20px rgba(0,0,0,.18);opacity:0;transition:opacity .06s ease;';
                document.body.appendChild(tip);
            }
            return tip;
        }
        document.addEventListener('mouseover', function (e) {
            if (!railActive()) return;
            var item = e.target.closest('.fi-main-sidebar .fi-sidebar-item');
            if (!item) return;
            var label = item.querySelector('.fi-sidebar-item-label');
            var text = label ? label.textContent.trim() : '';
            if (!text) return;
            var btn = item.querySelector('.fi-sidebar-item-btn') || item;
            var r = btn.getBoundingClientRect();
            var t = ensureTip();
            t.textContent = text;
            t.style.top = (r.top + r.height / 2) + 'px';
            t.style.left = (r.right + 8) + 'px';
            t.style.transform = 'translateY(-50%)';
            t.style.opacity = '1';
        });
        document.addEventListener('mouseout', function (e) {
            if (!tip) return;
            if (e.target.closest('.fi-main-sidebar .fi-sidebar-item')) {
                tip.style.opacity = '0';
            }
        });
        // Hide immediately if the rail is toggled/expanded while a tip is showing.
        document.addEventListener('click', function () {
            if (tip && !railActive()) tip.style.opacity = '0';
        }, true);
    })();
</script>
