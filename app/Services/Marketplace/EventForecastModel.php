<?php

namespace App\Services\Marketplace;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Month forecast built from events instead of last year's calendar.
 *
 * As of the end of day D, the rest of the month is:
 *  - events already selling: each keeps its recent pace (last 7 and 28 days,
 *    launch days left out), scaled by how sales usually grow as the event gets
 *    closer (a "days before the event" curve learned from the events of the
 *    previous 6 months), and stops after the event;
 *  - events not on sale yet: what events launched after the same day of the
 *    month brought in, on average, in the previous 3 months;
 *  - both in ticket face value, turned into money collected with the
 *    order-total / face-value ratio of the last 30 days.
 *
 * Only data up to day D (and events finished before the month) is used.
 * Tickets mode counts tickets instead of face value.
 */
class EventForecastModel
{
    private const CURVE_DAYS = 180;

    /** @var array<int, array<int, float>> [event][day] sales excluding legacy_import */
    private array $excl = [];

    /** @var array<int, array<int, float>> [event][day] sales, all sources */
    private array $all = [];

    /** @var array<int, int> [event] first day with a sale */
    private array $first = [];

    /** @var array<int, array{start: ?int, end: ?int}> */
    private array $dates = [];

    private array $curves = [];

    private array $active = [];

    private array $memo = [];

    /**
     * Loads per-event daily sales between two dates (Europe/Bucharest days).
     */
    public static function load(int $marketplaceId, Carbon $from, Carbon $to, bool $tickets = false): self
    {
        $model = new self();
        $tz = SalesForecastService::TZ;

        DB::table('tickets as t')
            ->join('ticket_types as tt', 'tt.id', '=', 't.ticket_type_id')
            ->join('events as e', 'e.id', '=', 'tt.event_id')
            ->join('orders as o', 'o.id', '=', 't.order_id')
            ->where('e.marketplace_client_id', $marketplaceId)
            ->whereIn('t.status', ['valid', 'used'])
            ->whereIn('o.status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('o.source', ['test_order', 'pos_test', 'external_import'])
            ->whereRaw(\App\Support\TestPos::notTypeSql('tt'))
            ->whereBetween('t.created_at', [$from->copy()->timezone($tz)->startOfDay()->utc(), $to->copy()->timezone($tz)->endOfDay()->utc()])
            ->selectRaw("e.id as eid, DATE(t.created_at AT TIME ZONE 'UTC' AT TIME ZONE '{$tz}') as d, CASE WHEN o.source = 'legacy_import' THEN 1 ELSE 0 END as lg, SUM(COALESCE(t.price, 0)) as v, COUNT(*) as n")
            ->groupBy('eid', 'd', 'lg')
            // Full order, so paging never skips or repeats a row.
            ->orderBy('eid')->orderBy('d')->orderBy('lg')
            ->chunk(20000, function ($rows) use ($model, $tickets) {
                foreach ($rows as $r) {
                    $eid = (int) $r->eid;
                    $day = self::dayNum((string) $r->d);
                    $val = $tickets ? (float) $r->n : (float) $r->v;
                    $model->all[$eid][$day] = ($model->all[$eid][$day] ?? 0) + $val;
                    if (!(int) $r->lg) {
                        $model->excl[$eid][$day] = ($model->excl[$eid][$day] ?? 0) + $val;
                    }
                    if (!isset($model->first[$eid]) || $day < $model->first[$eid]) {
                        $model->first[$eid] = $day;
                    }
                }
            });

        foreach (array_chunk(array_keys($model->all), 1000) as $ids) {
            $events = DB::table('events')
                ->whereIn('id', $ids)
                ->get(['id', 'duration_mode', 'event_date', 'range_start_date', 'range_end_date', 'multi_slots']);
            foreach ($events as $e) {
                $model->dates[(int) $e->id] = self::eventDates($e);
            }
        }

        return $model;
    }

    /**
     * Full-month series as of the end of day $d: actuals up to D, then the
     * event-based forecast. $hist['recent'][0] = previous month (for the
     * money/face ratio when fewer than 30 days of this month are known).
     *
     * @return array<int, float>
     */
    public function series(array $current, Carbon $monthStart, int $d, array $hist): array
    {
        $key = $monthStart->format('Y-m') . '|' . $d;
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        $days = (int) $monthStart->daysInMonth;
        $m0 = self::dayNum($monthStart->format('Y-m-d'));
        $last = $m0 + $d - 1;
        $curve = $this->curve($m0);

        $future = array_fill(0, $days, 0.0);
        foreach ($this->activeEvents($m0, $days) as $eid) {
            if (($this->first[$eid] ?? PHP_INT_MAX) > $last) {
                continue; // not on sale yet: counted with the new events below
            }
            $rate = $this->rate($eid, $last);
            if ($rate <= 0) {
                continue;
            }
            $start = $this->dates[$eid]['start'] ?? null;
            $end = $this->dates[$eid]['end'] ?? $start;
            if ($end !== null && $end <= $last) {
                continue; // already happened
            }

            $ref = null;
            if ($start !== null && $start > $last) {
                $ref = 0.0;
                for ($k = $start - $last; $k < $start - $last + 7; $k++) {
                    $ref += $curve[min($k, self::CURVE_DAYS)] ?? 0;
                }
                $ref /= 7;
            }
            for ($i = $d; $i < $days; $i++) {
                $t = $m0 + $i;
                if ($end !== null && $t > $end) {
                    break;
                }
                $ratio = 1.0;
                if ($ref !== null && $ref > 0 && $start !== null && $t <= $start) {
                    $ratio = max(0.2, min(6.0, ($curve[min($start - $t, self::CURVE_DAYS)] ?? 0) / $ref));
                }
                $future[$i] += $rate * $ratio;
            }
        }

        $new = $this->newEvents($monthStart, $d);
        $scale = $this->scale($current, $hist, $m0, $d);

        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $out[] = $i < $d
                ? (float) ($current[$i] ?? 0)
                : round(($future[$i] + $new / max(1, $days - $d)) * $scale, 2);
        }

        return $this->memo[$key] = $out;
    }

    /**
     * Daily pace of an event at the end of day $last: 70% last 7 days, 30%
     * last 28 days, without its first 2 days (on-sale spike). Fresh launches
     * (≤ 2 days) count at 35% of their launch pace.
     */
    private function rate(int $eid, int $last): float
    {
        $sales = $this->excl[$eid] ?? [];
        $first = $this->first[$eid];
        $from = $first + 2;
        if ($from > $last) {
            $sum = 0.0;
            for ($t = $first; $t <= $last; $t++) {
                $sum += $sales[$t] ?? 0;
            }

            return 0.35 * $sum / max(1, $last - $first + 1);
        }

        $avg = function (int $len) use ($sales, $from, $last): float {
            $start = max($last - $len + 1, $from);
            $sum = 0.0;
            for ($t = $start; $t <= $last; $t++) {
                $sum += $sales[$t] ?? 0;
            }

            return $sum / ($last - $start + 1);
        };

        return 0.7 * $avg(7) + 0.3 * $avg(28);
    }

    /**
     * Share of an event's sales made N days before it, averaged over the
     * events that took place in the 6 months before the month (all known
     * before the month starts). Index 0..180.
     */
    private function curve(int $m0): array
    {
        if (isset($this->curves[$m0])) {
            return $this->curves[$m0];
        }

        $byK = array_fill(0, self::CURVE_DAYS + 1, 0.0);
        $total = 0.0;
        foreach ($this->dates as $eid => $dt) {
            $start = $dt['start'];
            if ($start === null || $start >= $m0 || $start < $m0 - 182) {
                continue;
            }
            foreach ($this->all[$eid] ?? [] as $t => $v) {
                $k = $start - $t;
                if ($k < 0 || $k > self::CURVE_DAYS) {
                    continue;
                }
                $byK[$k] += $v;
                $total += $v;
            }
        }
        if ($total > 0) {
            foreach ($byK as $k => $v) {
                $byK[$k] = $v / $total;
            }
            // Smooth the far end, where few events are left.
            $smooth = $byK;
            for ($k = 15; $k <= self::CURVE_DAYS; $k++) {
                $lo = max(15, $k - 3);
                $hi = min(self::CURVE_DAYS, $k + 3);
                $smooth[$k] = array_sum(array_slice($byK, $lo, $hi - $lo + 1)) / ($hi - $lo + 1);
            }
            $byK = $smooth;
        }

        return $this->curves[$m0] = $byK;
    }

    /**
     * Face value that events launched after day $d brought in the rest of the
     * month, averaged over the 3 previous months (same relative day).
     */
    private function newEvents(Carbon $monthStart, int $d): float
    {
        $days = (int) $monthStart->daysInMonth;
        $vals = [];
        for ($b = 1; $b <= 3; $b++) {
            $p = $monthStart->copy()->subMonths($b);
            $pDays = (int) $p->daysInMonth;
            $p0 = self::dayNum($p->format('Y-m-d'));
            $dd = (int) round($d * $pDays / $days);
            $cut = $p0 + $dd - 1;
            $pEnd = $p0 + $pDays - 1;
            $sum = 0.0;
            foreach ($this->first as $eid => $first) {
                if ($first <= $cut || $first > $pEnd) {
                    continue;
                }
                for ($t = $first; $t <= $pEnd; $t++) {
                    $sum += $this->all[$eid][$t] ?? 0;
                }
            }
            $vals[] = $sum;
        }

        return $vals ? array_sum($vals) / count($vals) : 0.0;
    }

    /** Money collected ÷ ticket face value over the last 30 known days. */
    private function scale(array $current, array $hist, int $m0, int $d): float
    {
        $money = 0.0;
        $face = 0.0;
        for ($i = max(0, $d - 30); $i < $d; $i++) {
            $money += (float) ($current[$i] ?? 0);
            $face += $this->faceOn($m0 + $i, false);
        }
        $missing = 30 - min(30, $d);
        $prev = $hist['recent'][0] ?? [];
        $pLen = count($prev);
        for ($j = max(0, $pLen - $missing); $j < $pLen; $j++) {
            $money += (float) ($prev[$j] ?? 0);
            $face += $this->faceOn($m0 - $pLen + $j, true);
        }

        return $face > 0 ? max(0.5, min(2.0, $money / $face)) : 1.0;
    }

    private function faceOn(int $day, bool $allSources): float
    {
        $src = $allSources ? $this->all : $this->excl;
        $sum = 0.0;
        foreach ($this->activeOn($day) as $eid) {
            $sum += $src[$eid][$day] ?? 0;
        }

        return $sum;
    }

    /** Events with a sale on that day (index built lazily). */
    private function activeOn(int $day): array
    {
        if (!isset($this->active['day'])) {
            $idx = [];
            foreach ($this->all as $eid => $byDay) {
                foreach ($byDay as $t => $_) {
                    $idx[$t][] = $eid;
                }
            }
            $this->active['day'] = $idx;
        }

        return $this->active['day'][$day] ?? [];
    }

    /** Events that sold something in the 28 days before the month or during it. */
    private function activeEvents(int $m0, int $days): array
    {
        if (isset($this->active[$m0])) {
            return $this->active[$m0];
        }
        $ids = [];
        foreach ($this->all as $eid => $byDay) {
            foreach ($byDay as $t => $_) {
                if ($t >= $m0 - 28 && $t < $m0 + $days) {
                    $ids[] = $eid;
                    break;
                }
            }
        }

        return $this->active[$m0] = $ids;
    }

    /** @return array{start: ?int, end: ?int} */
    private static function eventDates(object $e): array
    {
        $start = null;
        $end = null;
        if ($e->duration_mode === 'range' && $e->range_start_date) {
            $start = self::dayNum(substr((string) $e->range_start_date, 0, 10));
            $end = $e->range_end_date ? self::dayNum(substr((string) $e->range_end_date, 0, 10)) : $start;
        } else {
            $slots = is_string($e->multi_slots) ? json_decode($e->multi_slots, true) : null;
            $slotDays = [];
            foreach (is_array($slots) ? $slots : [] as $s) {
                if (!empty($s['date'])) {
                    $slotDays[] = self::dayNum(substr((string) $s['date'], 0, 10));
                }
            }
            if ($slotDays) {
                $start = min($slotDays);
                $end = max($slotDays);
            } elseif ($e->event_date) {
                $start = self::dayNum(substr((string) $e->event_date, 0, 10));
                $end = $start;
            }
        }

        return ['start' => $start, 'end' => $end];
    }

    private static function dayNum(string $ymd): int
    {
        return intdiv((int) strtotime($ymd . ' 00:00:00 UTC'), 86400);
    }
}
