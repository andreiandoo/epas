<?php

namespace App\Services\Passes;

use App\Models\Event;
use App\Models\MarketplacePass;
use App\Models\MarketplacePassRedemption;
use App\Models\MarketplacePassSettlement;
use App\Models\Order;
use App\Support\MarketplaceTz;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Decontarea abonamentelor la consum.
 *
 * - Intrările folosite la un spectacol trec la firma spectacolului abia după
 *   ce spectacolul a avut loc (până atunci rezervarea se mai poate anula).
 *   Cine nu a venit e socotit ca folosit.
 * - La expirare, banii rămași trec la firma care a vândut abonamentul.
 * - Comisionul se împarte proporțional cu valoarea; ultimul rând al
 *   abonamentului ia restul, ca suma rândurilor să fie exact comisionul.
 */
class PassSettlements
{
    /** @return array{consumption: array<int, array>, expiry: array<int, array>, skipped: array<int, string>} */
    public static function run(?Carbon $today = null, bool $apply = false): array
    {
        // ziua de azi la București; se compară zile, nu momente
        $day = ($today ?? Carbon::now(MarketplaceTz::DEFAULT_TIMEZONE))->toDateString();
        $today = Carbon::parse($day, MarketplaceTz::DEFAULT_TIMEZONE)->startOfDay();
        $out = ['consumption' => [], 'expiry' => [], 'skipped' => []];

        $done = MarketplacePassSettlement::whereNotNull('redemption_id')->pluck('redemption_id')->flip();

        MarketplacePassRedemption::whereNull('cancelled_at')
            ->with(['pass', 'event'])
            ->orderBy('id')
            ->chunkById(500, function ($redemptions) use (&$out, $done, $today, $apply) {
                foreach ($redemptions as $r) {
                    if (isset($done[$r->id]) || !$r->pass || !empty($r->pass->meta['test'])) {
                        continue;
                    }
                    $event = $r->event;
                    if (!$event) {
                        $out['skipped'][] = "rezervarea {$r->id}: evenimentul nu mai există";
                        continue;
                    }
                    if ($event->is_cancelled) {
                        // intrările trebuie întoarse în abonament, nu decontate
                        $out['skipped'][] = "rezervarea {$r->id}: spectacolul {$event->id} e anulat";
                        continue;
                    }
                    $end = self::eventEnd($event);
                    if (!$end || $end->toDateString() >= $today->toDateString()) {
                        continue;
                    }

                    $row = self::consumptionRow($r, $event, $today);
                    $out['consumption'][] = $row;
                    if ($apply) {
                        self::store($row);
                    }
                }
            });

        MarketplacePass::where('status', 'active')
            ->whereDate('valid_until', '<', $today->toDateString())
            ->orderBy('id')
            ->chunkById(500, function ($passes) use (&$out, $today, $apply) {
                foreach ($passes as $pass) {
                    if (!empty($pass->meta['test'])) {
                        continue;
                    }
                    $row = self::expiryRow($pass, $today);
                    if ($row) {
                        $out['expiry'][] = $row;
                    }
                    if ($apply) {
                        DB::transaction(function () use ($pass, $row) {
                            if ($row) {
                                self::store($row);
                            }
                            $pass->update(['status' => 'expired']);
                        });
                    }
                }
            });

        return $out;
    }

    /** Ultima zi a spectacolului, cu data amânată dacă e cazul. */
    public static function eventEnd(Event $event): ?Carbon
    {
        $date = ($event->is_postponed && $event->postponed_date)
            ? $event->postponed_date
            : ($event->range_end_date ?? $event->event_date ?? $event->range_start_date);

        return $date ? Carbon::parse($date->format('Y-m-d'), MarketplaceTz::DEFAULT_TIMEZONE)->startOfDay() : null;
    }

    public static function commissionMode(MarketplacePass $pass): string
    {
        $meta = Order::whereKey($pass->order_id)->first(['id', 'meta'])?->meta;
        $mode = is_array($meta) ? ($meta['commission_mode'] ?? null) : null;

        return $mode === 'added_on_top' ? 'added_on_top' : 'included';
    }

    protected static function consumptionRow(MarketplacePassRedemption $r, Event $event, Carbon $today): array
    {
        $pass = $r->pass;
        $gross = round((float) $r->value, 2);
        // ultimul rând: nu mai rămân bani și nici alte rezervări nedecontate
        $last = (float) $pass->amount_remaining <= 0.004 && !self::hasOtherUnsettled($pass, $r->id);
        $commission = self::commissionShare($pass, $gross, $last);
        $mode = self::commissionMode($pass);

        return [
            'key'                      => 'r:' . $r->id,
            'marketplace_client_id'    => $pass->marketplace_client_id,
            'marketplace_organizer_id' => (int) ($event->marketplace_organizer_id ?: $pass->marketplace_organizer_id),
            'pass_id'                  => $pass->id,
            'pass_product_id'          => $pass->pass_product_id,
            'type'                     => MarketplacePassSettlement::CONSUMPTION,
            'event_id'                 => $event->id,
            'redemption_id'            => $r->id,
            'entries'                  => (int) $r->quantity,
            'gross'                    => $gross,
            'commission'               => $commission,
            'commission_mode'          => $mode,
            'net'                      => self::net($gross, $commission, $mode),
            'currency'                 => $pass->currency,
            'settled_on'               => $today->toDateString(),
        ];
    }

    protected static function expiryRow(MarketplacePass $pass, Carbon $today): ?array
    {
        $gross = round((float) $pass->amount_remaining, 2);
        $last = !self::hasOtherUnsettled($pass, 0);
        $commission = self::commissionShare($pass, $gross, $last);
        if ($gross <= 0.004 && $commission <= 0.004) {
            return null;
        }
        $mode = self::commissionMode($pass);

        return [
            'key'                      => 'x:' . $pass->id,
            'marketplace_client_id'    => $pass->marketplace_client_id,
            'marketplace_organizer_id' => $pass->marketplace_organizer_id,
            'pass_id'                  => $pass->id,
            'pass_product_id'          => $pass->pass_product_id,
            'type'                     => MarketplacePassSettlement::EXPIRY,
            'event_id'                 => null,
            'redemption_id'            => null,
            'entries'                  => max(0, (int) $pass->entries_total - (int) $pass->entries_used),
            'gross'                    => $gross,
            'commission'               => $commission,
            'commission_mode'          => $mode,
            'net'                      => self::net($gross, $commission, $mode),
            'currency'                 => $pass->currency,
            'settled_on'               => $today->toDateString(),
        ];
    }

    /** Comisionul pe o parte din abonament; ultimul rând ia restul. */
    public static function commissionShare(MarketplacePass $pass, float $gross, bool $last): float
    {
        $total = round((float) $pass->commission_amount, 2);
        $taken = round((float) MarketplacePassSettlement::where('pass_id', $pass->id)->sum('commission'), 2);
        $left = max(0.0, round($total - $taken, 2));
        if ($last) {
            return $left;
        }
        $paid = (float) $pass->amount_paid;
        $share = $paid > 0 ? round($total * $gross / $paid, 2) : 0.0;

        return min($left, $share);
    }

    public static function net(float $gross, float $commission, string $mode): float
    {
        // comision peste preț: l-a plătit clientul separat, organizatorul primește valoarea întreagă
        return $mode === 'added_on_top' ? round($gross, 2) : round($gross - $commission, 2);
    }

    protected static function hasOtherUnsettled(MarketplacePass $pass, int $exceptRedemptionId): bool
    {
        return MarketplacePassRedemption::where('pass_id', $pass->id)
            ->whereNull('cancelled_at')
            ->where('id', '!=', $exceptRedemptionId)
            ->whereNotIn('id', MarketplacePassSettlement::where('pass_id', $pass->id)->whereNotNull('redemption_id')->select('redemption_id'))
            ->exists();
    }

    protected static function store(array $row): void
    {
        MarketplacePassSettlement::firstOrCreate(['key' => $row['key']], $row);
    }
}
