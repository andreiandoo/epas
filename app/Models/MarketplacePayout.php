<?php

namespace App\Models;

use App\Notifications\MarketplaceAdminPayoutRequestNotification;
use App\Notifications\MarketplacePayoutNotification;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MarketplacePayout extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Cut-off separating deconturi that historically settled `legacy_import`
     * revenue from every decont created afterwards.
     *
     * Background: `legacy_import` orders (165k rows, ~27.7M lei) are the old
     * Ambilet migration. Most were settled in the OLD system, so their revenue
     * must NOT count towards an organizer's balance — leaving it in showed
     * QFEEL EVENTS 2.0M "available" against ~197k of real sales. But 190 events
     * DID have their imported obligation carried over and paid through Tixello
     * (~1.88M), and there the revenue must stay so it offsets the payout.
     *
     * Keying that off "does the event have a decont?" is circular and unsafe:
     * an imported event that kept selling would show (correctly) only its
     * post-import balance, then — the moment a decont is created — the imported
     * revenue would spring back into the maths and offer the operator a second,
     * bogus payout on money already settled elsewhere.
     *
     * Anchoring on a fixed timestamp removes the loop: only deconturi that
     * already existed when this rule shipped can claim imported revenue. Every
     * decont created from now on settles post-import sales only.
     */
    public const LEGACY_SETTLEMENT_FREEZE = '2026-09-10 00:00:00';

    /**
     * Avans către organizator: bani dați înainte de decontul pe eveniment, din
     * soldul curent. Rând fără eveniment, finalizat la înregistrare, fără serie
     * de decont. Deconturile pe eveniment aprobate ulterior se compensează din
     * el automat, cel mai vechi avans întâi (allocateFromAdvances).
     */
    public const SOURCE_ADVANCE = 'advance';

    /**
     * Statusurile în care un decont e „în circuit" (rezervat sau plătit). Doar
     * atunci poate consuma avans; în orice alt status compensarea se eliberează.
     */
    public const ADVANCE_CONSUMING_STATUSES = ['approved', 'processing', 'completed'];

    /** created_by / completed_by exist? (the code may reach the server before the migration) */
    public static function actorColumnsEnabled(): bool
    {
        static $enabled = null;

        return $enabled ??= \Illuminate\Support\Facades\Schema::hasColumn('marketplace_payouts', 'completed_by');
    }

    /** The marketplace admin acting right now, if any (none in console or organizer requests). */
    protected static function actingAdminId(): ?int
    {
        try {
            return auth('marketplace_admin')->id();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Tabelul de compensări există? (codul poate ajunge pe server înaintea migrării) */
    public static function advancesEnabled(): bool
    {
        static $enabled = null;

        return $enabled ??= \Illuminate\Support\Facades\Schema::hasTable('marketplace_payout_advance_allocations');
    }

    /**
     * Σ din avansuri care acoperă deconturile organizatorului aflate în
     * statusurile date. Se scade din Σ(amount) al acelor deconturi ca avansul
     * (deja numărat ca plătit) să nu fie numărat a doua oară.
     */
    public static function advanceOffsetForOrganizer(int $organizerId, array $statuses): float
    {
        if (!static::advancesEnabled()) {
            return 0.0;
        }

        return round((float) MarketplacePayoutAdvanceAllocation::query()
            ->join('marketplace_payouts as p', 'p.id', '=', 'marketplace_payout_advance_allocations.payout_id')
            ->where('p.marketplace_organizer_id', $organizerId)
            ->whereIn('p.status', $statuses)
            ->whereNull('p.deleted_at')
            ->sum('marketplace_payout_advance_allocations.amount'), 2);
    }

    /**
     * Avansurile organizatorului, cele mai vechi primele, fiecare cu
     * `advance_used` / `advance_remaining` calculate.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function advancesForOrganizer(int $organizerId): \Illuminate\Support\Collection
    {
        if (!static::advancesEnabled()) {
            return collect();
        }

        return static::where('marketplace_organizer_id', $organizerId)
            ->where('source', static::SOURCE_ADVANCE)
            ->where('status', 'completed')
            ->with(['allocationsFromAdvance.payout.event'])
            ->orderBy('completed_at')
            ->orderBy('id')
            ->get()
            ->each(function (self $advance) {
                $used = round((float) $advance->allocationsFromAdvance->sum('amount'), 2);
                $advance->setAttribute('advance_used', $used);
                $advance->setAttribute('advance_remaining', round(max(0, (float) $advance->amount - $used), 2));
            });
    }

    /** Σ avans încă necompensat al organizatorului. */
    public static function openAdvanceTotal(int $organizerId): float
    {
        return round((float) static::advancesForOrganizer($organizerId)->sum('advance_remaining'), 2);
    }

    /**
     * Did this event's `legacy_import` revenue get settled through Tixello?
     * True only when a real decont (not a stale auto-draft) existed before the
     * freeze — see LEGACY_SETTLEMENT_FREEZE. Callers pass the negation as
     * SalesBreakdownService::build(excludeLegacyImport: …).
     */
    /**
     * Vânzările evenimentului, pentru calculul soldului.
     *
     * Vânzările importate din vechiul sistem (legacy_import) intră doar dacă
     * evenimentul avea decont înainte de LEGACY_SETTLEMENT_FREEZE, sau în
     * măsura în care un decont de după chiar le-a plătit: deconturile se
     * generează cu tot cu importuri, iar fără asta un decont plătit corect
     * apărea „de regularizat” (Oddland 4258/4259: −316 / −237). Importurile
     * neplătite nu apar niciodată ca sold de plătit.
     */
    public static function balanceBreakdown(Event $event, \App\Services\Marketplace\SalesBreakdownService $service, bool $excludePos = true): array
    {
        if (static::eventHasLegacySettlement($event->id)) {
            return $service->build($event, excludePos: $excludePos);
        }

        $breakdown = $service->build($event, excludePos: $excludePos, excludeLegacyImport: true);
        $net = (float) ($breakdown['total_net'] ?? 0);

        $paid = (float) static::where('event_id', $event->id)
            ->whereIn('status', ['approved', 'processing', 'completed'])
            ->sum('amount');
        if ($paid <= $net + 0.004) {
            return $breakdown;
        }

        $full = $service->build($event, excludePos: $excludePos);
        $legacy = (float) ($full['total_net'] ?? 0) - $net;
        if ($legacy <= 0.004) {
            return $breakdown;
        }

        $covered = min($legacy, $paid - $net);
        if ($covered >= $legacy - 0.004) {
            return $full;
        }

        $breakdown['total_net'] = round($net + $covered, 2);

        return $breakdown;
    }

    public static function eventHasLegacySettlement(?int $eventId): bool
    {
        if (!$eventId) {
            return false;
        }

        return static::where('event_id', $eventId)
            ->whereIn('status', ['completed', 'approved', 'processing'])
            ->where('created_at', '<', static::LEGACY_SETTLEMENT_FREEZE)
            ->exists();
    }

    protected $fillable = [
        'marketplace_client_id',
        'marketplace_organizer_id',
        'event_id',
        'issuing_company',
        'reference',
        'decont_series',
        'amount',
        'currency',
        'period_start',
        'period_end',
        'gross_amount',
        'commission_amount',
        'discount_amount',
        'refund_amount',
        'fees_amount',
        'adjustments_amount',
        'net_override',
        'invoiced_commission_amount',
        'decont_mentions',
        'adjustments_note',
        'status',
        'source',
        'payout_method',
        'approved_by',
        'approved_at',
        'processed_by',
        'processed_at',
        'completed_at',
        'rejection_reason',
        'rejected_by',
        'rejected_at',
        'payment_reference',
        'payment_method',
        'payment_notes',
        'admin_notes',
        'organizer_notes',
        'ticket_breakdown',
        'commission_mode',
        'invoice_recipient_type',
    ];

    public function isCommissionAddedOnTop(): bool
    {
        return $this->commission_mode === 'added_on_top';
    }

    /**
     * Build a ticket_breakdown JSON from an operator-selected list of
     * (ticket_type_id, qty) rows — the same shape the manual decont modal's
     * "Bilete pentru decont" repeater produces. This is the authoritative
     * write path: the breakdown reflects EXACTLY what the operator chose,
     * not a service-computed slice of the event.
     *
     * If $targetNet is supplied and differs from the natural net (sum of
     * row nets), qtys are scaled proportionally so the breakdown sum
     * matches $targetNet. This lets the operator type a custom amount
     * (e.g. "decont 24,480 RON" out of an available 44,000 RON of tickets)
     * without manually adjusting every row.
     *
     * Returns ['rows' => array, 'totals' => ['gross', 'commission', 'net'],
     * 'commission_mode' => string|null].
     *
     * @param iterable $payoutTicketsInput each item: {ticket_type_id, qty,
     *   unit_price, commission_per_ticket, ticket_type_name?}
     * @param \App\Models\Event $event used to look up commission_mode/type
     *   per ticket type
     * @param float|null $targetNet operator-entered net to align breakdown to
     */
    public static function buildBreakdownFromSelection(iterable $payoutTicketsInput, \App\Models\Event $event, ?float $targetNet = null): array
    {
        $ttMap = $event->ticketTypes->keyBy('id');
        $eventCommissionMode = $event->getEffectiveCommissionMode() ?: 'included';

        // Pass 1: enrich rows with ticket type metadata, drop qty<=0
        $rows = [];
        foreach ($payoutTicketsInput as $item) {
            $qty = (int) ($item['qty'] ?? 0);
            if ($qty <= 0) continue;

            $ttId = (int) ($item['ticket_type_id'] ?? 0);
            $tt = $ttMap->get($ttId);
            $unitPrice = (float) ($item['unit_price'] ?? 0);
            $commPerTicket = (float) ($item['commission_per_ticket'] ?? 0);
            $ttMode = $tt?->commission_mode ?: $eventCommissionMode;

            $name = $item['ticket_type_name'] ?? null;
            if (!$name) {
                $name = $tt ? (is_array($tt->name) ? ($tt->name['ro'] ?? $tt->name['en'] ?? 'Unknown') : (string) $tt->name) : 'Unknown';
            }

            // Tiers can arrive out-of-sync with qty when the operator manually
            // shrinks the parent qty in the edit-tickets modal without touching
            // the Hidden('tiers') field. The PDF expands tiers back into row
            // lines (50lei*2+40lei*2…), so if Σ tier.qty != qty, the PDF would
            // print the original tier count and contradict the saved qty.
            // Normalize the invariant here so every downstream consumer can
            // trust that tier-sum == qty.
            $tiers = is_array($item['tiers'] ?? null) ? $item['tiers'] : [];

            // Partial selection: discount and tiers follow the tickets actually
            // covered, not the whole remaining slice of this type.
            $slice = is_array($item['slice'] ?? null) ? $item['slice'] : [];
            $discount = (float) ($item['discount'] ?? 0);
            if ($qty < self::sliceQty($slice)) {
                $picked = self::pickFromSlice($slice, $qty);
                $discount = $picked['discount'];
                $tiers = $picked['tiers'];
            }

            if (!empty($tiers)) {
                $tierQty = [];
                $tierSum = 0;
                foreach ($tiers as $tier) {
                    $price = (string) round((float) ($tier['price'] ?? 0), 2);
                    $tQty = (int) ($tier['qty'] ?? 0);
                    $tierQty[$price] = ($tierQty[$price] ?? 0) + $tQty;
                    $tierSum += $tQty;
                }
                if ($tierSum > 0 && $tierSum !== $qty) {
                    $tiers = self::scaleTiers($tierQty, $tierSum, $qty);
                }
            }

            $rows[] = [
                'ticket_type_id' => $ttId,
                'ticket_type_name' => $name,
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'commission_per_ticket' => $commPerTicket,
                'commission_mode' => $ttMode,
                'commission_type' => $tt?->commission_type,
                'commission_rate' => $tt?->commission_rate !== null ? (float) $tt->commission_rate : null,
                'commission_fixed' => $tt?->commission_fixed !== null ? (float) $tt->commission_fixed : null,
                // Per-type promo discount surfaced by buildRemainingTicketsItems.
                // Travels through every pass so the saved breakdown rows carry
                // the real discount and the per-row Net final reflects it.
                'discount' => $discount,
                // Per-price tier breakdown — list of {price, qty} sub-rows.
                // Lets the PDF render "50lei*2+40lei*2" when a type was sold
                // at mixed catalog/promo prices. Scaled with qty in Pass 3.
                'tiers' => $tiers,
                'slice' => $slice,
            ];
        }

        // Pass 2: compute initial sums
        [$sumGross, $sumCommission, $sumNet, $sumDiscount] = self::sumBreakdownRows($rows);

        // Pass 3: proportional scaling if targetNet differs noticeably
        if ($targetNet !== null && $sumNet > 0.01 && abs($targetNet - $sumNet) > 0.5) {
            $scale = $targetNet / $sumNet;
            foreach ($rows as &$r) {
                $oldQty = (int) $r['qty'];
                $r['qty'] = max(0, (int) round($oldQty * $scale));
                if ($r['qty'] > 0 && $r['qty'] <= self::sliceQty($r['slice'])) {
                    $picked = self::pickFromSlice($r['slice'], $r['qty']);
                    $r['discount'] = $picked['discount'];
                    $r['tiers'] = $picked['tiers'];
                    continue;
                }
                // Scale the per-row discount alongside qty so the proportion
                // of promo reduction tracks the slice the operator is keeping.
                $r['discount'] = round((float) ($r['discount'] ?? 0) * $scale, 2);
                // Scale tiers too — convert {price, qty} list to a price-keyed
                // bucket, run it through the same scaler, and persist the
                // sum-corrected result back on the row.
                if (!empty($r['tiers'])) {
                    $tierQty = [];
                    foreach ($r['tiers'] as $tier) {
                        $price = (string) round((float) ($tier['price'] ?? 0), 2);
                        $tierQty[$price] = ($tierQty[$price] ?? 0) + (int) ($tier['qty'] ?? 0);
                    }
                    $r['tiers'] = self::scaleTiers($tierQty, $oldQty, $r['qty']);
                }
            }
            unset($r);
            $rows = array_values(array_filter($rows, fn ($r) => $r['qty'] > 0));
            [$sumGross, $sumCommission, $sumNet, $sumDiscount] = self::sumBreakdownRows($rows);
        }

        // Pass 4: build final breakdown rows in the canonical JSON shape
        $breakdown = [];
        foreach ($rows as $r) {
            $isOnTop = in_array($r['commission_mode'], ['added_on_top', 'on_top'], true);
            $rowGross = $r['qty'] * $r['unit_price'] + ($isOnTop ? $r['qty'] * $r['commission_per_ticket'] : 0);
            $rowComm = $r['qty'] * $r['commission_per_ticket'];
            $rowDiscount = (float) ($r['discount'] ?? 0);
            $rowNet = $rowGross - $rowComm - $rowDiscount;

            $breakdown[] = [
                'ticket_type_id' => $r['ticket_type_id'],
                'ticket_type_name' => $r['ticket_type_name'],
                'qty' => $r['qty'],
                'quantity' => $r['qty'],
                'price' => $r['unit_price'],
                'unit_price' => $r['unit_price'],
                'gross' => round($rowGross, 2),
                'commission_per_ticket' => $r['commission_per_ticket'],
                'commission_amount' => round($rowComm, 2),
                'commission_mode' => $r['commission_mode'],
                'commission_type' => $r['commission_type'],
                'commission_rate' => $r['commission_rate'],
                'commission_fixed' => $r['commission_fixed'],
                'discount' => round($rowDiscount, 2),
                'extras' => 0.0,
                'net' => round($rowNet, 2),
                'tiers' => $r['tiers'] ?? [],
            ];
        }

        // Derive commission_mode for the payout from the rows: dominant mode,
        // with added_on_top winning ties (it has different downstream effects).
        $modes = collect($rows)->pluck('commission_mode')->filter()->unique()->values();
        if ($modes->count() === 1) {
            $commissionMode = $modes->first();
        } elseif ($modes->contains('added_on_top') || $modes->contains('on_top')) {
            $commissionMode = 'added_on_top';
        } else {
            $commissionMode = $eventCommissionMode;
        }

        return [
            'rows' => $breakdown,
            'totals' => [
                'gross' => round($sumGross, 2),
                'commission' => round($sumCommission, 2),
                'discount' => round($sumDiscount, 2),
                'net' => round($sumNet, 2),
            ],
            'commission_mode' => $commissionMode,
        ];
    }

    /**
     * Sum gross/commission/discount/net across enriched breakdown rows.
     * Shared between buildBreakdownFromSelection passes. net = gross −
     * commission − discount (extras handled elsewhere).
     */
    protected static function sumBreakdownRows(array $rows): array
    {
        $sumGross = 0.0;
        $sumCommission = 0.0;
        $sumDiscount = 0.0;
        foreach ($rows as $r) {
            $isOnTop = in_array($r['commission_mode'] ?? null, ['added_on_top', 'on_top'], true);
            $rowGross = $r['qty'] * $r['unit_price'] + ($isOnTop ? $r['qty'] * $r['commission_per_ticket'] : 0);
            $rowComm = $r['qty'] * $r['commission_per_ticket'];
            $sumGross += $rowGross;
            $sumCommission += $rowComm;
            $sumDiscount += (float) ($r['discount'] ?? 0);
        }
        return [$sumGross, $sumCommission, $sumGross - $sumCommission - $sumDiscount, $sumDiscount];
    }

    /**
     * Compute the datetime where a new payout's slice should begin so it
     * does NOT overlap with any prior payout for the same event/organizer.
     *
     * Returns the latest active payout's created_at if one exists, else the
     * event's created_at. The caller passes this to SalesBreakdownService
     * with exactBounds=true so the ">" comparison is strict — orders whose
     * created_at equals the previous payout's created_at belong to that
     * payout, not this new one.
     *
     * Skips cancelled/rejected payouts so their slice is recoverable by the
     * next valid payout.
     */
    /**
     * Build the repeater-shape items for every ticket on an event that has NOT
     * yet been included in another active payout's ticket_breakdown.
     * Mirrors ListPayouts::populatePayoutTicketsFromEvent but is reusable from
     * the edit-payout modal (which needs to exclude its own ticket_breakdown
     * from the "already paid" subtraction — otherwise its own current rows
     * would cancel themselves out and report zero remaining).
     *
     * Excludes POS / test_order / external_import sources, same as the
     * manual-create flow, so the count matches "Sold disponibil".
     *
     * @return array<int, array{ticket_type_id:int, ticket_type_name:string, unit_price:float, commission_per_ticket:float, qty:int}>
     */
    public static function buildRemainingTicketsItems(\App\Models\Event $event, ?int $excludePayoutId = null, ?\Carbon\Carbon $cutoffDate = null): array
    {
        $defaultRate = $event->getEffectiveCommissionRate();
        $defaultMode = $event->getEffectiveCommissionMode() ?? 'included';
        $cutoffEnd = $cutoffDate?->copy()->endOfDay();

        // Pull the actual tickets + their orders. Ticket::getEffectivePrice()
        // reads tickets.meta.discount_amount (the per-ticket discount written
        // by CheckoutController at the time of sale) and falls back to a
        // proportional allocation of order.discount_amount when the precise
        // metadata isn't there. This gives us the REAL paid price per ticket
        // — including ticket-type-specific promo codes — rather than the
        // catalog price stored in tickets.price.
        $tickets = \App\Models\Ticket::with('order')
            // Test POS nu intra niciodata in decont (vezi App\Support\TestPos).
            // Pana acum lipsea si 'pos_test' din sursele excluse, asa ca o
            // vanzare de test confirmata ajungea pe decont ca bilet online.
            ->whereHas('ticketType', fn ($q) => $q->where('event_id', $event->id)->whereRaw(\App\Support\TestPos::notTypeSql('ticket_types')))
            ->whereIn('status', ['valid', 'used'])
            ->where(function ($q) use ($cutoffEnd) {
                $q->whereHas('order', function ($q2) use ($cutoffEnd) {
                    $q2->whereIn('status', \App\Services\Marketplace\SalesBreakdownService::PAID_ORDER_STATUSES)
                        ->where('source', '!=', 'external_import')
                        ->whereNotIn('source', \App\Services\Marketplace\SalesBreakdownService::POS_SOURCES)
                        ->whereNotIn('source', \App\Support\TestPos::ORDER_SOURCES);
                    if ($cutoffEnd) {
                        $q2->where('created_at', '<=', $cutoffEnd);
                    }
                })->orWhere(function ($q2) use ($cutoffEnd) {
                    $q2->whereNull('order_id');
                    if ($cutoffEnd) {
                        $q2->where('created_at', '<=', $cutoffEnd);
                    }
                });
            })
            ->get(['id', 'order_id', 'ticket_type_id', 'price', 'meta']);

        // Sort once globally so per-type buckets emerge already in
        // newest-first order. Slicing the first `remaining` tickets later
        // gives the latest slice automatically — older tickets land in
        // prior payouts.
        $tickets = $tickets->sortByDesc(function ($t) {
            return [$t->order?->created_at?->timestamp ?? 0, $t->id];
        });

        // Aggregate per type: count + sum of effective per-ticket prices +
        // qty PER unique effective price (tier_qty) + ordered per-ticket
        // (catalog, effective) so discount allocation in the loop below
        // can pick the latest `remaining` tickets and sum (catalog −
        // effective) directly.
        $perType = [];
        foreach ($tickets as $t) {
            $ttId = (int) $t->ticket_type_id;
            if (!$ttId) continue;
            if (!isset($perType[$ttId])) {
                $perType[$ttId] = [
                    'qty' => 0,
                    'effective_total' => 0.0,
                    'tier_qty' => [],
                    'sorted_tickets' => [],
                ];
            }
            $perType[$ttId]['qty']++;
            $rawCatalog = (float) ($t->attributes['price'] ?? $t->price ?? 0);
            $effective = round((float) $t->getEffectivePrice(), 2);
            $perType[$ttId]['effective_total'] += $effective;
            $tierKey = (string) $effective;
            $perType[$ttId]['tier_qty'][$tierKey] = ($perType[$ttId]['tier_qty'][$tierKey] ?? 0) + 1;
            $perType[$ttId]['sorted_tickets'][] = [
                'catalog' => $rawCatalog,
                'effective' => $effective,
            ];
        }

        // Already-paid qty per type from OTHER active deconturi on the same
        // event — so the operator's "remaining" excludes what's already in
        // another decont's breakdown.
        $alreadyPaid = [];
        $organizerId = $event->marketplace_organizer_id;
        if ($organizerId) {
            $q = static::query()
                ->where('marketplace_organizer_id', $organizerId)
                ->where('event_id', $event->id)
                ->whereIn('status', ['completed', 'processing', 'approved', 'pending'])
                ->whereNotNull('ticket_breakdown');
            if ($excludePayoutId) {
                $q->where('id', '!=', $excludePayoutId);
            }
            foreach ($q->get() as $pp) {
                foreach ($pp->ticket_breakdown ?? [] as $tb) {
                    $ttId = $tb['ticket_type_id'] ?? null;
                    if ($ttId) {
                        $alreadyPaid[$ttId] = ($alreadyPaid[$ttId] ?? 0) + (int) ($tb['qty'] ?? 0);
                    }
                }
            }
        }

        $items = [];
        foreach ($event->ticketTypes as $tt) {
            $agg = $perType[$tt->id] ?? null;
            if (!$agg) continue;
            $totalSold = (int) $agg['qty'];
            if ($totalSold <= 0) continue;

            $paid = (int) ($alreadyPaid[$tt->id] ?? 0);
            $remaining = max(0, $totalSold - $paid);
            if ($remaining <= 0) continue;

            // unit_price comes from the ACTUAL ticket data (tickets.price
            // per row), not from the current ticket_type catalog. The two
            // diverge when operators edit a ticket_type's price AFTER
            // sales were made (e.g. presale 90 → bumped to regular 110
            // post-sale): tt->sale_price_cents now reads 110, but the 60
            // tickets sold during presale still have tickets.price=90.
            // Using ttCatalog as unit_price would inflate the snapshot's
            // gross/net by the post-sale increase × qty and produce a
            // fictional "discount" gap against the tiers (payout 3114
            // incident: 16,140 stored net vs 13,840 real net = +2,300
            // RON of phantom value).
            //
            // We use max(catalog across sorted_tickets) which:
            //   - matches tt catalog when nothing was bumped (common case)
            //   - reflects the highest paid price in the slice when ticket_type
            //     was edited post-sale (uses real ticket data)
            //   - preserves real promo signal: tickets.price stores the
            //     original catalog at sale time + meta.discount_amount
            //     stores the per-ticket cut, so the latest-N catalog max
            //     IS the catalog at sale time, and discount accumulates
            //     correctly through the (catalog - effective) loop below
            $ttCatalog = (float) ($tt->sale_price_cents
                ? $tt->sale_price_cents / 100
                : ($tt->price_cents ? $tt->price_cents / 100 : 0));
            $catalogFromTickets = 0.0;
            $latestTickets = (array) ($agg['sorted_tickets'] ?? []);
            $latestPicked = !empty($latestTickets) && $remaining > 0
                ? array_slice($latestTickets, 0, $remaining)
                : [];
            foreach ($latestPicked as $pickedTicket) {
                $cat = (float) ($pickedTicket['catalog'] ?? 0);
                if ($cat > $catalogFromTickets) {
                    $catalogFromTickets = $cat;
                }
            }
            $catalogPrice = $catalogFromTickets > 0 ? $catalogFromTickets : $ttCatalog;

            // Per-row discount = Σ(catalog − effective) over the LATEST
            // `remaining` tickets of this type. Skips the first `paid`
            // (oldest) tickets which belong to prior payouts. Reads each
            // ticket's effective price straight off the stored
            // meta.discount_amount → integer when the promo percentage
            // produced an integer per-ticket discount (the typical case).
            //
            // The previous formula derived the per-type total from
            // (catalog × totalSold − effective_total) and then prorated
            // by remaining/totalSold. That allocation produced fractional
            // discounts (62.22 for a 28-ticket slice that should have
            // been 140, since 31 → 28 doesn't scale 140 cleanly) AND
            // under-attributed when effective_total had per-ticket misses.
            // Reading directly from the sorted-latest tickets removes both
            // problems.
            // Discount = Σ(catalog − effective) over the LATEST `remaining`
            // tickets (reusing $latestPicked from the unit_price pass above).
            // Now uses the SAME catalog source as unit_price — the per-ticket
            // sorted_tickets.catalog — so the (catalog − effective) signal
            // ONLY captures real promos (meta.discount_amount populated). A
            // post-sale ticket_type price bump no longer manufactures a
            // discount the customer never received.
            $discountForRemaining = 0.0;
            foreach ($latestPicked as $pickedTicket) {
                $effective = (float) ($pickedTicket['effective'] ?? 0);
                $cat = (float) ($pickedTicket['catalog'] ?? 0);
                $discountForRemaining += max(0.0, $cat - $effective);
            }
            $discountForRemaining = round($discountForRemaining, 2);

            // The remaining tickets oldest first, merged by paid price and
            // discount. Later deconts take the newest tickets, so a partial
            // decont covers the oldest ones; reading its discount from here
            // keeps the total exact across deconts.
            $slice = [];
            foreach (array_reverse($latestPicked) as $pickedTicket) {
                $effective = round((float) ($pickedTicket['effective'] ?? 0), 2);
                $discount = round(max(0.0, (float) ($pickedTicket['catalog'] ?? 0) - $effective), 2);
                $last = array_key_last($slice);
                if ($last !== null && $slice[$last]['price'] === $effective && $slice[$last]['discount'] === $discount) {
                    $slice[$last]['qty']++;
                } else {
                    $slice[] = ['price' => $effective, 'discount' => $discount, 'qty' => 1];
                }
            }

            // Commission on CATALOG — marketplace earns its full fee even
            // when the promo cuts the customer-paying side; the discount
            // comes out of the organizer's share.
            $eff = $tt->getEffectiveCommission($defaultRate, $defaultMode);
            $commPer = round($tt->calculateCommission($catalogPrice, $defaultRate, $defaultMode), 4);

            // Tier breakdown — one entry per distinct paid price, scaled
            // proportionally when only part of the qty is remaining. For the
            // common case (no prior decont so remaining = totalSold) tiers
            // come through unchanged; the PDF expands them into separate
            // "50lei*2 + 40lei*2" line items so the promo discount shows.
            $tiers = self::scaleTiers((array) $agg['tier_qty'], (int) $totalSold, $remaining);

            $items[] = [
                'ticket_type_id' => $tt->id,
                'ticket_type_name' => is_array($tt->name) ? ($tt->name['ro'] ?? $tt->name['en'] ?? '') : $tt->name,
                'unit_price' => $catalogPrice,
                'commission_per_ticket' => $commPer,
                'commission_mode' => $eff['mode'] ?? 'included',
                'qty' => $remaining,
                'discount' => $discountForRemaining,
                'tiers' => $tiers,
                'slice' => $slice,
            ];
        }

        return $items;
    }

    /** Number of tickets described by a `slice` from buildRemainingTicketsItems. */
    public static function sliceQty(array $slice): int
    {
        return (int) array_sum(array_column($slice, 'qty'));
    }

    /**
     * Discount and tiers of the oldest $qty tickets in a `slice`.
     *
     * @return array{discount: float, tiers: array<int, array{price: float, qty: int}>}
     */
    public static function pickFromSlice(array $slice, int $qty): array
    {
        $discount = 0.0;
        $tierQty = [];
        $left = $qty;
        foreach ($slice as $run) {
            if ($left <= 0) {
                break;
            }
            $take = min($left, (int) ($run['qty'] ?? 0));
            $price = (string) (float) ($run['price'] ?? 0);
            $discount += $take * (float) ($run['discount'] ?? 0);
            $tierQty[$price] = ($tierQty[$price] ?? 0) + $take;
            $left -= $take;
        }

        return [
            'discount' => round($discount, 2),
            'tiers' => self::scaleTiers($tierQty, $qty, $qty),
        ];
    }

    /** Total discount of a repeater selection, following each row's chosen qty. */
    public static function discountForSelection(iterable $items): float
    {
        $total = 0.0;
        foreach ($items as $item) {
            $qty = (int) ($item['qty'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $slice = is_array($item['slice'] ?? null) ? $item['slice'] : [];
            $total += $qty < self::sliceQty($slice)
                ? self::pickFromSlice($slice, $qty)['discount']
                : (float) ($item['discount'] ?? 0);
        }

        return round($total, 2);
    }

    /**
     * Scale a per-effective-price qty bucket (price-string => count) down
     * to `$remaining` of `$totalSold`. Proportional with a final adjustment
     * so the sum hits exactly `$remaining`. Returns a numerically-indexed
     * array of {price, qty} sorted by descending price.
     *
     * @param array<string, int> $tierQty
     * @return array<int, array{price: float, qty: int}>
     */
    public static function scaleTiers(array $tierQty, int $totalSold, int $remaining): array
    {
        if ($remaining <= 0 || $totalSold <= 0 || empty($tierQty)) {
            return [];
        }

        $tiers = [];
        // Sort by price descending so we deduct any rounding adjustment from
        // the largest bucket — keeps small promo tiers intact when possible.
        krsort($tierQty, SORT_NUMERIC);

        if ($remaining === $totalSold) {
            foreach ($tierQty as $priceKey => $qty) {
                if ($qty > 0) {
                    $tiers[] = ['price' => (float) $priceKey, 'qty' => (int) $qty];
                }
            }
            return $tiers;
        }

        $scale = $remaining / $totalSold;
        $allocated = 0;
        foreach ($tierQty as $priceKey => $qty) {
            $scaled = (int) round($qty * $scale);
            if ($scaled > 0) {
                $tiers[] = ['price' => (float) $priceKey, 'qty' => $scaled];
                $allocated += $scaled;
            }
        }

        // Adjust the first (largest-price) tier to make the sum exact.
        if (!empty($tiers) && $allocated !== $remaining) {
            $delta = $remaining - $allocated;
            $tiers[0]['qty'] += $delta;
            if ($tiers[0]['qty'] <= 0) {
                array_shift($tiers);
            }
        }

        return $tiers;
    }

    /**
     * Sum the per-type `discount` field across items returned by
     * buildRemainingTicketsItems. Action handlers use it in one shot to
     * fill the form's hidden discount_amount input.
     */
    public static function sumDiscountFromItems(iterable $items): float
    {
        $total = 0.0;
        foreach ($items as $it) {
            $total += (float) ($it['discount'] ?? 0);
        }
        return round($total, 2);
    }

    /**
     * Return the IDs of refund_requests that landed on or before a cutoff
     * date for an event, and are still available to attach to a payout —
     * i.e. either not linked to anyone yet, or already linked to the payout
     * being edited (so the operator can re-tick them). Mirrors the picker
     * filter from the "Editează bilete decontate" modal but with an explicit
     * date cap so back-dated deconturi can pick up only the refunds that
     * existed at that point in time.
     *
     * @return array<int> refund_request IDs
     */
    public static function getRefundIdsAsOfDate(\App\Models\Event $event, \Carbon\Carbon $cutoffDate, ?int $excludePayoutId = null): array
    {
        $cutoffEnd = $cutoffDate->copy()->endOfDay();

        $ids = \App\Models\MarketplaceRefundRequest::query()
            ->touchingEvent($event->id)
            ->whereIn('status', ['refunded', 'partially_refunded'])
            ->where('created_at', '<=', $cutoffEnd)
            ->where(function ($q) use ($excludePayoutId) {
                $q->whereNull('marketplace_payout_id');
                if ($excludePayoutId) {
                    $q->orWhere('marketplace_payout_id', $excludePayoutId);
                }
            })
            ->pluck('id')
            ->all();

        return static::filterDeductibleRefundIds($event->id, $ids, $excludePayoutId);
    }

    /**
     * Până când au fost deja decontate biletele evenimentului: ultimul decont
     * activ creat înaintea celui dat (sau ultimul, pentru un decont nou).
     */
    public static function refundDeductionCutoff(int $eventId, ?int $payoutId = null): ?\Carbon\Carbon
    {
        $q = static::query()->where('event_id', $eventId)->whereIn('status', ['approved', 'processing', 'completed']);
        if ($payoutId) {
            $q->whereKeyNot($payoutId);
            if ($created = static::whereKey($payoutId)->value('created_at')) {
                $q->where('created_at', '<', $created);
            }
        }
        $max = $q->max('created_at');

        return $max ? \Carbon\Carbon::parse($max) : null;
    }

    /**
     * Rambursările care chiar se pot scădea dintr-un decont: biletul fusese
     * vândut până la decontul anterior, deci plătit deja organizatorului.
     * Un bilet rambursat înainte să fie decontat nu e oricum în vânzările
     * decontului; scăzut și ca rambursare, organizatorul pierdea suma de două
     * ori (ev. 4630: −300, 4855: −247).
     */
    public static function deductibleRefundItems(int $eventId, array $refundIds, ?int $payoutId = null): \Illuminate\Database\Eloquent\Builder
    {
        $q = MarketplaceRefundItem::query()
            ->whereIn('refund_request_id', $refundIds ?: [0])
            ->where('marketplace_refund_items.status', 'refunded')
            ->forEvent($eventId);

        $cutoff = static::refundDeductionCutoff($eventId, $payoutId);
        if (! $cutoff) {
            return $q->whereRaw('1 = 0');
        }

        // Plătit anterior = vândut până la decontul anterior ȘI rambursat după
        // el. Rambursat înainte, biletul nu mai era în vânzările acelui decont.
        return $q->whereIn('marketplace_refund_items.ticket_id', function ($s) use ($cutoff) {
            $s->select('t.id')->from('tickets as t')
                ->join('orders as o', 'o.id', '=', 't.order_id')
                ->where('o.created_at', '<=', $cutoff);
        })->whereIn('marketplace_refund_items.refund_request_id', function ($s) use ($cutoff) {
            $s->select('rrc.id')->from('marketplace_refund_requests as rrc')
                ->whereRaw('COALESCE(rrc.completed_at, rrc.updated_at) > ?', [$cutoff]);
        });
    }

    public static function deductibleRefundTotal(int $eventId, array $refundIds, ?int $payoutId = null): float
    {
        return round((float) static::deductibleRefundItems($eventId, $refundIds, $payoutId)->sum('marketplace_refund_items.face_value'), 2);
    }

    /** @return array<int> doar cererile de rambursare care au ceva de scăzut */
    public static function filterDeductibleRefundIds(int $eventId, array $refundIds, ?int $payoutId = null): array
    {
        return static::deductibleRefundItems($eventId, $refundIds, $payoutId)
            ->distinct()->pluck('refund_request_id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public static function resolveNextPeriodStart(int $eventId, int $organizerId, \App\Models\Event $event): ?\Carbon\Carbon
    {
        $lastPrior = static::query()
            ->where('event_id', $eventId)
            ->where('marketplace_organizer_id', $organizerId)
            ->whereIn('status', ['pending', 'approved', 'processing', 'completed'])
            ->orderByDesc('created_at')
            ->first(['id', 'created_at']);

        if ($lastPrior && $lastPrior->created_at) {
            return $lastPrior->created_at;
        }

        return $event->created_at ? \Carbon\Carbon::parse($event->created_at) : null;
    }

    protected $casts = [
        'amount' => 'decimal:2',
        'gross_amount' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'refund_amount' => 'decimal:2',
        'fees_amount' => 'decimal:2',
        'adjustments_amount' => 'decimal:2',
        'net_override' => 'decimal:2',
        'invoiced_commission_amount' => 'decimal:2',
        'period_start' => 'date',
        'period_end' => 'date',
        'payout_method' => 'array',
        'ticket_breakdown' => 'array',
        'approved_at' => 'datetime',
        'processed_at' => 'datetime',
        'completed_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    /** Per-instance memo for getPosCommissionTotal() — not persisted. */
    protected ?float $posCommissionCache = null;

    /**
     * Memoized final-net total for getFinalNetAmountAttribute(). Avoids
     * re-querying orders.discount_amount on every accessor read within
     * the same request (table column reads it once per row already, but
     * blade reads / repeated calls within a single request bunch up).
     */
    protected ?float $finalNetAmountCache = null;

    /**
     * Final payable amount that matches what the PDF prints on row E
     * ("VALOARE TOTALA de achitat   E = A − B − C − D"):
     *
     *   organizer_net = Σ(effective_price_per_ticket) over the LATEST
     *                   `qty` tickets per type from the saved breakdown.
     *   final         = organizer_net − refund_amount − advance
     *
     * "Effective price" is read straight off Ticket::getEffectivePrice()
     * which returns price − meta.discount_amount written at checkout.
     * Per-ticket source of truth — no proportional allocation, no scaling,
     * no decimals (as long as promo percentages were applied to integer
     * catalog prices, which is the convention).
     *
     * For payouts on the same event split across multiple deconturi: the
     * "latest N" selector skips the older tickets that belong to prior
     * payouts, so each ticket lands on exactly one decont.
     *
     * Used by the /marketplace/payouts list column + the decont PDF
     * row 1a so both surfaces show the same figure.
     */
    public function getFinalNetAmountAttribute(): float
    {
        if ($this->finalNetAmountCache !== null) {
            return $this->finalNetAmountCache;
        }

        // Admin net-payable override. Set only on the rare payout whose automatic
        // net is wrong (e.g. a fraud-adjusted decont). NULL on every existing
        // payout, so this branch is inert unless an admin explicitly pins a value
        // — behaviour for all other payouts is completely unchanged.
        if ($this->net_override !== null) {
            $this->finalNetAmountCache = round((float) $this->net_override, 2);
            return $this->finalNetAmountCache;
        }

        // Comision inclus facturat separat: de plată = netul salvat + comisionul
        // nereținut. Același număr ca transferul și PDF-ul (E), cu reducerile scăzute.
        if ($this->invoiced_commission_amount !== null) {
            $this->finalNetAmountCache = round(max(0.0, (float) $this->amount + $this->invoicedCommission()), 2);
            return $this->finalNetAmountCache;
        }

        // computeOrganizerNetFromTickets already filters the underlying
        // tickets query by status IN ('valid', 'used'), so refunded
        // tickets are excluded from $organizerNet. Subtracting
        // $this->refund_amount on top of that was a DOUBLE deduction
        // — payout 3052 came out as 2,920 instead of 3,200 (refund
        // nominal 280 subtracted twice).
        //
        // The exception: refund items whose commission_refunded=true.
        // Those represent refunds where the marketplace gave back the
        // commission too, meaning the ORGANIZER absorbs the face-value
        // loss (current Ambilet model). Subtract those, but ONLY those.
        // Refunds with commission_refunded=false are tracked for
        // reporting but don't deduct from the organizer's payment.
        // Net de plată is mode-conditional to match the PDF's E value:
        //
        // INCLUDED (commission baked into ticket price):
        //   A = customer gross (money in through processor)
        //   D = 0 (no separate invoice line; commission billed via organizer
        //          invoice separately)
        //   E = A − B − C = customer gross − refunds − advance
        //
        //   BOTH refund kinds (deductible + informational) subtract here —
        //   both are money that went OUT via the processor. The distinction
        //   only matters for who eats the commission-loss on the refunded
        //   ticket, not for the cash-flow shown on the decont.
        //
        // ON-TOP (commission added on top of ticket price):
        //   A = organizer's clean slice = getBreakdownTotals()[…].net
        //   D = 0 (Ambilet already collected commission from customer)
        //   E = A − B − C with only deductible refunds subtracting
        //   (informational refunds are absorbed by Ambilet's pool, so the
        //   organizer's slice stays whole — historical semantic preserved).
        //
        // Both branches match the PDF's {{payout_amount}} computation in
        // MarketplaceTaxTemplate::getVariablesForContext.
        $isIncluded = ($this->commission_mode ?? 'included') !== 'added_on_top';
        $totals = $this->getBreakdownTotals();

        if ($this->usesAutoRefunds()) {
            // Rambursări luate automat: se scade doar refund_amount (bilete
            // plătite anterior); cele informative nu sunt nici în vânzări.
            $baseAmount = $isIncluded
                ? ($totals['online']['gross'] ?? 0) + ($totals['pos']['gross'] ?? 0)
                : ($totals['online']['net'] ?? 0) + ($totals['pos']['net'] ?? 0);
            $refundToSubtract = (float) $this->refund_amount;
        } elseif ($isIncluded) {
            $baseAmount = ($totals['online']['gross'] ?? 0) + ($totals['pos']['gross'] ?? 0);
            $refundToSubtract = $this->deductible_refund_amount + $this->informational_refund_amount;
        } else {
            $baseAmount = ($totals['online']['net'] ?? 0) + ($totals['pos']['net'] ?? 0);
            $refundToSubtract = $this->refundsAlreadyExcludedFromNet() ? 0.0 : $this->deductible_refund_amount;
        }

        // Legacy fallback: very old payouts pre-ticket_breakdown snapshot
        // fall back to the live compute — imperfect on included, but keeps
        // historic behaviour intact for archived data.
        if ($baseAmount <= 0.001 && empty($this->ticket_breakdown)) {
            $baseAmount = $this->computeOrganizerNetFromTickets();
        }

        $advance = (float) (($this->payout_method['advance_amount'] ?? null) ?? 0);

        $this->finalNetAmountCache = max(0.0, round($baseAmount - $advance - $refundToSubtract, 2));
        return $this->finalNetAmountCache;
    }

    /**
     * Comision peste pret: suma platita (amount) e deja egala cu biletele din
     * snapshot, iar biletele rambursate nu sunt in snapshot (status refunded).
     * Rambursarile legate apar doar ca rand informativ (PDF 1a/2a); scaderea
     * lor din net ar fi a doua oara. Ex.: decont 3671, 12844 platit, 940
     * rambursari legate. Deconturile vechi cu amount = snapshot - rambursare
     * (3055, 3079, 3437) raman pe calculul vechi.
     */
    public function refundsAlreadyExcludedFromNet(): bool
    {
        if (($this->commission_mode ?? 'included') !== 'added_on_top' || $this->net_override !== null) {
            return false;
        }
        if ($this->usesAutoRefunds()) {
            return false;
        }
        if ($this->deductible_refund_amount < 0.01 || empty($this->ticket_breakdown)) {
            return false;
        }

        $totals = $this->getBreakdownTotals();
        $snapshotNet = ($totals['online']['net'] ?? 0) + ($totals['pos']['net'] ?? 0);
        $advance = (float) (($this->payout_method['advance_amount'] ?? null) ?? 0);

        return $snapshotNet > 0.01 && abs((float) $this->amount - ($snapshotNet - $advance)) < 0.01;
    }

    /**
     * Organizer net for this payout, read from the frozen ticket_breakdown
     * snapshot (getBreakdownTotals). This is the same net rendered per-row
     * on the page ("Sumă netă bilete online / POS") and in the PDF's row
     * 1a — so surfaces stay consistent instead of showing gross-as-net on
     * included-commission events.
     *
     * Legacy fallback: when the snapshot is empty (very old payouts pre-
     * ticket_breakdown), falls back to the live compute — imperfect on
     * included, but preserves historic behaviour for those specific rows.
     */
    public function getBreakdownNetTotal(): float
    {
        $totals = $this->getBreakdownTotals();
        $net = round(($totals['online']['net'] ?? 0) + ($totals['pos']['net'] ?? 0), 2);
        if ($net > 0.001 || !empty($this->ticket_breakdown)) {
            return $net;
        }
        return $this->computeOrganizerNetFromTickets();
    }

    /**
     * Refund face-value sum that DOES come out of the organizer's slice.
     * Reads MarketplaceRefundItem rows whose refund_request is linked to
     * this payout AND commission_refunded=true (marketplace handed back
     * the commission too → organizer eats the face value).
     *
     * When commission_refunded=false (marketplace kept the ticketing
     * fee), the marketplace absorbs the face value out of its commission
     * pool — organizer stays whole. Confirmed with operator on payout
     * 3138 / MKT-FFNIQWKJ: PDF row E should equal organizer_net (5.950
     * for 85 × 70), not organizer_net − refund.
     */
    public function getDeductibleRefundAmountAttribute(): float
    {
        if ($this->usesAutoRefunds()) {
            return round((float) $this->refund_amount, 2);
        }

        $sum = (float) \App\Models\MarketplaceRefundItem::query()
            ->whereHas('refundRequest', function ($q) {
                $q->where('marketplace_payout_id', $this->id)
                  ->whereIn('status', ['refunded', 'partially_refunded']);
            })
            ->where('status', 'refunded')
            ->where('commission_refunded', true)
            ->forEvent($this->event_id)
            ->sum('face_value');
        return round($sum, 2);
    }

    /**
     * Refund face-value sum that's tracked for reporting but does NOT
     * deduct from the organizer's payment (commission_refunded=false).
     * The marketplace covers the customer side from its own commission
     * pool; the organizer's slice stays whole.
     *
     * Legacy fallback: when the payout pre-dates per-item refund tracking
     * (no MarketplaceRefundItem rows linked) but `refund_amount` is
     * populated on the payout row, we surface that as informational so
     * the existing decont still shows the refund — and crucially, doesn't
     * deduct it, matching the historic behavior the original final_net
     * accessor encoded.
     */
    public function getInformationalRefundAmountAttribute(): float
    {
        if ($this->usesAutoRefunds()) {
            return $this->informativeRefundTotal();
        }

        $sum = (float) \App\Models\MarketplaceRefundItem::query()
            ->whereHas('refundRequest', function ($q) {
                $q->where('marketplace_payout_id', $this->id)
                  ->whereIn('status', ['refunded', 'partially_refunded']);
            })
            ->where('status', 'refunded')
            ->where('commission_refunded', false)
            ->forEvent($this->event_id)
            ->sum('face_value');

        // Legacy fallback only when ZERO refund_items found at all.
        if ($sum < 0.01) {
            $itemsExist = \App\Models\MarketplaceRefundItem::query()
                ->whereHas('refundRequest', function ($q) {
                    $q->where('marketplace_payout_id', $this->id)
                      ->whereIn('status', ['refunded', 'partially_refunded']);
                })
                ->exists();
            if (!$itemsExist) {
                $legacy = (float) ($this->refund_amount ?? 0);
                if ($legacy > 0.01) {
                    return round($legacy, 2);
                }
            }
        }

        return round($sum, 2);
    }

    /**
     * Σ(Ticket::getEffectivePrice()) over the LATEST qty tickets per type
     * (qty taken from this payout's saved ticket_breakdown). Skips POS
     * type IDs the same way the breakdown snapshot does. Public so the
     * recompute command + PDF renderer can reuse it.
     */
    public function computeOrganizerNetFromTickets(): float
    {
        if (!$this->event_id) {
            return (float) ($this->amount ?? 0);
        }

        $qtyByType = [];
        foreach (($this->ticket_breakdown ?? []) as $item) {
            $ttId = (int) ($item['ticket_type_id'] ?? 0);
            $qty = (int) ($item['quantity'] ?? $item['qty'] ?? 0);
            if ($ttId > 0 && $qty > 0) {
                $qtyByType[$ttId] = ($qtyByType[$ttId] ?? 0) + $qty;
            }
        }
        if (empty($qtyByType)) {
            return (float) ($this->amount ?? $this->gross_amount ?? 0);
        }

        // Cutoff at payout.created_at — orders created after this payout
        // belong to a later one. Without it, "latest N" would silently
        // pull future-dated orders into this payout's total.
        $cutoff = $this->created_at;

        $tickets = \App\Models\Ticket::with(['ticketType:id,price_cents,sale_price_cents', 'order:id,created_at'])
            ->whereHas('ticketType', fn ($qq) => $qq->where('event_id', $this->event_id)->whereRaw(\App\Support\TestPos::notTypeSql('ticket_types')))
            ->whereIn('ticket_type_id', array_keys($qtyByType))
            ->whereIn('status', ['valid', 'used'])
            ->whereHas('order', function ($qq) use ($cutoff) {
                $qq->whereIn('status', \App\Services\Marketplace\SalesBreakdownService::PAID_ORDER_STATUSES)
                    ->where('source', '!=', 'external_import')
                    ->whereNotIn('source', \App\Services\Marketplace\SalesBreakdownService::POS_SOURCES)
                    ->whereNotIn('source', \App\Support\TestPos::ORDER_SOURCES);
                if ($cutoff) {
                    $qq->where('created_at', '<=', $cutoff);
                }
            })
            ->get(['id', 'ticket_type_id', 'order_id', 'price', 'meta', 'status']);

        if ($tickets->isEmpty()) {
            return (float) ($this->amount ?? 0);
        }

        $tickets = $tickets->sortByDesc(function ($t) {
            return [$t->order?->created_at?->timestamp ?? 0, $t->id];
        });

        $total = 0.0;
        foreach ($tickets->groupBy('ticket_type_id') as $ttId => $group) {
            $needed = (int) ($qtyByType[(int) $ttId] ?? 0);
            if ($needed <= 0) continue;
            foreach ($group->take($needed) as $t) {
                $eff = (float) $t->getEffectivePrice();
                if ($eff > 0) {
                    $total += $eff;
                }
            }
        }

        return round($total, 2);
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($payout) {
            if (empty($payout->reference)) {
                $payout->reference = ($payout->isAdvance() ? 'AV-' : 'PAY-') . strtoupper(Str::random(8));
            }
            // Assign the marketplace-configurable decont series (prefix +
            // incrementing counter). Saved on the row at creation so it is
            // immutable thereafter. Existing payouts are never touched.
            // Avansurile nu sunt deconturi — nu consumă numere din serie.
            if (!$payout->isAdvance()) {
                $payout->assignDecontSeries();
            }
            // Some deconts are born already paid (advances, zero-amount ones).
            if (static::actorColumnsEnabled()) {
                $payout->created_by ??= static::actingAdminId();
                if ($payout->status === 'completed') {
                    $payout->completed_by ??= static::actingAdminId();
                }
            }
        });

        // Every path that marks a decont paid ends in a status change, so
        // this is the one place that sees them all.
        static::updating(function (self $payout) {
            if ($payout->isDirty('status') && $payout->status === 'completed' && static::actorColumnsEnabled()) {
                $payout->completed_by ??= static::actingAdminId();
            }
        });

        // Compensarea din avans urmează statusul decontului: intră în circuit
        // (aprobat / în procesare) → se acoperă din avans; iese din circuit
        // (respins, anulat, înapoi la pending) → avansul se eliberează. Suma
        // unui decont încă neplătit s-a schimbat → se recalculează compensarea.
        // Abonamente: un decont respins sau anulat eliberează rândurile lui
        static::saved(function (self $payout) {
            if ($payout->wasChanged('status') && in_array($payout->status, ['rejected', 'cancelled'], true)) {
                \App\Services\Passes\PassSettlements::unlinkPayout((int) $payout->id);
            }
        });

        static::saved(function (self $payout) {
            if ($payout->isAdvance() || !static::advancesEnabled()) {
                return;
            }

            $statusChanged = $payout->wasRecentlyCreated || $payout->wasChanged('status');

            if (!in_array($payout->status, static::ADVANCE_CONSUMING_STATUSES, true)) {
                if ($statusChanged) {
                    $payout->releaseAdvanceAllocations();
                }

                return;
            }

            if ($payout->status === 'completed') {
                return;
            }

            if ($payout->wasChanged('amount') && !$payout->wasRecentlyCreated) {
                $payout->releaseAdvanceAllocations();
                $payout->allocateFromAdvances();
            } elseif ($statusChanged) {
                $payout->allocateFromAdvances();
            } else {
                return;
            }

            $payout->completeIfCoveredByAdvance();
        });

        static::created(function ($payout) {
            // Append payout ID to reference (e.g., PAY-QGTQJTNF-1)
            if (!str_ends_with($payout->reference, '-' . $payout->id)) {
                $payout->updateQuietly(['reference' => $payout->reference . '-' . $payout->id]);
            }
        });
    }

    /**
     * Assign the decont series from the owning marketplace client's settings:
     * `decont_prefix` + incrementing `decont_next_number` (no zero-padding,
     * e.g. DECAMB1, DECAMB2...). Idempotent — does nothing if a series is
     * already set or the client can't be resolved. The counter is read and
     * bumped under a row lock so concurrent creations never collide.
     */
    public function assignDecontSeries(): void
    {
        if (!empty($this->decont_series)) {
            return;
        }
        if (!$this->marketplace_client_id) {
            return;
        }

        DB::transaction(function () {
            $client = MarketplaceClient::whereKey($this->marketplace_client_id)
                ->lockForUpdate()
                ->first();
            if (!$client) {
                return;
            }

            $settings = $client->settings ?? [];
            $prefix = $settings['decont_prefix'] ?? 'DEC';
            $next = (int) ($settings['decont_next_number'] ?? 1);
            if ($next < 1) {
                $next = 1;
            }

            $this->decont_series = $prefix . $next;

            $settings['decont_next_number'] = $next + 1;
            $client->updateQuietly(['settings' => $settings]);
        });
    }

    // =========================================
    // Relationships
    // =========================================

    public function marketplaceClient(): BelongsTo
    {
        return $this->belongsTo(MarketplaceClient::class);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(MarketplaceOrganizer::class, 'marketplace_organizer_id');
    }

    /**
     * Legal identity of the ORGANIZER party (client / beneficiary) for any
     * invoice tied to THIS payout, as {name, cui, reg_com, address}.
     *
     * Leisure per-society deconturi are tagged issuing_company='secondary'
     * and must bill the SECONDARY society (e.g. "Csomadcom SRL"), NOT the
     * organizer's primary company (e.g. "Asociatia Pro Szent Anna"). This
     * mirrors the swap the decont PDF already performs in
     * MarketplaceTaxTemplate::getVariablesForContext so the invoice and the
     * decont always name the same society. Ordinary payouts (issuing_company
     * null) resolve to the primary company, unchanged.
     *
     * @return array{name:string,cui:string,reg_com:string,address:string}
     */
    public function organizerInvoiceParty(): array
    {
        $organizer = $this->organizer;
        if (!$organizer) {
            return ['name' => '', 'cui' => '', 'reg_com' => '', 'address' => '', 'is_pf' => false];
        }

        $company = ($this->issuing_company === 'secondary' && $organizer->has_secondary_issuer)
            ? 'secondary'
            : 'primary';
        $d = $organizer->getIssuerData($company);

        $address = implode(', ', array_filter([
            $d['address'] ?? null,
            $d['city'] ?? null,
            $d['county'] ?? null,
        ]));

        // Snapshotting is_pf into meta.client (via callers that write this
        // array to invoice.meta.client) so the invoice template can render
        // "CNP" instead of "C.I.F." in its rendered PDF even years after
        // the organizer's person_type is toggled. Secondary company is
        // ALWAYS a legal entity — the PF flag only applies when we ended
        // up on the primary branch of getIssuerData.
        $isPF = $company === 'primary' && (($organizer->person_type ?? null) === 'pf');

        return [
            'name' => (string) ($d['name'] ?: $organizer->name),
            'cui' => (string) ($d['tax_id'] ?? ''),
            'reg_com' => (string) ($d['registration'] ?? ''),
            'address' => $address,
            'is_pf' => $isPF,
        ];
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(MarketplaceAdmin::class, 'approved_by');
    }

    public function processedByUser(): BelongsTo
    {
        return $this->belongsTo(MarketplaceAdmin::class, 'processed_by');
    }

    public function rejectedByUser(): BelongsTo
    {
        return $this->belongsTo(MarketplaceAdmin::class, 'rejected_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(MarketplaceTransaction::class);
    }

    public function decontDocument(): HasOne
    {
        return $this->hasOne(OrganizerDocument::class, 'marketplace_payout_id')
            ->where('document_type', 'decont');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Al câtelea decont e acesta pe eveniment (1, 2, 3…): deconturile
     * aprobate, în procesare sau finalizate ale organizatorului pe același
     * eveniment, în ordinea creării. Avansurile și deconturile respinse nu
     * se numără; decontul curent se numără mereu.
     */
    public function decontOrdinal(): int
    {
        if (! $this->event_id) {
            return 1;
        }

        return static::query()
            ->where('event_id', $this->event_id)
            ->where('marketplace_organizer_id', $this->marketplace_organizer_id)
            ->whereIn('status', ['approved', 'processing', 'completed'])
            ->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', 'advance'))
            ->where('id', '<', $this->id)
            ->count() + 1;
    }

    /**
     * Nume de fișier pentru documentele decontului:
     * „{număr} - {firmă organizator} - {data eveniment} - {oraș}[ - dN].pdf”,
     * fără diacritice și fără caractere interzise în nume de fișiere.
     */
    public function documentFileName(string $number, bool $withOrdinal = false): string
    {
        $event = $this->event;
        $date = $event?->event_date ?? $event?->range_start_date ?? $event?->starts_at;
        $city = $event?->venue?->city ?: $event?->marketplaceCity?->name;
        if (is_array($city)) {
            $city = $city['ro'] ?? $city['en'] ?? (collect($city)->first() ?: null);
        }

        $party = $this->organizerInvoiceParty();
        $company = $party['name'] ?: ($this->organizer?->company_name ?: $this->organizer?->name);

        return self::buildFileName([
            $number,
            $company,
            $date ? \Illuminate\Support\Carbon::parse($date)->format('d.m.Y') : null,
            $city,
            ($withOrdinal && $this->event_id) ? 'd' . $this->decontOrdinal() : null,
        ]);
    }

    /** Numele PDF-ului de decont, după seria AmBilet (DECAMB…). */
    public function decontPdfFileName(): string
    {
        return $this->documentFileName($this->decont_series ?: ($this->reference ?: 'Decont ' . $this->id), true);
    }

    /** @param  array<int, mixed>  $parts */
    public static function buildFileName(array $parts): string
    {
        $clean = [];
        foreach ($parts as $part) {
            $part = \Illuminate\Support\Str::ascii((string) $part);
            $part = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|', "\0"], ' ', $part);
            $part = trim(preg_replace('/\s+/', ' ', $part), " .-");
            if ($part !== '') {
                $clean[] = $part;
            }
        }

        $name = \Illuminate\Support\Str::limit(implode(' - ', $clean) ?: 'document', 180, '');

        return $name . '.pdf';
    }

    /**
     * Calea pe disc pentru un document al organizatorului, cu numele dat.
     * Dacă există deja un fișier cu același nume, îl pune într-un subfolder
     * cu data generării, ca să nu-l suprascrie.
     */
    public static function uniqueDocumentPath(int $organizerId, string $fileName): string
    {
        $path = "organizer-documents/{$organizerId}/{$fileName}";
        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            $path = "organizer-documents/{$organizerId}/" . now()->format('YmdHis') . "/{$fileName}";
        }

        return $path;
    }

    /**
     * MarketplaceRefundRequests explicitly attached to THIS payout (the
     * operator picked them in the manual modal / edit-tickets action).
     * Each linked refund's amount is deducted from this payout's net,
     * and the refund appears in this payout's PDF document instead of
     * being treated as an unaccounted-for event-level deduction.
     */
    /** Ca decont: din ce avansuri a fost acoperit. */
    public function advanceAllocations(): HasMany
    {
        return $this->hasMany(MarketplacePayoutAdvanceAllocation::class, 'payout_id');
    }

    /** Ca avans: ce deconturi a acoperit. */
    public function allocationsFromAdvance(): HasMany
    {
        return $this->hasMany(MarketplacePayoutAdvanceAllocation::class, 'advance_payout_id');
    }

    public function includedRefunds(): HasMany
    {
        return $this->hasMany(MarketplaceRefundRequest::class, 'marketplace_payout_id')
            ->whereIn('status', [
                MarketplaceRefundRequest::STATUS_REFUNDED,
                MarketplaceRefundRequest::STATUS_PARTIALLY_REFUNDED,
            ]);
    }

    /**
     * Sync the set of refunds linked to this payout. Pass the FULL list of
     * refund_request IDs that should be linked — anything currently linked
     * but not in the list is unlinked (set to null), and anything in the
     * list not yet linked is linked. Recomputes refund_amount from the
     * face_value of the linked refund items.
     *
     * Returns the new refund_amount total so the caller can adjust
     * payout.amount accordingly.
     */
    public function syncIncludedRefunds(array $refundIds): float
    {
        $refundIds = array_values(array_unique(array_filter(array_map('intval', $refundIds))));

        // Decont pe eveniment: se leagă toate rambursările primite, dar se scad
        // doar cele ale biletelor plătite deja într-un decont anterior. Restul
        // apar doar informativ (rândul 2 din PDF, factura organizator).
        if ($this->event_id) {
            return $this->applyAutoRefunds($refundIds);
        }

        // 1. Unlink refunds currently linked to this payout but no longer wanted.
        MarketplaceRefundRequest::where('marketplace_payout_id', $this->id)
            ->whereNotIn('id', $refundIds ?: [0])
            ->update(['marketplace_payout_id' => null]);

        // 2. Link the requested refunds to this payout. We deliberately allow
        //    re-linking refunds that were attached to ANOTHER payout — the
        //    operator may be redistributing. The other payout's refund_amount
        //    becomes stale until its own syncIncludedRefunds runs.
        if (!empty($refundIds)) {
            MarketplaceRefundRequest::whereIn('id', $refundIds)
                ->update(['marketplace_payout_id' => $this->id]);
        }

        // 3. Recompute refund_amount: sum of face_value across the linked
        //    refund items (canonical per-ticket refund value).
        $total = $this->event_id
            ? static::deductibleRefundTotal((int) $this->event_id, $refundIds, $this->id)
            : (float) MarketplaceRefundItem::query()
                ->join('marketplace_refund_requests as rr', 'rr.id', '=', 'marketplace_refund_items.refund_request_id')
                ->where('rr.marketplace_payout_id', $this->id)
                ->where('marketplace_refund_items.status', 'refunded')
                ->sum('marketplace_refund_items.face_value');

        $this->update(['refund_amount' => round($total, 2)]);

        return round($total, 2);
    }

    /**
     * Rambursările pe care sistemul le ia singur într-un decont: ale
     * evenimentului, încă nelegate de alt decont, intrate până la $asOf.
     *
     * @return array<int>
     */
    public static function autoRefundIdsForEvent(int $eventId, ?\Carbon\CarbonInterface $asOf = null, ?int $payoutId = null): array
    {
        return MarketplaceRefundRequest::query()
            ->touchingEvent($eventId)
            ->whereIn('status', [
                MarketplaceRefundRequest::STATUS_REFUNDED,
                MarketplaceRefundRequest::STATUS_PARTIALLY_REFUNDED,
            ])
            ->where(function ($q) use ($payoutId, $asOf) {
                $q->where(function ($u) use ($asOf) {
                    $u->whereNull('marketplace_payout_id')
                        ->when($asOf, fn ($w) => $w->where('created_at', '<=', $asOf));
                });
                // Cele deja legate de acest decont rămân, indiferent de dată.
                if ($payoutId) {
                    $q->orWhere('marketplace_payout_id', $payoutId);
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Leagă rambursările de decont. refund_amount = doar ce se scade din plată
     * (bilete plătite deja într-un decont anterior); id-urile acelor itemi se
     * păstrează în payout_method.refunds_auto ca PDF-ul și pagina să le
     * deosebească de cele informative.
     */
    public function applyAutoRefunds(array $refundIds): float
    {
        $refundIds = array_values(array_unique(array_filter(array_map('intval', $refundIds))));

        MarketplaceRefundRequest::where('marketplace_payout_id', $this->id)
            ->whereNotIn('id', $refundIds ?: [0])
            ->update(['marketplace_payout_id' => null]);

        if (!empty($refundIds)) {
            MarketplaceRefundRequest::whereIn('id', $refundIds)
                ->update(['marketplace_payout_id' => $this->id]);
        }

        $deducted = static::deductibleRefundItems((int) $this->event_id, $refundIds, $this->id)
            ->get(['marketplace_refund_items.id', 'marketplace_refund_items.face_value']);
        $total = round((float) $deducted->sum('face_value'), 2);

        $method = $this->payout_method ?? [];
        $method['refunds_auto'] = [
            'deducted_item_ids' => $deducted->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
        ];

        $this->update([
            'refund_amount' => $total,
            'payout_method' => $method,
        ]);

        return $total;
    }

    /**
     * Lista (doar citire) cu rambursările pe care decontul le ia singur, cu ce
     * se întâmplă cu fiecare. Folosită în ferestrele de creare / editare.
     */
    public static function autoRefundsSummaryHtml(int $eventId, array $refundIds, ?int $payoutId = null): string
    {
        if (empty($refundIds)) {
            return '<div style="font-size:12px;color:#6b7280;">Nu există rambursări pe acest eveniment care să nu fie deja într-un alt decont.</div>';
        }

        $refunds = MarketplaceRefundRequest::whereIn('id', $refundIds)
            ->orderBy('completed_at')
            ->get(['id', 'reference', 'approved_amount', 'completed_at']);
        $totals = MarketplaceRefundRequest::eventRefundTotals($refunds->pluck('id'), $eventId);
        $deductedByRequest = static::deductibleRefundItems($eventId, $refundIds, $payoutId)
            ->selectRaw('marketplace_refund_items.refund_request_id as rid, SUM(marketplace_refund_items.face_value) as total')
            ->groupBy('marketplace_refund_items.refund_request_id')
            ->pluck('total', 'rid');

        $fmt = fn ($v) => number_format((float) $v, 2, ',', '.') . ' RON';
        $rows = '';
        $sumDeducted = 0.0;
        $sumInfo = 0.0;
        foreach ($refunds as $r) {
            $value = (float) ($totals[$r->id] ?? $r->approved_amount);
            $deducted = (float) ($deductedByRequest[$r->id] ?? 0);
            $info = max(0.0, $value - $deducted);
            $sumDeducted += $deducted;
            $sumInfo += $info;

            $status = $deducted > 0.005
                ? '<span style="color:#b91c1c;font-weight:600;">se scade ' . e($fmt($deducted)) . '</span>'
                    . ($info > 0.005 ? ' · <span style="color:#6b7280;">informativ ' . e($fmt($info)) . '</span>' : '')
                : '<span style="color:#6b7280;">doar informativ</span>';

            $rows .= '<tr>'
                . '<td style="padding:4px 8px;">' . e($r->reference) . '</td>'
                . '<td style="padding:4px 8px;">' . e(optional($r->completed_at)->format('d.m.Y') ?: '—') . '</td>'
                . '<td style="padding:4px 8px;text-align:right;font-family:monospace;">' . e($fmt($value)) . '</td>'
                . '<td style="padding:4px 8px;">' . $status . '</td>'
                . '</tr>';
        }

        return '<div style="font-size:12px;">'
            . '<table style="width:100%;border-collapse:collapse;">' . $rows . '</table>'
            . '<div style="margin-top:6px;color:#374151;">Se scad din plată: <b>' . e($fmt($sumDeducted)) . '</b> (bilete plătite într-un decont anterior)'
            . ' · Doar informativ: <b>' . e($fmt($sumInfo)) . '</b> (bilete rambursate înainte de decontare, neincluse în vânzări)</div>'
            . '</div>';
    }

    /**
     * Decont cerut de organizator: leagă rambursările evenimentului intrate
     * până la cerere, ca la decontul creat din panou. Suma nu se schimbă:
     * organizatorul a cerut din sold, iar soldul exclude deja biletele
     * rambursate. Nu face nimic dacă decontul le are deja.
     */
    public function linkAutoRefundsIfMissing(): void
    {
        if (!$this->event_id || $this->usesAutoRefunds() || $this->isAdvance()
            || in_array($this->status, ['completed', 'rejected', 'cancelled'], true)) {
            return;
        }

        $this->applyAutoRefunds(static::autoRefundIdsForEvent(
            (int) $this->event_id,
            $this->created_at ?? now(),
            $this->id
        ));
    }

    /** Decont cu rambursări luate automat (scăzute vs. informative). */
    public function usesAutoRefunds(): bool
    {
        return is_array($this->payout_method['refunds_auto'] ?? null);
    }

    /** @return array<int> itemii de rambursare scăzuți din plata acestui decont */
    public function deductedRefundItemIds(): array
    {
        return array_map('intval', $this->payout_method['refunds_auto']['deducted_item_ids'] ?? []);
    }

    /** Itemii rambursați legați de decont, doar biletele acestui eveniment. */
    public function linkedRefundItemsQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return MarketplaceRefundItem::query()
            ->whereHas('refundRequest', function ($q) {
                $q->where('marketplace_payout_id', $this->id)
                  ->whereIn('status', ['refunded', 'partially_refunded']);
            })
            ->where('status', 'refunded')
            ->forEvent($this->event_id);
    }

    /**
     * Rambursări legate dar nescăzute: bilete rambursate înainte să fie
     * decontate, deci neincluse nici în vânzări. Doar informativ.
     */
    public function informativeRefundTotal(): float
    {
        if (!$this->usesAutoRefunds()) {
            return 0.0;
        }

        return round((float) $this->linkedRefundItemsQuery()
            ->whereNotIn('marketplace_refund_items.id', $this->deductedRefundItemIds() ?: [0])
            ->sum('face_value'), 2);
    }

    public function invoice(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        // Regular invoice (commission billed for online ticket sales) — excludes POS-commission invoices
        // Supplementary invoices (meta.supplement_of) bill an amount missed by
        // an invoice already in SPV; they never stand in for the main one.
        return $this->hasOne(\App\Models\Invoice::class, 'marketplace_payout_id')
            ->where(function ($q) {
                $q->whereNull('meta->is_pos_commission')
                    ->orWhere('meta->is_pos_commission', false);
            })
            ->whereNull('meta->supplement_of');
    }

    public function invoicesForPayout(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        // Every invoice linked to this payout (organizer + general_client + POS
        // commission). Used by API surfaces that need the full set — e.g. the
        // leisure organizer /organizator/deconturi page lists all Oblio-sent
        // invoices per payout in an accordion.
        return $this->hasMany(\App\Models\Invoice::class, 'marketplace_payout_id');
    }

    public function posInvoice(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        // Separate invoice that charges the organizer for commissions on POS/app sales,
        // since that money never flowed through the marketplace.
        return $this->hasOne(\App\Models\Invoice::class, 'marketplace_payout_id')
            ->where('meta->is_pos_commission', true);
    }

    /**
     * Split gross / commission / discount / extras / net for this payout
     * across online vs POS rows of the breakdown. POS rows are those whose
     * ticket_type sells exclusively via pos_app orders (see getPosTicketTypeIds()).
     *
     * Per-line math mirrors the "Detalii bilete" blade:
     *   gross = price*qty (+ commission for added_on_top → what the customer paid)
     *   commission = commission_per_ticket * qty
     *   discount = per-row when present in snapshot, else allocated from order-level
     *              discounts via getDiscountsPerTicketType()
     *   extras = per-row only (insurance, cultural-card surcharge); legacy
     *            snapshots don't track this
     *   net = gross - commission - discount - extras
     *
     * @return array{
     *   online: array{gross: float, commission: float, discount: float, extras: float, net: float},
     *   pos: array{gross: float, commission: float, discount: float, extras: float, net: float}
     * }
     */
    public function getBreakdownTotals(): array
    {
        $breakdown = $this->ticket_breakdown ?? [];
        $posSet = array_flip($this->getPosTicketTypeIds());
        $result = [
            'online' => ['gross' => 0.0, 'commission' => 0.0, 'discount' => 0.0, 'extras' => 0.0, 'net' => 0.0],
            'pos'    => ['gross' => 0.0, 'commission' => 0.0, 'discount' => 0.0,'extras' => 0.0, 'net' => 0.0],
        ];

        // Legacy snapshots don't carry per-row discount; fall back to the
        // record-level allocation by ticket type.
        $hasPerRowDiscount = !empty($breakdown) && array_key_exists('discount', $breakdown[0] ?? []);
        $legacyDiscountsByType = (!empty($breakdown) && !$hasPerRowDiscount)
            ? $this->getDiscountsPerTicketType()
            : [];

        foreach ($breakdown as $item) {
            $ttId = $item['ticket_type_id'] ?? null;
            $bucket = ($ttId && isset($posSet[$ttId])) ? 'pos' : 'online';

            $price = (float) ($item['price'] ?? $item['unit_price'] ?? 0);
            $qty = (int) ($item['quantity'] ?? $item['tickets'] ?? $item['qty'] ?? 0);
            $commPer = (float) ($item['commission_per_ticket'] ?? 0);
            $itemMode = $item['commission_mode'] ?? null;
            $isOnTop = in_array($itemMode, ['added_on_top', 'on_top'], true);

            // Prefer the snapshot's stored values when present — same precedence
            // as $net below. Recomputing from `price × qty` drifts by cents when
            // the stored `price` was a weighted-average rounded to 4 decimals
            // (e.g. ADULT on payout 3296: stored gross=9102.00 vs recompute
            // 28.27 × 322 = 9102.94, +0.94). Cumulated across ticket types this
            // was the 1.37 diff between the tab Deconturi total (23,226 = sum
            // stored gross) and the payout page total (23,227.37 = sum recompute).
            $commission = isset($item['commission_amount'])
                ? (float) $item['commission_amount']
                : $commPer * $qty;
            $gross = isset($item['gross'])
                ? (float) $item['gross']
                : ($price * $qty + ($isOnTop ? $commission : 0));

            $discount = $hasPerRowDiscount
                ? (float) ($item['discount'] ?? 0)
                : (float) ($legacyDiscountsByType[$ttId] ?? 0);
            $extras = (float) ($item['extras'] ?? 0);

            // Prefer the snapshot's stored net when present (post-discount/extras);
            // else compute uniformly. The blade uses the same precedence so
            // "Net final" in the table matches what we add here.
            $net = isset($item['net'])
                ? (float) $item['net']
                : ($gross - $commission - $discount - $extras);

            $result[$bucket]['gross'] += $gross;
            $result[$bucket]['commission'] += $commission;
            $result[$bucket]['discount'] += $discount;
            $result[$bucket]['extras'] += $extras;
            $result[$bucket]['net'] += $net;
        }

        foreach ($result as $k => $v) {
            $result[$k]['gross'] = round($v['gross'], 2);
            $result[$k]['commission'] = round($v['commission'], 2);
            $result[$k]['discount'] = round($v['discount'], 2);
            $result[$k]['extras'] = round($v['extras'], 2);
            $result[$k]['net'] = round($v['net'], 2);
        }

        return $result;
    }

    /**
     * Commission value attributable to online (non-POS) tickets in this payout
     * — what the regular Factură bills (POS commission goes on a separate
     * invoice). Post-refactor both ticket_breakdown and commission_amount
     * already EXCLUDE POS, so we no longer subtract POS here (that would
     * double-discount it). Sum the breakdown when present so the invoice
     * subtotal matches the decont PDF's commission line exactly; otherwise
     * fall back to the stored commission_amount.
     */
    public function getCommissionExclPos(): float
    {
        $breakdown = $this->ticket_breakdown ?? [];
        if (!empty($breakdown)) {
            $sum = 0.0;
            foreach ($breakdown as $row) {
                $qty = (int) ($row['quantity'] ?? $row['qty'] ?? $row['tickets'] ?? 0);
                $commPer = (float) ($row['commission_per_ticket'] ?? 0);
                $sum += $qty * $commPer;
            }
            return round($sum, 2);
        }

        return round((float) ($this->commission_amount ?? 0), 2);
    }

    /**
     * Total commission value attributable to POS/app-only tickets in this payout.
     * Used to generate a separate invoice billed to the organizer.
     */
    /**
     * Total marketplace commission on this payout period's POS (mobile cash
     * app) sales. Computed live from the POS-only sales slice — NOT from
     * ticket_breakdown, which by design no longer carries POS rows (they're
     * excluded from the decont). Memoized per instance because several
     * action visible()/modal callbacks hit it on the same render.
     */
    /**
     * Filter commission / POS rows (each carrying a ticket_type_id) down to
     * THIS payout's issuing company. No-op for ordinary payouts
     * (issuing_company null) — so only leisure per-society deconturi are
     * scoped, which is what makes the organizer invoice one-per-society-per-
     * period. NULL / 'mix' / 'primary' ticket types resolve to primary.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public function filterRowsToIssuer(array $rows): array
    {
        if (!$this->issuing_company) {
            return $rows;
        }
        $issuer = $this->issuing_company;
        $map = \App\Models\TicketType::where('event_id', $this->event_id)
            ->pluck('issuing_company', 'id');

        return array_values(array_filter($rows, function ($r) use ($map, $issuer) {
            $ttId = (int) ($r['ticket_type_id'] ?? 0);
            $bucket = (($map[$ttId] ?? null) === 'secondary') ? 'secondary' : 'primary';
            return $bucket === $issuer;
        }));
    }

    /**
     * Total POS commission for THIS PAYOUT'S SLICE (period_start /
     * period_end on paid_at). Every payout that carries POS sales in its
     * window gets its own invoice — changed 2026-08-06 from event-wide
     * ("one invoice per event") to per-payout after the operator confirmed
     * each decont has its own invoice.
     *
     * Returns 0 when the payout period has no POS sales, or when there's
     * no event link. Memoized per instance.
     */
    public function getPosCommissionTotal(): float
    {
        if ($this->posCommissionCache !== null) {
            return $this->posCommissionCache;
        }
        if (!$this->event_id || !$this->event) {
            return $this->posCommissionCache = 0.0;
        }

        $rows = app(\App\Services\Marketplace\SalesBreakdownService::class)
            ->buildPosForPayout($this->event, $this->period_start, $this->period_end);
        $rows = $this->filterRowsToIssuer($rows);

        $total = 0.0;
        foreach ($rows as $row) {
            $total += (float) ($row['commission_amount'] ?? 0);
        }
        return $this->posCommissionCache = round($total, 2);
    }

    /**
     * @deprecated 2026-08-06. Organizer invoices are per-payout now — use
     * $this->posInvoice (HasOne on THIS payout). This method returns any
     * organizer invoice for the same event+organizer combo; retained only
     * for external tooling that may still probe it. New code paths must
     * not use it.
     */
    public function getEventPosInvoice(): ?\App\Models\Invoice
    {
        if (!$this->event_id || !$this->marketplace_organizer_id) {
            return null;
        }

        return \App\Models\Invoice::query()
            ->whereHas('payout', fn ($q) => $q
                ->where('event_id', $this->event_id)
                ->where('marketplace_organizer_id', $this->marketplace_organizer_id))
            ->where('meta->is_pos_commission', true)
            ->latest('id')
            ->first();
    }

    /**
     * Per-ticket-type aggregation of commission for refund items where the
     * commission WAS returned to the customer (`commission_refunded = true`).
     * Marketplace lost that commission via the Stripe refund — it bills the
     * organizer for it on this payout's organizer invoice.
     *
     * Scoped strictly to refund_requests that are LINKED TO THIS PAYOUT via
     * `marketplace_payout_id`. This changed on 2026-08-06 from event-wide
     * to per-payout after the operator confirmed each decont has its own
     * invoice (see payout 3133 confusion: it showed 30 lei that actually
     * belonged partly to sibling 3079 and partly to unlinked refund_items).
     * If the linkage on a real refund is missing, backfill it with
     * `syncIncludedRefunds([...])` on the target payout instead of
     * widening the scope here.
     *
     * @return array<int, array{ticket_type_id:int, ticket_type_name:string, qty:int, commission_per_ticket:float, commission_amount:float}>
     */
    public function getRefundedCommissionRowsForPayout(?\Carbon\CarbonInterface $soldFrom = null, ?\Carbon\CarbonInterface $soldBefore = null): array
    {
        if (!$this->event_id || !$this->marketplace_organizer_id) {
            return [];
        }

        $items = \App\Models\MarketplaceRefundItem::query()
            ->whereHas('refundRequest', function ($q) {
                $q->where('marketplace_payout_id', $this->id)
                  ->whereIn('status', ['refunded', 'partially_refunded']);
            })
            ->where('commission_refunded', true)
            ->where('status', 'refunded')
            ->forEvent($this->event_id)
            ->tap(fn ($q) => $this->scopeRefundItemsBySaleDate($q, $soldFrom, $soldBefore))
            ->with('ticketType:id,name')
            ->get();

        $byType = [];
        foreach ($items as $item) {
            $ttId = (int) $item->ticket_type_id;
            $commPer = (float) $item->commission_amount;

            if (!isset($byType[$ttId])) {
                $ttName = $item->ticketType?->name;
                $ttName = is_array($ttName)
                    ? ($ttName['ro'] ?? $ttName['en'] ?? (reset($ttName) ?: 'Bilet'))
                    : ($ttName ?? 'Bilet');
                $byType[$ttId] = [
                    'ticket_type_id' => $ttId,
                    'ticket_type_name' => $ttName,
                    'qty' => 0,
                    'commission_per_ticket' => $commPer,
                    'commission_amount' => 0.0,
                ];
            }

            $byType[$ttId]['qty']++;
            $byType[$ttId]['commission_amount'] += $commPer;
        }

        return $this->filterRowsToIssuer(array_values($byType));
    }

    /**
     * Total commission marketplace has to recover from the organizer because
     * those commissions were returned to the customer alongside the ticket
     * price (full refunds). Event-wide. Used to decide whether the unified
     * "Factură organizator" should appear even when there are no POS sales.
     */
    public function getRefundedCommissionTotalForPayout(): float
    {
        $total = 0.0;
        foreach ($this->getRefundedCommissionRowsForPayout() as $row) {
            $total += (float) $row['commission_amount'];
        }
        return round($total, 2);
    }

    /**
     * Per-ticket-type ONLINE commission for included-mode events. On included
     * mode, the commission was baked into the customer-facing ticket price so
     * the organizer never sent Ambilet the 6% separately at sale time — the
     * organizer invoice on THIS decont recovers it via these lines.
     *
     * On on_top mode this always returns [] because online commission on
     * those events is billed to the marketplace_client (general client) via
     * a separate invoice, not to the organizer.
     *
     * Scoped to THIS PAYOUT'S PERIOD (paid_at bounds) via
     * SalesBreakdownService::build with excludePos:true — so a decont only
     * carries commission from tickets sold in its own slice of time.
     * Changed on 2026-08-06 from event-wide to per-payout after the operator
     * confirmed each decont has its own invoice.
     *
     * partially_refunded orders' still-valid tickets are included (via the
     * PAID_ORDER_STATUSES constant); refunded tickets themselves are excluded
     * (via the 'valid'/'used' ticket-status filter inside the service).
     *
     * @return array<int, array{ticket_type_id:int, ticket_type_name:string, qty:int, commission_per_ticket:float, commission_amount:float}>
     */
    public function getOnlineIncludedCommissionRowsForPayout(): array
    {
        return $this->getOnlineIncludedCommissionRowsBetween($this->period_start, $this->period_end);
    }

    /**
     * Same rows for an arbitrary [start, end] slice (default bounds widen to
     * whole days; exactBounds keeps the datetimes as given). Used to split a
     * decont at the marketplace's VAT start date.
     */
    public function getOnlineIncludedCommissionRowsBetween(?\Carbon\Carbon $start, ?\Carbon\Carbon $end, bool $exactBounds = false): array
    {
        if (!$this->event_id || !$this->event) {
            return [];
        }
        $mode = $this->commission_mode
            ?? $this->event->getEffectiveCommissionMode()
            ?? 'included';
        if ($mode === 'added_on_top') {
            return [];
        }

        $bd = app(\App\Services\Marketplace\SalesBreakdownService::class)
            ->build($this->event, $start, $end, excludePos: true, dateColumn: 'paid_at', exactBounds: $exactBounds);

        $result = [];
        foreach (($bd['per_type'] ?? []) as $row) {
            $qty = (int) ($row['qty'] ?? $row['quantity'] ?? 0);
            $commPer = (float) ($row['commission_per_ticket'] ?? 0);
            if ($qty <= 0 || $commPer <= 0) {
                continue;
            }

            $ttName = $row['name'] ?? $row['ticket_type_name'] ?? 'Bilet';
            if (is_array($ttName)) {
                $ttName = $ttName['ro'] ?? $ttName['en'] ?? (reset($ttName) ?: 'Bilet');
            }

            $result[] = [
                'ticket_type_id' => (int) ($row['ticket_type_id'] ?? 0),
                'ticket_type_name' => $ttName,
                'qty' => $qty,
                'commission_per_ticket' => $commPer,
                'commission_amount' => round($qty * $commPer, 2),
            ];
        }

        return $this->filterRowsToIssuer($result);
    }

    public function getOnlineIncludedCommissionTotalForPayout(): float
    {
        $total = 0.0;
        foreach ($this->getOnlineIncludedCommissionRowsForPayout() as $row) {
            $total += (float) $row['commission_amount'];
        }
        return round($total, 2);
    }

    /**
     * Per-ticket-type commission Ambilet KEPT from refunds where the
     * operator chose "fara taxa" (`commission_refunded=false`). Those cases
     * mean the customer got only the face value back, and Ambilet retained
     * the commission portion from the processor.
     *
     * Depending on commission mode, this total shows up on a different
     * invoice line:
     *   - included: SUBTRACTED from the organizer invoice (Ambilet already
     *     holds the money — billing the organizer would double-charge).
     *     See PAY-WIS2QBQ2-3254 (10.20 storno line).
     *   - on_top:   ADDED to the general_client invoice as extra Ambilet
     *     revenue Ambilet earned by keeping the commission at refund time.
     *     See PAY-WF8XUUZ9-3256 (8 lei kept added on top of 103 base).
     *
     * Scoped strictly to refund_requests LINKED TO THIS PAYOUT via
     * `marketplace_payout_id`. Changed 2026-08-06 from event-wide to per-
     * payout after the operator confirmed each decont has its own invoice.
     *
     * @return array<int, array{ticket_type_id:int, ticket_type_name:string, qty:int, commission_per_ticket:float, commission_amount:float}>
     */
    public function getKeptCommissionRowsForPayout(?\Carbon\CarbonInterface $soldFrom = null, ?\Carbon\CarbonInterface $soldBefore = null): array
    {
        if (!$this->event_id || !$this->marketplace_organizer_id) {
            return [];
        }

        $items = \App\Models\MarketplaceRefundItem::query()
            ->whereHas('refundRequest', function ($q) {
                $q->where('marketplace_payout_id', $this->id)
                  ->whereIn('status', ['refunded', 'partially_refunded']);
            })
            ->where('commission_refunded', false)
            ->where('status', 'refunded')
            ->tap(fn ($q) => $this->scopeRefundItemsBySaleDate($q, $soldFrom, $soldBefore))
            // Comision peste preț: biletele plătite într-un decont anterior au
            // comisionul deja facturat pe factura acelui decont.
            ->when(
                $this->usesAutoRefunds() && $this->commission_mode === 'added_on_top' && $this->deductedRefundItemIds(),
                fn ($q) => $q->whereNotIn('marketplace_refund_items.id', $this->deductedRefundItemIds())
            )
            ->with('ticketType:id,name')
            ->get();

        $byType = [];
        foreach ($items as $item) {
            $ttId = (int) $item->ticket_type_id;
            $commPer = (float) $item->commission_amount;
            if ($commPer <= 0) {
                continue;
            }

            if (!isset($byType[$ttId])) {
                $ttName = $item->ticketType?->name;
                $ttName = is_array($ttName)
                    ? ($ttName['ro'] ?? $ttName['en'] ?? (reset($ttName) ?: 'Bilet'))
                    : ($ttName ?? 'Bilet');
                $byType[$ttId] = [
                    'ticket_type_id' => $ttId,
                    'ticket_type_name' => $ttName,
                    'qty' => 0,
                    'commission_per_ticket' => $commPer,
                    'commission_amount' => 0.0,
                ];
            }

            $byType[$ttId]['qty']++;
            $byType[$ttId]['commission_amount'] += $commPer;
        }

        return $this->filterRowsToIssuer(array_values($byType));
    }

    /**
     * Restrict refund items to tickets whose ORDER was paid in [$soldFrom,
     * $soldBefore). No bounds = no filter (the original behaviour).
     */
    protected function scopeRefundItemsBySaleDate($query, ?\Carbon\CarbonInterface $soldFrom, ?\Carbon\CarbonInterface $soldBefore): void
    {
        if (!$soldFrom && !$soldBefore) {
            return;
        }
        $query->whereHas('ticket.order', function ($o) use ($soldFrom, $soldBefore) {
            $saleDate = \Illuminate\Support\Facades\DB::raw('COALESCE(paid_at, created_at)');
            if ($soldFrom) {
                $o->where($saleDate, '>=', $soldFrom->copy()->utc()->toDateTimeString());
            }
            if ($soldBefore) {
                $o->where($saleDate, '<', $soldBefore->copy()->utc()->toDateTimeString());
            }
        });
    }

    public function getKeptCommissionTotalForPayout(): float
    {
        $total = 0.0;
        foreach ($this->getKeptCommissionRowsForPayout() as $row) {
            $total += (float) $row['commission_amount'];
        }
        return round($total, 2);
    }

    /**
     * Preview of what the "Factură" (general_client) will bill on on_top
     * events. On on_top the marketplace already collected commission from
     * the customer on top of the ticket price — the invoice is a paper
     * record of what Ambilet earned.
     *
     * For refunds where commission_refunded=false ("fara taxa"), Ambilet
     * kept the commission on the refunded ticket at refund time. Those
     * amounts are ALSO Ambilet's revenue and belong on the general_client
     * invoice — even when the refund was full — so we add them here.
     * Confirmed with operator on PAY-WF8XUUZ9-3256 (F-494202208 under-
     * billed by 8 lei = 2 × 4 kept commission on 2 refunded Presale
     * tickets).
     *
     * Returns zero across the board on included events (that mode bills
     * the organizer, not the general_client).
     *
     * @return array{is_on_top:bool, commission:float, kept:float, total:float}
     */
    public function getGeneralClientInvoicePreview(): array
    {
        $mode = $this->commission_mode
            ?? $this->event?->getEffectiveCommissionMode()
            ?? 'included';
        $isOnTop = $mode === 'added_on_top';

        if (!$isOnTop) {
            return [
                'is_on_top' => false,
                'commission' => 0.0,
                'to_invoice' => 0.0,
                'invoiced' => [],
                'kept' => 0.0,
                'total' => 0.0,
            ];
        }

        $commission = round((float) $this->getCommissionExclPos(), 2);
        $kept = round((float) $this->getKeptCommissionTotalForPayout(), 2);

        // Orders already invoiced to a company leave the general-client invoice.
        // `commission` stays gross: GeneralClientInvoiceVat::compute subtracts them itself.
        $invoiced = app(\App\Services\Invoicing\CompanyInvoiceService::class)->invoicedSummaryForPayout($this);
        $toInvoice = max(0.0, round($commission - array_sum(array_column($invoiced, 'commission_amount')), 2));

        return [
            'is_on_top' => true,
            'commission' => $commission,
            'to_invoice' => $toInvoice,
            'invoiced' => $invoiced,
            'kept' => $kept,
            'total' => round($toInvoice + $kept, 2),
        ];
    }

    /**
     * Operator note for a preview with company invoices: what was already
     * billed, to whom, and what is left for the general client. Amounts exclude VAT.
     */
    public static function invoicedSeparatelyNote(array $preview): string
    {
        if (empty($preview['invoiced'])) {
            return '';
        }

        $fmt = fn ($v) => number_format((float) $v, 2, ',', '.') . ' RON';
        $parts = array_map(fn ($row) => $fmt($row['commission_amount']) . ' către ' . ($row['company'] ?: 'firmă')
            . ' (' . ($row['invoice_number'] !== '' ? 'factura ' . $row['invoice_number'] . ', ' : '') . 'comanda ' . $row['order_number'] . ')', $preview['invoiced']);

        return ' Deja facturat separat, fără TVA: ' . implode('; ', $parts) . '.'
            . ' Din comisionul de ' . $fmt($preview['commission']) . ' al decontului se vor factura doar ' . $fmt($preview['to_invoice']) . ' fără TVA.';
    }

    /**
     * Preview of what the unified "Factură organizator" will bill.
     *
     * Included mode:
     *   + POS commission          (already-existing behavior)
     *   + Online commission       (NEW — commission baked into ticket price)
     *   + Refunded commission     (full refunds where commission_refunded=true)
     *   − Kept commission         (partial refunds where commission_refunded=false;
     *                              already in Ambilet's treasury)
     *
     * On-top mode:
     *   + POS commission
     *   + Refunded commission
     *   (Online commission is billed to marketplace_client separately)
     *
     * Used by the "Pași de urmat" hints, the modalDescription of the
     * generate button, and the invoice item builder inside generatePosInvoice.
     */
    public function getOrganizerInvoicePreview(): array
    {
        $mode = $this->commission_mode
            ?? $this->event?->getEffectiveCommissionMode()
            ?? 'included';
        $isIncluded = $mode !== 'added_on_top';

        $pos = $this->getPosCommissionTotal();
        $refunded = $this->getRefundedCommissionTotalForPayout();
        $online = $isIncluded ? $this->getOnlineIncludedCommissionTotalForPayout() : 0.0;
        $kept = $isIncluded ? $this->getKeptCommissionTotalForPayout() : 0.0;

        $total = round($pos + $refunded + $online - $kept, 2);

        return [
            'mode' => $mode,
            'is_included' => $isIncluded,
            'pos' => round($pos, 2),
            'online' => round($online, 2),
            'refunded' => round($refunded, 2),
            'kept' => round($kept, 2),
            'total' => max(0.0, $total),
        ];
    }

    /**
     * True once the event has reached its end — the only point at which we
     * allow organizer-invoice billing, since after that no more sales (POS
     * or online) can be added and the single invoice can safely cover
     * everything.
     */
    public function isEventFinished(): bool
    {
        $event = $this->event;
        if (!$event) {
            return false;
        }
        return $event->isPast() || ($event->status ?? null) === 'archived';
    }

    /**
     * Recompute ticket_breakdown + amount/gross/commission from the live sales
     * for this payout's stored period (POS excluded), and adjust the
     * organizer's reserved balance by the delta. This is the exact logic
     * behind the "Recalculează snapshot bilete" button, extracted so it can
     * also be run in bulk (tinker / artisan) across every payout.
     *
     * Returns ['ok' => bool, 'reason'? => string, 'amount','commission',
     * 'gross','delta' => float] for the caller to surface.
     */
    public function recalcBreakdownSnapshot(?\App\Services\Marketplace\SalesBreakdownService $service = null): array
    {
        $service ??= app(\App\Services\Marketplace\SalesBreakdownService::class);

        $event = $this->event;
        if (!$event) {
            return ['ok' => false, 'reason' => 'no_event'];
        }

        $rows = $service->buildForPayout($event, $this->period_start, $this->period_end);
        if (empty($rows)) {
            return ['ok' => false, 'reason' => 'no_sales'];
        }

        $onlineBreakdown = $service->build($event, $this->period_start, $this->period_end, excludePos: true);
        $newCommissionMode = (function () use ($onlineBreakdown, $event) {
            $modes = collect($onlineBreakdown['per_type'])->pluck('commission_mode')->filter()->unique()->values();
            if ($modes->count() === 1) return $modes->first();
            if ($modes->contains('added_on_top') || $modes->contains('on_top')) return 'added_on_top';
            return $event->getTicketTypesCommissionMode();
        })();

        $newCommission = 0.0;
        $newNet = 0.0;
        $newGross = 0.0;
        foreach ($onlineBreakdown['per_type'] as $row) {
            $isOnTop = in_array($row['commission_mode'] ?? null, ['added_on_top', 'on_top'], true);
            $newCommission += (float) $row['commission_amount'];
            $newNet += (float) $row['net'];
            $newGross += (float) $row['gross'] + ($isOnTop ? (float) $row['commission_amount'] : 0);
        }
        $newAmount = round($newNet, 2);
        $newGross = round($newGross, 2);
        $newCommission = round($newCommission, 2);

        $oldAmount = (float) $this->amount;
        $delta = round($oldAmount - $newAmount, 2);

        DB::transaction(function () use ($rows, $newCommissionMode, $newAmount, $newGross, $newCommission, $delta) {
            $this->update([
                'ticket_breakdown' => $rows,
                'commission_mode' => $newCommissionMode,
                'amount' => $newAmount,
                'gross_amount' => $newGross,
                'commission_amount' => $newCommission,
            ]);

            // Adjust the organizer's reserved (pending) balance so
            // available_balance reflects the corrected request.
            if (abs($delta) > 0.005 && $this->organizer) {
                if ($delta > 0) {
                    $this->organizer->returnPendingBalance($delta);
                } else {
                    $this->organizer->reserveBalanceForPayout(abs($delta));
                }
            }
        });

        // Period/breakdown may have shifted — drop the POS memo.
        $this->posCommissionCache = null;
        $this->refreshInvoicedCommission();

        return [
            'ok' => true,
            'amount' => $newAmount,
            'commission' => $newCommission,
            'gross' => $newGross,
            'delta' => $delta,
        ];
    }

    /**
     * Compare stored ticket_breakdown against a fresh recompute from live
     * ticket data. Returns per-ticket-type quantity drift so operators can
     * spot cases like the cross-cart Presale ticket on payout 3196 — a
     * ticket belonging to event X sat in an order for organizer Y, and
     * the snapshot lookup never re-scanned after that ticket was linked,
     * so the payout under-counted by 1.
     *
     * Shape:
     *   [
     *     'drifted' => bool,
     *     'total_snapshot_qty' => int,
     *     'total_live_qty' => int,
     *     'diffs' => [
     *         ['ticket_type_id' => 9358, 'name' => 'Presale', 'snapshot_qty' => 50, 'live_qty' => 51, 'delta' => 1],
     *         …only rows where snapshot != live are included
     *     ],
     *   ]
     *
     * "live" here mirrors what recalcBreakdownSnapshot() would compute
     * (excludePos, same period bounds) so operators can trust that
     * clicking "Recalculează snapshot bilete" will absorb the drift.
     */
    public function getSnapshotDrift(?\App\Services\Marketplace\SalesBreakdownService $service = null): array
    {
        $empty = ['drifted' => false, 'total_snapshot_qty' => 0, 'total_live_qty' => 0, 'diffs' => []];
        if (!$this->event_id) {
            return $empty;
        }
        $service ??= app(\App\Services\Marketplace\SalesBreakdownService::class);

        $snapshotByTt = [];
        foreach (($this->ticket_breakdown ?? []) as $row) {
            $ttId = (int) ($row['ticket_type_id'] ?? 0);
            if ($ttId <= 0) continue;
            $qty = (int) ($row['quantity'] ?? $row['qty'] ?? $row['tickets'] ?? 0);
            $snapshotByTt[$ttId] = ($snapshotByTt[$ttId] ?? 0) + $qty;
        }

        try {
            $live = $service->build($this->event, $this->period_start, $this->period_end, excludePos: true);
        } catch (\Throwable $e) {
            return $empty;
        }
        $liveByTt = [];
        $names = [];
        foreach (($live['per_type'] ?? []) as $row) {
            $ttId = (int) ($row['ticket_type_id'] ?? 0);
            if ($ttId <= 0) continue;
            $liveByTt[$ttId] = (int) ($row['qty'] ?? 0);
            $names[$ttId] = (string) ($row['ticket_type_name'] ?? '');
        }

        $diffs = [];
        $allTtIds = array_unique(array_merge(array_keys($snapshotByTt), array_keys($liveByTt)));
        sort($allTtIds);
        foreach ($allTtIds as $ttId) {
            $snap = (int) ($snapshotByTt[$ttId] ?? 0);
            $liv = (int) ($liveByTt[$ttId] ?? 0);
            if ($snap === $liv) continue;
            $diffs[] = [
                'ticket_type_id' => $ttId,
                'name' => $names[$ttId] ?? ('tt#' . $ttId),
                'snapshot_qty' => $snap,
                'live_qty' => $liv,
                'delta' => $liv - $snap,
            ];
        }

        return [
            'drifted' => !empty($diffs),
            'total_snapshot_qty' => (int) array_sum($snapshotByTt),
            'total_live_qty' => (int) array_sum($liveByTt),
            'diffs' => $diffs,
        ];
    }

    /**
     * Ordered checklist of operator actions for this payout, used by the
     * "Pași de urmat" wizard on the view page. Each entry:
     *   ['key','label','done'].
     * The POS-invoice step appears only when the period has POS commission to
     * bill. Empty for rejected/cancelled payouts (the flow no longer applies).
     */
    public function getOperatorSteps(): array
    {
        if (in_array($this->status, ['rejected', 'cancelled'], true)) {
            return [];
        }

        $steps = [
            ['key' => 'approve', 'label' => 'Aprobă decontul', 'done' => $this->status !== 'pending', 'hint' => null],
            ['key' => 'generate_decont', 'label' => 'Generează decontul', 'done' => $this->decontDocument !== null, 'hint' => null],
        ];

        // Step: Factură (general_client) — the online-commission invoice
        // billed to the marketplace_client, not the organizer. Appears ONLY
        // for on_top events, where the customer paid the commission on top
        // of the ticket price and Ambilet needs to invoice the general
        // client for it. On included events the commission is baked into
        // the ticket price and recovered via the organizer invoice below,
        // so this step doesn't apply — the operator sees no dead-end step
        // labelled "Generează factură" with nothing to bill.
        $modeForStep = $this->commission_mode
            ?? $this->event?->getEffectiveCommissionMode()
            ?? 'included';
        if ($modeForStep === 'added_on_top') {
            $preview = $this->getGeneralClientInvoicePreview();
            // Only emit the step when there's actually something to invoice.
            // Prevents PAY-LBUNOLUZ-3130 (fully-refunded on_top payout with
            // no commissions AT ALL — snapshot empty, refund_items linked =
            // 0, kept commission on event = 0) from showing a dead-end
            // "Generează factura" step that would trip the empty-subtotal
            // early return once clicked.
            if (($preview['total'] ?? 0) > 0.01) {
                $fmt = fn ($v) => number_format($v, 2, ',', '.') . ' RON';
                $parts = [];
                if ($preview['to_invoice'] > 0.01) {
                    $parts[] = 'comision online: ' . $fmt($preview['to_invoice']);
                }
                if ($preview['kept'] > 0.01) {
                    $parts[] = 'comision reținut din rambursări: ' . $fmt($preview['kept']);
                }
                $hint = 'Total de facturat (client general): ' . $fmt($preview['total'])
                    . (!empty($parts) ? ' (' . implode(' + ', $parts) . ')' : '')
                    . self::invoicedSeparatelyNote($preview);

                $steps[] = [
                    'key' => 'generate_invoice',
                    'label' => 'Generează factura',
                    'done' => $this->invoice !== null,
                    'hint' => $hint,
                ];
            }
        }

        // Organizer-invoice step appears only when the event is finished AND
        // there's something to bill the organizer for. Preview computes the
        // exact breakdown so the operator sees POS + online (included) +
        // refunded − kept BEFORE clicking the button.
        if ($this->isEventFinished()) {
            $preview = $this->getOrganizerInvoicePreview();
            $hasSomething = ($preview['total'] ?? 0) > 0.01
                || $preview['pos'] > 0.01
                || $preview['online'] > 0.01
                || $preview['refunded'] > 0.01;

            if ($hasSomething) {
                $fmt = fn ($v) => number_format($v, 2, ',', '.') . ' RON';
                $parts = [];
                if ($preview['online'] > 0.01) {
                    $parts[] = 'comision online inclus: ' . $fmt($preview['online']);
                }
                if ($preview['pos'] > 0.01) {
                    $parts[] = 'comision POS: ' . $fmt($preview['pos']);
                }
                if ($preview['refunded'] > 0.01) {
                    $parts[] = 'comision pe rambursări integrale: ' . $fmt($preview['refunded']);
                }
                if ($preview['kept'] > 0.01) {
                    $parts[] = 'minus comision reținut din rambursări parțiale: −' . $fmt($preview['kept']);
                }
                $hint = 'Total de facturat: ' . $fmt($preview['total'])
                    . (!empty($parts) ? ' (' . implode(' + ', $parts) . ')' : '');

                $steps[] = [
                    'key' => 'generate_invoice_organizer',
                    'label' => 'Generează factura organizator',
                    'done' => $this->posInvoice !== null,
                    'hint' => $hint,
                ];
            }
        }

        return $steps;
    }

    // =========================================
    // Status Checks
    // =========================================

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function isAdvance(): bool
    {
        return $this->source === static::SOURCE_ADVANCE;
    }

    /** Cât din acest decont e acoperit din avansuri. */
    public function advanceCoveredAmount(): float
    {
        if ($this->isAdvance() || !$this->exists || !static::advancesEnabled()) {
            return 0.0;
        }

        return round((float) $this->advanceAllocations()->sum('amount'), 2);
    }

    /** Ce se plătește efectiv prin transfer: suma decontului minus avansul compensat. */
    public function cashAmount(): float
    {
        return round(max(0, (float) $this->amount - $this->advanceCoveredAmount()), 2);
    }

    /**
     * Comisionul inclus care nu se reține din acest decont (se facturează
     * separat organizatorului). 0 pe deconturile vechi, unde a fost reținut.
     */
    public function invoicedCommission(): float
    {
        return round((float) ($this->invoiced_commission_amount ?? 0), 2);
    }

    /**
     * Ce primește organizatorul prin transfer: restul de plată (după avans)
     * plus comisionul inclus facturat separat. `amount` rămâne netul din sold.
     */
    public function transferAmount(): float
    {
        return round($this->cashAmount() + $this->invoicedCommission(), 2);
    }

    /** Factura organizator (comisionul) emisă pe acest decont, dacă există. */
    public function commissionInvoice(): ?\App\Models\Invoice
    {
        return \App\Models\Invoice::where('marketplace_payout_id', $this->id)
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('id')
            ->get()
            ->first(fn ($i) => (bool) data_get($i->meta, 'is_pos_commission'));
    }

    /**
     * Comisionul inclus de pe rândurile online din breakdown: tipurile cu
     * comision peste preț și cele POS nu intră (POS se facturează oricum,
     * banii n-au trecut prin noi). Deconturile cu net_override, avansurile și
     * cele fără eveniment rămân pe vechiul model.
     */
    public function computeInvoicedCommission(?array $rows = null): float
    {
        if ($this->isAdvance() || !$this->event_id || $this->net_override !== null) {
            return 0.0;
        }
        // Locațiile leisure au compensarea lor (net online vs comision POS) — neschimbate.
        if ($this->event?->isLeisureVenue()) {
            return 0.0;
        }

        $rows ??= $this->ticket_breakdown ?? [];
        $posSet = array_flip($this->getPosTicketTypeIds());
        $sum = 0.0;
        foreach ($rows as $row) {
            $ttId = (int) ($row['ticket_type_id'] ?? 0);
            if ($ttId && isset($posSet[$ttId])) {
                continue;
            }
            if (in_array($row['commission_mode'] ?? $this->commission_mode, ['added_on_top', 'on_top'], true)) {
                continue;
            }
            $qty = (int) ($row['quantity'] ?? $row['qty'] ?? $row['tickets'] ?? 0);
            $sum += isset($row['commission_amount'])
                ? (float) $row['commission_amount']
                : $qty * (float) ($row['commission_per_ticket'] ?? 0);
        }

        return round(max(0, $sum), 2);
    }

    /**
     * Recalculează comisionul facturat separat după ce s-a schimbat breakdown-ul.
     * Atinge doar deconturile pe modelul nou (coloana completată).
     */
    public function refreshInvoicedCommission(): void
    {
        if ($this->invoiced_commission_amount === null || $this->status === 'completed') {
            return;
        }
        $this->forceFill(['invoiced_commission_amount' => $this->computeInvoicedCommission()])->saveQuietly();
    }

    /**
     * Acoperă decontul din avansurile organizatorului, cel mai vechi primul.
     * Doar deconturile pe eveniment se compensează (plățile fără eveniment
     * sunt ele însele avansuri / plăți la nivel de organizator). Idempotent:
     * acoperă doar ce lipsește. Întoarce suma compensată în total.
     */
    public function allocateFromAdvances(): float
    {
        if ($this->isAdvance() || !$this->event_id || !static::advancesEnabled()
            || !in_array($this->status, static::ADVANCE_CONSUMING_STATUSES, true)) {
            return 0.0;
        }

        $need = round((float) $this->amount, 2);
        if ($need <= 0.004) {
            return 0.0;
        }

        return DB::transaction(function () use ($need) {
            // Blochează avansurile organizatorului: două deconturi aprobate în
            // același timp nu pot consuma de două ori aceeași sumă.
            $advances = static::where('marketplace_organizer_id', $this->marketplace_organizer_id)
                ->where('source', static::SOURCE_ADVANCE)
                ->where('status', 'completed')
                ->orderBy('completed_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            // Un decont acoperit parțial se completează din avansurile
            // înregistrate ulterior — se ia doar ce mai lipsește.
            $covered = $this->advanceCoveredAmount();
            $need = round($need - $covered, 2);

            if ($advances->isEmpty() || $need <= 0.004) {
                return $covered;
            }

            foreach ($advances as $advance) {
                if ($need <= 0.004) {
                    break;
                }
                $remaining = round((float) $advance->amount - (float) $advance->allocationsFromAdvance()->sum('amount'), 2);
                if ($remaining <= 0.004) {
                    continue;
                }
                $take = round(min($remaining, $need), 2);
                MarketplacePayoutAdvanceAllocation::create([
                    'advance_payout_id' => $advance->id,
                    'payout_id' => $this->id,
                    'amount' => $take,
                ]);
                $need = round($need - $take, 2);
                $covered = round($covered + $take, 2);
            }

            return $covered;
        });
    }

    /**
     * Avans nou: acoperă deconturile pe eveniment deja aprobate / în procesare
     * care au rămas cu rest de plată, cele mai vechi întâi. Cele acoperite
     * integral se finalizează.
     */
    public static function applyAdvancesToOpenPayouts(int $organizerId): void
    {
        if (!static::advancesEnabled()) {
            return;
        }

        static::where('marketplace_organizer_id', $organizerId)
            ->whereNotNull('event_id')
            ->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', static::SOURCE_ADVANCE))
            ->whereIn('status', ['approved', 'processing'])
            ->orderBy('approved_at')
            ->orderBy('id')
            ->get()
            ->each(function (self $payout) {
                $payout->allocateFromAdvances();
                $payout->completeIfCoveredByAdvance();
            });
    }

    /**
     * Decont acoperit integral din avans: banii au plecat deja odată cu
     * avansul, nu mai e niciun transfer de făcut — se marchează finalizat.
     */
    public function completeIfCoveredByAdvance(): bool
    {
        if (!$this->canBeCompleted() || $this->advanceCoveredAmount() <= 0.004 || $this->cashAmount() > 0.004) {
            return false;
        }

        $this->complete('Compensat integral din avans');

        return true;
    }

    /** Eliberează avansul consumat de acest decont (respins / anulat / modificat). */
    public function releaseAdvanceAllocations(): void
    {
        if ($this->isAdvance() || !$this->exists || !static::advancesEnabled()) {
            return;
        }

        $this->advanceAllocations()->delete();
    }

    public function canBeApproved(): bool
    {
        return $this->isPending();
    }

    public function canBeProcessed(): bool
    {
        return $this->isApproved();
    }

    public function canBeCompleted(): bool
    {
        // Can complete from either approved or processing status
        return $this->isApproved() || $this->isProcessing();
    }

    public function canBeCancelled(): bool
    {
        return $this->isPending();
    }

    public function canBeRejected(): bool
    {
        return $this->isPending() || $this->isApproved();
    }

    // =========================================
    // Actions
    // =========================================

    /**
     * Approve the payout request.
     *
     * Does NOT auto-notify the organizer. Admin uses the explicit
     * "Trimite decont prin email" / "Notifică organizator (in-app)"
     * actions on the payout page to decide when (or whether) to notify
     * — same pattern as document generation. The status transitions
     * that DO still auto-notify (processing / completed / rejected)
     * remain untouched because those represent real money movement
     * the organizer must be aware of regardless of admin intent.
     */
    public function approve(int $userId): void
    {
        // Înainte de aprobare: compensarea din avans poate finaliza decontul
        // imediat, cu rambursările deja legate.
        $this->linkAutoRefundsIfMissing();

        $this->update([
            'status' => 'approved',
            'approved_by' => $userId,
            'approved_at' => now(),
        ]);

        // Cererile organizatorului trec la aprobare pe comisionul facturat separat
        // (dacă nu au trecut deja la creare).
        $this->adoptInvoicedCommission();
    }

    /**
     * Comision inclus facturat separat pentru un decont încă pe modelul vechi:
     * organizatorul primește și comisionul, care i se facturează. Doar când
     * suma decontului acoperă exact biletele online din snapshot; o cerere
     * parțială (altă sumă decât biletele) rămâne cu comisionul reținut.
     * Excluderile (avans, fără eveniment, net manual, leisure, POS, peste preț)
     * sunt în computeInvoicedCommission().
     */
    public function adoptInvoicedCommission(): void
    {
        if ($this->invoiced_commission_amount !== null
            || empty($this->ticket_breakdown)
            || ($this->commission_mode ?? 'included') === 'added_on_top'
            || in_array($this->status, ['completed', 'rejected', 'cancelled'], true)) {
            return;
        }

        $commission = $this->computeInvoicedCommission();
        if ($commission <= 0.005) {
            return;
        }

        $onlineNet = (float) ($this->getBreakdownTotals()['online']['net'] ?? 0);
        if (abs((float) $this->amount - $onlineNet) > 0.05) {
            return;
        }

        $this->forceFill(['invoiced_commission_amount' => $commission])->saveQuietly();
    }

    /**
     * Mark as processing
     */
    public function markAsProcessing(int $userId): void
    {
        $this->update([
            'status' => 'processing',
            'processed_by' => $userId,
            'processed_at' => now(),
        ]);

        $this->notifyOrganizer('processing');
    }

    /**
     * Complete the payout
     */
    public function complete(?string $paymentReference = null, ?string $paymentNotes = null): void
    {
        // Referința e opțională (plățile vechi se înregistrează și fără ea).
        $paymentReference = trim((string) $paymentReference) ?: null;

        $this->update([
            'status' => 'completed',
            'payment_reference' => $paymentReference,
            'payment_notes' => $paymentNotes,
            'completed_at' => now(),
        ]);

        // Partea acoperită din avans a fost deja plătită (și scăzută din sold)
        // când s-a înregistrat avansul — aici se mișcă doar restul.
        $advanceCovered = $this->advanceCoveredAmount();
        $cash = $this->cashAmount();

        // Update organizer balances
        $this->organizer->recordPayoutCompleted($cash);

        // Build description with payment reference
        $description = ($this->isAdvance() ? "Avans {$this->reference} plătit" : "Plată {$this->reference} finalizată");
        if ($paymentReference) {
            $description .= " (Ref: {$paymentReference})";
        }
        if ($advanceCovered > 0) {
            $description .= ' — ' . number_format($advanceCovered, 2, ',', '.') . ' ' . ($this->currency ?? 'RON') . ' compensat din avans';
        }
        $invoicedCommission = $this->invoicedCommission();
        if ($invoicedCommission > 0.005) {
            $description .= ' — transferat ' . number_format($this->transferAmount(), 2, ',', '.') . ' ' . ($this->currency ?? 'RON')
                . ', inclusiv comisionul de ' . number_format($invoicedCommission, 2, ',', '.') . ' facturat separat';
        }

        // Record transaction
        MarketplaceTransaction::create([
            'marketplace_client_id' => $this->marketplace_client_id,
            'marketplace_organizer_id' => $this->marketplace_organizer_id,
            'type' => 'payout',
            'amount' => -$cash,
            'currency' => $this->currency,
            'balance_after' => $this->organizer->available_balance,
            'marketplace_payout_id' => $this->id,
            'description' => $description,
            'metadata' => [
                'payment_reference' => $paymentReference,
                'payment_notes' => $paymentNotes,
                'advance_covered' => $advanceCovered,
                'invoiced_commission' => $invoicedCommission,
                'transfer_amount' => $this->transferAmount(),
                'is_advance' => $this->isAdvance(),
            ],
        ]);

        $this->notifyOrganizer('completed');
    }

    /**
     * Reject the payout request
     */
    public function reject(int $userId, string $reason): void
    {
        $wasApproved = $this->isApproved();
        // Înainte de update: hook-ul saved eliberează compensarea din avans.
        $cash = $this->cashAmount();

        $this->update([
            'status' => 'rejected',
            'rejection_reason' => $reason,
            'rejected_by' => $userId,
            'rejected_at' => now(),
        ]);

        // Return balance to available
        $this->organizer->returnPendingBalance($cash);

        $this->notifyOrganizer('rejected');
    }

    /**
     * Cancel the payout request (by organizer)
     */
    public function cancel(): void
    {
        $this->update([
            'status' => 'cancelled',
        ]);
    }

    // =========================================
    // Helpers
    // =========================================

    /**
     * Return the list of ticket_type_ids in this payout's breakdown whose sales
     * come exclusively from POS/app orders (source=pos_app). These rows must
     * be shown in the table for transparency but excluded from totals, since
     * POS money doesn't flow through the marketplace.
     *
     * @return array<int>  ticket_type_ids
     */
    public function getPosTicketTypeIds(): array
    {
        $typeIds = collect($this->ticket_breakdown ?? [])
            ->pluck('ticket_type_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($typeIds) || !$this->event_id) {
            return [];
        }

        // Test POS types are never part of the decont totals. A snapshot made
        // before the fix may still carry such a row — flag it like a POS-only
        // row (shown, but outside the totals). See App\Support\TestPos.
        $testTypeIds = TicketType::whereIn('id', $typeIds)
            ->whereRaw(\App\Support\TestPos::typeSql())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // For each ticket type, check: are there any non-pos_app tickets?
        // If not, and there are pos_app tickets, it's a POS-only type.
        $posTypeIds = $testTypeIds;
        foreach ($typeIds as $typeId) {
            if (in_array((int) $typeId, $testTypeIds, true)) {
                continue;
            }
            $hasNonPos = Ticket::where('ticket_type_id', $typeId)
                ->whereHas('order', function ($q) {
                    $q->where(function ($q2) {
                        $q2->where('event_id', $this->event_id)
                            ->orWhere('marketplace_event_id', $this->event_id);
                    })
                    ->whereIn('status', \App\Services\Marketplace\SalesBreakdownService::PAID_ORDER_STATUSES)
                    ->whereNotIn('source', \App\Services\Marketplace\SalesBreakdownService::POS_SOURCES)
                    ->whereNotIn('source', \App\Support\TestPos::ORDER_SOURCES);
                })
                ->exists();

            if ($hasNonPos) {
                continue;
            }

            $hasPos = Ticket::where('ticket_type_id', $typeId)
                ->whereHas('order', function ($q) {
                    $q->where(function ($q2) {
                        $q2->where('event_id', $this->event_id)
                            ->orWhere('marketplace_event_id', $this->event_id);
                    })
                    ->whereIn('status', \App\Services\Marketplace\SalesBreakdownService::PAID_ORDER_STATUSES)
                    ->whereIn('source', \App\Services\Marketplace\SalesBreakdownService::POS_SOURCES);
                })
                ->exists();

            if ($hasPos) {
                $posTypeIds[] = $typeId;
            }
        }

        return $posTypeIds;
    }

    /**
     * Compute discount amount attributable to each ticket type in this payout.
     * For each paid order in the payout's event + period that carries a discount,
     * the discount is distributed across ticket types proportionally to each
     * type's value contribution in that order.
     *
     * @return array<int, float>  [ticket_type_id => discount_amount]
     */
    public function getDiscountsPerTicketType(): array
    {
        if (!$this->event_id) {
            return [];
        }

        $query = Order::where('event_id', $this->event_id)
            ->whereIn('status', \App\Services\Marketplace\SalesBreakdownService::PAID_ORDER_STATUSES)
            ->where('discount_amount', '>', 0)
            ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q));

        if ($this->period_start) {
            $query->where('created_at', '>=', $this->period_start->copy()->startOfDay());
        }
        if ($this->period_end) {
            $query->where('created_at', '<=', $this->period_end->copy()->endOfDay());
        }

        $orders = $query->with(['tickets:id,order_id,ticket_type_id,price'])->get();

        $discountsByType = [];
        foreach ($orders as $order) {
            $tickets = $order->tickets;
            $totalsByType = [];
            foreach ($tickets as $ticket) {
                if (!$ticket->ticket_type_id) {
                    continue;
                }
                $totalsByType[$ticket->ticket_type_id] = ($totalsByType[$ticket->ticket_type_id] ?? 0) + (float) $ticket->price;
            }

            $orderValue = array_sum($totalsByType);
            if ($orderValue <= 0) {
                continue;
            }

            foreach ($totalsByType as $typeId => $typeTotal) {
                $proportion = $typeTotal / $orderValue;
                $share = (float) $order->discount_amount * $proportion;
                $discountsByType[$typeId] = ($discountsByType[$typeId] ?? 0) + $share;
            }
        }

        return array_map(fn ($v) => round($v, 2), $discountsByType);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'Pending Review',
            'approved' => 'Approved',
            'processing' => 'Processing',
            'completed' => 'Completed',
            'rejected' => 'Rejected',
            'cancelled' => 'Cancelled',
            default => ucfirst($this->status),
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'warning',
            'approved' => 'info',
            'processing' => 'primary',
            'completed' => 'success',
            'rejected' => 'danger',
            'cancelled' => 'gray',
            default => 'gray',
        };
    }

    public const SETTING_PAYMENT_NOTIFICATIONS_PAUSED = 'payout_payment_notifications_paused';

    /** Setarea marketplace-ului: notificările „plată în procesare / finalizată” sunt pe pauză. */
    public static function paymentNotificationsPaused(?int $marketplaceClientId): bool
    {
        if (!$marketplaceClientId) {
            return false;
        }

        return (bool) (MarketplaceClient::whereKey($marketplaceClientId)->value('settings')[self::SETTING_PAYMENT_NOTIFICATIONS_PAUSED] ?? false);
    }

    public static function setPaymentNotificationsPaused(int $marketplaceClientId, bool $paused): void
    {
        DB::transaction(function () use ($marketplaceClientId, $paused) {
            $client = MarketplaceClient::whereKey($marketplaceClientId)->lockForUpdate()->first();
            if (!$client) {
                return;
            }
            $settings = $client->settings ?? [];
            $settings[self::SETTING_PAYMENT_NOTIFICATIONS_PAUSED] = $paused;
            $client->updateQuietly(['settings' => $settings]);
        });
    }

    /**
     * Send notification to organizer
     */
    public function notifyOrganizer(string $action): void
    {
        if (!$this->organizer) {
            return;
        }

        // Pauză pe notificările de plată (ex. când se înregistrează în bloc
        // plăți făcute demult): nici email, nici notificare în cont.
        if (in_array($action, ['processing', 'completed'], true)
            && static::paymentNotificationsPaused($this->marketplace_client_id)) {
            return;
        }

        // Send email notification
        $this->organizer->notify(new MarketplacePayoutNotification($this, $action));

        // Create database notification in MarketplaceNotification table
        $this->createOrganizerNotification($action);
    }

    /**
     * Create notification record in MarketplaceNotification table
     */
    protected function createOrganizerNotification(string $action): void
    {
        $amount = number_format($this->amount, 2) . ' ' . $this->currency;

        $typeMap = [
            'submitted' => MarketplaceNotification::TYPE_PAYOUT_REQUEST,
            'approved' => MarketplaceNotification::TYPE_PAYOUT_APPROVED,
            'processing' => MarketplaceNotification::TYPE_PAYOUT_PROCESSING,
            'completed' => MarketplaceNotification::TYPE_PAYOUT_COMPLETED,
            'rejected' => MarketplaceNotification::TYPE_PAYOUT_REJECTED,
        ];

        $titleMap = [
            'submitted' => 'Cerere de plată înregistrată',
            'approved' => 'Cerere de plată aprobată',
            'processing' => 'Plată în procesare',
            'completed' => 'Plată finalizată',
            'rejected' => 'Cerere de plată respinsă',
        ];

        $messageMap = [
            'submitted' => "Cererea de plată {$this->reference} în valoare de {$amount} a fost înregistrată.",
            'approved' => "Cererea de plată {$this->reference} în valoare de {$amount} a fost aprobată.",
            'processing' => "Plata {$this->reference} în valoare de {$amount} este în curs de procesare.",
            'completed' => "Plata {$this->reference} în valoare de {$amount} a fost finalizată.",
            'rejected' => "Cererea de plată {$this->reference} în valoare de {$amount} a fost respinsă.",
        ];

        $data = [
            'payout_id' => $this->id,
            'reference' => $this->reference,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => $this->status,
            'action' => $action,
        ];

        if ($action === 'rejected' && $this->rejection_reason) {
            $data['rejection_reason'] = $this->rejection_reason;
        }

        MarketplaceNotification::create([
            'marketplace_client_id' => $this->marketplace_client_id,
            'marketplace_organizer_id' => $this->marketplace_organizer_id,
            'type' => $typeMap[$action] ?? MarketplaceNotification::TYPE_PAYOUT_REQUEST,
            'title' => $titleMap[$action] ?? 'Actualizare plată',
            'message' => $messageMap[$action] ?? "Actualizare pentru plata {$this->reference}.",
            'data' => $data,
            'actionable_type' => self::class,
            'actionable_id' => $this->id,
            'action_url' => "/organizator/sold",
        ]);
    }

    /**
     * Send notification to marketplace admins about new payout request
     */
    public function notifyAdmins(): void
    {
        // Get all active admins for this marketplace client
        $admins = MarketplaceAdmin::where('marketplace_client_id', $this->marketplace_client_id)
            ->where('status', 'active')
            ->get();

        foreach ($admins as $admin) {
            $admin->notify(new MarketplaceAdminPayoutRequestNotification($this));
        }
    }
}
