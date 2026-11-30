<x-filament-panels::page>
    @include('filament.marketplace.reports.report-styles')
    @php
        $reports = $this->savedReports();
        $current = $this->currentReport();
    @endphp

    <div class="ep-rp">
        @if($intro = $this->introText())
            <p class="ep-rp-lead">{{ $intro }}</p>
        @endif

        <div class="ep-rp-tabs">
            @forelse($reports as $r)
                <a href="{{ $this->reportUrl($r->id) }}"
                   @class(['ep-rp-tab', 'ep-rp-tab--on' => $current?->id === $r->id])
                   @if($current?->id === $r->id) aria-current="page" @endif>
                    {{ $r->name }}
                </a>
            @empty
                <span class="ep-rp-lead">{{ __('Niciun raport. Creează unul cu „Raport nou”.') }}</span>
            @endforelse
        </div>

        @if($current)
            <p class="ep-rp-meta">
                <span>{{ __(':count coloane alese', ['count' => count((array) $current->columns)]) }}</span>
                @if($current->created_by_name)<span>{{ __('creat de :name', ['name' => $current->created_by_name]) }}</span>@endif
                <span>{{ __('modificat :date', ['date' => \App\Support\MarketplaceTz::fmt($current->updated_at, 'd.m.Y H:i', fallback: '')]) }}</span>
            </p>
        @endif

        {{ $this->table }}
    </div>
</x-filament-panels::page>
