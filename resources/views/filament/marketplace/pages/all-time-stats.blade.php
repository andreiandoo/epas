<x-filament-panels::page>
    @include('filament.marketplace.reports.report-styles')
    @if(!$marketplace)
        <div class="ep-rp"><div class="ep-rp-card">
            <div class="ep-rp-empty">
                <p>{{ __('No marketplace account found. Please contact support.') }}</p>
            </div>
        </div></div>
    @else
        <div class="ep-rp">
            <div>
                <a href="{{ route('filament.marketplace.pages.dashboard') }}" class="ep-rp-back">
                    <x-heroicon-o-arrow-left />
                    {{ __('Înapoi la Dashboard') }}
                </a>
            </div>

            <!-- All Time Stats -->
            <div>
                <h3 class="ep-rp-h">
                    <x-heroicon-o-chart-bar-square />
                    {{ __('All Time') }}
                </h3>
                <div class="ep-rp-kpis">
                    {{-- 1. Evenimente --}}
                    <div class="ep-rp-kpi ep-rp-kpi--icon">
                        <div class="ep-rp-kpi__ico ep-rp-kpi__ico--info"><x-heroicon-o-calendar /></div>
                        <div style="min-width:0">
                            <p class="ep-rp-kpi__label">{{ __('Evenimente') }}</p>
                            <p class="ep-rp-kpi__value">{{ number_format($stats['total_events']) }}</p>
                            <p class="ep-rp-kpi__sub ep-rp-tone-info">{{ $stats['active_events'] }} {{ __('active') }}</p>
                        </div>
                    </div>

                    {{-- 2. Clienți --}}
                    <div class="ep-rp-kpi ep-rp-kpi--icon">
                        <div class="ep-rp-kpi__ico"><x-heroicon-o-users /></div>
                        <div style="min-width:0">
                            <p class="ep-rp-kpi__label">{{ __('Clienți') }}</p>
                            <p class="ep-rp-kpi__value">{{ number_format($stats['total_customers']) }}</p>
                            <p class="ep-rp-kpi__sub">
                                {{ number_format($stats['registered_customers']) }} {{ __('înregistrați') }} · {{ number_format($stats['guest_customers']) }} {{ __('oaspeți') }}
                            </p>
                        </div>
                    </div>

                    {{-- 3. Comenzi --}}
                    <div class="ep-rp-kpi ep-rp-kpi--icon">
                        <div class="ep-rp-kpi__ico"><x-heroicon-o-shopping-cart /></div>
                        <div style="min-width:0">
                            <p class="ep-rp-kpi__label">{{ __('Comenzi') }}</p>
                            <p class="ep-rp-kpi__value">{{ number_format($stats['total_orders']) }}</p>
                            <p class="ep-rp-kpi__sub">
                                <span class="ep-rp-tone-ok">{{ number_format($stats['paid_orders']) }} {{ __('valide') }}</span>
                                @if($stats['other_orders'] > 0)
                                    · {{ number_format($stats['other_orders']) }} {{ __('altele') }}
                                @endif
                                @if($stats['today_orders'] > 0)
                                    · <span class="ep-rp-tone-info">+{{ $stats['today_orders'] }} {{ __('azi') }}</span>
                                @endif
                                @if(($stats['external_orders'] ?? 0) > 0)
                                    · <span>{{ number_format($stats['external_orders']) }} {{ __('import') }}</span>
                                @endif
                            </p>
                        </div>
                    </div>

                    {{-- 4. Încasări --}}
                    <div class="ep-rp-kpi ep-rp-kpi--icon">
                        <div class="ep-rp-kpi__ico ep-rp-kpi__ico--ok"><x-heroicon-o-banknotes /></div>
                        <div style="min-width:0">
                            <p class="ep-rp-kpi__label">{{ __('Încasări') }}</p>
                            <p class="ep-rp-kpi__value">{{ number_format($stats['total_incasari'], 2) }} <small>{{ $currency }}</small></p>
                            <p class="ep-rp-kpi__sub">
                                {{ __('Comenzi') }}: {{ number_format($stats['order_revenue'], 2) }}
                                @if($stats['service_revenue'] > 0)
                                    · {{ __('Servicii') }}: {{ number_format($stats['service_revenue'], 2) }}
                                @endif
                            </p>
                        </div>
                    </div>

                    {{-- 5. Venituri (comisioane + servicii) --}}
                    <div class="ep-rp-kpi ep-rp-kpi--icon">
                        <div class="ep-rp-kpi__ico ep-rp-kpi__ico--ok"><x-heroicon-o-currency-euro /></div>
                        <div style="min-width:0">
                            <p class="ep-rp-kpi__label">{{ __('Venituri Marketplace') }}</p>
                            <p class="ep-rp-kpi__value">{{ number_format($stats['all_time_commissions'] + $stats['service_orders_total'], 2) }} <small>{{ $currency }}</small></p>
                            <p class="ep-rp-kpi__sub">
                                {{ __('Comisioane') }}: {{ number_format($stats['all_time_commissions'], 2) }}
                                @if($stats['service_orders_total'] > 0)
                                    · {{ __('Servicii') }}: {{ number_format($stats['service_orders_total'], 2) }}
                                @endif
                            </p>
                        </div>
                    </div>

                    {{-- 6. Bilete vândute --}}
                    <div class="ep-rp-kpi ep-rp-kpi--icon">
                        <div class="ep-rp-kpi__ico"><x-heroicon-o-ticket /></div>
                        <div style="min-width:0">
                            <p class="ep-rp-kpi__label">{{ __('Bilete Total') }}</p>
                            <p class="ep-rp-kpi__value">{{ number_format($stats['total_tickets_db']) }}</p>
                            <p class="ep-rp-kpi__sub">
                                {{ number_format($stats['total_tickets']) }} {{ __('valide') }}
                                @if($stats['today_tickets'] > 0)
                                    · <span class="ep-rp-tone-info">+{{ $stats['today_tickets'] }} {{ __('azi') }}</span>
                                @endif
                                @if(($stats['external_tickets'] ?? 0) > 0)
                                    · <span>{{ number_format($stats['external_tickets']) }} {{ __('import') }}</span>
                                @endif
                            </p>
                        </div>
                    </div>

                    {{-- 7. Organizatori --}}
                    <div class="ep-rp-kpi ep-rp-kpi--icon">
                        <div class="ep-rp-kpi__ico ep-rp-kpi__ico--warn"><x-heroicon-o-user-group /></div>
                        <div style="min-width:0">
                            <p class="ep-rp-kpi__label">{{ __('Organizatori') }}</p>
                            <p class="ep-rp-kpi__value">{{ number_format($stats['total_organizers']) }}</p>
                            <p class="ep-rp-kpi__sub ep-rp-tone-ok">{{ $stats['active_organizers'] }} {{ __('activi') }}</p>
                        </div>
                    </div>

                    {{-- 8. Payouts --}}
                    <div class="ep-rp-kpi ep-rp-kpi--icon">
                        <div class="ep-rp-kpi__ico ep-rp-kpi__ico--ok"><x-heroicon-o-arrow-trending-up /></div>
                        <div style="min-width:0">
                            <p class="ep-rp-kpi__label">{{ __('Deconturi Achitate') }}</p>
                            <p class="ep-rp-kpi__value">{{ number_format($stats['completed_payouts_value'], 2) }} <small>{{ $currency }}</small></p>
                            <p class="ep-rp-kpi__sub ep-rp-tone-warn">{{ number_format($stats['pending_payouts_value'], 2) }} {{ __('în așteptare') }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Legacy (importat) vs Tixello breakdown -->
            @php
                $imp = $breakdown['imported'] ?? [];
                $tix = $breakdown['tixello'] ?? [];
                $tot = $breakdown['total'] ?? [];
                $rows = [
                    ['label' => 'Comenzi',                  'imp' => $imp['orders'] ?? 0,    'tix' => $tix['orders'] ?? 0,    'tot' => $tot['orders'] ?? 0,    'dec' => 0],
                    ['label' => 'Bilete',                   'imp' => $imp['tickets'] ?? 0,   'tix' => $tix['tickets'] ?? 0,   'tot' => $tot['tickets'] ?? 0,   'dec' => 0],
                    ['label' => 'Clienți',                  'imp' => $imp['customers'] ?? 0, 'tix' => $tix['customers'] ?? 0, 'tot' => $tot['customers'] ?? 0, 'dec' => 0],
                    ['label' => 'Încasări ('.$currency.')', 'imp' => $imp['revenue'] ?? 0,   'tix' => $tix['revenue'] ?? 0,   'tot' => $tot['revenue'] ?? 0,   'dec' => 2],
                ];
            @endphp
            <div>
                <h3 class="ep-rp-h" style="margin-bottom:4px">
                    <x-heroicon-o-scale />
                    {{ __('Importat (legacy) vs Procesat prin Tixello') }}
                </h3>
                <p class="ep-rp-lead" style="margin-bottom:10px">
                    {{ __('Coloana') }} <strong>{{ __('Total') }}</strong> = exact cifrele din cardurile de mai sus (Importat + Tixello = Total).
                    „Importat” = partea provenită din migrare (surse <code>external_import</code> / <code>legacy_import</code>);
                    „Procesat prin Tixello” = restul (Total − Importat). Notă: la Încasări, importul e doar cel legacy — importurile externe nu sunt contorizate în încasări (nici în carduri).
                </p>
                <div class="ep-rp-card ep-rp-tablewrap">
                    <table class="ep-rp-table">
                        <thead>
                            <tr>
                                <th>{{ __('Metrică') }}</th>
                                <th class="r"><span class="ep-rp-dot" style="background:#6366f1"></span>{{ __('Importat (legacy)') }}</th>
                                <th class="r"><span class="ep-rp-dot" style="background:#10b981"></span>{{ __('Procesat prin Tixello') }}</th>
                                <th class="r">{{ __('Total') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $r)
                            <tr>
                                <td class="k">{{ $r['label'] }}</td>
                                <td class="r">{{ number_format($r['imp'], $r['dec']) }}@if($r['tot'] > 0)<span class="ep-rp-muted" style="margin-left:4px;font-size:12px">({{ number_format($r['imp'] / $r['tot'] * 100, 1) }}%)</span>@endif</td>
                                <td class="r">{{ number_format($r['tix'], $r['dec']) }}@if($r['tot'] > 0)<span class="ep-rp-muted" style="margin-left:4px;font-size:12px">({{ number_format($r['tix'] / $r['tot'] * 100, 1) }}%)</span>@endif</td>
                                <td class="r t">{{ number_format($r['tot'], $r['dec']) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>
