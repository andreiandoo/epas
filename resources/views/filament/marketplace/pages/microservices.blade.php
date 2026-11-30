<x-filament-panels::page>
    @include('filament.marketplace.settings.page-styles')
    <div class="ep-cfg space-y-4">
        @if($microservices->isEmpty())
            <div class="ep-card ep-empty">
                <x-heroicon-o-puzzle-piece />
                <h3 class="ep-card-title">{{ __('No active microservices') }}</h3>
                <p class="ep-card-sub">{{ __('Contact support to enable microservices for your account.') }}</p>
            </div>
        @else
            <div class="ep-grid ep-grid--3">
                @foreach($microservices as $service)
                    <div class="ep-card">
                        <div class="ep-row-l">
                            @if($service->icon_image)
                                <div class="ep-ico"><img src="{{ Storage::url($service->icon_image) }}" alt="{{ $service->getTranslation('name', app()->getLocale()) }}"></div>
                            @else
                                <div class="ep-ico"><x-heroicon-o-cube /></div>
                            @endif
                            <div style="min-width:0">
                                <h3 class="ep-card-title">{{ $service->getTranslation('name', app()->getLocale()) }}</h3>
                                <p class="ep-card-sub">{{ $service->getTranslation('short_description', app()->getLocale()) }}</p>
                            </div>
                        </div>
                        @if($service->pivot->activated_at)
                            <p class="ep-card-sub" style="margin-top:14px;font-size:12px">{{ __('Active since :date', ['date' => \App\Support\MarketplaceTz::fmt($service->pivot->activated_at, 'd.m.Y', fallback: '')]) }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
