<?php

namespace App\Services\Marketplace;

use Carbon\Carbon;

/**
 * Candidate forecast models, compared against v1 in marketplace:forecast-backtest.
 * Nothing here is used by the dashboard; the winner moves into
 * SalesForecastService as the next model version.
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
        'v2g' => 'v2f în zilele 1-7, trecere treptată la v1 până în ziua 12',
    ];

    public function __construct(private SalesForecastService $base)
    {
    }

    /** @return array<int, float> full-month series as of the end of day $d */
    public function series(string $model, array $current, array $prev, Carbon $monthStart, int $d, array $hist): array
    {
        return match ($model) {
            'v1' => $this->base->predictAsOf($current, $prev, $monthStart, $d),
            'v2a' => $this->shapeModel($current, $prev, $monthStart, $d, $hist, lyWeight: 0.0, k: null),
            'v2b' => $this->shapeModel($current, $prev, $monthStart, $d, $hist, lyWeight: 0.5, k: null),
            'v2c' => $this->sumRatioModel($current, $prev, $monthStart, $d),
            'v2d' => $this->shapeModel($current, $prev, $monthStart, $d, $hist, lyWeight: 0.0, k: 0.05),
            'v2e' => $this->shapeModel($current, $prev, $monthStart, $d, $hist, lyWeight: 0.0, k: 0.15),
            'v2f' => $this->shapeModel($current, $prev, $monthStart, $d, $hist, lyWeight: 0.0, k: 0.05, seasonal: false),
            'v2g' => $this->hybrid($current, $prev, $monthStart, $d, $hist),
        };
    }

    /**
     * Month total before any day of it is known: average of the last 3 months,
     * adjusted by how this month compared to those 3 a year earlier.
     */
    public function prior(Carbon $monthStart, array $prev, array $hist, bool $seasonal = true): ?float
    {
        $recent = array_values(array_filter(array_map('array_sum', $hist['recent'] ?? []), fn ($t) => $t > 0));
        if (!$recent) {
            return null;
        }
        $level = array_sum($recent) / count($recent);

        $ly = array_values(array_filter($hist['recent_ly'] ?? [], fn ($t) => $t > 0));
        $lyMonth = array_sum($prev);
        if ($seasonal && $ly && $lyMonth > 0) {
            $season = $lyMonth / (array_sum($ly) / count($ly));
            $level *= max(0.6, min(1.6, $season));
        }

        return $level;
    }

    /**
     * Total = month-to-date ÷ share of the month usually done by day D.
     * The share comes from the previous 3 months (optionally mixed with the
     * same month last year). With $k set, blended with prior(): the projection
     * weighs share / (share + k), so day 1 leans on the prior, day 15 barely.
     */
    private function shapeModel(array $current, array $prev, Carbon $monthStart, int $d, array $hist, float $lyWeight, ?float $k, bool $seasonal = true): array
    {
        $days = (int) $monthStart->daysInMonth;
        $mtd = array_sum(array_slice($current, 0, $d));

        $share = $this->recentShare($hist['recent'] ?? [], $d, $days);
        $lyShare = $this->lyShare($prev, $monthStart, $d);
        if ($lyWeight > 0 && $lyShare !== null) {
            $share = $share === null ? $lyShare : (1 - $lyWeight) * $share + $lyWeight * $lyShare;
        }
        if ($share === null) {
            $share = $lyShare;
        }

        $projection = ($share !== null && $share > 0.005 && $mtd > 0) ? $mtd / $share : null;
        $total = $projection;

        if ($k !== null) {
            $prior = $this->prior($monthStart, $prev, $hist, $seasonal);
            if ($prior !== null && $projection !== null) {
                $w = $share / ($share + $k);
                $total = $w * $projection + (1 - $w) * $prior;
            } elseif ($prior !== null) {
                $total = $prior;
            }
        }

        if ($total === null) {
            return $this->base->predictAsOf($current, $prev, $monthStart, $d);
        }

        return $this->spread($current, $prev, $monthStart, $d, max($mtd, $total), $hist);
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
        $prevAt = $this->prevAt($prev, $monthStart);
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

    /**
     * Early month leans on v2f (little is known yet), then hands over to v1
     * (per-weekday growth works once a week or more is in): days 1-7 v2f,
     * days 8-11 a linear mix, day 12 on v1.
     */
    private function hybrid(array $current, array $prev, Carbon $monthStart, int $d, array $hist): array
    {
        $w = max(0.0, min(1.0, ($d - 7) / 5));
        if ($w >= 1.0) {
            return $this->base->predictAsOf($current, $prev, $monthStart, $d);
        }
        $early = $this->shapeModel($current, $prev, $monthStart, $d, $hist, lyWeight: 0.0, k: 0.05, seasonal: false);
        if ($w <= 0.0) {
            return $early;
        }
        $late = $this->base->predictAsOf($current, $prev, $monthStart, $d);
        $out = [];
        foreach ($early as $i => $v) {
            $out[] = round((1 - $w) * $v + $w * (float) ($late[$i] ?? 0), 2);
        }

        return $out;
    }

    /** Average share of the month done by day $d in the given months. */
    private function recentShare(array $months, int $d, int $daysInMonth): ?float
    {
        $shares = [];
        foreach ($months as $m) {
            $total = array_sum($m);
            if ($total <= 0) {
                continue;
            }
            // Scale day D to that month's length (day 30 of 31 ≈ day 27 of 28).
            $dd = (int) round($d * count($m) / $daysInMonth);
            $shares[] = array_sum(array_slice($m, 0, max(1, $dd))) / $total;
        }

        return $shares ? array_sum($shares) / count($shares) : null;
    }

    /** Share of last year's same month done by day $d (weekday aligned). */
    private function lyShare(array $prev, Carbon $monthStart, int $d): ?float
    {
        $prevAt = $this->prevAt($prev, $monthStart);
        $days = (int) $monthStart->daysInMonth;
        $done = 0.0;
        $all = 0.0;
        for ($i = 0; $i < $days; $i++) {
            $v = $prevAt($i);
            $all += $v;
            if ($i < $d) {
                $done += $v;
            }
        }

        return $all > 0 ? $done / $all : null;
    }

    /**
     * Actuals up to day D, then (total − month-to-date) spread over the
     * remaining days like last year (weekday aligned), else like the recent
     * months, else evenly.
     */
    private function spread(array $current, array $prev, Carbon $monthStart, int $d, float $total, array $hist): array
    {
        $days = (int) $monthStart->daysInMonth;
        $prevAt = $this->prevAt($prev, $monthStart);
        $mtd = 0.0;
        $out = [];
        for ($i = 0; $i < $d; $i++) {
            $out[] = (float) ($current[$i] ?? 0);
            $mtd += $out[$i];
        }
        $remaining = max(0.0, $total - $mtd);

        $weights = [];
        for ($i = $d; $i < $days; $i++) {
            $weights[$i] = $prevAt($i);
        }
        if (array_sum($weights) <= 0) {
            foreach ($weights as $i => $_) {
                $w = 0.0;
                foreach ($hist['recent'] ?? [] as $m) {
                    $t = array_sum($m);
                    $w += $t > 0 ? (float) ($m[$i] ?? 0) / $t : 0;
                }
                $weights[$i] = $w;
            }
        }
        $sum = array_sum($weights);
        foreach ($weights as $i => $w) {
            $out[$i] = round($sum > 0 ? $remaining * $w / $sum : $remaining / max(1, $days - $d));
        }

        return $out;
    }

    private function prevAt(array $prev, Carbon $monthStart): \Closure
    {
        $prevStart = $monthStart->copy()->subYear();
        $shift = (((int) $monthStart->dayOfWeek - (int) $prevStart->dayOfWeek) + 7) % 7;
        $len = min(count($prev), (int) $prevStart->daysInMonth);

        return function (int $i) use ($prev, $shift, $len): float {
            $j = $i + $shift;

            return $j >= 0 && $j < $len ? (float) ($prev[$j] ?? 0) : 0.0;
        };
    }
}
