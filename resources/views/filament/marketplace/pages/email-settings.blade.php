<x-filament-panels::page>
    @include('filament.marketplace.settings.page-styles')
    <div class="ep-cfg space-y-4">
        <form wire:submit="saveEmail">
            {{ $this->emailForm }}

            <div class="ep-foot">
                <x-filament::button type="submit">
                    {{ __('Save Email Settings') }}
                </x-filament::button>
            </div>
        </form>

        <form wire:submit="saveSmtp">
            {{ $this->smtpForm }}

            <div class="ep-foot">
                <x-filament::button type="submit">
                    {{ __('Save SMTP Settings') }}
                </x-filament::button>
            </div>
        </form>
    </div>
</x-filament-panels::page>
