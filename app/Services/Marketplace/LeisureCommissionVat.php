<?php

namespace App\Services\Marketplace;

use App\Models\Event;
use Carbon\Carbon;

/**
 * VAT on AmBilet's commission in a leisure settlement (compensare).
 *
 * The venue pays all the commission (online + POS) on the organizer invoice with
 * VAT on top, so the VAT is part of what it owes. Same base as the invoice: only
 * commission from sales made on/after the marketplace's VAT start date, rounded
 * once on the total.
 */
class LeisureCommissionVat
{
    /**
     * The taxed part of the period, or null when no VAT applies to it.
     *
     * @return array{rate: float, from: Carbon, whole: bool}|null
     */
    public static function window(Event $event, Carbon $from, Carbon $to): ?array
    {
        $client = $event->marketplaceClient;
        $rate = (float) ($client?->vatRate($to) ?? 0.0);
        if ($rate <= 0) {
            return null;
        }

        $since = $client->vatPayerSince();
        if ($since && $since->greaterThan($from)) {
            return ['rate' => $rate, 'from' => Carbon::instance($since->toDateTime()), 'whole' => false];
        }

        return ['rate' => $rate, 'from' => $from, 'whole' => true];
    }

    /**
     * Online + POS breakdowns of the taxed part. Reuses the period's own
     * breakdowns when the whole period is taxed.
     *
     * @return array{0: array, 1: array}|null [online, pos]
     */
    public static function taxableBreakdowns(SalesBreakdownService $svc, Event $event, Carbon $from, Carbon $to, array $online, array $pos): ?array
    {
        $w = self::window($event, $from, $to);
        if ($w === null) {
            return null;
        }
        if ($w['whole']) {
            return [$online, $pos];
        }

        return [
            $svc->build($event, $w['from'], $to, excludePos: true, dateColumn: 'paid_at'),
            $svc->build($event, $w['from'], $to, onlyPos: true, dateColumn: 'paid_at'),
        ];
    }

    public static function vat(float $taxableCommission, float $rate): float
    {
        return $rate > 0 && $taxableCommission > 0 ? round($taxableCommission * $rate / 100, 2) : 0.0;
    }
}
