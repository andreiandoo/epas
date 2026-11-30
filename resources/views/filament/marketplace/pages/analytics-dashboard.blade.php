<x-filament-panels::page>
    @php
        $metrics = $this->getMetrics();
        $salesData = $this->getSalesData();
        $topEvents = $this->getTopEvents();
        $realtimeData = $this->getRealtimeData();
        $trafficSources = $this->getTrafficSources();
        $pageViews = $this->getTopPages();
        $geoData = $this->getGeographicData();
        $deviceStats = $this->getDeviceStats();
        $browserStats = $this->getBrowserStats();
        $currencySymbol = $this->getCurrencySymbol();
        $hasTrackingData = $this->hasTrackingData();
    @endphp

    @include('filament.marketplace.event-pages.styles')

    <div class="ep-ev space-y-4">
        {{-- Header --}}
        <div class="ep-ev-card">
            <div class="ep-ev-head">
                <div>
                    <h2 class="ep-ev-title">{{ __('Analytics Dashboard') }}</h2>
                    <p class="ep-ev-sub">{{ __('Track your sales performance, ticket revenue, and visitor engagement in real-time.') }}</p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="ep-ev-pill ep-ev-pill--ok"><i></i>{{ __('Live') }}</span>
                    <div class="w-40">
                        {{ $this->form }}
                    </div>
                </div>
            </div>
        </div>

        {{-- Info Note --}}
        @if(!$hasTrackingData)
        <div class="ep-ev-card" style="border-left:3px solid #3b82f6;">
            <div class="flex gap-3">
                <x-heroicon-o-information-circle class="w-5 h-5 ep-ev-info flex-shrink-0 mt-0.5" />
                <div class="text-sm">
                    <p class="font-medium" style="color:var(--ev-text)">{{ __('Tracking not yet active') }}</p>
                    <p class="mt-1 ep-ev-mute">
                        <strong>{{ __('Revenue & Orders:') }}</strong> {{ __('Shows real data from your platform sales.') }}<br>
                        <strong>{{ __('Traffic & Visitors:') }}</strong> {{ __('Will show real data once visitors start using your website.') }}
                    </p>
                </div>
            </div>
        </div>
        @endif

        {{-- Revenue Stats --}}
        <div>
            <h3 class="ep-ev-label">{{ __('Real Platform Data') }}</h3>
            <div class="ep-ev-kpis">
                <div class="ep-ev-kpi">
                    <div class="ep-ev-kpi-l">{{ __('Revenue') }}</div>
                    <div class="ep-ev-kpi-v">{{ $currencySymbol }}{{ number_format($metrics['total_revenue'], 0) }}</div>
                </div>
                <div class="ep-ev-kpi">
                    <div class="ep-ev-kpi-l">{{ __('Orders') }}</div>
                    <div class="ep-ev-kpi-v">{{ number_format($metrics['total_orders']) }}</div>
                </div>
                <div class="ep-ev-kpi">
                    <div class="ep-ev-kpi-l">{{ __('Tickets') }}</div>
                    <div class="ep-ev-kpi-v">{{ number_format($metrics['total_tickets']) }}</div>
                </div>
                <div class="ep-ev-kpi">
                    <div class="ep-ev-kpi-l">{{ __('Avg Order') }}</div>
                    <div class="ep-ev-kpi-v">{{ $currencySymbol }}{{ number_format($metrics['avg_order_value'], 0) }}</div>
                </div>
            </div>
        </div>

        {{-- Top Events --}}
        <div class="ep-ev-card">
            <div class="ep-ev-card-h">
                <h3 class="ep-ev-card-t">{{ __('Top Events') }}</h3>
                <span class="ep-ev-pill ep-ev-pill--ok">{{ __('Real') }}</span>
            </div>
            <div class="ep-ev-list">
                @forelse($topEvents as $event)
                    <div class="ep-ev-list-i">
                        <div class="flex-1 min-w-0">
                            <p class="font-medium truncate" style="color:var(--ev-text)">{{ $event['name'] }}</p>
                            <p class="text-xs ep-ev-mute">{{ $event['orders'] }} {{ __('comenzi') }}</p>
                        </div>
                        <span class="ml-2 font-semibold" style="color:var(--ev-text)">{{ $currencySymbol }}{{ number_format($event['revenue'], 0) }}</span>
                    </div>
                @empty
                    <p class="ep-ev-empty">{{ __('No sales data yet') }}</p>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Chart.js Script --}}
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</x-filament-panels::page>
