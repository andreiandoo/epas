<x-filament-panels::page>
    @php
        $eventContext = $this->getEventContext();
        $ticketTypesData = $this->getTicketTypesData();

        // Get financial breakdown with proper calculations based on mode
        $financials = $this->getFinancialBreakdown();
        $customerPaymentTotal = $financials['customer_payment_total'];
        $netOrganizerRevenue = $financials['organizer_base_revenue'];
        $totalCommissions = $financials['total_commission'];
        $commissionRate = $financials['commission_rate'];
        $commissionMode = $financials['commission_mode'];

        $totalTicketsSold = $this->getTotalTicketsSold();
        $totalCapacity = $this->getTotalCapacity();
        $orderStats = $this->getOrderStats();
        $ticketMetrics = $this->getTicketMetrics();
        $dailySalesData = $this->getDailySalesData();
        $pageAnalytics = $this->getPageAnalytics();

        $occupancy = $totalCapacity > 0 ? round(($totalTicketsSold / $totalCapacity) * 100, 1) : 0;
        $totalViews = $pageAnalytics['total_views'] ?? 0;
        $commissionModeLabel = $commissionMode === 'included' ? __('inclus în preț') : __('peste preț');
        $statsCurrency = collect($ticketTypesData)->pluck('currency')->filter()->first() ?? 'RON';
    @endphp

    @include('filament.marketplace.event-pages.styles')

    <div class="ep-ev space-y-4">
        {{-- Event Header --}}
        <div class="ep-ev-card">
            <div class="ep-ev-head">
                <div class="min-w-0">
                    <h1 class="ep-ev-title">{{ $eventContext['title'] }}</h1>
                    <div class="ep-ev-meta">
                        @if($eventContext['venue_name'] || $eventContext['city_name'])
                            <span>
                                <x-heroicon-o-map-pin />
                                <span>
                                    @if($eventContext['venue_name']){{ $eventContext['venue_name'] }}@endif
                                    @if($eventContext['venue_name'] && $eventContext['city_name']), @endif
                                    @if($eventContext['city_name']){{ $eventContext['city_name'] }}@endif
                                </span>
                            </span>
                        @endif
                        @if($eventContext['event_date'])
                            <span>
                                <x-heroicon-o-calendar />
                                <span>{{ $eventContext['event_date'] }}</span>
                            </span>
                        @endif
                    </div>
                    @if(count($eventContext['artists']) > 0)
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach($eventContext['artists'] as $artist)
                                <span class="ep-ev-pill ep-ev-pill--mute">{{ $artist }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
                <span class="ep-ev-pill {{ $eventContext['is_cancelled'] ? 'ep-ev-pill--bad' : ($eventContext['is_sold_out'] ? 'ep-ev-pill--warn' : 'ep-ev-pill--ok') }}"><i></i>
                    @if($eventContext['is_cancelled'])
                        {{ __('Anulat') }}
                    @elseif($eventContext['is_sold_out'])
                        {{ __('Sold Out') }}
                    @else
                        {{ $eventContext['status'] }}
                    @endif
                </span>
            </div>
        </div>

        {{-- Stats Cards - Row 1: Financial --}}
        <div class="ep-ev-kpis">
            <div class="ep-ev-kpi">
                <div class="ep-ev-kpi-l">{{ __('Încasări clienți') }}</div>
                <div class="ep-ev-kpi-v">{{ number_format($customerPaymentTotal, 2) }} {{ $statsCurrency }}</div>
                @if($commissionMode === 'added_on_top')
                    <div class="ep-ev-kpi-n">{{ __('include comision') }} {{ number_format($commissionRate, 1) }}%</div>
                @endif
            </div>
            <div class="ep-ev-kpi">
                <div class="ep-ev-kpi-l">{{ __('Comisioane') }}</div>
                <div class="ep-ev-kpi-v">{{ number_format($totalCommissions, 2) }} {{ $statsCurrency }}</div>
                <div class="ep-ev-kpi-n">{{ number_format($commissionRate, 1) }}% ({{ $commissionMode === 'included' ? __('inclus în preț') : __('peste preț') }})</div>
            </div>
            <div class="ep-ev-kpi">
                <div class="ep-ev-kpi-l">{{ __('Net organizator') }}</div>
                <div class="ep-ev-kpi-v">{{ number_format($netOrganizerRevenue, 2) }} {{ $statsCurrency }}</div>
            </div>
            <div class="ep-ev-kpi">
                <div class="ep-ev-kpi-l">{{ __('Vizualizări') }}</div>
                <div class="ep-ev-kpi-v">{{ number_format($totalViews) }}</div>
            </div>
        </div>

        {{-- Stats Cards - Row 2: Sales & Orders --}}
        <div class="ep-ev-kpis">
            <div class="ep-ev-kpi">
                <div class="ep-ev-kpi-l">{{ __('Bilete vândute') }}</div>
                <div class="ep-ev-kpi-v">{{ number_format($totalTicketsSold) }}</div>
            </div>
            <div class="ep-ev-kpi">
                <div class="ep-ev-kpi-l">{{ __('Grad ocupare') }}</div>
                <div class="ep-ev-kpi-v">{{ $occupancy }}%</div>
                <div class="ep-ev-bar {{ $occupancy >= 80 ? 'ep-ev-bar--ok' : ($occupancy >= 50 ? 'ep-ev-bar--warn' : 'ep-ev-bar--info') }}">
                    <div style="width: {{ min($occupancy, 100) }}%"></div>
                </div>
            </div>
            <div class="ep-ev-kpi">
                <div class="ep-ev-kpi-l">{{ __('Comenzi totale') }}</div>
                <div class="ep-ev-kpi-v">{{ number_format($orderStats['total']) }}</div>
            </div>
            <div class="ep-ev-kpi">
                <div class="ep-ev-kpi-l">{{ __('Comenzi finalizate') }}</div>
                <div class="ep-ev-kpi-v">{{ number_format($orderStats['paid']) }}</div>
            </div>
        </div>

        {{-- Order Status Breakdown --}}
        <div class="ep-ev-card">
            <div class="ep-ev-card-h"><h2 class="ep-ev-card-t">{{ __('Status comenzi') }}</h2></div>

            <div class="ep-ev-kpis ep-ev-kpis--7">
                <div class="ep-ev-kpi ep-ev-kpi--fill">
                    <div class="ep-ev-kpi-l">{{ __('Total') }}</div>
                    <div class="ep-ev-kpi-v">{{ $orderStats['total'] }}</div>
                </div>
                <div class="ep-ev-kpi ep-ev-kpi--fill">
                    <div class="ep-ev-kpi-l">{{ __('Finalizate') }}</div>
                    <div class="ep-ev-kpi-v ep-ev-ok">{{ $orderStats['paid'] }}</div>
                </div>
                <div class="ep-ev-kpi ep-ev-kpi--fill">
                    <div class="ep-ev-kpi-l">{{ __('În așteptare') }}</div>
                    <div class="ep-ev-kpi-v ep-ev-warn">{{ $orderStats['pending'] }}</div>
                </div>
                <div class="ep-ev-kpi ep-ev-kpi--fill">
                    <div class="ep-ev-kpi-l">{{ __('Anulate') }}</div>
                    <div class="ep-ev-kpi-v ep-ev-bad">{{ $orderStats['cancelled'] }}</div>
                </div>
                <div class="ep-ev-kpi ep-ev-kpi--fill">
                    <div class="ep-ev-kpi-l">{{ __('Returnate') }}</div>
                    <div class="ep-ev-kpi-v ep-ev-warn">{{ $orderStats['refunded'] }}</div>
                </div>
                <div class="ep-ev-kpi ep-ev-kpi--fill">
                    <div class="ep-ev-kpi-l">{{ __('Eșuate') }}</div>
                    <div class="ep-ev-kpi-v ep-ev-bad">{{ $orderStats['failed'] ?? 0 }}</div>
                </div>
                <div class="ep-ev-kpi ep-ev-kpi--fill">
                    <div class="ep-ev-kpi-l">{{ __('Expirate') }}</div>
                    <div class="ep-ev-kpi-v ep-ev-mute">{{ $orderStats['expired'] ?? 0 }}</div>
                </div>
            </div>

            @if($orderStats['total'] > 0)
                @php
                    $completedRate = round(($orderStats['paid'] / $orderStats['total']) * 100, 1);
                    $notCompletedCount = $orderStats['total'] - $orderStats['paid'];
                @endphp
                <div class="ep-ev-foot">
                    <div class="ep-ev-row">
                        <span>{{ __('Rată de finalizare') }}</span>
                        <span class="font-semibold {{ $completedRate >= 70 ? 'ep-ev-ok' : ($completedRate >= 40 ? 'ep-ev-warn' : 'ep-ev-bad') }}">
                            {{ $completedRate }}% ({{ $orderStats['paid'] }} {{ __('din') }} {{ $orderStats['total'] }})
                        </span>
                    </div>
                    <div class="ep-ev-bar {{ $completedRate >= 70 ? 'ep-ev-bar--ok' : ($completedRate >= 40 ? 'ep-ev-bar--warn' : 'ep-ev-bar--bad') }}">
                        <div style="width: {{ $completedRate }}%"></div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Ticket Status Metrics --}}
        <div class="ep-ev-card">
            <div class="ep-ev-card-h"><h2 class="ep-ev-card-t">{{ __('Status bilete') }}</h2></div>

            <div class="ep-ev-kpis ep-ev-kpis--5">
                <div class="ep-ev-kpi ep-ev-kpi--fill">
                    <div class="ep-ev-kpi-l">{{ __('Total emise') }}</div>
                    <div class="ep-ev-kpi-v">{{ $ticketMetrics['total_issued'] }}</div>
                </div>
                <div class="ep-ev-kpi ep-ev-kpi--fill">
                    <div class="ep-ev-kpi-l">{{ __('Valide') }}</div>
                    <div class="ep-ev-kpi-v ep-ev-ok">{{ $ticketMetrics['valid'] }}</div>
                </div>
                <div class="ep-ev-kpi ep-ev-kpi--fill">
                    <div class="ep-ev-kpi-l">{{ __('Check-in') }}</div>
                    <div class="ep-ev-kpi-v ep-ev-info">{{ $ticketMetrics['used'] }}</div>
                </div>
                <div class="ep-ev-kpi ep-ev-kpi--fill">
                    <div class="ep-ev-kpi-l">{{ __('Anulate') }}</div>
                    <div class="ep-ev-kpi-v ep-ev-bad">{{ $ticketMetrics['cancelled'] }}</div>
                </div>
                <div class="ep-ev-kpi ep-ev-kpi--fill">
                    <div class="ep-ev-kpi-l">{{ __('Void') }}</div>
                    <div class="ep-ev-kpi-v ep-ev-mute">{{ $ticketMetrics['void'] }}</div>
                </div>
            </div>

            @if($ticketMetrics['total_issued'] > 0)
                <div class="ep-ev-foot">
                    <div class="ep-ev-row">
                        <span>{{ __('Rată check-in') }}</span>
                        <span class="font-semibold {{ $ticketMetrics['checkin_rate'] >= 70 ? 'ep-ev-ok' : ($ticketMetrics['checkin_rate'] >= 40 ? 'ep-ev-warn' : 'ep-ev-info') }}">
                            {{ $ticketMetrics['checkin_rate'] }}% ({{ $ticketMetrics['used'] }} {{ __('din') }} {{ $ticketMetrics['valid'] + $ticketMetrics['used'] }})
                        </span>
                    </div>
                    <div class="ep-ev-bar {{ $ticketMetrics['checkin_rate'] >= 70 ? 'ep-ev-bar--ok' : ($ticketMetrics['checkin_rate'] >= 40 ? 'ep-ev-bar--warn' : 'ep-ev-bar--info') }}">
                        <div style="width: {{ $ticketMetrics['checkin_rate'] }}%"></div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Ticket Types Performance --}}
        <div class="ep-ev-card">
            <div class="ep-ev-card-h"><h2 class="ep-ev-card-t">{{ __('Ticket Types Performance') }}</h2></div>

            @if(count($ticketTypesData) > 0)
                <div class="ep-ev-list">
                    @foreach($ticketTypesData as $ticket)
                        <div style="padding:12px 0;">
                            <div class="ep-ev-row">
                                <div class="font-medium" style="color:var(--ev-text)">{{ $ticket['name'] }}</div>
                                <div>{{ number_format($ticket['price']) }} {{ $ticket['currency'] }}</div>
                            </div>

                            {{-- Progress Bar --}}
                            <div class="ep-ev-bar {{ $ticket['percentage'] >= 80 ? 'ep-ev-bar--bad' : ($ticket['percentage'] >= 50 ? 'ep-ev-bar--warn' : 'ep-ev-bar--ok') }}">
                                <div style="width: {{ min($ticket['percentage'], 100) }}%"></div>
                            </div>

                            <div class="ep-ev-row" style="margin-top:8px;">
                                <span>{{ $ticket['sold'] }} / {{ $ticket['total'] }} {{ __('vândute') }} ({{ $ticket['percentage'] }}%)</span>
                                <span class="font-medium" style="color:var(--ev-text)">{{ number_format($ticket['revenue'], 2) }} {{ $ticket['currency'] }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="ep-ev-empty">{{ __('No ticket types configured.') }}</p>
            @endif
        </div>

        {{-- Sales Chart --}}
        <div class="ep-ev-card">
            <div class="ep-ev-card-h"><h2 class="ep-ev-card-t">{{ __('Daily Sales (Last 30 Days)') }}</h2></div>

            <div style="height: 300px;">
                <canvas id="salesChart"></canvas>
            </div>
        </div>

        {{-- Page Analytics --}}
        @if($pageAnalytics['available'] ?? false)
            <div class="ep-ev-card">
                <div class="ep-ev-card-h"><h2 class="ep-ev-card-t">{{ __('Page Analytics') }}</h2></div>

                <div class="ep-ev-kpis ep-ev-kpis--3" style="margin-bottom:16px;">
                    <div class="ep-ev-kpi ep-ev-kpi--fill">
                        <div class="ep-ev-kpi-l">{{ __('Total Views') }}</div>
                        <div class="ep-ev-kpi-v">{{ number_format($pageAnalytics['total_views'] ?? 0) }}</div>
                    </div>
                    <div class="ep-ev-kpi ep-ev-kpi--fill">
                        <div class="ep-ev-kpi-l">{{ __('Unique Sessions') }}</div>
                        <div class="ep-ev-kpi-v">{{ number_format($pageAnalytics['unique_sessions'] ?? 0) }}</div>
                    </div>
                </div>

                @if(!empty($pageAnalytics['top_sources']))
                    <div>
                        <h3 class="ep-ev-label">{{ __('Traffic Sources') }}</h3>
                        <div class="ep-ev-list">
                            @foreach($pageAnalytics['top_sources'] as $source => $count)
                                <div class="ep-ev-list-i">
                                    <span style="color:var(--ev-text)">{{ $source }}</span>
                                    <span class="ep-ev-mute">{{ $count }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </div>

    @push('scripts')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.6/dist/chart.umd.min.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const ctx = document.getElementById('salesChart');
                if (ctx) {
                    const chartData = @json($dailySalesData);

                    new Chart(ctx, {
                        type: 'bar',
                        data: chartData,
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: {
                                x: {
                                    stacked: true,
                                    grid: {
                                        display: false
                                    }
                                },
                                y: {
                                    stacked: true,
                                    beginAtZero: true,
                                    ticks: {
                                        stepSize: 1
                                    }
                                }
                            },
                            plugins: {
                                legend: {
                                    position: 'bottom'
                                }
                            }
                        }
                    });
                }
            });
        </script>
    @endpush
</x-filament-panels::page>
