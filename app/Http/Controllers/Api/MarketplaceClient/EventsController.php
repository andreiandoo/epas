<?php

namespace App\Http\Controllers\Api\MarketplaceClient;

use App\Models\Event;
use App\Models\MarketplaceCity;
use App\Models\MarketplaceCustomer;
use App\Models\MarketplaceEventCategory;
use App\Models\TicketType;
use App\Models\Tax\GeneralTax;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class EventsController extends BaseController
{
    /**
     * Get all available events from allowed tenants
     */
    public function index(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        // B7: ?lang= are prioritate fata de $client->language (folosit pentru
        // pagini leisure_venue cu selector de limba). Daca lipseste sau nu e in
        // whitelist → fallback la $client->language (RO pe ambilet.ro) →
        // comportament identic pe toate paginile non-leisure.
        $requestedLang = $request->query('lang');
        $availableLangs = config('locales.available', ['ro']);
        $language = (is_string($requestedLang) && in_array($requestedLang, $availableLangs, true))
            ? $requestedLang
            : ($client->language ?? 'ro');

        $query = Event::query()
            ->with(['venue:id,name,city,state,country', 'marketplaceEventCategory', 'ticketTypes' => function ($q) {
                $q->where('status', 'active')
                    ->select(['id', 'event_id', 'name', 'price_cents', 'sale_price_cents', 'quota_total', 'quota_sold', 'currency']);
            }])
            ->where('is_published', true)
            ->where(function ($q) {
                $q->where('is_public', true)->orWhereNull('is_public');
            })
            // Filter by time scope: upcoming (default) or past
            // Range-aware: festivals have event_date NULL but range_start_date / range_end_date set,
            // so we also check range_end_date so festivals don't disappear from listings.
            // Cancelled events are intentionally NOT excluded — they should keep showing in
            // category listings with an "Anulat" badge until they're actually past
            // (matches getStatusLabelAttribute()'s "Încheiat" rule on the admin side).
            ->when($request->input('time_scope') === 'past', function ($q) {
                $q->where(function ($sq) {
                    // Past: every relevant date is in the past (or absent).
                    $sq->where(function ($inner) {
                        $inner->whereNotNull('event_date')->where('event_date', '<', now()->toDateString());
                    })->orWhere(function ($inner) {
                        $inner->whereNull('event_date')->whereNotNull('range_end_date')->where('range_end_date', '<', now()->toDateString());
                    })->orWhere(function ($inner) {
                        $inner->whereNull('event_date')->whereNull('range_end_date')->whereNotNull('starts_at')->where('starts_at', '<', now());
                    });
                });
            }, function ($q) {
                // Upcoming: any relevant date is in the future.
                $q->where(function ($sq) {
                    $sq->where('event_date', '>=', now()->toDateString())
                        ->orWhere('range_end_date', '>=', now()->toDateString())
                        ->orWhere('range_start_date', '>=', now()->toDateString())
                        ->orWhere('starts_at', '>=', now());
                });
            });

        // Include both marketplace events AND tenant events (if allowed)
        $query->where(function ($q) use ($client) {
            // Marketplace events belonging to this client
            $q->where('marketplace_client_id', $client->id);

            // OR tenant events from allowed tenants
            $allowedTenants = $client->allowed_tenants;
            if (!is_null($allowedTenants) && count($allowedTenants) > 0) {
                $q->orWhereIn('tenant_id', $allowedTenants);
            }
        });

        // Additional filters
        if ($request->has('tenant_id')) {
            $tenantId = (int) $request->tenant_id;
            if (!$client->canSellForTenant($tenantId)) {
                return $this->error('Not authorized to sell tickets for this tenant', 403);
            }
            $query->where('tenant_id', $tenantId);
        }

        if ($request->has('category')) {
            $categoryParam = $request->category;
            $paramLower = mb_strtolower($categoryParam);

            // Try exact slug match first (most common), then partial, then name
            $category = MarketplaceEventCategory::where('marketplace_client_id', $client->id)
                ->where('slug', $categoryParam)
                ->first();

            if (!$category) {
                $category = MarketplaceEventCategory::where('marketplace_client_id', $client->id)
                    ->where('slug', 'like', "%{$paramLower}%")
                    ->first();
            }

            if (!$category) {
                $category = MarketplaceEventCategory::where('marketplace_client_id', $client->id)
                    ->where(function ($q) use ($paramLower) {
                        $q->whereRaw("LOWER(name->>'ro') = ?", [$paramLower])
                          ->orWhereRaw("LOWER(name->>'en') = ?", [$paramLower]);
                    })
                    ->first();
            }

            if ($category) {
                $categoryIds = collect([$category->id])->merge($category->children()->pluck('id'));
                $query->whereIn('marketplace_event_category_id', $categoryIds);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if ($request->has('city')) {
            $cityParam = $request->city;

            // Try to resolve city slug to a MarketplaceCity record
            $marketplaceCity = MarketplaceCity::where('marketplace_client_id', $client->id)
                ->where('slug', $cityParam)
                ->first();

            if ($marketplaceCity) {
                // Match events by marketplace_city_id OR by venue city name
                $cityName = is_array($marketplaceCity->name)
                    ? ($marketplaceCity->name['ro'] ?? $marketplaceCity->name['en'] ?? reset($marketplaceCity->name))
                    : $marketplaceCity->name;

                $query->where(function ($q) use ($marketplaceCity, $cityName) {
                    $q->where('marketplace_city_id', $marketplaceCity->id)
                        ->orWhereHas('venue', function ($vq) use ($cityName) {
                            $vq->where('city', 'like', '%' . $cityName . '%');
                        });
                });
            } else {
                // Fallback: try matching venue city by name (replace hyphens with spaces for slug-like input)
                $cityName = str_replace('-', ' ', $cityParam);
                $query->whereHas('venue', function ($q) use ($cityParam, $cityName) {
                    $q->where('city', 'like', '%' . $cityParam . '%')
                        ->orWhere('city', 'like', '%' . $cityName . '%');
                });
            }
        }

        if ($request->has('from_date')) {
            $fromDate = $request->from_date;
            $query->where(function ($q) use ($fromDate) {
                $q->where('event_date', '>=', $fromDate)
                  ->orWhere('starts_at', '>=', $fromDate);
            });
        }

        if ($request->has('to_date')) {
            $toDate = $request->to_date;
            $query->where(function ($q) use ($toDate) {
                $q->where('event_date', '<=', $toDate)
                  ->orWhere('starts_at', '<=', $toDate);
            });
        }

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                // Tenant events: search in name column
                $q->where('name', 'ilike', "%{$search}%")
                    // Marketplace events: search in JSON title field (ro and en)
                    ->orWhereRaw(
                        DB::getDriverName() === 'pgsql'
                            ? "unaccent(title->>'ro') ILIKE unaccent(?)"
                            : "JSON_UNQUOTE(JSON_EXTRACT(title, '$.ro')) LIKE ?",
                        ["%{$search}%"]
                    )
                    ->orWhereRaw(
                        DB::getDriverName() === 'pgsql'
                            ? "unaccent(title->>'en') ILIKE unaccent(?)"
                            : "JSON_UNQUOTE(JSON_EXTRACT(title, '$.en')) LIKE ?",
                        ["%{$search}%"]
                    )
                    ->orWhere('description', 'ilike', "%{$search}%")
                    ->orWhereHas('venue', function ($vq) use ($search) {
                        $vq->where('name', 'ilike', "%{$search}%")
                            ->orWhere('city', 'ilike', "%{$search}%");
                    })
                    ->orWhereHas('artists', function ($aq) use ($search) {
                        $aq->where('name', 'ilike', "%{$search}%");
                    });
            });
        }

        // Price range filter (prices stored in cents)
        if ($request->has('min_price') || $request->has('max_price')) {
            $query->whereHas('ticketTypes', function ($q) use ($request) {
                $q->where('status', 'active');
                if ($request->has('min_price')) {
                    $minCents = (int) ($request->min_price * 100);
                    $q->where(function ($sq) use ($minCents) {
                        $sq->where('sale_price_cents', '>=', $minCents)
                            ->orWhere(fn ($q2) => $q2->whereNull('sale_price_cents')->where('price_cents', '>=', $minCents));
                    });
                }
                if ($request->has('max_price')) {
                    $maxCents = (int) ($request->max_price * 100);
                    $q->where(function ($sq) use ($maxCents) {
                        $sq->where('sale_price_cents', '<=', $maxCents)
                            ->orWhere(fn ($q2) => $q2->whereNull('sale_price_cents')->where('price_cents', '<=', $maxCents));
                    });
                }
            });
        }

        // Has available tickets (available = quota_total - quota_sold)
        if ($request->boolean('available_only', false)) {
            $query->whereHas('ticketTypes', function ($q) {
                $q->where('status', 'active')
                    ->where(function ($q2) {
                        $q2->where('quota_total', '<', 0)
                            ->orWhereRaw('(quota_total - COALESCE(quota_sold, 0)) > 0');
                    });
            });
        }

        // Sorting - use COALESCE to handle both event_date (marketplace) and starts_at (tenant)
        $sortField = $request->input('sort', 'date');
        $defaultOrder = $request->input('time_scope') === 'past' ? 'desc' : 'asc';
        $sortDir = strtoupper($request->input('order', $defaultOrder)) === 'DESC' ? 'DESC' : 'ASC';

        if ($sortField === 'latest') {
            // Sort by creation date (newest first)
            $query->orderBy('created_at', 'desc');
        } elseif ($sortField === 'date' || $sortField === 'starts_at' || $sortField === 'event_date') {
            $query->orderByRaw("COALESCE(event_date, DATE(starts_at)) {$sortDir}");
        } else {
            $query->orderBy($sortField, $sortDir);
        }

        // Pagination
        $perPage = min((int) $request->input('per_page', 20), 100);
        $paginator = $query->paginate($perPage);

        // Format events for response (handle both marketplace and tenant events)
        $formattedEvents = collect($paginator->items())->map(function ($event) use ($language) {
            $isMarketplaceEvent = !empty($event->marketplace_client_id);

            // Get title
            $title = $isMarketplaceEvent
                ? ($event->getTranslation('title', $language) ?? $event->name)
                : $event->name;

            // Get dates
            $startsAt = $isMarketplaceEvent
                ? ($event->event_date ? $event->event_date->format('Y-m-d') . ' ' . ($event->start_time ?? '00:00') : null)
                : $event->starts_at;

            // Get images (convert to absolute URL using APP_URL for consistent domain)
            $formatUrl = function(?string $r) {
                if (!$r) return null;
                if (str_starts_with($r, 'http://') || str_starts_with($r, 'https://')) return $r;
                return rtrim(config('app.url'), '/') . '/storage/' . ltrim($r, '/');
            };
            $imageUrl  = $formatUrl($isMarketplaceEvent
                ? ($event->poster_url ?? $event->hero_image_url ?? $event->image_url)
                : $event->image_url);
            $posterUrl = $formatUrl($isMarketplaceEvent
                ? ($event->poster_url ?? $event->image_url)
                : $event->image_url);
            $heroUrl   = $formatUrl($isMarketplaceEvent
                ? ($event->hero_image_url ?? $event->image_url)
                : $event->image_url);

            // Get category
            $category = $isMarketplaceEvent
                ? ($event->marketplaceEventCategory?->getTranslation('name', $language) ?? $event->category)
                : $event->category;

            // Get venue name (handle translatable JSON field)
            $venueName = null;
            if ($event->venue) {
                $venueName = $event->venue->getTranslation('name', $language)
                    ?? (is_array($event->venue->name) ? ($event->venue->name[$language] ?? $event->venue->name['ro'] ?? $event->venue->name['en'] ?? null) : $event->venue->name);
            }

            // Calculate min price from ticket types (skip free/0-price tickets)
            $minPrice = $event->ticketTypes->filter(fn ($tt) => ($tt->sale_price_cents ?? $tt->price_cents) > 0)
                ->map(fn ($tt) => ($tt->sale_price_cents ?? $tt->price_cents) / 100)
                ->min();

            // Calculate total available tickets
            $totalAvailable = $event->ticketTypes->sum(function ($tt) {
                return ($tt->quota_total < 0 ? PHP_INT_MAX : max(0, $tt->quota_total - ($tt->quota_sold ?? 0)));
            });

            // Include minimal ticket type price data for client-side filtering
            $ticketTypePrices = $event->ticketTypes
                ->where('status', 'active')
                ->map(fn ($tt) => [
                    'price' => ($tt->sale_price_cents ?? $tt->price_cents ?? 0) / 100,
                ])
                ->values()
                ->toArray();

            return [
                'id' => $event->id,
                'name' => $title,
                'slug' => $event->slug,
                'event_date' => $event->event_date?->format('Y-m-d'),
                'start_time' => $event->start_time,
                'starts_at' => $startsAt,
                'image_url' => $imageUrl,
                'poster_url' => $posterUrl,
                'hero_image_url' => $heroUrl,
                'category' => $category,
                'venue' => $venueName,
                'city' => $event->venue?->city,
                'price_from' => $minPrice,
                'has_availability' => $totalAvailable > 0,
                'ticket_types' => $ticketTypePrices,
                // Status flags — used by the public event card to render the "Anulat" /
                // "Amânat" / "Sold Out" badge. Cancelled events still appear in listings
                // until their date passes (then admin-side status flips to "Încheiat").
                'is_cancelled' => (bool) ($event->is_cancelled ?? false),
                'is_postponed' => (bool) ($event->is_postponed ?? false),
                'is_sold_out'  => (bool) ($event->is_sold_out ?? false),
                'duration_mode' => $event->duration_mode,
                'range_start_date' => $event->range_start_date?->format('Y-m-d'),
                'range_end_date'   => $event->range_end_date?->format('Y-m-d'),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $formattedEvents,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Get single event details (supports both ID and slug)
     */
    public function show(Request $request, string|int $identifier): JsonResponse
    {
        $client = $this->requireClient($request);

        $query = Event::with([
            'venue',
            'marketplaceEventCategory',
            'ticketTypes' => function ($q) {
                $q->where('status', 'active')
                    ->orderBy('sort_order');
            },
            'artists',
            'eventTypes', // Load event types for tax calculation
        ]);

        // Support both ID and slug lookup
        if (is_numeric($identifier)) {
            $query->where('id', (int) $identifier);
        } else {
            $query->where('slug', $identifier);
        }

        $event = $query->where('is_published', true)
            ->where(function ($q) {
                $q->where('is_public', true)->orWhereNull('is_public');
            })
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        // Check authorization: either marketplace event belonging to this client, or tenant event with permission
        if ($event->marketplace_client_id) {
            // Marketplace event - check if it belongs to this marketplace client
            if ($event->marketplace_client_id !== $client->id) {
                return $this->error('Not authorized to sell tickets for this event', 403);
            }
            $commission = $event->commission_rate ?? $client->commission_rate ?? 5;
            $commissionMode = $event->commission_mode ?? $client->commission_mode ?? 'included';
        } else {
            // Tenant event - check if client can sell for this tenant
            if (!$event->tenant_id || !$client->canSellForTenant($event->tenant_id)) {
                return $this->error('Not authorized to sell tickets for this event', 403);
            }
            $commission = $client->getCommissionForTenant($event->tenant_id);
            $commissionMode = $event->commission_mode ?? $event->tenant?->commission_mode ?? 'included';
        }

        // Get language from client
        // B7: ?lang= are prioritate fata de $client->language (folosit pentru
        // pagini leisure_venue cu selector de limba). Daca lipseste sau nu e in
        // whitelist → fallback la $client->language (RO pe ambilet.ro) →
        // comportament identic pe toate paginile non-leisure.
        $requestedLang = $request->query('lang');
        $availableLangs = config('locales.available', ['ro']);
        $language = (is_string($requestedLang) && in_array($requestedLang, $availableLangs, true))
            ? $requestedLang
            : ($client->language ?? 'ro');

        // Handle both marketplace events (translatable fields) and tenant events (simple fields)
        $isMarketplaceEvent = !empty($event->marketplace_client_id);

        // Get title: marketplace events use translatable title, tenant events use name
        $title = $isMarketplaceEvent
            ? ($event->getTranslation('title', $language) ?? $event->name)
            : $event->name;

        // Get description: marketplace events use translatable description (JSON), tenant events use simple string
        $description = $isMarketplaceEvent
            ? ($event->getTranslation('description', $language) ?? '')
            : ($event->description ?? '');

        // Make sure description is a string
        if (is_array($description)) {
            $description = $description[$language] ?? $description['ro'] ?? $description['en'] ?? '';
        }

        // Get dates: marketplace events use event_date + start_time, tenant events use starts_at
        $startsAt = $isMarketplaceEvent
            ? ($event->event_date ? $event->event_date->format('Y-m-d') . ' ' . ($event->start_time ?? '00:00') : null)
            : $event->starts_at;

        $endsAt = $isMarketplaceEvent
            ? ($event->event_date ? $event->event_date->format('Y-m-d') . ' ' . ($event->end_time ?? '23:59') : null)
            : $event->ends_at;

        $doorsOpenAt = $isMarketplaceEvent
            ? ($event->event_date ? $event->event_date->format('Y-m-d') . ' ' . ($event->door_time ?? $event->start_time ?? '00:00') : null)
            : $event->doors_open_at;

        // Get images: marketplace events use poster_url/hero_image_url, tenant events use image_url/cover_image_url
        // Convert relative paths to absolute URLs using APP_URL for consistent domain
        $imageRelative = $isMarketplaceEvent
            ? ($event->poster_url ?? $event->hero_image_url ?? $event->image_url)
            : $event->image_url;
        $imageUrl = $this->formatImageUrl($imageRelative);

        $coverImageRelative = $isMarketplaceEvent
            ? ($event->hero_image_url ?? $event->poster_url ?? $event->cover_image_url)
            : $event->cover_image_url;
        $coverImageUrl = $this->formatImageUrl($coverImageRelative);

        // Get category
        $category = $isMarketplaceEvent
            ? ($event->marketplaceEventCategory?->getTranslation('name', $language) ?? $event->category)
            : $event->category;

        \Log::info('[EventsController] Building response for event ' . $event->id . ', performances_count=' . $event->performances()->count());

        return $this->success([
            'event' => [
                'id' => $event->id,
                'name' => $title,
                'slug' => $event->slug,
                'description' => $description,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'doors_open_at' => $doorsOpenAt,
                'event_date' => $event->event_date?->format('Y-m-d'),
                'start_time' => $event->start_time,
                'end_time' => $event->end_time,
                'door_time' => $event->door_time,
                'category' => $category,
                'image_url' => $imageUrl,
                'cover_image_url' => $coverImageUrl,
                'tenant_id' => $event->tenant_id,
                'marketplace_client_id' => $event->marketplace_client_id,
                'marketplace_organizer_id' => $event->marketplace_organizer_id,
                'views_count' => $event->views_count ?? 0,
                'interested_count' => $event->interested_count ?? 0,
                'target_price' => $event->target_price ?? $client->target_price ?? null,
                'ticket_terms' => $isMarketplaceEvent
                    ? ($event->getTranslation('ticket_terms', $language) ?? $event->getTranslation('ticket_terms', 'ro') ?? $event->getTranslation('ticket_terms', 'en') ?? null)
                    : null,
                'duration_mode' => $event->duration_mode,
                'multi_slots' => $event->multi_slots,
                'range_start_date' => $event->range_start_date?->format('Y-m-d'),
                'range_end_date' => $event->range_end_date?->format('Y-m-d'),
                'range_start_time' => $event->range_start_time,
                'range_end_time' => $event->range_end_time,
                // Status flags + reasons (RichEditor HTML) for #event-status-alert
                'is_cancelled' => (bool) ($event->is_cancelled ?? false),
                'cancel_reason' => $event->cancel_reason,
                'is_postponed' => (bool) ($event->is_postponed ?? false),
                'postponed_reason' => $event->postponed_reason,
                'postponed_date' => $event->postponed_date?->format('Y-m-d'),
                'postponed_start_time' => $event->postponed_start_time,
                'postponed_end_time' => $event->postponed_end_time,
                'is_sold_out' => (bool) ($event->is_sold_out ?? false),
            ],
            'performances' => $this->getEventPerformances($event),
            '_debug_perf_count' => $event->performances()->count(),
            'venue' => $event->venue ? [
                'id' => $event->venue->id,
                'slug' => $event->venue->slug,
                'name' => $event->venue->getTranslation('name', $language)
                    ?? (is_array($event->venue->name) ? ($event->venue->name[$language] ?? $event->venue->name['ro'] ?? $event->venue->name['en'] ?? null) : $event->venue->name),
                'description' => $event->venue->getTranslation('description', $language)
                    ?? (is_array($event->venue->description) ? ($event->venue->description[$language] ?? $event->venue->description['ro'] ?? $event->venue->description['en'] ?? null) : $event->venue->description),
                'address' => $event->venue->address,
                'city' => $event->venue->city,
                'state' => $event->venue->state,
                'country' => $event->venue->country,
                'latitude' => $event->venue->lat,
                'longitude' => $event->venue->lng,
                'google_maps_url' => $event->venue->google_maps_url,
                'image' => $this->formatImageUrl($event->venue->image_url),
                'capacity' => $event->venue->capacity,
            ] : null,
            'general_quota' => $event->general_quota,
            'ticket_types' => $event->ticketTypes->map(function ($tt) use ($language, $event) {
                $priceCents = $tt->price_cents ?? 0;
                $salePriceCents = $tt->sale_price_cents;
                $hasDiscount = $salePriceCents !== null && $salePriceCents < $priceCents;
                $displayPrice = $hasDiscount ? $salePriceCents / 100 : $priceCents / 100;
                $originalPrice = $hasDiscount ? $priceCents / 100 : null;

                $ttName = is_array($tt->name) ? ($tt->name[$language] ?? $tt->name['ro'] ?? $tt->name['en'] ?? '') : $tt->name;
                $ttDesc = is_array($tt->description) ? ($tt->description[$language] ?? $tt->description['ro'] ?? $tt->description['en'] ?? '') : ($tt->description ?? '');

                // Calculate availability respecting shared pool
                $ownAvailable = ($tt->quota_total < 0 ? PHP_INT_MAX : max(0, $tt->quota_total - ($tt->quota_sold ?? 0)));
                $available = $ownAvailable;
                if ($event->general_quota !== null && !$tt->is_independent_stock) {
                    $soldNonIndep = $event->ticketTypes
                        ->where('is_independent_stock', false)
                        ->sum('quota_sold');
                    $poolRemaining = max(0, $event->general_quota - (int) $soldNonIndep);
                    $available = min($ownAvailable, $poolRemaining);
                }

                // Manual sold-out flag overrides availability (stock untouched):
                // report 0 available so every consumer treats it as unavailable.
                $isSoldOut = (bool) ($tt->is_sold_out ?? false);
                if ($isSoldOut) {
                    $available = 0;
                }

                return [
                    'id' => $tt->id,
                    'name' => $ttName,
                    'description' => $ttDesc,
                    'price' => $displayPrice,
                    'original_price' => $originalPrice,
                    'discount_percent' => $hasDiscount ? round((1 - $salePriceCents / $priceCents) * 100) : null,
                    'price_formatted' => number_format($displayPrice, 2) . ' ' . ($tt->currency ?? 'RON'),
                    'available_quantity' => $available,
                    'is_independent_stock' => (bool) $tt->is_independent_stock,
                    'max_per_order' => $tt->max_per_order ?? 10,
                    'min_per_order' => $tt->min_per_order ?? 1,
                    'sale_starts_at' => $tt->sales_start_at,
                    'sale_ends_at' => $tt->sales_end_at,
                    'is_refundable' => (bool) ($tt->is_refundable ?? false),
                    'is_sold_out' => $isSoldOut,
                ];
            }),
            'artists' => $event->artists->map(function ($artist) {
                return [
                    'id' => $artist->id,
                    'name' => $artist->name,
                    'slug' => $artist->slug,
                    'image_url' => $artist->main_image_full_url ?? $artist->image_url,
                ];
            }),
            'tour_name' => $event->tour_id
                ? \App\Models\Tour::find($event->tour_id)?->name
                : null,
            'tour_events' => $event->tour_id
                ? \App\Models\Event::where('tour_id', $event->tour_id)
                    ->where('id', '!=', $event->id)
                    ->where('is_published', true)
                    ->with('venue:id,name,city')
                    ->orderByRaw("COALESCE(event_date, DATE(starts_at)) ASC")
                    ->get()
                    ->map(function ($te) use ($language) {
                        $teTitle = $te->getTranslation('title', $language) ?? $te->getTranslation('title', 'ro') ?? $te->name ?? '';
                        return [
                            'id' => $te->id,
                            'slug' => $te->slug,
                            'name' => $teTitle,
                            'event_date' => $te->event_date?->format('Y-m-d'),
                            'start_time' => $te->start_time,
                            'city' => $te->venue?->city ?? null,
                            'venue_name' => $te->venue ? (is_array($te->venue->name) ? ($te->venue->name[$language] ?? $te->venue->name['ro'] ?? $te->venue->name['en'] ?? null) : $te->venue->name) : null,
                            'image_url' => $this->formatImageUrl($te->poster_url ?? $te->hero_image_url ?? $te->image_url),
                        ];
                    })
                : [],
            'commission_rate' => $commission,
            'commission_mode' => $commissionMode,
            // Get applicable taxes based on event's event types
            'taxes' => $this->getEventTaxes($event, $client),
        ]);
    }

    /**
     * Get featured events
     */
    public function featured(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);
        // B7: ?lang= are prioritate fata de $client->language (folosit pentru
        // pagini leisure_venue cu selector de limba). Daca lipseste sau nu e in
        // whitelist → fallback la $client->language (RO pe ambilet.ro) →
        // comportament identic pe toate paginile non-leisure.
        $requestedLang = $request->query('lang');
        $availableLangs = config('locales.available', ['ro']);
        $language = (is_string($requestedLang) && in_array($requestedLang, $availableLangs, true))
            ? $requestedLang
            : ($client->language ?? 'ro');

        $query = Event::query()
            ->with(['venue:id,name,city', 'marketplaceEventCategory', 'ticketTypes' => function ($q) {
                $q->where('status', 'active')
                    ->select(['id', 'event_id', 'name', 'price_cents', 'sale_price_cents', 'quota_total', 'quota_sold']);
            }])
            ->where('is_published', true)
            ->where(function ($q) {
                $q->where('is_public', true)->orWhereNull('is_public');
            })
            // Featured: check is_featured OR marketplace featured flags
            ->where(function ($q) {
                $q->where('is_featured', true)
                  ->orWhere('is_homepage_featured', true)
                  ->orWhere('is_general_featured', true);
            })
            // Filter upcoming: marketplace events use event_date, tenant events use starts_at
            ->where(function ($q) {
                $q->where('event_date', '>=', now()->toDateString())
                  ->orWhere('starts_at', '>=', now());
            })
            // Exclude cancelled events
            ->where(function ($q) {
                $q->whereNull('is_cancelled')->orWhere('is_cancelled', false);
            });

        // Include both marketplace events AND tenant events (if allowed)
        $query->where(function ($q) use ($client) {
            // Marketplace featured events belonging to this client
            $q->where('marketplace_client_id', $client->id);

            // OR tenant events from allowed tenants
            $allowedTenants = $client->allowed_tenants;
            if (!is_null($allowedTenants) && count($allowedTenants) > 0) {
                $q->orWhereIn('tenant_id', $allowedTenants);
            }
        });

        $limit = min((int) $request->input('limit', 10), 50);
        $events = $query->orderByRaw('COALESCE(event_date, DATE(starts_at)) ASC')->limit($limit)->get();

        return $this->success([
            'events' => $events->map(function ($event) use ($language) {
                $isMarketplaceEvent = !empty($event->marketplace_client_id);

                // Get title
                $title = $isMarketplaceEvent
                    ? ($event->getTranslation('title', $language) ?? $event->name)
                    : $event->name;

                // Get dates
                $startsAt = $isMarketplaceEvent
                    ? ($event->event_date ? $event->event_date->format('Y-m-d') . ' ' . ($event->start_time ?? '00:00') : null)
                    : $event->starts_at;

                // Get images separately for responsive cards
                $imageUrl  = $this->formatImageUrl($isMarketplaceEvent
                    ? ($event->poster_url ?? $event->hero_image_url ?? $event->image_url)
                    : $event->image_url);
                $posterUrl = $this->formatImageUrl($isMarketplaceEvent
                    ? ($event->poster_url ?? $event->image_url)
                    : $event->image_url);
                $heroUrl   = $this->formatImageUrl($isMarketplaceEvent
                    ? ($event->hero_image_url ?? $event->image_url)
                    : $event->image_url);

                // Calculate min price from active ticket types (skip free/0-price tickets)
                $minPrice = $event->ticketTypes->filter(fn ($tt) => ($tt->sale_price_cents ?? $tt->price_cents) > 0)
                    ->map(fn ($tt) => ($tt->sale_price_cents ?? $tt->price_cents) / 100)
                    ->min();

                // Calculate total available tickets
                $totalAvailable = $event->ticketTypes->sum(function ($tt) {
                    return ($tt->quota_total < 0 ? PHP_INT_MAX : max(0, $tt->quota_total - ($tt->quota_sold ?? 0)));
                });

                // Get venue name (handle translatable JSON field)
                $venueName = null;
                if ($event->venue) {
                    $venueName = $event->venue->getTranslation('name', $language)
                        ?? (is_array($event->venue->name) ? ($event->venue->name[$language] ?? $event->venue->name['ro'] ?? $event->venue->name['en'] ?? null) : $event->venue->name);
                }

                // Include minimal ticket type price data for client-side filtering
                $ticketTypePrices = $event->ticketTypes
                    ->where('status', 'active')
                    ->map(fn ($tt) => [
                        'price' => ($tt->sale_price_cents ?? $tt->price_cents ?? 0) / 100,
                    ])
                    ->values()
                    ->toArray();

                return [
                    'id' => $event->id,
                    'name' => $title,
                    'slug' => $event->slug,
                    'event_date' => $event->event_date?->format('Y-m-d'),
                    'start_time' => $event->start_time,
                    'starts_at' => $startsAt,
                    'image_url' => $imageUrl,
                    'poster_url' => $posterUrl,
                    'hero_image_url' => $heroUrl,
                    'venue' => $venueName,
                    'city' => $event->venue?->city,
                    'price_from' => $minPrice,
                    'has_availability' => $totalAvailable > 0,
                    'ticket_types' => $ticketTypePrices,
                ];
            }),
        ]);
    }

    /**
     * Get available categories
     */
    public function categories(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $query = Event::query()
            ->where('is_published', true)
            ->where('is_public', true)
            ->where('starts_at', '>=', now())
            ->whereNotNull('category');

        // Include both marketplace events AND tenant events (if allowed)
        $query->where(function ($q) use ($client) {
            $q->where('marketplace_client_id', $client->id);
            $allowedTenants = $client->allowed_tenants;
            if (!is_null($allowedTenants) && count($allowedTenants) > 0) {
                $q->orWhereIn('tenant_id', $allowedTenants);
            }
        });

        $categories = $query->selectRaw('category, COUNT(*) as event_count')
            ->groupBy('category')
            ->orderByDesc('event_count')
            ->get()
            ->map(function ($item) {
                return [
                    'name' => $item->category,
                    'slug' => \Illuminate\Support\Str::slug($item->category),
                    'event_count' => $item->event_count,
                ];
            });

        return $this->success([
            'categories' => $categories,
        ]);
    }

    /**
     * Get available cities
     */
    public function cities(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $query = Event::query()
            ->join('venues', 'events.venue_id', '=', 'venues.id')
            ->where('events.status', 'published')
            ->where('events.is_public', true)
            ->where('events.starts_at', '>=', now())
            ->whereNotNull('venues.city');

        // Include both marketplace events AND tenant events (if allowed)
        $query->where(function ($q) use ($client) {
            $q->where('events.marketplace_client_id', $client->id);
            $allowedTenants = $client->allowed_tenants;
            if (!is_null($allowedTenants) && count($allowedTenants) > 0) {
                $q->orWhereIn('events.tenant_id', $allowedTenants);
            }
        });

        $cities = $query->selectRaw('venues.city, venues.country, COUNT(*) as event_count')
            ->groupBy('venues.city', 'venues.country')
            ->orderByDesc('event_count')
            ->get()
            ->map(function ($item) {
                return [
                    'name' => $item->city,
                    'country' => $item->country,
                    'event_count' => $item->event_count,
                ];
            });

        return $this->success([
            'cities' => $cities,
        ]);
    }

    /**
     * Get ticket availability for an event (supports both ID and slug)
     */
    public function availability(Request $request, string|int $identifier): JsonResponse
    {
        $client = $this->requireClient($request);

        // Support both ID and slug lookup
        if (is_numeric($identifier)) {
            $event = Event::find((int) $identifier);
        } else {
            $event = Event::where('slug', $identifier)->first();
        }

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        // Check authorization: either marketplace event belonging to this client, or tenant event with permission
        if ($event->marketplace_client_id) {
            if ($event->marketplace_client_id !== $client->id) {
                return $this->error('Not authorized', 403);
            }
        } else {
            if (!$event->tenant_id || !$client->canSellForTenant($event->tenant_id)) {
                return $this->error('Not authorized', 403);
            }
        }

        $ticketTypes = TicketType::where('event_id', $event->id)
            ->where('status', 'active')
            ->orderBy('sort_order')
            ->get()
            ->map(function ($tt) {
                $available = ($tt->quota_total < 0 ? PHP_INT_MAX : max(0, $tt->quota_total - ($tt->quota_sold ?? 0)));
                if ($tt->is_sold_out) {
                    $available = 0;
                }
                $displayPrice = ($tt->sale_price_cents ?? $tt->price_cents) / 100;
                return [
                    'id' => $tt->id,
                    'name' => $tt->name,
                    'price' => $displayPrice,
                    'available' => $available,
                    'status' => $available > 0 ? 'available' : 'sold_out',
                ];
            });

        return $this->success([
            'event_id' => $event->id,
            'ticket_types' => $ticketTypes,
            'last_updated' => now()->toIso8601String(),
        ]);
    }

    /**
     * Track a page view for an event
     */
    public function trackView(Request $request, $identifier): JsonResponse
    {
        $client = $this->requireClient($request);

        // Find event by ID or slug
        $event = is_numeric($identifier)
            ? Event::find($identifier)
            : Event::where('slug', $identifier)->first();

        if (! $event) {
            return $this->error('Event not found', 404);
        }

        // Verify event belongs to this marketplace or allowed tenant
        if ($event->marketplace_client_id) {
            if ($event->marketplace_client_id !== $client->id) {
                return $this->error('Event not found', 404);
            }
        } elseif ($event->tenant_id && ! $client->canSellForTenant($event->tenant_id)) {
            return $this->error('Event not found', 404);
        }

        // Increment view count
        $event->increment('views_count');

        return $this->success([
            'views_count' => $event->views_count,
        ]);
    }

    /**
     * Toggle interest for an event
     */
    public function toggleInterest(Request $request, $identifier): JsonResponse
    {
        $client = $this->requireClient($request);

        // Find event by ID or slug
        $event = is_numeric($identifier)
            ? Event::find($identifier)
            : Event::where('slug', $identifier)->first();

        if (! $event) {
            return $this->error('Event not found', 404);
        }

        // Verify event belongs to this marketplace or allowed tenant
        if ($event->marketplace_client_id) {
            if ($event->marketplace_client_id !== $client->id) {
                return $this->error('Event not found', 404);
            }
        } elseif ($event->tenant_id && ! $client->canSellForTenant($event->tenant_id)) {
            return $this->error('Event not found', 404);
        }

        // Check if user is authenticated (manually check sanctum guard since this route doesn't have auth:sanctum middleware)
        $customer = Auth::guard('sanctum')->user();
        $isAuthenticated = $customer instanceof MarketplaceCustomer;

        $isInterested = false;
        $inWatchlist = false;

        if ($isAuthenticated) {
            // For authenticated users, toggle watchlist (this is what appears on /cont/favorite)
            $existingWatchlist = DB::table('marketplace_customer_watchlist')
                ->where('marketplace_customer_id', $customer->id)
                ->where('event_id', $event->id)
                ->first();

            if ($existingWatchlist) {
                // Remove from watchlist
                DB::table('marketplace_customer_watchlist')
                    ->where('id', $existingWatchlist->id)
                    ->delete();
                $event->decrement('interested_count');
                $isInterested = false;
                $inWatchlist = false;
            } else {
                // Add to watchlist
                DB::table('marketplace_customer_watchlist')->insert([
                    'marketplace_client_id' => $client->id,
                    'marketplace_customer_id' => $customer->id,
                    'event_id' => $event->id,
                    'marketplace_event_id' => null,
                    'notify_on_sale' => true,
                    'notify_on_price_drop' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $event->increment('interested_count');
                $isInterested = true;
                $inWatchlist = true;
            }
        } else {
            // For anonymous users, use session-based interest tracking
            $sessionId = $request->header('X-Session-ID')
                ?? $request->cookie('ambilet_session')
                ?? md5($request->ip() . $request->userAgent());

            $existingInterest = DB::table('event_interests')
                ->where('event_id', $event->id)
                ->where('session_id', $sessionId)
                ->first();

            if ($existingInterest) {
                // Remove interest
                DB::table('event_interests')
                    ->where('id', $existingInterest->id)
                    ->delete();
                $event->decrement('interested_count');
                $isInterested = false;
            } else {
                // Add interest
                DB::table('event_interests')->insert([
                    'event_id' => $event->id,
                    'session_id' => $sessionId,
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $event->increment('interested_count');
                $isInterested = true;
            }
        }

        return $this->success([
            'is_interested' => $isInterested,
            'interested_count' => max(0, $event->refresh()->interested_count),
            'in_watchlist' => $inWatchlist,
        ]);
    }

    /**
     * Check if current user is interested in an event
     */
    public function checkInterest(Request $request, $identifier): JsonResponse
    {
        $client = $this->requireClient($request);

        // Find event by ID or slug
        $event = is_numeric($identifier)
            ? Event::find($identifier)
            : Event::where('slug', $identifier)->first();

        if (! $event) {
            return $this->error('Event not found', 404);
        }

        // Check if user is authenticated (manually check sanctum guard)
        $customer = Auth::guard('sanctum')->user();
        $isAuthenticated = $customer instanceof MarketplaceCustomer;

        $isInterested = false;
        $inWatchlist = false;

        if ($isAuthenticated) {
            // For authenticated users, check the watchlist (this is what appears on /cont/favorite)
            $inWatchlist = DB::table('marketplace_customer_watchlist')
                ->where('marketplace_customer_id', $customer->id)
                ->where('event_id', $event->id)
                ->exists();
            $isInterested = $inWatchlist;
        } else {
            // For anonymous users, check session-based interest
            $sessionId = $request->header('X-Session-ID')
                ?? $request->cookie('ambilet_session')
                ?? md5($request->ip() . $request->userAgent());

            $isInterested = DB::table('event_interests')
                ->where('event_id', $event->id)
                ->where('session_id', $sessionId)
                ->exists();
        }

        return $this->success([
            'is_interested' => $isInterested,
            'in_watchlist' => $inWatchlist,
            'interested_count' => $event->interested_count,
            'views_count' => $event->views_count,
        ]);
    }

    /**
     * Get applicable taxes for an event based on its event types
     */
    /**
     * Get performances for an event (multi-day support)
     */
    protected function getEventPerformances(Event $event): array
    {
        try {
            $perfs = $event->performances()
                ->where(function ($q) {
                    $q->where('status', 'active')->orWhereNull('status');
                })
                ->orderBy('starts_at')
                ->get();

            \Log::info('[EventsController] Performances for event ' . $event->id . ': ' . $perfs->count());

            return $perfs->map(function ($p) {
                return [
                    'id' => $p->id,
                    'date' => $p->starts_at->format('Y-m-d'),
                    'start_time' => $p->starts_at->format('H:i'),
                    'end_time' => $p->ends_at?->format('H:i'),
                    'door_time' => $p->door_time,
                    'label' => $p->label,
                    'status' => $p->status ?? 'active',
                    'ticket_overrides' => collect($p->ticket_overrides ?? [])
                        ->mapWithKeys(fn ($o) => [
                            $o['ticket_type_id'] => [
                                'price' => ($o['price_cents'] ?? 0) / 100,
                                'quota' => $o['quota'] ?? null,
                            ],
                        ])
                        ->toArray(),
                ];
            })->toArray();
        } catch (\Exception $e) {
            \Log::error('[EventsController] Failed to get performances for event ' . $event->id . ': ' . $e->getMessage());
            return [];
        }
    }

    protected function getEventTaxes(Event $event, $client): array
    {
        // Get event type IDs
        $eventTypeIds = $event->eventTypes->pluck('id')->toArray();

        // Build base query for global taxes
        $query = GeneralTax::query()
            ->whereNull('tenant_id') // Global taxes only (not tenant-specific)
            ->where('is_active', true)
            ->where('visible_on_checkout', true)
            ->where(function ($q) {
                $q->whereNull('valid_from')->orWhere('valid_from', '<=', now());
            })
            ->where(function ($q) {
                $q->whereNull('valid_until')->orWhere('valid_until', '>=', now());
            });

        // Check if event_type_id column exists before filtering by it
        try {
            if (!empty($eventTypeIds) && \Schema::hasColumn('general_taxes', 'event_type_id')) {
                $query->where(function ($q) use ($eventTypeIds) {
                    // Match taxes that:
                    // 1. Have no event_type_id (apply to all event types)
                    // 2. OR have an event_type_id that matches one of the event's types
                    $q->whereNull('event_type_id')
                      ->orWhereIn('event_type_id', $eventTypeIds);
                });
            }
        } catch (\Exception $e) {
            // Column doesn't exist, just continue without event type filter
            \Log::debug('event_type_id column not found in general_taxes, skipping filter');
        }

        $taxes = $query->orderByDesc('priority')->get();

        return $taxes->map(function ($tax) {
            return [
                'id' => $tax->id,
                'name' => $tax->name,
                'value' => (float) $tax->value,
                'value_type' => $tax->value_type, // 'percent' or 'fixed'
                'currency' => $tax->currency,
                'is_added_to_price' => (bool) $tax->is_added_to_price,
                'explanation' => strip_tags($tax->explanation ?? ''),
                'icon_svg' => $tax->icon_svg,
            ];
        })->toArray();
    }

    /**
     * Format image URL with full domain
     */
    protected function formatImageUrl(?string $imagePath): ?string
    {
        if (!$imagePath) {
            return null;
        }

        if (str_starts_with($imagePath, 'http://') || str_starts_with($imagePath, 'https://')) {
            return $imagePath;
        }

        return rtrim(config('app.url'), '/') . '/storage/' . ltrim($imagePath, '/');
    }
}
