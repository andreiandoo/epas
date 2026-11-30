<?php

namespace App\Http\Controllers\Api\TenantClient;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Concerns\ResolvesTenant;
use App\Models\Event;
use App\Models\Tenant;
use App\Models\Venue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class EventsController extends Controller
{
    use ResolvesTenant;

    /**
     * Get venue IDs owned by a tenant (cached for 10 minutes)
     */
    private function getOwnedVenueIds(Tenant $tenant): array
    {
        $cacheKey = "tenant_{$tenant->id}_owned_venue_ids";

        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($tenant) {
            return Venue::where('tenant_id', $tenant->id)->pluck('id')->toArray();
        });
    }

    /**
     * List public events for the tenant
     */
    public function index(Request $request): JsonResponse
    {
        $tenant = $this->resolveRequestTenant($request);

        if (!$tenant) {
            return response()->json([
                'success' => false,
                'message' => 'Tenant not found',
            ], 404);
        }

        $search = $request->query('search');
        $category = $request->query('category');
        $page = $request->query('page', 1);
        $perPage = $request->query('per_page', 12);
        $showAll = $request->query('show_all'); // Debug: show past events
        $includeHosted = $request->query('include_hosted', true); // Include events at owned venues

        // Get venue IDs owned by this tenant for hosted events
        $ownedVenueIds = $this->getOwnedVenueIds($tenant);

        // Build query to include both own events and hosted events
        $query = Event::query();

        if ($includeHosted && !empty($ownedVenueIds)) {
            // Include events owned by tenant OR events at tenant's venues
            $query->where(function ($q) use ($tenant, $ownedVenueIds) {
                $q->where('tenant_id', $tenant->id)
                    ->orWhereIn('venue_id', $ownedVenueIds);
            });
        } else {
            // Only tenant's own events
            $query->where('tenant_id', $tenant->id);
        }

        // Use upcoming scope for filtering (excludes past events and cancelled)
        if (!$showAll) {
            $query->upcoming();
        } else {
            // Even with show_all, exclude cancelled
            $query->where(function ($q) {
                $q->where('is_cancelled', false)
                  ->orWhereNull('is_cancelled');
            });
        }

        // Search
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('title->en', 'ilike', "%{$search}%")
                  ->orWhere('title->ro', 'ilike', "%{$search}%");
            });
        }

        // Category filter
        if ($category) {
            $query->whereHas('eventTypes', function ($q) use ($category) {
                $q->where('slug', $category);
            });
        }

        $total = $query->count();

        // Order by event_date (start_date is a model accessor, not a DB column)
        $orderColumn = 'event_date';

        $events = $query->with([
                'venue:id,name,city,slug,country,lat,lng',
                'eventTypes',
                'eventGenres',
                'artists:id,name,main_image_url',
                'tags',
                'ticketTypes' => fn ($q) => $q->where('status', 'active'),
                'tenant:id,name,public_name,slug',
            ])
            ->orderBy($orderColumn, 'asc')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        $locale = $request->query('locale', 'en');

        return response()->json([
            'success' => true,
            'data' => [
                'events' => $events->map(function ($event) use ($locale, $tenant) {
                    $isHosted = $event->tenant_id !== $tenant->id;

                    return [
                        'id' => $event->id,
                        'title' => $event->getTranslation('title', $locale),
                        'slug' => $event->slug,

                        // Hosted event info
                        'is_hosted' => $isHosted,
                        'organizer' => $isHosted ? [
                            'name' => $event->tenant?->public_name ?? $event->tenant?->name,
                            'slug' => $event->tenant?->slug,
                        ] : null,

                        // Status Flags
                        'is_sold_out' => $event->is_sold_out ?? false,
                        'door_sales_only' => $event->door_sales_only ?? false,
                        'is_cancelled' => $event->is_cancelled ?? false,
                        'cancel_reason' => $event->cancel_reason,
                        'is_postponed' => $event->is_postponed ?? false,
                        'postponed_date' => $event->postponed_date && $event->postponed_start_time
                            ? \Carbon\Carbon::parse($event->postponed_date->format('Y-m-d') . ' ' . $event->postponed_start_time)->toIso8601String()
                            : $event->postponed_date?->toIso8601String(),
                        'postponed_start_time' => $event->postponed_start_time,
                        'postponed_door_time' => $event->postponed_door_time,
                        'postponed_end_time' => $event->postponed_end_time,
                        'postponed_reason' => $event->postponed_reason,
                        'is_promoted' => $event->is_promoted ?? false,
                        'promoted_until' => $event->promoted_until?->toIso8601String(),

                        // Schedule
                        'duration_mode' => $event->duration_mode,
                        'start_date' => $event->duration_mode === 'single_day' && $event->start_date && $event->start_time
                            ? \Carbon\Carbon::parse($event->start_date->format('Y-m-d') . ' ' . $event->start_time)->toIso8601String()
                            : $event->start_date?->toIso8601String(),
                        'end_date' => $event->duration_mode === 'single_day' && $event->event_date && $event->end_time
                            ? \Carbon\Carbon::parse($event->event_date->format('Y-m-d') . ' ' . $event->end_time)->toIso8601String()
                            : ($event->duration_mode === 'range' && $event->end_date && $event->range_end_time
                                ? \Carbon\Carbon::parse($event->end_date->format('Y-m-d') . ' ' . $event->range_end_time)->toIso8601String()
                                : $event->end_date?->toIso8601String()),
                        'start_time' => $event->start_time,
                        'door_time' => $event->door_time,
                        'end_time' => $event->end_time,

                        // Location & Links
                        'address' => $event->address,
                        'website_url' => $event->website_url,
                        'facebook_url' => $event->facebook_url,
                        'event_website_url' => $event->event_website_url,
                        'venue' => $event->venue ? [
                            'id' => $event->venue->id,
                            'name' => $event->venue->getTranslation('name', $locale),
                            'city' => $event->venue->city,
                            'country' => $event->venue->country,
                            // coordonatele: hărțile și globul turneului din template-uri
                            'latitude' => $event->venue->lat !== null ? (float) $event->venue->lat : null,
                            'longitude' => $event->venue->lng !== null ? (float) $event->venue->lng : null,
                        ] : null,

                        // Media
                        'poster_url' => $event->poster_url ? Storage::disk('public')->url($event->poster_url) : null,
                        'hero_image_url' => $event->hero_image_url ? Storage::disk('public')->url($event->hero_image_url) : null,

                        // Content
                        'short_description' => $event->getTranslation('short_description', $locale),
                        'description' => $event->getTranslation('description', $locale),
                        'ticket_terms' => $event->getTranslation('ticket_terms', $locale),

                        // Taxonomies & Relations
                        'event_types' => $event->eventTypes->map(fn ($type) => [
                            'id' => $type->id,
                            'name' => $type->getTranslation('name', $locale),
                            'slug' => $type->slug,
                        ]),
                        'event_genres' => $event->eventGenres->map(fn ($genre) => [
                            'id' => $genre->id,
                            'name' => $genre->getTranslation('name', $locale),
                            'slug' => $genre->slug,
                        ]),
                        'artists' => $event->artists->map(fn ($artist) => [
                            'id' => $artist->id,
                            'name' => $artist->name,
                            'image' => $artist->main_image_url ? Storage::disk('public')->url($artist->main_image_url) : null,
                        ]),
                        'tags' => $event->tags->map(fn ($tag) => [
                            'id' => $tag->id,
                            'name' => $tag->name,
                            'slug' => $tag->slug,
                        ]),

                        // Tickets - exclude invitations (meta->is_invitation = true)
                        'ticket_types' => $event->ticketTypes
                            ->filter(fn ($type) => !($type->meta['is_invitation'] ?? false))
                            ->map(fn ($type) => [
                                'id' => $type->id,
                                'name' => $type->name,
                                'description' => $type->description ?? '',
                                // în listă fără has_seating: două interogări pe bilet, pentru fiecare eveniment
                                ...$this->ticketExtras($type, $locale, false),
                                'sku' => $type->sku,
                                'price' => $type->price_max,
                                'sale_price' => $type->price ?? null,
                                'discount_percent' => $type->price && $type->price_max
                                    ? round((1 - ($type->price / $type->price_max)) * 100, 2)
                                    : null,
                                'currency' => $type->currency ?? 'RON',
                                'available' => $type->available_quantity,
                                'capacity' => $type->quota_total,
                                'status' => $type->status,
                                'sales_start_at' => $type->sales_start_at?->toIso8601String(),
                                'sales_end_at' => $type->sales_end_at?->toIso8601String(),
                                'bulk_discounts' => $type->bulk_discounts ?? [],
                            ])->sortBy('sort_order')->values(),
                        'price_from' => $event->ticketTypes
                            ->filter(fn ($type) => !($type->meta['is_invitation'] ?? false))
                            ->min('display_price'),
                        ...$this->eventExtras($event),
                    ];
                }),
                'meta' => [
                    'total' => $total,
                    'page' => $page,
                    'per_page' => $perPage,
                ],
            ],
        ])->header('Cache-Control', 'public, max-age=60, s-maxage=120');
    }

    /**
     * Câmpurile biletului pentru site-urile de tenant (templates): traducerea opțională din
     * meta.i18n.{locale} (name / description / perks / group), beneficiile, grupul, ordinea,
     * culoarea, ziua (bilete de o zi), parcarea și has_seating (se cumpără alegând locul pe hartă).
     * Cheile name/description de aici le înlocuiesc pe cele de bază doar când există traducere.
     */
    private function ticketExtras($type, string $locale, bool $withSeating = true): array
    {
        $tr = (array) ($type->meta['i18n'][$locale] ?? []);
        return array_filter([
            'name' => $tr['name'] ?? null,
            'description' => $tr['description'] ?? null,
        ], fn ($v) => $v !== null && $v !== '') + [
            'perks' => array_values(array_filter((array) ($tr['perks'] ?? $type->perks ?? []))),
            'group' => ($tr['group'] ?? null) ?: ($type->ticket_group ?: null),
            'sort_order' => (int) ($type->sort_order ?? 0),
            'color' => $type->color ?: null,
            'valid_date' => $type->valid_date?->toDateString(),
            'is_parking' => (bool) $type->is_parking,
        ] + ($withSeating ? ['has_seating' => $type->hasSeatingAssigned()] : []);
    }

    /**
     * Câmpurile evenimentului pentru site-urile de tenant: biletele vândute de alt organizator
     * (link extern) și câte bilete mai sunt („ultimele bilete”, „sold out” în listele de date).
     */
    private function eventExtras(Event $event): array
    {
        $types = $event->ticketTypes->filter(fn ($type) => !($type->meta['is_invitation'] ?? false));
        $unlimited = $types->contains(fn ($type) => (int) $type->available_quantity >= PHP_INT_MAX);
        $left = $unlimited ? null : (int) $types->sum(fn ($type) => max(0, (int) ($type->available_quantity ?? 0)));
        $cap = (int) $types->sum(fn ($type) => max(0, (int) ($type->quota_total ?? 0)));
        return [
            'external_ticket_url' => $event->external_ticket_url ?: null,
            'external_ticket_label' => $event->external_ticket_label ?: null,
            'tickets_left' => $types->isEmpty() ? null : $left,
            'tickets_low' => $left !== null && $types->isNotEmpty() && $left > 0 && $left <= max(20, (int) round($cap * 0.05)),
        ];
    }

    /**
     * Get single event details
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $tenant = $this->resolveRequestTenant($request);

        if (!$tenant) {
            return response()->json([
                'success' => false,
                'message' => 'Tenant not found',
            ], 404);
        }

        // Get venue IDs owned by this tenant for hosted events
        $ownedVenueIds = $this->getOwnedVenueIds($tenant);

        // Find event: either owned by tenant OR at tenant's venue
        $event = Event::where('slug', $slug)
            ->where(function ($q) use ($tenant, $ownedVenueIds) {
                $q->where('tenant_id', $tenant->id);
                if (!empty($ownedVenueIds)) {
                    $q->orWhereIn('venue_id', $ownedVenueIds);
                }
            })
            ->with([
                'venue',
                'eventTypes',
                'eventGenres',
                'artists.artistTypes',
                'artists.artistGenres',
                'ticketTypes' => fn ($q) => $q->where('status', 'active'),
                'tags',
                'tenant:id,name,public_name,slug,company_name,website',
                'tenantArtists',
            ])
            ->first();

        if (!$event) {
            return response()->json([
                'success' => false,
                'message' => 'Event not found',
            ], 404);
        }

        $isHosted = $event->tenant_id !== $tenant->id;

        $locale = $request->query('locale', 'en');

        // Commission info
        $commissionMode = $event->getEffectiveCommissionMode();
        $commissionRate = $event->getEffectiveCommissionRate();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $event->id,
                'title' => $event->getTranslation('title', $locale),
                'slug' => $event->slug,

                // Hosted event info
                'is_hosted' => $isHosted,
                'organizer' => $isHosted ? [
                    'name' => $event->tenant?->public_name ?? $event->tenant?->name,
                    'slug' => $event->tenant?->slug,
                    'company_name' => $event->tenant?->company_name,
                    'website' => $event->tenant?->website,
                ] : null,

                'is_sold_out' => $event->is_sold_out ?? false,
                'door_sales_only' => $event->door_sales_only ?? false,
                'is_cancelled' => $event->is_cancelled ?? false,
                'cancel_reason' => $event->cancel_reason,
                'is_postponed' => $event->is_postponed ?? false,
                'postponed_date' => $event->postponed_date && $event->postponed_start_time
                    ? \Carbon\Carbon::parse($event->postponed_date->format('Y-m-d') . ' ' . $event->postponed_start_time)->toIso8601String()
                    : $event->postponed_date?->toIso8601String(),
                'postponed_start_time' => $event->postponed_start_time,
                'postponed_door_time' => $event->postponed_door_time,
                'postponed_end_time' => $event->postponed_end_time,
                'postponed_reason' => $event->postponed_reason,
                'is_promoted' => $event->is_promoted ?? false,
                'promoted_until' => $event->promoted_until?->toIso8601String(),
                'duration_mode' => $event->duration_mode,
                'start_date' => $event->duration_mode === 'single_day' && $event->start_date && $event->start_time
                    ? \Carbon\Carbon::parse($event->start_date->format('Y-m-d') . ' ' . $event->start_time)->toIso8601String()
                    : $event->start_date?->toIso8601String(),
                'end_date' => $event->duration_mode === 'single_day' && $event->start_date && $event->end_time
                    ? \Carbon\Carbon::parse($event->start_date->format('Y-m-d') . ' ' . $event->end_time)->toIso8601String()
                    : ($event->duration_mode === 'range' && $event->end_date && $event->range_end_time
                        ? \Carbon\Carbon::parse($event->end_date->format('Y-m-d') . ' ' . $event->range_end_time)->toIso8601String()
                        : $event->end_date?->toIso8601String()),
                'start_time' => $event->start_time,
                'door_time' => $event->door_time,
                'end_time' => $event->end_time,
                'address' => $event->address,
                'website_url' => $event->website_url,
                'facebook_url' => $event->facebook_url,
                'event_website_url' => $event->event_website_url,

                // Enhanced venue data
                'venue' => $event->venue ? [
                    'id' => $event->venue->id,
                    'name' => $event->venue->getTranslation('name', $locale),
                    'slug' => $event->venue->slug ?? null,
                    'address' => $event->venue->address,
                    'city' => $event->venue->city,
                    'state' => $event->venue->state,
                    'country' => $event->venue->country,
                    'latitude' => $event->venue->lat,
                    'longitude' => $event->venue->lng,
                    'google_maps_url' => $event->venue->google_maps_url,
                    'phone' => $event->venue->phone,
                    'phone2' => $event->venue->phone2,
                    'email' => $event->venue->email,
                    'email2' => $event->venue->email2,
                    'website_url' => $event->venue->website_url,
                    'image_url' => $event->venue->image_url ? Storage::disk('public')->url($event->venue->image_url) : null,
                ] : null,

                'poster_url' => $event->poster_url ? Storage::disk('public')->url($event->poster_url) : null,
                'hero_image_url' => $event->hero_image_url ? Storage::disk('public')->url($event->hero_image_url) : null,
                'short_description' => $event->getTranslation('short_description', $locale),
                'description' => $event->getTranslation('description', $locale),
                'ticket_terms' => $event->getTranslation('ticket_terms', $locale),
                'gallery' => collect($event->gallery ?? [])
                    ->filter()
                    ->map(fn ($p) => (preg_match('#^https?://#', $p) ? $p : Storage::disk('public')->url($p)))
                    ->values()
                    ->all(),

                // Theater vertical details
                'theater' => [
                    'director' => $event->theater_director,
                    'lead'     => $event->theater_lead,
                    'duration' => $event->theater_duration,
                    'cast'     => $event->theater_cast ?? [],
                    'creative' => $event->theater_creative ?? [],
                ],

                // Commission info
                'commission' => [
                    'mode' => $commissionMode, // 'included' or 'added_on_top'
                    'rate' => $commissionRate, // percentage (e.g., 5.00 means 5%)
                    'is_added_on_top' => $commissionMode === 'added_on_top',
                ],

                // SEO data
                'seo' => $event->seo ?? [],

                'event_types' => $event->eventTypes->map(fn ($type) => [
                    'id' => $type->id,
                    'name' => $type->getTranslation('name', $locale),
                    'slug' => $type->slug,
                ]),
                'event_genres' => $event->eventGenres->map(fn ($genre) => [
                    'id' => $genre->id,
                    'name' => $genre->getTranslation('name', $locale),
                    'slug' => $genre->slug,
                ]),
                'artists' => $event->artists->map(fn ($artist) => [
                    'id' => $artist->id,
                    'name' => $artist->name,
                    'slug' => $artist->slug ?? null,
                    'bio' => $artist->getTranslation('bio_html', $locale),
                    'image' => $artist->main_image_url ? Storage::disk('public')->url($artist->main_image_url) : null,
                    'portrait' => $artist->portrait_url ? Storage::disk('public')->url($artist->portrait_url) : null,
                    'city' => $artist->city,
                    'country' => $artist->country,
                    // Social Links
                    'website' => $artist->website,
                    'facebook_url' => $artist->facebook_url,
                    'instagram_url' => $artist->instagram_url,
                    'youtube_url' => $artist->youtube_url,
                    'spotify_url' => $artist->spotify_url,
                    'tiktok_url' => $artist->tiktok_url,
                    // Social Stats
                    'youtube_subscribers' => $artist->youtube_followers ?? $artist->followers_youtube,
                    'youtube_total_views' => $artist->youtube_total_views,
                    'spotify_followers' => $artist->spotify_followers,
                    'spotify_popularity' => $artist->spotify_popularity,
                    'spotify_monthly_listeners' => $artist->spotify_monthly_listeners,
                    'facebook_followers' => $artist->facebook_followers ?? $artist->followers_facebook,
                    'instagram_followers' => $artist->instagram_followers ?? $artist->followers_instagram,
                    'tiktok_followers' => $artist->tiktok_followers ?? $artist->followers_tiktok,
                    // YouTube Videos - parse URLs to extract video IDs
                    'youtube_videos' => collect($artist->youtube_videos ?? [])->map(function ($video) {
                        $url = is_array($video) ? ($video['url'] ?? null) : $video;
                        if (!$url) return null;

                        // Extract video ID from YouTube URL
                        $videoId = null;
                        if (preg_match('/(?:youtube\.com\/(?:watch\?v=|embed\/|v\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $url, $matches)) {
                            $videoId = $matches[1];
                        }

                        return $videoId ? [
                            'video_id' => $videoId,
                            'url' => $url,
                            'title' => is_array($video) ? ($video['title'] ?? null) : null,
                        ] : null;
                    })->filter()->values()->toArray(),
                    // Types and Genres
                    'artist_types' => $artist->artistTypes->map(fn ($type) => [
                        'id' => $type->id,
                        'name' => $type->getTranslation('name', $locale),
                        'slug' => $type->slug,
                    ]),
                    'artist_genres' => $artist->artistGenres->map(fn ($genre) => [
                        'id' => $genre->id,
                        'name' => $genre->getTranslation('name', $locale),
                        'slug' => $genre->slug,
                    ]),
                ]),
                'tags' => $event->tags->map(fn ($tag) => [
                    'id' => $tag->id,
                    'name' => $tag->getTranslation('name', $locale),
                    'slug' => $tag->slug,
                ]) ?? [],

                // Ticket types with commission calculation - exclude invitations
                // Commission is ALWAYS calculated from BASE price (price_max), not discounted price
                'ticket_types' => $event->ticketTypes
                    ->filter(fn ($type) => !($type->meta['is_invitation'] ?? false))
                    ->map(function ($type) use ($commissionMode, $commissionRate, $locale) {
                        $basePrice = $type->price_max; // Always use base price for commission
                        $effectivePrice = $type->price ?? $type->price_max; // Sale price or base price
                        $commissionAmount = $commissionMode === 'added_on_top' && $basePrice
                            ? round($basePrice * ($commissionRate / 100), 2)
                            : 0;
                        $finalPrice = $commissionMode === 'added_on_top' && $effectivePrice
                            ? round($effectivePrice + $commissionAmount, 2)
                            : $effectivePrice;

                        return [
                            'id' => $type->id,
                            'name' => $type->name,
                            'description' => $type->description ?? '',
                            ...$this->ticketExtras($type, $locale),
                            'sku' => $type->sku,
                            'price' => $type->price_max,
                            'sale_price' => $type->price ?? null,
                            'discount_percent' => $type->price && $type->price_max
                                ? round((1 - ($type->price / $type->price_max)) * 100, 2)
                                : null,
                            'currency' => $type->currency ?? 'RON',
                            'available' => $type->available_quantity,
                            'capacity' => $type->capacity,
                            'status' => $type->status,
                            'sales_start_at' => $type->sales_start_at?->toIso8601String(),
                            'sales_end_at' => $type->sales_end_at?->toIso8601String(),
                            'bulk_discounts' => $type->bulk_discounts ?? [],
                            // Commission details per ticket
                            'commission_amount' => $commissionAmount,
                            'final_price' => $finalPrice, // Price customer pays (with commission if added_on_top)
                        ];
                    })->sortBy('sort_order')->values(),
                'price_from' => $event->ticketTypes
                    ->filter(fn ($type) => !($type->meta['is_invitation'] ?? false))
                    ->min('display_price'),
                ...$this->eventExtras($event),
                // Artiștii din rosterul tenantului (agenții, trupe): cine cântă, cu pagina lor
                'roster' => $event->tenantArtists->where('status', 'active')->map(fn ($a) => [
                    'slug' => $a->slug ?: (string) $a->id,
                    'name' => $a->name,
                    'photo' => $a->photo_url ? (preg_match('#^https?://#', $a->photo_url) ? $a->photo_url : Storage::disk('public')->url($a->photo_url)) : null,
                    'role_in_event' => $a->pivot?->role_in_event,
                ])->values(),
            ],
        ])->header('Cache-Control', 'public, max-age=30, s-maxage=60');
    }

    /**
     * Get event ticket types
     */
    public function tickets(Request $request, string $slug): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');

        // Get ticket types for the event
        $tickets = [];

        return response()->json([
            'success' => true,
            'data' => $tickets,
        ]);
    }

    /**
     * Get event seating layout (if applicable)
     */
    public function seating(Request $request, string $slug): JsonResponse
    {
        $tenant = $request->attributes->get('tenant');

        // Get seating layout
        $seating = null;

        return response()->json([
            'success' => true,
            'data' => $seating,
        ]);
    }

    /**
     * List past events for the tenant
     */
    public function pastEvents(Request $request): JsonResponse
    {
        $tenant = $this->resolveRequestTenant($request);

        if (!$tenant) {
            return response()->json([
                'success' => false,
                'message' => 'Tenant not found',
            ], 404);
        }

        $search = $request->query('search');
        $category = $request->query('category');
        $year = $request->query('year');
        $month = $request->query('month');
        $page = $request->query('page', 1);
        $perPage = $request->query('per_page', 50);
        $includeHosted = $request->query('include_hosted', true);

        // Get venue IDs owned by this tenant for hosted events
        $ownedVenueIds = $this->getOwnedVenueIds($tenant);

        // Build base query scope
        $buildQuery = function () use ($tenant, $ownedVenueIds, $includeHosted) {
            $query = Event::query();
            if ($includeHosted && !empty($ownedVenueIds)) {
                $query->where(function ($q) use ($tenant, $ownedVenueIds) {
                    $q->where('tenant_id', $tenant->id)
                        ->orWhereIn('venue_id', $ownedVenueIds);
                });
            } else {
                $query->where('tenant_id', $tenant->id);
            }
            return $query->past();
        };

        // Get available years and months via DB aggregation (not loading all events)
        $availableFilters = $this->getAvailableYearsAndMonthsFromDb($buildQuery);

        $query = $buildQuery();

        // Year filter
        if ($year) {
            $query->where(function ($q) use ($year) {
                $q->whereYear('event_date', $year)
                  ->orWhereYear('range_start_date', $year);
            });
        }

        // Month filter (requires year)
        if ($month && $year) {
            $query->where(function ($q) use ($month, $year) {
                $q->where(function ($subQ) use ($month, $year) {
                    $subQ->whereYear('event_date', $year)
                         ->whereMonth('event_date', $month);
                })->orWhere(function ($subQ) use ($month, $year) {
                    $subQ->whereYear('range_start_date', $year)
                         ->whereMonth('range_start_date', $month);
                });
            });
        }

        // Search
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('title->en', 'ilike', "%{$search}%")
                  ->orWhere('title->ro', 'ilike', "%{$search}%");
            });
        }

        // Category filter
        if ($category) {
            $query->whereHas('eventTypes', function ($q) use ($category) {
                $q->where('slug', $category);
            });
        }

        $total = $query->count();

        // Order by start_date descending (most recent first)
        $events = $query->with([
                'venue:id,name,city,slug,country,lat,lng',
                'eventTypes',
                'eventGenres',
                'artists:id,name,main_image_url',
                'tags',
                'tenant:id,name,public_name,slug',
            ])
            ->orderBy('event_date', 'desc')
            ->orderBy('range_start_date', 'desc')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        $locale = $request->query('locale', 'en');

        return response()->json([
            'success' => true,
            'data' => [
                'events' => $events->map(function ($event) use ($locale, $tenant) {
                    $isHosted = $event->tenant_id !== $tenant->id;

                    return [
                        'id' => $event->id,
                        'title' => $event->getTranslation('title', $locale),
                        'slug' => $event->slug,

                        // Hosted event info
                        'is_hosted' => $isHosted,
                        'organizer' => $isHosted ? [
                            'name' => $event->tenant?->public_name ?? $event->tenant?->name,
                            'slug' => $event->tenant?->slug,
                        ] : null,

                        // Status Flags
                        'is_cancelled' => $event->is_cancelled ?? false,
                        'is_postponed' => $event->is_postponed ?? false,

                        // Schedule
                        'duration_mode' => $event->duration_mode,
                        'start_date' => $event->start_date?->toIso8601String(),
                        'end_date' => $event->end_date?->toIso8601String(),
                        'start_time' => $event->start_time,

                        // Location
                        'venue' => $event->venue ? [
                            'id' => $event->venue->id,
                            'name' => $event->venue->getTranslation('name', $locale),
                            'city' => $event->venue->city,
                            'country' => $event->venue->country,
                            // coordonatele: hărțile și globul turneului din template-uri
                            'latitude' => $event->venue->lat !== null ? (float) $event->venue->lat : null,
                            'longitude' => $event->venue->lng !== null ? (float) $event->venue->lng : null,
                        ] : null,

                        // Media
                        'poster_url' => $event->poster_url ? Storage::disk('public')->url($event->poster_url) : null,
                        'hero_image_url' => $event->hero_image_url ? Storage::disk('public')->url($event->hero_image_url) : null,

                        // Content
                        'short_description' => $event->getTranslation('short_description', $locale),

                        // Taxonomies
                        'event_types' => $event->eventTypes->map(fn ($type) => [
                            'id' => $type->id,
                            'name' => $type->getTranslation('name', $locale),
                            'slug' => $type->slug,
                        ]),
                        'artists' => $event->artists->map(fn ($artist) => [
                            'id' => $artist->id,
                            'name' => $artist->name,
                            'image' => $artist->main_image_url ? Storage::disk('public')->url($artist->main_image_url) : null,
                        ]),

                        // Note: No ticket_types for past events - they can't be purchased
                    ];
                }),
                'filters' => $availableFilters,
                'meta' => [
                    'total' => $total,
                    'page' => $page,
                    'per_page' => $perPage,
                ],
            ],
        ])->header('Cache-Control', 'public, max-age=300, s-maxage=600');
    }

    /**
     * Get available years and months via DB aggregation (no full table load)
     */
    protected function getAvailableYearsAndMonthsFromDb(callable $buildQuery): array
    {
        $rows = $buildQuery()
            ->selectRaw('EXTRACT(YEAR FROM COALESCE(event_date, range_start_date)) as yr, EXTRACT(MONTH FROM COALESCE(event_date, range_start_date)) as mo')
            ->whereRaw('COALESCE(event_date, range_start_date) IS NOT NULL')
            ->groupByRaw('yr, mo')
            ->orderByRaw('yr DESC, mo ASC')
            ->get();

        $yearMonths = [];
        foreach ($rows as $row) {
            $year = (int) $row->yr;
            $month = (int) $row->mo;
            if (!isset($yearMonths[$year])) {
                $yearMonths[$year] = [];
            }
            $yearMonths[$year][] = $month;
        }

        return [
            'years' => array_keys($yearMonths),
            'months_by_year' => $yearMonths,
        ];
    }
}
