<x-filament-panels::page>
    @include('filament.marketplace.settings.page-styles')
    <div class="ep-cfg">
        <div class="ep-card ep-card--tight" style="margin-bottom:16px">
            <div class="ep-row">
                <div class="ep-row-l">
                    <div class="ep-ico"><x-heroicon-o-chart-bar /></div>
                    <div style="min-width:0">
                        <h2 class="ep-card-title">{{ __('Tracking & Pixels Manager') }}</h2>
                        <p class="ep-card-sub">
                            {{ __('Configure analytics and marketing pixels for your event pages. All tracking is GDPR-compliant with opt-in consent.') }}
                        </p>
                    </div>
                </div>
                <span class="ep-pill ep-pill--ok"><span class="ep-dot"></span>{{ __('Active') }}</span>
            </div>
        </div>

        <form wire:submit="save">
            {{ $this->form }}

            <div class="ep-foot">
                <x-filament::button type="submit" size="lg">
                    {{ __('Save Settings') }}
                </x-filament::button>
            </div>
        </form>
    </div>
</x-filament-panels::page>
