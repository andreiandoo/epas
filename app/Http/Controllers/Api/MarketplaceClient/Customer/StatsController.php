<?php

namespace App\Http\Controllers\Api\MarketplaceClient\Customer;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\MarketplaceCustomer;
use App\Models\MarketplaceEvent;
use App\Models\MarketplaceEventCategory;
use App\Models\Artist;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\Gamification\CustomerPoints;
use App\Models\Gamification\CustomerExperience;
use App\Models\Gamification\CustomerBadge;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class StatsController extends BaseController
{
    /**
     * Get customer dashboard stats
     */
    public function index(Request $request): JsonResponse
    {
        $customer = $this->requireCustomer($request);

        // Orders stats
        $totalOrders = Order::where('marketplace_customer_id', $customer->id)->count();
        $paidStatuses = ['paid', 'confirmed', 'completed'];

        $completedOrders = Order::where('marketplace_customer_id', $customer->id)
            ->whereIn('status', $paidStatuses)
            ->count();

        // Tickets stats
        $totalTickets = Order::where('marketplace_customer_id', $customer->id)
            ->whereIn('status', $paidStatuses)
            ->withCount('tickets')
            ->get()
            ->sum('tickets_count');

        // Upcoming / past events and active tickets: same tickets and same past rule as
        // the "Bilete" page (owned tickets, Event::isPast()). Orders on AmBilet carry
        // event_id, not marketplace_event_id, so the old whereHas('marketplaceEvent') counted 0.
        $ownedTickets = Ticket::where(function ($q) use ($customer) {
                $q->where('current_owner_customer_id', $customer->id)
                    ->orWhere(fn ($qq) => $qq->whereNull('current_owner_customer_id')
                        ->where('marketplace_customer_id', $customer->id));
            })
            ->whereHas('order', fn ($q) => $q->whereIn('status', $paidStatuses))
            ->with(['event', 'order.event', 'order.marketplaceEvent'])
            ->get();

        $eventPast = [];
        $activeTickets = 0;
        foreach ($ownedTickets as $ticket) {
            if ($ticket->order?->marketplaceEvent) {
                $key = 'm' . $ticket->order->marketplaceEvent->id;
                $isPast = $ticket->order->marketplaceEvent->starts_at?->isPast() ?? false;
            } elseif ($event = $ticket->event ?? $ticket->order?->event) {
                $key = 'e' . $event->id;
                $isPast = $event->isPast();
            } else {
                continue;
            }
            $eventPast[$key] = $isPast;
            if (! $isPast) {
                $activeTickets++;
            }
        }
        $pastEvents = count(array_filter($eventPast));
        $upcomingEvents = count($eventPast) - $pastEvents;

        // Points/Rewards (if gamification is enabled)
        $points = 0;
        $level = 1;
        $levelName = 'Bronze';
        $xp = 0;
        $xpToNextLevel = 100;

        try {
            $customerPoints = CustomerPoints::where('marketplace_customer_id', $customer->id)->first();
            if ($customerPoints) {
                $points = $customerPoints->balance ?? 0;
            }

            $customerExperience = CustomerExperience::where('marketplace_customer_id', $customer->id)->first();
            if ($customerExperience) {
                $level = $customerExperience->current_level ?? 1;
                $levelName = $customerExperience->current_level_group ?? 'Bronze';
                $xp = $customerExperience->total_xp ?? 0;
                $xpToNextLevel = $customerExperience->xp_to_next_level ?? 100;
            }
        } catch (\Exception $e) {
            // Gamification tables might not exist yet
        }

        // Reviews count
        $reviewsCount = 0;
        try {
            $reviewsCount = \DB::table('marketplace_customer_reviews')
                ->where('marketplace_customer_id', $customer->id)
                ->count();
        } catch (\Exception $e) {
            // Table might not exist yet
        }

        // Watchlist count
        $watchlistCount = 0;
        try {
            $watchlistCount = \DB::table('marketplace_customer_watchlist')
                ->where('marketplace_customer_id', $customer->id)
                ->count();
        } catch (\Exception $e) {
            // Table might not exist yet
        }

        // Total spent (stored in cents)
        $totalSpentCents = Order::where('marketplace_customer_id', $customer->id)
            ->whereIn('status', $paidStatuses)
            ->sum('total_cents');
        $totalSpent = $totalSpentCents / 100;

        // Credit balance (if applicable)
        $creditBalance = $customer->credit_balance ?? 0;

        return $this->success([
            'orders' => [
                'total' => $totalOrders,
                'completed' => $completedOrders,
            ],
            'tickets' => [
                'total' => $totalTickets,
                'active' => $activeTickets,
            ],
            'events' => [
                'upcoming' => $upcomingEvents,
                'past' => $pastEvents,
            ],
            'rewards' => [
                'points' => $points,
                'level' => $level,
                'level_name' => $levelName,
                'xp' => $xp,
                'xp_to_next_level' => $xpToNextLevel,
            ],
            'reviews_count' => $reviewsCount,
            'watchlist_count' => $watchlistCount,
            'total_spent' => (float) $totalSpent,
            'credit_balance' => (float) $creditBalance,
            'currency' => 'RON',
        ]);
    }

    /**
     * Get upcoming events for dashboard.
     *
     * Finds upcoming events via two paths:
     * 1. Orders with marketplace_event_id set directly
     * 2. Orders without marketplace_event_id — resolved through tickets
     */
    public function upcomingEvents(Request $request): JsonResponse
    {
        $customer = $this->requireCustomer($request);

        $limit = min((int) $request->input('limit', 5), 20);

        // Get orders with future events — either via direct relation or via tickets
        $orders = Order::where('marketplace_customer_id', $customer->id)
            ->whereIn('status', ['paid', 'confirmed', 'completed'])
            ->where(function ($q) {
                // Path 1: order has marketplace_event_id set
                $q->whereHas('marketplaceEvent', function ($eq) {
                    $eq->where('starts_at', '>=', now());
                });
                // Path 2: order has no marketplace_event_id but tickets link to future events
                $q->orWhere(function ($q2) {
                    $q2->whereNull('marketplace_event_id')
                        ->whereHas('tickets', function ($tq) {
                            $tq->whereHas('marketplaceEvent', function ($eq) {
                                $eq->where('starts_at', '>=', now());
                            });
                        });
                });
            })
            ->with([
                'marketplaceEvent:id,name,slug,starts_at,ends_at,venue_name,venue_city,image',
                'tickets.marketplaceEvent:id,name,slug,starts_at,ends_at,venue_name,venue_city,image',
            ])
            ->withCount('tickets')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();

        $events = $orders->map(function ($order) {
            // Resolve event: direct relation first, fallback to first ticket's event
            $event = $order->marketplaceEvent;
            if (!$event) {
                $event = $order->tickets->first()?->marketplaceEvent;
            }
            if (!$event || !$event->starts_at || $event->starts_at->isPast()) {
                return null;
            }

            $daysUntil = (int) now()->startOfDay()->diffInDays($event->starts_at->copy()->startOfDay(), false);

            return [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'tickets_count' => $order->tickets_count,
                'event' => [
                    'id' => $event->id,
                    'name' => $event->name,
                    'slug' => $event->slug,
                    'date' => $event->starts_at->toIso8601String(),
                    'date_formatted' => $event->starts_at->format('d M Y'),
                    'time' => $event->starts_at->format('H:i'),
                    'venue' => $event->venue_name,
                    'city' => $event->venue_city,
                    'image' => $event->image_url,
                    'days_until' => max(0, $daysUntil),
                ],
            ];
        })->filter()->sortBy(function ($item) {
            return $item['event']['date'];
        })->values();

        return $this->success([
            'upcoming_events' => $events,
        ]);
    }

    /**
     * Get rich profile data computed from order history
     */
    public function profileData(Request $request): JsonResponse
    {
        $customer = $this->requireCustomer($request);
        $paidStatuses = ['paid', 'confirmed', 'completed'];
        $year = (int) now()->year;
        $monthNames = ['Ian', 'Feb', 'Mar', 'Apr', 'Mai', 'Iun', 'Iul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $monthNamesLong = ['ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie', 'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie'];

        $label = function ($model): string {
            if (! $model) {
                return '';
            }
            $value = method_exists($model, 'getTranslation')
                ? ($model->getTranslation('name', 'ro') ?: $model->getTranslation('name', 'en'))
                : null;
            if (! $value) {
                $value = $model->name;
                if (is_array($value)) {
                    $value = $value['ro'] ?? $value['en'] ?? reset($value);
                }
            }

            return trim((string) $value);
        };

        // Same tickets as the "Bilete" page and the dashboard stats: owned tickets on paid orders.
        // AmBilet orders carry event_id, not marketplace_event_id, so the event comes from
        // ticket->event / order->event, with order->marketplaceEvent as the legacy fallback.
        $tickets = Ticket::where(function ($q) use ($customer) {
                $q->where('current_owner_customer_id', $customer->id)
                    ->orWhere(fn ($qq) => $qq->whereNull('current_owner_customer_id')
                        ->where('marketplace_customer_id', $customer->id));
            })
            ->whereHas('order', fn ($q) => $q->whereIn('status', $paidStatuses))
            ->with([
                'event.venue', 'event.marketplaceCity', 'event.marketplaceEventCategory', 'event.artists', 'event.eventGenres',
                'order.event.venue', 'order.event.marketplaceCity', 'order.event.marketplaceEventCategory', 'order.event.artists', 'order.event.eventGenres',
                'order.marketplaceEvent',
            ])
            ->get();

        // One row per event
        $events = [];
        foreach ($tickets as $ticket) {
            if ($ticket->order?->marketplaceEvent) {
                $me = $ticket->order->marketplaceEvent;
                $key = 'm' . $me->id;
                if (! isset($events[$key])) {
                    $events[$key] = [
                        'date' => $me->starts_at,
                        'past' => $me->starts_at?->isPast() ?? false,
                        'city' => trim((string) $me->venue_city),
                        'category_id' => $me->marketplace_event_category_id,
                        'artist_ids' => is_array($me->artist_ids) ? array_map('intval', $me->artist_ids) : [],
                        'genres' => [],
                        'tickets' => 0,
                    ];
                }
            } elseif ($event = $ticket->event ?? $ticket->order?->event) {
                $key = 'e' . $event->id;
                if (! isset($events[$key])) {
                    $city = trim((string) ($event->venue?->city ?? ''));
                    if ($city === '' && $event->marketplaceCity) {
                        $city = $label($event->marketplaceCity);
                    }
                    $events[$key] = [
                        'date' => $event->start_date ? \Carbon\Carbon::parse($event->start_date) : null,
                        'past' => $event->isPast(),
                        'city' => $city,
                        'category_id' => $event->marketplace_event_category_id,
                        'artist_ids' => $event->artists->pluck('id')->map(fn ($id) => (int) $id)->all(),
                        'genres' => $event->eventGenres->map(fn ($g) => $label($g))->filter()->values()->all(),
                        'tickets' => 0,
                    ];
                }
            } else {
                continue;
            }
            $events[$key]['tickets']++;
        }

        $totalEvents = count($events);
        $pastEvents = array_filter($events, fn ($e) => $e['past']);

        // Counters
        $categoryCount = [];
        $cityCount = [];
        $artistIdCount = [];
        $seenArtistIds = [];
        $monthlyActivity = array_fill(0, 12, 0);
        $weekend = 0;
        $withOthers = 0;
        foreach ($events as $e) {
            if ($e['category_id']) {
                $categoryCount[$e['category_id']] = ($categoryCount[$e['category_id']] ?? 0) + 1;
            }
            if ($e['city'] !== '') {
                $cityCount[$e['city']] = ($cityCount[$e['city']] ?? 0) + 1;
            }
            foreach ($e['artist_ids'] as $aid) {
                $artistIdCount[$aid] = ($artistIdCount[$aid] ?? 0) + 1;
                if ($e['past']) {
                    $seenArtistIds[$aid] = true;
                }
            }
            if ($e['date'] && (int) $e['date']->year === $year) {
                $monthlyActivity[$e['date']->month - 1]++;
            }
            if ($e['date'] && in_array($e['date']->dayOfWeekIso, [5, 6, 7], true)) {
                $weekend++;
            }
            if ($e['tickets'] >= 2) {
                $withOthers++;
            }
        }

        // === Taste profile (event categories) ===
        $categorised = array_sum($categoryCount);
        $tasteProfile = [];
        if ($categorised > 0) {
            arsort($categoryCount);
            $categories = MarketplaceEventCategory::whereIn('id', array_keys($categoryCount))->get();
            $gradients = [['#A51C30', '#E8336D'], ['#4F46E5', '#818CF8'], ['#059669', '#34D399'], ['#D97706', '#FCD34D'], ['#7C3AED', '#C084FC'], ['#DC2626', '#FB923C']];
            foreach ($categoryCount as $catId => $count) {
                $cat = $categories->firstWhere('id', $catId);
                if (! $cat) {
                    continue;
                }
                $tasteProfile[] = [
                    'name' => $cat->getLocalizedName('ro') ?: $label($cat),
                    'emoji' => $cat->icon_emoji ?? '🎵',
                    'percentage' => (int) round(($count / $categorised) * 100),
                    'count' => $count,
                    'gradient' => $gradients[count($tasteProfile) % count($gradients)],
                ];
            }
        }

        // === Top artists (events + favourites) ===
        $favArtistIds = [];
        try {
            $favArtistIds = $customer->favoriteArtists()->pluck('artists.id')->map(fn ($id) => (int) $id)->all();
        } catch (\Exception $e) {
        }
        $rankCount = $artistIdCount;
        foreach ($favArtistIds as $faid) {
            $rankCount[$faid] = ($rankCount[$faid] ?? 0) + 1;
        }
        $topArtists = [];
        $artistGenreIds = [];
        if (! empty($rankCount)) {
            arsort($rankCount);
            $topIds = array_slice(array_keys($rankCount), 0, 6);
            $artists = Artist::whereIn('id', $topIds)->get();
            foreach ($topIds as $aid) {
                $artist = $artists->firstWhere('id', $aid);
                if (! $artist) {
                    continue;
                }
                $topArtists[] = [
                    'id' => $artist->id,
                    'name' => $artist->name,
                    'slug' => $artist->slug,
                    'image' => $artist->main_image_full_url,
                    'events_count' => $artistIdCount[$aid] ?? 0,
                    'is_favorite' => in_array($aid, $favArtistIds, true),
                ];
            }
        }

        // === Preferred genres: artist genres, then the events' own genres ===
        $genreCount = [];
        if (! empty($rankCount)) {
            $genreRows = DB::table('artist_genres as ag')
                ->join('artist_artist_genre as aag', 'aag.artist_genre_id', '=', 'ag.id')
                ->whereIn('aag.artist_id', array_keys($rankCount))
                ->select(
                    DB::raw(
                        DB::getDriverName() === 'pgsql'
                            ? "COALESCE((ag.name::jsonb)->>'ro', (ag.name::jsonb)->>'en', ag.name::text) as label"
                            : "COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ag.name, '$.ro')), JSON_UNQUOTE(JSON_EXTRACT(ag.name, '$.en')), ag.name) as label"
                    )
                )
                ->get();
            foreach ($genreRows as $gr) {
                $name = trim((string) $gr->label);
                if ($name !== '') {
                    $genreCount[$name] = ($genreCount[$name] ?? 0) + 1;
                }
            }
        }
        foreach ($events as $e) {
            foreach ($e['genres'] as $g) {
                $genreCount[$g] = ($genreCount[$g] ?? 0) + 1;
            }
        }
        arsort($genreCount);
        $totalGenres = array_sum($genreCount);
        $preferredGenres = [];
        foreach ($genreCount as $name => $count) {
            $preferredGenres[] = [
                'name' => $name,
                'count' => $count,
                'percentage' => $totalGenres > 0 ? (int) round(($count / $totalGenres) * 100) : 0,
            ];
        }

        // === Cities ===
        arsort($cityCount);
        $totalCityEvents = array_sum($cityCount);
        $citiesVisited = [];
        foreach ($cityCount as $city => $count) {
            $citiesVisited[] = [
                'name' => $city,
                'count' => $count,
                'percentage' => $totalCityEvents > 0 ? (int) round(($count / $totalCityEvents) * 100) : 0,
            ];
        }

        // === Activity (current year) ===
        $activityData = [];
        for ($m = 0; $m < 12; $m++) {
            $activityData[] = ['month' => $monthNames[$m], 'count' => $monthlyActivity[$m]];
        }
        $topMonth = max($monthlyActivity) > 0 ? array_keys($monthlyActivity, max($monthlyActivity))[0] : null;

        // === Spend: paid orders, refunded or cancelled ones left out ===
        $validOrders = fn () => Order::where('marketplace_customer_id', $customer->id)
            ->where(function ($q) use ($paidStatuses) {
                $q->whereIn('status', $paidStatuses)->orWhere('payment_status', 'paid');
            })
            ->whereNotIn('status', ['refunded', 'cancelled', 'failed']);
        $totalSpentCents = (int) $validOrders()->sum('total_cents');
        $totalSpent = $totalSpentCents > 0 ? $totalSpentCents / 100 : (float) $validOrders()->sum('total');

        // === Insights ===
        $insights = [];
        if ($topMonth !== null) {
            $insights[] = ['key' => 'month', 'icon' => '📅', 'label' => 'Luna cea mai activă', 'value' => ucfirst($monthNamesLong[$topMonth])];
        }
        if (! empty($citiesVisited)) {
            $insights[] = ['key' => 'city', 'icon' => '📍', 'label' => 'Orașul preferat', 'value' => $citiesVisited[0]['name']];
        }
        if ($totalSpent > 0 && $totalEvents > 0) {
            $insights[] = ['key' => 'spend', 'icon' => '💰', 'label' => 'Cheltuiala medie', 'value' => number_format($totalSpent / $totalEvents, 0, ',', '.') . ' RON pe eveniment'];
        }
        $insights[] = ['key' => 'events', 'icon' => '🎫', 'label' => 'Total evenimente', 'value' => (string) $totalEvents];
        if (count($citiesVisited) > 1) {
            $insights[] = ['key' => 'cities', 'icon' => '🌍', 'label' => 'Orașe vizitate', 'value' => (string) count($citiesVisited)];
        }

        // === Badges ===
        $badges = [];
        try {
            $customerBadges = CustomerBadge::where('marketplace_customer_id', $customer->id)
                ->with('badge')
                ->orderBy('earned_at', 'desc')
                ->get();
            foreach ($customerBadges as $cb) {
                if (! $cb->badge) {
                    continue;
                }
                $badges[] = [
                    'name' => $cb->badge->getLocalizedName('ro') ?? ($cb->badge->name['ro'] ?? $cb->badge->name['en'] ?? ''),
                    'description' => $cb->badge->getLocalizedDescription('ro') ?? '',
                    'icon' => $cb->badge->icon_url,
                    'color' => $cb->badge->color,
                    'rarity' => $cb->badge->rarity_name,
                    'earned_at' => $cb->earned_at?->toIso8601String(),
                ];
            }
        } catch (\Exception $e) {
            // Badge tables might not exist
        }

        // === Customer type + a sentence built from the real habits ===
        $customerType = 'Explorator';
        $customerTypeEmoji = '🌟';
        $customerTypeIcon = 'sparkles';
        if (! empty($tasteProfile)) {
            $dominant = mb_strtolower($tasteProfile[0]['name'] ?? '');
            // Children first: "Spectacole pentru copii" must not land on Cultural
            $types = [
                [['copii', 'familie', 'kids'], 'Familist', '🎈', 'baby'],
                [['concert', 'muzic'], 'Meloman', '🎵', 'guitar'],
                [['sport'], 'Sportiv', '⚽', 'trophy'],
                [['teatru', 'cultur', 'spectacol', 'oper'], 'Cultural', '🎭', 'drama'],
                [['festival'], 'Festivalier', '🎪', 'tent'],
                [['stand', 'comedie'], 'Comedian Fan', '😂', 'laugh'],
                [['expozi', 'muzeu', 'workshop', 'atelier', 'conferin'], 'Curios', '🎨', 'palette'],
                [['party', 'petrecer', 'club'], 'Party Lover', '🎉', 'party-popper'],
            ];
            foreach ($types as [$needles, $name, $emoji, $icon]) {
                foreach ($needles as $needle) {
                    if (str_contains($dominant, $needle)) {
                        [$customerType, $customerTypeEmoji, $customerTypeIcon] = [$name, $emoji, $icon];
                        break 2;
                    }
                }
            }
        }
        $personaParts = [];
        if (! empty($tasteProfile)) {
            $cats = array_map(fn ($t) => mb_strtolower($t['name']), array_slice($tasteProfile, 0, 2));
            $personaParts[] = 'Mergi mai ales la ' . implode(' și ', $cats);
        }
        if ($totalEvents >= 3 && $withOthers / $totalEvents >= 0.5) {
            $personaParts[] = $customerType === 'Familist' ? 'de obicei cu familia' : 'de obicei cu prietenii';
        }
        if ($totalEvents >= 3 && $weekend / $totalEvents >= 0.6) {
            $personaParts[] = 'de cele mai multe ori în weekend';
        }
        $personaDescription = $personaParts ? implode(', ', $personaParts) . '.' : null;

        // === "Your year on AmBilet" (share card) ===
        $yearEvents = array_filter($events, fn ($e) => $e['date'] && (int) $e['date']->year === $year);
        $yearCities = [];
        $yearArtists = [];
        foreach ($yearEvents as $e) {
            if ($e['city'] !== '') {
                $yearCities[$e['city']] = true;
            }
            foreach ($e['artist_ids'] as $aid) {
                $yearArtists[$aid] = ($yearArtists[$aid] ?? 0) + 1;
            }
        }
        $yearTopArtist = null;
        if ($yearArtists) {
            arsort($yearArtists);
            $yearTopArtist = Artist::find(array_key_first($yearArtists))?->name;
        }
        $level = ['current' => 1, 'name' => 'Bronze'];
        try {
            $exp = CustomerExperience::where('marketplace_customer_id', $customer->id)->first();
            if ($exp) {
                $level = ['current' => (int) ($exp->current_level ?? 1), 'name' => (string) ($exp->current_level_group ?? 'Bronze')];
            }
        } catch (\Exception $e) {
        }

        // Kept for the other marketplace sites that still read it
        $favorites = ['artists' => [], 'venues' => []];
        try {
            foreach ($customer->favoriteArtists()->limit(6)->get() as $fa) {
                $favorites['artists'][] = ['id' => $fa->id, 'name' => $fa->name, 'image' => $fa->main_image_full_url];
            }
            foreach ($customer->favoriteVenues()->limit(6)->get() as $fv) {
                $favorites['venues'][] = ['id' => $fv->id, 'name' => $fv->name, 'city' => $fv->city ?? null];
            }
        } catch (\Exception $e) {
        }

        return $this->success([
            'customer_type' => $customerType,
            'customer_type_emoji' => $customerTypeEmoji,
            'customer_type_icon' => $customerTypeIcon,
            'persona_description' => $personaDescription,
            'taste_profile' => $tasteProfile,
            'top_artists' => $topArtists,
            'preferred_genres' => $preferredGenres,
            'cities_visited' => $citiesVisited,
            'activity_data' => $activityData,
            'activity_year' => $year,
            'insights' => $insights,
            'badges' => $badges,
            'favorites' => $favorites,
            'level' => $level,
            'year_summary' => [
                'year' => $year,
                'events' => count($yearEvents),
                'cities' => count($yearCities),
                'top_artist' => $yearTopArtist,
                'top_genre' => $preferredGenres[0]['name'] ?? ($tasteProfile[0]['name'] ?? null),
                'top_month' => $topMonth !== null ? ucfirst($monthNamesLong[$topMonth]) : null,
            ],
            'stats' => [
                'total_events' => $totalEvents,
                'past_events' => count($pastEvents),
                'total_spent' => round($totalSpent, 2),
                'total_cities' => count($citiesVisited),
                'total_artists' => count($seenArtistIds),
            ],
        ]);
    }

    /**
     * Smart suggestions for progressive profiling
     * Returns suggested cities, venues based on order history and favorites
     */
    public function smartSuggestions(Request $request): JsonResponse
    {
        $customer = $this->requireCustomer($request);
        $paidStatuses = ['paid', 'confirmed', 'completed'];

        // === Suggested Cities (from orders + favorites) ===
        $cityScores = [];

        // From orders (weight: 70%)
        $orderCities = Order::where('marketplace_customer_id', $customer->id)
            ->whereIn('status', $paidStatuses)
            ->whereNotNull('marketplace_event_id')
            ->with('marketplaceEvent:id,venue_city')
            ->get()
            ->pluck('marketplaceEvent.venue_city')
            ->filter();

        foreach ($orderCities as $city) {
            $cityScores[$city] = ($cityScores[$city] ?? 0) + 2; // orders weighted more
        }

        // From favorite venues
        try {
            $favVenues = $customer->favoriteVenues()->get(['city']);
            foreach ($favVenues as $fv) {
                if ($fv->city) {
                    $cityScores[$fv->city] = ($cityScores[$fv->city] ?? 0) + 1;
                }
            }
        } catch (\Exception $e) {}

        // From watchlist events
        try {
            $watchlistEvents = $customer->watchlistEvents()->with('venue:id,city')->get();
            foreach ($watchlistEvents as $we) {
                $city = $we->venue?->city;
                if ($city) {
                    $cityScores[$city] = ($cityScores[$city] ?? 0) + 1;
                }
            }
        } catch (\Exception $e) {}

        // From customer profile
        if ($customer->city) {
            $cityScores[$customer->city] = ($cityScores[$customer->city] ?? 0) + 3; // profile city is strongest
        }

        arsort($cityScores);
        $suggestedCities = [];
        foreach ($cityScores as $city => $score) {
            $suggestedCities[] = ['name' => $city, 'score' => $score];
        }

        // === Suggested Venues (from orders + favorites, grouped by city) ===
        $venueScores = [];

        // From orders
        $orderVenueIds = Order::where('marketplace_customer_id', $customer->id)
            ->whereIn('status', $paidStatuses)
            ->whereNotNull('marketplace_event_id')
            ->with('marketplaceEvent:id,venue_id')
            ->get()
            ->pluck('marketplaceEvent.venue_id')
            ->filter();

        foreach ($orderVenueIds as $vid) {
            $venueScores[$vid] = ($venueScores[$vid] ?? 0) + 2;
        }

        // From favorites
        try {
            $favVenueIds = $customer->favoriteVenues()->pluck('venues.id');
            foreach ($favVenueIds as $vid) {
                $venueScores[$vid] = ($venueScores[$vid] ?? 0) + 1;
            }
        } catch (\Exception $e) {}

        arsort($venueScores);
        $topVenueIds = array_slice(array_keys($venueScores), 0, 20, true);

        $suggestedVenues = [];
        if (!empty($topVenueIds)) {
            $venues = \App\Models\Venue::whereIn('id', $topVenueIds)->get();
            foreach ($topVenueIds as $vid) {
                $venue = $venues->firstWhere('id', $vid);
                if (!$venue) continue;
                $suggestedVenues[] = [
                    'id' => $venue->id,
                    'name' => $venue->getTranslation('name', 'ro'),
                    'city' => $venue->city,
                    'score' => $venueScores[$vid],
                ];
            }
        }

        // === Existing interests from settings ===
        $settings = $customer->settings ?? [];
        $existingInterests = $settings['interests'] ?? [];

        return $this->success([
            'suggested_cities' => $suggestedCities,
            'suggested_venues' => $suggestedVenues,
            'existing_interests' => $existingInterests,
            'profile' => [
                'city' => $customer->city,
                'state' => $customer->state,
            ],
            'profiling_state' => $settings['profiling'] ?? null,
        ]);
    }

    /**
     * Require authenticated customer
     */
    protected function requireCustomer(Request $request): MarketplaceCustomer
    {
        $customer = $request->user();

        if (!$customer instanceof MarketplaceCustomer) {
            abort(401, 'Unauthorized');
        }

        return $customer;
    }
}
