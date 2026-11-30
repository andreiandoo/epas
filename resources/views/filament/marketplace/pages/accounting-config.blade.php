<x-filament-panels::page>
    @include('filament.marketplace.settings.page-styles')
    <div class="ep-cfg space-y-4">
        {{-- Connection Status --}}
        @if($connectionStatus)
            <div class="ep-card ep-card--tight">
                <div class="ep-row">
                    <div class="ep-pills">
                        @if($connectionStatus === 'connected')
                            <span class="ep-pill ep-pill--ok"><span class="ep-dot"></span>Conectat la {{ ucfirst($provider) }}</span>
                        @else
                            <span class="ep-pill ep-pill--bad"><span class="ep-dot"></span>Eroare conexiune {{ ucfirst($provider) }}</span>
                        @endif
                    </div>
                    <button type="button" wire:click="disconnect" class="ep-btn ep-btn--link">
                        {{ __('Deconectare') }}
                    </button>
                </div>
                @if($lastError)
                    <p class="ep-err">{{ $lastError }}</p>
                @endif
            </div>
        @endif

        {{-- Configuration Form --}}
        <div class="ep-card">
            <h3 class="ep-card-title" style="margin-bottom:14px">{{ __('Configurare Provider Contabilitate') }}</h3>

            <form wire:submit="save">
                {{ $this->form }}

                <div class="ep-foot" style="justify-content:flex-start">
                    <x-filament::button type="submit" color="primary">
                        {{ __('Salvează și Conectează') }}
                    </x-filament::button>

                    @if($provider)
                        <x-filament::button type="button" color="gray" wire:click="testConnection">
                            {{ __('Testează Conexiunea') }}
                        </x-filament::button>
                    @endif
                </div>
            </form>
        </div>
    </div>
</x-filament-panels::page>
