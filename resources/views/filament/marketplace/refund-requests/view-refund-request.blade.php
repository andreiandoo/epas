<x-filament-panels::page>
    @php
        $r = $this->record;
        $currency = $r->currency ?: 'RON';
        $money = fn ($v) => number_format((float) $v, 2, ',', '.') . ' ' . $currency;
        [$statusLabel, $statusTone] = $this->statusPill();
        $reasonLabel = \App\Models\MarketplaceRefundRequest::REASONS[$r->reason] ?? $r->reason;
        $methodLabel = match ($r->refund_method) {
            'original_payment' => __('Original Payment Method'),
            'bank_transfer' => __('Bank Transfer'),
            'store_credit' => __('Store Credit'),
            'manual' => __('Manual (External)'),
            default => $r->refund_method,
        };
        $showProcessing = in_array($r->status, ['approved', 'processing', 'refunded', 'partially_refunded', 'failed'], true);
        $showAuto = $r->is_automatic || $r->status === 'failed';
        $orderNo = $r->order_id ? '#' . str_pad((string) $r->order_id, 6, '0', STR_PAD_LEFT) : null;
        $reqAt = \App\Support\MarketplaceTz::fmt($r->requested_at ?? $r->created_at, 'd.m.Y H:i', $r->marketplaceClient, fallback: '-');
        $processedAt = $r->processed_at ? \App\Support\MarketplaceTz::fmt($r->processed_at, 'd.m.Y H:i', $r->marketplaceClient) : null;
        $hasSplit = (float) $r->organizer_deduction != 0.0 || (float) $r->commission_refund != 0.0 || (float) $r->fees_refund != 0.0;
    @endphp

    @include('filament.marketplace.refund-requests.styles')

    <div class="ep-rf">
        <div class="ep-rf-cols">
            <div class="ep-rf-main">
                <section class="ep-rf-card">
                    <div class="ep-rf-card-h"><h2>{{ __('Request Details') }}</h2></div>
                    <div class="ep-rf-card-b ep-rf-tight">
                        <div class="ep-rf-row"><span>{{ __('Reference Number') }}</span><span class="ep-rf-val ep-rf-mono">{{ $r->reference }}</span></div>
                        <div class="ep-rf-row"><span>{{ __('Tip') }}</span><span class="ep-rf-val">{{ $this->typeLabel() }}</span></div>
                        <div class="ep-rf-row"><span>{{ __('Status') }}</span><span class="ep-rf-val"><span class="ep-rf-pill ep-rf-pill--{{ $statusTone }}">{{ $statusLabel }}</span></span></div>
                        <div class="ep-rf-row"><span>{{ __('Motiv') }}</span><span class="ep-rf-val">{{ $reasonLabel ?: '-' }}</span></div>
                        <div class="ep-rf-row"><span>{{ __('Requested') }}</span><span class="ep-rf-val">{{ $reqAt }}</span></div>
                    </div>
                </section>

                <section class="ep-rf-card">
                    <div class="ep-rf-card-h"><h2>{{ __('Customer & Order') }}</h2></div>
                    <div class="ep-rf-card-b ep-rf-tight">
                        <div class="ep-rf-row"><span>{{ __('Customer') }}</span><span class="ep-rf-val">{{ $r->customer?->full_name }} <span class="ep-rf-hint">{{ $r->customer?->email }}</span></span></div>
                        <div class="ep-rf-row"><span>{{ __('Order') }}</span><span class="ep-rf-val">
                            @if ($r->order_id)
                                <a href="{{ \App\Filament\Marketplace\Resources\OrderResource::getUrl('view', ['record' => $r->order_id]) }}">{{ $orderNo }}</a>
                                <span class="ep-rf-hint">{{ number_format((float) $r->order?->total, 2) }} {{ $r->order?->currency ?? 'RON' }}</span>
                            @else
                                -
                            @endif
                        </span></div>
                        <div class="ep-rf-row"><span>{{ __('Organizer') }}</span><span class="ep-rf-val">{{ $r->organizer?->name ?? 'N/A' }}</span></div>
                        @if ($r->marketplace_payout_id)
                            <div class="ep-rf-row"><span>{{ __('Decont') }}</span><span class="ep-rf-val"><a href="{{ \App\Filament\Marketplace\Resources\PayoutResource::getUrl('view', ['record' => $r->marketplace_payout_id]) }}">{{ $r->payout?->decont_series ?: ($r->payout?->reference ?: '#' . $r->marketplace_payout_id) }}</a></span></div>
                        @endif
                    </div>
                </section>

                <section class="ep-rf-card">
                    <div class="ep-rf-card-h"><h2>{{ __('Customer Notes') }}</h2></div>
                    <div class="ep-rf-card-b">
                        @if (filled($r->customer_notes))
                            <div class="ep-rf-notes">{{ $r->customer_notes }}</div>
                        @else
                            <div class="ep-rf-hint">—</div>
                        @endif
                    </div>
                </section>

                <section class="ep-rf-card">
                    <div class="ep-rf-card-h"><h2>{{ __('Admin Notes') }}</h2></div>
                    <div class="ep-rf-card-b">
                        @if (filled($r->admin_notes) || filled($r->rejection_reason))
                            @if (filled($r->admin_notes))
                                <div class="ep-rf-notes">{{ $r->admin_notes }}</div>
                            @endif
                            @if (filled($r->rejection_reason) && $r->rejection_reason !== $r->admin_notes)
                                <div class="ep-rf-hint">{{ __('Rejection Reason') }}</div>
                                <div class="ep-rf-notes">{{ $r->rejection_reason }}</div>
                            @endif
                        @else
                            <div class="ep-rf-hint">—</div>
                        @endif
                    </div>
                </section>
            </div>

            <div class="ep-rf-side">
                <section class="ep-rf-card">
                    <div class="ep-rf-card-h">
                        <h2>{{ __('Amount') }}</h2>
                        <span class="ep-rf-pill ep-rf-pill--{{ $statusTone }} ep-rf-push">{{ $statusLabel }}</span>
                    </div>
                    <div class="ep-rf-card-b ep-rf-tight">
                        <div class="ep-rf-row"><span>{{ __('Requested Amount') }}</span><span class="ep-rf-val">{{ $money($r->requested_amount) }}</span></div>
                        @if ($r->approved_amount !== null)
                            <div class="ep-rf-row ep-rf-total"><span>{{ __('Approved Amount') }}</span><span class="ep-rf-val">{{ $money($r->approved_amount) }}</span></div>
                        @endif
                        @if ($hasSplit)
                            <div class="ep-rf-row"><span>{{ __('Deducere organizator') }}</span><span class="ep-rf-val">{{ $money($r->organizer_deduction) }}</span></div>
                            <div class="ep-rf-row"><span>{{ __('Comision returnat') }}</span><span class="ep-rf-val">{{ $money($r->commission_refund) }}</span></div>
                            <div class="ep-rf-row"><span>{{ __('Taxe returnate') }}</span><span class="ep-rf-val">{{ $money($r->fees_refund) }}</span></div>
                        @endif
                    </div>
                </section>

                @if ($showProcessing)
                    <section class="ep-rf-card">
                        <div class="ep-rf-card-h"><h2>{{ __('Processing Details') }}</h2></div>
                        <div class="ep-rf-card-b ep-rf-tight">
                            @if ($r->isApproved())
                                <div class="ep-rf-row"><span>{{ __('Refund Method') }}</span><span class="ep-rf-val">{{ $methodLabel ?: '-' }}</span></div>
                            @endif
                            @if ($r->isRefunded())
                                <div class="ep-rf-row"><span>{{ __('Payment Reference') }}</span><span class="ep-rf-val ep-rf-mono">{{ $r->payment_refund_id ?: '-' }}</span></div>
                            @endif
                            @if ($processedAt)
                                <div class="ep-rf-row"><span>{{ __('Processed') }}</span><span class="ep-rf-val">{{ $processedAt }} <span class="ep-rf-hint">{{ __('de') }} {{ $r->processedBy?->name ?? 'System' }}</span></span></div>
                            @endif
                        </div>
                    </section>
                @endif

                @if ($showAuto)
                    <details class="ep-rf-card ep-rf-fold">
                        <summary class="ep-rf-card-h"><h2>{{ __('Auto-Refund Status') }}</h2></summary>
                        <div class="ep-rf-card-b">
                            @if (! $r->is_automatic)
                                <span class="ep-rf-hint">Processed manually</span>
                            @elseif ($r->status === 'failed')
                                <span class="ep-rf-pill ep-rf-pill--bad">Auto-refund failed</span>
                            @else
                                <span class="ep-rf-pill ep-rf-pill--ok">Auto-refund successful</span>
                            @endif
                        </div>
                    </details>
                @endif
            </div>
        </div>
    </div>
</x-filament-panels::page>
