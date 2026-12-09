<?php

namespace App\Http\Controllers\Api\MarketplaceClient\Organizer;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\Event;
use App\Models\MarketplaceEvent;
use App\Models\MarketplaceOrganizer;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DashboardController extends BaseController
{
    /**
     * Get dashboard overview
     */
    public function index(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $fromDate = $request->input('from_date', now()->startOfMonth()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());

        // Events stats - use Event model directly
        $eventsBaseQuery = Event::where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id);

        $totalEvents = (clone $eventsBaseQuery)->count();
        $publishedEvents = (clone $eventsBaseQuery)->where('is_published', true)->count();
        $upcomingEventsQuery = (clone $eventsBaseQuery)
            ->where('is_published', true)
            ->where('event_date', '>=', now());
        // "În derulare" — same rule as the sidebar counter (Event::isOngoing);
        // `event_date >= now()` dropped today's events and running ranges.
        $upcomingEvents = (clone $eventsBaseQuery)
            ->with('marketplaceClient')
            ->get()
            ->filter(fn (Event $e) => $e->isOngoing())
            ->count();

        // Get list of upcoming events with details
        $eventsList = (clone $upcomingEventsQuery)
            ->orderBy('event_date')
            ->limit(10)
            ->withCount(['tickets as tickets_sold' => function ($q) use ($organizer) {
                \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id');
                $q->whereHas('order', fn ($oq) => $oq->whereIn('status', ['paid', 'completed'])
                    ->where('marketplace_organizer_id', $organizer->id));
            }])
            ->with(['marketplaceCity', 'venue'])
            ->get()
            ->map(function ($event) {
                // Get city from marketplaceCity (translatable) or venue
                $venueCity = $event->marketplaceCity?->getLocalizedName('ro') ?? $event->venue?->city ?? null;

                return [
                    'id' => $event->id,
                    'title' => $event->name,
                    'name' => $event->name,
                    'slug' => $event->slug,
                    'image' => $event->poster_url ?? $event->cover_image_url,
                    'start_date' => $event->event_date?->toDateString(),
                    'starts_at' => $event->event_date?->toIso8601String(),
                    'venue' => $event->venue_name,
                    'venue_city' => $venueCity,
                    'tickets_sold' => $event->tickets_sold ?? 0,
                    'tickets_total' => $event->ticketTypes()->whereRaw(\App\Support\TestPos::notTypeSql('ticket_types'))->where('quota_total', '<', 0)->exists() ? -1 : ($event->ticketTypes()->whereRaw(\App\Support\TestPos::notTypeSql('ticket_types'))->sum('quota_total') ?: 100),
                    // Total sales (all-time) for this event — canonical cached
                    // number shared with the admin sales page / reports.
                    'revenue' => (float) $event->total_revenue,
                    'tickets_total_sold' => (int) $event->total_tickets_sold,
                    'currency' => $event->currency ?? 'RON',
                    'status' => $event->is_published ? 'published' : 'draft',
                ];
            });

        // Orders in period
        $orders = Order::where('marketplace_organizer_id', $organizer->id)
            ->whereBetween('created_at', [$fromDate, $toDate . ' 23:59:59']);

        $completedOrders = (clone $orders)->whereIn('status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('source', \App\Support\TestPos::ORDER_SOURCES);

        $commissionRate = $organizer->getEffectiveCommissionRate();
        $grossRevenue = (float) (clone $completedOrders)->sum('total');
        $commissionAmount = round($grossRevenue * $commissionRate / 100, 2);
        $netRevenue = $grossRevenue - $commissionAmount;

        // Count only valid/used tickets (not cancelled tickets on valid orders)
        $ticketsSold = \App\Models\Ticket::whereHas('order', function ($q) use ($organizer, $fromDate, $toDate) {
            $q->where('marketplace_organizer_id', $organizer->id)
              ->whereIn('status', ['paid', 'confirmed', 'completed'])
              ->whereNotIn('source', \App\Support\TestPos::ORDER_SOURCES)
              ->whereBetween('created_at', [$fromDate, $toDate . ' 23:59:59']);
        })->whereNotIn('status', ['cancelled', 'refunded', 'void'])
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
            ->count();

        // Order status breakdown
        $allOrdersInPeriod = (clone $orders)->whereNotIn('source', \App\Support\TestPos::ORDER_SOURCES);
        $orderBreakdown = [
            'paid' => (clone $allOrdersInPeriod)->whereIn('status', ['paid', 'confirmed', 'completed'])->count(),
            'pending' => (clone $allOrdersInPeriod)->where('status', 'pending')->count(),
            'failed' => (clone $allOrdersInPeriod)->where('status', 'failed')->count(),
            'cancelled' => (clone $allOrdersInPeriod)->where('status', 'cancelled')->count(),
            'expired' => (clone $allOrdersInPeriod)->where('status', 'expired')->count(),
            'refunded' => (clone $allOrdersInPeriod)->whereIn('status', ['refunded', 'partially_refunded'])->count(),
        ];

        // Weekly sales (last 7 days)
        $weeklySales = Order::where('marketplace_organizer_id', $organizer->id)
            ->whereIn('status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('source', \App\Support\TestPos::ORDER_SOURCES)
            ->where('created_at', '>=', now()->subDays(7))
            ->withCount('tickets')
            ->get()
            ->sum('tickets_count');

        // ---- All-time KPIs for the redesigned dashboard header ----
        // The header used to sum the ONGOING events' cached figures, so it
        // disagreed with /organizator/sold on principle: different scope AND a
        // different formula (Order::sum('total') with a flat commission %, which
        // includes commission and extras). total_sales here is the very same net
        // the sold page shows, so the two pages finally state the same number.
        // Recalculat pe tot istoricul e lent la organizatorii mari (trecea de limita
        // proxy-ului și pagina rămânea pe cifre parțiale), așa că se ține 5 minute.
        // Cache-ul se golește la orice comandă, eveniment sau tip de bilet al lui.
        $allTime = \Illuminate\Support\Facades\Cache::remember(
            \App\Support\Marketplace\OrganizerStatsCache::dashboardKpisKey($organizer->id),
            300,
            fn () => $this->allTimeKpis($organizer, $eventsBaseQuery)
        );

        return $this->success([
            'period' => [
                'from' => $fromDate,
                'to' => $toDate,
            ],
            'all_time' => $allTime + ['ongoing_events' => $upcomingEvents],
            // Structured data
            'events' => [
                'total' => $totalEvents,
                'published' => $publishedEvents,
                'upcoming' => $upcomingEvents,
                'pending_review' => (clone $eventsBaseQuery)->where('is_published', false)->where('is_cancelled', false)->count(),
            ],
            'sales' => [
                'total_orders' => (clone $orders)->count(),
                'completed_orders' => (clone $completedOrders)->count(),
                'tickets_sold' => $ticketsSold,
                'gross_revenue' => $grossRevenue,
                'commission_rate' => $commissionRate,
                'commission_amount' => $commissionAmount,
                'net_revenue' => $netRevenue,
                'order_breakdown' => $orderBreakdown,
            ],
            'account' => [
                'status' => $organizer->status,
                'is_verified' => $organizer->isVerified(),
                'has_payout_details' => !empty($organizer->payout_details),
            ],
            'balance' => [
                'available' => (float) $organizer->available_balance,
                'pending' => (float) $organizer->pending_balance,
                'total_paid_out' => (float) $organizer->total_paid_out,
                'can_request_payout' => $organizer->hasMinimumPayoutBalance()
                    && !$organizer->hasPendingPayout()
                    && !empty($organizer->payout_details),
            ],
            // Flattened fields for frontend compatibility
            'active_events' => $upcomingEvents,
            'tickets_sold' => $ticketsSold,
            'revenue_month' => $grossRevenue,
            'weekly_sales' => $weeklySales,
            'events_list' => $eventsList,
        ]);
    }

    /** @return array{total_sales: float, tickets_sold: int, views: int} */
    protected function allTimeKpis(MarketplaceOrganizer $organizer, $eventsBaseQuery): array
    {
        $allEventIds = (clone $eventsBaseQuery)->pluck('id');

        $allTimeTickets = $allEventIds->isEmpty() ? 0 : \App\Models\Ticket::where(function ($q) use ($allEventIds) {
                $q->whereIn('event_id', $allEventIds)
                  ->orWhereIn('marketplace_event_id', $allEventIds);
            })
            ->whereIn('status', ['valid', 'used'])
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
            ->count();

        $allTimeViews = 0;
        try {
            if ($allEventIds->isNotEmpty()) {
                $allTimeViews = (int) \App\Models\Platform\CoreCustomerEvent::where('event_type', 'page_view')
                    ->where(function ($q) use ($allEventIds) {
                        $q->whereIn('event_id', $allEventIds)
                          ->orWhereIn('marketplace_event_id', $allEventIds);
                    })
                    ->count();
            }
        } catch (\Throwable $e) {
            // tracking table/columns missing — same fallback as analyticsTimeline
        }

        return [
            'total_sales' => (float) $organizer->deriveBalances(includePos: true)['net'],
            'tickets_sold' => (int) $allTimeTickets,
            'views' => (int) $allTimeViews,
        ];
    }

    /**
     * Get sales timeline
     */
    public function salesTimeline(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $fromDate = $request->input('from_date', now()->startOfMonth()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());
        $groupBy = $request->input('group_by', 'day');

        $isPgsql = DB::getDriverName() === 'pgsql';
        $dateFormat = match ($groupBy) {
            'week' => $isPgsql ? 'IYYY-IW' : '%Y-%u',
            'month' => $isPgsql ? 'YYYY-MM' : '%Y-%m',
            default => $isPgsql ? 'YYYY-MM-DD' : '%Y-%m-%d',
        };
        $periodExpr = $isPgsql ? "TO_CHAR(created_at, '{$dateFormat}')" : "DATE_FORMAT(created_at, '{$dateFormat}')";

        $sales = Order::where('marketplace_organizer_id', $organizer->id)
            ->whereIn('status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('source', \App\Support\TestPos::ORDER_SOURCES)
            ->whereBetween('created_at', [$fromDate, $toDate . ' 23:59:59'])
            ->selectRaw("{$periodExpr} as period")
            ->selectRaw('COUNT(*) as orders')
            ->selectRaw('SUM(total) as revenue')
            ->groupBy('period')
            ->orderBy('period')
            ->get();

        return $this->success([
            'period' => [
                'from' => $fromDate,
                'to' => $toDate,
                'group_by' => $groupBy,
            ],
            'timeline' => $sales,
        ]);
    }

    /**
     * Aggregated per-day performance across ALL of the organizer's events, for
     * the new dashboard chart (mirrors the single-event "Performanță vânzări"
     * chart but summed over every event). Returns REAL daily gross revenue,
     * valid-ticket count, and page views (from the event_analytics_daily
     * rollup). Views default to 0 if the rollup isn't available.
     */
    public function analyticsTimeline(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $tz = 'Europe/Bucharest';

        // Either a preset window (days=7/30/90) or an explicit from/to range, so
        // the dashboard's "Personalizat" picker can ask for any period. The range
        // is still capped at 365 days — the response carries one point per day.
        $fromInput = $request->input('from');
        $toInput = $request->input('to');
        if ($fromInput && $toInput) {
            $from = Carbon::parse($fromInput, $tz)->startOfDay();
            $to = Carbon::parse($toInput, $tz)->endOfDay();
            if ($from->gt($to)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }
            $days = min(365, max(1, $from->diffInDays($to) + 1));
            $to = $from->copy()->addDays($days - 1)->endOfDay();
        } else {
            $days = max(1, min((int) $request->input('days', 30), 365));
            $from = Carbon::now($tz)->subDays($days - 1)->startOfDay();
            $to = Carbon::now($tz)->endOfDay();
        }
        $fromUtc = $from->copy()->utc();
        $toUtc = $to->copy()->utc();

        $isPgsql = DB::getDriverName() === 'pgsql';
        $dayExpr = fn (string $col) => $isPgsql
            ? "TO_CHAR({$col} AT TIME ZONE 'UTC' AT TIME ZONE '{$tz}', 'YYYY-MM-DD')"
            : "DATE_FORMAT({$col}, '%Y-%m-%d')";

        // NB: no daily orders.total aggregate any more. It was gross (commission
        // and extras included) and filtered on orders.marketplace_organizer_id,
        // so it silently dropped orders holding this organizer's tickets without
        // that column — 14,389 lei of them on organizer 586. Revenue is now
        // derived from the same net the headline reports; see below.
        $eventIds = Event::where('marketplace_organizer_id', $organizer->id)->pluck('id');

        // Daily issued tickets across all events — counted by event (so it
        // includes invitations, which have no order) to reflect real daily
        // activity even for invitation-heavy organizers.
        $ticketRows = collect();
        if ($eventIds->isNotEmpty()) {
            $ticketAgg = DB::table('tickets as t')
                ->where(function ($q) use ($eventIds) {
                    $q->whereIn('t.event_id', $eventIds)
                      ->orWhereIn('t.marketplace_event_id', $eventIds);
                })
                ->whereIn('t.status', ['valid', 'used'])
                ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 't.ticket_type_id'))
                ->whereBetween('t.created_at', [$fromUtc, $toUtc])
                ->selectRaw($dayExpr('t.created_at') . ' as d')
                ->selectRaw('COUNT(*) as tickets')
                ->groupBy('d')
                ->get();

            $counts = [];
            foreach ($ticketAgg as $agg) {
                $counts[$agg->d] = (int) $agg->tickets;
            }
            $ticketRows = collect($counts);
        }

        // Daily page views straight from the raw event stream — same source and
        // filter as the single-event analytics endpoint (page_view events keyed
        // by event_id/marketplace_event_id), grouped by occurred_at per day.
        $viewsByDay = [];
        try {
            if ($eventIds->isNotEmpty()) {
                $viewRows = \App\Models\Platform\CoreCustomerEvent::where('event_type', 'page_view')
                    ->where(function ($q) use ($eventIds) {
                        $q->whereIn('event_id', $eventIds)
                          ->orWhereIn('marketplace_event_id', $eventIds);
                    })
                    ->whereBetween('occurred_at', [$fromUtc, $toUtc])
                    ->selectRaw($dayExpr('occurred_at') . ' as d')
                    ->selectRaw('COUNT(*) as views')
                    ->groupBy('d')
                    ->pluck('views', 'd');
                foreach ($viewRows as $k => $v) {
                    $viewsByDay[substr((string) $k, 0, 10)] = (int) $v;
                }
            }
        } catch (\Throwable $e) {
            // tracking table/columns missing — leave views at 0
        }

        $months = ['Ian', 'Feb', 'Mar', 'Apr', 'Mai', 'Iun', 'Iul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $labels = [];
        $rawDates = [];
        $revenue = [];
        $tickets = [];
        $views = [];
        $cursor = $from->copy();
        for ($i = 0; $i < $days; $i++) {
            $key = $cursor->format('Y-m-d');
            $rawDates[] = $key;
            $labels[] = $cursor->day . ' ' . $months[$cursor->month - 1];
            // $revenue is filled after the loop — see the net distribution below.
            $tickets[] = (int) ($ticketRows[$key] ?? 0);
            $views[] = (int) ($viewsByDay[$key] ?? 0);
            $cursor->addDay();
        }

        // Exact net for the selected window — the same formula as the all-time
        // KPI and /organizator/sold, just time-boxed, so a period covering every
        // sale reports the same figure as the card.
        //
        // The per-day `revenue` series below CANNOT be used for this: it sums
        // orders.total filtered on orders.marketplace_organizer_id, which is
        // (a) gross — commission and extras included — and (b) blind to orders
        // that carry this organizer's tickets without that column set. On
        // organizer 586 it reported 79,470 against a real net of 87,560, while
        // the same orders reached via tickets came to 93,859. The series stays
        // as-is for the shape of the trend; the headline uses this.
        $breakdownService = app(\App\Services\Marketplace\SalesBreakdownService::class);
        $revenueNet = 0.0;
        $netByDay = [];
        // Doar evenimentele cu bilete pe comenzi din perioadă (sau invitații emise în
        // perioadă); celelalte dau net 0, iar a le calcula pe toate făcea cererea să
        // cadă la organizatorii cu mult istoric. Fereastra e lărgită cu o zi pe fiecare
        // parte, ca să nu scape nimic din cauza fusului orar.
        $activeEventIds = collect();
        if ($eventIds->isNotEmpty()) {
            $winFrom = $from->copy()->subDay()->startOfDay()->utc();
            $winTo = $to->copy()->addDay()->endOfDay()->utc();
            $activeEventIds = DB::table('tickets as t')
                ->leftJoin('orders as o', 'o.id', '=', 't.order_id')
                ->where(function ($q) use ($eventIds) {
                    $q->whereIn('t.event_id', $eventIds)
                      ->orWhereIn('t.marketplace_event_id', $eventIds);
                })
                ->where(function ($q) use ($winFrom, $winTo) {
                    $q->where(fn ($w) => $w->whereNotNull('t.order_id')->whereBetween('o.created_at', [$winFrom, $winTo]))
                      ->orWhere(fn ($w) => $w->whereNull('t.order_id')->whereBetween('t.created_at', [$winFrom, $winTo]));
                })
                ->distinct()
                ->get(['t.event_id', 't.marketplace_event_id'])
                ->flatMap(fn ($r) => [(int) $r->event_id, (int) $r->marketplace_event_id])
                ->filter()
                ->unique()
                ->intersect($eventIds->map(fn ($id) => (int) $id))
                ->values();
        }
        foreach (Event::whereIn('id', $activeEventIds)->get() as $periodEvent) {
            $settled = \App\Models\MarketplacePayout::eventHasLegacySettlement($periodEvent->id);
            $periodBreakdown = $breakdownService->build(
                $periodEvent,
                $from->copy(),
                $to->copy(),
                excludeLegacyImport: !$settled
            );
            $revenueNet += (float) ($periodBreakdown['total_net'] ?? 0);

            // Exact per-day net, accumulated by the service inside the very loop
            // that produced total_net. An order falls entirely in one day and its
            // allocation depends only on itself, so the net is additive per day —
            // which is why this needs no extra pass. Nothing here is estimated or
            // spread proportionally.
            foreach (($periodBreakdown['net_by_day'] ?? []) as $day => $dayNet) {
                $netByDay[$day] = ($netByDay[$day] ?? 0.0) + (float) $dayNet;
            }
        }
        $revenueNet = round($revenueNet, 2);

        $revenue = array_map(fn ($key) => round($netByDay[$key] ?? 0.0, 2), $rawDates);

        // Events happening inside the window, grouped by day — the chart marks
        // those days and the tooltip names what is playing.
        $eventDays = [];
        if ($eventIds->isNotEmpty()) {
            $flat = function ($value) {
                if (is_array($value)) {
                    return $value['ro'] ?? $value['en'] ?? (reset($value) ?: null);
                }
                return $value;
            };
            $rangeEvents = Event::whereIn('id', $eventIds)
                ->whereNotNull('event_date')
                ->whereBetween('event_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
                ->with('venue')
                ->get(['id', 'title', 'event_date', 'venue_id']);

            foreach ($rangeEvents as $rangeEvent) {
                $key = $rangeEvent->event_date->copy()->timezone($tz)->format('Y-m-d');
                $venue = $rangeEvent->venue;
                $eventDays[$key][] = [
                    'title' => $flat($rangeEvent->title),
                    // venues.name is TEXT on prod but jsonb elsewhere — flatten both.
                    'venue' => $venue ? $flat($venue->name) : null,
                    'city' => $venue?->city,
                ];
            }
        }

        return $this->success([
            'days' => $days,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'event_days' => $eventDays,
            'labels' => $labels,
            'raw_dates' => $rawDates,
            'revenue' => $revenue,
            'tickets' => $tickets,
            'views' => $views,
            'totals' => [
                // Gross sum of the daily series — kept for backward compat.
                'revenue' => array_sum($revenue),
                // What the page shows as "Vânzări totale": the organizer's real
                // net for this window, comparable with the all-time KPI.
                'revenue_net' => $revenueNet,
                // Media pe zi peste TOATE zilele perioadei alese, inclusiv cele
                // fără vânzări — altfel „media" ar depinde de câte zile s-a
                // vândut, nu de perioada pe care a ales-o organizatorul.
                'revenue_per_day' => $days > 0 ? round($revenueNet / $days, 2) : 0.0,
                'tickets' => array_sum($tickets),
                'views' => array_sum($views),
            ],
        ]);
    }

    /**
     * Get recent orders
     */
    public function recentOrders(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $limit = min((int) $request->input('limit', 10), 50);

        $orders = \App\Support\Marketplace\SharedOrders::whereVisibleToOrganizer(Order::query(), $organizer)
            ->with([
                'event:id,title',
                'marketplaceEvent:id,name',
                'marketplaceCustomer:id,first_name,last_name,email',
                'tickets:id,order_id,ticket_type_id,event_id,marketplace_event_id,price',
                'tickets.ticketType:id,event_id',
            ])
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(function ($order) use ($organizer) {
                // comandă comună (mai mulți organizatori): doar partea lui
                $total = \App\Support\Marketplace\SharedOrders::isShared($order)
                    ? \App\Support\Marketplace\SharedOrders::shareOfTotal($order, \App\Support\Marketplace\SharedOrders::ticketsFor($order, $organizer->id))
                    : (float) $order->total;

                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'total' => $total,
                    'event' => $order->event?->name ?? $order->marketplaceEvent?->name,
                    'customer' => $order->marketplaceCustomer
                        ? $order->marketplaceCustomer->full_name
                        : $order->customer_name,
                    'customer_email' => $order->marketplaceCustomer?->email ?? $order->customer_email,
                    'created_at' => $order->created_at->toIso8601String(),
                ];
            });

        return $this->success([
            'orders' => $orders,
        ]);
    }

    /**
     * Get orders list with filtering
     */
    public function orders(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        // plus comenzile comune (coș cu mai mulți organizatori) în care are bilete
        $sharedIds = \App\Support\Marketplace\SharedOrders::sharedOrderIds($organizer);
        $query = \App\Support\Marketplace\SharedOrders::whereVisibleToOrganizer(Order::query(), $organizer, $sharedIds)
            // Comenzile Test POS nu apar in lista de comenzi a organizatorului.
            ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q, 'orders.source'))
            ->with([
                'event:id,title',
                'marketplaceEvent:id,name',
                'marketplaceCustomer:id,first_name,last_name,email',
                'tickets.marketplaceTicketType:id,name',
                'tickets.ticketType:id,name,event_id',
            ]);

        // Filters — "completed" is a user-facing bucket covering paid/confirmed/
        // completed so app-channel orders (status="confirmed") also show up
        // under Finalizate. Other statuses use exact match.
        $statusFilter = $request->filled('status') ? $request->status : null;
        if ($statusFilter !== null) {
            if ($statusFilter === 'completed') {
                $query->whereIn('status', ['paid', 'confirmed', 'completed']);
            } else {
                $query->where('status', $statusFilter);
            }
        }

        $filterEventId = $request->has('event_id') ? (int) $request->event_id : null;
        if ($filterEventId) {
            $this->whereOrderHasEvent($query, $filterEventId);
        }

        if ($request->has('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }

        if ($request->has('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'ilike', "%{$search}%")
                    ->orWhere('customer_email', 'ilike', "%{$search}%")
                    ->orWhere('customer_name', 'ilike', "%{$search}%");
            });
        }

        // Sorting — explicit allowlist; anything else falls back to
        // chronological desc. tickets_count isn't an orders column so it
        // can't be sorted server-side via a plain orderBy; left out of
        // the allowed set rather than adding a join the rest of the
        // listing doesn't need.
        $allowedSorts = ['order_number', 'customer_name', 'total', 'status', 'source', 'created_at'];
        $sortBy = $request->input('sort_by');
        $sortDir = strtolower($request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        if (in_array($sortBy, $allowedSorts, true)) {
            $query->orderBy($sortBy, $sortDir);
        } else {
            $query->orderByDesc('created_at');
        }

        // Compute aggregate stats — only paid/confirmed/completed orders
        $statsQuery = (clone $query)
            ->whereIn('status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('source', \App\Support\TestPos::ORDER_SOURCES);

        // Count only valid tickets (not cancelled/refunded on valid orders)
        $statsOrderIds = (clone $statsQuery)->pluck('id');
        $validTickets = \App\Models\Ticket::whereIn('order_id', $statsOrderIds)
            ->whereNotIn('status', ['cancelled', 'refunded', 'void'])
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
            ->tap(fn ($q) => \App\Support\Marketplace\SharedOrders::whereTicketVisibleToOrganizer($q, $organizer->id, $sharedIds))
            ->when($filterEventId, fn ($q) => $this->whereTicketOfEvent($q, $filterEventId))
            ->count();

        // Net revenue = sum of ticket base prices (without commission), with
        // per-ticket promo discount allocations subtracted via getEffectivePrice().
        // We iterate in PHP rather than SUM in SQL because Ticket::getEffectivePrice()
        // also handles the legacy proportional fallback (orders without per-ticket
        // meta.discount_amount).
        $netRevenue = (float) \App\Models\Ticket::whereIn('order_id', $statsOrderIds)
            ->whereIn('status', ['valid', 'used'])
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
            ->tap(fn ($q) => \App\Support\Marketplace\SharedOrders::whereTicketVisibleToOrganizer($q, $organizer->id, $sharedIds))
            ->when($filterEventId, fn ($q) => $this->whereTicketOfEvent($q, $filterEventId))
            ->with(['order:id,discount_amount,subtotal'])
            ->get(['id', 'order_id', 'price', 'meta'])
            ->sum(fn ($t) => $t->getEffectivePrice());

        $stats = [
            'total_revenue' => $netRevenue,
            'gross_revenue' => (float) (clone $statsQuery)->sum('total'),
            'total_tickets' => $validTickets,
            'completed_orders' => (int) (clone $statsQuery)->count(),
        ];

        // Order breakdown for display
        $allOrdersQuery = (clone $query)->whereNotIn('source', \App\Support\TestPos::ORDER_SOURCES);
        $stats['order_breakdown'] = [
            'paid' => (int) (clone $allOrdersQuery)->whereIn('status', ['paid', 'confirmed', 'completed'])->count(),
            'pending' => (int) (clone $allOrdersQuery)->where('status', 'pending')->count(),
            'failed' => (int) (clone $allOrdersQuery)->where('status', 'failed')->count(),
            'cancelled' => (int) (clone $allOrdersQuery)->where('status', 'cancelled')->count(),
            'expired' => (int) (clone $allOrdersQuery)->where('status', 'expired')->count(),
            'refunded' => (int) (clone $allOrdersQuery)->whereIn('status', ['refunded', 'partially_refunded'])->count(),
        ];

        // Hide expired/cancelled orders from the listing by DEFAULT — they're
        // noise for the organizer (abandoned checkouts that never produced
        // tickets). Stats above still see them via the
        // order_breakdown.cancelled/expired counts so the operator can
        // tell at a glance how many were dropped this period.
        //
        // BUT: when the organizer explicitly filters for "cancelled" or
        // "expired" via the Status dropdown, the whereNotIn would contradict
        // the where('status', $statusFilter) above and return an empty list
        // (the bug that prompted this guard). Skip the noise filter in that
        // case so the explicit filter actually surfaces those orders.
        if (!in_array($statusFilter, ['cancelled', 'expired'], true)) {
            $query->whereNotIn('status', ['cancelled', 'expired']);
        }

        $perPage = min((int) $request->input('per_page', 20), 100);
        $orders = $query->paginate($perPage);

        return $this->paginated($orders, function ($order) use ($organizer) {
            // Use event name from either relationship (event or marketplaceEvent)
            $eventName = $order->event?->name ?? $order->marketplaceEvent?->name;
            $eventId = $order->event_id ?? $order->marketplace_event_id;

            // Comandă comună (mai mulți organizatori): doar biletele lui și cota lui din total
            $isShared = \App\Support\Marketplace\SharedOrders::isShared($order);
            $orderTotal = (float) $order->total;
            if ($isShared) {
                $ownTickets = \App\Support\Marketplace\SharedOrders::ticketsFor($order, $organizer->id);
                $orderTotal = \App\Support\Marketplace\SharedOrders::shareOfTotal($order, $ownTickets);
                $order->setRelation('tickets', $ownTickets);
            }

            // Pre-set the order relation on each ticket so getEffectivePrice()
            // can read order.discount_amount / subtotal for legacy fallback
            // without triggering N+1.
            $order->tickets->each(fn ($t) => $t->setRelation('order', $order));

            // Net total = sum of ticket base prices for this order, with
            // per-ticket promo discount applied (sale_price already baked in).
            $validTickets = $order->tickets->whereIn('status', ['valid', 'used']);
            $ticketPriceSum = $validTickets->sum(fn ($t) => $t->getEffectivePrice());
            $ticketOriginalSum = (float) $validTickets->sum('price');
            $ticketDiscountSum = round($ticketOriginalSum - $ticketPriceSum, 2);

            // Per-ticket seat detail for seated events. Non-seated tickets
            // get null entries which the UI filters out so general-admission
            // orders don't render an empty Loc column.
            $seats = $order->tickets
                ->whereIn('status', ['valid', 'used'])
                ->map(function ($t) {
                    $details = $t->getSeatDetails();
                    if (!$details) return null;
                    $type = $t->marketplaceTicketType?->name ?? $t->ticketType?->name;
                    return [
                        'section' => $details['section_name'],
                        'row' => $details['row_label'],
                        'seat' => $details['seat_number'],
                        'ticket_type' => $type,
                    ];
                })
                ->filter()
                ->values()
                ->all();

            // Promo / discount fields surfaced on the Vanzari row's
            // Valoare column. Marketplace checkout writes the code to
            // order.meta.promo_code.code; orders.promo_code (column) is
            // only set by the tenant-side flow. Pull from either source.
            $orderMeta = is_array($order->meta) ? $order->meta : [];
            $promoCode = trim((string) (
                $orderMeta['promo_code']['code']
                ?? $orderMeta['coupon_code']
                ?? $order->promo_code
                ?? ''
            )) ?: null;
            $promoDiscount = (float) ($order->promo_discount ?? 0);

            return [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'total' => $orderTotal,
                'net_total' => (float) $ticketPriceSum,
                'shared_order' => $isShared,
                'event' => $eventName,
                'event_id' => $eventId,
                'customer' => $order->marketplaceCustomer
                    ? $order->marketplaceCustomer->full_name
                    : $order->customer_name,
                'customer_email' => $order->marketplaceCustomer?->email ?? $order->customer_email,
                'customer_phone' => $order->marketplaceCustomer?->phone ?? $order->customer_phone ?? '',
                'customer_city' => $order->marketplaceCustomer?->city ?? '',
                'source' => $order->source ?? 'marketplace',
                'tickets_count' => $isShared ? $order->tickets->count() : ($order->tickets_count ?? $order->tickets()->count()),
                'ticket_types' => $order->tickets
                    ->map(fn ($t) => $t->marketplaceTicketType?->name ?? $t->ticketType?->name ?? null)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all(),
                'seats' => $seats,
                'promo_code' => $promoCode,
                'promo_discount' => $promoDiscount,
                // Discount details surfaced under the Valoare column when a
                // reduction was applied (either via promo code or per-ticket
                // intrinsic sale_price). original_value is the pre-discount sum
                // of ticket prices; discount_amount is what was knocked off
                // across all valid tickets of the order.
                'discount_info' => $ticketDiscountSum > 0.01 ? [
                    'code' => $promoCode,
                    'discount_amount' => $ticketDiscountSum,
                    'original_value' => round($ticketOriginalSum, 2),
                ] : null,
                'currency' => $order->currency ?? 'RON',
                'created_at' => $order->created_at->toIso8601String(),
                'paid_at' => $order->paid_at?->toIso8601String(),
            ];
        }, $stats);
    }

    /**
     * Export orders as CSV
     */
    public function exportOrders(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $organizer = $this->requireOrganizer($request);

        // ticketType MUST include commission_* columns — Ticket::getNetPrice()
        // resolves the mode from there. Without them the per-type override
        // (added_on_top / included) silently falls through to organizer
        // default, producing wrong Net bilet values on the CSV.
        $query = \App\Support\Marketplace\SharedOrders::whereVisibleToOrganizer(Order::query(), $organizer)
            ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q, 'orders.source'))
            ->with([
                // Test POS nu intra in export
                'tickets' => fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'),
                'event:id,title,marketplace_organizer_id,commission_rate,commission_mode',
                'marketplaceEvent:id,name',
                'marketplaceCustomer:id,first_name,last_name,phone',
                'tickets.marketplaceTicketType:id,name',
                'tickets.ticketType:id,name,event_id,commission_type,commission_rate,commission_fixed,commission_mode',
            ]);

        if ($request->has('event_id')) {
            $this->whereOrderHasEvent($query, (int) $request->event_id);
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }

        if ($request->has('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }

        $orders = $query->orderByDesc('created_at')->get();

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="export.csv"',
        ];

        // comenzi comune: doar biletele organizatorului
        $orders->each(function ($order) use ($organizer) {
            if (\App\Support\Marketplace\SharedOrders::isShared($order)) {
                $order->setRelation('tickets', \App\Support\Marketplace\SharedOrders::ticketsFor($order, $organizer->id));
            }
        });

        return response()->stream(function () use ($orders) {
            $handle = fopen('php://output', 'w');
            // BOM for Excel UTF-8 compatibility
            fwrite($handle, "\xEF\xBB\xBF");
            // One row per ticket so seat info (section/row/seat) gets a
            // dedicated cell per ticket. The "Comanda" column repeats across
            // tickets of the same order; spreadsheet users can group/sort by
            // it. Order-level fields (Status/Valoare/Sursa/Data) stay
            // identical for every ticket in the same order.
            fputcsv($handle, [
                'Data', 'Comanda', 'Status', 'Client', 'Telefon',
                'Tip bilet', 'Cod bilet', 'Sectiune', 'Rand', 'Loc',
                'Pret bilet', 'Dupa reducere', 'Reducere aplicata', 'Cod reducere',
            ], escape: '\\');

            foreach ($orders as $order) {
                $customer = $order->marketplaceCustomer?->full_name ?? $order->customer_name ?? '-';
                $phone = $order->marketplaceCustomer?->phone ?? $order->customer_phone ?? '-';
                $createdAt = $order->created_at->format('Y-m-d H:i');
                // Marketplace checkout stores the applied promo as
                // order.meta.promo_code.code; the orders.promo_code column
                // is only written by the tenant-side flow. Pick first that
                // has a value so the column reliably shows the code.
                $orderMeta = is_array($order->meta) ? $order->meta : [];
                $promoCode = trim((string) (
                    $orderMeta['promo_code']['code']
                    ?? $orderMeta['coupon_code']
                    ?? $order->promo_code
                    ?? ''
                ));

                if ($order->tickets->isEmpty()) {
                    // Order without tickets — emit one row so the order is
                    // still represented in the export instead of vanishing.
                    fputcsv($handle, [
                        $createdAt,
                        $order->order_number,
                        $order->status,
                        $customer,
                        $phone,
                        '-', '', '', '', '',
                        '0.00', '0.00', '0.00',
                        $promoCode,
                    ], escape: '\\');
                    continue;
                }

                // Pre-attach order on tickets so getEffectivePrice's fallback
                // (proportional via order.discount_amount/subtotal) avoids N+1.
                $order->tickets->each(fn ($t) => $t->setRelation('order', $order));

                foreach ($order->tickets as $ticket) {
                    $type = $ticket->marketplaceTicketType?->name ?? $ticket->ticketType?->name ?? '-';
                    $details = $ticket->getSeatDetails();
                    // Net = price minus baked-in commission for included
                    // / POS orders; equals price for on_top orders.
                    // See Ticket::getNetPrice() for the resolution table.
                    // Valoare finala bilet = ce a platit clientul efectiv pe
                    // acest bilet, dupa orice reducere (cod promo sau sale_price).
                    $finalValue = $ticket->getEffectivePrice();
                    $discountApplied = $ticket->getDiscountAmount();
                    fputcsv($handle, [
                        $createdAt,
                        $order->order_number,
                        $order->status,
                        $customer,
                        $phone,
                        $type,
                        $ticket->code ?? '',
                        $details['section_name'] ?? '',
                        $details['row_label'] ?? '',
                        $details['seat_number'] ?? '',
                        number_format($ticket->getNetPrice(), 2, '.', ''),
                        number_format($finalValue, 2, '.', ''),
                        number_format($discountApplied, 2, '.', ''),
                        $promoCode,
                    ], escape: '\\');
                }
            }

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Comenzile unui eveniment: după evenimentul comenzii sau, pentru comenzile fără
     * eveniment pe ele (import vechi, coș cu mai multe evenimente), după bilete.
     */
    protected function whereOrderHasEvent($query, int $eventId): void
    {
        $query->where(function ($q) use ($eventId) {
            $q->where('event_id', $eventId)
                ->orWhere('marketplace_event_id', $eventId)
                ->orWhere(fn ($w) => $w->whereNull('event_id')
                    ->whereNull('marketplace_event_id')
                    ->whereHas('tickets', fn ($t) => $this->whereTicketOfEvent($t, $eventId)));
        });
    }

    /** Biletele unui eveniment (evenimentul vine și prin tipul de bilet). */
    protected function whereTicketOfEvent($query, int $eventId)
    {
        return $query->where(function ($t) use ($eventId) {
            $t->where('tickets.event_id', $eventId)
                ->orWhere('tickets.marketplace_event_id', $eventId)
                ->orWhereIn('tickets.ticket_type_id', \App\Models\TicketType::select('id')->where('event_id', $eventId));
        });
    }

    /**
     * Get single order details
     */
    public function orderDetail(Request $request, int $orderId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $order = \App\Support\Marketplace\SharedOrders::whereVisibleToOrganizer(Order::where('id', $orderId), $organizer)
            ->with([
                'marketplaceEvent:id,name,starts_at,venue_name,venue_city',
                'marketplaceCustomer',
                'tickets.marketplaceTicketType:id,name,price',
                'tickets.ticketType:id,event_id',
            ])
            ->first();

        if (!$order) {
            return $this->error('Order not found', 404);
        }

        // comandă comună: doar biletele lui și cota lui din total
        $isShared = \App\Support\Marketplace\SharedOrders::isShared($order);
        $orderTotal = (float) $order->total;
        if ($isShared) {
            $ownTickets = \App\Support\Marketplace\SharedOrders::ticketsFor($order, $organizer->id);
            $orderTotal = \App\Support\Marketplace\SharedOrders::shareOfTotal($order, $ownTickets);
            $order->setRelation('tickets', $ownTickets);
        }

        return $this->success([
            'order' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'subtotal' => (float) $order->subtotal,
                'commission_amount' => (float) $order->commission_amount,
                'total' => $orderTotal,
                'shared_order' => $isShared,
                'currency' => $order->currency,
                'event' => $order->marketplaceEvent ? [
                    'id' => $order->marketplaceEvent->id,
                    'name' => $order->marketplaceEvent->name,
                    'date' => $order->marketplaceEvent->starts_at->toIso8601String(),
                    'venue' => $order->marketplaceEvent->venue_name,
                    'city' => $order->marketplaceEvent->venue_city,
                ] : null,
                'customer' => [
                    'name' => $order->marketplaceCustomer?->full_name ?? $order->customer_name,
                    'email' => $order->marketplaceCustomer?->email ?? $order->customer_email,
                    'phone' => $order->marketplaceCustomer?->phone ?? $order->customer_phone,
                ],
                'tickets' => $order->tickets->map(function ($ticket) {
                    return [
                        'id' => $ticket->id,
                        'barcode' => $ticket->barcode,
                        'type' => $ticket->marketplaceTicketType?->name,
                        'price' => (float) $ticket->marketplaceTicketType?->price,
                        'status' => $ticket->status,
                        'checked_in_at' => $ticket->checked_in_at?->toIso8601String(),
                    ];
                }),
                'created_at' => $order->created_at->toIso8601String(),
                'paid_at' => $order->paid_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Get payout summary
     */
    public function payoutSummary(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $month = $request->input('month', now()->format('Y-m'));

        $startDate = Carbon::parse($month)->startOfMonth();
        $endDate = Carbon::parse($month)->endOfMonth();

        $orders = Order::where('marketplace_organizer_id', $organizer->id)
            ->whereIn('status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('source', \App\Support\TestPos::ORDER_SOURCES)
            ->whereBetween('paid_at', [$startDate, $endDate])
            ->get();

        $commissionRate = $organizer->getEffectiveCommissionRate();
        $grossRevenue = (float) $orders->sum('total');
        $commissionAmount = round($grossRevenue * $commissionRate / 100, 2);
        $netRevenue = $grossRevenue - $commissionAmount;

        // Get recent payouts
        $recentPayouts = $organizer->payouts()
            ->orderByDesc('created_at')
            ->limit(5)
            ->get()
            ->map(function ($payout) {
                return [
                    'id' => $payout->id,
                    'reference' => $payout->reference,
                    'amount' => (float) $payout->amount,
                    'status' => $payout->status,
                    'status_label' => $payout->status_label,
                    'created_at' => $payout->created_at->toIso8601String(),
                    'completed_at' => $payout->completed_at?->toIso8601String(),
                ];
            });

        // Get pending payout if exists
        $pendingPayout = $organizer->getPendingPayout();

        return $this->success([
            'month' => $month,
            'summary' => [
                'total_orders' => $orders->count(),
                'gross_revenue' => $grossRevenue,
                'commission_rate' => $commissionRate,
                'commission_amount' => $commissionAmount,
                'net_payout' => $netRevenue,
            ],
            'balance' => [
                'available' => (float) $organizer->available_balance,
                'pending' => (float) $organizer->pending_balance,
                'total_paid_out' => (float) $organizer->total_paid_out,
                'minimum_payout' => $organizer->getMinimumPayoutAmount(),
            ],
            'has_payout_details' => !empty($organizer->payout_details),
            'can_request_payout' => $organizer->hasMinimumPayoutBalance()
                && !$organizer->hasPendingPayout()
                && !empty($organizer->payout_details),
            'pending_payout' => $pendingPayout ? [
                'id' => $pendingPayout->id,
                'reference' => $pendingPayout->reference,
                'amount' => (float) $pendingPayout->amount,
                'status' => $pendingPayout->status,
                'status_label' => $pendingPayout->status_label,
                'created_at' => $pendingPayout->created_at->toIso8601String(),
            ] : null,
            'recent_payouts' => $recentPayouts,
        ]);
    }

    /**
     * Require authenticated organizer
     */
    protected function requireOrganizer(Request $request): MarketplaceOrganizer
    {
        $organizer = $request->user();

        if (!$organizer instanceof MarketplaceOrganizer) {
            abort(401, 'Unauthorized');
        }

        return $organizer;
    }
}
