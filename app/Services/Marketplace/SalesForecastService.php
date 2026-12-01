<?php

namespace App\Services\Marketplace;

use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Month sales/tickets forecast for the marketplace dashboard.
 *
 * v2 (live): forecastAsOf(). Days 1-7 project the month from its usual shape
 * in the last 3 months, mixed with their average; from day 8 it hands over
 * gradually to v1, fully at day 12. Picked by marketplace:forecast-backtest:
 * on Jun-Nov 2026 it halved the early-month error and was never worse than v1.
 *
 * v1: predict() / predictAsOf(), kept for future months and for comparison.
 */
class SalesForecastService
{
    /** Bump when predict() changes, so snapshots of different models never mix. */
    public const MODEL = 'v2';

    /** Models saved every night, so the new one can be checked against the old. */
    public const SNAPSHOT_MODELS = ['v1', 'v2'];

    public const TZ = 'Europe/Bucharest';

    /**
     * Money collected per day (SUM order.total), one value per day of the month.
     * Same query as the dashboard chart bars.
     *
     * @return array<int, float>
     */
    public function dailySales(int $marketplaceId, Carbon $monthStart, bool $excludeLegacy = true): array
    {
        [$from, $to] = $this->monthBounds($monthStart);

        $rows = Order::where('marketplace_client_id', $marketplaceId)
            ->whereIn('status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('source', $this->excludedSources($excludeLegacy))
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("DATE(created_at AT TIME ZONE 'UTC' AT TIME ZONE '" . self::TZ . "') as date, SUM(total) as total")
            ->groupBy('date')
            ->pluck('total', 'date')
            ->toArray();

        return $this->fillMonth($monthStart, $rows, fn ($v) => (float) $v);
    }

    /**
     * Valid tickets per day, one value per day of the month.
     * Same query as the dashboard ticket bars.
     *
     * @return array<int, float>
     */
    public function dailyTickets(int $marketplaceId, Carbon $monthStart, bool $excludeLegacy = true): array
    {
        [$from, $to] = $this->monthBounds($monthStart);

        $rows = DB::table('tickets as t')
            ->join('ticket_types as tt', 'tt.id', '=', 't.ticket_type_id')
            ->join('events as e', 'e.id', '=', 'tt.event_id')
            ->join('orders as o', 'o.id', '=', 't.order_id')
            ->where('e.marketplace_client_id', $marketplaceId)
            ->whereIn('t.status', ['valid', 'used'])
            ->whereIn('o.status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('o.source', $this->excludedSources($excludeLegacy))
            ->whereRaw(\App\Support\TestPos::notTypeSql('tt'))
            ->whereBetween('t.created_at', [$from, $to])
            ->selectRaw("DATE(t.created_at AT TIME ZONE 'UTC' AT TIME ZONE '" . self::TZ . "') as date, COUNT(*) as count")
            ->groupBy('date')
            ->pluck('count', 'date')
            ->toArray();

        return $this->fillMonth($monthStart, $rows, fn ($v) => (float) $v);
    }

    /**
     * The 3 months before $monthStart, all sources (legacy included: it's
     * customer behaviour whichever platform sold it). Input of v2.
     */
    public function history(int $marketplaceId, Carbon $monthStart, bool $tickets = false): array
    {
        $recent = [];
        for ($b = 1; $b <= 3; $b++) {
            $m = $monthStart->copy()->startOfMonth()->subMonths($b);
            $recent[] = $tickets ? $this->dailyTickets($marketplaceId, $m, false) : $this->dailySales($marketplaceId, $m, false);
        }

        return ['recent' => $recent];
    }

    /**
     * v2 as of the end of day $d ($d = 0: nothing known yet, only history).
     *
     * @return array<int, float> full-month series
     */
    public function forecastAsOf(array $current, array $prev, Carbon $monthStart, int $d, array $hist): array
    {
        return $this->hybrid($current, $prev, $monthStart, $d, $hist);
    }

    /** Series of a saved model as of the end of day $d. */
    public function seriesAsOf(string $model, array $current, array $prev, Carbon $monthStart, int $d, array $hist): array
    {
        return $model === 'v1'
            ? $this->predictAsOf($current, $prev, $monthStart, $d)
            : $this->forecastAsOf($current, $prev, $monthStart, $d, $hist);
    }

    /**
     * Live forecast for the month in progress: v2 as of the end of yesterday,
     * so it moves once a day and not with the hour. Today shows at least what
     * it already sold.
     *
     * @return array<int, float>
     */
    public function liveForecast(array $current, array $prev, Carbon $monthStart, int $currentDay, array $hist): array
    {
        $out = $this->forecastAsOf($current, $prev, $monthStart, $currentDay - 1, $hist);
        $today = $currentDay - 1;
        if (isset($out[$today])) {
            $out[$today] = max((float) $out[$today], (float) ($current[$today] ?? 0));
        }

        return array_values($out);
    }

    /**
     * How far the real month usually landed from what this model predicted at
     * the end of day $d, from the nightly snapshots of the last 12 closed
     * months (days $d-2..$d+2 pooled). Returned as factors to multiply the
     * prediction by: the real total fell between lo and hi in 8 cases of 10.
     * Null with fewer than 3 closed months.
     *
     * @return array{sales: array{0: float, 1: float}, tickets: array{0: float, 1: float}, months: int, samples: int}|null
     */
    public function errorBand(int $marketplaceId, int $d, string $model = self::MODEL): ?array
    {
        $thisMonth = Carbon::now(self::TZ)->format('Y-m');
        $since = Carbon::now(self::TZ)->startOfMonth()->subMonths(12)->format('Y-m');

        $rows = \App\Models\MarketplaceForecastSnapshot::where('marketplace_client_id', $marketplaceId)
            ->where('model', $model)
            ->where('month', '>=', $since)
            ->where('month', '<', $thisMonth)
            ->get(['month', 'as_of_day', 'predicted_sales', 'predicted_tickets'])
            ->groupBy('month');

        $lo = max(1, $d - 2);
        $hi = $d + 2;
        $sales = [];
        $tickets = [];
        $months = 0;
        foreach ($rows as $month => $snaps) {
            $days = (int) Carbon::createFromFormat('!Y-m', $month, self::TZ)->daysInMonth;
            // The last day's snapshot holds the real month (nothing left to predict).
            $final = $snaps->firstWhere('as_of_day', $days);
            if (!$final || (float) $final->predicted_sales <= 0) {
                continue;
            }
            $months++;
            foreach ($snaps as $s) {
                if ($s->as_of_day < $lo || $s->as_of_day > $hi || $s->as_of_day >= $days) {
                    continue;
                }
                $sales[] = (float) $s->predicted_sales / (float) $final->predicted_sales;
                if ((int) $final->predicted_tickets > 0) {
                    $tickets[] = (float) $s->predicted_tickets / (float) $final->predicted_tickets;
                }
            }
        }

        if ($months < 3 || count($sales) < 5) {
            return null;
        }

        // predicted = real × r, so real = predicted ÷ r: the high ratios give the low end.
        $band = function (array $ratios): array {
            if (count($ratios) < 5) {
                return [1.0, 1.0];
            }

            return [1 / $this->quantile($ratios, 0.9), 1 / $this->quantile($ratios, 0.1)];
        };

        return ['sales' => $band($sales), 'tickets' => $band($tickets), 'months' => $months, 'samples' => count($sales)];
    }

    private function quantile(array $vals, float $q): float
    {
        sort($vals);
        $pos = ($count = count($vals)) > 1 ? $q * ($count - 1) : 0;
        $low = (int) floor($pos);
        $high = min($count - 1, $low + 1);

        return max(0.01, $vals[$low] + ($vals[$high] - $vals[$low]) * ($pos - $low));
    }

    /**
     * The month's series as they were known at the end of day $asOfDay:
     * later days zeroed, then run through the model with a full day elapsed.
     *
     * @param array<int, float> $current full-month actuals (this year)
     * @param array<int, float> $prev    full-month actuals (same month last year)
     * @return array<int, float> full-month series (actuals up to D, forecast after)
     */
    public function predictAsOf(array $current, array $prev, Carbon $monthStart, int $asOfDay): array
    {
        $days = (int) $monthStart->daysInMonth;
        $known = [];
        for ($i = 0; $i < $days; $i++) {
            $known[] = $i < $asOfDay ? (float) ($current[$i] ?? 0) : 0.0;
        }

        return $this->predict($known, $prev, $monthStart, $asOfDay, 24.0);
    }

    /**
     * Day-by-day forecast for the month: past days are actuals, today is
     * extrapolated from the hours elapsed, future days follow last year's
     * day-of-week aligned shape times this year's growth.
     *
     * @param array<int, float|int> $current     daily actuals of the month (index 0 = the 1st)
     * @param array<int, float|int> $prev        daily actuals of the same month last year
     * @param int                   $currentDay  1-based day of month treated as "today"
     * @param float                 $hoursElapsed hours of "today" already elapsed (24 = day closed)
     * @param string                $mode        current | past | future
     * @return array<int, float>
     */
    public function predict(
        array $current,
        array $prev,
        Carbon $monthStart,
        int $currentDay,
        float $hoursElapsed,
        string $mode = 'current',
        ?float $futureGrowth = null,
    ): array {
        $monthStart = $monthStart->copy()->startOfMonth();
        $daysInMonth = (int) $monthStart->daysInMonth;
        $prevMonthStart = $monthStart->copy()->subYear();
        $prevDaysInMonth = $prevMonthStart->daysInMonth;

        // Align last year on the day of week (a Friday compares to a Friday).
        $dowShift = (((int) $monthStart->dayOfWeek - (int) $prevMonthStart->dayOfWeek) + 7) % 7;

        $prevAt = function (int $i) use ($prev, $dowShift, $prevDaysInMonth): float {
            $prevIdx = $i + $dowShift;
            if ($prevIdx < 0 || $prevIdx >= count($prev) || $prevIdx >= $prevDaysInMonth) {
                return 0.0;
            }

            return (float) ($prev[$prevIdx] ?? 0);
        };

        // Growth ratios are kept between 0.3x and 3.5x last year.
        $clamp = fn (float $x): float => max(0.3, min(3.5, $x));

        // Closed month: nothing to predict.
        if ($mode === 'past') {
            $out = [];
            for ($i = 0; $i < $daysInMonth; $i++) {
                $out[] = (float) ($current[$i] ?? 0);
            }

            return $out;
        }

        // Future month: last year times the current month's growth (or parity).
        if ($mode === 'future') {
            $growth = $futureGrowth !== null ? $clamp($futureGrowth) : 1.0;
            $out = [];
            for ($i = 0; $i < $daysInMonth; $i++) {
                $out[] = round($prevAt($i) * $growth);
            }

            return $out;
        }

        // Geometric mean so one launch-day spike doesn't swing the whole month.
        $geomean = function (array $vals) {
            $vals = array_filter($vals, fn ($v) => $v > 0);
            if (empty($vals)) {
                return null;
            }
            if (count($vals) === 1) {
                return reset($vals);
            }
            $sumLog = 0.0;
            foreach ($vals as $v) {
                $sumLog += log($v);
            }

            return exp($sumLog / count($vals));
        };

        // Ratios from completed days (today is partial, left out).
        $dowRatios = [];
        $allRatios = [];
        $completedTotal = 0.0;
        $completedDays = 0;
        for ($i = 0; $i < $currentDay - 1 && $i < count($current); $i++) {
            $dow = (int) $monthStart->copy()->addDays($i)->dayOfWeek;
            $curr = (float) ($current[$i] ?? 0);
            $prv = $prevAt($i);
            if ($prv > 0 && $curr > 0) {
                $dowRatios[$dow][] = $curr / $prv;
                $allRatios[] = $curr / $prv;
            }
            $completedTotal += $curr;
            if ($curr > 0) {
                $completedDays++;
            }
        }
        $dowGrowth = [];
        for ($dow = 0; $dow < 7; $dow++) {
            $g = $geomean($dowRatios[$dow] ?? []);
            $dowGrowth[$dow] = $g !== null ? $clamp($g) : null;
        }
        $overallGeoGrowth = $geomean($allRatios);
        $overallGrowth = $overallGeoGrowth !== null ? $clamp($overallGeoGrowth) : null;
        $overallAvg = $completedDays > 0 ? $completedTotal / $completedDays : 0.0;

        // Today: scale what's sold so far to a full day.
        $todayActual = (float) ($current[$currentDay - 1] ?? 0);
        $todayEstimated = $hoursElapsed > 1 ? round($todayActual * (24 / $hoursElapsed)) : $todayActual;

        // First week: too few days per weekday, so project the month total from
        // month-to-date vs the same point last year and spread the rest on last
        // year's shape.
        $useMtdPacing = ($currentDay - 1) < 7;
        $mtdRemaining = null;
        if ($useMtdPacing) {
            $currMtd = $completedTotal + (float) $todayEstimated;
            $prevMtdAligned = 0.0;
            for ($j = 0; $j < $currentDay; $j++) {
                $prevMtdAligned += $prevAt($j);
            }
            $prevTotalAligned = 0.0;
            for ($j = 0; $j < $daysInMonth; $j++) {
                $prevTotalAligned += $prevAt($j);
            }
            if ($prevMtdAligned > 0 && $prevTotalAligned > 0) {
                $projectedTotal = $currMtd / ($prevMtdAligned / $prevTotalAligned);
                $mtdRemaining = max(0.0, $projectedTotal - $currMtd);
            }
        }

        $prevRemainingSum = 0.0;
        for ($j = $currentDay; $j < $daysInMonth; $j++) {
            $prevRemainingSum += $prevAt($j);
        }

        $out = [];
        for ($i = 0; $i < $daysInMonth; $i++) {
            if ($i < $currentDay - 1) {
                $out[] = (float) ($current[$i] ?? 0);
            } elseif ($i === $currentDay - 1) {
                $out[] = (float) $todayEstimated;
            } else {
                if ($useMtdPacing && $mtdRemaining !== null && $prevRemainingSum > 0) {
                    $out[] = round($mtdRemaining * ($prevAt($i) / $prevRemainingSum));

                    continue;
                }
                $dow = (int) $monthStart->copy()->addDays($i)->dayOfWeek;
                $growth = $dowGrowth[$dow] ?? $overallGrowth ?? 1.0;
                $prv = $prevAt($i);
                if ($prv > 0 && ($dowGrowth[$dow] !== null || $overallGrowth !== null)) {
                    $out[] = round($prv * $growth);
                } else {
                    $out[] = round($overallAvg);
                }
            }
        }

        return $out;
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
    public function shapeModel(array $current, array $prev, Carbon $monthStart, int $d, array $hist, float $lyWeight, ?float $k, bool $seasonal = true): array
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
            return $this->predictAsOf($current, $prev, $monthStart, $d);
        }

        return $this->spread($current, $prev, $monthStart, $d, max($mtd, $total), $hist);
    }

    /**
     * Early month leans on v2f (little is known yet), then hands over to v1
     * (per-weekday growth works once a week or more is in): days 1-7 v2f,
     * days 8-11 a linear mix, day 12 on v1.
     */
    public function hybrid(array $current, array $prev, Carbon $monthStart, int $d, array $hist): array
    {
        $w = max(0.0, min(1.0, ($d - 7) / 5));
        if ($w >= 1.0) {
            return $this->predictAsOf($current, $prev, $monthStart, $d);
        }
        $early = $this->shapeModel($current, $prev, $monthStart, $d, $hist, lyWeight: 0.0, k: 0.05, seasonal: false);
        if ($w <= 0.0) {
            return $early;
        }
        $late = $this->predictAsOf($current, $prev, $monthStart, $d);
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

    public function prevAt(array $prev, Carbon $monthStart): \Closure
    {
        $prevStart = $monthStart->copy()->subYear();
        $shift = (((int) $monthStart->dayOfWeek - (int) $prevStart->dayOfWeek) + 7) % 7;
        $len = min(count($prev), (int) $prevStart->daysInMonth);

        return function (int $i) use ($prev, $shift, $len): float {
            $j = $i + $shift;

            return $j >= 0 && $j < $len ? (float) ($prev[$j] ?? 0) : 0.0;
        };
    }
    /** @return array{0: Carbon, 1: Carbon} month bounds in UTC */
    private function monthBounds(Carbon $monthStart): array
    {
        $start = $monthStart->copy()->timezone(self::TZ)->startOfMonth();

        return [$start->copy()->utc(), $start->copy()->endOfMonth()->endOfDay()->utc()];
    }

    private function excludedSources(bool $excludeLegacy): array
    {
        // Last year's data is mostly migrated (legacy_import), so the
        // comparison series keeps it; this year's series leaves it out.
        return $excludeLegacy
            ? ['test_order', 'pos_test', 'external_import', 'legacy_import']
            : ['test_order', 'pos_test', 'external_import'];
    }

    private function fillMonth(Carbon $monthStart, array $byDate, \Closure $cast): array
    {
        $day = $monthStart->copy()->timezone(self::TZ)->startOfMonth();
        $days = (int) $day->daysInMonth;
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $out[] = $cast($byDate[$day->format('Y-m-d')] ?? 0);
            $day->addDay();
        }

        return $out;
    }
}
