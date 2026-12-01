<?php

namespace App\Services\Marketplace;

use Carbon\Carbon;

/**
 * Candidate forecast models, compared against v1 in marketplace:forecast-backtest.
 * The shared pieces live in SalesForecastService; v2g is the model the
 * dashboard uses as v2.
 *
 * Every model gets the month's actuals known at the end of day D plus history
 * from BEFORE the month only (no peeking at the future):
 *   $hist['recent']    full-month series of the 3 previous months (all sources)
 *   $hist['recent_ly'] totals of those 3 months one year earlier
 */
class ForecastVariants
{
    public const MODELS = [
        'v1' => 'modelul actual',
        'v2a' => 'forma lunii din ultimele 3 luni',
        'v2b' => 'forma lunii: 50% ultimele 3 luni + 50% anul trecut',
        'v2c' => 'v1 cu creștere ca raport de sume, fără limita 3,5x',
        'v2d' => 'v2a + punct de plecare, pondere mică (k=0,05)',
        'v2e' => 'v2a + punct de plecare, pondere mare (k=0,15)',
        'v2f' => 'v2d cu punct de plecare fără sezonalitate (media ultimelor 3 luni)',
        'v2g' => 'v2f în zilele 1-7, trecere treptată la v1 până în ziua 12 (= v2 live)',
        'v3a' => 'pe evenimente: ritmul fiecărui eveniment + curba zile-până-la-eveniment + lansări noi',
        'v3b' => 'jumătate v2, jumătate v3a',
        'v3c' => 'v2 la început de lună, trecere la v3a până în ziua 14',
    ];

    /** Models needing per-event data (EventForecastModel in $hist['events']). */
    public const EVENT_MODELS = ['v3a', 'v3b', 'v3c'];

    public function __construct(private SalesForecastService $base)
    {
    }

    /** @return array<int, float> full-month series as of the end of day $d */
    public function series(string $model, array $current, array $prev, Carbon $monthStart, int $d, array $hist): array
    {
        return match ($model) {
            'v1' => $this->base->predictAsOf($current, $prev, $monthStart, $d),
            'v2a' => $this->base->shapeModel($current, $prev, $monthStart, $d, $hist, lyWeight: 0.0, k: null),
            'v2b' => $this->base->shapeModel($current, $prev, $monthStart, $d, $hist, lyWeight: 0.5, k: null),
            'v2c' => $this->sumRatioModel($current, $prev, $monthStart, $d),
            'v2d' => $this->base->shapeModel($current, $prev, $monthStart, $d, $hist, lyWeight: 0.0, k: 0.05),
            'v2e' => $this->base->shapeModel($current, $prev, $monthStart, $d, $hist, lyWeight: 0.0, k: 0.15),
            'v2f' => $this->base->shapeModel($current, $prev, $monthStart, $d, $hist, lyWeight: 0.0, k: 0.05, seasonal: false),
            'v2g' => $this->base->hybrid($current, $prev, $monthStart, $d, $hist),
            'v3a', 'v3b', 'v3c' => $this->eventMix($model, $current, $prev, $monthStart, $d, $hist),
        };
    }

    /** v3a alone, or mixed with v2: half and half (v3b) or v2 → v3a by day 14 (v3c). */
    private function eventMix(string $model, array $current, array $prev, Carbon $monthStart, int $d, array $hist): array
    {
        $events = $hist['events'] ?? null;
        if (!$events instanceof EventForecastModel) {
            return $this->base->hybrid($current, $prev, $monthStart, $d, $hist);
        }
        $ev = $events->series($current, $monthStart, $d, $hist);
        if ($model === 'v3a') {
            return $ev;
        }
        $w = $model === 'v3b' ? 0.5 : max(0.0, min(1.0, $d / 14));
        $v2 = $this->base->hybrid($current, $prev, $monthStart, $d, $hist);
        $out = [];
        foreach ($ev as $i => $v) {
            $out[] = round($w * $v + (1 - $w) * (float) ($v2[$i] ?? 0), 2);
        }

        return $out;
    }

    /** Month total before any day is known (see SalesForecastService::prior). */
    public function prior(Carbon $monthStart, array $prev, array $hist, bool $seasonal = true): ?float
    {
        return $this->base->prior($monthStart, $prev, $hist, $seasonal);
    }

    /**
     * v1 with two changes after the first week: growth per weekday is
     * sum(this year) ÷ sum(last year) instead of a geometric mean of daily
     * ratios, and it may go from 0.2x to 10x (v1 stops at 3.5x).
     */
    private function sumRatioModel(array $current, array $prev, Carbon $monthStart, int $d): array
    {
        if ($d - 1 < 7) {
            return $this->base->predictAsOf($current, $prev, $monthStart, $d);
        }

        $days = (int) $monthStart->daysInMonth;
        $prevAt = $this->base->prevAt($prev, $monthStart);
        $clamp = fn (float $x): float => max(0.2, min(10.0, $x));

        $cur = [];
        $prv = [];
        $n = [];
        $allCur = 0.0;
        $allPrev = 0.0;
        $known = 0.0;
        for ($i = 0; $i < $d; $i++) {
            $c = (float) ($current[$i] ?? 0);
            $p = $prevAt($i);
            $known += $c;
            if ($p <= 0) {
                continue;
            }
            $dow = (int) $monthStart->copy()->addDays($i)->dayOfWeek;
            $cur[$dow] = ($cur[$dow] ?? 0) + $c;
            $prv[$dow] = ($prv[$dow] ?? 0) + $p;
            $n[$dow] = ($n[$dow] ?? 0) + 1;
            $allCur += $c;
            $allPrev += $p;
        }
        $overall = $allPrev > 0 && $allCur > 0 ? $clamp($allCur / $allPrev) : null;
        $avg = $d > 0 ? $known / $d : 0.0;

        $out = [];
        for ($i = 0; $i < $days; $i++) {
            if ($i < $d) {
                $out[] = (float) ($current[$i] ?? 0);

                continue;
            }
            $dow = (int) $monthStart->copy()->addDays($i)->dayOfWeek;
            $g = ($n[$dow] ?? 0) >= 2 && $cur[$dow] > 0 ? $clamp($cur[$dow] / $prv[$dow]) : $overall;
            $p = $prevAt($i);
            $out[] = $p > 0 && $g !== null ? round($p * $g) : round($avg);
        }

        return $out;
    }
}
