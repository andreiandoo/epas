<x-filament-panels::page>
    @include('filament.marketplace.pages.c6-styles')
    <div class="ep-c6">
        <div class="c6-hint">
            <x-heroicon-o-information-circle />
            <span>{{ __('Aici poți selecta locații existente din baza de date și le poți adăuga ca parteneri pentru marketplace-ul tău. Locațiile partenere vor fi disponibile pentru evenimentele tale.') }}</span>
            <span class="c6-hint-sep">&middot;</span>
            <span>Partener = locație selectată din baza de date</span>
            <span class="c6-hint-sep">&middot;</span>
            <span>{{ __('Pentru locații noi, folosește "Adaugă locație nouă"') }}</span>
        </div>

        {{ $this->table }}
    </div>
</x-filament-panels::page>
