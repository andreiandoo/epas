<?php

namespace App\Http\Controllers\Api\MarketplaceClient;

use App\Models\MarketplaceCustomer;
use App\Models\Order;
use App\Support\TestPos;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Live sales screen of a marketplace (ex. ambilet.ro/live/): month totals, sales per day,
 * pace vs last month, cities and the latest orders / new customers.
 *
 * Read-only. Off until LIVE_DASHBOARD_TOKEN is set in .env; the site must then send the
 * same token in X-Live-Token, on top of its API key. Whitelabel keys never get in.
 * Same "sold" rule as the Incomes page: status paid/confirmed/completed, by paid_at,
 * without test orders and imports.
 */
class LiveDashboardController extends BaseController
{
    private const PAID = ['paid', 'confirmed', 'completed'];
    private const SKIP_SOURCES = ['external_import', 'legacy_import'];
    private const TZ = 'Europe/Bucharest';
    private const MONTHS = [1 => 'ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie', 'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie'];
    private const DAYS = [1 => 'lunea', 'marțea', 'miercurea', 'joia', 'vinerea', 'sâmbăta', 'duminica'];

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

        $data = Cache::remember("live_dashboard.{$client->id}", 10, fn () => $this->build($client->id));

        return response()->json($data);
    }

    private function orders(int $clientId)
    {
        return Order::query()
            ->where('orders.marketplace_client_id', $clientId)
            ->whereIn('orders.status', self::PAID)
            ->where(function ($q) {
                $q->whereNull('orders.source')
                    ->orWhereNotIn('orders.source', array_merge(TestPos::ORDER_SOURCES, self::SKIP_SOURCES));
            });
    }

    private function revenue(int $clientId, CarbonImmutable $from, CarbonImmutable $to): float
    {
        return (float) $this->orders($clientId)->whereBetween('orders.paid_at', [$from->utc(), $to->utc()])->sum('orders.total');
    }

    /** Sum of totals per bucket; $edges are bucket limits (n+1 values) in local time. $counts gets the orders per bucket. */
    private function buckets(int $clientId, array $edges, ?array &$counts = null): array
    {
        $out = array_fill(0, count($edges) - 1, 0.0);
        $counts = array_fill(0, count($edges) - 1, 0);
        $limits = array_map(fn ($e) => $e->getTimestamp(), $edges);
        $rows = $this->orders($clientId)
            ->whereBetween('orders.paid_at', [$edges[0]->utc(), end($edges)->utc()])
            ->orderBy('orders.paid_at')
            ->toBase()->select(['orders.paid_at', 'orders.total'])->cursor();
        $i = 0;
        foreach ($rows as $r) {
            $ts = CarbonImmutable::parse($r->paid_at, 'UTC')->getTimestamp();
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

    /** New customers = accounts with a password, or buyers created at checkout who already paid. */
    private function newCustomers(int $clientId)
    {
        return MarketplaceCustomer::query()
            ->where('marketplace_customers.marketplace_client_id', $clientId)
            ->where(function ($q) {
                $q->whereNotNull('marketplace_customers.password')
                    ->orWhereExists(function ($sub) {
                        $sub->select(DB::raw(1))->from('orders')
                            ->whereColumn('orders.marketplace_customer_id', 'marketplace_customers.id')
                            ->whereIn('orders.status', self::PAID);
                    });
            });
    }

    private function build(int $clientId): array
    {
        $now = CarbonImmutable::now(self::TZ);
        $start = $now->startOfMonth();
        $prevStart = $start->subMonthNoOverflow();
        $prevSameEnd = $prevStart->addSeconds(min($now->getTimestamp() - $start->getTimestamp(), $start->getTimestamp() - $prevStart->getTimestamp()));
        $dim = $now->daysInMonth; $pdim = $prevStart->daysInMonth; $day = $now->day;
        $m = $now->month; $pm = $prevStart->month;
        $mAbbr = mb_substr(self::MONTHS[$m], 0, 3);

        // totals for the month
        $base = $this->orders($clientId)->whereBetween('orders.paid_at', [$start->utc(), $now->utc()]);
        $revenue = (float) (clone $base)->sum('orders.total');
        $orders = (int) (clone $base)->count();
        $tickets = (int) TestPos::excludeTickets(
            DB::table('tickets')->whereIn('order_id', (clone $base)->select('orders.id'))
        )->count();
        $newCustomers = (int) $this->newCustomers($clientId)
            ->whereBetween('marketplace_customers.created_at', [$start->utc(), $now->utc()])->count();
        $prevRevenue = $this->revenue($clientId, $prevStart, $prevSameEnd);
        $pctRev = self::pct($revenue, $prevRevenue);
        $cmpLabel = 'față de '.self::MONTHS[$pm];

        // per day, this month and last month
        $edges = []; for ($d = 0; $d <= $dim; $d++) { $edges[] = $start->addDays($d); }
        $vals = $this->buckets($clientId, $edges, $dayOrders);
        $items = [];
        foreach ($vals as $i => $v) {
            $items[] = ['label' => ($i + 1)." $mAbbr", 'date' => $edges[$i]->toDateString(),
                'value' => $i + 1 <= $day ? round($v, 2) : null, 'orders' => $i + 1 <= $day ? $dayOrders[$i] : null, 'current' => $i + 1 === $day];
        }
        $pEdges = []; for ($d = 0; $d <= $pdim; $d++) { $pEdges[] = $prevStart->addDays($d); }

        // today vs the same weekday last week, up to the same hour
        $today = $now->startOfDay();
        $hlA = $this->revenue($clientId, $today, $now);
        $hlB = $this->revenue($clientId, $today->subWeek(), $now->subWeek());

        // cities: buyer's city, otherwise the venue's city
        $cityExpr = "COALESCE(NULLIF(TRIM(mc.city), ''), NULLIF(TRIM(v.city), ''))";
        $points = $this->orders($clientId)
            ->whereBetween('orders.paid_at', [$start->utc(), $now->utc()])
            ->leftJoin('marketplace_customers as mc', 'mc.id', '=', 'orders.marketplace_customer_id')
            ->leftJoin('events as e', 'e.id', '=', 'orders.event_id')
            ->leftJoin('venues as v', 'v.id', '=', 'e.venue_id')
            ->toBase()
            ->selectRaw("$cityExpr as city, COUNT(*) as count")
            ->groupByRaw($cityExpr)
            ->havingRaw("$cityExpr IS NOT NULL")
            ->orderByDesc('count')->limit(300)->get()
            ->map(fn ($r) => ['city' => $r->city, 'count' => (int) $r->count])->all();

        return [
            'generatedAt' => $now->toAtomString(),
            'period' => ['label' => ucfirst(self::MONTHS[$m]), 'mode' => 'month'],
            'totals' => [
                'revenue' => round($revenue, 2), 'orders' => $orders, 'tickets' => $tickets,
                'newCustomers' => $newCustomers, 'aov' => $orders > 0 ? round($revenue / $orders, 2) : 0,
            ],
            'compare' => ['revenue' => round($prevRevenue, 2), 'pct' => $pctRev, 'label' => $cmpLabel],
            'highlight' => ['label' => 'Azi', 'revenue' => round($hlA, 2), 'pct' => self::pct($hlA, $hlB),
                'compareLabel' => 'față de '.self::DAYS[$now->dayOfWeekIso].' trecută'],
            'bars' => ['items' => $items, 'axis' => ["1 $mAbbr", ceil($dim / 2)." $mAbbr", "$dim $mAbbr"]],
            'pace' => ['current' => self::cumulative(array_slice($vals, 0, $day)), 'previous' => self::cumulative($this->buckets($clientId, $pEdges)),
                'length' => max($dim, $pdim), 'pct' => $pctRev, 'compareLabel' => $cmpLabel,
                'nowLabel' => ucfirst(self::MONTHS[$m]), 'prevLabel' => ucfirst(self::MONTHS[$pm])],
            'points' => $points,
            'events' => $this->recent($clientId),
        ];
    }

    /** Latest 30 sales and new customers, newest first. No names, emails or phones. */
    private function recent(int $clientId): array
    {
        $orders = $this->orders($clientId)
            ->whereNotNull('orders.paid_at')
            ->with(['event.venue:id,city', 'marketplaceCustomer:id,city,settings'])
            ->withCount('tickets')
            ->orderByDesc('orders.paid_at')->limit(30)
            ->get(['orders.id', 'orders.paid_at', 'orders.total', 'orders.event_id', 'orders.marketplace_customer_id']);

        $out = [];
        foreach ($orders as $o) {
            $q = (int) $o->tickets_count;
            $name = rescue(fn () => $o->event?->name, null, false);
            $city = $o->marketplaceCustomer?->city
                ?: data_get($o->marketplaceCustomer?->settings, 'billing_address.city')
                ?: $o->event?->venue?->city;
            $out[] = [
                'id' => 'o'.$o->id, 'ts' => CarbonImmutable::parse($o->paid_at, 'UTC')->getTimestamp() * 1000, 'type' => 'sale',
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
                'amount' => 0, 'qty' => 0, 'title' => 'Cont nou', 'city' => $c->city ? trim($c->city) : null, 'country' => null,
            ];
        }

        usort($out, fn ($a, $b) => $b['ts'] <=> $a['ts']);

        return array_slice($out, 0, 30);
    }
}
