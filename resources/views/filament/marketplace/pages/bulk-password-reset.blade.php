<x-filament-panels::page>
    @include('filament.marketplace.pages.c6-styles')
    <div class="ep-c6">
        @php
            $segments = [
                ['label' => 'Clienți (cu parolă)', 'desc' => 'Conturi înregistrate cu parolă setată', 'count' => $customerCount, 'campaign' => $customerCampaign, 'icon' => 'heroicon-o-users'],
                ['label' => 'Guests (fără parolă)', 'desc' => 'Au cumpărat bilete fără cont — primesc invitație să-și seteze parola', 'count' => $guestCount, 'campaign' => $guestCampaign, 'icon' => 'heroicon-o-user'],
                ['label' => 'Useri WordPress', 'desc' => 'Importați din WP cu hash phpass — primesc link de setare parolă nouă', 'count' => $wpUserCount, 'campaign' => $wpUserCampaign, 'icon' => 'heroicon-o-arrow-path'],
                ['label' => 'Organizatori', 'desc' => 'Conturi organizatori cu parolă', 'count' => $organizerCount, 'campaign' => $organizerCampaign, 'icon' => 'heroicon-o-building-office'],
            ];
        @endphp

        <div class="c6-seg">
            @foreach($segments as $seg)
                @php
                    $camp = $seg['campaign'];
                    $statusTone = $camp ? match($camp->status) {
                        'sending' => 'info',
                        'paused' => 'warn',
                        'completed' => 'ok',
                        'failed' => 'bad',
                        default => 'mute',
                    } : null;
                @endphp
                <div class="c6-card c6-seg-card">
                    <div class="c6-seg-head">
                        <div class="c6-av"><x-dynamic-component :component="$seg['icon']" /></div>
                        <div class="c6-main">
                            <div class="c6-title" style="font-size:15px;font-weight:600">{{ $seg['label'] }}</div>
                            <div class="c6-sub">{{ $seg['desc'] }}</div>
                        </div>
                        <div class="c6-seg-count c6-num">{{ number_format($seg['count']) }}<small>conturi</small></div>
                    </div>

                    <div style="margin-top:14px;border-top:1px solid var(--c-line);padding-top:10px">
                        @if($camp)
                            <div class="c6-kv">
                                <span>{{ __('Status:') }}</span>
                                <span class="c6-pill c6-pill--{{ $statusTone }}">
                                    {{ match($camp->status) {
                                        'sending' => 'Se trimite...',
                                        'paused' => 'Pauză',
                                        'completed' => 'Finalizat',
                                        'failed' => 'Eșuat',
                                        default => 'Ciornă',
                                    } }}
                                </span>
                            </div>
                            <div class="c6-kv">
                                <span>{{ __('Trimise:') }}</span>
                                <strong class="c6-num">{{ number_format($camp->sent_count) }} / {{ number_format($camp->total_recipients) }}</strong>
                            </div>
                            @if($camp->failed_count > 0)
                                <div class="c6-kv c6-kv--bad">
                                    <span>{{ __('Eșuate:') }}</span>
                                    <strong class="c6-num">{{ number_format($camp->failed_count) }}</strong>
                                </div>
                            @endif

                            @php
                                $total = max($camp->total_recipients, 1);
                                $progress = round(($camp->sent_count + $camp->failed_count) / $total * 100, 1);
                            @endphp
                            <div class="c6-bar c6-bar--{{ $statusTone }}"><div style="width: {{ $progress }}%"></div></div>
                            <div class="c6-foot c6-num" style="display:flex;justify-content:space-between;gap:8px">
                                <span>
                                    @if($camp->started_at)
                                        Pornit: {{ \App\Support\MarketplaceTz::fmt($camp->started_at, 'd.m.Y H:i', fallback: '') }}
                                    @endif
                                    @if($camp->completed_at)
                                        &middot; Finalizat: {{ \App\Support\MarketplaceTz::fmt($camp->completed_at, 'd.m.Y H:i', fallback: '') }}
                                    @endif
                                </span>
                                <span>{{ $progress }}%</span>
                            </div>
                        @else
                            <p class="c6-sub" style="margin:0;font-size:13px">{{ __('Nicio campanie pornită încă.') }}</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Template-uri email --}}
        <div class="c6-card" style="margin-top:16px;padding:14px 18px;font-size:13px">
            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 16px">
                <span style="font-weight:500;color:var(--c-text)">{{ __('Template-uri email:') }}</span>
                <a href="/marketplace/email-templates" class="c6-link">{{ __('Editează template-urile de email →') }}</a>
            </div>
            <p class="c6-foot" style="margin-top:8px">{{ __('Toate segmentele de clienți folosesc template-ul') }} <code class="c6-code">bulk_password_reset_customer</code>{{ __('. Organizatorii:') }} <code class="c6-code">bulk_password_reset_organizer</code>.</p>
        </div>
    </div>
</x-filament-panels::page>
