<x-filament-panels::page>
    @include('filament.marketplace.reports.report-styles')
    <div class="ep-rp">
        {{-- Filters --}}
        <div class="ep-rp-card">
            <div class="ep-rp-card__body">
                <input type="text"
                       wire:model.live.debounce.400ms="search"
                       placeholder="{{ __('Caută după nume organizator sau eveniment...') }}"
                       class="ep-rp-search rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm" />

                <div class="ep-rp-filters">
                    <div class="ep-rp-field">
                        <label>{{ __('Organizator') }}</label>
                        <select wire:model.live="filterOrganizer" class="rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm">
                            <option value="">{{ __('Toți organizatorii') }}</option>
                            @foreach($organizerOptions as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if(count($eventOptions) > 0)
                        <div class="ep-rp-field">
                            <label>{{ __('Eveniment') }}</label>
                            <select wire:model.live="filterEvent" class="rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm">
                                <option value="">{{ __('Toate evenimentele') }}</option>
                                @foreach($eventOptions as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="ep-rp-field">
                        <label>{{ __('Status') }}</label>
                        <select wire:model.live="filterStatus" class="rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm">
                            <option value="all">{{ __('Toate') }}</option>
                            <option value="upcoming">{{ __('Viitoare') }}</option>
                            <option value="past">{{ __('Trecute') }}</option>
                            <option value="cancelled">{{ __('Anulate') }}</option>
                        </select>
                    </div>
                    <div class="ep-rp-field">
                        <label>{{ __('Perioadă') }}</label>
                        <select wire:model.live="filterPeriod" class="rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm">
                            <option value="all">{{ __('Tot timpul') }}</option>
                            <option value="upcoming">{{ __('Viitoare') }}</option>
                            <option value="this_month">{{ __('Luna curentă') }}</option>
                            <option value="this_quarter">{{ __('Trimestrul curent') }}</option>
                            <option value="this_year">{{ __('Anul curent') }}</option>
                            <option value="past">{{ __('Evenimente trecute') }}</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        @if(!$hasFilters)
            <div class="ep-rp-empty">
                <x-heroicon-o-funnel />
                <h3>{{ __('Selectează un filtru') }}</h3>
                <p>{{ __('Alege un organizator, eveniment sau folosește căutarea pentru a afișa raportul fiscal.') }}</p>
            </div>
        @else
            {{-- Summary Cards --}}
            <div class="ep-rp-kpis">
                <div class="ep-rp-kpi">
                    <p class="ep-rp-kpi__label">{{ __('Total Revenue') }}</p>
                    <p class="ep-rp-kpi__value">{{ number_format($filteredTotals['total_revenue'], 2) }} <small>RON</small></p>
                </div>
                <div class="ep-rp-kpi">
                    <p class="ep-rp-kpi__label">{{ __('Total Taxes') }}</p>
                    <p class="ep-rp-kpi__value ep-rp-tone-warn">{{ number_format($filteredTotals['total_tax'], 2) }} <small>RON</small></p>
                </div>
                <div class="ep-rp-kpi">
                    <p class="ep-rp-kpi__label">{{ __('Evenimente') }}</p>
                    <p class="ep-rp-kpi__value">{{ $filteredTotals['event_count'] }}</p>
                </div>
            </div>

            {{-- Events List --}}
            @if(count($filteredEvents) > 0)
                <div class="ep-rp-card">
                    <div class="ep-rp-card__head">
                        <h3 class="ep-rp-card__title">{{ __('Events Tax Breakdown') }}</h3>
                    </div>
                    <div class="ep-rp-rows">
                        @foreach($filteredEvents as $event)
                            <div class="ep-rp-row">
                                <div class="ep-rp-row__top">
                                    <div>
                                        <a href="{{ url('/marketplace/event-tax-report/' . $event['event']['id']) }}" class="ep-rp-row__name ep-rp-link">
                                            {{ $event['event']['title'] }}
                                        </a>
                                        <p class="ep-rp-row__meta">{{ $event['event']['date'] }} &middot; {{ $event['event']['venue'] }}</p>
                                    </div>
                                    <span class="ep-rp-pill {{ $event['event']['status'] === 'upcoming' ? 'ep-rp-pill--ok' : 'ep-rp-pill--mute' }}">
                                        {{ ucfirst($event['event']['status']) }}
                                    </span>
                                </div>
                                <div class="ep-rp-row__nums">
                                    <p>
                                        <span class="k">{{ __('Revenue') }}</span><br>
                                        <span class="v">{{ number_format($event['estimated_revenue'], 2) }} RON</span>
                                    </p>
                                    <p>
                                        <span class="k">{{ __('Taxes') }}</span><br>
                                        <span class="v ep-rp-tone-warn">{{ number_format($event['total_tax'], 2) }} RON</span>
                                    </p>
                                    <p>
                                        <span class="k">{{ __('Net') }}</span><br>
                                        <span class="v ep-rp-tone-ok">{{ number_format($event['net_revenue'], 2) }} RON</span>
                                    </p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="ep-rp-empty">
                    <x-heroicon-o-document-magnifying-glass />
                    <p>{{ __('Nu s-au găsit evenimente pentru filtrele selectate.') }}</p>
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
