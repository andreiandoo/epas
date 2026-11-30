<x-filament-panels::page>
    @include('filament.marketplace.pages.c6-styles')
    <div class="ep-c6">
        <div class="c6-hint">
            <x-heroicon-o-information-circle />
            <span>{{ __('Aici poți selecta artiști existenți din baza de date și îi poți adăuga ca parteneri pentru marketplace-ul tău. Artiștii parteneri vor fi disponibili pentru evenimentele tale.') }}</span>
            <span class="c6-hint-sep">&middot;</span>
            <span>Partener = artist selectat din baza de date</span>
            <span class="c6-hint-sep">&middot;</span>
            <span>{{ __('Pentru artiști noi, folosește "Adaugă artist nou"') }}</span>
        </div>

        {{ $this->table }}
    </div>
</x-filament-panels::page>
