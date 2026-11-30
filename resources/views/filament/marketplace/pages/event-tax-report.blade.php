<x-filament-panels::page>
    @include('filament.marketplace.reports.report-styles')
    <div class="ep-rp">
        {{-- Event Summary --}}
        <div class="ep-rp-card">
            <div class="ep-rp-card__body">
                <div class="ep-rp-row__top">
                    <div>
                        <h2 class="ep-rp-card__title" style="font-size:18px">{{ $taxReport['event']['title'] }}</h2>
                        <p class="ep-rp-row__meta">{{ $taxReport['event']['date'] }} &middot; {{ $taxReport['event']['venue'] }}</p>
                        <p class="ep-rp-row__meta">{{ $taxReport['event']['location'] }}</p>
                    </div>
                    <span class="ep-rp-pill {{ $taxReport['event']['status'] === 'upcoming' ? 'ep-rp-pill--ok' : 'ep-rp-pill--mute' }}">
                        {{ ucfirst($taxReport['event']['status']) }}
                    </span>
                </div>
            </div>
        </div>

        {{-- Financial Summary --}}
        <div class="ep-rp-kpis ep-rp-kpis--4">
            <div class="ep-rp-kpi">
                <p class="ep-rp-kpi__label">{{ __('Estimated Revenue') }}</p>
                <p class="ep-rp-kpi__value">{{ number_format($taxReport['estimated_revenue'], 2) }} <small>RON</small></p>
            </div>
            <div class="ep-rp-kpi">
                <p class="ep-rp-kpi__label">{{ __('Total Taxes') }}</p>
                <p class="ep-rp-kpi__value ep-rp-tone-warn">{{ number_format($taxReport['total_tax'], 2) }} <small>RON</small></p>
            </div>
            <div class="ep-rp-kpi">
                <p class="ep-rp-kpi__label">{{ __('Effective Tax Rate') }}</p>
                <p class="ep-rp-kpi__value">{{ $taxReport['effective_tax_rate'] }}%</p>
            </div>
            <div class="ep-rp-kpi">
                <p class="ep-rp-kpi__label">{{ __('Net Revenue') }}</p>
                <p class="ep-rp-kpi__value ep-rp-tone-ok">{{ number_format($taxReport['net_revenue'], 2) }} <small>RON</small></p>
            </div>
        </div>

        {{-- Tax Details --}}
        @if(count($taxReport['taxes']) > 0)
            <div>
                <h3 class="ep-rp-h">{{ __('Applicable Taxes') }}</h3>

                <div style="display:flex;flex-direction:column;gap:16px">
                @foreach($taxReport['taxes'] as $tax)
                    <div class="ep-rp-card">
                        {{-- Tax Header --}}
                        <div class="ep-rp-card__head">
                            <div>
                                <h4 class="ep-rp-card__title">{{ $tax['name'] }}</h4>
                                <div style="display:flex;align-items:center;gap:8px;margin-top:6px">
                                    <span class="ep-rp-pill {{ $tax['type'] === 'general' ? 'ep-rp-pill--info' : 'ep-rp-pill--mute' }}">
                                        {{ $tax['type'] === 'general' ? __('General Tax') : __('Local Tax') }}
                                    </span>
                                    <span class="ep-rp-muted ep-rp-num" style="font-size:12.5px">{{ $tax['formatted_value'] }}</span>
                                </div>
                            </div>
                            <div style="text-align:right">
                                <p class="ep-rp-num ep-rp-tone-warn" style="margin:0;font-size:18px;font-weight:700">{{ number_format($tax['amount'], 2) }} RON</p>
                                @if($tax['payment_deadline'])
                                    <p class="{{ $tax['payment_deadline']['is_overdue'] ? 'ep-rp-tone-bad' : 'ep-rp-muted' }}" style="margin:2px 0 0;font-size:12px">
                                        {{ __('Due:') }} {{ $tax['payment_deadline']['date'] }}
                                        @if($tax['payment_deadline']['is_overdue'])
                                            <span style="font-weight:700">{{ __('(OVERDUE)') }}</span>
                                        @endif
                                    </p>
                                @endif
                            </div>
                        </div>

                        <div class="ep-rp-tax__stack">
                            {{-- Tax Application Rules --}}
                            @if($tax['explanation'] || $tax['legal_basis'])
                                <div>
                                    <h5 class="ep-rp-sub">
                                        <x-heroicon-o-information-circle />
                                        {{ __('Tax Application Rules') }}
                                    </h5>
                                    <div class="ep-rp-box">
                                        @if($tax['explanation'])
                                            <p>{{ $tax['explanation'] }}</p>
                                        @endif
                                        @if($tax['legal_basis'])
                                            <p class="ep-rp-muted">
                                                <strong>{{ __('Legal basis:') }}</strong> {{ $tax['legal_basis'] }}
                                            </p>
                                        @endif
                                        @if($tax['is_added_to_price'])
                                            <p class="ep-rp-tone-info">{{ __('This tax is included in the ticket price.') }}</p>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            {{-- Payment Information --}}
                            @if($tax['payment_info'])
                                <div>
                                    <h5 class="ep-rp-sub">
                                        <x-heroicon-o-banknotes />
                                        {{ __('Payment Information') }}
                                    </h5>
                                    <div class="ep-rp-box">
                                        @if($tax['payment_info']['beneficiary'])
                                            <div class="ep-rp-kv">
                                                <span>{{ __('Beneficiary:') }}</span>
                                                <span>{{ $tax['payment_info']['beneficiary'] }}</span>
                                            </div>
                                        @endif
                                        @if($tax['payment_info']['iban'])
                                            <div class="ep-rp-kv">
                                                <span>{{ __('IBAN:') }}</span>
                                                <span style="font-family:ui-monospace,monospace;font-size:12px">{{ $tax['payment_info']['iban'] }}</span>
                                            </div>
                                        @endif
                                        @if($tax['payment_info']['address'])
                                            <div class="ep-rp-kv">
                                                <span>{{ __('Address:') }}</span>
                                                <span>{{ $tax['payment_info']['address'] }}</span>
                                            </div>
                                        @endif
                                        @if($tax['payment_info']['where_to_pay'])
                                            <div style="padding-top:8px;border-top:1px solid var(--rp-line)">
                                                <span class="ep-rp-muted" style="display:block;margin-bottom:4px">{{ __('Where to pay:') }}</span>
                                                <span style="color:var(--rp-text)">{{ $tax['payment_info']['where_to_pay'] }}</span>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            {{-- Payment Terms --}}
                            @if($tax['payment_deadline'])
                                <div>
                                    <h5 class="ep-rp-sub">
                                        <x-heroicon-o-calendar />
                                        {{ __('Payment Terms') }}
                                    </h5>
                                    <div class="ep-rp-box">
                                        <div class="ep-rp-kv">
                                            <span>{{ $tax['payment_deadline']['description'] }}</span>
                                            <span class="ep-rp-num {{ $tax['payment_deadline']['is_overdue'] ? 'ep-rp-tone-bad' : '' }}" @if($tax['payment_deadline']['is_overdue']) style="font-weight:700" @endif>
                                                {{ $tax['payment_deadline']['date'] }}
                                            </span>
                                        </div>
                                        @if(!$tax['payment_deadline']['is_overdue'] && $tax['payment_deadline']['days_remaining'] > 0)
                                            <p class="ep-rp-tone-ok" style="font-size:12px">
                                                {{ $tax['payment_deadline']['days_remaining'] }} {{ __('days remaining') }}
                                            </p>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            {{-- Legal & Documentation --}}
                            @if($tax['payment_info'] && ($tax['payment_info']['declaration'] || $tax['payment_info']['before_event_instructions'] || $tax['payment_info']['after_event_instructions']))
                                <div>
                                    <h5 class="ep-rp-sub">
                                        <x-heroicon-o-document-text />
                                        {{ __('Legal & Documentation') }}
                                    </h5>
                                    <div class="ep-rp-box">
                                        @if($tax['payment_info']['declaration'])
                                            <div>
                                                <span class="ep-rp-muted" style="display:block;margin-bottom:4px">{{ __('Declaration required:') }}</span>
                                                <span style="color:var(--rp-text)">{{ $tax['payment_info']['declaration'] }}</span>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            {{-- Instructions --}}
                            @if($tax['payment_info'] && ($tax['payment_info']['before_event_instructions'] || $tax['payment_info']['after_event_instructions']))
                                <div>
                                    <h5 class="ep-rp-sub">
                                        <x-heroicon-o-clipboard-document-list />
                                        {{ __('Instructions') }}
                                    </h5>
                                    <div style="display:flex;flex-direction:column;gap:12px">
                                        @if($tax['payment_info']['before_event_instructions'])
                                            <div class="ep-rp-note ep-rp-note--info">
                                                <h6>{{ __('Before Event') }}</h6>
                                                <div>
                                                    {!! nl2br(e($tax['payment_info']['before_event_instructions'])) !!}
                                                </div>
                                            </div>
                                        @endif
                                        @if($tax['payment_info']['after_event_instructions'])
                                            <div class="ep-rp-note ep-rp-note--ok">
                                                <h6>{{ __('After Event') }}</h6>
                                                <div>
                                                    {!! nl2br(e($tax['payment_info']['after_event_instructions'])) !!}
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
                </div>
            </div>
        @else
            <div class="ep-rp-card">
                <div class="ep-rp-empty">
                    <x-heroicon-o-check-circle class="ep-rp-tone-ok" />
                    <h3>{{ __('No taxes applicable') }}</h3>
                    <p>{{ __('This event has no applicable taxes based on its location and type.') }}</p>
                </div>
            </div>
        @endif

        {{-- Back Button --}}
        <div>
            <a href="{{ route('filament.marketplace.pages.tax-reports') }}" class="ep-rp-back">
                <x-heroicon-o-arrow-left />
                {{ __('Back to Tax Reports') }}
            </a>
        </div>
    </div>
</x-filament-panels::page>
