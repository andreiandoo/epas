{{-- Membrii unei liste de contacte: tabelul in stilul listelor (.ep-lst doar in jurul lui) --}}
<x-filament-panels::page>
    @include('filament.marketplace.lists.styles')
    <style>
        .ep-lst .fi-ta-row .fi-ta-actions .fi-icon-btn{opacity:1!important}
        .ep-lst .fi-ta-cell .fi-ta-text-description{font-size:12px}
    </style>

    <div class="ep-lst">
        {{ $this->table }}
    </div>
</x-filament-panels::page>
