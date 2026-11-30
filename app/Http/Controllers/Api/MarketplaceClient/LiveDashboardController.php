<?php

namespace App\Http\Controllers\Api\MarketplaceClient;

use App\Models\Event;
use App\Models\MarketplaceCustomer;
use App\Models\Order;
use App\Models\Ticket;
use App\Support\TestPos;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Live sales screen of a marketplace (ex. ambilet.ro/live/).
 *
 * Read-only. Off until LIVE_DASHBOARD_TOKEN is set in .env; the site must then send the
 * same token in X-Live-Token, on top of its API key. Whitelabel keys never get in.
 *
 * Figures use the same rules as the marketplace Dashboard ("Total vânzări", "Bilete vândute",
 * "Clienți noi"): orders by created_at, linked to the marketplace directly or through its events,
 * without test orders and imports. The Dashboard refreshes about every 10 minutes, this every 10 s.
 *
 * ?period = today | 7d | month (default) | 48h
 */
class LiveDashboardController extends BaseController
{
    private const PAID = ['paid', 'confirmed', 'completed'];
    private const SKIP_SOURCES = ['test_order', 'pos_test', 'external_import', 'legacy_import'];
    private const TICKET_SKIP_SOURCES = ['external_import', 'test_order', 'pos_test'];
    private const POS_SOURCES = ['pos_app', 'venue_owner_pos', 'pos'];
    private const PERIODS = ['today', '7d', 'month', '48h'];
    private const TZ = 'Europe/Bucharest';
    private const MONTHS = [1 => 'ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie', 'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie'];
    private const DAYS = [1 => 'luni', 'marți', 'miercuri', 'joi', 'vineri', 'sâmbătă', 'duminică'];
    private const DAYS_ART = [1 => 'lunea', 'marțea', 'miercurea', 'joia', 'vinerea', 'sâmbăta', 'duminica'];

    public function feed(Request $request): JsonResponse
    {
        $token = (string) config('services.live_dashboard.token');
        if ($token === '' || $request->attributes->get('whitelabel_organizer_id')) {
            abort(404);
        }
        if (!hash_equals($token, (string) $request->header('X-Live-Token'))) {
            return $this->error('Unauthorized', 401);
        }

        $client = $this->requireClient($request);
        $period = in_array($request->query('period'), self::PERIODS, true) ? $request->query('period') : 'month';

        $data = Cache::remember("live_dashboard.v2.{$client->id}.{$period}", 10, fn () => $this->build($client->id, $period));

        return response()->json($data);
    }

    /* ---------------- scopes (same as the marketplace Dashboard) ---------------- */

    private function orders(int $clientId)
    {
        $events = fn ($sub) => $sub->select('id')->from('events')->where('marketplace_client_id', $clientId);

        return Order::query()
            ->where(function ($q) use ($clientId, $events) {
                $q->where('orders.marketplace_client_id', $clientId)
                    ->orWhereIn('orders.marketplace_event_id', $events)
                    ->orWhereIn('orders.event_id', $events);
            })
            ->whereIn('orders.status', self::PAID)
            ->whereNotIn('orders.source', self::SKIP_SOURCES);
    }

    private function tickets(int $clientId, CarbonImmutable $from, CarbonImmutable $to)
    {
        return Ticket::query()
            ->join('ticket_types', 'tickets.ticket_type_id', '=', 'ticket_types.id')
            ->join('events', 'ticket_types.event_id', '=', 'events.id')
            ->where('events.marketplace_client_id', $clientId)
            ->whereIn('tickets.status', ['valid', 'used'])
            ->whereBetween('tickets.created_at', [$from->utc(), $to->utc()])
            ->whereRaw(TestPos::notTypeSql('ticket_types'))
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))->from('orders')
                    ->whereColumn('orders.id', 'tickets.order_id')
                    ->whereNotIn('orders.source', self::TICKET_SKIP_SOURCES);
            });
    }

    private function newCustomers(int $clientId)
    {
        return MarketplaceCustomer::query()
            ->where('marketplace_customers.marketplace_client_id', $clientId)
            ->whereExists(function ($q) use ($clientId) {
                $q->select(DB::raw(1))->from('orders')
                    ->whereColumn('orders.marketplace_customer_id', 'marketplace_customers.id')
                    ->where('orders.source', '!=', 'external_import')
                    ->where('orders.marketplace_client_id', $clientId);
            });
    }

    private function revenue(int $clientId, CarbonImmutable $from, CarbonImmutable $to): float
    {
        return (float) $this->orders($clientId)->whereBetween('orders.created_at', [$from->utc(), $to->utc()])->sum('orders.total');
    }

    /** Sums per bucket; $edges are bucket limits (n+1 values). $counts gets the orders per bucket. */
    private function buckets(int $clientId, array $edges, ?array &$counts = null): array
    {
        $out = array_fill(0, count($edges) - 1, 0.0);
        $counts = array_fill(0, count($edges) - 1, 0);
        $limits = array_map(fn ($e) => $e->getTimestamp(), $edges);
        $rows = $this->orders($clientId)
            ->whereBetween('orders.created_at', [$edges[0]->utc(), end($edges)->utc()])
            ->orderBy('orders.created_at')
            ->toBase()->select(['orders.created_at', 'orders.total'])->cursor();
        $i = 0;
        foreach ($rows as $r) {
            $ts = CarbonImmutable::parse($r->created_at, 'UTC')->getTimestamp();
            while ($i < count($out) - 1 && $ts >= $limits[$i + 1]) {
                $i++;
            }
            $out[$i] += (float) $r->total;
            $counts[$i]++;
        }

        return $out;
    }

    private static function pct(float $a, float $b): ?float
    {
        return $b > 0 ? round(($a / $b - 1) * 100, 1) : null;
    }

    private static function cumulative(array $a): array
    {
        $s = 0;

        return array_map(function ($v) use (&$s) { $s += $v; return round($s, 2); }, $a);
    }

    /* ---------------- periods ---------------- */

    private function window(string $period, CarbonImmutable $now): array
    {
        $y = $now->year - 1;
        switch ($period) {
            case 'today':
                $start = $now->startOfDay();
                return [
                    'start' => $start, 'unit' => 'hour', 'n' => 24,
                    'prevStart' => $start->subWeek(), 'prevEnd' => $now->subWeek(), 'prevN' => 24,
                    'label' => 'Azi', 'hero' => 'Vânzări azi',
                    'cmp' => 'față de '.self::DAYS_ART[$now->dayOfWeekIso].' trecută',
                    'nowLabel' => 'azi', 'prevLabel' => self::DAYS_ART[$now->dayOfWeekIso].' trecută',
                    'yoy' => 'față de '.$now->day.' '.self::MONTHS[$now->month].' '.$y,
                ];
            case '7d':
                $start = $now->startOfDay()->subDays(6);
                return [
                    'start' => $start, 'unit' => 'day', 'n' => 7,
                    'prevStart' => $start->subDays(7), 'prevEnd' => $now->subDays(7), 'prevN' => 7,
                    'label' => 'ultimele 7 zile', 'hero' => 'Vânzări',
                    'cmp' => 'față de cele 7 zile dinainte', 'nowLabel' => 'ultimele 7 zile', 'prevLabel' => 'cele 7 zile dinainte',
                    'yoy' => 'față de aceleași zile din '.$y,
                ];
            case '48h':
                $start = $now->startOfHour()->subHours(47);
                return [
                    'start' => $start, 'unit' => 'hour', 'n' => 48,
                    'prevStart' => $start->subHours(48), 'prevEnd' => $now->subHours(48), 'prevN' => 48,
                    'label' => 'ultimele 48 de ore', 'hero' => 'Vânzări',
                    'cmp' => 'față de cele 48 de ore dinainte', 'nowLabel' => 'ultimele 48 h', 'prevLabel' => 'cele 48 h dinainte',
                    'yoy' => 'față de aceleași ore din '.$y,
                ];
            default:
                $start = $now->startOfMonth();
                $prevStart = $start->subMonthNoOverflow();
                $elapsed = $now->getTimestamp() - $start->getTimestamp();
                return [
                    'start' => $start, 'unit' => 'day', 'n' => $now->daysInMonth,
                    'prevStart' => $prevStart, 'prevEnd' => $prevStart->addSeconds(min($elapsed, $start->getTimestamp() - $prevStart->getTimestamp())),
                    'prevN' => $prevStart->daysInMonth,
                    'label' => ucfirst(self::MONTHS[$now->month]), 'hero' => 'Total vânzări',
                    'cmp' => 'față de '.self::MONTHS[$prevStart->month],
                    'nowLabel' => ucfirst(self::MONTHS[$now->month]), 'prevLabel' => ucfirst(self::MONTHS[$prevStart->month]),
                    'yoy' => 'față de '.self::MONTHS[$now->month].' '.$y,
                ];
        }
    }

    private function build(int $clientId, string $period): array
    {
        $now = CarbonImmutable::now(self::TZ);
        $w = $this->window($period, $now);
        $start = $w['start'];
        $add = fn (CarbonImmutable $d, int $i) => $w['unit'] === 'hour' ? $d->addHours($i) : $d->addDays($i);

        // totals
        $base = $this->orders($clientId)->whereBetween('orders.created_at', [$start->utc(), $now->utc()]);
        $revenue = (float) (clone $base)->sum('orders.total');
        $orders = (int) (clone $base)->count();
        $tickets = (int) $this->tickets($clientId, $start, $now)->count();
        $newCustomers = (int) $this->newCustomers($clientId)
            ->whereBetween('marketplace_customers.created_at', [$start->utc(), $now->utc()])->count();
        $prevRevenue = $this->revenue($clientId, $w['prevStart'], $w['prevEnd']);
        $pctRev = self::pct($revenue, $prevRevenue);
        $yoyRevenue = $this->revenue($clientId, $start->subYear(), $now->subYear());

        // bars + pace
        $edges = []; for ($i = 0; $i <= $w['n']; $i++) { $edges[] = $add($start, $i); }
        $vals = $this->buckets($clientId, $edges, $cnt);
        $items = []; $elapsed = 0;
        foreach ($vals as $i => $v) {
            $from = $edges[$i];
            $future = $from->greaterThan($now);
            $current = !$future && $edges[$i + 1]->greaterThan($now);
            if (!$future) { $elapsed = $i + 1; }
            $items[] = [
                'label' => $w['unit'] === 'hour' ? $from->format('H:00') : $from->day.' '.mb_substr(self::MONTHS[$from->month], 0, 3),
                'title' => $w['unit'] === 'hour'
                    ? self::DAYS[$from->dayOfWeekIso].', '.$from->format('H:00').'–'.$from->addHour()->format('H:00')
                    : self::DAYS[$from->dayOfWeekIso].', '.$from->day.' '.self::MONTHS[$from->month],
                'value' => $future ? null : round($v, 2), 'orders' => $future ? null : $cnt[$i], 'current' => $current,
            ];
        }
        $axisIdx = [0, intdiv(count($items) - 1, 2), count($items) - 1];
        // on 48 h the hours repeat, so the axis says which day
        $rel = fn (CarbonImmutable $d) => $d->isSameDay($now) ? 'azi' : ($d->isSameDay($now->subDay()) ? 'ieri' : self::DAYS[$d->dayOfWeekIso]);
        $axis = array_map(fn ($i) => $w['unit'] === 'hour' && $w['n'] > 24 ? $rel($edges[$i]).' '.$edges[$i]->format('H:00') : $items[$i]['label'], $axisIdx);
        $pEdges = []; for ($i = 0; $i <= $w['prevN']; $i++) { $pEdges[] = $add($w['prevStart'], $i); }

        // highlight: today (the last 60 minutes on the hourly views) vs the same time last week
        if ($w['unit'] === 'hour') {
            $hl = ['label' => 'Ultima oră', 'from' => $now->subHour(), 'cmp' => 'față de aceeași oră, săpt. trecută'];
        } else {
            $hl = ['label' => 'Azi', 'from' => $now->startOfDay(), 'cmp' => 'față de '.self::DAYS_ART[$now->dayOfWeekIso].' trecută'];
        }
        $hlA = $this->revenue($clientId, $hl['from'], $now);
        $hlB = $this->revenue($clientId, $hl['from']->subWeek(), $now->subWeek());

        return [
            'generatedAt' => $now->toAtomString(),
            'period' => ['key' => $period, 'label' => $w['label'], 'hero' => $w['hero']],
            'totals' => [
                'revenue' => round($revenue, 2), 'orders' => $orders, 'tickets' => $tickets,
                'newCustomers' => $newCustomers, 'aov' => $orders > 0 ? round($revenue / $orders, 2) : 0,
            ],
            'compare' => ['revenue' => round($prevRevenue, 2), 'pct' => $pctRev, 'label' => $w['cmp']],
            'yoy' => ['revenue' => round($yoyRevenue, 2), 'pct' => self::pct($revenue, $yoyRevenue), 'label' => $w['yoy']],
            'highlight' => ['label' => $hl['label'], 'revenue' => round($hlA, 2), 'pct' => self::pct($hlA, $hlB), 'compareLabel' => $hl['cmp']],
            'bars' => ['items' => $items, 'axis' => $axis],
            'pace' => ['current' => self::cumulative(array_slice($vals, 0, $elapsed)), 'previous' => self::cumulative($this->buckets($clientId, $pEdges)),
                'length' => max($w['n'], $w['prevN']), 'pct' => $pctRev, 'compareLabel' => $w['cmp'],
                'nowLabel' => $w['nowLabel'], 'prevLabel' => $w['prevLabel']],
            'topEvents' => $this->topEvents($clientId, $start, $now),
            'channels' => $this->channels($clientId, $start, $now),
            'hours' => Cache::remember("live_dashboard.hours.{$clientId}", 300, fn () => $this->hours($clientId, $now)),
            'points' => $this->points($clientId, $start, $now),
            'events' => $this->recent($clientId),
        ];
    }

    /* ---------------- sections ---------------- */

    /** Top 5 events of the period by revenue, with their tickets. */
    private function topEvents(int $clientId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $eid = 'COALESCE(orders.marketplace_event_id, orders.event_id)';
        $rows = $this->orders($clientId)
            ->whereBetween('orders.created_at', [$from->utc(), $to->utc()])
            ->whereRaw("$eid IS NOT NULL")
            ->toBase()
            ->selectRaw("$eid as id, SUM(orders.total) as revenue, COUNT(*) as orders")
            ->groupByRaw($eid)->orderByDesc('revenue')->limit(5)->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $ids = $rows->pluck('id')->map(fn ($v) => (int) $v)->all();
        $tickets = $this->tickets($clientId, $from, $to)
            ->whereIn('ticket_types.event_id', $ids)
            ->toBase()->selectRaw('ticket_types.event_id as id, COUNT(*) as c')->groupBy('ticket_types.event_id')
            ->pluck('c', 'id');
        $events = Event::with('venue:id,city')->whereIn('id', $ids)->get()->keyBy('id');

        return $rows->map(function ($r) use ($events, $tickets) {
            $e = $events->get((int) $r->id);
            $date = $e?->event_date ? CarbonImmutable::parse($e->event_date) : null;

            return [
                'name' => rescue(fn () => $e?->name, null, false) ?: 'Eveniment',
                'city' => $e?->venue?->city,
                'date' => $date ? $date->day.' '.mb_substr(self::MONTHS[$date->month], 0, 3) : null,
                'revenue' => round((float) $r->revenue, 2), 'orders' => (int) $r->orders,
                'tickets' => (int) ($tickets[$r->id] ?? 0),
            ];
        })->values()->all();
    }

    /** Online / POS / free / invitations, and the card processors of the online sales. */
    private function channels(int $clientId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $grp = "COALESCE(orders.source, ''), COALESCE(orders.payment_processor, ''), COALESCE(orders.payment_status, '')";
        $rows = $this->orders($clientId)
            ->whereBetween('orders.created_at', [$from->utc(), $to->utc()])
            ->toBase()
            ->selectRaw("COALESCE(orders.source, '') as source, COALESCE(orders.payment_processor, '') as processor, COALESCE(orders.payment_status, '') as pstatus, SUM(orders.total) as revenue, COUNT(*) as orders")
            ->groupByRaw($grp)
            ->get();

        $labels = ['online' => 'Online', 'pos' => 'POS', 'free' => 'Gratuit', 'invitation' => 'Invitații'];
        $names = ['netopia' => 'Netopia', 'stripe' => 'Stripe', 'euplatesc' => 'EuPlătesc', 'payu' => 'PayU'];
        $ch = []; $proc = [];
        foreach ($rows as $r) {
            $rev = (float) $r->revenue;
            $key = match (true) {
                in_array($r->source, self::POS_SOURCES, true) => 'pos',
                $r->source === 'invitation' => 'invitation',
                $r->pstatus === 'free' || $r->source === 'marketplace_free' || $rev <= 0 => 'free',
                default => 'online',
            };
            $ch[$key] ??= ['key' => $key, 'label' => $labels[$key], 'revenue' => 0.0, 'orders' => 0];
            $ch[$key]['revenue'] += $rev;
            $ch[$key]['orders'] += (int) $r->orders;
            if ($key === 'online') {
                $p = strtolower((string) $r->processor);
                $label = $names[$p] ?? ($p !== '' ? ucfirst($p) : 'Altele');
                $proc[$label] ??= ['label' => $label, 'revenue' => 0.0, 'orders' => 0];
                $proc[$label]['revenue'] += $rev;
                $proc[$label]['orders'] += (int) $r->orders;
            }
        }
        $fix = function (array $a) {
            $a = array_values($a);
            usort($a, fn ($x, $y) => $y['orders'] <=> $x['orders']);

            return array_map(fn ($x) => ['revenue' => round($x['revenue'], 2)] + $x, $a);
        };

        return ['items' => $fix($ch), 'processors' => $fix($proc)];
    }

    /** Orders per weekday × hour over the last 28 days (local time). */
    private function hours(int $clientId, CarbonImmutable $now): array
    {
        $grid = array_fill(0, 7, array_fill(0, 24, 0));
        $from = $now->startOfDay()->subDays(27);
        $rows = $this->orders($clientId)
            ->whereBetween('orders.created_at', [$from->utc(), $now->utc()])
            ->toBase()->select(['orders.created_at'])->cursor();
        foreach ($rows as $r) {
            $t = CarbonImmutable::parse($r->created_at, 'UTC')->setTimezone(self::TZ);
            $grid[$t->dayOfWeekIso - 1][$t->hour]++;
        }

        return ['days' => array_values(self::DAYS), 'grid' => $grid, 'label' => 'ultimele 28 de zile'];
    }

    /** Cities of the period: buyer's city, otherwise the venue's city. */
    private function points(int $clientId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $cityExpr = "COALESCE(NULLIF(TRIM(mc.city), ''), NULLIF(TRIM(v.city), ''))";

        return $this->orders($clientId)
            ->whereBetween('orders.created_at', [$from->utc(), $to->utc()])
            ->leftJoin('marketplace_customers as mc', 'mc.id', '=', 'orders.marketplace_customer_id')
            ->leftJoin('events as e', 'e.id', '=', 'orders.event_id')
            ->leftJoin('venues as v', 'v.id', '=', 'e.venue_id')
            ->toBase()
            ->selectRaw("$cityExpr as city, COUNT(*) as count")
            ->groupByRaw($cityExpr)
            ->havingRaw("$cityExpr IS NOT NULL")
            ->orderByDesc('count')->limit(300)->get()
            ->map(fn ($r) => ['city' => $r->city, 'count' => (int) $r->count])->all();
    }

    /** Latest 30 sales and new customers, newest first. No names, emails or phones. */
    private function recent(int $clientId): array
    {
        $orders = $this->orders($clientId)
            ->with(['event.venue:id,city', 'marketplaceCustomer:id,city,settings'])
            ->withCount('tickets')
            ->orderByDesc('orders.created_at')->limit(30)
            ->get(['orders.id', 'orders.created_at', 'orders.total', 'orders.event_id', 'orders.marketplace_customer_id']);

        $out = [];
        foreach ($orders as $o) {
            $q = (int) $o->tickets_count;
            $name = rescue(fn () => $o->event?->name, null, false);
            $city = $o->marketplaceCustomer?->city
                ?: data_get($o->marketplaceCustomer?->settings, 'billing_address.city')
                ?: $o->event?->venue?->city;
            $out[] = [
                'id' => 'o'.$o->id, 'ts' => CarbonImmutable::parse($o->created_at, 'UTC')->getTimestamp() * 1000, 'type' => 'sale',
                'amount' => round((float) $o->total, 2), 'qty' => $q,
                'title' => trim(($name ?: 'Comandă').($q ? ' · '.$q.' '.($q === 1 ? 'bilet' : 'bilete') : '')),
                'city' => $city ? trim($city) : null, 'country' => null,
            ];
        }

        $customers = $this->newCustomers($clientId)
            ->orderByDesc('marketplace_customers.created_at')->limit(10)
            ->get(['marketplace_customers.id', 'marketplace_customers.created_at', 'marketplace_customers.city']);
        foreach ($customers as $c) {
            $out[] = [
                'id' => 'c'.$c->id, 'ts' => CarbonImmutable::parse($c->created_at, 'UTC')->getTimestamp() * 1000, 'type' => 'customer',
                'amount' => 0, 'qty' => 0, 'title' => null, 'city' => $c->city ? trim($c->city) : null, 'country' => null,
            ];
        }

        usort($out, fn ($a, $b) => $b['ts'] <=> $a['ts']);

        return array_slice($out, 0, 30);
    }
}
