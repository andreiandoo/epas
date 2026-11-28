<x-filament-panels::page>
    @php
        $o = $this->record;
        $currency = $o->currency ?: 'RON';
        $money = fn ($v) => number_format((float) $v, 2, ',', '.') . ' ' . $currency;
        $isEmail = $o->service_type === 'email';
        $isTracking = $o->service_type === \App\Models\ServiceOrder::TYPE_TRACKING;
        $vatRate = (float) ($o->config['vat_rate'] ?? 0);
        $vatLabel = $vatRate > 0 ? 'TVA (' . rtrim(rtrim(number_format($vatRate, 2), '0'), '.') . '%)' : 'TVA';
        [$payLabel, $payTone] = $this->paymentPill();
        $ro = fn ($dt) => $dt ? $dt->copy()->setTimezone('Europe/Bucharest')->format('d.m.Y H:i') . ' (RO)' : null;

        // History: same values as before (email shows scheduled / executed).
        if ($isEmail && $o->scheduled_at) {
            $startLabel = __('Programat');
            $startVal = $ro($o->scheduled_at);
        } else {
            $startLabel = __('Serviciu început');
            $startVal = $o->service_start_date?->format('d.m.Y');
        }
        if ($isEmail && $o->executed_at) {
            $endLabel = __('Executat');
            $endVal = $ro($o->executed_at);
        } else {
            $endLabel = __('Se încheie');
            $endVal = $o->service_end_date?->format('d.m.Y');
        }
        $createdVal = \App\Support\MarketplaceTz::fmt($o->created_at, 'd.m.Y H:i', fallback: '-');

        $pixels = $isTracking ? $this->trackingRows() : [];
        $missing = collect($pixels)->where('pixel', '')->count();
        $stats = $isEmail ? $this->emailStats() : null;
        $configJson = $o->config ? json_encode($o->config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '-';
    @endphp

    @include('filament.marketplace.service-orders.styles')

    <div class="ep-so">
        <div class="ep-so-cols">
            <div class="ep-so-main">
                <section class="ep-so-card">
                    <div class="ep-so-card-h"><h2>{{ __('Ce s-a comandat') }}</h2></div>
                    <div class="ep-so-card-b">
                        @foreach ($this->orderedRows() as [$k, $v])
                            <div class="ep-so-row"><span>{{ $k }}</span><span class="ep-so-val">{{ $v }}</span></div>
                        @endforeach
                    </div>
                </section>

                @if ($isTracking)
                    <section class="ep-so-card">
                        <div class="ep-so-card-h">
                            <h2>{{ __('Pixeli') }}</h2>
                            @if ($pixels)
                                @if ($missing > 0)
                                    <span class="ep-so-pill ep-so-pill--warn ep-so-push">{{ $missing }} {{ __('lipsă') }}</span>
                                @else
                                    <span class="ep-so-pill ep-so-pill--ok ep-so-push">{{ __('Complet') }}</span>
                                @endif
                            @endif
                        </div>
                        @if ($pixels)
                            <div class="ep-so-scroll">
                                <table class="ep-so-tb">
                                    <thead>
                                        <tr>
                                            <th>{{ __('Platformă') }}</th>
                                            <th>{{ __('Provider') }}</th>
                                            <th>{{ __('Pixel ID') }}</th>
                                            <th>{{ __('Stare') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($pixels as $p)
                                            <tr>
                                                <td>{{ $p['platform'] }}</td>
                                                <td class="ep-so-hint">{{ $p['provider'] }}</td>
                                                <td>
                                                    @if ($p['pixel'] !== '')
                                                        <span class="ep-so-mono">{{ $p['pixel'] }}</span>
                                                    @else
                                                        <span class="ep-so-hint">—</span>
                                                    @endif
                                                </td>
                                                <td><span class="ep-so-pill ep-so-pill--{{ $p['tone'] }}">{{ $p['state'] }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="ep-so-card-b ep-so-hint">{{ __('Nicio platformă selectată în config-ul comenzii.') }}</div>
                        @endif
                    </section>
                @endif

                @if ($isEmail)
                    <section class="ep-so-card">
                        <div class="ep-so-card-h">
                            <h2>{{ __('Statistici campanie email') }}</h2>
                            @if ($stats)
                                <span class="ep-so-pill ep-so-pill--{{ $stats['status'][1] }} ep-so-push">{{ $stats['status'][0] }}</span>
                            @endif
                        </div>
                        <div class="ep-so-card-b">
                            @if ($stats)
                                <div class="ep-so-tiles">
                                    <div class="ep-so-tile"><div class="ep-so-k">{{ __('Destinatari') }}</div><div class="ep-so-v">{{ number_format($stats['total'], 0, ',', '.') }}</div></div>
                                    <div class="ep-so-tile"><div class="ep-so-k">{{ __('Trimise') }}</div><div class="ep-so-v">{{ number_format($stats['sent'], 0, ',', '.') }}</div></div>
                                    <div class="ep-so-tile"><div class="ep-so-k">{{ __('Deschise') }} ({{ $stats['open_rate'] }})</div><div class="ep-so-v">{{ number_format($stats['opened'], 0, ',', '.') }}</div></div>
                                    <div class="ep-so-tile"><div class="ep-so-k">{{ __('Click-uri') }} ({{ $stats['click_rate'] }})</div><div class="ep-so-v">{{ number_format($stats['clicked'], 0, ',', '.') }}</div></div>
                                    <div class="ep-so-tile"><div class="ep-so-k">{{ __('Eșuate') }}</div><div class="ep-so-v">{{ number_format($stats['failed'], 0, ',', '.') }}</div></div>
                                    <div class="ep-so-tile"><div class="ep-so-k">{{ __('Dezabonări') }}</div><div class="ep-so-v">{{ number_format($stats['unsub'], 0, ',', '.') }}</div></div>
                                    <div class="ep-so-tile"><div class="ep-so-k">{{ __('Stare newsletter') }}</div><div class="ep-so-v"><span class="ep-so-pill ep-so-pill--{{ $stats['status'][1] }}">{{ $stats['status'][0] }}</span></div></div>
                                </div>
                            @else
                                <div class="ep-so-hint">{{ __('Niciun newsletter asociat încă.') }}</div>
                            @endif
                        </div>
                    </section>
                @endif

                <details class="ep-so-card ep-so-fold">
                    <summary class="ep-so-card-h"><h2>{{ __('Configurare') }}</h2><span class="ep-so-hint ep-so-push">JSON</span></summary>
                    <div class="ep-so-card-b"><pre class="ep-so-pre">{{ $configJson }}</pre></div>
                </details>

                <details class="ep-so-card ep-so-fold">
                    <summary class="ep-so-card-h"><h2>{{ __('Note admin') }}</h2></summary>
                    <div class="ep-so-card-b">
                        @if (filled($o->admin_notes))
                            <div class="ep-so-notes">{{ $o->admin_notes }}</div>
                        @else
                            <div class="ep-so-hint">—</div>
                        @endif
                    </div>
                </details>
            </div>

            <div class="ep-so-side">
                <section class="ep-so-card">
                    <div class="ep-so-card-h">
                        <h2>{{ __('Bani') }}</h2>
                        <span class="ep-so-pill ep-so-pill--{{ $payTone }} ep-so-push">{{ $payLabel }}</span>
                    </div>
                    <div class="ep-so-card-b ep-so-tight">
                        <div class="ep-so-row"><span>{{ __('Subtotal (fără TVA)') }}</span><span class="ep-so-val">{{ $money($o->subtotal) }}</span></div>
                        <div class="ep-so-row"><span>{{ $vatLabel }}</span><span class="ep-so-val">{{ $money($o->tax) }}</span></div>
                        <div class="ep-so-row ep-so-total"><span>{{ __('Total') }}</span><span class="ep-so-val">{{ $money($o->total) }}</span></div>
                    </div>
                </section>

                <section class="ep-so-card">
                    <div class="ep-so-card-h"><h2>{{ __('Istoric') }}</h2></div>
                    <div class="ep-so-hist">
                        <div class="ep-so-ev"><span class="ep-so-dot ep-so-dot--on"></span><div>{{ $startLabel }}<div class="ep-so-hint">{{ $startVal ?: '-' }}</div></div></div>
                        <div class="ep-so-ev"><span class="ep-so-dot"></span><div>{{ $endLabel }}<div class="ep-so-hint">{{ $endVal ?: '-' }}</div></div></div>
                        <div class="ep-so-ev"><span class="ep-so-dot"></span><div>{{ __('Comandă creată') }}<div class="ep-so-hint">{{ $createdVal }}</div></div></div>
                    </div>
                </section>
            </div>
        </div>
    </div>
</x-filament-panels::page>
