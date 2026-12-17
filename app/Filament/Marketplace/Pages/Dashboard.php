<?php

namespace App\Filament\Marketplace\Pages;

use App\Filament\Marketplace\Pages\BillingBreakdown;
use App\Models\Event;
use App\Models\MarketplaceClient;
use App\Models\MarketplaceCustomer;
use App\Models\MarketplaceOrganizer;
use App\Models\MarketplacePayout;
use App\Models\MarketplaceTodo;
use App\Models\Order;
use App\Models\ServiceOrder;
use App\Models\SupportTicket;
use App\Models\Ticket;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

class Dashboard extends Page
{
    use \App\Filament\Marketplace\Concerns\TranslatesPageLabels;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-home';
    protected static ?string $navigationLabel = 'Dashboard';
    protected static ?int $navigationSort = 1;
    protected string $view = 'filament.marketplace.pages.dashboard';

    // Event surfaced in the admin-only "Statistici eveniment" dashboard block
    // (Lacul Sf. Ana leisure). Only shown when it belongs to the current
    // marketplace, so other marketplaces don't see it.
    private const FEATURED_EVENT_ID = 4234;

    // A month is stored for good (marketplace_dashboard_snapshots) once it ended
    // this many days ago — the grace leaves room for late refunds and fixes.
    // `dashboard:unfreeze` recomputes a month if needed.
    private const FREEZE_AFTER_DAYS = 7;

    public ?MarketplaceClient $marketplace = null;

    #[Url]
    public string $chartPeriod = '30';

    #[Url]
    public string $chartMonth = '';

    #[Url]
    public string $selectedMonth = '';

    public function mount(): void
    {
        $admin = Auth::guard('marketplace_admin')->user();
        $this->marketplace = $admin?->marketplaceClient;
        $nowRo = Carbon::now('Europe/Bucharest');
        if (!$this->selectedMonth) {
            $this->selectedMonth = $nowRo->format('Y-m');
        }
        if (!$this->chartMonth) {
            $this->chartMonth = $nowRo->format('Y-m');
        }
    }

    public function updatedChartMonth(): void
    {
        $this->dispatch('charts-updated');
    }

    public function shiftChartMonth(int $delta): void
    {
        $tz = 'Europe/Bucharest';
        try {
            $current = Carbon::createFromFormat('!Y-m', $this->chartMonth, $tz)->startOfMonth();
        } catch (\Throwable $e) {
            $current = Carbon::now($tz)->startOfMonth();
        }
        $current->addMonths($delta);
        // Clamp: don't go before 2024-01 (data didn't exist) or beyond +12 months
        // ahead of now (predictions get too speculative further out).
        $minMonth = Carbon::create(2024, 1, 1, 0, 0, 0, $tz);
        $maxMonth = Carbon::now($tz)->addMonths(12)->startOfMonth();
        if ($current->lt($minMonth)) $current = $minMonth;
        if ($current->gt($maxMonth)) $current = $maxMonth;
        $this->chartMonth = $current->format('Y-m');
        $this->dispatch('charts-updated');
    }

    public function updatedSelectedMonth(): void
    {
        // Nothing to invalidate: month caches are keyed by month and short-lived,
        // and closed months are stored once (see monthValue()). Forgetting them
        // here used to force a full recompute on every month switch.
    }

    /**
     * Fresh for $ttl seconds; then, for up to 2 × $ttl more, every request gets the old value at once while a single
     * request rebuilds it after its response is sent. With Cache::remember all the requests that arrived when a key
     * expired rebuilt it at the same time.
     */
    private function cacheFlexible(string $key, int $ttl, \Closure $compute): mixed
    {
        return Cache::flexible($key, [$ttl, $ttl * 3], $compute, ['seconds' => 300]);
    }

    /**
     * Cache::put that cacheFlexible() treats as fresh: flexible keeps the time a value was written in a second key,
     * and without it the next page view would rebuild the value again in the request.
     */
    private function putFlexible(string $key, mixed $value, int $ttl): void
    {
        Cache::putMany([
            $key => $value,
            "illuminate:cache:flexible:created:{$key}" => Carbon::now()->getTimestamp(),
        ], $ttl);
    }

    /**
     * A month-scoped dashboard value: from the snapshot table once the month is
     * closed (computed once, never again), otherwise from the cache.
     */
    private function monthValue(string $kind, int $marketplaceId, string $ym, string $cacheKey, int $ttl, \Closure $compute): mixed
    {
        $tz = 'Europe/Bucharest';
        $monthEnd = Carbon::createFromFormat('!Y-m', $ym, $tz)->endOfMonth();
        if ($monthEnd->lt(Carbon::now($tz)->subDays(self::FREEZE_AFTER_DAYS))) {
            return \App\Models\MarketplaceDashboardSnapshot::remember($marketplaceId, $kind, $ym, $compute);
        }

        return $this->cacheFlexible($cacheKey, $ttl, $compute);
    }

    /**
     * Tixello billing + month stats for a month, for other pages that must show
     * the same figures as the dashboard (same snapshots and cache keys).
     *
     * @return array{0: array, 1: array} [billing, month stats]
     */
    public static function monthFiguresFor(MarketplaceClient $marketplace, string $month): array
    {
        $dash = new self();
        $dash->marketplace = $marketplace;

        return $dash->monthFigures((int) $marketplace->id, $month);
    }

    private function monthFigures(int $marketplaceId, string $month): array
    {
        $billingData = $this->monthValue('billing', $marketplaceId, $month, "mp_dash_billing_{$marketplaceId}_{$month}", 600, function () use ($marketplaceId, $month) {
            return $this->computeMonthlyBilling($marketplaceId, $month);
        });

        $monthStats = $this->monthValue('month_stats', $marketplaceId, $month, "mp_dash_month_v2_{$marketplaceId}_{$month}", 300, function () use ($marketplaceId, $month) {
            return $this->computeCurrentMonthStats($marketplaceId, $month);
        });
        // The VAT of the current month is refreshed every minute, apart from the
        // month stats (up to 10 min old), so it follows today's sales.
        if ($month === Carbon::now('Europe/Bucharest')->format('Y-m')) {
            $monthStats['vat'] = $this->cacheFlexible(
                "mp_dash_vat_v1_{$marketplaceId}_{$month}",
                60,
                fn () => $this->computeMonthVat($marketplaceId, Carbon::createFromFormat('!Y-m', $month, 'Europe/Bucharest'), (float) ($monthStats['total_commission'] ?? 0))
            );
        }

        return [$billingData, $monthStats];
    }

    public function getTitle(): string
    {
        return '';
    }

    public function getHeading(): string|null
    {
        return null;
    }

    public function updatedChartPeriod(): void
    {
        $this->dispatch('charts-updated');
    }

    public function getViewData(): array
    {
        $marketplace = $this->marketplace;

        if (!$marketplace) {
            return [
                'marketplace' => null,
                'stats' => [],
                'chartData' => [],
            ];
        }

        $marketplaceId = $marketplace->id;
        $days = $this->chartPeriod === 'month' ? 30 : (int) $this->chartPeriod;

        // Resolved early: the sales/tickets month chart is super-admin-only and,
        // when shown, is driven by the SAME per-day figures as the daily report
        // table (so the chart bar for a day equals that day's report total).
        $marketplaceAdminUser = Auth::guard('marketplace_admin')->user();
        $isSuperAdmin = $marketplaceAdminUser?->isSuperAdmin() ?? false;
        // "Marketplace admins" = Administrator + Super Administrator roles
        // (excludes Moderator). Gates the invitation-abuse financial report.
        $isMarketplaceAdmin = in_array($marketplaceAdminUser?->role, ['super_admin', 'admin'], true);

        // Cache stats for 30 minutes (heavy queries on large tables)
        $stats = $this->cacheFlexible("mp_dash_stats_v2_{$marketplaceId}", 1800, function () use ($marketplaceId) {
            return $this->computeStats($marketplaceId);
        });

        // Cache chart data for 10 minutes (keyed by period) — use Romania timezone
        $tz = 'Europe/Bucharest';
        $isMonthView = $this->chartPeriod === 'month';
        $prevYearChartData = null;
        $prevYearTicketChartData = null;
        $chartMonthMeta = null;

        if ($isMonthView) {
            $nowRo = Carbon::now($tz);
            $monthRef = $this->chartMonth ?: $nowRo->format('Y-m');
            try {
                $chartMonthDate = Carbon::createFromFormat('!Y-m', $monthRef, $tz)->startOfMonth();
            } catch (\Throwable $e) {
                $chartMonthDate = $nowRo->copy()->startOfMonth();
                $monthRef = $chartMonthDate->format('Y-m');
            }

            $nowMonthStart = $nowRo->copy()->startOfMonth();
            if ($chartMonthDate->lt($nowMonthStart)) {
                $chartMonthMode = 'past';
                $currentDayInView = $chartMonthDate->daysInMonth + 1; // entire month completed
            } elseif ($chartMonthDate->gt($nowMonthStart)) {
                $chartMonthMode = 'future';
                $currentDayInView = 0;
            } else {
                $chartMonthMode = 'current';
                $currentDayInView = (int) $nowRo->day;
            }

            $startDate = $chartMonthDate->copy()->utc();
            $endDate = $chartMonthDate->copy()->endOfMonth()->endOfDay()->utc();
            $chartDays = $chartMonthDate->daysInMonth;

            // Past months are immutable → cache 24h. Current/future change as
            // sales come in → keep the existing 10-min TTL.
            $chartCacheTtl = $chartMonthMode === 'past' ? 86400 : 600;

            // "Vânzări" bars = money collected per day (SUM order.total), the
            // same basis as the "Total vânzări" card and billing-breakdown.
            $chartData = $this->monthValue('chart_sales', $marketplaceId, $monthRef, "mp_dash_chart_{$marketplaceId}_month_{$monthRef}", $chartCacheTtl, function () use ($marketplaceId, $startDate, $endDate, $chartDays) {
                return $this->getChartData($marketplaceId, $startDate, $endDate, $chartDays, true);
            });
            $ticketChartData = $this->monthValue('chart_tickets', $marketplaceId, $monthRef, "mp_dash_tchart_{$marketplaceId}_month_{$monthRef}", $chartCacheTtl, function () use ($marketplaceId, $startDate, $endDate, $chartDays) {
                return $this->getTicketChartData($marketplaceId, $startDate, $endDate, $chartDays, true);
            });

            // Previous year same month — always immutable, cache 24h.
            $prevYearMonthDate = $chartMonthDate->copy()->subYear();
            $prevStart = $prevYearMonthDate->copy()->utc();
            $prevEnd = $prevYearMonthDate->copy()->endOfMonth()->endOfDay()->utc();
            $prevDays = $prevYearMonthDate->daysInMonth;
            $prevYearChartData = $this->monthValue('chart_sales_ly', $marketplaceId, $prevYearMonthDate->format('Y-m'), "mp_dash_chart_{$marketplaceId}_prevyear_{$prevYearMonthDate->format('Y-m')}", 86400, function () use ($marketplaceId, $prevStart, $prevEnd, $prevDays) {
                // Include legacy_import for the comparison line — last year's
                // sales are mostly migrated orders; excluding them would leave
                // the prev-year series empty and nothing to compare against.
                return $this->getChartData($marketplaceId, $prevStart, $prevEnd, $prevDays, true, excludeLegacy: false);
            });
            $prevYearTicketChartData = $this->monthValue('chart_tickets_ly', $marketplaceId, $prevYearMonthDate->format('Y-m'), "mp_dash_tchart_v2_{$marketplaceId}_prevyear_{$prevYearMonthDate->format('Y-m')}", 86400, function () use ($marketplaceId, $prevStart, $prevEnd, $prevDays) {
                // Include legacy_import for last year (mostly migrated tickets).
                return $this->getTicketChartData($marketplaceId, $prevStart, $prevEnd, $prevDays, true, excludeLegacy: false);
            });

            // Future-month prediction needs a YoY growth basis. We don't have
            // any same-month observations yet, so derive it from the current
            // month MTD vs same DOW-aligned days last year (overall ratio,
            // capped). Used by both sales and tickets card.
            $futureGrowthRatio = null;
            if ($chartMonthMode === 'future') {
                $futureGrowthRatio = $this->deriveCurrentMonthGrowthRatio($marketplaceId, $nowRo);
            }

            // v2 forecast input: the 3 previous months (closed, so cached long).
            $forecastHist = null;
            if ($chartMonthMode === 'current') {
                $forecastHist = $this->cacheFlexible("mp_dash_fc_hist_{$marketplaceId}_{$monthRef}", 21600, function () use ($marketplaceId, $chartMonthDate) {
                    $svc = app(\App\Services\Marketplace\SalesForecastService::class);

                    return [
                        'sales' => $svc->history($marketplaceId, $chartMonthDate),
                        'tickets' => $svc->history($marketplaceId, $chartMonthDate, tickets: true),
                    ];
                });
            }

            // Cards under chart — uses cache window that varies per mode.
            $summaryKey = "mp_dash_chart_summary_v3_{$marketplaceId}_{$monthRef}_" . ($chartMonthMode === 'current' ? $nowRo->format('Y-m-d-H') : 'static');
            $summaryTtl = $chartMonthMode === 'current' ? 300 : 86400;
            $chartSummary = $this->cacheFlexible(
                $summaryKey,
                $summaryTtl,
                fn () => $this->computeMonthChartSummary(
                    $chartData,
                    $ticketChartData,
                    $prevYearChartData,
                    $prevYearTicketChartData,
                    $chartMonthMode,
                    $currentDayInView,
                    $chartDays,
                    $chartMonthDate,
                    $futureGrowthRatio,
                    $forecastHist,
                )
            );

            // Commission cards: "so far" is the authoritative month commission
            // (SalesBreakdownService, cached). Last-year & prediction are
            // estimated at the current effective rate (commission ÷ sales),
            // because the service can't value last year's migrated legacy data.
            $viewMonthStart = $chartMonthDate->copy()->startOfMonth()->utc();
            $viewMonthEnd = $chartMonthDate->copy()->endOfMonth()->endOfDay()->utc();
            $commSoFar = $chartMonthMode === 'future' ? 0.0 : $this->monthValue(
                'commission', $marketplaceId, $chartMonthDate->format('Y-m'),
                "mp_month_comm_svc_v2_{$marketplaceId}_{$chartMonthDate->format('Y-m')}",
                $chartMonthMode === 'past' ? 86400 : 900,
                fn () => $this->monthCommissionViaService($marketplaceId, $viewMonthStart, $viewMonthEnd)
            );
            $salesSoFar = (float) ($chartSummary['sales_so_far'] ?? 0);
            $effRate = $salesSoFar > 0 ? ($commSoFar / $salesSoFar) : 0.0;
            $chartSummary['commission_so_far'] = round($commSoFar, 2);
            $chartSummary['prev_year_commission'] = round((float) ($chartSummary['prev_year_sales'] ?? 0) * $effRate, 2);
            $chartSummary['predicted_commission'] = round((float) ($chartSummary['predicted_sales'] ?? 0) * $effRate, 2);

            // Confidence band: where the real month landed vs this model's
            // prediction at the same day in past months (8 cases of 10).
            // The live forecast is as of the end of yesterday.
            $chartSummary['band'] = null;
            if ($chartMonthMode === 'current') {
                $bandDay = max(1, $currentDayInView - 1);
                $svc = app(\App\Services\Marketplace\SalesForecastService::class);
                $band = $this->cacheFlexible(
                    'mp_dash_fc_band_' . \App\Services\Marketplace\SalesForecastService::MODEL . "_{$marketplaceId}_{$bandDay}",
                    21600,
                    fn () => $svc->errorBand($marketplaceId, $bandDay)
                );
                if ($band) {
                    $range = function (float $value, array $f, float $floor): ?array {
                        if (abs($f[1] - $f[0]) < 0.001) {
                            return null;
                        }

                        return [max($floor, $value * $f[0]), max($floor, $value * $f[1])];
                    };
                    $chartSummary['band'] = [
                        'sales' => $range((float) $chartSummary['predicted_sales'], $band['sales'], $salesSoFar),
                        'tickets' => $range((float) $chartSummary['predicted_tickets'], $band['tickets'], (float) ($chartSummary['tickets_so_far'] ?? 0)),
                        'commission' => $range((float) $chartSummary['predicted_commission'], $band['sales'], (float) $chartSummary['commission_so_far']),
                        'months' => $band['months'],
                    ];
                }
            }

            // Navigation bounds — keep clamp consistent with shiftChartMonth().
            $minMonth = Carbon::create(2024, 1, 1, 0, 0, 0, $tz);
            $maxMonth = $nowRo->copy()->addMonths(12)->startOfMonth();

            // Snapshot-urile nopții: ce a prezis modelul atunci, nu recalculat azi.
            $forecastHistory = $chartMonthMode === 'future'
                ? ['verify' => null, 'evolution' => null, 'backfilled_until' => null]
                : $this->cacheFlexible(
                    "mp_dash_forecast_hist_" . \App\Services\Marketplace\SalesForecastService::MODEL ."_{$marketplaceId}_{$monthRef}",
                    600,
                    fn () => $this->forecastHistory($marketplaceId, $monthRef, $chartDays)
                );
            $chartSummary['forecast_evolution'] = $forecastHistory['evolution'];
            $chartSummary['forecast_backfilled_until'] = $forecastHistory['backfilled_until'];

            $chartMonthMeta = [
                'mode' => $chartMonthMode,
                'forecast' => $chartMonthMode === 'past' ? null : ($chartSummary['predicted_sales_series'] ?? null),
                'verify' => $forecastHistory['verify'],
                'evolution' => $forecastHistory['evolution'],
                'monthRef' => $monthRef,
                'monthStart' => $chartMonthDate->format('Y-m-d'),
                'monthLabel' => $chartMonthDate->locale('ro')->translatedFormat('F Y'),
                'prevMonthLabel' => $prevYearMonthDate->locale('ro')->translatedFormat('F Y'),
                'daysInMonth' => $chartDays,
                'currentDay' => $currentDayInView,
                'futureGrowth' => $futureGrowthRatio,
                'canGoPrev' => $chartMonthDate->copy()->subMonth()->gte($minMonth),
                'canGoNext' => $chartMonthDate->copy()->addMonth()->lte($maxMonth),
            ];
        } else {
            $startDate = Carbon::now($tz)->subDays($days)->startOfDay()->utc();
            $endDate = Carbon::now($tz)->endOfDay()->utc();

            $chartData = $this->cacheFlexible("mp_dash_chart_{$marketplaceId}_{$days}", 600, function () use ($marketplaceId, $startDate, $endDate, $days) {
                return $this->getChartData($marketplaceId, $startDate, $endDate, $days);
            });
            $ticketChartData = $this->cacheFlexible("mp_dash_tchart_{$marketplaceId}_{$days}", 600, function () use ($marketplaceId, $startDate, $endDate, $days) {
                return $this->getTicketChartData($marketplaceId, $startDate, $endDate, $days);
            });
            $chartSummary = null;
        }

        // Pending review events (cached 2 min — lightweight query)
        $pendingReviewEvents = $this->cacheFlexible("mp_dash_pending_{$marketplaceId}", 120, function () use ($marketplaceId) {
            return Event::where('marketplace_client_id', $marketplaceId)
                ->where('is_published', false)
                ->whereNotNull('submitted_at')
                ->where('is_cancelled', false)
                // Aceeași regulă ca bara de atenție: fără cele respinse (așteaptă organizatorul) și fără cele trecute.
                ->whereNull('rejected_at')
                ->where(fn ($q) => $q->whereRaw('COALESCE(range_end_date, event_date) IS NULL')
                    ->orWhereRaw('COALESCE(range_end_date, event_date) >= CURRENT_DATE'))
                ->with(['marketplaceOrganizer:id,name', 'venue:id,name,city'])
                ->orderBy('submitted_at', 'desc')
                ->get();
        });

        // Events published in the last 7 days (cached 5 min)
        $recentlyPublishedEvents = $this->cacheFlexible("mp_dash_recent_published_{$marketplaceId}", 300, function () use ($marketplaceId) {
            return $this->computeRecentlyPublishedEvents($marketplaceId);
        });

        // Selected month stats
        $month = $this->selectedMonth ?: Carbon::now('Europe/Bucharest')->format('Y-m');
        [$billingData, $monthStats] = $this->monthFigures($marketplaceId, $month);

        // Today stats (Romania timezone)
        $todayStats = $this->cacheFlexible("mp_dash_today_v2_{$marketplaceId}", 30, function () use ($marketplaceId) {
            return $this->computeTodayStats($marketplaceId);
        });

        // Pending support tickets — visible to ALL marketplace admins, not
        // just super-admins. Cache for 60s to keep the dashboard snappy.
        $pendingSupportTickets = $this->cacheFlexible(
            "mp_dash_support_pending_{$marketplaceId}",
            60,
            fn () => SupportTicket::query()
                ->where('marketplace_client_id', $marketplaceId)
                ->whereNotIn('status', [SupportTicket::STATUS_RESOLVED, SupportTicket::STATUS_CLOSED])
                ->with(['department', 'opener', 'assignee'])
                ->orderByDesc('last_activity_at')
                ->limit(10)
                ->get()
        );
        $pendingSupportTicketsCount = $this->cacheFlexible(
            "mp_dash_support_pending_count_{$marketplaceId}",
            60,
            fn () => SupportTicket::query()
                ->where('marketplace_client_id', $marketplaceId)
                ->whereNotIn('status', [SupportTicket::STATUS_RESOLVED, SupportTicket::STATUS_CLOSED])
                ->count()
        );

        // Pending artist accounts — status='pending' shows as "În review"
        // in the ArtistAccountResource UI. Same visibility rules / cache
        // window as support tickets above.
        $pendingArtistAccounts = $this->cacheFlexible(
            "mp_dash_artists_pending_{$marketplaceId}",
            60,
            fn () => \App\Models\MarketplaceArtistAccount::query()
                ->where('marketplace_client_id', $marketplaceId)
                ->where('status', 'pending')
                ->orderByDesc('created_at')
                ->limit(10)
                ->get()
        );
        $pendingArtistAccountsCount = $this->cacheFlexible(
            "mp_dash_artists_pending_count_{$marketplaceId}",
            60,
            fn () => \App\Models\MarketplaceArtistAccount::query()
                ->where('marketplace_client_id', $marketplaceId)
                ->where('status', 'pending')
                ->count()
        );

        // Active TODOs — visible to ALL marketplace admins. Cache for 60s
        // so opening the dashboard stays snappy. Mirrors the support
        // tickets section's behaviour, scoped to this marketplace.
        $pendingTodos = $this->cacheFlexible(
            "mp_dash_todos_pending_{$marketplaceId}",
            60,
            fn () => MarketplaceTodo::query()
                ->where('marketplace_client_id', $marketplaceId)
                ->whereNotIn('status', [MarketplaceTodo::STATUS_RESOLVED, MarketplaceTodo::STATUS_CLOSED])
                ->with(['creator', 'assignee', 'category'])
                ->orderByDesc('last_activity_at')
                ->limit(10)
                ->get()
        );
        $pendingTodosCount = $this->cacheFlexible(
            "mp_dash_todos_pending_count_{$marketplaceId}",
            60,
            fn () => MarketplaceTodo::query()
                ->where('marketplace_client_id', $marketplaceId)
                ->whereNotIn('status', [MarketplaceTodo::STATUS_RESOLVED, MarketplaceTodo::STATUS_CLOSED])
                ->count()
        );

        // Invitation abuse detection — events where projected commission
        // on free tickets exceeds commission earned from paid sales. Cached
        // 30 min inside the service. Manual bust via ?refresh_invite_abuse=1.
        // Only rendered for super-admins, so nobody else pays for it.
        $invitationAbuse = $isSuperAdmin
            ? app(\App\Services\Analytics\InvitationAbuseAnalyzer::class)
                ->analyze($marketplaceId, request()->has('refresh_invite_abuse'))
            : null;

        $expiredCapiTokens = $this->cacheFlexible(
            "mp_dash_capi_tokens_{$marketplaceId}",
            600,
            fn () => $this->computeExpiredCapiTokens($marketplaceId)
        );

        return [
            'marketplace' => $marketplace,
            'isSuperAdmin' => $isSuperAdmin,
            'expiredCapiTokens' => $expiredCapiTokens,
            'isMarketplaceAdmin' => $isMarketplaceAdmin,
            'featuredEventStats' => $isMarketplaceAdmin ? $this->computeFeaturedEventStats($marketplaceId) : null,
            'stats' => $stats['cards'],
            'monthStats' => $monthStats,
            'chartData' => $chartData,
            'ticketChartData' => $ticketChartData,
            'chartPeriod' => $this->chartPeriod,
            'pendingReviewEvents' => $pendingReviewEvents,
            'recentlyPublishedEvents' => $recentlyPublishedEvents,
            'pendingSupportTickets' => $pendingSupportTickets,
            'pendingSupportTicketsCount' => $pendingSupportTicketsCount,
            'pendingArtistAccounts' => $pendingArtistAccounts,
            'pendingArtistAccountsCount' => $pendingArtistAccountsCount,
            'pendingTodos' => $pendingTodos,
            'pendingTodosCount' => $pendingTodosCount,
            'invitationAbuse' => $invitationAbuse,
            'billing' => $billingData,
            'todayStats' => $todayStats,
            // VAT rate on today's (net) commission, 0 when not a VAT payer today.
            'todayVatRate' => $marketplace->vatRate(Carbon::now('Europe/Bucharest')),
            'prevYearChartData' => $prevYearChartData,
            'prevYearTicketChartData' => $prevYearTicketChartData,
            'chartSummary' => $chartSummary,
            'chartMonthMeta' => $chartMonthMeta,
            'selectedMonth' => $month,
        ];
    }

    /**
     * Organizatori cu conexiune Facebook CAPI activă al căror token e respins
     * de Meta: ultimul eșec de token e mai nou decât ultimul eveniment trimis.
     * Dispare singur la primul eveniment trimis cu succes după schimbarea tokenului.
     */
    private function computeExpiredCapiTokens(int $marketplaceId): array
    {
        $connections = DB::table('facebook_capi_connections as c')
            ->join('marketplace_organizers as o', 'o.id', '=', 'c.marketplace_organizer_id')
            ->where('o.marketplace_client_id', $marketplaceId)
            ->where('c.status', 'active')
            ->whereNull('c.deleted_at')
            ->get(['c.id', 'c.pixel_id', 'o.id as organizer_id', 'o.name as organizer_name']);

        if ($connections->isEmpty()) {
            return [];
        }

        $ids = $connections->pluck('id')->all();

        $lastSent = DB::table('facebook_capi_events')
            ->whereIn('connection_id', $ids)
            ->where('status', 'sent')
            ->groupBy('connection_id')
            ->selectRaw('connection_id, MAX(created_at) as at')
            ->pluck('at', 'connection_id');

        $tokenFailures = fn () => DB::table('facebook_capi_events')
            ->whereIn('connection_id', $ids)
            ->where('status', 'failed')
            ->whereRaw('LOWER(error_message) LIKE ?', ['%access token%']);

        $lastFail = $tokenFailures()
            ->groupBy('connection_id')
            ->selectRaw('connection_id, MAX(created_at) as at, COUNT(*) as cnt')
            ->get()
            ->keyBy('connection_id');

        $rows = [];
        foreach ($connections as $conn) {
            $fail = $lastFail->get($conn->id);
            $sentAt = $lastSent->get($conn->id);
            if (! $fail || ($sentAt && $sentAt >= $fail->at)) {
                continue;
            }

            // Eșecurile de după ultimul eveniment reușit
            $sinceSent = $tokenFailures()
                ->where('connection_id', $conn->id)
                ->when($sentAt, fn ($q) => $q->where('created_at', '>', $sentAt));
            $firstFail = (clone $sinceSent)->min('created_at');
            $failedCount = (clone $sinceSent)->count();
            $message = (string) DB::table('facebook_capi_events')
                ->where('connection_id', $conn->id)
                ->where('status', 'failed')
                ->where('created_at', $fail->at)
                ->value('error_message');

            $rows[] = [
                'organizer_id' => $conn->organizer_id,
                'organizer_name' => $conn->organizer_name,
                'pixel_id' => $conn->pixel_id,
                'expired_at' => $this->parseMetaExpiry($message),
                'first_failed_at' => $firstFail ? Carbon::parse($firstFail)->setTimezone('Europe/Bucharest') : null,
                'last_failed_at' => Carbon::parse($fail->at)->setTimezone('Europe/Bucharest'),
                'last_sent_at' => $sentAt ? Carbon::parse($sentAt)->setTimezone('Europe/Bucharest') : null,
                'failed_count' => $failedCount,
                'is_expired' => str_contains(strtolower($message), 'expired'),
                'message' => \Illuminate\Support\Str::limit($message, 220),
            ];
        }

        usort($rows, fn ($a, $b) => $b['last_failed_at'] <=> $a['last_failed_at']);

        return $rows;
    }

    /**
     * Meta scrie data expirării în mesaj, în ora Pacificului:
     * "Session has expired on Wednesday, 04-Feb-26 06:39:26 PST."
     */
    private function parseMetaExpiry(string $message): ?Carbon
    {
        if (! preg_match('/expired on \w+, (\d{2}-\w{3}-\d{2} \d{2}:\d{2}:\d{2})/i', $message, $m)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('d-M-y H:i:s', $m[1], 'America/Los_Angeles')->setTimezone('Europe/Bucharest');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Events that went live in the last 7 days, newest first. There's no
     * published_at column, so the publish moment comes from the activity log
     * (is_published flipped to true); events without such an entry fall back
     * to created_at. Only events touched in the window are candidates, which
     * keeps the activity_log lookup on its subject index.
     */
    private function computeRecentlyPublishedEvents(int $marketplaceId): \Illuminate\Support\Collection
    {
        $since = Carbon::now()->subDays(7);

        $candidates = Event::where('marketplace_client_id', $marketplaceId)
            ->where('is_published', true)
            ->where('updated_at', '>=', $since)
            ->with(['marketplaceOrganizer:id,name', 'venue:id,name,city'])
            ->get();

        if ($candidates->isEmpty()) {
            return $candidates;
        }

        $publishedAt = [];
        \Spatie\Activitylog\Models\Activity::query()
            ->where('subject_type', (new Event)->getMorphClass())
            ->whereIn('subject_id', $candidates->pluck('id'))
            ->where('created_at', '>=', $since)
            ->orderBy('id')
            ->get(['subject_id', 'event', 'properties', 'created_at'])
            ->each(function ($activity) use (&$publishedAt) {
                $props = $activity->properties;
                $now = $props['attributes']['is_published'] ?? null;
                $was = $props['old']['is_published'] ?? null;
                if ($now && ($activity->event === 'created' || ! $was)) {
                    $publishedAt[$activity->subject_id] = $activity->created_at;
                }
            });

        return $candidates
            ->map(function ($event) use ($publishedAt, $since) {
                $at = $publishedAt[$event->id] ?? ($event->created_at >= $since ? $event->created_at : null);
                $event->published_moment = $at;

                return $event;
            })
            ->filter(fn ($event) => $event->published_moment !== null)
            ->sortByDesc('published_moment')
            ->values();
    }

    /**
     * Pre-compute the expensive dashboard caches so no USER request ever pays
     * the cold recompute — the month commission alone is ~1,400 queries / ~3s
     * (one SalesBreakdownService build per event with sales this month). Run by
     * the `dashboard:warm` command every 10 minutes; the TTL here is set well
     * above that interval so a warmed key never lapses between runs.
     *
     * Keys mirror the cacheFlexible() calls in getViewData() — keep in sync.
     * Only the marketplace context ($this->marketplace) is required, so this is
     * safe to call from the console (no Livewire request lifecycle needed).
     */
    public function warmCaches(): void
    {
        $marketplace = $this->marketplace;
        if (! $marketplace) {
            return;
        }

        $mid = $marketplace->id;
        $tz = 'Europe/Bucharest';
        $now = Carbon::now($tz);
        $ym = $now->format('Y-m');
        $monthStart = $now->copy()->startOfMonth()->utc();
        $monthEnd = $now->copy()->endOfMonth()->endOfDay()->utc();

        // Comfortably above the 10-min warm cron so warmed keys never expire
        // between runs (a user request would otherwise trigger the cold path).
        $ttl = 1200;

        // Month commission first — computeCurrentMonthStats() reads this same
        // key, so priming it here means that call reuses it instead of
        // re-running the ~1,400-query build.
        Cache::put(
            "mp_month_comm_svc_v2_{$mid}_{$ym}",
            $this->monthCommissionViaService($mid, $monthStart, $monthEnd),
            $ttl
        );

        $this->putFlexible("mp_dash_stats_v2_{$mid}", $this->computeStats($mid), $ttl);
        $this->putFlexible("mp_dash_month_v2_{$mid}_{$ym}", $this->computeCurrentMonthStats($mid, $ym, refresh: true), $ttl);

        // Today's report with fresh all-time totals per event: the report itself
        // keeps its 60s TTL (still moving), but the expensive unbounded build per
        // event stays warm, so a user request only pays the day-bounded builds.
        $today = $now->format('Y-m-d');
        Cache::put(
            "mp_dash_daily_evt_v9_{$mid}_{$today}",
            app(\App\Services\Marketplace\DailySalesReportService::class)->compute($mid, $today, refreshAllTime: true),
            60
        );
        // Same short TTL as the report it sums, so the "Azi" cards and the table
        // never disagree (cheap now: it reads the report from cache).
        $this->putFlexible("mp_dash_today_v2_{$mid}", $this->computeTodayStats($mid), 60);

        $this->computeFeaturedEventStats($mid, refresh: true);

        // Super-admin "Comisioane pierdute" block (30-min TTL inside the service).
        app(\App\Services\Analytics\InvitationAbuseAnalyzer::class)->analyze($mid, true);
    }

    private function computeStats(int $marketplaceId): array
    {
        $today = Carbon::now()->startOfDay();

        // 1. Events - single query with conditional counts. whereNull(parent_id)
        //    matches EventResource's list (child events are hidden there).
        $eventStats = Event::where('marketplace_client_id', $marketplaceId)
            ->whereNull('parent_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN NOT is_cancelled AND (
                (duration_mode = 'single_day' AND event_date >= ?) OR
                (duration_mode = 'range' AND range_end_date >= ?) OR
                (duration_mode NOT IN ('single_day','range') AND multi_slots IS NOT NULL)
            ) THEN 1 ELSE 0 END) as active", [$today, $today])
            ->first();

        // 2. Customers - single query with guest/registered split
        $customerStats = MarketplaceCustomer::where('marketplace_client_id', $marketplaceId)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN password IS NULL THEN 1 ELSE 0 END) as guests')
            ->selectRaw('SUM(CASE WHEN password IS NOT NULL THEN 1 ELSE 0 END) as registered')
            ->first();

        // 3. Orders - use subquery instead of loading all event IDs into PHP array
        $orderStats = Order::where(function ($q) use ($marketplaceId) {
                $q->where('orders.marketplace_client_id', $marketplaceId)
                    ->orWhereIn('orders.marketplace_event_id', function ($sub) use ($marketplaceId) {
                        $sub->select('id')->from('events')->where('marketplace_client_id', $marketplaceId);
                    })
                    ->orWhereIn('orders.event_id', function ($sub) use ($marketplaceId) {
                        $sub->select('id')->from('events')->where('marketplace_client_id', $marketplaceId);
                    });
            })
            // All Time cards are lifetime cumulative totals — they DO count
            // legacy_import (orders migrated from the previous system) so the
            // figures reflect the full history. Only the period/sales views
            // (daily report + Vânzări chart) exclude legacy_import.
            ->whereNotIn('source', ['test_order', 'pos_test', 'external_import'])
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN DATE(created_at) = ? THEN 1 ELSE 0 END) as today", [today()->toDateString()])
            ->selectRaw("SUM(CASE WHEN status IN ('paid','confirmed','completed') THEN 1 ELSE 0 END) as paid")
            ->selectRaw("SUM(CASE WHEN status IN ('paid','confirmed','completed') THEN \"total\" ELSE 0 END) as revenue")
            ->selectRaw("SUM(CASE WHEN status IN ('paid','confirmed','completed') THEN COALESCE(commission_amount, 0) ELSE 0 END) as commissions")
            ->first();

        $totalOrders = (int) $orderStats->total;
        $paidOrdersCount = (int) $orderStats->paid;
        $orderRevenue = (float) $orderStats->revenue;
        $commissions = (float) $orderStats->commissions;

        // 4. Service orders - single query
        $serviceStats = ServiceOrder::where('marketplace_client_id', $marketplaceId)
            ->whereIn('status', ['active', 'completed'])
            ->where('payment_status', 'paid')
            // subtotal = NET of the marketplace VAT (equal to total on orders without VAT)
            ->selectRaw('COALESCE(SUM(subtotal), 0) as total')
            ->first();
        $serviceOrdersTotal = (float) $serviceStats->total;

        // 5. Tickets — use efficient join instead of nested whereHas
        $ticketStats = Ticket::join('ticket_types', 'tickets.ticket_type_id', '=', 'ticket_types.id')
            ->join('events', 'ticket_types.event_id', '=', 'events.id')
            ->where('events.marketplace_client_id', $marketplaceId)
            // Test POS nu intra in statistici
            ->whereRaw(\App\Support\TestPos::notTypeSql('ticket_types'))
            ->selectRaw('COUNT(*) as total_db')
            ->selectRaw("SUM(CASE WHEN tickets.status IN ('valid', 'used') THEN 1 ELSE 0 END) as sold")
            ->selectRaw("SUM(CASE WHEN tickets.status IN ('valid', 'used') AND DATE(tickets.created_at) = ? THEN 1 ELSE 0 END) as sold_today", [today()->toDateString()])
            ->first();

        // Headline "Comenzi" / "Bilete" counts must equal the Orders / Tickets
        // list-page totals (where an admin drills down), so use the same scope
        // as each resource's getEloquentQuery: orders by marketplace_client_id,
        // tickets by order OR ticketType.event marketplace_client_id (the join
        // above misses orphan/legacy tickets with no ticket_type).
        // Test POS nu intra in statistici (nici comenzile, nici biletele de test)
        $totalOrdersPage = Order::where('marketplace_client_id', $marketplaceId)
            ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q, 'orders.source'))
            ->count();
        $totalTicketsPage = Ticket::where(function ($q) use ($marketplaceId) {
            $q->whereHas('order', fn ($q2) => $q2->where('marketplace_client_id', $marketplaceId))
                ->orWhereHas('ticketType.event', fn ($q2) => $q2->where('marketplace_client_id', $marketplaceId));
        })->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))->count();

        // External import counts — single combined query
        $externalOrders = Order::where('marketplace_client_id', $marketplaceId)
            ->where('source', 'external_import')
            ->whereIn('status', ['paid', 'confirmed', 'completed'])
            ->count();
        $externalTickets = Ticket::where('marketplace_client_id', $marketplaceId)
            ->whereIn('status', ['valid', 'used'])
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))->from('orders')
                    ->whereColumn('orders.id', 'tickets.order_id')
                    ->where('orders.source', 'external_import');
            })
            ->count();
        $externalCustomers = DB::table('marketplace_customers as mc')
            ->where('mc.marketplace_client_id', $marketplaceId)
            ->whereExists(function ($q) use ($marketplaceId) {
                $q->select(DB::raw(1))->from('orders')
                    ->whereColumn('orders.marketplace_customer_id', 'mc.id')
                    ->where('orders.source', 'external_import')
                    ->where('orders.marketplace_client_id', $marketplaceId);
            })
            ->whereNotExists(function ($q) use ($marketplaceId) {
                $q->select(DB::raw(1))->from('orders')
                    ->whereColumn('orders.marketplace_customer_id', 'mc.id')
                    ->where('orders.source', '!=', 'external_import')
                    ->where('orders.marketplace_client_id', $marketplaceId);
            })
            ->count();

        // 6. Organizers - single query
        $orgStats = MarketplaceOrganizer::where('marketplace_client_id', $marketplaceId)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active")
            ->first();

        // 7. Payouts - single query
        $payoutStats = MarketplacePayout::where('marketplace_client_id', $marketplaceId)
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('pending','approved','processing') THEN amount ELSE 0 END), 0) as pending")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) as completed")
            ->first();

        return [
            'cards' => [
                'total_events' => (int) $eventStats->total,
                'active_events' => (int) $eventStats->active,
                'total_customers' => (int) $customerStats->total,
                'guest_customers' => (int) $customerStats->guests,
                'registered_customers' => (int) $customerStats->registered,
                'total_orders' => $totalOrdersPage,
                'today_orders' => (int) $orderStats->today,
                'paid_orders' => $paidOrdersCount,
                'other_orders' => max(0, $totalOrdersPage - $paidOrdersCount),
                'total_incasari' => $orderRevenue + $serviceOrdersTotal,
                'order_revenue' => $orderRevenue,
                'service_revenue' => $serviceOrdersTotal,
                'commissions' => $commissions,
                // All-time marketplace commissions — cached separately (very expensive query)
                'all_time_commissions' => Cache::remember("mp_alltime_comm_{$marketplaceId}", 3600, fn () =>
                    BillingBreakdown::calculateMarketplaceCommission(
                        $marketplaceId, null, null, (float) ($this->marketplace->commission_rate ?? 5)
                    )
                ),
                'service_orders_total' => $serviceOrdersTotal,
                'total_tickets' => (int) $ticketStats->sold,
                'today_tickets' => (int) $ticketStats->sold_today,
                'total_tickets_db' => $totalTicketsPage,
                'external_tickets' => $externalTickets,
                'external_orders' => $externalOrders,
                'external_customers' => $externalCustomers,
                'total_organizers' => (int) $orgStats->total,
                'active_organizers' => (int) $orgStats->active,
                'pending_payouts_value' => (float) $payoutStats->pending,
                'completed_payouts_value' => (float) $payoutStats->completed,
            ],
        ];
    }

    private function getChartData(int $marketplaceId, Carbon $startDate, Carbon $endDate, int $days, bool $fullMonth = false, bool $excludeLegacy = true): array
    {
        $tz = 'Europe/Bucharest';
        // Current-period bars present real marketplace sales → exclude
        // legacy_import. The prev-year comparison passes excludeLegacy=false
        // because last year's data is mostly migrated (legacy_import); drop
        // it and there's nothing left to compare against.
        $excludedSources = $excludeLegacy
            ? ['test_order', 'pos_test', 'external_import', 'legacy_import']
            : ['test_order', 'pos_test', 'external_import'];
        // "Vânzări" bar = all money collected per day (SUM order.total), same
        // basis as the "Total vânzări" card. Includes multi-event orders (one
        // cart, tickets for several events) which the per-event report shows on
        // its own "Comenzi multi-eveniment" line so the totals still agree.
        $dailySales = Order::where('marketplace_client_id', $marketplaceId)
            ->whereIn('status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('source', $excludedSources)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw("DATE(created_at AT TIME ZONE 'UTC' AT TIME ZONE '{$tz}') as date, SUM(total) as total")
            ->groupBy('date')
            ->pluck('total', 'date')
            ->toArray();

        $labels = [];
        $data = [];
        if ($fullMonth) {
            $monthStart = Carbon::parse($startDate)->timezone($tz)->startOfMonth();
            $monthEnd = Carbon::parse($endDate)->timezone($tz)->endOfMonth();
            $current = $monthStart->copy();
            while ($current <= $monthEnd) {
                $dateKey = $current->format('Y-m-d');
                $labels[] = $current->format('d');
                $data[] = (float) ($dailySales[$dateKey] ?? 0);
                $current->addDay();
            }
        } else {
            $current = Carbon::now($tz)->subDays($days)->startOfDay();
            $end = Carbon::now($tz)->endOfDay();
            while ($current <= $end) {
                $dateKey = $current->format('Y-m-d');
                $labels[] = $current->format($days <= 7 ? 'D' : 'M d');
                $data[] = (float) ($dailySales[$dateKey] ?? 0);
                $current->addDay();
            }
        }

        return ['labels' => $labels, 'data' => $data];
    }

    /**
     * Aggregate "current month chart" series + last year + prediction into a
     * single summary used by the stats grid below the chart. Prediction logic
     * mirrors the JS in dashboard.blade.php so the rendered total matches the
     * dashed prediction line: past days use actuals, today is extrapolated by
     * hours-elapsed, future days use a day-of-week growth ratio against last
     * year (falling back to overall ratio, then to overall daily average).
     *
     * @return array{
     *   sales_so_far: float,
     *   tickets_so_far: int,
     *   prev_year_sales: float,
     *   prev_year_tickets: int,
     *   predicted_sales: float,
     *   predicted_tickets: int,
     * }
     */
    private function computeMonthChartSummary(
        array $chartData,
        array $ticketChartData,
        ?array $prevSales,
        ?array $prevTickets,
        string $mode = 'current',
        ?int $currentDay = null,
        ?int $daysInMonth = null,
        ?Carbon $monthDate = null,
        ?float $futureGrowth = null,
        ?array $forecastHist = null,
    ): array {
        $tz = 'Europe/Bucharest';
        $monthDate = $monthDate ?? Carbon::now($tz)->startOfMonth();
        $daysInMonth = $daysInMonth ?? (int) $monthDate->daysInMonth;
        $currentDay = $currentDay ?? (int) Carbon::now($tz)->day;

        $salesArr = array_map('floatval', $chartData['data'] ?? []);
        $ticketsArr = array_map('intval', $ticketChartData['data'] ?? []);
        $prevSalesArr = array_map('floatval', $prevSales['data'] ?? []);
        $prevTicketsArr = array_map('intval', $prevTickets['data'] ?? []);

        $salesSoFar = array_sum($salesArr);
        $ticketsSoFar = array_sum($ticketsArr);

        $predicted = null;
        $predictedTickets = null;
        // Month in progress: v2 (as of the end of yesterday, see SalesForecastService).
        // Without sales in the 3 previous months (new marketplace) v2 has
        // nothing to learn from, so v1 stays.
        $hasHistory = array_sum(array_map('array_sum', $forecastHist['sales']['recent'] ?? [])) > 0;
        if ($mode === 'current' && $hasHistory) {
            $svc = app(\App\Services\Marketplace\SalesForecastService::class);
            $monthStart = $monthDate->copy()->startOfMonth();
            $predicted = $svc->liveForecast($salesArr, $prevSalesArr, $monthStart, $currentDay, $forecastHist['sales']);
            $predictedTickets = $svc->liveForecast($ticketsArr, $prevTicketsArr, $monthStart, $currentDay, $forecastHist['tickets'] ?? ['recent' => []]);
        }
        $predicted ??= $this->predictMonthlySeries($salesArr, $prevSalesArr, $currentDay, $daysInMonth, $tz, $monthDate, $mode, $futureGrowth);
        $predictedTickets ??= $this->predictMonthlySeries($ticketsArr, $prevTicketsArr, $currentDay, $daysInMonth, $tz, $monthDate, $mode, $futureGrowth);

        return [
            'mode' => $mode,
            'sales_so_far' => $salesSoFar,
            'tickets_so_far' => $ticketsSoFar,
            'prev_year_sales' => array_sum($prevSalesArr),
            'prev_year_tickets' => array_sum($prevTicketsArr),
            'predicted_sales' => (float) array_sum($predicted),
            'predicted_sales_series' => array_map(fn ($v) => round((float) $v, 2), $predicted),
            'predicted_tickets' => (int) round(array_sum($predictedTickets)),
        ];
    }

    /**
     * Frozen forecast history of a month, from the nightly snapshots.
     * verify[i]    = what was predicted for day i+1 at the end of the day before
     * evolution[i] = month total predicted at the end of day i+1
     *
     * @return array{verify: ?array, evolution: ?array, backfilled_until: ?int}
     */
    private function forecastHistory(int $marketplaceId, string $month, int $daysInMonth): array
    {
        $snaps = \App\Models\MarketplaceForecastSnapshot::where('marketplace_client_id', $marketplaceId)
            ->where('month', $month)
            ->where('model', \App\Services\Marketplace\SalesForecastService::MODEL)
            ->get(['as_of_day', 'predicted_sales', 'sales_series', 'backfilled'])
            ->keyBy('as_of_day');

        if ($snaps->isEmpty()) {
            return ['verify' => null, 'evolution' => null, 'backfilled_until' => null];
        }

        $verify = [];
        $evolution = [];
        for ($i = 0; $i < $daysInMonth; $i++) {
            $prevDay = $snaps->get($i);
            $verify[] = $prevDay ? round((float) ($prevDay->sales_series[$i] ?? 0)) : null;
            $own = $snaps->get($i + 1);
            $evolution[] = $own ? round((float) $own->predicted_sales) : null;
        }
        if (count(array_filter($verify, fn ($v) => $v !== null)) === 0) {
            $verify = null;
        }
        $backfilled = $snaps->filter(fn ($s) => $s->backfilled)->keys()->max();

        return ['verify' => $verify, 'evolution' => $evolution, 'backfilled_until' => $backfilled ? (int) $backfilled : null];
    }

    /**
     * Overall YoY growth ratio for the CURRENT month so far, used as the
     * growth basis when the chart is showing a FUTURE month (we have no
     * observations there yet, so we borrow the current month's pace).
     * Returns null if either side has no data — caller falls back to 1.0.
     */
    private function deriveCurrentMonthGrowthRatio(int $marketplaceId, Carbon $now): ?float
    {
        $tz = 'Europe/Bucharest';
        $currMonth = $now->format('Y-m');
        $prevYearMonth = $now->copy()->subYear()->format('Y-m');

        // Reuse the same cache keys populated by the main month flow when
        // viewing the current month — saves a query in the common case.
        $currKey = "mp_dash_chart_{$marketplaceId}_month_{$currMonth}";
        $prevKey = "mp_dash_chart_{$marketplaceId}_prevyear_{$prevYearMonth}";

        $currData = Cache::get($currKey);
        $prevData = Cache::get($prevKey);

        if (!$currData) {
            $currStart = $now->copy()->startOfMonth()->utc();
            $currEnd = $now->copy()->endOfDay()->utc();
            $currDays = $now->daysInMonth;
            $currData = Cache::remember($currKey, 600, fn () => $this->getChartData($marketplaceId, $currStart, $currEnd, $currDays, true));
        }
        if (!$prevData) {
            $prevStart = $now->copy()->subYear()->startOfMonth()->utc();
            $prevEnd = $now->copy()->subYear()->endOfMonth()->endOfDay()->utc();
            $prevDays = $now->copy()->subYear()->daysInMonth;
            $prevData = Cache::remember($prevKey, 86400, fn () => $this->getChartData($marketplaceId, $prevStart, $prevEnd, $prevDays, true, excludeLegacy: false));
        }

        $currDay = (int) $now->day;
        $currSum = 0.0;
        for ($i = 0; $i < $currDay; $i++) {
            $currSum += (float) ($currData['data'][$i] ?? 0);
        }

        // DOW-align prev year (same shift logic as predictMonthlySeries).
        $currMonthStart = $now->copy()->startOfMonth();
        $prevMonthStart = $currMonthStart->copy()->subYear();
        $dowShift = (((int) $currMonthStart->dayOfWeek - (int) $prevMonthStart->dayOfWeek) + 7) % 7;
        $prevSum = 0.0;
        $prevDataArr = $prevData['data'] ?? [];
        for ($i = 0; $i < $currDay; $i++) {
            $idx = $i + $dowShift;
            if ($idx >= 0 && $idx < count($prevDataArr)) {
                $prevSum += (float) ($prevDataArr[$idx] ?? 0);
            }
        }

        if ($currSum <= 0 || $prevSum <= 0) {
            return null;
        }
        return $currSum / $prevSum;
    }

    /**
     * Day-by-day prediction for the month (past actuals + today extrapolated +
     * future forecast). Sum it for the predicted monthly total. The model lives
     * in SalesForecastService so snapshots and the backtest run the same code.
     */
    private function predictMonthlySeries(
        array $current,
        array $prev,
        int $currentDay,
        int $daysInMonth,
        string $tz,
        ?Carbon $monthDate = null,
        string $mode = current,
        ?float $futureGrowth = null,
    ): array {
        $now = Carbon::now($tz);

        return app(\App\Services\Marketplace\SalesForecastService::class)->predict(
            $current,
            $prev,
            ($monthDate ?? $now)->copy()->startOfMonth(),
            $currentDay,
            $now->hour + $now->minute / 60,
            $mode,
            $futureGrowth,
        );
    }

    private function getTicketChartData(int $marketplaceId, Carbon $startDate, Carbon $endDate, int $days, bool $fullMonth = false, bool $excludeLegacy = true): array
    {
        $tz = 'Europe/Bucharest';
        // Prev-year comparison keeps legacy_import (last year's tickets are
        // mostly migrated), otherwise the bar is empty. Current period excludes
        // it. Mirrors getChartData's excludeLegacy handling.
        $excludedSources = $excludeLegacy
            ? ['test_order', 'pos_test', 'external_import', 'legacy_import']
            : ['test_order', 'pos_test', 'external_import'];
        // Count via ticket_types→events→orders (same as the daily report), not
        // the unreliable tickets.marketplace_client_id column, so the chart's
        // ticket bars match the report's tickets_day.
        $dailyTickets = DB::table('tickets as t')
            ->join('ticket_types as tt', 'tt.id', '=', 't.ticket_type_id')
            ->join('events as e', 'e.id', '=', 'tt.event_id')
            ->join('orders as o', 'o.id', '=', 't.order_id')
            ->where('e.marketplace_client_id', $marketplaceId)
            ->whereIn('t.status', ['valid', 'used'])
            ->whereIn('o.status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('o.source', $excludedSources)
            // Test POS nu intra in statistici
            ->whereRaw(\App\Support\TestPos::notTypeSql('tt'))
            ->whereBetween('t.created_at', [$startDate, $endDate])
            ->selectRaw("DATE(t.created_at AT TIME ZONE 'UTC' AT TIME ZONE '{$tz}') as date, COUNT(*) as count")
            ->groupBy('date')
            ->pluck('count', 'date')
            ->toArray();

        $labels = [];
        $data = [];
        if ($fullMonth) {
            $monthStart = Carbon::parse($startDate)->timezone($tz)->startOfMonth();
            $monthEnd = Carbon::parse($endDate)->timezone($tz)->endOfMonth();
            $current = $monthStart->copy();
            while ($current <= $monthEnd) {
                $dateKey = $current->format('Y-m-d');
                $labels[] = $current->format('d');
                $data[] = (int) ($dailyTickets[$dateKey] ?? 0);
                $current->addDay();
            }
        } else {
            $current = Carbon::now($tz)->subDays($days)->startOfDay();
            $end = Carbon::now($tz)->endOfDay();
            while ($current <= $end) {
                $dateKey = $current->format('Y-m-d');
                $labels[] = $current->format($days <= 7 ? 'D' : 'M d');
                $data[] = (int) ($dailyTickets[$dateKey] ?? 0);
                $current->addDay();
            }
        }

        return ['labels' => $labels, 'data' => $data];
    }

    private function computeCurrentMonthStats(int $marketplaceId, string $month = '', bool $refresh = false): array
    {
        $tz = 'Europe/Bucharest';
        $monthDate = $month ? Carbon::createFromFormat('!Y-m', $month, $tz) : Carbon::now($tz);
        $monthStart = $monthDate->copy()->startOfMonth()->utc();
        $monthEnd = $monthDate->copy()->endOfMonth()->endOfDay()->utc();
        $now = Carbon::now($tz);
        $validStatuses = ['paid', 'confirmed', 'completed'];

        // New organizers this month
        $newOrganizers = DB::table('marketplace_organizers')
            ->where('marketplace_client_id', $marketplaceId)
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->count();

        // Live events (happening this month, published, not cancelled)
        $liveEvents = Event::where('marketplace_client_id', $marketplaceId)
            ->where('is_published', true)
            ->where('is_cancelled', false)
            ->where(function ($q) use ($monthStart, $monthEnd) {
                $q->whereBetween('event_date', [$monthStart, $monthEnd])
                    ->orWhereBetween('range_start_date', [$monthStart, $monthEnd])
                    ->orWhere(function ($qq) use ($monthStart, $monthEnd) {
                        $qq->where('range_start_date', '<=', $monthEnd)
                            ->where('range_end_date', '>=', $monthStart);
                    });
            })
            ->where(function ($q) use ($now) {
                $q->where('event_date', '>=', $now->toDateString())
                    ->orWhere('range_end_date', '>=', $now->toDateString());
            })
            ->count();

        // Ended events this month
        $endedEvents = Event::where('marketplace_client_id', $marketplaceId)
            ->where('is_published', true)
            ->where(function ($q) use ($monthStart, $now) {
                $q->whereBetween('event_date', [$monthStart, $now])
                    ->orWhere(function ($qq) use ($monthStart, $now) {
                        $qq->where('range_end_date', '>=', $monthStart)
                            ->where('range_end_date', '<', $now);
                    });
            })
            ->count();

        // Order scope for the month counts below (subquery avoids loading IDs).
        $eventSubquery = function ($sub) use ($marketplaceId) {
            $sub->select('id')->from('events')->where('marketplace_client_id', $marketplaceId);
        };

        $orderScope = function ($q) use ($marketplaceId, $eventSubquery) {
            $q->where('orders.marketplace_client_id', $marketplaceId)
                ->orWhereIn('orders.marketplace_event_id', $eventSubquery)
                ->orWhereIn('orders.event_id', $eventSubquery);
        };

        // "Total vânzări" = money actually collected from sales this month =
        // SUM(order.total). A package counts at the price paid for it (not the
        // sum of its component products), which is exactly what order.total is.
        // Matches billing-breakdown's "Încasări totale".
        $totalSales = (float) Order::where($orderScope)
            ->whereIn('status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('source', ['test_order', 'pos_test', 'external_import', 'legacy_import'])
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->sum('total');

        // "Venituri brute" = commission AmBilet actually earned this month, via
        // the authoritative SalesBreakdownService (floor/leisure/per-type aware
        // — the raw commission_amount is 0 for POS/leisure). One month-scoped
        // build per event (not per event × per day), cached on its own key so
        // the expensive part isn't recomputed on every dashboard load.
        $isPastMonth = $monthDate->copy()->endOfMonth()->lt(Carbon::now($tz)->startOfMonth());
        $totalCommission = $this->monthValue(
            'commission', $marketplaceId, $monthDate->format('Y-m'),
            "mp_month_comm_svc_v2_{$marketplaceId}_{$monthDate->format('Y-m')}",
            $isPastMonth ? 86400 : 900,
            fn () => $this->monthCommissionViaService($marketplaceId, $monthStart, $monthEnd)
        );

        // Tickets sold this month — efficient join instead of nested whereHas
        $ticketsSold = Ticket::join('ticket_types', 'tickets.ticket_type_id', '=', 'ticket_types.id')
            ->join('events', 'ticket_types.event_id', '=', 'events.id')
            ->where('events.marketplace_client_id', $marketplaceId)
            ->whereIn('tickets.status', ['valid', 'used'])
            ->whereBetween('tickets.created_at', [$monthStart, $monthEnd])
            // Test POS nu intra in statistici
            ->whereRaw(\App\Support\TestPos::notTypeSql('ticket_types'))
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))->from('orders')
                    ->whereColumn('orders.id', 'tickets.order_id')
                    ->whereNotIn('orders.source', ['external_import', 'test_order', 'pos_test']);
            })
            ->count();

        // New customers this month — exclude those created only via external import
        $newCustomers = MarketplaceCustomer::where('marketplace_client_id', $marketplaceId)
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->whereExists(function ($q) use ($marketplaceId) {
                $q->select(\DB::raw(1))->from('orders')
                    ->whereColumn('orders.marketplace_customer_id', 'marketplace_customers.id')
                    ->where('orders.source', '!=', 'external_import')
                    ->where('orders.marketplace_client_id', $marketplaceId);
            })
            ->count();

        // Orders this month (paid + confirmed + completed + refunded, excl cancelled)
        $monthOrders = Order::where($orderScope)
            ->whereIn('orders.status', ['paid', 'confirmed', 'completed', 'refunded'])
            ->whereNotIn('orders.source', ['test_order', 'pos_test', 'external_import', 'legacy_import'])
            ->whereBetween('orders.created_at', [$monthStart, $monthEnd])
            ->count();

        $vat = $this->computeMonthVat($marketplaceId, $monthDate, (float) $totalCommission, $refresh);

        // Average daily sales. For the in-progress month, divide by the days
        // elapsed so far (so a mid-month value isn't deflated by future empty
        // days); for a past month, divide by its full day count.
        $isCurrentMonth = $monthDate->isSameMonth($now) && $monthDate->isSameYear($now);
        $daysForAvg = $isCurrentMonth ? max(1, $now->day) : $monthDate->daysInMonth;
        $avgDailySales = $daysForAvg > 0 ? $totalSales / $daysForAvg : 0;

        return [
            'month_label' => $monthDate->translatedFormat('F Y'),
            'new_organizers' => $newOrganizers,
            'live_events' => $liveEvents,
            'ended_events' => $endedEvents,
            'total_sales' => $totalSales,
            'total_commission' => $totalCommission,
            'tickets_sold' => $ticketsSold,
            'new_customers' => $newCustomers,
            'vat' => $vat,
            'month_orders' => $monthOrders,
            'avg_daily_sales' => $avgDailySales,
            'avg_daily_sales_days' => $daysForAvg,
            'currency' => $this->marketplace->currency ?? 'RON',
        ];
    }

    /**
     * Marketplace VAT due for the month: VAT on the commission earned (on-top
     * commission paid by the customer + included commission invoiced to the
     * organizer, both at the marketplace rate), VAT on services, and the VAT
     * snapshotted on orders for the return fee and the cultural card surcharge.
     * Only sales from `vat_payer_since` onwards carry VAT.
     *
     * @return array{total: float, commission: float, services: float, other: float, rate: float, from_label: ?string}
     */
    private function computeMonthVat(int $marketplaceId, Carbon $monthDate, float $totalCommission, bool $refresh = false): array
    {
        $empty = ['total' => 0.0, 'commission' => 0.0, 'services' => 0.0, 'other' => 0.0, 'rate' => 0.0, 'from_label' => null];
        $client = $this->marketplace;
        if (!$client || !$client->vat_payer) {
            return $empty;
        }

        $monthStart = $monthDate->copy()->startOfMonth();
        $monthEnd = $monthDate->copy()->endOfMonth()->endOfDay();
        $since = $client->vatPayerSince();
        if ($since && $since->gt($monthEnd)) {
            return $empty;
        }
        $vatStart = ($since && $since->gt($monthStart)) ? Carbon::instance($since) : $monthStart->copy();
        $rate = $client->vatRate($vatStart);
        if ($rate <= 0) {
            return $empty;
        }

        $fromUtc = $vatStart->copy()->utc();
        $toUtc = $monthEnd->copy()->utc();

        $todayStart = Carbon::now('Europe/Bucharest')->startOfDay();
        if ($monthEnd->gte($todayStart)) {
            // Current month: closed days (one build per event over the window,
            // cached per day) + today's commission from the daily report itself,
            // so the card moves with the "Raport vânzări pe zi" table and agrees
            // with the sum of its "+TVA" values.
            $commissionBase = 0.0;
            if ($vatStart->lt($todayStart)) {
                $yesterdayEnd = $todayStart->copy()->subSecond();
                $commissionBase = (float) Cache::remember(
                    "mp_vat_comm_closed_v1_{$marketplaceId}_{$vatStart->format('Y-m-d')}_{$yesterdayEnd->format('Y-m-d')}",
                    86400,
                    fn () => $this->monthCommissionViaService($marketplaceId, $vatStart->copy()->utc(), $yesterdayEnd->copy()->utc())
                );
            }
            $todayRows = app(\App\Services\Marketplace\DailySalesReportService::class)
                ->rowsCached($marketplaceId, $todayStart->format('Y-m-d'));
            $commissionBase += (float) array_sum(array_column($todayRows, 'commission_day'));
        } elseif ($vatStart->equalTo($monthStart)) {
            // Closed month fully under VAT → the month commission already computed.
            $commissionBase = $totalCommission;
        } else {
            $key = "mp_month_comm_svc_v2_{$marketplaceId}_{$monthDate->format('Y-m')}_from_{$vatStart->format('Y-m-d')}";
            if ($refresh) {
                $commissionBase = $this->monthCommissionViaService($marketplaceId, $fromUtc, $toUtc);
                Cache::put($key, $commissionBase, 1200);
            } else {
                $isPastMonth = $monthEnd->lt(Carbon::now('Europe/Bucharest')->startOfMonth());
                $commissionBase = Cache::remember($key, $isPastMonth ? 86400 : 900,
                    fn () => $this->monthCommissionViaService($marketplaceId, $fromUtc, $toUtc));
            }
        }
        $commissionVat = round((float) $commissionBase * $rate / 100, 2);

        $otherVat = (float) Order::where('marketplace_client_id', $marketplaceId)
            ->whereIn('status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('source', ['test_order', 'pos_test', 'external_import', 'legacy_import'])
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->selectRaw("COALESCE(SUM(COALESCE((meta->>'insurance_vat')::numeric, 0) + COALESCE((meta->>'cultural_card_vat')::numeric, 0)), 0) as total")
            ->value('total');

        $servicesVat = (float) ServiceOrder::where('marketplace_client_id', $marketplaceId)
            ->where('payment_status', 'paid')
            ->whereBetween('paid_at', [$fromUtc, $toUtc])
            ->sum('tax');

        return [
            'total' => round($commissionVat + $servicesVat + $otherVat, 2),
            'commission' => $commissionVat,
            'services' => round($servicesVat, 2),
            'other' => round($otherVat, 2),
            'rate' => $rate,
            'from_label' => $vatStart->equalTo($monthStart) ? null : $vatStart->translatedFormat('d M'),
        ];
    }

    private function computeMonthlyBilling(int $marketplaceId, string $month = ''): array
    {
        $tz = 'Europe/Bucharest';
        $monthDate = $month ? Carbon::createFromFormat('!Y-m', $month, $tz) : Carbon::now($tz);
        $monthStart = $monthDate->copy()->startOfMonth()->utc();
        $monthEnd = $monthDate->copy()->endOfMonth()->endOfDay()->utc();

        // If billing_starts_at is set and falls in the current month, use it as period start
        $billingStartsAt = $this->marketplace->billing_starts_at ?? null;
        if ($billingStartsAt) {
            $billingStart = Carbon::parse($billingStartsAt, $tz)->startOfDay()->utc();
            if ($billingStart->between($monthStart, $monthEnd)) {
                $monthStart = $billingStart;
            }
        }

        $validStatuses = ['paid', 'confirmed', 'completed', 'refunded'];

        // Commission rate from marketplace client settings (Tixello rate)
        $commissionRate = (float) ($this->marketplace->commission_rate ?? 0);

        // Include orders for marketplace events — subquery instead of loading IDs
        $eventSub = function ($sub) use ($marketplaceId) {
            $sub->select('id')->from('events')->where('marketplace_client_id', $marketplaceId);
        };
        $billingScope = function ($q) use ($marketplaceId, $eventSub) {
            $q->where('orders.marketplace_client_id', $marketplaceId)
                ->orWhereIn('orders.marketplace_event_id', $eventSub)
                ->orWhereIn('orders.event_id', $eventSub);
        };

        // 1. Ticketing: commission base = sum of tickets.price for sold and
        //    refunded tickets in the period. Mirrors BillingBreakdown's
        //    ticketBaseTotal exactly so the two views agree to the RON.
        //
        //    Historical bug: the old query multiplied orders.total × rate.
        //    For added_on_top events, orders.total INCLUDES the commission
        //    the customer paid on top of face value, so `rate × orders.total`
        //    double-counted the commission (a 100 lei ticket sold as 105
        //    would produce 5.25 lei instead of 5 lei). Aligning on tickets
        //    .price (face value) removes the loop-back.

        // orders.total still surfaces as "Comenzi" in the stats card
        // above the billing card; it's not the commission base anymore.
        $orderRevenue = (float) Order::where($billingScope)
            ->whereIn('status', $validStatuses)
            ->whereNotIn('source', ['test_order', 'pos_test', 'external_import', 'legacy_import'])
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->sum('total');

        // Sum of tickets.price over the marketplace-scoped orders in the
        // month, counting tickets that are either currently sold
        // (status IN valid/used and NOT refund_status=refunded) or
        // refunded outright. Matches BillingBreakdown's ticket loop.
        $ticketCommissionBase = (float) \DB::table('tickets as t')
            ->join('orders as o', 'o.id', '=', 't.order_id')
            ->where(function ($q) use ($marketplaceId, $eventSub) {
                $q->where('o.marketplace_client_id', $marketplaceId)
                    ->orWhereIn('o.marketplace_event_id', $eventSub)
                    ->orWhereIn('o.event_id', $eventSub);
            })
            ->whereNotIn('o.source', ['test_order', 'pos_test', 'external_import', 'legacy_import'])
            // Test POS nu intra in statistici
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 't.ticket_type_id'))
            ->whereBetween('t.created_at', [$monthStart, $monthEnd])
            ->where(function ($q) {
                $q->where(function ($q2) {
                    $q2->whereIn('t.status', ['valid', 'used'])
                        ->where(function ($q3) {
                            $q3->whereNull('t.refund_status')
                                ->orWhere('t.refund_status', '<>', 'refunded');
                        });
                })->orWhere('t.refund_status', 'refunded');
            })
            ->sum(\DB::raw('COALESCE(t.price, 0)'));

        $ticketingCommission = round($ticketCommissionBase * ($commissionRate / 100), 2);

        // 2. Service orders for current month, grouped by service_type
        $serviceBreakdown = ServiceOrder::where('marketplace_client_id', $marketplaceId)
            ->whereIn('status', ['active', 'completed'])
            ->where('payment_status', 'paid')
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->selectRaw('service_type, COALESCE(SUM(subtotal), 0) as total') // subtotal = NET of the marketplace VAT (equal to total on orders without VAT)
            ->groupBy('service_type')
            ->pluck('total', 'service_type')
            ->toArray();

        $serviceLabels = [
            'featuring' => 'Promovare Eveniment',
            'email' => 'Email Marketing',
            'tracking' => 'Ad Tracking',
            'campaign' => 'Creare Campanie',
        ];

        // Always show all service types, even if 0
        // Tixello collects only TIXELLO_SHARE of each service order; the rest stays with the marketplace operator.
        $services = [];
        $servicesTotal = 0;
        foreach ($serviceLabels as $type => $label) {
            $gross = (float) ($serviceBreakdown[$type] ?? 0);
            $amount = round($gross * ServiceOrder::TIXELLO_SHARE, 2);
            $services[] = [
                'type' => $type,
                'label' => $label,
                'amount' => $amount,
            ];
            $servicesTotal += $amount;
        }

        return [
            'month_label' => $monthDate->translatedFormat('F Y'),
            'commission_rate' => $commissionRate,
            'order_revenue' => $orderRevenue,
            // Actual base the commission is computed on — sum of
            // tickets.price (face value). Surfaced separately from
            // order_revenue because the two diverge on added_on_top
            // events and the "Comision X% din Y" label needs the base
            // that yields the shown total.
            'ticket_commission_base' => round($ticketCommissionBase, 2),
            'ticketing_commission' => $ticketingCommission,
            'services' => $services,
            'services_total' => $servicesTotal,
            'grand_total' => $ticketingCommission + $servicesTotal,
            'currency' => $this->marketplace->currency ?? 'RON',
        ];
    }

    private function computeTodayStats(int $marketplaceId): array
    {
        $tz = 'Europe/Bucharest';
        $todayStart = Carbon::now($tz)->startOfDay()->utc();
        $todayEnd = Carbon::now($tz)->endOfDay()->utc();
        $validStatuses = ['paid', 'confirmed', 'completed'];

        $eventSubquery = function ($sub) use ($marketplaceId) {
            $sub->select('id')->from('events')->where('marketplace_client_id', $marketplaceId);
        };

        $orderScope = function ($q) use ($marketplaceId, $eventSubquery) {
            $q->where('orders.marketplace_client_id', $marketplaceId)
                ->orWhereIn('orders.marketplace_event_id', $eventSubquery)
                ->orWhereIn('orders.event_id', $eventSubquery);
        };

        $orderStats = Order::where($orderScope)
            ->whereNotIn('orders.source', ['test_order', 'pos_test', 'external_import', 'legacy_import'])
            ->whereBetween('orders.created_at', [$todayStart, $todayEnd])
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw("SUM(CASE WHEN status IN ('paid','confirmed','completed') THEN 1 ELSE 0 END) as paid_orders")
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_orders")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_orders")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders")
            ->selectRaw("SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) as expired_orders")
            ->selectRaw("SUM(CASE WHEN status IN ('refunded','partially_refunded') THEN 1 ELSE 0 END) as refunded_orders")
            ->selectRaw("SUM(CASE WHEN status IN ('paid','confirmed','completed') THEN \"total\" ELSE 0 END) as revenue")
            ->selectRaw("SUM(CASE WHEN status IN ('paid','confirmed','completed') THEN COALESCE(commission_amount, 0) ELSE 0 END) as commission_from_db")
            ->first();

        $ticketsSold = (int) Ticket::join('ticket_types', 'tickets.ticket_type_id', '=', 'ticket_types.id')
            ->join('events', 'ticket_types.event_id', '=', 'events.id')
            ->where('events.marketplace_client_id', $marketplaceId)
            ->whereIn('tickets.status', ['valid', 'used'])
            // Exclude Test POS smoke-test tickets so the "today" card matches
            // the daily report (which excludes them via SalesBreakdownService).
            ->whereRaw("COALESCE((ticket_types.meta->>'is_test')::boolean, false) = false")
            ->whereBetween('tickets.created_at', [$todayStart, $todayEnd])
            ->count();

        $customerStats = MarketplaceCustomer::where('marketplace_client_id', $marketplaceId)
            ->whereBetween('created_at', [$todayStart, $todayEnd])
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN password IS NOT NULL THEN 1 ELSE 0 END) as registered')
            ->selectRaw('SUM(CASE WHEN password IS NULL THEN 1 ELSE 0 END) as guests')
            ->first();

        $eventsPublished = (int) Event::where('marketplace_client_id', $marketplaceId)
            ->where('is_published', true)
            ->whereBetween('created_at', [$todayStart, $todayEnd])
            ->count();

        // Money/ticket cards must MATCH the "Raport vânzări pe zi" totals — both
        // reflect the authoritative SalesBreakdownService (floor-aware, leisure-
        // aware) rather than SUM(orders.total) + a flat rate. Reuse the (cached)
        // per-event daily report for today and sum its "Azi" columns so the two
        // panels can never disagree. The status breakdown (pending/failed/...)
        // below stays from the raw query — it's informational and not part of
        // the paid-sales report. Same cache slot as the report table, so a page
        // load builds today's report once, not twice.
        $todayDate = Carbon::now($tz)->toDateString();
        $dailyRows = app(\App\Services\Marketplace\DailySalesReportService::class)->rowsCached($marketplaceId, $todayDate);
        $reportOrders = (int) array_sum(array_column($dailyRows, 'orders_day'));
        $reportTickets = (int) array_sum(array_column($dailyRows, 'tickets_day'));
        $reportRevenue = (float) array_sum(array_column($dailyRows, 'sales_day'));
        $reportCommission = (float) array_sum(array_column($dailyRows, 'commission_day'));

        return [
            'total_orders' => $reportOrders,
            'paid_orders' => $reportOrders,
            'pending_orders' => (int) ($orderStats->pending_orders ?? 0),
            'failed_orders' => (int) ($orderStats->failed_orders ?? 0),
            'cancelled_orders' => (int) ($orderStats->cancelled_orders ?? 0),
            'expired_orders' => (int) ($orderStats->expired_orders ?? 0),
            'refunded_orders' => (int) ($orderStats->refunded_orders ?? 0),
            'revenue' => $reportRevenue,
            'commission' => $reportCommission,
            'tickets_sold' => $reportTickets,
            'new_customers' => (int) ($customerStats->total ?? 0),
            'registered_customers' => (int) ($customerStats->registered ?? 0),
            'guest_customers' => (int) ($customerStats->guests ?? 0),
            'events_published' => $eventsPublished,
            'date_label' => Carbon::now($tz)->translatedFormat('d F Y'),
        ];
    }

    /**
     * Authoritative marketplace commission for a month — one month-scoped
     * SalesBreakdownService build per event that had a paid sale in the window
     * (floor/leisure/per-type aware). Cached by the caller. Much cheaper than
     * summing per-day reports (one build per event, not per event × per day).
     */
    private function monthCommissionViaService(int $marketplaceId, Carbon $monthStart, Carbon $monthEnd): float
    {
        // Discover events through their tickets (same as the daily report) so
        // events that appear only in multi-event carts are included.
        $eventIds = DB::table('tickets as t')
            ->join('ticket_types as tt', 'tt.id', '=', 't.ticket_type_id')
            ->join('events as e', 'e.id', '=', 'tt.event_id')
            ->join('orders as o', 'o.id', '=', 't.order_id')
            ->where('e.marketplace_client_id', $marketplaceId)
            ->whereIn('t.status', ['valid', 'used'])
            ->whereIn('o.status', ['paid', 'confirmed', 'completed'])
            ->whereNotIn('o.source', ['test_order', 'pos_test', 'external_import', 'legacy_import'])
            // Test POS nu intra in statistici
            ->whereRaw(\App\Support\TestPos::notTypeSql('tt'))
            ->whereBetween('o.created_at', [$monthStart, $monthEnd])
            ->distinct()
            ->pluck('e.id');

        $svc = app(\App\Services\Marketplace\SalesBreakdownService::class);
        // Load all events in one query instead of Event::find() per iteration.
        $events = Event::whereIn('id', $eventIds->all())->get()->keyBy('id');
        $sum = 0.0;
        foreach ($eventIds as $eid) {
            $event = $events->get((int) $eid);
            if (!$event) {
                continue;
            }
            $bd = $svc->build($event, $monthStart, $monthEnd, exactBounds: true);
            $sum += (float) $bd['total_commission'] + (float) ($bd['total_commission_kept_from_refunds'] ?? 0);
        }

        return round($sum, 2);
    }

    /**
     * Stats for the featured event (FEATURED_EVENT_ID) shown in the admin-only
     * dashboard block: tickets / sales / commission split online vs POS,
     * per-day averages, and today. Null when the event doesn't exist or isn't
     * this marketplace's. Cached 5 min (four SalesBreakdownService builds).
     */
    private function computeFeaturedEventStats(int $marketplaceId, bool $refresh = false): ?array
    {
        $event = Event::find(self::FEATURED_EVENT_ID);
        if (!$event || (int) $event->marketplace_client_id !== $marketplaceId) {
            return null;
        }

        // The warm cron refreshes it (put, 20 min) so no user request pays the
        // six SalesBreakdownService builds; 5 min if the cron is not running.
        $key = 'mp_event_stats_v8_' . self::FEATURED_EVENT_ID;
        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember(
            $key,
            $refresh ? 1200 : 300,
            function () use ($event) {
                $svc = app(\App\Services\Marketplace\SalesBreakdownService::class);
                $tz = 'Europe/Bucharest';
                $todayStart = Carbon::now($tz)->startOfDay()->utc();
                $todayEnd = Carbon::now($tz)->endOfDay()->utc();

                // per_type rows key the ticket count as 'qty'. Biletul-parinte al
                // unui pachet nu e bilet fizic (poarta doar pretul) — componentele
                // lui sunt deja numarate separat, deci il sarim ca sa nu dublam.
                $tk = fn (array $bd) => (int) collect($bd['per_type'] ?? [])
                    ->reject(fn ($r) => ($r['tt']->service_category ?? null) === 'package')
                    ->sum('qty');
                $comm = fn (array $bd) => (float) ($bd['total_commission'] ?? 0) + (float) ($bd['total_commission_kept_from_refunds'] ?? 0);

                $full = $svc->build($event);
                $online = $svc->build($event, excludePos: true);
                $pos = $svc->build($event, onlyPos: true);
                $today = $svc->build($event, $todayStart, $todayEnd, exactBounds: true);

                $firstSale = Ticket::where(function ($q) use ($event) {
                        $q->where('event_id', $event->id)->orWhere('marketplace_event_id', $event->id);
                    })
                    ->whereIn('status', ['valid', 'used'])
                    ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q))
                    ->min('created_at');
                $days = $firstSale
                    ? max(1, Carbon::parse($firstSale)->timezone($tz)->startOfDay()->diffInDays(Carbon::now($tz)->startOfDay()) + 1)
                    : 1;

                // Last 30 days daily series (sales = Σ ticket.price, tickets =
                // count) for the mini trend chart. One grouped query.
                //
                // Match tickets the SAME way SalesBreakdownService does — by
                // tickets.event_id OR tickets.marketplace_event_id — NOT by
                // joining ticket_types.event_id. The latter linkage misses
                // events (e.g. leisure/Sf. Ana) whose tickets carry event_id
                // directly but whose ticket_types row resolves differently,
                // which left this chart empty while the aggregate cards showed
                // real numbers.
                $since = Carbon::now($tz)->subDays(29)->startOfDay()->utc();
                // POS source list (leisure POS + mobile POS app) — shared with
                // SalesBreakdownService so the online/POS split matches the cards.
                $posList = "'" . implode("','", \App\Services\Marketplace\SalesBreakdownService::POS_SOURCES) . "'";
                // Biletele-parinte de pachet nu se numara (doar componentele lor); pretul ramane in vanzari.
                $notPkg = "ptt.service_category IS DISTINCT FROM 'package'";
                $dailyRaw = \Illuminate\Support\Facades\DB::table('tickets as t')
                    ->join('orders as o', 'o.id', '=', 't.order_id')
                    ->leftJoin('ticket_types as ptt', 'ptt.id', '=', 't.ticket_type_id')
                    ->where(function ($q) use ($event) {
                        $q->where('t.event_id', $event->id)
                          ->orWhere('t.marketplace_event_id', $event->id);
                    })
                    ->whereIn('t.status', ['valid', 'used'])
                    ->whereIn('o.status', ['paid', 'confirmed', 'completed'])
                    ->whereNotIn('o.source', ['test_order', 'pos_test', 'external_import', 'legacy_import'])
                    // Test POS nu intra in statistici
                    ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 't.ticket_type_id'))
                    ->whereBetween('t.created_at', [$since, $todayEnd])
                    ->selectRaw("DATE(t.created_at AT TIME ZONE 'UTC' AT TIME ZONE '{$tz}') as d,
                        COUNT(*) FILTER (WHERE {$notPkg}) as tickets,
                        COALESCE(SUM(t.price), 0) as sales,
                        COUNT(*) FILTER (WHERE o.source IN ({$posList}) AND {$notPkg}) as tickets_pos,
                        COUNT(*) FILTER (WHERE o.source NOT IN ({$posList}) AND {$notPkg}) as tickets_online,
                        COALESCE(SUM(t.price) FILTER (WHERE o.source IN ({$posList})), 0) as sales_pos,
                        COALESCE(SUM(t.price) FILTER (WHERE o.source NOT IN ({$posList})), 0) as sales_online")
                    ->groupBy('d')
                    ->get()
                    ->keyBy('d');
                $dailyLabels = [];
                $dailyDayNum = [];
                $dailyWeekend = [];
                $dailySales = [];
                $dailyTickets = [];
                $dailySalesOnline = [];
                $dailySalesPos = [];
                $dailyTicketsOnline = [];
                $dailyTicketsPos = [];
                $cursor = Carbon::now($tz)->subDays(29)->startOfDay();
                for ($i = 0; $i < 30; $i++) {
                    $k = $cursor->format('Y-m-d');
                    $row = $dailyRaw[$k] ?? null;
                    $dailyLabels[] = $cursor->format('d.m');
                    $dailyDayNum[] = $cursor->format('j');      // day of month, no leading zero
                    $dailyWeekend[] = $cursor->isWeekend();      // Sat/Sun
                    $dailySales[] = (float) ($row->sales ?? 0);
                    $dailyTickets[] = (int) ($row->tickets ?? 0);
                    $dailySalesOnline[] = (float) ($row->sales_online ?? 0);
                    $dailySalesPos[] = (float) ($row->sales_pos ?? 0);
                    $dailyTicketsOnline[] = (int) ($row->tickets_online ?? 0);
                    $dailyTicketsPos[] = (int) ($row->tickets_pos ?? 0);
                    $cursor->addDay();
                }

                // Settlement (compensare) pentru perioada in derulare (jumatate-de-luna
                // 1-15 sau 16-end). Mirror 1:1 al endpointului /leisure/settlement +
                // al algoritmului din leisure-deconturi.php buildSettlePeriods(): sare
                // perioadele care au inceput inainte de PROJECT_START (partiale).
                $projectStart = Carbon::parse('2026-07-15', $tz)->startOfDay();
                $now = Carbon::now($tz);
                $period = $this->resolveCurrentHalfMonthPeriod($now, $projectStart, $tz);
                $settlement = null;
                if ($period !== null) {
                    $sFrom = $period['from'];
                    $sTo = $period['to'];
                    // Foloseste EXACT aceleasi flag-uri ca /leisure/settlement (dateColumn: paid_at)
                    $sOnline = $svc->build($event, $sFrom, $sTo, excludePos: true, dateColumn: 'paid_at');
                    $sPos    = $svc->build($event, $sFrom, $sTo, onlyPos: true,   dateColumn: 'paid_at');
                    $gO = round((float) $sOnline['total_revenue'], 2);
                    $cO = round((float) $sOnline['total_commission'], 2);
                    $nO = round($gO - $cO, 2);
                    $gP = round((float) $sPos['total_revenue'], 2);
                    $cP = round((float) $sPos['total_commission'], 2);
                    // Cash/card physical: mirror endpoint (POS orders, filter meta payment_method)
                    /* ACEEASI lista ca $sPos de mai sus, care vine din
                       SalesBreakdownService. Altfel blocul se contrazice singur:
                       `gross`/`comision` ar numara alte comenzi decat `cash`/`card`,
                       si suma cash+card ar putea depasi gross-ul.
                       Aici ramasese doar 'pos', deci vanzarile din aplicatia
                       mobila ('pos_app') nu intrau in defalcarea cash/card.
                       `venue_owner_pos` e lasat deoparte INTENTIONAT de serviciu,
                       ca sa nu schimbe retroactiv calculul de payout — vezi
                       comentariul de la SalesBreakdownService::POS_SOURCES. */
                    $posOrders = Order::where('event_id', $event->id)
                        ->whereIn('status', ['paid', 'completed'])
                        ->whereIn('source', \App\Services\Marketplace\SalesBreakdownService::POS_SOURCES)
                        // Comenzile doar cu bilete Test POS (vechi, cu sursa pos_app) nu intra in cash/card
                        ->where(function ($w) {
                            $w->whereNotExists(function ($q) {
                                $q->select(DB::raw(1))->from('tickets')
                                    ->join('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
                                    ->whereColumn('tickets.order_id', 'orders.id')
                                    ->whereRaw(\App\Support\TestPos::typeSql('ticket_types'));
                            })->orWhereExists(function ($q) {
                                $q->select(DB::raw(1))->from('tickets')
                                    ->whereColumn('tickets.order_id', 'orders.id')
                                    ->tap(fn ($q2) => \App\Support\TestPos::excludeTickets($q2, 'tickets.ticket_type_id'));
                            });
                        })
                        ->whereBetween('paid_at', [$sFrom->copy()->utc(), $sTo->copy()->utc()]);
                    $cash = round((float) (clone $posOrders)->whereRaw("meta->>'payment_method' = 'cash'")->sum('total'), 2);
                    $card = round((float) (clone $posOrders)->whereRaw("meta->>'payment_method' = 'card'")->sum('total'), 2);
                    // Compensare: AmBilet datoreaza net-ul online; locatia datoreaza comisionul POS
                    // plus TVA-ul pe tot comisionul (il plateste pe factura organizator)
                    $vatWin = \App\Services\Marketplace\LeisureCommissionVat::window($event, $sFrom, $sTo);
                    $taxed = \App\Services\Marketplace\LeisureCommissionVat::taxableBreakdowns($svc, $event, $sFrom, $sTo, $sOnline, $sPos);
                    $commVat = $taxed === null ? 0.0 : \App\Services\Marketplace\LeisureCommissionVat::vat(
                        round((float) $taxed[0]['total_commission'] + (float) $taxed[1]['total_commission'], 2),
                        (float) ($vatWin['rate'] ?? 0)
                    );
                    $ambiletOwes = $nO;
                    $venueOwes = round($cP + $commVat, 2);
                    $net = round($ambiletOwes - $venueOwes, 2);
                    $settlement = [
                        'period_from' => $sFrom->toDateString(),
                        'period_to'   => $sTo->toDateString(),
                        'online' => ['gross' => $gO, 'commission' => $cO, 'net' => $nO],
                        'pos'    => ['gross' => $gP, 'commission' => $cP, 'cash' => $cash, 'card' => $card],
                        'balance' => [
                            'ambilet_owes_venue' => $ambiletOwes,
                            'venue_owes_ambilet' => $venueOwes,
                            'commission_vat' => $commVat,
                            'net' => $net,
                            'direction' => $net > 0 ? 'ambilet_to_venue' : ($net < 0 ? 'venue_to_ambilet' : 'settled'),
                            'amount' => abs($net),
                        ],
                    ];
                }

                return [
                    'event_id' => $event->id,
                    'daily_labels' => $dailyLabels,
                    'daily_day_num' => $dailyDayNum,
                    'daily_weekend' => $dailyWeekend,
                    'daily_sales' => $dailySales,
                    'daily_tickets' => $dailyTickets,
                    'daily_sales_online' => $dailySalesOnline,
                    'daily_sales_pos' => $dailySalesPos,
                    'daily_tickets_online' => $dailyTicketsOnline,
                    'daily_tickets_pos' => $dailyTicketsPos,
                    'event_name' => $event->getTranslation('title', 'ro') ?: $event->getTranslation('title', 'en') ?: ('Event #' . $event->id),
                    'currency' => $event->marketplaceClient?->currency ?? 'RON',
                    'tickets_total' => $tk($full), 'tickets_online' => $tk($online), 'tickets_pos' => $tk($pos),
                    'sales_total' => (float) $full['total_revenue'], 'sales_online' => (float) $online['total_revenue'], 'sales_pos' => (float) $pos['total_revenue'],
                    'comm_total' => $comm($full), 'comm_online' => $comm($online), 'comm_pos' => $comm($pos),
                    'days' => $days,
                    'tickets_today' => $tk($today), 'sales_today' => (float) $today['total_revenue'], 'comm_today' => $comm($today),
                    'settlement' => $settlement,
                ];
            }
        );
    }

    /**
     * Determina perioada jumatate-de-luna in derulare azi (sau proxima urmatoare
     * daca azi este inainte de PROJECT_START). Mirror JS in leisure-deconturi.php.
     *
     * Regula: sare perioadele care ar fi inceput inainte de PROJECT_START (partiale).
     * Ex: project=15.07.2026 → prima perioada valida e 16-31 iulie (1-15 iul e sarita).
     *
     * @return array{from: Carbon, to: Carbon}|null
     */
    private function resolveCurrentHalfMonthPeriod(Carbon $today, Carbon $projectStart, string $tz): ?array
    {
        $year = (int) $projectStart->year;
        $month = (int) $projectStart->month;
        $sd = (int) $projectStart->day;
        $half = 1;
        if ($sd === 1) { $half = 1; }
        elseif ($sd === 16) { $half = 2; }
        elseif ($sd < 16) { $half = 2; }
        else { $half = 1; $month++; if ($month > 12) { $month = 1; $year++; } }

        for ($i = 0; $i < 500; $i++) {
            $fromDay = $half === 1 ? 1 : 16;
            $from = Carbon::create($year, $month, $fromDay, 0, 0, 0, $tz)->startOfDay();
            $to = $half === 1
                ? Carbon::create($year, $month, 15, 0, 0, 0, $tz)->endOfDay()
                : $from->copy()->endOfMonth()->endOfDay();

            // Azi cade in interval? (or before it — take the next upcoming)
            if ($today->lte($to)) {
                return ['from' => $from, 'to' => $to];
            }
            if ($half === 1) { $half = 2; }
            else { $half = 1; $month++; if ($month > 12) { $month = 1; $year++; } }
        }
        return null;
    }
}
