<x-filament-panels::page>
    @include('filament.marketplace.settings.page-styles')
    <div class="ep-cfg space-y-4">
        {{-- Header --}}
        <div class="ep-card">
            <div class="ep-row">
                <div class="ep-row-l">
                    @if($microservice->icon_image)
                        <div class="ep-ico" style="width:56px;height:56px"><img src="{{ Storage::url($microservice->icon_image) }}" alt="{{ $microservice->getTranslation('name', app()->getLocale()) }}"></div>
                    @else
                        <div class="ep-ico" style="width:56px;height:56px"><x-heroicon-o-cog-6-tooth /></div>
                    @endif
                    <div style="min-width:0">
                        <div class="ep-pills">
                            <h2 class="ep-card-title" style="font-size:18px">{{ $microservice->getTranslation('name', app()->getLocale()) }}</h2>
                            <span class="ep-pill ep-pill--ok"><span class="ep-dot"></span>{{ __('Active') }}</span>
                        </div>
                        <p class="ep-card-sub">{{ $microservice->getTranslation('short_description', app()->getLocale()) }}</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Info Card --}}
        <div class="ep-card">
            <div class="ep-row-l" style="align-items:flex-start">
                <div class="ep-ico" style="background:var(--c-info-bg);color:var(--c-info)"><x-heroicon-o-information-circle /></div>
                <div>
                    <h3 class="ep-card-title">{{ __('Settings Managed by Platform') }}</h3>
                    <p class="ep-card-sub">{{ $message }}</p>
                    <p class="ep-card-sub">
                        {{ __('This microservice is active for your marketplace. Core configuration is managed at the platform level to ensure consistency and security.') }}
                    </p>
                    <p class="ep-card-sub" style="font-size:12px">{{ __('This microservice is enabled for your marketplace') }}</p>
                </div>
            </div>
        </div>

        {{-- Quick Links --}}
        @php
            $quickLinks = match($microservice->slug) {
                'invitations' => [
                    ['label' => 'Manage Invitations', 'url' => route('filament.marketplace.pages.invitations'), 'icon' => 'heroicon-o-envelope'],
                ],
                'analytics' => [
                    ['label' => 'View Analytics Dashboard', 'url' => route('filament.marketplace.pages.analytics-dashboard'), 'icon' => 'heroicon-o-chart-bar'],
                ],
                'ticket-customizer' => [
                    ['label' => 'Design Tickets', 'url' => route('filament.marketplace.pages.ticket-customizer'), 'icon' => 'heroicon-o-ticket'],
                ],
                'gamification' => [
                    ['label' => 'Gamification Settings', 'url' => route('filament.marketplace.resources.gamification-settings.index'), 'icon' => 'heroicon-o-star'],
                ],
                'tracking-pixels-manager' => [
                    ['label' => 'Tracking Settings', 'url' => route('filament.marketplace.pages.tracking-settings'), 'icon' => 'heroicon-o-chart-bar'],
                ],
                'whatsapp-notifications' => [
                    ['label' => 'WhatsApp Settings', 'url' => route('filament.marketplace.pages.whatsapp-notifications'), 'icon' => 'heroicon-o-chat-bubble-left'],
                ],
                'group-booking' => [
                    ['label' => 'Group Bookings', 'url' => route('filament.marketplace.pages.group-booking'), 'icon' => 'heroicon-o-user-group'],
                ],
                default => [],
            };
        @endphp

        @if(count($quickLinks) > 0)
            <div class="ep-card">
                <h3 class="ep-card-title" style="margin-bottom:12px">{{ __('Quick Actions') }}</h3>
                <div class="ep-grid ep-grid--2">
                    @foreach($quickLinks as $link)
                        <a href="{{ $link['url'] }}" class="ep-link">
                            <div class="ep-ico">
                                <x-dynamic-component :component="$link['icon']" />
                            </div>
                            <span>{{ $link['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
