<x-filament-panels::page>
    @php
        $r = $this->record;
        $money = fn ($v) => number_format((float) $v, 2) . ' RON';
        $dash = '—';

        $topGenre = ! empty($artistGenres) ? $artistGenres[0]['label'] : $dash;
        $top3Artists = ! empty($topArtists) ? collect($topArtists)->take(3)->pluck('name')->implode(', ') : $dash;
        $topEventGenre = ! empty($eventGenres) ? $eventGenres[0]['label'] : $dash;
        $topCity = ! empty($preferredCities) ? $preferredCities[0]['label'] : $dash;
        $topDay = ! empty($preferredDays) ? $preferredDays[0]['label'] : $dash;
        $topMonth = ! empty($preferredMonths) ? $preferredMonths[0]['label'] : $dash;

        $pts = $gamification['points'] ?? null;
        $xp = $gamification['experience'] ?? null;
        $transactions = $gamification['transactions'] ?? collect();
        $badges = $gamification['badges'] ?? collect();
        $redemptions = $gamification['redemptions'] ?? collect();

        $tone = fn ($status) => match ($status) {
            'paid', 'confirmed', 'completed', 'sent', 'valid', 'earned', 'active' => 'ok',
            'pending' => 'warn',
            'cancelled', 'expired', 'failed' => 'bad',
            'refunded', 'used' => 'info',
            default => 'mute',
        };
        $orderLabel = fn ($s) => match ($s) {
            'paid', 'confirmed', 'completed' => __('Finalizată'),
            'pending' => __('În așteptare'),
            'cancelled' => __('Anulată'),
            'expired' => __('Expirată'),
            'failed' => __('Eșuată'),
            'refunded' => __('Rambursată'),
            default => ucfirst((string) $s),
        };

        $personal = [
            [__('Telefon'), $r->phone ?: $dash],
            [__('Oraș'), $r->city ?: $dash],
            [__('Gen'), match ($r->gender) { 'male' => __('Masculin'), 'female' => __('Feminin'), 'other' => __('Altul'), default => $dash }],
            [__('Data nașterii'), $r->birth_date?->format('d.m.Y') ?? $dash],
            [__('Țară'), $r->country ?: $dash],
            [__('Adresă'), $r->address ?: $dash],
            [__('Limbă'), match ($r->locale) { 'ro' => __('Română'), 'en' => __('Engleză'), 'de' => __('Germană'), 'fr' => __('Franceză'), 'es' => __('Spaniolă'), default => $r->locale ?: $dash }],
            [__('Email verificat'), $emailVerifiedDisplay ?? 'Nu'],
            [__('Marketing'), $acceptsMarketingDisplay ? 'Da' : 'Nu'],
            [__('Ultimul login'), $r->last_login_at?->format('d.m.Y H:i') ?? __('Niciodată')],
            [__('Creat la'), $r->created_at?->format('d.m.Y H:i') ?? $dash],
            [__('Actualizat la'), $r->updated_at?->format('d.m.Y H:i') ?? $dash],
        ];

        $insightGroups = [
            [__('Tipuri eveniment'), $eventTypes],
            [__('Genuri eveniment'), $eventGenres],
            [__('Tag-uri eveniment'), $eventTags],
            [__('Tipuri locație'), $venueTypes],
            [__('Genuri muzicale (artiști)'), $artistGenres],
            [__('Top 3 zile preferate'), $preferredDays],
            [__('Orașe preferate'), $preferredCities],
            [__('Ora start preferată'), $preferredStartTimes],
            [__('Luni preferate ale anului'), $preferredMonths],
            [__('Perioadă lunară preferată'), $preferredMonthPeriods],
        ];

        $hasWeightedData = false;
        $hasPersonalData = false;
        foreach ($weightedProfileData as $items) {
            if (! empty($items)) {
                $hasWeightedData = true;
            }
            foreach ($items as $item) {
                if (($item['personal_pct'] ?? 0) > 0) {
                    $hasPersonalData = true;
                    break;
                }
            }
        }
    @endphp

    <div class="ep-cu" x-data="{ tab: 'overview' }">
        @if (! empty($profileNarrative))
            <div class="ep-cu-narr">{{ $profileNarrative }}</div>
        @endif

        {{-- KPI strip --}}
        <div class="ep-cu-kpi">
            <div>
                <div class="ep-cu-k">{{ __('Valoare (plătit)') }}</div>
                <div class="ep-cu-v">{{ $money($lifetimeStats['lifetime_value'] ?? 0) }}</div>
            </div>
            <div>
                <div class="ep-cu-k">{{ __('Comenzi') }}</div>
                <div class="ep-cu-v">{{ number_format($lifetimeStats['total_orders'] ?? 0) }}</div>
                <div class="ep-cu-hint">{{ __('Total comenzi (toate)') }}: {{ $money($lifetimeStats['all_orders_value'] ?? $lifetimeStats['lifetime_value'] ?? 0) }}</div>
            </div>
            <div>
                <div class="ep-cu-k">{{ __('Bilete') }}</div>
                <div class="ep-cu-v">{{ number_format($lifetimeStats['total_tickets'] ?? 0) }}</div>
            </div>
            <div>
                <div class="ep-cu-k">{{ __('Evenimente') }}</div>
                <div class="ep-cu-v">{{ number_format($lifetimeStats['total_events'] ?? 0) }}</div>
            </div>
            <div>
                <div class="ep-cu-k">{{ __('Medie / comandă') }}</div>
                <div class="ep-cu-v">{{ $money($orderStatusBreakdown['avg_per_order'] ?? 0) }}</div>
                <div class="ep-cu-hint">{{ $money($orderStatusBreakdown['avg_per_ticket'] ?? 0) }} / {{ __('bilet') }}</div>
            </div>
            <div>
                <div class="ep-cu-k">{{ __('Puncte') }}</div>
                <div class="ep-cu-v">{{ $pts ? number_format($pts->current_balance ?? 0) : $dash }}</div>
            </div>
        </div>

        {{-- Tabs --}}
        <nav class="ep-cu-tabs" role="tablist">
            @foreach ([
                'overview' => [__('Prezentare'), null],
                'orders' => [__('Comenzi și bilete'), count($ordersList)],
                'gamification' => [__('Gamification'), null],
                'emails' => [__('Emailuri'), count($emailLogs)],
                'prefs' => [__('Preferințe'), null],
            ] as $tabKey => [$tabLabel, $tabCount])
                <button type="button" role="tab" class="ep-cu-tab" :class="tab === '{{ $tabKey }}' ? 'on' : ''" :aria-selected="tab === '{{ $tabKey }}'" @click="tab = '{{ $tabKey }}'">
                    {{ $tabLabel }}
                    @if ($tabCount !== null)
                        <b>{{ $tabCount }}</b>
                    @endif
                </button>
            @endforeach
        </nav>

        {{-- ═══ Prezentare ═══ --}}
        <div x-show="tab === 'overview'" x-cloak>
            <div class="ep-cu-cols">
                <div class="ep-cu-main">
                    <section class="ep-cu-card">
                        <div class="ep-cu-card-h"><h2>{{ __('Comportament de cumpărare') }}</h2></div>
                        <div class="ep-cu-card-b ep-cu-tiles">
                            <div class="ep-cu-tile"><div class="ep-cu-k">{{ __('Gen muzical preferat') }}</div><div class="ep-cu-v">{{ $topGenre }}</div></div>
                            <div class="ep-cu-tile"><div class="ep-cu-k">{{ __('Top 3 artiști') }}</div><div class="ep-cu-v">{{ $top3Artists }}</div></div>
                            <div class="ep-cu-tile"><div class="ep-cu-k">{{ __('Gen eveniment preferat') }}</div><div class="ep-cu-v">{{ $topEventGenre }}</div></div>
                            <div class="ep-cu-tile"><div class="ep-cu-k">{{ __('Oraș preferat') }}</div><div class="ep-cu-v">{{ $topCity }}</div></div>
                            <div class="ep-cu-tile"><div class="ep-cu-k">{{ __('Zi preferată') }}</div><div class="ep-cu-v">{{ $topDay }}</div></div>
                            <div class="ep-cu-tile"><div class="ep-cu-k">{{ __('Lună preferată') }}</div><div class="ep-cu-v">{{ $topMonth }}</div></div>
                            <div class="ep-cu-tile">
                                <div class="ep-cu-k">{{ __('Preț / bilet') }}</div>
                                @if (($priceRange['max'] ?? 0) > 0)
                                    <div class="ep-cu-v">{{ number_format($priceRange['min'], 2) }} – {{ number_format($priceRange['max'], 2) }} RON</div>
                                    <div class="ep-cu-hint">{{ __('medie') }} {{ number_format($priceRange['avg'], 2) }} · {{ __('median') }} {{ number_format($priceRange['median'], 2) }}</div>
                                @else
                                    <div class="ep-cu-v">{{ $dash }}</div>
                                @endif
                            </div>
                            <div class="ep-cu-tile">
                                <div class="ep-cu-k">{{ __('Probleme') }}</div>
                                <div class="ep-cu-mini">
                                    @foreach ([
                                        [__('În așteptare'), $orderStatusBreakdown['pending_value'] ?? 0],
                                        [__('Anulate'), $orderStatusBreakdown['cancelled_value'] ?? 0],
                                        [__('Eșuate / expirate'), $orderStatusBreakdown['failed_value'] ?? 0],
                                        [__('Rambursări'), $orderStatusBreakdown['refund_value'] ?? 0],
                                    ] as [$pLabel, $pValue])
                                        <div class="{{ $pValue > 0 ? 'is-bad' : '' }}"><span>{{ $pLabel }}</span><span>{{ $money($pValue) }}</span></div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </section>

                    @if (! empty($monthlyChart['labels']))
                        <section class="ep-cu-card">
                            <div class="ep-cu-card-h"><h2>{{ __('Comenzi pe luni') }}, {{ $monthlyChart['year'] }}</h2></div>
                            <div class="ep-cu-card-b">
                                <div class="ep-cu-chart" wire:ignore
                                    data-chart="{{ json_encode($monthlyChart) }}"
                                    data-l-orders="{{ __('Comenzi') }}"
                                    data-l-revenue="{{ __('Venit (RON)') }}"
                                    x-data
                                    x-init="(async () => {
                                        if (! window.Chart) {
                                            await new Promise((resolve, reject) => {
                                                const s = document.createElement('script');
                                                s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js';
                                                s.onload = resolve; s.onerror = reject;
                                                document.head.appendChild(s);
                                            });
                                        }
                                        const d = JSON.parse($el.dataset.chart);
                                        const dark = document.documentElement.classList.contains('dark');
                                        const grid = dark ? 'rgba(255,255,255,.08)' : 'rgba(0,0,0,.08)';
                                        const tick = dark ? '#8b95a3' : '#6b7280';
                                        const cv = $el.querySelector('canvas');
                                        if (! cv || cv._epChart) return;
                                        cv._epChart = new Chart(cv, {
                                            type: 'bar',
                                            data: { labels: d.labels, datasets: [
                                                { label: $el.dataset.lOrders, data: d.counts, backgroundColor: 'rgba(59,130,246,.5)', borderColor: 'rgb(59,130,246)', borderWidth: 1, yAxisID: 'y', order: 2 },
                                                { label: $el.dataset.lRevenue, data: d.revenues, type: 'line', borderColor: 'rgb(34,197,94)', backgroundColor: 'rgba(34,197,94,.1)', tension: .3, fill: true, yAxisID: 'y1', order: 1 }
                                            ] },
                                            options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                                                plugins: { legend: { labels: { color: tick } } },
                                                scales: {
                                                    x: { ticks: { color: tick }, grid: { color: grid } },
                                                    y: { beginAtZero: true, position: 'left', ticks: { color: tick }, grid: { color: grid }, title: { display: true, text: $el.dataset.lOrders, color: tick } },
                                                    y1: { beginAtZero: true, position: 'right', ticks: { color: tick }, grid: { drawOnChartArea: false }, title: { display: true, text: 'RON', color: tick } }
                                                } }
                                        });
                                    })()">
                                    <canvas></canvas>
                                </div>
                            </div>
                        </section>
                    @endif
                </div>

                <div class="ep-cu-side">
                    <section class="ep-cu-card">
                        <div class="ep-cu-card-h"><h2>{{ __('Date personale') }}</h2></div>
                        <div class="ep-cu-card-b ep-cu-card-b--rows ep-cu-rows">
                            @foreach ($personal as [$fieldLabel, $fieldValue])
                                @php $missing = in_array($fieldValue, [$dash, 'Nu', __('Niciodată')], true); @endphp
                                <div class="ep-cu-row {{ $missing ? 'is-missing' : '' }}">
                                    <span>{{ $fieldLabel }}</span>
                                    <span>{{ $missing && $fieldValue === $dash ? __('lipsește') : ($fieldValue === 'Da' ? __('Da') : ($fieldValue === 'Nu' ? __('Nu') : $fieldValue)) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </section>

                    @if (! empty($attendees))
                        <section class="ep-cu-card">
                            <div class="ep-cu-card-h"><h2>{{ __('Beneficiari') }}</h2><span class="ep-cu-hint">{{ count($attendees) }}</span></div>
                            <div class="ep-cu-card-b ep-cu-card-b--rows ep-cu-rows">
                                @foreach ($attendees as $att)
                                    <div class="ep-cu-row">
                                        <span class="ep-cu-strong">{{ $att->attendee_name }}</span>
                                        <span class="ep-cu-hint">{{ $att->attendee_email ?? $dash }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endif
                </div>
            </div>
        </div>

        {{-- ═══ Comenzi și bilete ═══ --}}
        <div x-show="tab === 'orders'" x-cloak class="ep-cu-stack">
            <section class="ep-cu-card">
                <div class="ep-cu-card-h"><h2>{{ __('Comenzi') }}</h2><span class="ep-cu-hint">{{ count($ordersList) }}</span></div>
                @if (! empty($ordersList))
                    <div class="ep-cu-tw">
                        <table class="ep-cu-tb">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>{{ __('Eveniment') }}</th>
                                    <th class="r">{{ __('Total') }}</th>
                                    <th>{{ __('Stare') }}</th>
                                    <th>{{ __('Data') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($ordersList as $ord)
                                    @php $ordUrl = \App\Filament\Marketplace\Resources\OrderResource::getUrl('view', ['record' => $ord->id]); @endphp
                                    <tr class="is-link" onclick="window.location='{{ $ordUrl }}'">
                                        <td class="nw"><a href="{{ $ordUrl }}" class="ep-cu-link ep-cu-mono" onclick="event.stopPropagation()">{{ $ord->order_number ?? '#' . str_pad($ord->id, 6, '0', STR_PAD_LEFT) }}</a></td>
                                        <td><div class="ttl" title="{{ $ord->event_title }}">{{ $ord->event_title }}</div></td>
                                        <td class="r nw"><strong>{{ number_format(($ord->total_cents ?? 0) / 100, 2) }} {{ $ord->currency ?? 'RON' }}</strong></td>
                                        <td><span class="ep-cu-pill ep-cu-pill--{{ $tone($ord->status) }}">{{ $orderLabel($ord->status) }}</span></td>
                                        <td class="nw soft">{{ \Carbon\Carbon::parse($ord->created_at)->format('d.m.Y H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="ep-cu-empty">{{ __('Nu există comenzi.') }}</div>
                @endif
            </section>

            <section class="ep-cu-card">
                <div class="ep-cu-card-h"><h2>{{ __('Bilete') }}</h2><span class="ep-cu-hint">{{ count($ticketsList) }}</span></div>
                @if (! empty($ticketsList))
                    <div class="ep-cu-tw">
                        <table class="ep-cu-tb">
                            <thead>
                                <tr>
                                    <th>{{ __('Cod') }}</th>
                                    <th>{{ __('Eveniment') }}</th>
                                    <th>{{ __('Participant') }}</th>
                                    <th class="r">{{ __('Preț') }}</th>
                                    <th>{{ __('Plată') }}</th>
                                    <th>{{ __('Loc') }}</th>
                                    <th>{{ __('Stare') }}</th>
                                    <th>{{ __('Check-in') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($ticketsList as $tkt)
                                    @php $tktUrl = route('filament.marketplace.resources.tickets.view', ['record' => $tkt->id]); @endphp
                                    <tr class="is-link" onclick="window.location='{{ $tktUrl }}'">
                                        <td class="nw"><a href="{{ $tktUrl }}" class="ep-cu-link ep-cu-mono" onclick="event.stopPropagation()">{{ $tkt->code ?? $dash }}</a></td>
                                        <td>
                                            <div class="ttl" title="{{ $tkt->event_title }}">{{ $tkt->event_title }}</div>
                                            <div class="sub">{{ $tkt->ticket_type_name ?? $dash }}</div>
                                        </td>
                                        <td class="soft">{{ $tkt->attendee_name ?? $dash }}</td>
                                        <td class="r nw">{{ $tkt->price ? number_format($tkt->price, 2) . ' RON' : $dash }}</td>
                                        <td>
                                            @if ($tkt->payment_processor)
                                                <span class="ep-cu-pill ep-cu-pill--info">{{ ucfirst($tkt->payment_processor) }}</span>
                                            @else
                                                <span class="soft">{{ $dash }}</span>
                                            @endif
                                        </td>
                                        <td class="soft nw">{{ $tkt->seat_label ?? $dash }}</td>
                                        <td>
                                            <span class="ep-cu-pill ep-cu-pill--{{ $tone($tkt->status) }}">{{ match ($tkt->status) { 'valid' => __('Valid'), 'pending' => __('În așteptare'), 'cancelled' => __('Anulat'), default => ucfirst($tkt->status ?? 'N/A') } }}</span>
                                        </td>
                                        <td class="nw soft">{{ $tkt->checked_in_at ? \Carbon\Carbon::parse($tkt->checked_in_at)->format('d.m.Y H:i') : $dash }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="ep-cu-empty">{{ __('Nu există bilete.') }}</div>
                @endif
            </section>

            @if (! empty($tenantsList))
                <section class="ep-cu-card">
                    <div class="ep-cu-card-h"><h2>{{ __('Cumpărături per organizator') }}</h2></div>
                    <div class="ep-cu-tw">
                        <table class="ep-cu-tb">
                            <thead>
                                <tr>
                                    <th>{{ __('Organizator') }}</th>
                                    <th class="r">{{ __('Comenzi') }}</th>
                                    <th class="r">{{ __('Valoare (RON)') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($tenantsList as $tn)
                                    <tr>
                                        <td class="ttl">{{ $tn->name }}</td>
                                        <td class="r">{{ $tn->cnt }}</td>
                                        <td class="r">{{ number_format(($tn->total ?? 0) / 100, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        {{-- ═══ Gamification ═══ --}}
        <div x-show="tab === 'gamification'" x-cloak class="ep-cu-stack">
            <div class="ep-cu-kpi">
                @foreach ([
                    [__('Sold puncte'), number_format($pts?->current_balance ?? 0)],
                    [__('Total câștigate'), '+' . number_format($pts?->total_earned ?? 0)],
                    [__('Total cheltuite'), '-' . number_format($pts?->total_spent ?? 0)],
                    [__('Tier'), $pts?->current_tier ?? 'N/A'],
                    [__('XP total'), number_format($xp?->total_xp ?? 0)],
                    [__('Nivel'), $xp?->current_level ?? 0],
                ] as [$gLabel, $gValue])
                    <div><div class="ep-cu-k">{{ $gLabel }}</div><div class="ep-cu-v">{{ $gValue }}</div></div>
                @endforeach
            </div>

            @if ($xp)
                @php $progress = ($xp->xp_to_next_level > 0) ? min(100, ($xp->xp_in_current_level / $xp->xp_to_next_level) * 100) : 0; @endphp
                <section class="ep-cu-card">
                    <div class="ep-cu-card-h"><h2>{{ __('Progres nivel') }}</h2></div>
                    <div class="ep-cu-card-b">
                        <div class="ep-cu-row" style="border:0;padding-top:0">
                            <span>{{ __('Nivel') }} {{ $xp->current_level }} → {{ $xp->current_level + 1 }}</span>
                            <span class="ep-cu-strong">{{ $xp->xp_in_current_level ?? 0 }} / {{ $xp->xp_to_next_level ?? '?' }} XP</span>
                        </div>
                        <div class="ep-cu-progress"><span style="width: {{ $progress }}%"></span></div>
                        @if ($xp->current_level_group)
                            <div class="ep-cu-hint" style="margin-top:8px">{{ __('Grup') }}: <strong>{{ $xp->current_level_group }}</strong></div>
                        @endif
                    </div>
                </section>
            @endif

            @if ($badges->isNotEmpty())
                <section class="ep-cu-card">
                    <div class="ep-cu-card-h"><h2>{{ __('Badge-uri câștigate') }}</h2><span class="ep-cu-hint">{{ $badges->count() }}</span></div>
                    <div class="ep-cu-card-b ep-cu-badges">
                        @foreach ($badges as $cb)
                            @php
                                $badgeName = $cb->badge?->name;
                                if (is_array($badgeName)) {
                                    $badgeName = $badgeName['ro'] ?? $badgeName['en'] ?? reset($badgeName);
                                }
                            @endphp
                            <div class="ep-cu-badge">
                                <span class="ep-cu-badge-ic" @if (! $cb->badge?->icon_url && $cb->badge?->color) style="background: {{ $cb->badge->color }}" @endif>
                                    @if ($cb->badge?->icon_url)
                                        <img src="{{ $cb->badge->icon_url }}" alt="">
                                    @else
                                        <x-filament::icon icon="heroicon-o-trophy" />
                                    @endif
                                </span>
                                <div style="min-width:0">
                                    <div class="ep-cu-strong" style="font-size:13px">{{ $badgeName ?? 'Badge' }}</div>
                                    <div class="ep-cu-hint">{{ $cb->earned_at?->format('d.m.Y') ?? '' }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="ep-cu-card">
                <div class="ep-cu-card-h"><h2>{{ __('Istoric puncte (ultimele 20)') }}</h2></div>
                @if ($transactions->isNotEmpty())
                    <div class="ep-cu-tw">
                        <table class="ep-cu-tb">
                            <thead>
                                <tr>
                                    <th>{{ __('Data') }}</th>
                                    <th>{{ __('Tip') }}</th>
                                    <th class="r">{{ __('Puncte') }}</th>
                                    <th>{{ __('Descriere') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($transactions as $tx)
                                    @php
                                        $txDesc = $tx->description;
                                        if (is_array($txDesc)) {
                                            $txDesc = $txDesc['ro'] ?? $txDesc['en'] ?? reset($txDesc) ?? '-';
                                        }
                                        $txDesc = $txDesc ?: ($tx->admin_note ?? '-');
                                        $txTone = match ($tx->type) { 'earned' => 'ok', 'spent' => 'bad', 'expired' => 'warn', 'refunded' => 'info', default => 'mute' };
                                        $txLabel = match ($tx->type) {
                                            'earned' => __('Câștigate'), 'spent' => __('Cheltuite'), 'expired' => __('Expirate'),
                                            'adjusted' => __('Ajustare'), 'refunded' => __('Returnat'), default => ucfirst((string) $tx->type),
                                        };
                                    @endphp
                                    <tr>
                                        <td class="nw soft">{{ $tx->created_at?->format('d.m.Y H:i') }}</td>
                                        <td><span class="ep-cu-pill ep-cu-pill--{{ $txTone }}">{{ $txLabel }}</span></td>
                                        <td class="r {{ $tx->points >= 0 ? 'pos' : 'neg' }}">{{ $tx->points >= 0 ? '+' : '' }}{{ number_format($tx->points) }}</td>
                                        <td class="soft">{{ $txDesc }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="ep-cu-empty">{{ __('Nu există tranzacții de puncte.') }}</div>
                @endif
            </section>

            @if ($redemptions->isNotEmpty())
                <section class="ep-cu-card">
                    <div class="ep-cu-card-h"><h2>{{ __('Recompense revendicate') }}</h2></div>
                    <div class="ep-cu-tw">
                        <table class="ep-cu-tb">
                            <thead>
                                <tr>
                                    <th>{{ __('Recompensă') }}</th>
                                    <th class="r">{{ __('Puncte') }}</th>
                                    <th>{{ __('Voucher') }}</th>
                                    <th>{{ __('Stare') }}</th>
                                    <th>{{ __('Data') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($redemptions as $rd)
                                    @php
                                        $rwName = $rd->reward?->name;
                                        if (is_array($rwName)) {
                                            $rwName = $rwName['ro'] ?? $rwName['en'] ?? reset($rwName);
                                        }
                                    @endphp
                                    <tr>
                                        <td>{{ $rwName ?? 'N/A' }}</td>
                                        <td class="r neg">-{{ number_format($rd->points_spent ?? 0) }}</td>
                                        <td class="ep-cu-mono soft">{{ $rd->voucher_code ?? $dash }}</td>
                                        <td><span class="ep-cu-pill ep-cu-pill--{{ $tone($rd->status) }}">{{ ucfirst((string) $rd->status) }}</span></td>
                                        <td class="nw soft">{{ $rd->created_at?->format('d.m.Y') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        {{-- ═══ Emailuri ═══ --}}
        <div x-show="tab === 'emails'" x-cloak>
            <section class="ep-cu-card">
                <div class="ep-cu-card-h"><h2>{{ __('Istoric emailuri') }}</h2><span class="ep-cu-hint">{{ count($emailLogs) }}</span></div>
                @if (! empty($emailLogs))
                    <div class="ep-cu-tw">
                        <table class="ep-cu-tb">
                            <thead>
                                <tr>
                                    <th>{{ __('Subiect') }}</th>
                                    <th>{{ __('Șablon') }}</th>
                                    <th>{{ __('Stare') }}</th>
                                    <th>{{ __('Trimis la') }}</th>
                                    <th>{{ __('Creat la') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($emailLogs as $log)
                                    <tr>
                                        <td><div class="ttl" title="{{ $log->subject }}">{{ $log->subject }}</div></td>
                                        <td class="soft">{{ $log->template_name ?? $dash }}</td>
                                        <td>
                                            <span class="ep-cu-pill ep-cu-pill--{{ $tone($log->status) }}">{{ match ($log->status) { 'sent' => __('Trimis'), 'pending' => __('În așteptare'), 'failed' => __('Eșuat'), default => ucfirst((string) $log->status) } }}</span>
                                        </td>
                                        <td class="nw soft">{{ $log->sent_at ? \Carbon\Carbon::parse($log->sent_at)->format('d.m.Y H:i') : $dash }}</td>
                                        <td class="nw soft">{{ \Carbon\Carbon::parse($log->created_at)->format('d.m.Y H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="ep-cu-empty">{{ __('Nu s-au trimis emailuri către acest client.') }}</div>
                @endif
            </section>
        </div>

        {{-- ═══ Preferințe ═══ --}}
        <div x-show="tab === 'prefs'" x-cloak class="ep-cu-stack">
            @if (! empty($notificationPreferences))
                <section class="ep-cu-card">
                    <div class="ep-cu-card-h"><h2>{{ __('Preferințe notificări') }}</h2></div>
                    <div class="ep-cu-card-b ep-cu-card-b--rows ep-cu-rows">
                        @foreach ($notificationPreferences as $prefLabel => $prefValue)
                            <div class="ep-cu-row {{ $prefValue ? '' : 'is-missing' }}">
                                <span>{{ __(match ($prefLabel) {
                                    'Event Reminders' => 'Mementouri eveniment',
                                    'Newsletter & Offers' => 'Newsletter și oferte',
                                    'Favorite Updates' => 'Actualizări favorite',
                                    'Browsing History' => 'Istoric navigare',
                                    'Marketing Cookies' => 'Cookie-uri marketing',
                                    default => $prefLabel,
                                }) }}</span>
                                <span>{{ $prefValue ? __('Da') : __('Nu') }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <div class="ep-cu-grid3">
                @foreach ($insightGroups as [$igTitle, $igItems])
                    <section class="ep-cu-card">
                        <div class="ep-cu-card-h"><h2>{{ $igTitle }}</h2></div>
                        <div class="ep-cu-card-b ep-cu-card-b--rows">
                            @if (! empty($igItems))
                                <ul class="ep-cu-list">
                                    @foreach ($igItems as $item)
                                        <li>
                                            <span>{{ $item['label'] }}</span>
                                            <span class="n">({{ $item['count'] }}) <strong>{{ $item['percentage'] }}%</strong></span>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <div class="ep-cu-hint" style="padding:10px 0">{{ __('Fără date.') }}</div>
                            @endif
                        </div>
                    </section>
                @endforeach

                <section class="ep-cu-card">
                    <div class="ep-cu-card-h"><h2>{{ __('Top artiști') }}</h2></div>
                    <div class="ep-cu-card-b ep-cu-card-b--rows">
                        @if (! empty($topArtists))
                            <ul class="ep-cu-list">
                                @foreach ($topArtists as $a)
                                    <li><span>{{ $a->name }}</span><span class="ep-cu-pill ep-cu-pill--mute">{{ $a->cnt }}</span></li>
                                @endforeach
                            </ul>
                        @else
                            <div class="ep-cu-hint" style="padding:10px 0">{{ __('Fără date.') }}</div>
                        @endif
                    </div>
                </section>
            </div>

            @if (! empty($recentEvents))
                <section class="ep-cu-card">
                    <div class="ep-cu-card-h"><h2>{{ __('Evenimente recente') }}</h2></div>
                    <div class="ep-cu-card-b ep-cu-card-b--rows">
                        <ul class="ep-cu-list">
                            @foreach ($recentEvents as $ev)
                                <li>
                                    <span>{{ $ev->title }}</span>
                                    <a href="{{ route('filament.marketplace.resources.events.edit', ['record' => $ev->id]) }}" class="ep-cu-link" style="font-size:12px">{{ __('Deschide') }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif

            {{-- Weighted profile (orders 50% + favorites 30% + personal 20%) --}}
            @if ($hasWeightedData)
                <div class="ep-cu-note">
                    <strong>{{ __('Profil ponderat (comenzi 50% + favorite 30% + selecții personale 20%)') }}</strong><br>
                    {{ __('Scorurile combină datele din comenzi, favorite/watchlist și selecțiile personale ale clientului.') }}
                </div>
                <div class="ep-cu-grid3">
                    @foreach ([
                        'event_types' => __('Tipuri eveniment'),
                        'event_genres' => __('Genuri eveniment'),
                        'artist_genres' => __('Genuri muzicale'),
                        'venue_types' => __('Tipuri locație'),
                        'cities' => __('Orașe'),
                    ] as $wpKey => $wpLabel)
                        @if (! empty($weightedProfileData[$wpKey]))
                            <section class="ep-cu-card">
                                <div class="ep-cu-card-h"><h2>{{ $wpLabel }}</h2></div>
                                <div class="ep-cu-card-b">
                                    <table class="ep-cu-wtable">
                                        <thead>
                                            <tr>
                                                <th>{{ __('Categorie') }}</th>
                                                <th title="{{ __('Din comenzi') }}">{{ __('Cmd') }}%</th>
                                                <th title="{{ __('Din favorite') }}">{{ __('Fav') }}%</th>
                                                @if ($hasPersonalData)
                                                    <th title="{{ __('Selecții personale') }}">{{ __('Pers') }}%</th>
                                                @endif
                                                <th title="{{ __('Scor ponderat') }}">{{ __('Scor') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach (array_slice($weightedProfileData[$wpKey], 0, 7) as $wpItem)
                                                <tr>
                                                    <td>{{ $wpItem['label'] }}</td>
                                                    <td>{{ $wpItem['order_pct'] }}%</td>
                                                    <td>{{ $wpItem['fav_pct'] }}%</td>
                                                    @if ($hasPersonalData)
                                                        <td>{{ $wpItem['personal_pct'] ?? 0 }}%</td>
                                                    @endif
                                                    <td>{{ $wpItem['weighted'] }}%</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
