<?php

namespace App\Http\Controllers\Api\MarketplaceClient\Organizer;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Jobs\SendEventStatusAlertJob;
use App\Models\Event;
use App\Models\EventGoal;
use App\Models\EventMilestone;
use App\Models\MarketplaceOrganizer;
use App\Models\TicketType;
use App\Models\MarketplaceTransaction;
use App\Models\Order;
use App\Models\VenueOwnerNote;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Carbon\Carbon;

class EventsController extends BaseController
{
    /**
     * List organizer's events
     */
    public function index(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $query = Event::where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->with(['ticketTypes', 'venue', 'marketplaceCity']);

        // Per-event whitelist: when the caller is a non-admin team member and
        // they have an explicit event whitelist, restrict the list. Empty
        // whitelist = no restriction (legacy default). Admins always see all.
        $member = $this->currentTeamMember($request);
        if ($member && $member->role !== 'admin') {
            $allowedIds = $member->events()->pluck('events.id')->all();
            if (!empty($allowedIds)) {
                $query->whereIn('id', $allowedIds);
            }
        }

        $countsQuery = clone $query;

        // Mobile-only flag: hide events that aren't approved yet (drafts,
        // pending review, rejected). The mobile scanner / POS app has nothing
        // operational to do with those, and they confused organizers.
        if ($request->boolean('published_only')) {
            $query->where('is_published', true)
                  ->where('is_cancelled', false);
        }

        // Filters - map 'status' to Event fields
        if ($request->has('status')) {
            $status = $request->status;
            if ($status === 'draft') {
                $query->where('is_published', false);
            } elseif ($status === 'published' || $status === 'approved') {
                $query->where('is_published', true);
            } elseif ($status === 'cancelled') {
                $query->where('is_cancelled', true);
            }
        }

        if ($request->has('upcoming')) {
            $query->upcoming();
        }

        if ($request->has('past')) {
            $query->past();
        }

        // Sorting - map starts_at to event_date
        $sortField = $request->input('sort', 'event_date');
        if ($sortField === 'starts_at') {
            $sortField = 'event_date';
        }
        $sortDir = $request->input('order', 'desc');
        $query->orderBy($sortField, $sortDir);

        // Opt-in summary over ALL the organizer's events (ignores request
        // filters and pagination) — the sidebar counter needs the full set,
        // one page of the list undercounts.
        $meta = [];
        if ($request->boolean('with_counts')) {
            $allEvents = (clone $countsQuery)
                ->without(['ticketTypes', 'venue', 'marketplaceCity'])
                ->with('marketplaceClient')
                ->get();
            $meta = [
                'counts' => [
                    'total' => $allEvents->count(),
                    'ongoing' => $allEvents->filter(fn (Event $e) => $e->isOngoing())->count(),
                ],
                'has_leisure_venue' => $allEvents->contains(
                    fn (Event $e) => ($e->display_template ?? 'standard') === 'leisure_venue'
                ),
            ];
        }

        $perPage = min((int) $request->input('per_page', 20), 100);
        $events = $query->paginate($perPage);

        return $this->paginated($events, function ($event) {
            return $this->formatEvent($event);
        }, $meta);
    }

    /**
     * Get single event
     */
    public function show(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::with(['ticketTypes', 'venue', 'marketplaceCity', 'marketplaceEventCategory', 'eventGenres', 'artists'])
            ->where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        // Non-admin team members can only access events on their whitelist.
        $member = $this->currentTeamMember($request);
        if ($member && $member->role !== 'admin') {
            $allowedIds = $member->events()->pluck('events.id')->all();
            if (!empty($allowedIds) && !in_array((int) $event->id, $allowedIds, true)) {
                return $this->error('Event not accessible', 403);
            }
        }

        return $this->success([
            'event' => $this->formatEventDetailed($event),
        ]);
    }

    /**
     * Create a new event
     */
    public function store(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        if (!$organizer->isActive()) {
            return $this->error('Your account must be approved before creating events', 403);
        }

        $isDraft = $request->boolean('is_draft', false);

        $rules = [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:10000',
            'ticket_terms' => 'nullable|string|max:10000',
            'thank_you_message' => 'nullable|string|max:20000',
            'short_description' => 'nullable|string|max:500',
            'duration_mode' => 'nullable|string|in:single_day,range,multi_day',
            'starts_at' => $isDraft ? 'nullable|date' : 'required|date|after:now',
            'ends_at' => 'nullable|date',
            'doors_open_at' => 'nullable|date',
            'venue_id' => 'nullable|integer|exists:venues,id',
            'venue_name' => $isDraft ? 'nullable|string|max:255' : 'required|string|max:255',
            'venue_address' => 'nullable|string|max:500',
            'venue_city' => $isDraft ? 'nullable|string|max:100' : 'required|string|max:100',
            'marketplace_event_category_id' => 'nullable|integer|exists:marketplace_event_categories,id',
            'genre_ids' => 'nullable|array',
            'artist_ids' => 'nullable|array',
            'website_url' => 'nullable|url|max:500',
            'event_website_url' => 'nullable|url|max:500',
            'facebook_url' => 'nullable|url|max:500',
            'video_url' => 'nullable|url|max:500',
            'category' => 'nullable|string|max:100',
            'tags' => 'nullable|array',
            'capacity' => 'nullable|integer|min:1',
            'max_tickets_per_order' => 'nullable|integer|min:1|max:50',
            'sales_start_at' => 'nullable|date',
            'sales_end_at' => 'nullable|date',
            // Doar modul (inclus / peste). Procentul și minimul vin din fișa organizatorului.
            'commission_mode' => 'nullable|string|in:included,added_on_top',
            'ticket_types' => $isDraft ? 'nullable|array' : 'required|array|min:1',
            'ticket_types.*.name' => 'required|string|max:255',
            'ticket_types.*.description' => 'nullable|string|max:500',
            'ticket_types.*.price' => 'required|numeric|min:0',
            'ticket_types.*.quantity' => 'nullable|integer|min:1',
            'ticket_types.*.min_per_order' => 'nullable|integer|min:1',
            'ticket_types.*.max_per_order' => 'nullable|integer|min:1',
            // Varianta POS a tipului de bilet (vânzare doar din aplicație, comision inclus)
            'ticket_types.*.is_pos' => 'nullable|boolean',
            'ticket_types.*.pos' => 'nullable|array',
            'ticket_types.*.pos.enabled' => 'required_with:ticket_types.*.pos|boolean',
            'ticket_types.*.pos.name' => 'nullable|string|max:250',
            'ticket_types.*.pos.price' => 'nullable|numeric|min:0',
            'ticket_types.*.pos.quantity' => 'nullable|integer|min:1',
        ] + $this->freeWithCodeValidationRules();

        $validated = $request->validate($rules);

        // "Bilet gratuit cu cod promo" is ADMIN-ONLY (Filament). Rows carrying
        // free_with_code (e.g. from a cached old organizer form) are dropped
        // here — never created from the organizer panel, and never passed on
        // as a plain (public, 0-lei) ticket type.
        [$paidTicketRows] = $this->splitFreeWithCodeRows($validated['ticket_types'] ?? []);
        if (isset($validated['ticket_types'])) {
            $validated['ticket_types'] = $this->guardInvitationTicketRows(null, $paidTicketRows);
        }
        $freeTicketRows = [];

        try {
            DB::beginTransaction();

            $baseSlug = Str::slug($validated['name']);
            $slug = $baseSlug;
            $counter = 1;
            while (Event::where('marketplace_client_id', $organizer->marketplace_client_id)
                ->where('slug', $slug)->exists()) {
                $slug = $baseSlug . '-' . $counter;
                $counter++;
            }

            // Parse dates for Event model
            $startsAt = $validated['starts_at'] ?? null;
            $endsAt = $validated['ends_at'] ?? null;
            $doorsAt = $validated['doors_open_at'] ?? null;
            $durationMode = $validated['duration_mode'] ?? 'single_day';

            $startDate = $startsAt ? Carbon::parse($startsAt)->toDateString() : null;
            $startTime = $startsAt ? Carbon::parse($startsAt)->format('H:i') : null;
            $endDate = $endsAt ? Carbon::parse($endsAt)->toDateString() : null;
            $endTime = $endsAt ? Carbon::parse($endsAt)->format('H:i') : null;
            $doorTime = $doorsAt ? Carbon::parse($doorsAt)->format('H:i') : null;

            // Build date fields based on duration mode
            $dateFields = [];
            if ($durationMode === 'range') {
                $dateFields = [
                    'range_start_date' => $startDate,
                    'range_start_time' => $startTime,
                    'range_end_date' => $endDate,
                    'range_end_time' => $endTime,
                ];
            } else {
                $dateFields = [
                    'event_date' => $startDate,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'door_time' => $doorTime,
                ];
            }

            $event = Event::create(array_merge([
                'marketplace_client_id' => $organizer->marketplace_client_id,
                'marketplace_organizer_id' => $organizer->id,
                'title' => ['ro' => $validated['name'], 'en' => $validated['name']],
                'slug' => $slug,
                'description' => ['ro' => $validated['description'] ?? '', 'en' => $validated['description'] ?? ''],
                'ticket_terms' => ['ro' => $validated['ticket_terms'] ?? '', 'en' => $validated['ticket_terms'] ?? ''],
                'thank_you_message' => !empty($validated['thank_you_message'])
                    ? ['ro' => $validated['thank_you_message'], 'en' => $validated['thank_you_message']]
                    : null,
                'short_description' => ['ro' => $validated['short_description'] ?? '', 'en' => $validated['short_description'] ?? ''],
                'duration_mode' => $durationMode,
                'venue_id' => $validated['venue_id'] ?? null,
                'suggested_venue_name' => empty($validated['venue_id']) ? ($validated['venue_name'] ?? null) : null,
                'address' => $validated['venue_address'] ?? null,
                'marketplace_event_category_id' => $validated['marketplace_event_category_id'] ?? null,
                'website_url' => $validated['website_url'] ?? null,
                'event_website_url' => $validated['event_website_url'] ?? null,
                'facebook_url' => $validated['facebook_url'] ?? null,
                'video_url' => $validated['video_url'] ?? null,
                'commission_mode' => $validated['commission_mode'] ?? null,
                'is_published' => false,
            ], $dateFields));

            // Create ticket types using TicketType model.
            // NB: price_cents / quota_total are real DB columns but NOT in
            // TicketType::$fillable — assignments via mass-create go nowhere.
            // Route through the virtual price_max / capacity attributes whose
            // mutators correctly write to those underlying columns.
            // min_per_order / max_per_order are NOT NULL in the DB; default
            // them to 1 and the event-level max_tickets_per_order (or 10) so
            // organizers don't have to fill those fields per ticket type.
            $defaultMaxPerOrder = (int) ($validated['max_tickets_per_order'] ?? 10);
            foreach ($paidTicketRows as $index => $ticketTypeData) {
                $createdTicketType = TicketType::create([
                    'event_id' => $event->id,
                    'name' => $ticketTypeData['name'],
                    'description' => $ticketTypeData['description'] ?? null,
                    'currency' => 'RON',
                    'price_max' => $ticketTypeData['price'],
                    'capacity' => $ticketTypeData['quantity'] ?? null, // null becomes -1 = unlimited
                    'min_per_order' => $ticketTypeData['min_per_order'] ?? 1,
                    'max_per_order' => $ticketTypeData['max_per_order'] ?? $defaultMaxPerOrder,
                    'quota_sold' => 0,
                    'status' => 'active',
                ]);
                $this->applyPosRow($createdTicketType, $ticketTypeData);
            }

            // Free-with-code ticket types (created after the regular ones so
            // trigger/seat references can be checked against real ids).
            $this->applyFreeWithCodeRows($event, $freeTicketRows);

            // Auto-fill eventTypes from the chosen category — this matches the
            // Filament admin behavior so Genuri eveniment isn't blank when the
            // operator opens the event in core admin.
            if (!empty($validated['marketplace_event_category_id'])) {
                $category = \App\Models\MarketplaceEventCategory::find($validated['marketplace_event_category_id']);
                if ($category && !empty($category->event_type_ids)) {
                    $event->eventTypes()->sync($category->event_type_ids);
                }
            }

            // City / address / tax registry from the library venue (or the
            // typed city) + "Tip manifestare" from category/types, so the
            // admin sees them filled, like events created in Filament.
            $this->syncEventLocation($event, $validated['venue_city'] ?? null);
            $event = $event->fresh();
            if (!$event->manifestation_type && ($guess = $event->guessManifestationType())) {
                $event->update(['manifestation_type' => $guess]);
            }

            // Sync genres if provided
            if (!empty($validated['genre_ids'])) {
                $event->eventGenres()->sync($validated['genre_ids']);
            }

            // Sync artists if provided
            if (!empty($validated['artist_ids'])) {
                $event->artists()->sync($validated['artist_ids']);
            }

            DB::commit();

            return $this->success([
                'event' => $this->formatEventDetailed($event->load(['ticketTypes', 'eventGenres', 'artists', 'venue'])),
            ], 'Event created successfully', 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error('Failed to create event: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Update an event
     */
    public function update(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $rules = [
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string|max:10000',
            'ticket_terms' => 'nullable|string|max:10000',
            'thank_you_message' => 'nullable|string|max:20000',
            'short_description' => 'nullable|string|max:500',
            'duration_mode' => 'nullable|string|in:single_day,range,multi_day',
            'doors_open_at' => 'nullable|date',
            'marketplace_event_category_id' => 'nullable|integer|exists:marketplace_event_categories,id',
            'genre_ids' => 'nullable|array',
            'artist_ids' => 'nullable|array',
            'website_url' => 'nullable|url|max:500',
            'event_website_url' => 'nullable|url|max:500',
            'facebook_url' => 'nullable|url|max:500',
            'video_url' => 'nullable|url|max:500',
            'category' => 'nullable|string|max:100',
            'tags' => 'nullable|array',
        ];

        // Draft events can edit all fields
        $isDraft = $request->boolean('is_draft', false);
        $rules = array_merge($rules, [
            'starts_at' => $isDraft ? 'nullable|date' : 'sometimes|date|after:now',
            'ends_at' => 'nullable|date',
            'venue_id' => 'nullable|integer|exists:venues,id',
            'venue_name' => 'nullable|string|max:255',
            'venue_address' => 'nullable|string|max:500',
            'venue_city' => 'nullable|string|max:100',
            'capacity' => 'nullable|integer|min:1',
            'max_tickets_per_order' => 'nullable|integer|min:1|max:50',
            'sales_start_at' => 'nullable|date',
            'sales_end_at' => 'nullable|date',
            'commission_mode' => 'nullable|string|in:included,added_on_top',
            'ticket_types' => 'nullable|array',
            'ticket_types.*.id' => 'nullable|integer',
            'ticket_types.*.name' => 'required|string|max:255',
            'ticket_types.*.description' => 'nullable|string|max:500',
            'ticket_types.*.price' => 'required|numeric|min:0',
            'ticket_types.*.quantity' => 'nullable|integer|min:1',
            'ticket_types.*.min_per_order' => 'nullable|integer|min:1',
            'ticket_types.*.max_per_order' => 'nullable|integer|min:1',
            // Varianta POS a tipului de bilet (vânzare doar din aplicație, comision inclus)
            'ticket_types.*.is_pos' => 'nullable|boolean',
            'ticket_types.*.pos' => 'nullable|array',
            'ticket_types.*.pos.enabled' => 'required_with:ticket_types.*.pos|boolean',
            'ticket_types.*.pos.name' => 'nullable|string|max:250',
            'ticket_types.*.pos.price' => 'nullable|numeric|min:0',
            'ticket_types.*.pos.quantity' => 'nullable|integer|min:1',
        ], $this->freeWithCodeValidationRules());

        $validated = $request->validate($rules);

        // "Bilet gratuit cu cod promo" is ADMIN-ONLY (Filament). Rows carrying
        // free_with_code (e.g. a cached old organizer form) are pulled out of
        // ticket_types BEFORE any existing flow sees them — the legacy paths
        // would create them as plain, publicly visible 0-lei types — and are
        // dropped. Existing free types stay untouched (and are excluded from
        // the draft delete/recreate below).
        [$paidTicketRows, $strippedFreeRows] = $this->splitFreeWithCodeRows($validated['ticket_types'] ?? []);
        $freeTicketRows = [];
        if (!empty($strippedFreeRows)) {
            if (empty($paidTicketRows)) {
                // Only the free card was submitted → leave regular types alone.
                unset($validated['ticket_types']);
            } else {
                $validated['ticket_types'] = $paidTicketRows;
            }
        }

        // Invitations are not ticket types. The form sends back every type it
        // loaded, so the event's own "Invitatie" row is dropped here; if that
        // was the only row, regular types are left alone.
        if (!empty($validated['ticket_types'])) {
            $validated['ticket_types'] = $this->guardInvitationTicketRows($event, $validated['ticket_types']);
            if (empty($validated['ticket_types'])) {
                unset($validated['ticket_types']);
            }
        }

        // Modul de comision nu trece prin live-edit / aprobare: pe un eveniment publicat
        // sau cu vânzări rămâne cum e (îl schimbă doar un operator din admin).
        $requestedCommissionMode = $validated['commission_mode'] ?? null;
        unset($validated['commission_mode']);

        // Published/live events take the live-edit path: only safe fields, and
        // either applied directly (allow_live_edits) or parked as pending
        // changes for a marketplace admin to approve. Ticket-type restructuring
        // is never done on a live event — it would destroy sold tickets.
        if ($event->is_published) {
            // The free-with-code type is additive and hidden without the code:
            // it is upserted directly (create / update / disable — never
            // delete), independent of the pending-approval flow.
            if (!empty($freeTicketRows)) {
                try {
                    DB::transaction(fn () => $this->applyFreeWithCodeRows($event, $freeTicketRows));
                } catch (\Exception $e) {
                    return $this->error('Failed to update free tickets: ' . $e->getMessage(), 500);
                }
            }
            return $this->handleLiveEdit($event, $organizer, $validated);
        }

        try {
            DB::beginTransaction();

            // Remove ticket_types from validated data before updating event
            $ticketTypesData = $validated['ticket_types'] ?? null;
            unset($validated['ticket_types']);

            // Map API fields to Event model fields
            $updateData = [];
            if (isset($validated['name'])) {
                $updateData['title'] = ['ro' => $validated['name'], 'en' => $validated['name']];
            }
            if (array_key_exists('description', $validated)) {
                $desc = $validated['description'] ?? '';
                $updateData['description'] = ['ro' => $desc, 'en' => $desc];
            }
            if (array_key_exists('ticket_terms', $validated)) {
                $terms = $validated['ticket_terms'] ?? '';
                $updateData['ticket_terms'] = ['ro' => $terms, 'en' => $terms];
            }
            if (array_key_exists('thank_you_message', $validated)) {
                // Empty string / null clears the field so the thank-you page
                // renders without the message card. Non-empty gets sanitized
                // downstream by the Event model's setThankYouMessageAttribute
                // mutator via HTMLPurifier.
                $tym = $validated['thank_you_message'] ?? '';
                $updateData['thank_you_message'] = ($tym !== '' && $tym !== null)
                    ? ['ro' => $tym, 'en' => $tym]
                    : null;
            }
            if (array_key_exists('short_description', $validated)) {
                $short = $validated['short_description'] ?? '';
                $updateData['short_description'] = ['ro' => $short, 'en' => $short];
            }
            // Duration mode
            $durationMode = $validated['duration_mode'] ?? $event->duration_mode ?? 'single_day';
            if (isset($validated['duration_mode'])) {
                $updateData['duration_mode'] = $durationMode;
            }

            // Map dates based on duration mode
            if (isset($validated['starts_at']) || isset($validated['ends_at'])) {
                if ($durationMode === 'range') {
                    // Clear single_day fields
                    $updateData['event_date'] = null;
                    $updateData['start_time'] = null;
                    $updateData['end_time'] = null;
                    $updateData['door_time'] = null;

                    if (isset($validated['starts_at'])) {
                        $startsAt = Carbon::parse($validated['starts_at']);
                        $updateData['range_start_date'] = $startsAt->toDateString();
                        $updateData['range_start_time'] = $startsAt->format('H:i');
                    }
                    if (isset($validated['ends_at'])) {
                        $endsAt = Carbon::parse($validated['ends_at']);
                        $updateData['range_end_date'] = $endsAt->toDateString();
                        $updateData['range_end_time'] = $endsAt->format('H:i');
                    }
                } else {
                    // Clear range fields
                    $updateData['range_start_date'] = null;
                    $updateData['range_end_date'] = null;
                    $updateData['range_start_time'] = null;
                    $updateData['range_end_time'] = null;

                    if (isset($validated['starts_at'])) {
                        $startsAt = Carbon::parse($validated['starts_at']);
                        $updateData['event_date'] = $startsAt->toDateString();
                        $updateData['start_time'] = $startsAt->format('H:i');
                    }
                    if (isset($validated['ends_at'])) {
                        $endsAt = Carbon::parse($validated['ends_at']);
                        $updateData['end_time'] = $endsAt->format('H:i');
                    }
                }
            }
            if (isset($validated['doors_open_at'])) {
                $doorsAt = Carbon::parse($validated['doors_open_at']);
                $updateData['door_time'] = $doorsAt->format('H:i');
            }
            if (isset($validated['venue_id'])) {
                $updateData['venue_id'] = $validated['venue_id'];
                $updateData['suggested_venue_name'] = null; // Clear suggestion when venue is selected
            } elseif (isset($validated['venue_name'])) {
                $updateData['suggested_venue_name'] = $validated['venue_name'];
            }
            if (isset($validated['venue_address'])) {
                $updateData['address'] = $validated['venue_address'];
            }
            if (isset($validated['marketplace_event_category_id'])) {
                $updateData['marketplace_event_category_id'] = $validated['marketplace_event_category_id'];
            }
            if (isset($validated['website_url'])) {
                $updateData['website_url'] = $validated['website_url'];
            }
            if (isset($validated['event_website_url'])) {
                $updateData['event_website_url'] = $validated['event_website_url'];
            }
            if (isset($validated['facebook_url'])) {
                $updateData['facebook_url'] = $validated['facebook_url'];
            }
            if (isset($validated['video_url'])) {
                $updateData['video_url'] = $validated['video_url'];
            }
            if ($requestedCommissionMode !== null
                && $requestedCommissionMode !== $event->commission_mode
                && !$event->commissionModeLocked()) {
                $updateData['commission_mode'] = $requestedCommissionMode;
            }

            if (!empty($updateData)) {
                $event->update($updateData);
            }

            // Location from the library venue / typed city, and the
            // "Tip manifestare" guess while it's still empty — see store().
            if (isset($validated['venue_id']) || isset($validated['venue_city'])) {
                $this->syncEventLocation($event, $validated['venue_city'] ?? null);
            }
            if (!$event->fresh()->manifestation_type && ($guess = $event->fresh()->guessManifestationType())) {
                $event->update(['manifestation_type' => $guess]);
            }

            // Sync ticket types if provided (only for unpublished events - we block published above)
            if ($ticketTypesData !== null) {
                $this->syncDraftTicketTypes($event, $ticketTypesData, (int) ($validated['max_tickets_per_order'] ?? $event->max_tickets_per_order ?? 10));
            }

            // Free-with-code types: create / update (meta merged) / disable.
            $this->applyFreeWithCodeRows($event, $freeTicketRows);

            // Auto-fill eventTypes from the chosen category — keeps the Filament
            // admin's conditional Tipuri/Genuri chain consistent with what the
            // organizer selected.
            if (isset($validated['marketplace_event_category_id'])) {
                $category = \App\Models\MarketplaceEventCategory::find($validated['marketplace_event_category_id']);
                if ($category && !empty($category->event_type_ids)) {
                    $event->eventTypes()->sync($category->event_type_ids);
                }
            }

            // Sync genres if provided
            if (isset($validated['genre_ids'])) {
                $event->eventGenres()->sync($validated['genre_ids']);
            }

            // Sync artists if provided
            if (isset($validated['artist_ids'])) {
                $event->artists()->sync($validated['artist_ids']);
            }

            DB::commit();

            return $this->success([
                'event' => $this->formatEventDetailed($event->fresh()->load(['ticketTypes', 'eventGenres', 'artists', 'venue'])),
                'cerere_refresh' => $ticketTypesData !== null
                    ? app(\App\Services\Marketplace\OrganizerFiscalDocuments::class)->cerereRefreshNotice($event->fresh(), true)
                    : null,
            ], 'Event updated');

        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error('Failed to update event: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Tipurile de bilet ale unui eveniment nepublicat, sincronizate pe id:
     * - rând cu id existent → se actualizează doar câmpurile din formular, și doar dacă s-au schimbat
     *   (comisionul per bilet, datele de vânzare etc. setate de admin rămân);
     * - rând fără id (sau cu id străin) → tip nou;
     * - tip existent care nu mai e în formular → șters (organizatorul l-a scos).
     * Tipurile „gratuit cu cod” și invitația nu se ating niciodată.
     * Un formular vechi, fără id-uri, se comportă ca înainte (toate se recreează).
     */
    protected function syncDraftTicketTypes(Event $event, array $rows, int $defaultMaxPerOrder): void
    {
        // Gemenii POS se gestionează prin rândul originalului (cheia `pos`), iar
        // Test POS nu apare în formular. Niciunul nu se șterge doar pentru că lipsește
        // din payload — un formular vechi deschis în browser nu-i trimite.
        $posTwinIds = $this->posTwinTicketTypeIds($event);
        $protectedIds = array_merge(
            $this->freeWithCodeTicketTypeIds($event),
            $this->invitationTicketTypeIds($event),
            $this->testPosTicketTypeIds($event),
            $posTwinIds
        );
        $existing = $event->ticketTypes()
            ->when(!empty($protectedIds), fn ($q) => $q->whereNotIn('id', $protectedIds))
            ->get()
            ->keyBy('id');

        $keptIds = [];
        $toSave = [];
        foreach ($rows as $row) {
            $id = isset($row['id']) ? (int) $row['id'] : 0;
            // Rând cu id-ul unui tip protejat (formular vechi) → ignorat, nu recreat.
            if ($id && in_array($id, $protectedIds, true)) {
                continue;
            }
            $ticketType = ($id && $existing->has($id) && !in_array($id, $keptIds, true)) ? $existing->get($id) : null;
            $name = $row['name'];
            if (!empty($row['is_pos']) || ($ticketType && $ticketType->is_entry_ticket)) {
                $name = \App\Services\Marketplace\PosTwinTicketService::posName($name);
            }

            if ($ticketType) {
                $keptIds[] = $id;
                $ticketType->fill([
                    'name' => $name,
                    'description' => $row['description'] ?? null,
                    'price_max' => $row['price'],
                    'capacity' => $row['quantity'] ?? null,
                    'min_per_order' => $row['min_per_order'] ?? 1,
                    'max_per_order' => $row['max_per_order'] ?? $defaultMaxPerOrder,
                ]);
                $toSave[] = [$ticketType, $row];
                continue;
            }

            // Use virtual price_max / capacity (mass-assignable) so the
            // mutators populate price_cents / quota_total correctly.
            $toSave[] = [new TicketType([
                'event_id' => $event->id,
                'name' => $name,
                'description' => $row['description'] ?? null,
                'currency' => 'RON',
                'price_max' => $row['price'],
                'capacity' => $row['quantity'] ?? null,
                'min_per_order' => $row['min_per_order'] ?? 1,
                'max_per_order' => $row['max_per_order'] ?? $defaultMaxPerOrder,
                'quota_sold' => 0,
                'status' => 'active',
            ]), $row];
        }

        // Întâi ștergerile, apoi salvările. Geamănul POS al unui bilet scos pleacă odată cu el.
        $removedIds = $existing->keys()->diff($keptIds)->all();
        if (!empty($removedIds)) {
            foreach ($event->ticketTypes()->whereIn('id', $posTwinIds)->get() as $twin) {
                if (in_array((int) ($twin->meta['pos_source_ticket_type_id'] ?? 0), array_map('intval', $removedIds), true)) {
                    $this->removeOrStopPosTwin($twin);
                }
            }
            $event->ticketTypes()->whereIn('id', $removedIds)->delete();
        }
        foreach ($toSave as [$ticketType, $row]) {
            if (!$ticketType->exists || $ticketType->isDirty()) {
                $ticketType->save();
            }
            $this->applyPosRow($ticketType, $row);
        }
    }

    /**
     * Cheia `pos` a unui rând de bilet: creează / actualizează / oprește geamănul POS.
     * Fără cheia `pos` (formular vechi) geamănul rămâne neatins. Numele, descrierea
     * și restul vin de la original; organizatorul alege doar numele (după „POS ”),
     * prețul și stocul.
     */
    protected function applyPosRow(TicketType $source, array $row): void
    {
        if (!isset($row['pos']) || !is_array($row['pos']) || $source->is_entry_ticket) {
            return;
        }
        $pos = $row['pos'];
        $twin = \App\Services\Marketplace\PosTwinTicketService::findTwin($source);
        $enabled = !empty($pos['enabled']);
        $quantityGiven = array_key_exists('quantity', $pos);

        if (!$enabled) {
            if ($twin) {
                $this->removeOrStopPosTwin($twin);
            }
            return;
        }

        if (!$twin) {
            \App\Services\Marketplace\PosTwinTicketService::createTwin(
                $source,
                $pos['name'] ?? null,
                $pos['price'] ?? null,
                $pos['quantity'] ?? null,
                $quantityGiven
            );
            return;
        }

        $twin->fill([
            'name' => \App\Services\Marketplace\PosTwinTicketService::posName(filled($pos['name'] ?? null) ? $pos['name'] : \App\Services\Marketplace\PosTwinTicketService::plainName($source)),
            'description' => $source->description,
            'price_max' => $pos['price'] ?? ((int) $twin->price_cents) / 100,
            'is_active' => true,
        ]);
        if ($quantityGiven) {
            $twin->capacity = $pos['quantity'];
        }
        if ($twin->isDirty()) {
            $twin->save();
        }
    }

    /** Pe ciornă geamănul fără vânzări se șterge; cu vânzări doar se oprește. */
    protected function removeOrStopPosTwin(TicketType $twin): void
    {
        if (\App\Services\Marketplace\PosTwinTicketService::soldCount($twin) === 0
            && !\DB::table('order_items')->where('ticket_type_id', $twin->id)->exists()) {
            $twin->delete();
            return;
        }
        if ($twin->status !== 'hidden') {
            $twin->update(['is_active' => false]);
        }
    }

    protected function posTwinTicketTypeIds(Event $event): array
    {
        return TicketType::where('event_id', $event->id)
            ->whereNotNull('meta->pos_source_ticket_type_id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    protected function testPosTicketTypeIds(Event $event): array
    {
        return TicketType::where('event_id', $event->id)
            ->get(['id', 'name', 'meta'])
            ->filter(fn (TicketType $tt) => $tt->isTestPos())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Live (published) event edit — SAFE fields only (no ticket-type
     * restructuring, which would destroy sold tickets). Organizers with
     * allow_live_edits publish immediately; everyone else parks the changes as
     * pending for a marketplace admin to approve — the live event stays
     * untouched (published with its current data) meanwhile.
     */
    protected function handleLiveEdit(Event $event, \App\Models\MarketplaceOrganizer $organizer, array $validated): JsonResponse
    {
        $svc = app(\App\Services\Marketplace\EventLiveEditService::class);

        if (!$organizer->allow_live_edits) {
            $svc->storePending($event, $validated);
            return $this->success([
                'event' => $this->formatEventDetailed($event->fresh()->load(['ticketTypes', 'eventGenres', 'artists', 'venue'])),
            ], 'Modificările au fost trimise spre aprobare');
        }

        try {
            $svc->applyFields($event, $validated);
        } catch (\Exception $e) {
            return $this->error('Failed to update event: ' . $e->getMessage(), 500);
        }

        return $this->success([
            'event' => $this->formatEventDetailed($event->fresh()->load(['ticketTypes', 'eventGenres', 'artists', 'venue'])),
            'cerere_refresh' => !empty($validated['ticket_types'])
                ? app(\App\Services\Marketplace\OrganizerFiscalDocuments::class)->cerereRefreshNotice($event->fresh(), true)
                : null,
        ], 'Modificările au fost publicate');
    }

    /**
     * Submit event for review (publish event)
     */
    public function submit(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        // Contract gate: an organizer can set events up but cannot publish until
        // they have electronically signed their onboarding contract. Grandfathered
        // organizers (onboarded before e-signing shipped) are exempt.
        if ($organizer->isContractSignatureRequired() && !$organizer->hasSignedContract()) {
            return $this->error('Trebuie să semnezi contractul înainte de a putea publica evenimente.', 403);
        }

        if ($event->is_published) {
            return $this->error('Evenimentul este deja publicat', 400);
        }

        // After a rejection, the organizer can edit and resubmit. Only block
        // re-submit when there's a pending review without a prior rejection.
        if ($event->submitted_at && !$event->rejected_at) {
            return $this->error('Evenimentul a fost deja trimis spre aprobare', 400);
        }

        // Validate event has required data
        if (!$event->ticketTypes()->exists()) {
            return $this->error('Event must have at least one ticket type', 400);
        }

        $event->update([
            'submitted_at' => now(),
            'rejected_at' => null,
            'rejection_reason' => null,
        ]);

        return $this->success([
            'event' => $this->formatEventDetailed($event->fresh()->load(['ticketTypes', 'venue'])),
        ], 'Evenimentul a fost trimis spre aprobare');
    }

    /**
     * Cancel an event. Does NOT issue any refunds — refunds are a manual
     * admin action via the per-order Rambursare flow (which actually calls
     * NETOPIA / Stripe). This endpoint only:
     *   - flips the event to is_cancelled
     *   - cancels pending (unpaid) orders to release ticket inventory
     *   - leaves all paid/confirmed/completed orders untouched so admins
     *     can review and refund (or not) one by one
     */
    public function cancel(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        if ($event->is_cancelled) {
            return $this->error('Event is already cancelled', 400);
        }

        $reason = $validated['reason'] ?? 'Event cancelled by organizer';

        try {
            DB::beginTransaction();

            // Cancel pending (unpaid) orders to free up ticket inventory.
            // No refund needed — no money has changed hands for these.
            $pendingOrders = $event->orders()->where('status', 'pending')->get();
            foreach ($pendingOrders as $order) {
                $order->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                ]);
                $order->tickets()->update(['status' => 'cancelled']);
                // Stock and seats are released by the Order saved observer
                // (releaseSeatsAndRestoreStock, idempotent). Raising quota_total
                // here as well used to inflate the event's capacity.
            }

            // Count paid orders that admin will need to review for refunds.
            $paidOrdersCount = $event->orders()
                ->whereIn('status', ['paid', 'confirmed', 'completed'])
                ->count();

            // Mark the event as cancelled.
            $event->update([
                'is_cancelled' => true,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            // Update organizer stats
            $organizer->updateStats();

            DB::commit();

            $this->sendStatusAlert($request, $event, $organizer, SendEventStatusAlertJob::ACTION_CANCELLED, $pendingOrders->count());

            $message = 'Eveniment anulat. ' . $pendingOrders->count() . ' comenzi neplătite au fost anulate.';
            if ($paidOrdersCount > 0) {
                $message .= ' ' . $paidOrdersCount . ' comenzi plătite necesită decizie manuală de rambursare din panoul de administrare.';
            }

            return $this->success([
                'event_id' => $event->id,
                'orders_cancelled' => $pendingOrders->count(),
                'paid_orders_pending_review' => $paidOrdersCount,
            ], $message);

        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error('Failed to cancel event: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Update event status (sold out, door sales, postponed)
     */
    public function updateStatus(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $validated = $request->validate([
            'is_sold_out' => 'sometimes|boolean',
            'door_sales_only' => 'sometimes|boolean',
            'is_postponed' => 'sometimes|boolean',
            'postponed_date' => 'nullable|date',
            'postponed_start_time' => 'nullable|string|max:10',
            'postponed_door_time' => 'nullable|string|max:10',
            'postponed_end_time' => 'nullable|string|max:10',
            'postponed_reason' => 'nullable|string|max:1000',
        ]);

        try {
            $updateData = [];

            if (array_key_exists('is_sold_out', $validated)) {
                $updateData['is_sold_out'] = $validated['is_sold_out'];
            }

            if (array_key_exists('door_sales_only', $validated)) {
                $updateData['door_sales_only'] = $validated['door_sales_only'];
            }

            if (array_key_exists('is_postponed', $validated)) {
                $updateData['is_postponed'] = $validated['is_postponed'];
                if ($validated['is_postponed']) {
                    // Set postponed data
                    $updateData['postponed_date'] = $validated['postponed_date'] ?? null;
                    $updateData['postponed_start_time'] = $validated['postponed_start_time'] ?? null;
                    $updateData['postponed_door_time'] = $validated['postponed_door_time'] ?? null;
                    $updateData['postponed_end_time'] = $validated['postponed_end_time'] ?? null;
                    $updateData['postponed_reason'] = $validated['postponed_reason'] ?? null;
                } else {
                    // Clear postponed data
                    $updateData['postponed_date'] = null;
                    $updateData['postponed_start_time'] = null;
                    $updateData['postponed_door_time'] = null;
                    $updateData['postponed_end_time'] = null;
                    $updateData['postponed_reason'] = null;
                }
            }

            if (!empty($updateData)) {
                $event->update($updateData);

                if ($event->is_postponed && $event->wasChanged('is_postponed')) {
                    $this->sendStatusAlert($request, $event, $organizer, SendEventStatusAlertJob::ACTION_POSTPONED);
                }
            }

            return $this->success([
                'event' => $this->formatEventDetailed($event->fresh()->load(['ticketTypes', 'eventGenres', 'artists', 'venue'])),
            ], 'Event status updated');

        } catch (\Exception $e) {
            return $this->error('Failed to update event status: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Queue the marketplace alert for a cancelled or postponed event. The
     * organizer's action is already saved, so a queue failure must not fail it.
     */
    protected function sendStatusAlert(Request $request, Event $event, MarketplaceOrganizer $organizer, string $action, int $cancelledPendingOrders = 0): void
    {
        try {
            $member = $this->currentTeamMember($request);

            SendEventStatusAlertJob::dispatch($event->id, $action, [
                'organizer' => $organizer->company_name ?: $organizer->name,
                'organizer_email' => $organizer->email,
                'organizer_phone' => $organizer->phone,
                'member_name' => $member?->name,
                'member_email' => $member?->email,
            ], now()->toIso8601String(), $cancelledPendingOrders);
        } catch (\Throwable $e) {
            Log::warning('Failed to queue event status alert', [
                'event_id' => $event->id,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Mark a SINGLE ticket type as sold out — organizer-triggered and
     * IRREVERSIBLE. Behaves exactly like the admin panel's per-ticket-type
     * "Sold Out" toggle: it sets ticket_types.is_sold_out = true, which the
     * storefront (event page) and checkout both enforce, so the type can no
     * longer be bought on any channel. There is intentionally NO un-set path
     * from the organizer side — once declared sold out, a ticket type cannot be
     * put back on sale here (only an AmBilet operator could, from core admin).
     */
    public function markTicketTypeSoldOut(Request $request, int $eventId, int $ticketTypeId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $ticketType = $event->ticketTypes()->where('id', $ticketTypeId)->first();
        if (!$ticketType) {
            return $this->error('Ticket type not found', 404);
        }

        if (!$ticketType->is_sold_out) {
            $ticketType->update(['is_sold_out' => true]);

            Log::channel('marketplace')->info('Organizer declared ticket type sold out', [
                'organizer_id' => $organizer->id,
                'event_id' => $event->id,
                'ticket_type_id' => $ticketType->id,
            ]);
        }

        return $this->success([
            'ticket_type_id' => $ticketType->id,
            'is_sold_out' => true,
        ], 'Tipul de bilet a fost declarat sold-out.');
    }

    /**
     * Varianta POS a unui tip de bilet, salvată imediat (și pe evenimente publicate:
     * biletul POS nu apare pe site, deci nu trece prin aprobare). {ticketType} poate
     * fi originalul sau chiar biletul POS. enabled=false: pe ciornă se șterge (dacă
     * nu are vânzări), pe eveniment publicat doar se oprește.
     */
    public function updatePosTicket(Request $request, int $eventId, int $ticketTypeId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();
        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $ticketType = $event->ticketTypes()->where('id', $ticketTypeId)->first();
        if (!$ticketType) {
            return $this->error('Ticket type not found', 404);
        }
        $meta = is_array($ticketType->meta) ? $ticketType->meta : [];
        if ($ticketType->isTestPos() || !empty($meta['is_invitation']) || $ticketType->isFreeWithCode()) {
            return $this->error('Acest tip de bilet nu poate avea variantă POS.', 422);
        }

        $validated = $request->validate([
            'enabled' => 'required|boolean',
            'name' => 'nullable|string|max:250',
            'price' => 'nullable|numeric|min:0|required_if:enabled,true',
            'quantity' => 'nullable|integer|min:1',
        ], [
            'price.required_if' => 'Completează prețul la intrare.',
            'price.min' => 'Prețul nu poate fi negativ.',
            'quantity.min' => 'Stocul trebuie să fie cel puțin 1 (sau gol, pentru nelimitat).',
        ]);

        $svc = \App\Services\Marketplace\PosTwinTicketService::class;
        if ($ticketType->is_entry_ticket) {
            $posTicket = $ticketType;
            $sourceId = (int) ($meta['pos_source_ticket_type_id'] ?? 0);
            $source = $sourceId ? $event->ticketTypes()->where('id', $sourceId)->first() : null;
        } else {
            $source = $ticketType;
            $posTicket = $svc::findTwin($ticketType);
        }

        $quantityGiven = $request->exists('quantity');
        $quantity = $validated['quantity'] ?? null;

        try {
            if (!$validated['enabled']) {
                if ($posTicket) {
                    if ($event->is_published) {
                        $posTicket->update(['is_active' => false]);
                    } else {
                        $this->removeOrStopPosTwin($posTicket);
                    }
                }
                $action = 'stopped';
            } elseif (!$posTicket) {
                $posTicket = $svc::createTwin($source, $validated['name'] ?? null, $validated['price'], $quantity, $quantityGiven);
                $action = 'created';
            } else {
                $sold = $svc::soldCount($posTicket);
                if ($quantityGiven && $quantity !== null && $quantity < $sold) {
                    return $this->error("Stocul nu poate fi mai mic decât biletele deja vândute ({$sold}).", 422, [
                        'quantity' => ["Minim {$sold} (bilete deja vândute)."],
                    ]);
                }
                $baseName = filled($validated['name'] ?? null)
                    ? $validated['name']
                    : ($source ? $svc::plainName($source) : $svc::stripPrefix($svc::plainName($posTicket)));
                $posTicket->fill([
                    'name' => $svc::posName($baseName),
                    'price_max' => $validated['price'],
                    'is_active' => true,
                ]);
                if ($quantityGiven) {
                    $posTicket->capacity = $quantity;
                }
                if ($posTicket->isDirty()) {
                    $posTicket->save();
                }
                $action = 'updated';
            }
        } catch (\Exception $e) {
            return $this->error('Nu am putut salva biletul POS: ' . $e->getMessage(), 500);
        }

        Log::channel('marketplace')->info('Organizer POS ticket ' . $action, [
            'organizer_id' => $organizer->id,
            'event_id' => $event->id,
            'ticket_type_id' => $posTicket?->id,
            'source_ticket_type_id' => $source?->id,
            'name' => $posTicket?->exists ? $svc::plainName($posTicket) : null,
            'price' => $validated['price'] ?? null,
            'quantity' => $quantityGiven ? $quantity : 'unchanged',
        ]);

        $posTicket = $posTicket?->exists ? $posTicket->fresh() : null;

        return $this->success([
            'pos' => $posTicket ? $this->formatPosTicket($posTicket) : null,
            'cerere_refresh' => app(\App\Services\Marketplace\OrganizerFiscalDocuments::class)->cerereRefreshNotice($event->fresh()),
        ], match ($action) {
            'created' => 'Biletul POS a fost creat.',
            'stopped' => $event->is_published ? 'Vânzarea la intrare a fost oprită.' : 'Biletul POS a fost scos.',
            default => 'Biletul POS a fost salvat.',
        });
    }

    protected function formatPosTicket(TicketType $tt): array
    {
        $svc = \App\Services\Marketplace\PosTwinTicketService::class;
        $quota = $tt->quota_total;

        return [
            'id' => $tt->id,
            'name' => $svc::plainName($tt),
            'name_suffix' => $svc::stripPrefix($svc::plainName($tt)),
            'price' => ((int) $tt->price_cents) / 100,
            'quantity' => ($quota === null || (int) $quota < 0) ? null : (int) $quota,
            'quantity_sold' => $svc::soldCount($tt),
            'is_active' => $tt->status === 'active',
            'source_id' => (int) (($tt->meta ?? [])['pos_source_ticket_type_id'] ?? 0) ?: null,
        ];
    }

    /**
     * Upload images for an event (poster and/or cover)
     */
    public function uploadImages(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $request->validate([
            'poster' => 'nullable|image|mimes:jpeg,png,webp|max:10240',
            'cover_image' => 'nullable|image|mimes:jpeg,png,webp|max:10240',
        ]);

        // Macheta orizontală pe raportul coverului de eveniment Facebook (doar marketplace-urile din config).
        if ($request->hasFile('cover_image')
            && in_array((int) $organizer->marketplace_client_id, config('marketplace_media.facebook_cover_marketplaces', []), true)) {
            $coverError = $this->facebookCoverRatioError($request->file('cover_image'));
            if ($coverError !== null) {
                return $this->error($coverError, 422);
            }
        }

        $updateData = [];

        if ($request->hasFile('poster')) {
            $posterPath = $request->file('poster')->store('events/posters', 'public');
            $updateData['poster_url'] = $posterPath;
            $updateData['poster_original_filename'] = $request->file('poster')->getClientOriginalName();
        }

        if ($request->hasFile('cover_image')) {
            $heroPath = $request->file('cover_image')->store('events/hero', 'public');
            $updateData['hero_image_url'] = $heroPath;
            $updateData['hero_image_original_filename'] = $request->file('cover_image')->getClientOriginalName();
        }

        if (empty($updateData)) {
            return $this->error('No images provided', 400);
        }

        // Live event, organizer without allow_live_edits: the images go to
        // approval with the rest of the edits, like every other field.
        if ($event->is_published && !$organizer->allow_live_edits) {
            app(\App\Services\Marketplace\EventLiveEditService::class)->storePendingImages($event, $updateData);

            return $this->success([
                'event' => $this->formatEventDetailed($event->fresh()->load(['ticketTypes', 'venue'])),
                'images_pending' => true,
            ], 'Imaginile au fost trimise spre aprobare');
        }

        $event->update($updateData);

        return $this->success([
            'event' => $this->formatEventDetailed($event->fresh()->load(['ticketTypes', 'venue'])),
        ], 'Images uploaded successfully');
    }

    /**
     * Null dacă imaginea respectă raportul coverului Facebook, altfel mesajul pentru organizator.
     */
    protected function facebookCoverRatioError(\Illuminate\Http\UploadedFile $file): ?string
    {
        $spec = config('marketplace_media.facebook_cover');
        $size = @getimagesize($file->getRealPath());
        $width = (int) ($size[0] ?? 0);
        $height = (int) ($size[1] ?? 0);
        $target = $spec['width'] . '×' . $spec['height'] . ' px (raport 1,91:1, cover de eveniment Facebook)';

        if ($width <= 0 || $height <= 0) {
            return 'Nu am putut citi dimensiunile machetei orizontale. Încarcă o imagine JPG, PNG sau WebP de ' . $target . '.';
        }
        if ($width < $spec['min_width'] || $height < $spec['min_height']) {
            return "Macheta orizontală are {$width}×{$height} px, prea mică. Minim {$spec['min_width']}×{$spec['min_height']} px; recomandat {$target}.";
        }

        $ratio = $spec['width'] / $spec['height'];
        if (abs(($width / $height) - $ratio) / $ratio > $spec['ratio_tolerance']) {
            return "Macheta orizontală are {$width}×{$height} px, alt raport decât cel cerut. Folosește {$target}.";
        }

        return null;
    }

    /**
     * Delete an event (only unpublished events without orders)
     */
    public function destroy(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        // Only allow deletion of unpublished events
        if ($event->is_published) {
            return $this->error('Only unpublished events can be deleted', 400);
        }

        // Check for any orders
        if ($event->orders()->exists()) {
            return $this->error('Cannot delete event with existing orders', 400);
        }

        try {
            DB::beginTransaction();

            // Delete ticket types
            $event->ticketTypes()->delete();

            // Delete the event
            $event->delete();

            // Update organizer stats
            $organizer->updateStats();

            DB::commit();

            return $this->success(null, 'Event deleted successfully');

        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error('Failed to delete event: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Get event participants (ticket holders)
     */
    public function participants(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        // Count tickets from paid/confirmed/completed orders (confirmed = POS cash)
        $validOrderStatuses = ['paid', 'confirmed', 'completed'];

        // Scope tickets via tickets.event_id — NOT order.event_id. Mixed-cart
        // orders contain items from multiple events but the order has only a
        // single event_id field, so the order's event_id can't be trusted to
        // attribute tickets correctly. Each ticket carries its own event_id
        // (set at creation) which is the source of truth. Event ownership for
        // this organizer was already verified above; the order's organizer/
        // marketplace fields are intentionally not re-checked here so a
        // mixed-cart order placed against a different "primary" event still
        // surfaces the items that actually belong to *this* event.
        $eventScope = function ($q) use ($event, $validOrderStatuses) {
            $q->where(function ($paid) use ($event, $validOrderStatuses) {
                $paid->where('event_id', $event->id)
                    ->whereHas('order', fn ($oq) => $oq->whereIn('status', $validOrderStatuses));
            })
            ->orWhere(function ($inv) use ($event) {
                // Invitations: no order. tickets.event_id is set at issue
                // time; ticketType.event_id is the secondary fallback for
                // any older invite rows that pre-date the event_id stamp.
                $inv->whereNull('order_id')
                    ->where(function ($ev) use ($event) {
                        $ev->where('event_id', $event->id)
                            ->orWhereHas('ticketType', fn ($ttq) => $ttq->where('event_id', $event->id));
                    });
            });
        };

        $query = \App\Models\Ticket::where($eventScope)
            ->with(['order.marketplaceCustomer', 'ticketType']);

        // Filters
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('checked_in')) {
            if ($request->checked_in === 'true' || $request->checked_in === '1') {
                $query->whereNotNull('checked_in_at');
            } else {
                $query->whereNull('checked_in_at');
            }
        }

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            // Comenzile care se potrivesc le cautam doar printre comenzile
            // biletelor acestui eveniment (cateva sute), nu cu EXISTS pe
            // fiecare bilet — de aici venea incetineala cautarii.
            $matchingOrderIds = Order::query()
                ->whereIn('id', \App\Models\Ticket::query()
                    ->where('event_id', $event->id)
                    ->whereNotNull('order_id')
                    ->select('order_id'))
                ->where(function ($oq) use ($like) {
                    $oq->where('customer_email', 'ilike', $like)
                        ->orWhere('customer_name', 'ilike', $like)
                        ->orWhere('customer_phone', 'ilike', $like)
                        ->orWhere('order_number', 'ilike', $like)
                        ->orWhereHas('marketplaceCustomer', function ($cq) use ($like) {
                            $cq->where('email', 'ilike', $like)
                                ->orWhere('first_name', 'ilike', $like)
                                ->orWhere('last_name', 'ilike', $like);
                        });
                })
                ->pluck('id')
                ->all();

            $query->where(function ($q) use ($like, $matchingOrderIds) {
                $q->where('barcode', 'ilike', $like)
                    ->orWhere('code', 'ilike', $like)
                    ->orWhere('attendee_name', 'ilike', $like);
                if ($matchingOrderIds) {
                    $q->orWhereIn('order_id', $matchingOrderIds);
                }
            });
        }

        if ($request->has('ticket_type_id')) {
            $query->where('ticket_type_id', $request->ticket_type_id);
        }

        // Doar invitatiile (Lista Invitati din aplicatie). Aceleasi reguli ca
        // aplicatia: fara comanda, meta.is_invitation pe bilet sau comanda,
        // sursa invitation/comp sau tip de bilet cu „invit” in nume.
        // Optional: fara parametru, lista e ca inainte.
        if ($request->boolean('invitations')) {
            $query->where(function ($q) {
                $q->whereNull('order_id')
                    ->orWhereRaw("(tickets.meta->>'is_invitation') IN ('true', '1')")
                    ->orWhereHas('order', function ($oq) {
                        $oq->whereIn('source', ['invitation', 'comp'])
                            ->orWhereRaw("(orders.meta->>'is_invitation') IN ('true', '1')");
                    })
                    ->orWhereHas('ticketType', fn ($tq) => $tq->where('name', 'ilike', '%invit%'));
            });
        }

        // Sync incremental pentru tixello-sfana offline mode: cand param `updated_since`
        // e prezent (ISO datetime), returnam DOAR biletele modificate dupa acel timestamp
        // (created_at NEW sau updated_at pt scanuri/status changes). Non-breaking —
        // apelurile fara acest param se comporta identic cu inainte.
        if ($request->filled('updated_since')) {
            try {
                $since = \Carbon\Carbon::parse($request->input('updated_since'));
                $query->where(function ($q) use ($since) {
                    $q->where('updated_at', '>=', $since)
                      ->orWhere('created_at', '>=', $since);
                });
            } catch (\Throwable $e) {
                // Timestamp invalid → ignoram silent, comportament fallback = full list
            }
        }

        $query->orderBy('created_at', 'desc');

        $perPage = min((int) $request->input('per_page', 50), 200);
        $tickets = $query->paginate($perPage);

        // Listele din aplicatie (invitati, bilete) cer pagina dupa pagina si nu
        // folosesc statisticile, care se recalculau la fiecare pagina (secunde
        // intregi la evenimente mari). Le sar cu without_stats=1; fara
        // parametru raspunsul e ca inainte.
        $withStats = !$request->boolean('without_stats');

        if ($withStats) {
            // Get stats — count only valid/used tickets (excludes cancelled/refunded);
            // include invitations (no order) alongside regular tickets. Same
            // tickets.event_id-based scoping as the listing query.
            $statsBase = function () use ($eventScope) {
                // Test POS nu intra in statistici
                return \App\Support\TestPos::excludeTickets(\App\Models\Ticket::where($eventScope), 'tickets.ticket_type_id');
            };

            $totalTickets = $statsBase()->whereIn('status', ['valid', 'used'])->count();
            $checkedInCount = $statsBase()->whereNotNull('checked_in_at')->count();

            // Online vs. la ușă split + per-source ticket-type breakdown.
            // Consumed by the mobile Tixello + PWA scanapp dashboards to
            // render the "Online vs. la ușă" stacked bar with click-to-
            // expand ticket-type detail underneath. Source semantics:
            //   'pos_app'  → sold at the door (mobile POS)
            //   'pos_test' → smoke-test tickets, excluded from every count
            //   anything else → online (site checkout, retail, etc.)
            // All aggregates share the same $eventScope + valid/used filter
            // as $totalTickets so the numbers reconcile exactly with the
            // top-line "Vândute" figure the dashboard already surfaces.
            // The two queries below add a LEFT JOIN to orders — the shared
            // $eventScope closure references event_id / order_id without a
            // table qualifier, which becomes ambiguous under the JOIN
            // ("column reference event_id is ambiguous"). A JOIN-safe copy
            // of the scope uses tickets.-prefixed columns instead.
            $joinSafeScope = function ($q) use ($event) {
                $q->where(function ($paid) use ($event) {
                    $paid->where('tickets.event_id', $event->id)
                        ->whereHas('order', fn ($oq) => $oq->whereIn('status', ['paid', 'confirmed', 'completed']));
                })
                ->orWhere(function ($inv) use ($event) {
                    $inv->whereNull('tickets.order_id')
                        ->where(function ($ev) use ($event) {
                            $ev->where('tickets.event_id', $event->id)
                                ->orWhereHas('ticketType', fn ($ttq) => $ttq->where('event_id', $event->id));
                        });
                });
            };

            $bySource = \App\Models\Ticket::where($joinSafeScope)
                ->whereIn('tickets.status', ['valid', 'used'])
                ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
                ->leftJoin('orders', 'orders.id', '=', 'tickets.order_id')
                ->where(function ($q) {
                    $q->whereNull('orders.source')
                        ->orWhere('orders.source', '!=', 'pos_test');
                })
                ->selectRaw("
                    CASE
                        WHEN orders.source IN ('pos_app','venue_owner_pos','pos') THEN 'door'
                        ELSE 'online'
                    END AS bucket,
                    COUNT(*) AS c
                ")
                ->groupBy('bucket')
                ->pluck('c', 'bucket');

            $onlineCount = (int) ($bySource['online'] ?? 0);
            $doorCount = (int) ($bySource['door'] ?? 0);

            // Effective capacity for the Capacitate progress card. Prefer the
            // event's own capacity column; when the organizer left it null
            // (very common on Ambilet — most old events only carry per-
            // ticket-type quotas) fall back to Σ(ticket_types.quota_total),
            // treating -1 as "unlimited" and excluding those rows from the
            // sum. Zero means "no capacity known" and the frontend hides
            // the card.
            //
            // NB: ticket_types.capacity is a Model accessor that maps to
            // the real `quota_total` column, so the query must target
            // `quota_total` directly — otherwise Postgres blows up with
            // 'column "capacity" does not exist'.
            $effectiveCapacity = (int) ($event->capacity ?? 0);
            if ($effectiveCapacity <= 0) {
                $effectiveCapacity = (int) \App\Models\TicketType::query()
                    ->where('event_id', $event->id)
                    ->where('quota_total', '>', 0)
                    ->where(function ($q) {
                        $q->whereRaw("(meta->>'is_test')::boolean IS DISTINCT FROM true");
                    })
                    ->whereRaw(\App\Support\TestPos::notTypeSql('ticket_types'))
                    ->where(function ($q) {
                        $q->whereRaw("(meta->>'is_invitation')::boolean IS DISTINCT FROM true")
                            ->orWhereNull('meta');
                    })
                    ->sum('quota_total');
            }

            // Per-source × per-ticket-type breakdown. Same base scope, joins
            // tickets → ticket_types for name/color rendering. Zero-priced
            // rows (invitations) still show up so the ticket picker on the
            // dashboard is a true reflection of what got scanned.
            $bySourceAndType = \App\Models\Ticket::where($joinSafeScope)
                ->whereIn('tickets.status', ['valid', 'used'])
                ->leftJoin('orders', 'orders.id', '=', 'tickets.order_id')
                ->join('ticket_types', 'ticket_types.id', '=', 'tickets.ticket_type_id')
                ->whereRaw(\App\Support\TestPos::notTypeSql('ticket_types'))
                ->where(function ($q) {
                    $q->whereNull('orders.source')
                        ->orWhere('orders.source', '!=', 'pos_test');
                })
                ->selectRaw("
                    CASE WHEN orders.source IN ('pos_app','venue_owner_pos','pos') THEN 'door' ELSE 'online' END AS bucket,
                    ticket_types.id AS ticket_type_id,
                    ticket_types.name AS name,
                    ticket_types.color AS color,
                    COUNT(*) AS sold_count,
                    COALESCE(SUM(tickets.price), 0) AS revenue
                ")
                ->groupBy('bucket', 'ticket_types.id', 'ticket_types.name', 'ticket_types.color')
                ->orderByDesc('sold_count')
                ->get();

            $byOnline = [];
            $byDoor = [];
            foreach ($bySourceAndType as $row) {
                $entry = [
                    'ticket_type_id' => (int) $row->ticket_type_id,
                    'name' => (string) $row->name,
                    'color' => $row->color ?? null,
                    'sold_count' => (int) $row->sold_count,
                    // pretul fixat pe fiecare bilet (ca in raportul exportat), nu pretul de lista
                    'revenue' => round((float) $row->revenue, 2),
                ];
                if ($row->bucket === 'door') {
                    $byDoor[] = $entry;
                } else {
                    $byOnline[] = $entry;
                }
            }

            // Hourly check-in distribution for the Reports screen. `checked_in_at`
            // is stored in UTC but organizers think in local time — convert to
            // Europe/Bucharest so a 19:30 concert peak lands at hour 19, not 17.
            // Only tickets that were actually scanned contribute (checked_in_at
            // IS NOT NULL); source-based exclusions match the totals above so
            // the sum of hourly buckets ≈ checked-in count.
            $hourlyDistribution = [];
            $peakHourLabel = null;
            try {
                $driver = \DB::getDriverName();
                $hourExpr = match ($driver) {
                    'pgsql' => "EXTRACT(HOUR FROM (tickets.checked_in_at AT TIME ZONE 'UTC' AT TIME ZONE 'Europe/Bucharest'))::int",
                    'mysql', 'mariadb' => "HOUR(CONVERT_TZ(tickets.checked_in_at, '+00:00', '+03:00'))",
                    default => "CAST(strftime('%H', tickets.checked_in_at) AS INTEGER)",
                };

                $hourlyRows = \App\Models\Ticket::where($joinSafeScope)
                    ->whereIn('tickets.status', ['valid', 'used'])
                    ->whereNotNull('tickets.checked_in_at')
                    ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
                    ->leftJoin('orders', 'orders.id', '=', 'tickets.order_id')
                    ->where(function ($q) {
                        $q->whereNull('orders.source')
                            ->orWhere('orders.source', '!=', 'pos_test');
                    })
                    ->selectRaw("{$hourExpr} AS h, COUNT(*) AS c")
                    ->groupBy('h')
                    ->orderBy('h')
                    ->get();

                $peakHour = null;
                $peakCount = 0;
                foreach ($hourlyRows as $row) {
                    $h = (int) $row->h;
                    $c = (int) $row->c;
                    $hourlyDistribution[] = [
                        'hour' => str_pad((string) $h, 2, '0', STR_PAD_LEFT) . ':00',
                        'value' => $c,
                    ];
                    if ($c > $peakCount) {
                        $peakCount = $c;
                        $peakHour = $h;
                    }
                }
                if ($peakHour !== null) {
                    $peakHourLabel = str_pad((string) $peakHour, 2, '0', STR_PAD_LEFT) . ':00';
                }
            } catch (\Throwable $e) {
                // Timezone conversion can fail on older DB servers — degrade
                // gracefully to an empty distribution rather than 500ing the
                // whole participants endpoint.
                $hourlyDistribution = [];
                $peakHourLabel = null;
            }
        }

        $event->loadMissing('marketplaceClient');

        return $this->paginated($tickets, function ($ticket) use ($event) {
            $ticketType = $ticket->ticketType;
            $ticketMeta = is_array($ticket->meta) ? $ticket->meta : [];
            $attendeePhone = $ticketMeta['attendee_phone'] ?? $ticketMeta['beneficiary_phone'] ?? null;
            $isInvitation = !empty($ticketMeta['is_invitation']);

            // Customer / order context — invitations have no order; pull beneficiary
            // info from meta instead.
            $customerName = null;
            $customerEmail = null;
            $customerPhone = null;
            $orderNumber = null;
            $orderSource = null;

            if ($ticket->order) {
                $customer = $ticket->order->marketplaceCustomer;
                $customerName = $customer
                    ? trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? ''))
                    : $ticket->order->customer_name;
                $customerEmail = $customer?->email ?? $ticket->order->customer_email;
                $customerPhone = $customer?->phone ?? $ticket->order->customer_phone;
                $orderNumber = $ticket->order->order_number;
                $orderSource = $ticket->order->source;
                if (!$isInvitation) {
                    $isInvitation = !empty($ticket->order->meta['is_invitation']);
                }
            } else {
                $beneficiary = $ticketMeta['beneficiary'] ?? [];
                $customerName = $beneficiary['name'] ?? $ticket->attendee_name ?? null;
                $customerEmail = $beneficiary['email'] ?? null;
                $customerPhone = $beneficiary['phone'] ?? $attendeePhone;
                $orderSource = 'invitation';
            }

            return [
                'id' => $ticket->id,
                'barcode' => $ticket->barcode,
                'code' => $ticket->code,
                'qr_code' => $ticket->qr_code_url ?? null,
                'ticket_type' => $ticketType?->name,
                'ticket_type_id' => $ticket->ticket_type_id,
                'price' => (float) ($ticketType?->display_price ?? 0),
                'status' => $ticket->status,
                'checked_in_at' => $ticket->checked_in_at?->toIso8601String(),
                'checked_in_by' => $ticket->checked_in_by,
                'customer' => [
                    'name' => $customerName,
                    'email' => $customerEmail,
                    'phone' => $customerPhone,
                ],
                'attendee' => [
                    'name' => $ticket->attendee_name,
                    'email' => $ticket->attendee_email,
                    'phone' => $attendeePhone,
                ],
                'order_number' => $orderNumber,
                'source' => $orderSource,
                'is_invitation' => $isInvitation,
                'purchased_at' => $ticket->created_at->toIso8601String(),
                // zilele valide, pentru scanarea offline
                'validity' => \App\Services\Checkin\TicketCheckin::offlineInfo($ticket, $event),
            ];
        }, !$withStats ? [] : [
            'stats' => [
                'total' => $totalTickets,
                'checked_in' => $checkedInCount,
                'not_checked_in' => $totalTickets - $checkedInCount,
                'check_in_rate' => $totalTickets > 0 ? round(($checkedInCount / $totalTickets) * 100, 1) : 0,
                'online_count' => $onlineCount,
                'door_count' => $doorCount,
                'by_source_and_type' => [
                    'online' => $byOnline,
                    'door' => $byDoor,
                ],
                // Effective capacity for the Capacitate card. Consumers
                // MUST prefer this over the raw event.capacity column
                // because it handles the Ambilet-common "no event-level
                // capacity, only per-type" case (falls back to
                // Σ ticket_types.capacity, excluding test / invitation
                // types and -1 unlimited sentinels).
                'capacity' => $effectiveCapacity,
                // Reports → Distribuție Orară + Ora de Vârf. Values are
                // check-in counts per local (Europe/Bucharest) hour; empty
                // array when no scans have been recorded yet.
                'hourly_distribution' => $hourlyDistribution,
                'peak_hour' => $peakHourLabel,
            ],
        ]);
    }

    /**
     * Get all participants across all organizer's events
     */
    public function allParticipants(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        // Get all events for this organizer
        $eventIds = Event::where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->pluck('id')
            ->all();

        // Count tickets from paid/confirmed/completed orders (confirmed = POS cash)
        $validOrderStatuses = ['paid', 'confirmed', 'completed'];

        // Apply event filter early so the same set is used for both the
        // listing query and the stats. When no event_id is given we still
        // scope to the organizer's events.
        $scopedEventIds = $request->has('event_id')
            ? array_values(array_intersect([(int) $request->event_id], $eventIds))
            : $eventIds;

        // Scope tickets via tickets.event_id — NOT order.event_id. Mixed-cart
        // orders carry tickets for multiple events but the order has only a
        // single event_id field, so attribution by order.event_id loses or
        // misclassifies tickets. tickets.event_id is the per-ticket truth.
        // The organizer-owned $eventIds gate above already enforces scoping
        // (only events this organizer owns end up in $scopedEventIds), so we
        // intentionally drop the order.marketplace_organizer_id check too —
        // it would re-exclude legitimate items in mixed-cart orders whose
        // "primary" event lives under a different organizer.
        $branchTickets = function ($q) use ($scopedEventIds, $validOrderStatuses) {
            $q->where(function ($paid) use ($scopedEventIds, $validOrderStatuses) {
                $paid->whereIn('event_id', $scopedEventIds)
                    ->whereHas('order', fn ($oq) => $oq->whereIn('status', $validOrderStatuses));
            })
            ->orWhere(function ($inv) use ($scopedEventIds) {
                // Invitations: order_id null. tickets.event_id is normally
                // populated; ticketType.event_id is a fallback for any
                // legacy invite rows that pre-date the stamping.
                $inv->whereNull('order_id')
                    ->where(function ($ev) use ($scopedEventIds) {
                        $ev->whereIn('event_id', $scopedEventIds)
                            ->orWhereHas('ticketType', fn ($ttq) => $ttq->whereIn('event_id', $scopedEventIds));
                    });
            });
        };

        $query = \App\Models\Ticket::where($branchTickets)
            ->with(['order.marketplaceCustomer', 'order.event', 'ticketType.event']);

        if ($request->has('checked_in')) {
            if ($request->checked_in === 'checked_in' || $request->checked_in === 'true' || $request->checked_in === '1') {
                $query->whereNotNull('checked_in_at');
            } elseif ($request->checked_in === 'not_checked' || $request->checked_in === 'false' || $request->checked_in === '0') {
                $query->whereNull('checked_in_at');
            }
        }

        // Search functionality disabled for privacy

        $query->orderBy('created_at', 'desc');

        // Stats — use the same union (orders + invitations) so totals match
        // what's actually rendered in the table.
        $statsQuery = \App\Models\Ticket::where($branchTickets)
            ->whereIn('status', ['valid', 'used'])
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'));

        $totalTickets = $statsQuery->count();
        $checkedInCount = (clone $statsQuery)->whereNotNull('checked_in_at')->count();

        // Revenue intentionally only counts ORDER-bound tickets — invitations
        // are zero-value by design, so adding them would just be a no-op.
        // Scope by tickets.event_id (per-ticket truth) and by order status
        // only — the order's marketplace_organizer_id is intentionally not
        // checked, so mixed-cart orders contribute their relevant items to
        // the right organizer's revenue.
        $revenue = (float) \App\Models\Ticket::whereIn('event_id', $scopedEventIds)
            ->whereIn('status', ['valid', 'used'])
            ->whereHas('order', fn ($q) => $q->whereIn('status', $validOrderStatuses))
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
            ->sum('price');

        // Unique orders touching this organizer's events. Counted via the
        // tickets table so a mixed-cart order whose "primary" event_id
        // belongs elsewhere is still counted once when any of its items
        // matches.
        $ordersCount = (int) \App\Models\Ticket::whereIn('event_id', $scopedEventIds)
            ->whereIn('status', ['valid', 'used'])
            ->whereHas('order', fn ($q) => $q->whereIn('status', $validOrderStatuses))
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
            ->whereNotNull('order_id')
            ->distinct('order_id')
            ->count('order_id');

        $tickets = $query->take(200)->get();

        // Lookup of event titles by id so invitation tickets (which carry
        // no order.event) can still display the event name.
        $eventTitles = [];
        if (!empty($scopedEventIds)) {
            foreach (Event::whereIn('id', $scopedEventIds)->get(['id', 'title']) as $ev) {
                $eventTitles[$ev->id] = $ev->getTranslation('title', 'ro')
                    ?: $ev->getTranslation('title', 'en')
                    ?: $ev->getTranslation('title')
                    ?: 'Unknown Event';
            }
        }

        // Locurile din hartă pentru biletele afișate, încărcate o singură dată,
        // ca să arătăm „PARTER 1 · Rând 4 · Loc 15” în loc de seat_uid brut.
        $seatUidOf = function ($ticket) {
            $meta = is_array($ticket->meta) ? $ticket->meta : [];
            $uid = $ticket->seat_uid ?: ($meta['seat_uid'] ?? null);
            if (!$uid && $ticket->seat_label && preg_match('/^S\d+-.+-\d+$/', $ticket->seat_label)) {
                $uid = $ticket->seat_label;
            }
            return $uid;
        };
        $eventSeatsByUid = [];
        $seatUids = $tickets->map($seatUidOf)->filter()->unique()->values()->all();
        if (!empty($seatUids) && !empty($scopedEventIds)) {
            $layoutIds = \App\Models\Seating\EventSeatingLayout::whereIn('event_id', $scopedEventIds)->pluck('event_id', 'id');
            if ($layoutIds->isNotEmpty()) {
                \App\Models\Seating\EventSeat::whereIn('event_seating_id', $layoutIds->keys())
                    ->whereIn('seat_uid', $seatUids)
                    ->get(['event_seating_id', 'seat_uid', 'section_name', 'row_label', 'seat_label'])
                    ->each(function ($s) use (&$eventSeatsByUid, $layoutIds) {
                        $eventSeatsByUid[$layoutIds[$s->event_seating_id] . '|' . $s->seat_uid] = $s;
                    });
            }
        }
        $humanSeatLabel = function ($ticket, $eventId) use ($seatUidOf, $eventSeatsByUid) {
            $meta = is_array($ticket->meta) ? $ticket->meta : [];
            $section = $meta['section_name'] ?? null;
            $row = $meta['row_label'] ?? null;
            $seat = $meta['seat_number'] ?? null;
            $uid = $seatUidOf($ticket);

            if ((!$section || !$row || !$seat) && $uid && isset($eventSeatsByUid[$eventId . '|' . $uid])) {
                $es = $eventSeatsByUid[$eventId . '|' . $uid];
                $section = $section ?: $es->section_name;
                $row = $row ?: $es->row_label;
                $seat = $seat ?: $es->seat_label;
            }
            if ((!$section || !$row || !$seat) && $uid) {
                $details = $ticket->getSeatDetails();
                $section = $section ?: ($details['section_name'] ?? null);
                $row = $row ?: ($details['row_label'] ?? null);
                $seat = $seat ?: ($details['seat_number'] ?? null);
            }

            $parts = array_filter([
                $section,
                $row ? 'Rând ' . $row : null,
                $seat ? 'Loc ' . $seat : null,
            ]);

            return !empty($parts) ? implode(' · ', $parts) : ($ticket->seat_label ?: null);
        };

        $participants = $tickets->map(function ($ticket) use ($eventTitles, $humanSeatLabel) {
            $ticketMeta = is_array($ticket->meta) ? $ticket->meta : [];
            $isInvitation = !empty($ticketMeta['is_invitation'])
                || (!$ticket->order && $ticket->ticketType?->event_id);

            // Common fields: customer / event title / phone — pulled from the
            // order when present, from invite meta otherwise.
            $rawName = 'Invitat';
            $rawEmail = '';
            $phone = '';
            $eventId = $ticket->order?->event?->id
                ?? $ticket->ticketType?->event_id;
            $eventTitle = $eventTitles[$eventId] ?? 'Unknown Event';
            $orderId = $ticket->order?->id;
            $orderNumber = $ticket->order?->order_number;
            $orderDate = $ticket->order?->created_at?->toIso8601String() ?? $ticket->created_at?->toIso8601String();

            if ($ticket->order) {
                $customer = $ticket->order->marketplaceCustomer;
                $rawName = $customer
                    ? trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? ''))
                    : ($ticket->order->customer_name ?? 'Unknown');
                $rawEmail = $customer?->email ?? $ticket->order->customer_email ?? '';
                $phone = $customer?->phone ?? $ticket->order->customer_phone ?? '';
            } elseif ($isInvitation) {
                $beneficiary = $ticketMeta['beneficiary'] ?? [];
                $rawName = $beneficiary['name'] ?? $ticket->attendee_name ?? 'Invitat';
                $rawEmail = $beneficiary['email'] ?? $ticket->attendee_email ?? '';
                $phone = $beneficiary['phone'] ?? '';
            }

            return [
                'id' => $ticket->id,
                'ticket_id' => $ticket->id,
                'name' => $rawName ?: 'Invitat',
                'email' => $rawEmail ? $this->maskEmail($rawEmail) : '',
                'phone' => $phone,
                'event' => $eventTitle,
                'event_id' => $eventId,
                'ticket_type' => $ticket->ticketType?->name ?? ($isInvitation ? 'Invitatie' : 'Standard'),
                'ticket_code' => $ticket->barcode,
                'control_code' => $ticket->code,
                'seat_label' => $humanSeatLabel($ticket, $eventId),
                'checked_in' => $ticket->checked_in_at !== null,
                'checked_in_at' => $ticket->checked_in_at?->toIso8601String(),
                'checked_in_by' => $ticket->checked_in_by,
                'checked_in_via' => $ticket->checked_in_via,
                'order_id' => $orderId,
                'order_number' => $orderNumber,
                'order_date' => $orderDate,
                'is_invitation' => $isInvitation,
            ];
        });

        return $this->success([
            'participants' => $participants,
            'stats' => [
                'total' => $totalTickets,
                'checked_in' => $checkedInCount,
                'pending' => $totalTickets - $checkedInCount,
                'rate' => $totalTickets > 0 ? round(($checkedInCount / $totalTickets) * 100, 1) : 0,
                'revenue' => (float) $revenue,
                'orders_count' => $ordersCount,
            ],
        ]);
    }

    /**
     * Best-effort attribution of WHERE an organizer check-in happened, from
     * the request User-Agent: the mobile scanner (Android app / PWA) vs the
     * organizer web account on a desktop. Stored in tickets.checked_in_via so
     * the participants list can show it. Replaces the old generic
     * 'organizer_app'; historic rows keep that legacy value and are labelled
     * "Cont organizator" in the UI.
     */
    private function detectOrganizerCheckinSource(Request $request): string
    {
        $ua = (string) $request->userAgent();

        return preg_match('/Android|iPhone|iPad|iPod|Mobile|Windows Phone|webOS/i', $ua) === 1
            ? 'organizer_mobile'
            : 'organizer_desktop';
    }

    /**
     * Check in a ticket by barcode (across all organizer's events).
     *
     * Accepts:
     *  - regular tickets (have an order with status paid/confirmed/completed)
     *  - invitation tickets (order_id null, meta.is_invitation=true), which
     *    resolve their event via TicketType.event_id
     *
     * Code matching is case-insensitive so QR payloads from different
     * generators don't fail on case alone. The mobile app strips the
     * /t/{code} URL form before sending; the backend further accepts a raw
     * URL just in case.
     */
    public function checkInByCode(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $request->validate([
            'ticket_code' => 'required|string',
        ]);

        $rawCode = trim((string) $request->ticket_code);

        // Rezolvam best-guess event id pentru logging (organizer poate avea
        // mai multe evenimente; alegem cel mai recent/activ ca fallback cand
        // scanner-ul nu trimite explicit event_id).
        $currentEventId = $this->resolveCurrentEventIdForOrganizer($request, $organizer);

        // Staff QR-uri sunt prefixate cu STAFF-{12-hex}. Deviem catre flow-ul
        // de staff (check-in nelimitat, log separat in leisure_staff_checkins).
        if (str_starts_with(strtoupper($rawCode), \App\Models\LeisureStaffMember::QR_PREFIX)) {
            return $this->checkInStaff($request, $rawCode, $organizer, $currentEventId);
        }

        $barcode = $this->normalizeTicketCode($request->ticket_code);

        // Abonament (AB-...): intră la evenimentul ales în aplicație
        if (preg_match('/^AB-[A-Z0-9]{6,20}$/i', $barcode)) {
            $passEvent = Event::where('id', (int) ($request->input('event_id') ?: $currentEventId))
                ->where('marketplace_organizer_id', $organizer->id)
                ->where('marketplace_client_id', $organizer->marketplace_client_id)
                ->first();
            if (!$passEvent) {
                return $this->error('Alege evenimentul înainte de a scana abonamentul.', 422);
            }

            return $this->checkInPass($request, $passEvent, $organizer, strtoupper($barcode));
        }

        // All events owned by this organizer on their marketplace
        $eventIds = Event::where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->pluck('id');

        $validOrderStatuses = ['paid', 'confirmed', 'completed'];

        // Match any ticket with this code/barcode, regardless of order. We'll
        // verify ownership in PHP — invitations are scoped via TicketType,
        // regular tickets via order.
        $ticket = \App\Models\Ticket::with('ticketType', 'order.marketplaceCustomer')
            ->where(function ($q) use ($barcode) {
                $q->whereRaw('LOWER(barcode) = ?', [strtolower($barcode)])
                  ->orWhereRaw('LOWER(code) = ?', [strtolower($barcode)]);
            })
            ->first();

        if (!$ticket) {
            $this->logScanAttempt($request, $currentEventId ?: $eventIds->first(), $organizer, $barcode, 'invalid', 'not_found');
            return $this->checkInExternalTicket($barcode, $eventIds->toArray(), $organizer);
        }

        $isInvitation = is_array($ticket->meta) && !empty($ticket->meta['is_invitation']);

        // Resolve the event for this ticket (direct event_id, then via
        // TicketType.event_id which is reliably set for invitations)
        $resolvedEventId = $ticket->event_id ?? $ticket->ticketType?->event_id;
        if (!$resolvedEventId) {
            $this->logScanAttempt($request, $currentEventId ?: $eventIds->first(), $organizer, $barcode, 'invalid', 'no_event');
            return $this->error('Ticket is not linked to any event', 404);
        }
        if (!$eventIds->contains((int) $resolvedEventId)) {
            $this->logScanAttempt($request, $resolvedEventId, $organizer, $barcode, 'invalid', 'not_yours');
            return $this->error('Ticket is not for one of your events', 403);
        }

        // Evenimentul ales in aplicatie (trimis de versiunile noi)
        $mismatch = \App\Support\ScanEventGuard::mismatchMessage($request->input('event_id'), $resolvedEventId);
        if ($mismatch) {
            $this->logScanAttempt($request, $resolvedEventId, $organizer, $barcode, 'invalid', 'other_event');
            return $this->error($mismatch, 409);
        }

        // For regular tickets, the order must be in a valid status. Invitations
        // have no order so we skip this check.
        if (!$isInvitation) {
            if (!$ticket->order || !in_array($ticket->order->status, $validOrderStatuses, true)) {
                $this->logScanAttempt($request, $resolvedEventId, $organizer, $barcode, 'invalid', 'order_' . ($ticket->order?->status ?? 'missing'));
                return $this->error('Ticket order is not in a valid status', 400);
            }
        }

        if ($ticket->status === 'cancelled' || $ticket->status === 'refunded') {
            $this->logScanAttempt($request, $resolvedEventId, $organizer, $barcode, 'invalid', 'ticket_' . $ticket->status);
            return $this->error('This ticket has been ' . $ticket->status, 400);
        }

        // Venue-owner private notes (visible to marketplace scanners per product requirement)
        $venueNotes = $this->resolveVenueNotesForTicket($ticket);

        // Ziua si ora: abonamente, bilete pe o zi, fereastra de scanare
        $result = \App\Services\Checkin\TicketCheckin::attempt(
            $ticket,
            Event::with('marketplaceClient')->find($resolvedEventId),
            $this->scannerName($request, $organizer),
            $this->detectOrganizerCheckinSource($request),
            \App\Services\Checkin\TicketCheckin::scanTime($request->input('scanned_at'))
        );
        if ($result['status'] !== 'ok') {
            $this->logScanAttempt($request, $resolvedEventId, $organizer, $barcode, $result['status'] === 'duplicate' ? 'duplicate' : 'invalid', $result['code']);
        }

        return $this->checkinResponse($result, $ticket, $isInvitation, $venueNotes);
    }

    /**
     * Raspunsul comun dupa TicketCheckin::attempt. Duplicatul ramane 400 cu
     * "Ticket already checked in at ..." (aplicatiile vechi il recunosc asa);
     * ziua gresita / prea devreme / incheiat vin cu 422 si mesaj in romana.
     */
    protected function checkinResponse(array $result, \App\Models\Ticket $ticket, bool $isInvitation, $venueNotes): JsonResponse
    {
        $payload = $this->buildTicketScanPayload($ticket, $isInvitation);
        $payload['venue_notes'] = $venueNotes;
        $payload['validity'] = $result['validity'];
        $payload['code'] = $result['code'];

        if ($result['status'] === 'ok') {
            return $this->success($payload, $result['message']);
        }

        return response()->json(array_merge([
            'success' => false,
            'message' => $result['message'],
        ], $payload), $result['status'] === 'duplicate' ? 400 : 422);
    }

    /**
     * Strip whitespace and any /t/{code} or /verify/{code} URL wrapper, just
     * in case the mobile sends the raw QR payload.
     */
    /**
     * Log o scanare esuata sau duplicat pentru raportare in
     * /organizator/leisure-raport sectiunea 'Scanari'. Silent-fail — logging-ul
     * nu poate rupe fluxul de check-in.
     */
    protected function logScanAttempt(Request $request, ?int $eventId, ?\App\Models\MarketplaceOrganizer $organizer, string $code, string $result, ?string $reason = null): void
    {
        if (!$eventId) return;
        try {
            \App\Models\LeisureScanAttempt::create([
                'event_id' => $eventId,
                'marketplace_organizer_id' => $organizer?->id,
                'attempted_code' => substr($code, 0, 128),
                'result' => $result,
                'reason' => $reason ? substr($reason, 0, 255) : null,
                'ip_address' => $request->ip(),
                'occurred_at' => now(),
            ]);
        } catch (\Throwable $e) { /* silent */ }
    }

    /**
     * Rezolva "event-ul curent" pentru un scan de la un organizer:
     *   1. event_id explicit din request (validat sa apartina organizer-ului)
     *   2. cel mai recent event care nu s-a terminat (start_date DESC)
     *   3. altfel: cel mai recent event indiferent de data
     *
     * Folosit ca fallback consistent pentru staff check-ins si scan attempts
     * cand scanner-ul (Kiosk / mobile) nu trimite event_id explicit.
     */
    protected function resolveCurrentEventIdForOrganizer(Request $request, ?\App\Models\MarketplaceOrganizer $organizer): ?int
    {
        if (!$organizer) return null;

        $requested = $request->input('event_id');
        if ($requested) {
            $exists = Event::where('id', (int) $requested)
                ->where('marketplace_organizer_id', $organizer->id)
                ->where('marketplace_client_id', $organizer->marketplace_client_id)
                ->exists();
            if ($exists) return (int) $requested;
        }

        // Preferat: cel mai recent event care nu s-a incheiat inca (event_date sau
        // range_end_date >= azi). Coloanele Event: 'event_date' (single day),
        // 'range_start_date'/'range_end_date' (range), 'recurring_start_date'.
        $today = now('Europe/Bucharest')->toDateString();
        $current = Event::where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->where(function ($q) use ($today) {
                $q->where('event_date', '>=', $today)
                  ->orWhere('range_end_date', '>=', $today)
                  ->orWhere('recurring_start_date', '>=', $today);
            })
            ->orderByDesc('id')
            ->value('id');

        if ($current) return (int) $current;

        // Fallback total: cel mai recent event (dupa id). Pentru Sf. Ana / leisure
        // organizer cu un singur event activ, asta pica pe eventul curent.
        $latest = Event::where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->orderByDesc('id')
            ->value('id');

        return $latest ? (int) $latest : null;
    }

    protected function normalizeTicketCode(string $raw): string
    {
        $trimmed = trim($raw);
        // /v/CODE — shortlink folosit de bilete emise POS
        // (buildTicketCommands in pos-printer.js: https://ambilet.ro/v/CODE?p=pos)
        if (preg_match('#/v/([A-Za-z0-9_-]+)#', $trimmed, $m)) {
            return $m[1];
        }
        if (preg_match('#/t/([A-Za-z0-9_-]+)#', $trimmed, $m)) {
            return $m[1];
        }
        if (preg_match('#/verify/([A-Za-z0-9_-]+)#', $trimmed, $m)) {
            return $m[1];
        }
        return $trimmed;
    }

    /**
     * Build the ticket+customer+order payload used by both the success and
     * already-checked-in responses. Handles invitations (no order) by reading
     * beneficiary info from meta.
     */
    protected function buildTicketScanPayload(\App\Models\Ticket $ticket, bool $isInvitation): array
    {
        $seatDetails = method_exists($ticket, 'getSeatDetails') ? $ticket->getSeatDetails() : null;
        $beneficiary = is_array($ticket->meta) ? ($ticket->meta['beneficiary'] ?? []) : [];

        $customerName = null;
        $customerEmail = null;
        $customerPhone = null;
        if (!$isInvitation && $ticket->order) {
            $marketplaceCustomer = $ticket->order->marketplaceCustomer;
            $customerName = $marketplaceCustomer
                ? trim(($marketplaceCustomer->first_name ?? '') . ' ' . ($marketplaceCustomer->last_name ?? ''))
                : $ticket->order->customer_name;
            $customerEmail = $marketplaceCustomer?->email ?? $ticket->order->customer_email;
            // Prefer the CRM record's phone, fall back to what was captured
            // on the order at checkout time — the two can drift.
            $customerPhone = $marketplaceCustomer?->phone ?? $ticket->order->customer_phone;
        } else {
            $customerName = $beneficiary['name'] ?? $ticket->attendee_name ?? null;
            $customerEmail = $beneficiary['email'] ?? null;
            $customerPhone = $beneficiary['phone'] ?? null;
        }

        return [
            'ticket' => [
                'id' => $ticket->id,
                'barcode' => $ticket->barcode,
                'ticket_type' => $ticket->ticketType?->name,
                'status' => $ticket->status,
                'checked_in_at' => $ticket->checked_in_at?->toIso8601String(),
                'checked_in_by' => $ticket->checked_in_by,
                'seat_label' => $ticket->seat_label,
                'section' => $seatDetails['section_name'] ?? null,
                'row' => $seatDetails['row_label'] ?? null,
                'seat' => $seatDetails['seat_number'] ?? null,
                'attendee_name' => $ticket->attendee_name,
                'is_invitation' => $isInvitation,
            ],
            'customer' => [
                'name' => $customerName,
                'email' => $customerEmail,
                'phone' => $customerPhone,
            ],
            'order' => $ticket->order ? [
                'source' => $ticket->order->source ?? 'online',
                'customer_name' => $ticket->order->customer_name,
                'customer_phone' => $ticket->order->customer_phone,
            ] : [
                'source' => 'invitation',
                'customer_name' => $beneficiary['name'] ?? null,
                'customer_phone' => $beneficiary['phone'] ?? null,
            ],
        ];
    }

    /**
     * Check in a ticket
     */
    public function checkIn(Request $request, int $eventId, string $barcode): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $validOrderStatuses = ['paid', 'confirmed', 'completed'];
        $normalized = $this->normalizeTicketCode($barcode);

        // Codul unui abonament (AB-...): intrare la ușă fără rezervare
        if (preg_match('/^AB-[A-Z0-9]{6,20}$/i', $normalized)) {
            return $this->checkInPass($request, $event, $organizer, strtoupper($normalized));
        }

        $ticket = \App\Models\Ticket::with('ticketType', 'order.marketplaceCustomer')
            ->where(function ($q) use ($normalized) {
                $q->whereRaw('LOWER(barcode) = ?', [strtolower($normalized)])
                  ->orWhereRaw('LOWER(code) = ?', [strtolower($normalized)]);
            })
            ->first();

        if (!$ticket) {
            return $this->checkInExternalTicket($normalized, [$event->id], $organizer);
        }

        $isInvitation = is_array($ticket->meta) && !empty($ticket->meta['is_invitation']);

        // Verify the ticket belongs to this specific event — invitation event
        // resolved via TicketType.event_id, regular tickets via order.event_id.
        $resolvedEventId = $ticket->event_id ?? $ticket->ticketType?->event_id;
        if (!$isInvitation && (!$ticket->order || !in_array($ticket->order->status, $validOrderStatuses, true))) {
            return $this->error('Ticket order is not in a valid status', 400);
        }
        if ($resolvedEventId === null || (int) $resolvedEventId !== (int) $event->id) {
            // Fall through: try external (mainly for non-tixello tickets shared
            // with the same QR scanner workflow)
            return $this->checkInExternalTicket($normalized, [$event->id], $organizer);
        }

        if ($ticket->status === 'cancelled' || $ticket->status === 'refunded') {
            return $this->error('This ticket has been ' . $ticket->status, 400);
        }

        $venueNotes = $this->resolveVenueNotesForTicket($ticket);

        $result = \App\Services\Checkin\TicketCheckin::attempt(
            $ticket,
            $event->loadMissing('marketplaceClient'),
            $this->scannerName($request, $organizer),
            $this->detectOrganizerCheckinSource($request),
            \App\Services\Checkin\TicketCheckin::scanTime($request->input('scanned_at'))
        );

        return $this->checkinResponse($result, $ticket, $isInvitation, $venueNotes);
    }

    /**
     * Intrare la ușă cu abonamentul: scanarea codului AB-... emite biletele de
     * 0 lei din abonament și le validează pe loc. Parametrul `quantity` vine
     * din aplicație (câte persoane); fără el intră o persoană pe scanare.
     */
    protected function checkInPass(Request $request, Event $event, $organizer, string $code): JsonResponse
    {
        $client = $event->loadMissing('marketplaceClient')->marketplaceClient;
        $pass = \App\Models\MarketplacePass::where('code', $code)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->with(['product.events', 'customer'])
            ->first();

        $refuse = function (string $message, string $reason) use ($request, $event, $organizer, $code) {
            $this->logScanAttempt($request, $event->id, $organizer, $code, 'invalid', $reason);

            return response()->json(['success' => false, 'message' => $message, 'code' => $reason], 422);
        };

        if (!$pass || !$pass->customer) {
            return $refuse('Abonament necunoscut.', 'pass_not_found');
        }

        $mode = \App\Services\Passes\PassMode::get($client, \App\Services\Passes\PassMode::RESERVATIONS);
        $isTest = !empty($pass->meta['test']);
        if ($mode === \App\Services\Passes\PassMode::OFF || ($mode === \App\Services\Passes\PassMode::TEST && !$isTest)) {
            return $refuse('Intrarea cu abonamentul nu este pornită.', 'pass_mode_off');
        }

        $types = \App\Services\Passes\PassReservations::walkInTypes($pass, $event);
        if (is_string($types)) {
            return $refuse($types, 'pass_no_walkin');
        }

        $explicit = $request->filled('quantity');
        $quantity = max(1, min(20, (int) $request->input('quantity', 1)));
        $reservations = app(\App\Services\Passes\PassReservations::class);

        // Locurile alese de operator pe hartă (pot fi și din altă categorie)
        $seats = collect((array) $request->input('seats', []))
            ->filter(fn ($s) => is_array($s) && !empty($s['seat_uid']) && !empty($s['ticket_type_id']));
        $layoutId = (int) $request->input('event_seating_id', 0);

        if ($seats->isNotEmpty()) {
            $quantity = $seats->count();
            $lines = $seats->groupBy(fn ($s) => (int) $s['ticket_type_id'])
                ->map(fn ($group, $typeId) => [
                    'ticket_type_id'   => (int) $typeId,
                    'quantity'         => $group->count(),
                    'seat_uids'        => $group->pluck('seat_uid')->map(fn ($u) => (string) $u)->values()->all(),
                    'event_seating_id' => $layoutId,
                ])->values()->all();
        } else {
            $type = $types->first(fn ($t) => !\App\Services\Passes\PassReservations::isSeated($t));
            if (!$type) {
                // spectacol cu locuri: aplicația deschide harta cu locurile propuse
                $left = $reservations->entriesLeftForEvent($pass, $event);
                if ($left < 1 || $quantity > $left) {
                    return $refuse($left > 0
                        ? "Abonamentul mai are {$left} intrări la acest spectacol."
                        : 'Abonamentul nu mai are intrări la acest spectacol.', 'pass_refused');
                }
                $suggested = \App\Services\Passes\PassReservations::suggestSeats($event, $types, $quantity);

                return response()->json([
                    'success' => false,
                    'code' => 'pass_needs_seats',
                    'message' => 'Alege locurile pe hartă.',
                    'pass_walkin' => [
                        'code' => $pass->code,
                        'name' => $pass->name,
                        'category' => $pass->category,
                        'customer_name' => trim(($pass->customer->first_name ?? '') . ' ' . ($pass->customer->last_name ?? '')),
                        'quantity' => $quantity,
                        'entries_remaining' => $pass->entriesRemaining(),
                        'left_here' => $left,
                        'ticket_type_ids' => $types->pluck('id')->values()->all(),
                        'event_seating_id' => $suggested['event_seating_id'],
                        'suggested_seats' => $suggested['seats'],
                    ],
                ], 409);
            }
            $lines = [['ticket_type_id' => $type->id, 'quantity' => $quantity, 'seat_uids' => []]];
        }

        // O scanare repetată din greșeală nu consumă încă o intrare
        if (!$explicit) {
            $recent = \App\Models\MarketplacePassRedemption::where('pass_id', $pass->id)
                ->where('event_id', $event->id)
                ->whereNull('cancelled_at')
                ->where('created_at', '>=', now()->subSeconds(30))
                ->exists();
            if ($recent) {
                return $refuse('Abonamentul tocmai a fost scanat. Pentru încă o persoană, scanează din nou peste 30 de secunde.', 'pass_recent');
            }
        }

        $by = $this->scannerName($request, $organizer);
        $via = $this->detectOrganizerCheckinSource($request);
        $at = \App\Services\Checkin\TicketCheckin::scanTime($request->input('scanned_at'));

        try {
            [$result, $ticket] = \Illuminate\Support\Facades\DB::transaction(function () use ($reservations, $client, $pass, $event, $lines, $isTest, $by, $via, $at) {
                $order = $reservations->reserve($client, $pass->customer, $pass->id, $event, $lines,
                    'walkin-' . $pass->id, $isTest, true, true);

                $first = null;
                foreach (\App\Models\Ticket::with('ticketType', 'order')->where('order_id', $order->id)->get() as $ticket) {
                    $result = \App\Services\Checkin\TicketCheckin::attempt($ticket, $event, $by, $via, $at);
                    if ($result['status'] !== 'ok') {
                        // în afara ferestrei de intrare: nu rămâne nicio rezervare
                        throw new \DomainException($result['message']);
                    }
                    $first ??= [$result, $ticket->fresh(['ticketType', 'order'])];
                }

                return $first;
            });
        } catch (\DomainException $e) {
            return $refuse($e->getMessage(), 'pass_refused');
        }

        $pass->refresh();
        $response = $this->checkinResponse($result, $ticket, false, null);
        $data = $response->getData(true);
        $data['message'] = 'Abonament ' . $pass->code . ': ' . $quantity . ($quantity === 1 ? ' persoană' : ' persoane')
            . ' · mai are ' . $pass->entriesRemaining() . ' intrări';
        $data['pass_walkin'] = [
            'code' => $pass->code,
            'admitted' => $quantity,
            'entries_remaining' => $pass->entriesRemaining(),
            'left_here' => $reservations->entriesLeftForEvent($pass, $event),
            'seats' => \App\Models\Ticket::where('order_id', $ticket->order_id)->whereNotNull('seat_label')
                ->pluck('seat_label')->values()->all(),
        ];

        return $response->setData($data);
    }

    /**
     * Undo check-in for a ticket
     */
    public function undoCheckIn(Request $request, int $eventId, string $barcode): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $ticket = \App\Models\Ticket::where('barcode', $barcode)
            ->whereHas('order', function ($q) use ($event) {
                $q->where('event_id', $event->id)
                    ->whereIn('status', ['paid', 'confirmed', 'completed']);
            })
            ->first();

        // Fallback: check external tickets
        if (!$ticket) {
            $extTicket = \App\Models\ExternalTicket::where('barcode', $barcode)
                ->where('event_id', $event->id)
                ->first();

            if (!$extTicket) {
                return $this->error('Ticket not found', 404);
            }
            if (!$extTicket->checked_in_at) {
                return $this->error('Ticket is not checked in', 400);
            }
            $extTicket->update(['checked_in_at' => null, 'checked_in_by' => null]);
            return $this->success(null, 'Check-in undone');
        }

        if (!\App\Services\Checkin\TicketCheckin::undo($ticket)) {
            return $this->error('Ticket is not checked in', 400);
        }

        return $this->success(null, 'Check-in undone');
    }

    /**
     * Check-in pentru angajat permanent (QR fix prefixat cu STAFF-).
     * Diferă de check-in bilet:
     *   - Nu există limită de scanări (angajatul vine pe ture)
     *   - Logul merge în leisure_staff_checkins (separat de Ticket.checked_in_at)
     *   - Răspunsul include numele + poziția pentru afișare în scanner UI
     *
     * Verificări:
     *   - QR trebuie să existe în leisure_staff_members
     *   - Staff-ul trebuie să fie active=true
     *   - Staff-ul trebuie să aparțină organizer-ului autenticat (scoping)
     */
    protected function checkInStaff(Request $request, string $rawCode, $organizer, ?int $fallbackEventId = null): JsonResponse
    {
        $qrCode = strtoupper(trim($rawCode));

        // event_id: parametru explicit din request (prioritate), altfel fallback
        // catre event-ul curent al organizer-ului (rezolvat de callerul checkInByCode).
        // Fara asta, leisure_staff_checkins.event_id ramane NULL si scan-urile de
        // staff nu apar in modalul "Detalii scanari" pe zi (filtreaza dupa event_id).
        $requestedEventId = $request->input('event_id') ? (int) $request->input('event_id') : null;
        $eventId = $requestedEventId ?: $fallbackEventId;

        $staff = \App\Models\LeisureStaffMember::where('qr_code', $qrCode)
            ->where('marketplace_organizer_id', $organizer->id)
            ->first();

        if (!$staff) {
            $this->logScanAttempt($request, $eventId, $organizer, $qrCode, 'invalid', 'staff_qr_not_found');
            return $this->error('Cod QR de personal necunoscut sau nu aparține organizatorului.', 404);
        }
        if (!$staff->active) {
            $this->logScanAttempt($request, $eventId, $organizer, $qrCode, 'invalid', 'staff_inactive');
            return $this->error('Angajat dezactivat: ' . $staff->full_name, 403);
        }

        $location = $request->input('gate_label') ?: $request->input('location');

        $checkin = \App\Models\LeisureStaffCheckin::create([
            'staff_member_id'    => $staff->id,
            'event_id'           => $eventId,
            'scanned_by_user_id' => auth()->id(),
            'location'           => $location ? substr((string) $location, 0, 120) : null,
            'ip_address'         => $request->ip(),
            'user_agent'         => substr((string) $request->userAgent(), 0, 255),
            'checked_in_at'      => now(),
        ]);

        $todayCount = \App\Models\LeisureStaffCheckin::where('staff_member_id', $staff->id)
            ->whereDate('checked_in_at', now()->toDateString())
            ->count();

        return $this->success([
            'is_staff'       => true,
            'staff' => [
                'id'         => $staff->id,
                'full_name'  => $staff->full_name,
                'position'   => $staff->position,
                'phone'      => $staff->phone,
            ],
            'checkin' => [
                'id'             => $checkin->id,
                'checked_in_at'  => $checkin->checked_in_at->toIso8601String(),
                'today_count'    => $todayCount,
            ],
        ], '✓ Acces personal: ' . $staff->full_name . ($staff->position ? ' (' . $staff->position . ')' : ''));
    }

    /**
     * Check in an external ticket (imported from other ticketing platforms).
     * Used as a fallback when ticket is not found in the main tickets table.
     */
    protected function checkInExternalTicket(string $barcode, array $eventIds, $organizer): JsonResponse
    {
        $extTicket = \App\Models\ExternalTicket::where('barcode', $barcode)
            ->whereIn('event_id', $eventIds)
            ->first();

        if (!$extTicket) {
            return $this->error('Ticket not found or invalid', 404);
        }

        if ($extTicket->status === 'cancelled') {
            return $this->error('This ticket has been cancelled', 400);
        }

        if ($extTicket->checked_in_at) {
            return response()->json([
                'success' => false,
                'message' => 'Ticket already checked in at ' . $extTicket->checked_in_at->format('Y-m-d H:i:s'),
                'ticket' => [
                    'barcode' => $extTicket->barcode,
                    'ticket_type' => $extTicket->ticket_type_name,
                    'checked_in_at' => $extTicket->checked_in_at->toIso8601String(),
                    'checked_in_by' => $extTicket->checked_in_by,
                    'attendee_name' => $extTicket->attendee_name,
                ],
                'customer' => [
                    'name' => $extTicket->attendee_name,
                ],
                'order' => [
                    'source' => 'external',
                    'customer_name' => $extTicket->attendee_name,
                ],
            ], 400);
        }

        $extTicket->update([
            'checked_in_at' => now(),
            'checked_in_by' => $this->scannerName(request(), $organizer),
            'status' => 'used',
            // ExternalTicket has a checked_in_via column too once the
            // migration adds it; the update is a no-op if the column is
            // missing because the model doesn't have it in $fillable.
        ]);

        return $this->success([
            'ticket' => [
                'id' => $extTicket->id,
                'barcode' => $extTicket->barcode,
                'ticket_type' => $extTicket->ticket_type_name,
                'status' => 'used',
                'checked_in_at' => $extTicket->checked_in_at->toIso8601String(),
                'attendee_name' => $extTicket->attendee_name,
            ],
            'customer' => [
                'name' => $extTicket->attendee_name,
                'email' => $extTicket->attendee_email,
            ],
            'order' => [
                'source' => 'external',
                'customer_name' => $extTicket->attendee_name,
            ],
        ], 'Ticket checked in successfully');
    }

    /**
     * Export participants list as CSV
     */
    public function exportParticipants(Request $request, int $eventId): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            abort(404, 'Event not found');
        }

        $validOrderStatuses = ['paid', 'confirmed', 'completed'];

        // Same scoping as the listing endpoint: tickets.event_id (per-ticket
        // truth, handles mixed-cart orders) plus an invitations branch for
        // tickets without an order. Ordered chronologically (newest first)
        // since the export starts with the Purchased At column.
        $tickets = \App\Models\Ticket::where(function ($q) use ($event, $validOrderStatuses) {
                $q->where(function ($paid) use ($event, $validOrderStatuses) {
                    $paid->where('event_id', $event->id)
                        ->whereHas('order', fn ($oq) => $oq->whereIn('status', $validOrderStatuses));
                })
                ->orWhere(function ($inv) use ($event) {
                    $inv->whereNull('order_id')
                        ->where(function ($ev) use ($event) {
                            $ev->where('event_id', $event->id)
                                ->orWhereHas('ticketType', fn ($ttq) => $ttq->where('event_id', $event->id));
                        });
                });
            })
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
            ->with(['order.marketplaceCustomer', 'ticketType'])
            ->orderByDesc('created_at')
            ->get();

        $filename = $this->buildParticipantsFilename($event);

        return response()->streamDownload(function () use ($tickets) {
            $handle = fopen('php://output', 'w');
            // BOM for Excel UTF-8 compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Data cumparare',
                'Cod bilet',
                'Tip bilet',
                'Sectiune',
                'Rand',
                'Loc',
                'Net bilet',
                'Nume client',
                'Telefon client',
                'Numar comanda',
                'Check-in',
                'Data check-in',
            ], escape: '\\');

            foreach ($tickets as $ticket) {
                $customer = $ticket->order?->marketplaceCustomer;
                $ticketType = $ticket->ticketType;
                $details = $ticket->getSeatDetails();
                $isInvitation = !$ticket->order;
                $meta = is_array($ticket->meta) ? $ticket->meta : [];

                if ($customer) {
                    $customerName = trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? ''));
                    $customerPhone = $customer->phone ?? '';
                } elseif ($ticket->order) {
                    $customerName = $ticket->order->customer_name ?? '';
                    $customerPhone = $ticket->order->customer_phone ?? '';
                } else {
                    $beneficiary = $meta['beneficiary'] ?? [];
                    $customerName = $beneficiary['name'] ?? $ticket->attendee_name ?? 'Invitat';
                    $customerPhone = $beneficiary['phone'] ?? $meta['attendee_phone'] ?? '';
                }

                // Net = price minus baked-in commission for included / POS
                // orders; equals price for on_top orders. See
                // Ticket::getNetPrice() for the resolution table.
                fputcsv($handle, [
                    $ticket->created_at->format('Y-m-d H:i:s'),
                    $ticket->code,
                    $ticketType?->name ?? ($isInvitation ? 'Invitatie' : 'N/A'),
                    $details['section_name'] ?? '',
                    $details['row_label'] ?? '',
                    $details['seat_number'] ?? '',
                    number_format($ticket->getNetPrice(), 2, '.', ''),
                    $customerName,
                    $customerPhone,
                    $ticket->order?->order_number ?? '',
                    $ticket->checked_in_at ? 'Da' : 'Nu',
                    $ticket->checked_in_at?->format('Y-m-d H:i:s') ?? '',
                ], escape: '\\');
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Export event report as PDF
     */
    public function exportReport(Request $request, int $eventId): \Illuminate\Http\Response
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->with(['ticketTypes', 'venue', 'marketplaceCity'])
            ->first();

        if (!$event) {
            abort(404, 'Event not found');
        }

        // Get completed orders
        $completedOrders = $event->orders()->whereIn('status', ['paid', 'confirmed', 'completed'])
            ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q, 'orders.source'))
            ->get();

        // Calculate statistics
        $totalTicketsSold = $event->tickets()
            ->whereHas('order', function ($q) {
                $q->whereIn('status', ['paid', 'confirmed', 'completed']);
            })
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
            ->count();

        $totalRevenue = $completedOrders->sum('total');
        $totalOrders = $completedOrders->count();

        // Check-in stats
        $checkedInCount = $event->tickets()
            ->whereHas('order', function ($q) {
                $q->whereIn('status', ['paid', 'confirmed', 'completed']);
            })
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
            ->whereNotNull('checked_in_at')
            ->count();

        // Ticket types breakdown (fara Test POS)
        $ticketTypeStats = $event->ticketTypes->reject(fn ($tt) => $tt->isTestPos())->values()->map(function ($tt) use ($event) {
            $soldTickets = fn () => $event->tickets()
                ->where('ticket_type_id', $tt->id)
                ->whereHas('order', function ($q) {
                    $q->whereIn('status', ['paid', 'confirmed', 'completed']);
                });

            $sold = $soldTickets()->count();
            // Revenue from each ticket's own locked-in price, so an exported
            // report can't disagree with the on-screen one after a price change.
            $revenue = round((float) $soldTickets()->sum('price'), 2);

            return [
                'name' => $tt->name,
                'price' => $tt->display_price,
                'quota' => $tt->quota_total,
                'sold' => $sold,
                'revenue' => $revenue,
            ];
        });

        // Daily sales breakdown (last 30 days)
        $dailySales = $completedOrders
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy(function ($order) {
                return $order->created_at->format('Y-m-d');
            })
            ->map(function ($orders, $date) {
                return [
                    'date' => $date,
                    'orders' => $orders->count(),
                    'revenue' => $orders->sum('total'),
                    'tickets' => $orders->sum(fn ($o) => $o->tickets->count()),
                ];
            })
            ->values();

        // Get localized title
        $eventTitle = $event->getTranslation('title', 'ro')
            ?: $event->getTranslation('title', 'en')
            ?: $event->getTranslation('title')
            ?: 'Event';

        $data = [
            'event' => $event,
            'eventTitle' => $eventTitle,
            'organizer' => $organizer,
            'stats' => [
                'total_tickets_sold' => $totalTicketsSold,
                'total_revenue' => $totalRevenue,
                'total_orders' => $totalOrders,
                'checked_in' => $checkedInCount,
                'check_in_rate' => $totalTicketsSold > 0 ? round(($checkedInCount / $totalTicketsSold) * 100, 1) : 0,
            ],
            'ticket_types' => $ticketTypeStats,
            'daily_sales' => $dailySales,
            'generated_at' => now()->format('d.m.Y H:i'),
        ];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdfs.organizer-event-report', $data);
        $pdf->setPaper('a4', 'portrait');

        $filename = 'raport-' . Str::slug($eventTitle) . '-' . now()->format('Y-m-d') . '.pdf';

        return $pdf->download($filename);
    }

    /**
     * Export all participants (across all events or per-event) with format support
     */
    public function exportAllParticipants(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse|\Illuminate\Http\Response
    {
        $organizer = $this->requireOrganizer($request);

        $format = $request->input('format', 'csv');
        $eventId = $request->input('event_id');

        // Get event IDs
        $eventIds = Event::where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->pluck('id');

        // If event_id is provided, filter to that event only
        if ($eventId) {
            if (!$eventIds->contains($eventId)) {
                abort(404, 'Event not found');
            }
            $eventIds = collect([$eventId]);
        }

        $validOrderStatuses = ['paid', 'confirmed', 'completed'];
        $eventIdsArr = $eventIds->all();

        // Same tickets.event_id-based scoping as the listing endpoint —
        // mixed-cart orders attribute their items via tickets.event_id, and
        // invitations (no order) are pulled in via the second branch so the
        // export matches what the operator sees on the page.
        $tickets = \App\Models\Ticket::where(function ($q) use ($eventIdsArr, $validOrderStatuses) {
                $q->where(function ($paid) use ($eventIdsArr, $validOrderStatuses) {
                    $paid->whereIn('event_id', $eventIdsArr)
                        ->whereHas('order', fn ($oq) => $oq->whereIn('status', $validOrderStatuses));
                })
                ->orWhere(function ($inv) use ($eventIdsArr) {
                    $inv->whereNull('order_id')
                        ->where(function ($ev) use ($eventIdsArr) {
                            $ev->whereIn('event_id', $eventIdsArr)
                                ->orWhereHas('ticketType', fn ($ttq) => $ttq->whereIn('event_id', $eventIdsArr));
                        });
                });
            })
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
            ->with(['order.marketplaceCustomer', 'order.event', 'ticketType.event'])
            ->orderByDesc('created_at')
            ->get();

        // Cache event titles so we can render invitation tickets (no order)
        // and avoid re-translating per row. Keys = event id.
        $eventTitles = [];
        foreach (Event::whereIn('id', $eventIdsArr)->get(['id', 'title']) as $ev) {
            $eventTitles[$ev->id] = $ev->getTranslation('title', 'ro')
                ?: $ev->getTranslation('title', 'en')
                ?: $ev->getTranslation('title')
                ?: 'Unknown Event';
        }

        $rows = $tickets->map(function ($ticket) use ($eventTitles) {
            $customer = $ticket->order?->marketplaceCustomer;
            $eventId = $ticket->event_id ?? $ticket->order?->event_id ?? $ticket->ticketType?->event_id;
            $eventTitle = $eventTitles[$eventId] ?? 'Unknown Event';

            $details = $ticket->getSeatDetails();
            $isInvitation = !$ticket->order;
            $meta = is_array($ticket->meta) ? $ticket->meta : [];

            // Customer fallback for invitation rows (no order/customer record).
            if ($customer) {
                $customerName = trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? ''));
                $customerPhone = $customer->phone ?? '';
            } elseif ($ticket->order) {
                $customerName = $ticket->order->customer_name ?? 'N/A';
                $customerPhone = $ticket->order->customer_phone ?? '';
            } else {
                $beneficiary = $meta['beneficiary'] ?? [];
                $customerName = $beneficiary['name'] ?? $ticket->attendee_name ?? 'Invitat';
                $customerPhone = $beneficiary['phone'] ?? $meta['attendee_phone'] ?? '';
            }

            return [
                'Data cumparare' => $ticket->created_at->format('Y-m-d H:i:s'),
                'Cod bilet' => $ticket->code,
                'Eveniment' => $eventTitle,
                'Tip bilet' => $ticket->ticketType?->name ?? ($isInvitation ? 'Invitatie' : 'Standard'),
                'Sectiune' => $details['section_name'] ?? '',
                'Rand' => $details['row_label'] ?? '',
                'Loc' => $details['seat_number'] ?? '',
                // Net = price minus baked-in commission for included / POS
                // orders; equals price for on_top orders. See
                // Ticket::getNetPrice() for the resolution table.
                'Net bilet' => number_format($ticket->getNetPrice(), 2, '.', ''),
                'Nume client' => $customerName ?: ($isInvitation ? 'Invitat' : 'N/A'),
                'Telefon client' => $customerPhone,
                'Numar comanda' => $ticket->order?->order_number ?? '',
                'Check-in' => $ticket->checked_in_at ? 'Da' : 'Nu',
                'Data check-in' => $ticket->checked_in_at?->format('Y-m-d H:i:s') ?? '',
            ];
        });

        // Build a filename anchored to the selected event when one is set
        // (Vânzări always passes event_id, so this is the common path); for
        // a cross-event dump fall back to today's date.
        if ($eventId) {
            $event = Event::find($eventId);
            $filename = $event ? $this->buildParticipantsFilenameBase($event) : ('participanti-' . now()->format('Y-m-d'));
        } else {
            $filename = 'participanti-' . now()->format('Y-m-d');
        }

        if ($format === 'xlsx') {
            return $this->exportToXlsx($rows->toArray(), $filename);
        }

        return $this->exportToCsv($rows->toArray(), $filename);
    }

    /**
     * Filename base (no extension): "{slug}-{date}-participanti".
     * Uses Romanian title for the slug and the event's actual date (single-
     * day or range start), falling back to today if neither is set.
     */
    protected function buildParticipantsFilenameBase(Event $event): string
    {
        $title = $event->getTranslation('title', 'ro')
            ?: $event->getTranslation('title', 'en')
            ?: $event->getTranslation('title')
            ?: 'eveniment';
        $slug = \Illuminate\Support\Str::slug($title) ?: ($event->slug ?? 'eveniment');

        $date = $event->event_date ?? $event->range_start_date ?? now();
        $dateStr = $date instanceof \DateTimeInterface
            ? $date->format('Y-m-d')
            : (string) $date;

        return "{$slug}-{$dateStr}-participanti";
    }

    /**
     * Filename WITH extension — convenience wrapper around the base for
     * the per-event export path which uses streamDownload directly.
     */
    protected function buildParticipantsFilename(Event $event): string
    {
        return $this->buildParticipantsFilenameBase($event) . '.csv';
    }

    /**
     * Export data to CSV
     */
    protected function exportToCsv(array $rows, string $filename): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM for Excel compatibility
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            if (!empty($rows)) {
                // Headers
                fputcsv($handle, array_keys($rows[0]), ',', '"', '');

                // Data
                foreach ($rows as $row) {
                    fputcsv($handle, array_values($row), ',', '"', '');
                }
            }

            fclose($handle);
        }, $filename . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '.csv"',
        ]);
    }

    /**
     * Export data to XLSX
     */
    protected function exportToXlsx(array $rows, string $filename): \Illuminate\Http\Response
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        if (!empty($rows)) {
            // Headers
            $headers = array_keys($rows[0]);
            $col = 1;
            foreach ($headers as $header) {
                $sheet->setCellValue([$col, 1], $header);
                $sheet->getStyle([$col, 1])->getFont()->setBold(true);
                $col++;
            }

            // Data
            $rowNum = 2;
            foreach ($rows as $row) {
                $col = 1;
                foreach ($row as $value) {
                    $sheet->setCellValue([$col, $rowNum], $value);
                    $col++;
                }
                $rowNum++;
            }

            // Auto-size columns
            foreach (range(1, count($headers)) as $col) {
                $sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
            }
        }

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        $tempFile = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer->save($tempFile);

        return response()->download($tempFile, $filename . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Get event statistics
     */
    public function statistics(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $validStatuses = ['paid', 'confirmed', 'completed'];
        $completedOrders = \App\Support\TestPos::excludeOrders($event->orders()->whereIn('status', $validStatuses), 'orders.source');

        // Test POS nu intra in statistici
        $ticketStats = $event->ticketTypes()->get()->reject(fn ($tt) => $tt->isTestPos())->values()->map(function ($tt) use ($event, $validStatuses) {
            $sold = $event->orders()
                ->whereIn('status', $validStatuses)
                ->whereHas('tickets', function ($q) use ($tt) {
                    $q->where('ticket_type_id', $tt->id);
                })
                ->withCount(['tickets' => function ($q) use ($tt) {
                    $q->where('ticket_type_id', $tt->id);
                }])
                ->get()
                ->sum('tickets_count');

            // Revenue from each ticket's own locked-in price. Multiplying the
            // type's *currently configured* price by the sold count revalued
            // past sales whenever a price changed (see SalesBreakdownService,
            // the source of truth used by the report / payout pages).
            $revenue = round((float) $event->tickets()
                ->where('ticket_type_id', $tt->id)
                ->whereHas('order', fn ($q) => $q->whereIn('status', $validStatuses))
                ->sum('price'), 2);

            return [
                'id' => $tt->id,
                'name' => $tt->name,
                'price' => $tt->display_price,
                'quantity' => $tt->quota_total,
                'sold' => $sold,
                'available' => $tt->available_quantity,
                'revenue' => $revenue,
            ];
        });

        $eventName = $this->getLocalizedTitle($event);
        $totalRevenue = (float) $event->total_revenue;

        // Use event's effective commission rate and mode (may be custom per-event or default from organizer)
        $effectiveCommissionRate = $event->getEffectiveCommissionRate();
        $commissionMode = $event->getEffectiveCommissionMode();
        $commissionAmount = round($totalRevenue * $effectiveCommissionRate / 100, 2);

        // Net revenue depends on commission mode:
        // - "added_on_top": commission paid by customer extra, organizer gets full ticket price
        // - "included": commission deducted from ticket price
        $netRevenue = $commissionMode === 'added_on_top'
            ? $totalRevenue
            : round($totalRevenue - $commissionAmount, 2);

        return $this->success([
            'event_id' => $event->id,
            'event_name' => $eventName,
            'summary' => [
                'total_orders' => $completedOrders->count(),
                'total_tickets_sold' => $event->total_tickets_sold,
                'gross_revenue' => $totalRevenue,
                'commission_rate' => $effectiveCommissionRate,
                'commission_mode' => $commissionMode,
                'use_fixed_commission' => (bool) $event->use_fixed_commission,
                'commission_amount' => $commissionAmount,
                'net_revenue' => $netRevenue,
                'views' => $event->views_count ?? 0,
            ],
            'ticket_types' => $ticketStats,
            'sales_by_day' => $completedOrders
                ->selectRaw('DATE(created_at) as date, COUNT(*) as orders, SUM(total) as revenue')
                ->groupBy('date')
                ->orderBy('date')
                ->get(),
        ]);
    }

    /**
     * Get event analytics (comprehensive dashboard data)
     */
    public function analytics(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $period = $request->input('period', '30d');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        // Channel filter: null = all channels (default), or marketplace|whitelabel|embed_widget.
        // When set, every metric is filtered by channel:
        //  - page_views / unique_visitors / traffic_sources / top_locations come
        //    from core_customer_events.channel (string column we added 2026-06-18)
        //  - tickets_sold / chart_tickets / chart_revenue / recent_sales come
        //    from orders.channel (introduced by E6 with values
        //    online/pos_fixed/pos_mobile/embed/partner_app; whitelabel was
        //    appended 2026-06-18 by MarketplaceTrackingController).
        //
        // UI semantics:
        //  - 'marketplace' (default selection) = every channel EXCEPT 'whitelabel'
        //    (POS sales count as marketplace activity for the organizer)
        //  - 'whitelabel'  = only orders.channel = 'whitelabel'
        // The orderChannelClause / trackingChannelClause closures below
        // centralize that translation so every query stays consistent.
        $channel = $request->input('channel');
        if ($channel && !in_array($channel, ['marketplace', 'whitelabel'], true)) {
            $channel = null;
        }
        $orderChannelClause = function ($q) use ($channel) {
            if ($channel === 'whitelabel') {
                $q->where('channel', 'whitelabel');
            } elseif ($channel === 'marketplace') {
                $q->where(fn ($qq) => $qq->where('channel', '!=', 'whitelabel')->orWhereNull('channel'));
            }
        };
        $trackingChannelClause = function ($q) use ($channel) {
            if ($channel === 'whitelabel') {
                $q->where('channel', 'whitelabel');
            } elseif ($channel === 'marketplace') {
                $q->where(fn ($qq) => $qq->where('channel', '!=', 'whitelabel')->orWhereNull('channel'));
            }
        };

        // Determine date range
        $now = now();
        $eventCreatedAt = $event->created_at->startOfDay();

        if ($startDate && $endDate) {
            $rangeStart = Carbon::parse($startDate)->startOfDay();
            $rangeEnd = Carbon::parse($endDate)->endOfDay();
        } else {
            $rangeEnd = $now;
            $rangeStart = match ($period) {
                '7d' => $now->copy()->subDays(7)->startOfDay(),
                '30d' => $now->copy()->subDays(30)->startOfDay(),
                '90d' => $now->copy()->subDays(90)->startOfDay(),
                'all' => $eventCreatedAt,
                default => $now->copy()->subDays(30)->startOfDay(),
            };
        }

        // Limit rangeStart to not be earlier than event creation date
        if ($rangeStart < $eventCreatedAt) {
            $rangeStart = $eventCreatedAt;
        }

        // Valid order statuses for analytics (only truly paid/completed)
        $validStatuses = ['paid', 'completed'];

        // Scoped orders query: only this organizer's marketplace orders.
        // When a channel filter is active, scope by orders.channel too — Purchase
        // events stamp the column when they fire (see MarketplaceTrackingController).
        $scopedOrders = fn () => $event->orders()
            ->where('marketplace_organizer_id', $organizer->id)
            ->whereIn('status', $validStatuses)
            ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q, 'orders.source'))
            ->when($channel, fn ($q) => $orderChannelClause($q));

        // Base query for orders in the range (used for chart data & period comparisons)
        $ordersQuery = $scopedOrders()->whereBetween('created_at', [$rangeStart, $rangeEnd]);

        // Overview metrics — always all-time (not filtered by period)
        $allTimeQuery = $scopedOrders();

        // Per-ticket-type net price (organizer's take per ticket, with commission
        // logic applied by mode). Used below for net revenue and ticket_performance.
        $defaultRate = (float) ($event->commission_rate
            ?? $event->marketplaceOrganizer?->commission_rate
            ?? $event->marketplaceClient?->commission_rate
            ?? 5);
        $defaultMode = $event->commission_mode
            ?? $event->marketplaceOrganizer?->default_commission_mode
            ?? $event->marketplaceClient?->commission_mode
            ?? 'included';
        $netPricePerTicket = function (\App\Models\TicketType $tt) use ($defaultRate, $defaultMode): float {
            $basePriceCents = ((int) ($tt->sale_price_cents ?? 0)) > 0
                ? (int) $tt->sale_price_cents
                : (int) ($tt->price_cents ?? 0);
            $basePrice = $basePriceCents / 100;
            $effective = $tt->getEffectiveCommission($defaultRate, $defaultMode);
            $mode = $effective['mode'];
            // on_top: organizer keeps the full base price (commission is charged on top to the customer)
            // included: organizer keeps base minus the included commission portion
            if (in_array($mode, ['on_top', 'added_on_top'], true)) {
                return $basePrice;
            }
            $commPerTicket = (float) $tt->calculateCommission($basePrice, $defaultRate, $defaultMode);
            return max(0.0, $basePrice - $commPerTicket);
        };
        // Per-ticket commission (platform's share) using the tt's base price.
        $commissionPerTicket = function (\App\Models\TicketType $tt) use ($defaultRate, $defaultMode): float {
            $basePriceCents = ((int) ($tt->sale_price_cents ?? 0)) > 0
                ? (int) $tt->sale_price_cents
                : (int) ($tt->price_cents ?? 0);
            $basePrice = $basePriceCents / 100;
            return (float) $tt->calculateCommission($basePrice, $defaultRate, $defaultMode);
        };

        // Broad valid-ticket filter for this event — includes POS tickets and
        // invitations (which may have no order, and sometimes no event_id
        // either — they're linked only via ticket_type_id). Excludes external
        // imports and cancelled/refunded tickets.
        $eventTicketTypeIds = $event->ticketTypes->pluck('id')->toArray();
        $validEventTicketsQuery = fn () => \App\Models\Ticket::where(function ($q) use ($event, $eventTicketTypeIds) {
                $q->where('event_id', $event->id)
                  ->orWhere('marketplace_event_id', $event->id);
                if (!empty($eventTicketTypeIds)) {
                    $q->orWhereIn('ticket_type_id', $eventTicketTypeIds);
                }
            })
            ->whereIn('status', ['valid', 'used'])
            ->tap(fn ($q) => \App\Support\TestPos::excludeTickets($q, 'tickets.ticket_type_id'))
            ->where(function ($q) {
                $q->whereDoesntHave('order')
                  ->orWhereHas('order', fn ($qq) => $qq->where('source', '!=', 'external_import'));
            })
            // Channel scope: tickets inherit their order's channel.
            //   - null channel: no extra filter (keeps POS / invitations).
            //   - 'marketplace': UI semantics say "POS sales count as marketplace
            //     activity". So we keep tickets WITHOUT an order (POS,
            //     invitations) AND tickets whose order matches the marketplace
            //     channel clause. Previously this branch required an order via
            //     whereHas, silently dropping 3 of 28 tickets for the user.
            //   - 'whitelabel': strict — order must exist with channel='whitelabel'.
            ->when($channel === 'marketplace', fn ($q) => $q->where(function ($q2) use ($orderChannelClause) {
                $q2->whereDoesntHave('order')
                   ->orWhereHas('order', fn ($qq) => $orderChannelClause($qq));
            }))
            ->when($channel === 'whitelabel', fn ($q) => $q->whereHas('order', fn ($qq) => $orderChannelClause($qq)));

        // Valid tickets grouped by ticket_type — used for net revenue and per-type counts
        $validCountsByType = (clone $validEventTicketsQuery())
            ->selectRaw('ticket_type_id, COUNT(*) as cnt')
            ->groupBy('ticket_type_id')
            ->pluck('cnt', 'ticket_type_id');

        // Financial figures come from SalesBreakdownService — the single source
        // of truth already used by the admin "Vânzări" tab, payouts and invoices.
        //
        // The previous implementation valued every valid ticket at its ticket
        // TYPE's *currently configured* price, which silently rewrote history:
        // a presale ticket really sold at 240 was reported at the type's later
        // price of 280. On event 4564 that inflated the organizer's net revenue
        // to 58.000 against 53.060 actually collected (confirmed independently
        // by SUM(orders.total) = 55.713 gross). The service values each ticket
        // at the price locked in at sale time, so the organizer now sees exactly
        // what the platform accounts for.
        $breakdown = app(\App\Services\Marketplace\SalesBreakdownService::class)->build($event);

        $netRevenue = round((float) ($breakdown['total_net'] ?? 0), 2);
        $commissionAmount = round((float) ($breakdown['total_commission'] ?? 0), 2);
        $extrasValid = round((float) ($breakdown['total_extras'] ?? 0), 2);
        $grossRevenue = round((float) ($breakdown['total_revenue'] ?? 0), 2);

        // Per-ticket-type net, keyed by ticket_type_id. per_type can carry more
        // than one row per type (the service splits by unit price), so accumulate.
        // Used by the "Performanță tipuri bilete" table and the daily chart so
        // both add up to net_revenue instead of drifting on configured prices.
        $netByTicketTypeId = [];
        $qtyByTicketTypeId = [];
        foreach (($breakdown['per_type'] ?? []) as $row) {
            $ttId = (int) ($row['ticket_type_id'] ?? 0);
            if (!$ttId) {
                continue;
            }
            $netByTicketTypeId[$ttId] = ($netByTicketTypeId[$ttId] ?? 0) + (float) ($row['net'] ?? 0);
            $qtyByTicketTypeId[$ttId] = ($qtyByTicketTypeId[$ttId] ?? 0) + (int) ($row['qty'] ?? 0);
        }
        // Average realised net per ticket, per type — the daily chart multiplies
        // it by that day's sold count.
        $netPerTicketByTypeId = [];
        foreach ($netByTicketTypeId as $ttId => $net) {
            $q = (int) ($qtyByTicketTypeId[$ttId] ?? 0);
            $netPerTicketByTypeId[$ttId] = $q > 0 ? round($net / $q, 4) : 0.0;
        }

        // Refunds
        $refundsTotal = (float) Order::where('event_id', $event->id)
            ->where('marketplace_organizer_id', $organizer->id)
            ->whereIn('status', ['refunded', 'partially_refunded'])
            ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q, 'orders.source'))
            ->sum('total');

        $totalRevenue = $grossRevenue; // Keep for backwards compat (chart/comparison)
        // Bilete vândute = all valid tickets (online + POS + invitations)
        $ticketsSold = (int) (clone $validEventTicketsQuery())->count();

        // Page views — always read from the canonical core_customer_events
        // table. We used to take a fast path through the denormalized
        // $event->views_count counter when no channel filter was set, but
        // that counter lags behind the real table for some events, which
        // produced the bizarre symptom the user reported: switching the
        // dropdown from "Toate" to "Marketplace" made the views go UP
        // (507 → 1310) — impossible since marketplace ⊆ all. Reading the
        // same source for both branches keeps the count monotonically
        // non-increasing across channel narrowing.
        $pageViewQuery = \App\Models\Platform\CoreCustomerEvent::where(function ($q) use ($event) {
            $q->where('event_id', $event->id)
              ->orWhere('marketplace_event_id', $event->id);
        })->where('event_type', 'page_view');
        if ($channel) {
            $trackingChannelClause($pageViewQuery);
        }
        $pageViews = (int) (clone $pageViewQuery)->count();
        $uniqueVisitors = (int) (clone $pageViewQuery)->distinct()->count('visitor_id');
        $conversionRate = $pageViews > 0 ? round(($ticketsSold / $pageViews) * 100, 2) : 0;

        // Tickets sold today (uses same broad filter as total count)
        $ticketsToday = (int) (clone $validEventTicketsQuery())
            ->whereDate('created_at', today())
            ->count();

        // Sales pace: tickets in the last 7 days and the 7 before, independent of the period
        $ticketsLast7d = (int) (clone $validEventTicketsQuery())
            ->where('created_at', '>=', now()->subDays(7))
            ->count();
        $ticketsPrev7d = (int) (clone $validEventTicketsQuery())
            ->whereBetween('created_at', [now()->subDays(14), now()->subDays(7)])
            ->count();

        // Capacity from ticket types
        $capacity = $event->ticketTypes()->whereRaw(\App\Support\TestPos::notTypeSql('ticket_types'))->sum('quota_total') ?: ($event->capacity ?? 0);

        // Previous period for comparison
        $periodDays = max(1, $rangeStart->diffInDays($rangeEnd));
        $prevStart = $rangeStart->copy()->subDays($periodDays);
        $prevEnd = $rangeStart->copy()->subSecond();

        $prevOrdersQuery = $scopedOrders()
            ->whereBetween('created_at', [$prevStart, $prevEnd]);
        $prevRevenue = (float) $prevOrdersQuery->sum('total');
        $prevTickets = (int) $prevOrdersQuery->withCount('tickets')->get()->sum('tickets_count');

        // Revenue change: handle case where previous period had 0
        if ($prevRevenue > 0) {
            $revenueChange = round((($totalRevenue - $prevRevenue) / $prevRevenue) * 100, 1);
        } elseif ($totalRevenue > 0) {
            $revenueChange = 100.0; // New revenue where there was none
        } else {
            $revenueChange = 0;
        }

        if ($prevTickets > 0) {
            $ticketsChange = round((($ticketsSold - $prevTickets) / $prevTickets) * 100, 1);
        } elseif ($ticketsSold > 0) {
            $ticketsChange = 100.0;
        } else {
            $ticketsChange = 0;
        }

        // Chart data - daily revenue, tickets, and views
        $chartLabels = [];
        $chartRevenue = [];
        $chartTickets = [];
        $chartViews = [];
        $chartRawDates = [];

        // Daily ticket and revenue data
        $dailyData = [];
        $currentDate = $rangeStart->copy();

        // Per-ticket-type net price for the daily revenue loop. Uses the net
        // actually realised per ticket (from SalesBreakdownService) rather than
        // the type's configured price, so the chart adds up to net_revenue.
        $ttNetById = $netPerTicketByTypeId;

        while ($currentDate <= $rangeEnd) {
            $dayStart = $currentDate->copy()->startOfDay();
            $dayEnd = $currentDate->copy()->endOfDay();

            // Daily counts use the SAME broad ticket filter as the overview
            // (includes POS + invitations) so daily totals roll up to Bilete vândute.
            $dayCountsByType = (clone $validEventTicketsQuery())
                ->whereBetween('created_at', [$dayStart, $dayEnd])
                ->selectRaw('ticket_type_id, COUNT(*) as cnt')
                ->groupBy('ticket_type_id')
                ->pluck('cnt', 'ticket_type_id');

            $dayNetRevenue = 0.0;
            $dayTickets = 0;
            foreach ($dayCountsByType as $ttId => $cnt) {
                $net = (float) ($ttNetById[$ttId] ?? 0);
                $dayNetRevenue += $net * (int) $cnt;
                $dayTickets += (int) $cnt;
            }

            $dailyData[] = [
                'label' => $currentDate->format('M d'),
                'date' => $currentDate->format('Y-m-d'),
                'revenue' => round($dayNetRevenue, 2),
                'tickets' => $dayTickets,
            ];

            $currentDate->addDay();
        }

        // Real page views per day (previously the total was spread over days by ticket sales)
        $viewsByDay = [];
        try {
            $viewsByDay = (clone $pageViewQuery)
                ->whereBetween('created_at', [$rangeStart, $rangeEnd])
                ->selectRaw('DATE(created_at) as day, COUNT(*) as cnt')
                ->groupByRaw('DATE(created_at)')
                ->pluck('cnt', 'day')
                ->mapWithKeys(fn ($cnt, $day) => [substr((string) $day, 0, 10) => (int) $cnt])
                ->all();
        } catch (\Throwable $e) {
            \Log::warning('daily views query failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
        }

        foreach ($dailyData as $day) {
            $chartLabels[] = $day['label'];
            $chartRawDates[] = $day['date'];
            $chartRevenue[] = $day['revenue'];
            $chartTickets[] = $day['tickets'];
            $chartViews[] = $viewsByDay[$day['date']] ?? 0;
        }

        // Traffic sources from real tracking data (CoreCustomerEvent)
        $trafficSources = [];
        $trackingQuery = \App\Models\Platform\CoreCustomerEvent::where(function ($q) use ($event) {
            $q->where('event_id', $event->id)
              ->orWhere('marketplace_event_id', $event->id);
        })->whereBetween('created_at', [$rangeStart, $rangeEnd]);
        if ($channel) {
            $trackingChannelClause($trackingQuery);
        }

        if ($trackingQuery->exists()) {
            // Previews opened from the marketplace admin come with the core host as
            // referrer; the operator's browser can still carry an old _fbc cookie.
            $adminHost = preg_replace('/[^a-z0-9.\-]/', '', $this->sourceHost((string) config('app.url')));
            $adminRule = $adminHost !== ''
                ? "WHEN referrer LIKE '%://{$adminHost}/%' OR referrer LIKE '%://{$adminHost}' OR referrer LIKE '%://www.{$adminHost}/%' THEN 'Admin'"
                : '';
            // A page view counts as Facebook only when the visit itself came from
            // Facebook: tracking.js also fills fbclid from the 90-day _fbc cookie,
            // which is kept for purchase attribution.
            $sourceCase = "CASE
                {$adminRule}
                WHEN utm_source IN ('facebook', 'fb')
                    OR referrer LIKE '%facebook.com%' OR referrer LIKE '%://fb.me%'
                    OR (fbclid IS NOT NULL AND (event_type <> 'page_view' OR page_url IS NULL OR page_url LIKE '%fbclid=%'))
                    THEN 'Facebook'
                WHEN gclid IS NOT NULL OR utm_source = 'google' THEN 'Google'
                WHEN utm_source = 'instagram' OR referrer LIKE '%instagram%' THEN 'Instagram'
                WHEN ttclid IS NOT NULL OR utm_source = 'tiktok' THEN 'TikTok'
                WHEN utm_medium = 'email' THEN 'Email'
                WHEN referrer IS NULL OR referrer = '' THEN 'Direct'
                ELSE 'Organic'
            END";

            $trafficSources = (clone $trackingQuery)
                ->selectRaw("{$sourceCase} as source, COUNT(DISTINCT CASE WHEN event_type = 'page_view' THEN visitor_id END) as visitors, SUM(CASE WHEN event_type = 'purchase' THEN event_value ELSE 0 END) as revenue")
                ->groupByRaw($sourceCase)
                ->havingRaw("COUNT(DISTINCT CASE WHEN event_type = 'page_view' THEN visitor_id END) > 0 OR SUM(CASE WHEN event_type = 'purchase' THEN event_value ELSE 0 END) > 0")
                ->orderByDesc('visitors')
                ->get()
                ->toArray();
        }

        // Ticket performance with trend and conversion
        $ticketPerformance = $event->ticketTypes->reject(fn ($tt) => $tt->isTestPos())->values()->map(function ($tt) use ($event, $organizer, $rangeStart, $rangeEnd, $periodDays, $pageViews, $netByTicketTypeId) {
            // Broad filter: all valid/used tickets of this tt. Scoping by
            // ticket_type_id is already event-scoped (tt belongs to the event).
            // No event_id check — invitations sometimes have NULL event_id.
            $ticketQuery = fn () => \App\Models\Ticket::where('ticket_type_id', $tt->id)
                ->whereIn('status', ['valid', 'used'])
                ->where(function ($q) {
                    $q->whereDoesntHave('order')
                      ->orWhereHas('order', fn ($qq) => $qq->where('source', '!=', 'external_import'));
                });

            $sold = (clone $ticketQuery())->count();

            // Revenue = net actually realised for this ticket type (from
            // SalesBreakdownService), so the column sums to net_revenue instead
            // of revaluing past sales at the type's current price.
            $revenue = round((float) ($netByTicketTypeId[$tt->id] ?? 0), 2);

            // Classification flags consumed by the UI to annotate the ticket-type name
            $ttMeta = is_array($tt->meta) ? $tt->meta : [];
            $isInvitation = ($tt->name === 'Invitatie') || (bool) ($ttMeta['is_invitation'] ?? false);
            $isEntryTicket = (bool) $tt->is_entry_ticket;

            // Trend: compare sales in current period vs previous period
            $currentPeriodSold = $ticketQuery()
                ->whereBetween('created_at', [$rangeStart, $rangeEnd])
                ->count();

            $prevPeriodSold = $ticketQuery()
                ->whereBetween('created_at', [
                    $rangeStart->copy()->subDays($periodDays),
                    $rangeStart->copy()->subSecond(),
                ])
                ->count();

            if ($prevPeriodSold > 0) {
                $trend = round((($currentPeriodSold - $prevPeriodSold) / $prevPeriodSold) * 100, 0);
            } elseif ($currentPeriodSold > 0) {
                $trend = 100; // New sales where there were none
            } else {
                $trend = 0;
            }

            // Conversion rate: tickets sold / page views (simplified)
            $convRate = $pageViews > 0 ? round(($sold / $pageViews) * 100, 1) : 0;

            return [
                'name' => $tt->name,
                'price' => $tt->display_price,
                'sold' => $sold,
                'revenue' => $revenue,
                'capacity' => $tt->quota_total,
                'trend' => $trend,
                'conversion_rate' => $convRate,
                'is_entry_ticket' => $isEntryTicket,
                'is_invitation' => $isInvitation,
            ];
        });

        // Top locations — aggregate distinct visitors per country/city from the
        // tracking table. Honors the same channel filter as the rest of the
        // dashboard, so "Whitelabel" only counts visitors that landed on a
        // whitelabel-packaged site. Returns up to 10 buckets ordered by visitors.
        try {
            $topLocations = (clone $trackingQuery)
                ->whereNotNull('country_code')
                ->selectRaw('country_code, city, COUNT(DISTINCT visitor_id) as visitors')
                ->groupBy('country_code', 'city')
                ->orderByDesc('visitors')
                ->limit(10)
                ->get()
                ->map(fn ($row) => [
                    // Aliased to `country` (ISO-2) so the existing
                    // renderGlobeData()/getFlag() in analytics.php picks
                    // it up without a frontend change.
                    'country' => $row->country_code,
                    'country_code' => $row->country_code,
                    'city' => $row->city ?: 'Unknown',
                    'visitors' => (int) $row->visitors,
                ])
                ->toArray();
        } catch (\Throwable $e) {
            \Log::warning('top_locations query failed', ['error' => $e->getMessage()]);
            $topLocations = [];
        }

        // Live visitors: distinct visitors with a page view on this event in the
        // last 5 minutes, independent of the selected period.
        try {
            $liveQuery = \App\Models\Platform\CoreCustomerEvent::where(function ($q) use ($event) {
                $q->where('event_id', $event->id)
                  ->orWhere('marketplace_event_id', $event->id);
            })
                ->where('event_type', \App\Models\Platform\CoreCustomerEvent::TYPE_PAGE_VIEW)
                ->where('created_at', '>=', now()->subMinutes(5));
            if ($channel) {
                $trackingChannelClause($liveQuery);
            }
            $liveVisitors = (int) $liveQuery->distinct()->count('visitor_id');
        } catch (\Throwable $e) {
            \Log::warning('live_visitors query failed', ['error' => $e->getMessage()]);
            $liveVisitors = 0;
        }

        // Recent sales
        // Includes cart orders spanning several events; those show only this event's tickets
        $recentOrders = $this->eventPaidOrders($event, $organizer)
            ->when($channel, fn ($q) => $orderChannelClause($q))
            ->with(['tickets', 'marketplaceCustomer'])
            ->orderBy('orders.created_at', 'desc')
            ->limit(10)
            ->get();
        $recentAmounts = $this->eventOrderAmounts($recentOrders, $event->id);
        $recentSales = $recentOrders->map(function ($order) use ($event, $recentAmounts) {
                $customer = $order->marketplaceCustomer;
                return [
                    'buyer_name' => $customer
                        ? $customer->first_name . ' ' . mb_substr((string) ($customer->last_name ?? ''), 0, 1) . '.'
                        : ($order->customer_name ?? 'Client'),
                    'time_ago' => $order->created_at->diffForHumans(),
                    'amount' => $recentAmounts[$order->id] ?? (float) $order->total,
                    'tickets' => (int) $order->event_id === (int) $event->id
                        ? $order->tickets->count()
                        : $order->tickets->filter(fn ($t) => (int) $t->event_id === (int) $event->id || (int) $t->marketplace_event_id === (int) $event->id)->count(),
                ];
            });

        $eventName = $this->getLocalizedTitle($event);

        // Calculate days until event
        $eventDate = $this->getStartsAt($event);
        $daysUntil = null;
        if ($eventDate) {
            $eventDateTime = Carbon::parse($eventDate);
            $daysUntil = (int) now()->startOfDay()->diffInDays($eventDateTime->startOfDay(), false);
        }

        return $this->success([
            'event' => [
                'id' => $event->id,
                'title' => $eventName,
                'starts_at' => $this->getStartsAt($event),
                'date' => $this->getStartsAt($event),
                'venue' => $event->venue?->name ?? null,
                'venue_city' => $event->venue?->city ?? $event->marketplaceCity?->name ?? null,
                'image' => $this->getStorageUrl($event->poster_url),
                'is_cancelled' => $event->is_cancelled,
                'is_sold_out' => $event->is_sold_out ?? false,
                'days_until' => $daysUntil,
                'created_at' => $event->created_at?->toIso8601String(),
                'ends_at' => $event->event_end_date ? Carbon::parse($event->event_end_date)->toIso8601String() : null,
            ],
            'overview' => [
                'total_revenue' => $netRevenue,
                'gross_revenue' => $grossRevenue,
                'net_revenue' => $netRevenue,
                'commission_amount' => $commissionAmount,
                'refunds_total' => $refundsTotal,
                'tickets_sold' => $ticketsSold,
                'tickets_today' => $ticketsToday,
                'tickets_last_7d' => $ticketsLast7d,
                'tickets_prev_7d' => $ticketsPrev7d,
                'capacity' => $capacity,
                'page_views' => $pageViews,
                'unique_visitors' => $uniqueVisitors,
                'live_visitors' => $liveVisitors,
                'conversion_rate' => $conversionRate,
                'revenue_change' => $revenueChange,
                'tickets_change' => $ticketsChange,
                'views_change' => 0,
                'days_until' => $daysUntil,
                'commission_rate' => $event->getEffectiveCommissionRate(),
                'commission_mode' => $event->getEffectiveCommissionMode(),
                'use_fixed_commission' => (bool) $event->use_fixed_commission,
                // marketplace VAT on its commission (0 = none): on-top paid by the customer,
                // included invoiced to the organizer with this VAT
                'commission_vat_rate' => (float) ($event->marketplaceClient?->vatRate() ?? 0),
            ],
            'chart' => [
                'labels' => $chartLabels,
                'raw_dates' => $chartRawDates,
                'revenue' => $chartRevenue,
                'tickets' => $chartTickets,
                'views' => $chartViews,
            ],
            'traffic_sources' => $trafficSources,
            'ticket_performance' => $ticketPerformance,
            'top_locations' => $topLocations,
            'recent_sales' => $recentSales,
        ]);
    }

    /**
     * Entry links and referrer sites for one event: the first page view (with a URL)
     * of every tracking session on the event, grouped by exact link (parameters
     * sorted, click-id values masked) and by referrer domain, plus the paid orders
     * whose purchase event belongs to a session (only orders whose thank-you page
     * loaded can be attributed).
     */
    public function analyticsSources(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $period = $request->input('period', '30d');
        $channel = $request->input('channel');
        if ($channel && !in_array($channel, ['marketplace', 'whitelabel'], true)) {
            $channel = null;
        }
        $channelClause = function ($q) use ($channel) {
            if ($channel === 'whitelabel') {
                $q->where('channel', 'whitelabel');
            } elseif ($channel === 'marketplace') {
                $q->where(fn ($qq) => $qq->where('channel', '!=', 'whitelabel')->orWhereNull('channel'));
            }
        };

        $now = now();
        $eventCreatedAt = $event->created_at->copy()->startOfDay();
        if ($request->input('start_date') && $request->input('end_date')) {
            $rangeStart = Carbon::parse($request->input('start_date'))->startOfDay();
            $rangeEnd = Carbon::parse($request->input('end_date'))->endOfDay();
        } else {
            $rangeEnd = $now;
            $rangeStart = match ($period) {
                '7d' => $now->copy()->subDays(7)->startOfDay(),
                '90d' => $now->copy()->subDays(90)->startOfDay(),
                'all' => $eventCreatedAt,
                default => $now->copy()->subDays(30)->startOfDay(),
            };
        }
        if ($rangeStart < $eventCreatedAt) {
            $rangeStart = $eventCreatedAt;
        }

        $trackingModel = \App\Models\Platform\CoreCustomerEvent::class;
        $sessionLimit = 50000;

        $entries = collect();
        try {
            $entryQuery = $trackingModel::query()
                ->where(fn ($q) => $q->where('event_id', $event->id)->orWhere('marketplace_event_id', $event->id))
                ->where('event_type', $trackingModel::TYPE_PAGE_VIEW)
                ->whereNotNull('session_id')
                ->whereNotNull('page_url')
                ->whereBetween('created_at', [$rangeStart, $rangeEnd]);
            if ($channel) {
                $channelClause($entryQuery);
            }
            $entries = $entryQuery
                ->selectRaw('DISTINCT ON (session_id) session_id, visitor_id, page_url, referrer, created_at')
                ->orderBy('session_id')
                ->orderBy('created_at')
                ->limit($sessionLimit)
                ->get()
                ->keyBy('session_id');
        } catch (\Throwable $e) {
            \Log::warning('analytics sources: entry query failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
        }

        $orders = collect();
        try {
            $orders = $this->eventPaidOrders($event, $organizer)
                ->whereBetween('orders.created_at', [$rangeStart, $rangeEnd])
                ->when($channel, fn ($q) => $channelClause($q))
                ->get(['orders.id', 'orders.total', 'orders.event_id']);
        } catch (\Throwable $e) {
            \Log::warning('analytics sources: orders query failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
        }

        $orderAmounts = $this->eventOrderAmounts($orders, $event->id);

        // Every purchase row of an order: one is written by the server when the
        // order is paid (its session has no page views), one by the thank-you page.
        $orderPurchases = [];
        foreach ($orders->pluck('id')->chunk(1000) as $chunk) {
            try {
                $trackingModel::query()
                    ->whereIn('order_id', $chunk->all())
                    ->where('event_type', $trackingModel::TYPE_PURCHASE)
                    ->orderBy('created_at')
                    ->get(['order_id', 'session_id', 'visitor_id', 'created_at'])
                    ->each(function ($row) use (&$orderPurchases) {
                        $orderPurchases[$row->order_id][] = $row;
                    });
            } catch (\Throwable $e) {
                \Log::warning('analytics sources: purchase lookup failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
            }
        }

        $entriesByVisitor = [];
        foreach ($entries as $row) {
            if ($row->visitor_id) {
                $entriesByVisitor[$row->visitor_id][] = $row;
            }
        }

        // Sessions that bought but whose first event page view is outside the range:
        // used for attribution only, not counted as visits.
        $orderEntries = [];
        $purchaseSessions = [];
        foreach ($orderPurchases as $rows) {
            foreach ($rows as $p) {
                if ($p->session_id) {
                    $purchaseSessions[] = $p->session_id;
                }
            }
        }
        $missingSessions = array_values(array_diff(array_unique($purchaseSessions), $entries->keys()->all()));
        foreach (array_chunk($missingSessions, 1000) as $chunk) {
            try {
                $trackingModel::query()
                    ->whereIn('session_id', $chunk)
                    ->where('event_type', $trackingModel::TYPE_PAGE_VIEW)
                    ->whereNotNull('page_url')
                    ->selectRaw('DISTINCT ON (session_id) session_id, visitor_id, page_url, referrer, created_at')
                    ->orderBy('session_id')
                    ->orderBy('created_at')
                    ->get()
                    ->each(function ($row) use (&$orderEntries) {
                        $orderEntries[$row->session_id] = $row;
                    });
            } catch (\Throwable $e) {
                \Log::warning('analytics sources: order session lookup failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
            }
        }

        $marketplaceHost = $this->sourceHost((string) ($organizer->marketplaceClient?->domain ?? ''));
        $links = [];
        $domains = [];
        $empty = ['sessions' => 0, 'visitors' => [], 'orders' => 0, 'revenue' => 0.0];

        foreach ($entries as $row) {
            $link = $this->sourceLink($row->page_url);
            if ($link) {
                $links[$link['key']] ??= $link + $empty;
                $links[$link['key']]['sessions']++;
                if ($row->visitor_id) {
                    $links[$link['key']]['visitors'][$row->visitor_id] = true;
                }
            }
            $domain = $this->sourceDomain($row->referrer, $marketplaceHost);
            $domains[$domain] ??= ['domain' => $domain] + $empty;
            $domains[$domain]['sessions']++;
            if ($row->visitor_id) {
                $domains[$domain]['visitors'][$row->visitor_id] = true;
            }
        }

        $attributed = 0;
        $attributedRevenue = 0.0;
        foreach ($orders as $order) {
            // Entry of the buying session; else the buyer's latest visit to the event
            // before the purchase; else the first page of the buying session.
            $purchases = $orderPurchases[$order->id] ?? [];
            $row = null;
            foreach ($purchases as $p) {
                if ($p->session_id && $entries->has($p->session_id)) {
                    $row = $entries->get($p->session_id);
                    break;
                }
            }
            if (!$row) {
                foreach ($purchases as $p) {
                    foreach ($entriesByVisitor[$p->visitor_id] ?? [] as $candidate) {
                        if ($candidate->created_at <= $p->created_at && (!$row || $candidate->created_at > $row->created_at)) {
                            $row = $candidate;
                        }
                    }
                }
            }
            if (!$row) {
                foreach ($purchases as $p) {
                    if ($p->session_id && isset($orderEntries[$p->session_id])) {
                        $row = $orderEntries[$p->session_id];
                        break;
                    }
                }
            }
            if (!$row) {
                continue;
            }
            $amount = $orderAmounts[$order->id] ?? (float) $order->total;
            $attributed++;
            $attributedRevenue += $amount;

            $link = $this->sourceLink($row->page_url);
            if ($link) {
                $links[$link['key']] ??= $link + $empty;
                $links[$link['key']]['orders']++;
                $links[$link['key']]['revenue'] += $amount;
            }
            $domain = $this->sourceDomain($row->referrer, $marketplaceHost);
            $domains[$domain] ??= ['domain' => $domain] + $empty;
            $domains[$domain]['orders']++;
            $domains[$domain]['revenue'] += $amount;
        }

        $finish = function (array $bucket): array {
            $rows = array_map(function (array $r) {
                $r['visitors'] = count($r['visitors']);
                $r['revenue'] = round($r['revenue'], 2);
                return $r;
            }, array_values($bucket));
            usort($rows, fn ($a, $b) => [$b['sessions'], $b['orders']] <=> [$a['sessions'], $a['orders']]);
            return array_slice($rows, 0, 200);
        };

        return $this->success([
            'links' => $finish($links),
            'domains' => $finish($domains),
            'totals' => [
                'sessions' => $entries->count(),
                'orders' => $orders->count(),
                'orders_attributed' => $attributed,
                'revenue' => round(array_sum($orderAmounts), 2),
                'revenue_attributed' => round($attributedRevenue, 2),
            ],
            'truncated' => $entries->count() >= $sessionLimit,
            'range' => ['start' => $rangeStart->toIso8601String(), 'end' => $rangeEnd->toIso8601String()],
        ]);
    }

    /**
     * Funnel, abandoned carts, devices and the day/hour map for one event, from the
     * tracking table (plus paid orders for the sales map). Same period and channel
     * filters as the main analytics endpoint. Funnel steps only count visitors who
     * viewed the event page in the period.
     */
    public function analyticsInsights(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $period = $request->input('period', '30d');
        $channel = $request->input('channel');
        if ($channel && !in_array($channel, ['marketplace', 'whitelabel'], true)) {
            $channel = null;
        }
        $channelClause = function ($q) use ($channel) {
            if ($channel === 'whitelabel') {
                $q->where('channel', 'whitelabel');
            } elseif ($channel === 'marketplace') {
                $q->where(fn ($qq) => $qq->where('channel', '!=', 'whitelabel')->orWhereNull('channel'));
            }
        };

        $now = now();
        $eventCreatedAt = $event->created_at->copy()->startOfDay();
        if ($request->input('start_date') && $request->input('end_date')) {
            $rangeStart = Carbon::parse($request->input('start_date'))->startOfDay();
            $rangeEnd = Carbon::parse($request->input('end_date'))->endOfDay();
        } else {
            $rangeEnd = $now;
            $rangeStart = match ($period) {
                '7d' => $now->copy()->subDays(7)->startOfDay(),
                '90d' => $now->copy()->subDays(90)->startOfDay(),
                'all' => $eventCreatedAt,
                default => $now->copy()->subDays(30)->startOfDay(),
            };
        }
        if ($rangeStart < $eventCreatedAt) {
            $rangeStart = $eventCreatedAt;
        }

        $trackingModel = \App\Models\Platform\CoreCustomerEvent::class;
        $tracking = function () use ($trackingModel, $event, $rangeStart, $rangeEnd, $channel, $channelClause) {
            $q = $trackingModel::query()
                ->where(fn ($w) => $w->where('event_id', $event->id)->orWhere('marketplace_event_id', $event->id))
                ->whereBetween('created_at', [$rangeStart, $rangeEnd]);
            if ($channel) {
                $channelClause($q);
            }
            return $q;
        };

        $paidOrders = $this->eventPaidOrders($event, $organizer)
            ->whereBetween('orders.created_at', [$rangeStart, $rangeEnd])
            ->when($channel, fn ($q) => $channelClause($q));
        $paidOrdersCount = 0;
        try {
            $paidOrdersCount = (clone $paidOrders)->count();
        } catch (\Throwable $e) {
            \Log::warning('analytics insights: orders count failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
        }

        // One row per visitor with a flag per funnel step, then summed per device.
        // Cart value of a visitor = the largest cart total seen (cart / checkout /
        // payment step), or the sum of their add-to-cart values when none was seen.
        $devices = [];
        try {
            $perVisitor = $tracking()
                ->whereNotNull('visitor_id')
                ->whereIn('event_type', ['page_view', 'add_to_cart', 'view_cart', 'begin_checkout', 'add_payment_info'])
                ->selectRaw("visitor_id,
                    MAX(CASE WHEN event_type = 'page_view' THEN device_type END) as device,
                    MAX(CASE WHEN event_type = 'page_view' THEN 1 ELSE 0 END) as s_view,
                    MAX(CASE WHEN event_type = 'add_to_cart' THEN 1 ELSE 0 END) as s_cart,
                    MAX(CASE WHEN event_type = 'begin_checkout' THEN 1 ELSE 0 END) as s_checkout,
                    MAX(CASE WHEN event_type = 'add_payment_info' THEN 1 ELSE 0 END) as s_payment,
                    MAX(CASE WHEN event_type IN ('view_cart', 'begin_checkout', 'add_payment_info') THEN event_value END) as cart_total,
                    SUM(CASE WHEN event_type = 'add_to_cart' THEN event_value ELSE 0 END) as cart_adds")
                ->groupBy('visitor_id');

            // Buyers = visitors on a purchase row of one of this event's paid orders. The
            // purchase rows themselves often carry no event id (thank-you page, server).
            // One buyer per order: the thank-you page row (it has a device) wins over the
            // server row, whose visitor id can differ.
            $buyerPerOrder = $trackingModel::query()
                ->toBase()
                ->selectRaw('DISTINCT ON (order_id) order_id, visitor_id')
                ->where('event_type', $trackingModel::TYPE_PURCHASE)
                ->whereNotNull('visitor_id')
                ->whereIn('order_id', (clone $paidOrders)->select('orders.id')->toBase())
                ->orderBy('order_id')
                ->orderByRaw('(device_type IS NULL)')
                ->orderBy('created_at');
            $buyers = \Illuminate\Support\Facades\DB::query()
                ->fromSub($buyerPerOrder, 'po')
                ->select('po.visitor_id')
                ->distinct();

            // A buyer went through cart, checkout and payment even when the event
            // for that step was lost (the payment step leaves for the card processor).
            $bought = 'CASE WHEN b.visitor_id IS NOT NULL THEN 1 ELSE 0 END';
            $devices = \Illuminate\Support\Facades\DB::query()
                ->fromSub($perVisitor, 'v')
                ->leftJoinSub($buyers, 'b', 'b.visitor_id', '=', 'v.visitor_id')
                ->where('v.s_view', 1)
                ->selectRaw("COALESCE(v.device, 'unknown') as device,
                    COUNT(*) as visitors,
                    SUM(GREATEST(v.s_cart, {$bought})) as cart,
                    SUM(GREATEST(v.s_checkout, {$bought})) as checkout,
                    SUM(GREATEST(v.s_payment, {$bought})) as payment,
                    SUM({$bought}) as purchase,
                    SUM(CASE WHEN v.s_cart = 1 AND {$bought} = 0 THEN 1 ELSE 0 END) as abandoned,
                    SUM(CASE WHEN v.s_cart = 1 AND {$bought} = 0 THEN COALESCE(v.cart_total, v.cart_adds, 0) ELSE 0 END) as abandoned_value")
                ->groupByRaw("COALESCE(v.device, 'unknown')")
                ->get()
                ->map(fn ($r) => [
                    'device' => (string) $r->device,
                    'visitors' => (int) $r->visitors,
                    'cart' => (int) $r->cart,
                    'checkout' => (int) $r->checkout,
                    'payment' => (int) $r->payment,
                    'purchase' => (int) $r->purchase,
                    'abandoned' => (int) $r->abandoned,
                    'abandoned_value' => round((float) $r->abandoned_value, 2),
                ])
                ->sortByDesc('visitors')
                ->values()
                ->all();
        } catch (\Throwable $e) {
            \Log::warning('analytics insights: funnel query failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
        }

        $sum = fn (string $key) => array_sum(array_column($devices, $key));

        // Day of week (1 = Monday) x hour, in Romanian local time. Timestamps are stored in UTC.
        $grid = function ($query, string $column): array {
            $local = "(({$column} AT TIME ZONE 'UTC') AT TIME ZONE 'Europe/Bucharest')";
            $cells = [];
            foreach ($query->selectRaw("EXTRACT(ISODOW FROM {$local})::int as d, EXTRACT(HOUR FROM {$local})::int as h, COUNT(*) as c")
                ->groupByRaw('1, 2')
                ->get() as $row) {
                $cells[] = [(int) $row->d, (int) $row->h, (int) $row->c];
            }
            return $cells;
        };

        $viewsGrid = [];
        try {
            $viewsGrid = $grid($tracking()->where('event_type', $trackingModel::TYPE_PAGE_VIEW)->toBase(), 'created_at');
        } catch (\Throwable $e) {
            \Log::warning('analytics insights: views grid failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
        }

        $ordersGrid = [];
        try {
            $ordersQuery = (clone $paidOrders)->toBase();
            $ordersQuery->orders = null;
            $ordersGrid = $grid($ordersQuery, 'orders.created_at');
        } catch (\Throwable $e) {
            \Log::warning('analytics insights: orders grid failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
        }

        return $this->success([
            'funnel' => [
                ['step' => 'view', 'visitors' => $sum('visitors')],
                ['step' => 'cart', 'visitors' => $sum('cart')],
                ['step' => 'checkout', 'visitors' => $sum('checkout')],
                ['step' => 'payment', 'visitors' => $sum('payment')],
                ['step' => 'purchase', 'visitors' => $sum('purchase')],
            ],
            'orders' => $paidOrdersCount,
            'abandoned' => [
                'visitors' => $sum('abandoned'),
                'value' => round((float) $sum('abandoned_value'), 2),
            ],
            'devices' => $devices,
            'heatmap' => [
                'views' => $viewsGrid,
                'orders' => $ordersGrid,
            ],
        ]);
    }

    /**
     * Paid orders that hold tickets of this event: the event's own orders plus
     * cart orders spanning several events (those have orders.event_id NULL).
     */
    private function eventPaidOrders(Event $event, $organizer): \Illuminate\Database\Eloquent\Builder
    {
        return Order::query()
            ->whereIn('orders.status', ['paid', 'completed'])
            ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q, 'orders.source'))
            ->where(function ($q) use ($event, $organizer) {
                $q->where(fn ($qq) => $qq->where('orders.event_id', $event->id)->where('orders.marketplace_organizer_id', $organizer->id))
                    ->orWhereExists(fn ($t) => $t->selectRaw('1')
                        ->from('tickets')
                        ->whereColumn('tickets.order_id', 'orders.id')
                        ->where(fn ($w) => $w->where('tickets.event_id', $event->id)->orWhere('tickets.marketplace_event_id', $event->id)));
            });
    }

    /**
     * Value of each order for this event: the order total for the event's own
     * orders, the price of this event's tickets for orders spanning several events.
     */
    private function eventOrderAmounts($orders, int $eventId): array
    {
        $amounts = [];
        $mixed = [];
        foreach ($orders as $order) {
            if ((int) $order->event_id === $eventId) {
                $amounts[$order->id] = (float) $order->total;
            } else {
                $mixed[] = $order->id;
                $amounts[$order->id] = 0.0;
            }
        }
        foreach (array_chunk($mixed, 1000) as $chunk) {
            \Illuminate\Support\Facades\DB::table('tickets')
                ->whereIn('order_id', $chunk)
                ->where(fn ($w) => $w->where('event_id', $eventId)->orWhere('marketplace_event_id', $eventId))
                ->selectRaw('order_id, SUM(COALESCE(price, 0)) as amount')
                ->groupBy('order_id')
                ->get()
                ->each(function ($r) use (&$amounts) {
                    $amounts[$r->order_id] = (float) $r->amount;
                });
        }

        return $amounts;
    }

    private function sourceHost(string $value): string
    {
        if ($value === '') {
            return '';
        }
        $host = parse_url(str_contains($value, '://') ? $value : 'https://' . $value, PHP_URL_HOST) ?: '';

        return strtolower((string) preg_replace('/^www\./i', '', $host));
    }

    /**
     * Entry link with its parameters, sorted, click-id values masked so one ad
     * does not split into a row per click.
     */
    private function sourceLink(?string $url): ?array
    {
        if (!$url) {
            return null;
        }
        $parts = parse_url($url);
        if (!$parts || empty($parts['host'])) {
            return null;
        }

        $host = strtolower((string) preg_replace('/^www\./i', '', $parts['host']));
        $path = $parts['path'] ?? '/';
        parse_str($parts['query'] ?? '', $query);

        $clickIds = ['fbclid', 'gclid', 'gbraid', 'wbraid', 'dclid', 'msclkid', 'ttclid', 'twclid', 'li_fat_id', 'igshid', '_gl', 'mc_eid', 'epik', 'srsltid'];
        $params = [];
        $copyParams = [];
        foreach ($query as $name => $value) {
            $name = (string) $name;
            if (in_array(strtolower($name), $clickIds, true)) {
                $params[$name] = '…';
                continue;
            }
            $value = is_array($value) ? implode(',', array_filter($value, 'is_scalar')) : (string) $value;
            $params[$name] = mb_substr($value, 0, 300);
            $copyParams[$name] = $params[$name];
        }
        ksort($params);
        ksort($copyParams);

        $pairs = [];
        foreach ($params as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }

        return [
            'key' => mb_substr($host . $path . ($pairs ? '?' . implode('&', $pairs) : ''), 0, 2048),
            'host' => $host,
            'path' => $path,
            'params' => $params,
            'url' => 'https://' . $host . $path . ($copyParams ? '?' . http_build_query($copyParams) : ''),
        ];
    }

    private function sourceDomain(?string $referrer, string $marketplaceHost): string
    {
        $host = $referrer ? $this->sourceHost($referrer) : '';
        if ($host === '') {
            return '(direct)';
        }
        if ($marketplaceHost !== '' && ($host === $marketplaceHost || str_ends_with($host, '.' . $marketplaceHost))) {
            return '(internal)';
        }
        if ($host === $this->sourceHost((string) config('app.url'))) {
            return '(admin)';
        }

        return $host;
    }

    /**
     * Per-staff-member sales report for a single event.
     * Aggregates orders attributed to each POS operator (via
     * order.meta.sold_by) and the residual "Online" bucket for sales that
     * came through the public marketplace without a sold_by tag. Each
     * bucket carries: order count, ticket count, gross revenue, payment
     * method split (cash / card / online), and per-ticket-type breakdown.
     */
    public function staffReport(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->with('ticketTypes:id,name,event_id')
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $validStatuses = ['paid', 'confirmed', 'completed'];

        // Pull all qualifying orders + their tickets in one shot. We then
        // do the bucketing in PHP because grouping by a JSON path AND
        // joining ticket_types in SQL is awkward across drivers — and the
        // dataset is bounded by 1 event's order count (rarely > a few
        // thousand even on the biggest organizers).
        $orders = \App\Models\Order::query()
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->whereIn('status', $validStatuses)
            ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q, 'orders.source'))
            ->whereHas('tickets', fn ($q) => $q->where('event_id', $eventId))
            ->with([
                'tickets' => function ($q) use ($eventId) {
                    // Test POS nu intra in raport
                    $q->where('event_id', $eventId)
                        ->whereIn('status', ['valid', 'used'])
                        ->tap(fn ($qq) => \App\Support\TestPos::excludeTickets($qq, 'tickets.ticket_type_id'))
                        ->with('ticketType:id,name');
                },
            ])
            ->orderBy('created_at')
            ->get();

        // Pre-cache User + TeamMember lookups for per-individual labels.
        // Three possible meta keys captured on past + future orders:
        //   - meta.team_member_id (organizer POS, set by OrdersController
        //     from the Sanctum token name "team-member-{id}")
        //   - meta.venue_owner_user_id (venue_owner POS — links to User)
        //   - meta.sold_by (string label, fallback only)
        // We bulk-fetch both tables once to avoid N+1 in the loop.
        $venueOwnerUserIds = $orders
            ->pluck('meta.venue_owner_user_id')
            ->filter()
            ->unique()
            ->map(fn ($v) => (int) $v)
            ->all();
        $userById = !empty($venueOwnerUserIds)
            ? \App\Models\User::whereIn('id', $venueOwnerUserIds)
                ->get(['id', 'name', 'first_name', 'last_name', 'email'])
                ->keyBy('id')
            : collect();

        $teamMemberIds = $orders
            ->pluck('meta.team_member_id')
            ->filter()
            ->unique()
            ->map(fn ($v) => (int) $v)
            ->all();
        $teamMemberById = !empty($teamMemberIds)
            ? \App\Models\MarketplaceOrganizerTeamMember::whereIn('id', $teamMemberIds)
                ->get(['id', 'name', 'email'])
                ->keyBy('id')
            : collect();

        $buckets = []; // keyed by operator label
        $totals = [
            'orders' => 0,
            'tickets' => 0,
            'revenue' => 0.0,
            'cash' => 0.0,
            'card' => 0.0,
            'online' => 0.0,
        ];
        $ticketTypeTotals = []; // [tt_id => ['name'=>..,'count'=>..,'amount'=>..]]

        foreach ($orders as $order) {
            $tickets = $order->tickets;
            if ($tickets->isEmpty()) continue;

            $meta = is_array($order->meta) ? $order->meta : [];
            $soldBy = trim((string) ($meta['sold_by'] ?? ''));
            $source = $order->source ?? 'marketplace';

            // Operator label resolution (most specific → least specific):
            //   1. meta.team_member_id (organizer POS) → look up team member
            //      name in marketplace_organizer_team_members.
            //   2. meta.venue_owner_user_id (venue-owner POS) → look up User.
            //   3. meta.sold_by — whatever string the mobile app passed.
            //   4. fallback "Online" for non-POS sales.
            $teamMemberId = isset($meta['team_member_id'])
                ? (int) $meta['team_member_id']
                : null;
            $venueOwnerUserId = isset($meta['venue_owner_user_id'])
                ? (int) $meta['venue_owner_user_id']
                : null;
            $label = null;
            if ($teamMemberId && isset($teamMemberById[$teamMemberId])) {
                $tm = $teamMemberById[$teamMemberId];
                $tmName = trim((string) ($tm->name ?? ''));
                if ($tmName === '') $tmName = (string) ($tm->email ?? '');
                $label = $tmName !== '' ? $tmName : null;
            }
            if (!$label && $venueOwnerUserId && isset($userById[$venueOwnerUserId])) {
                $u = $userById[$venueOwnerUserId];
                $userName = trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? ''));
                if ($userName === '') $userName = $u->name ?? $u->email ?? '';
                $label = $userName !== '' ? $userName : null;
            }
            if (!$label) $label = $soldBy !== '' ? $soldBy : 'Online';

            // Source identifies *where* the sale came from. This is the only
            // signal we can trust:
            //   - 'venue_owner_pos' / 'pos_app' → physical POS (cash or card)
            //   - everything else (marketplace / null) → public website sale
            //     paid via Netopia (counted as online, regardless of which
            //     card the customer used).
            $isPos = in_array($source, ['pos_app', 'venue_owner_pos', 'pos'], true);

            // Payment method bucket for the staff report:
            //   - Online (public marketplace orders): always 'online'.
            //   - POS orders: distinguish cash vs card via meta or via the
            //     customer_name pattern set by the controllers
            //     ("POS Numerar" → cash, "POS Card" → card). meta.payment_method
            //     is also checked in case future POS code writes it.
            //   - POS default → 'cash' (matches venue_owner_pos controller
            //     default when no flag is passed).
            $paymentBucket = 'online';
            if ($isPos) {
                $payMeta = strtolower((string) ($meta['payment_method'] ?? ''));
                $custName = strtolower((string) ($order->customer_name ?? ''));
                if ($payMeta === 'cash' || str_contains($custName, 'numerar')) {
                    $paymentBucket = 'cash';
                } elseif (in_array($payMeta, ['card', 'tap'], true)
                    || str_contains($custName, 'card')
                ) {
                    $paymentBucket = 'card';
                } else {
                    // No explicit signal; the controller default for cash
                    // POS is cash, so attribute it there. Wrong attribution
                    // can be cleaned up later by the POS app storing
                    // meta.payment_method explicitly.
                    $paymentBucket = 'cash';
                }
            }

            $orderTicketRevenue = (float) $tickets->sum('price');

            if (!isset($buckets[$label])) {
                $buckets[$label] = [
                    'name' => $label,
                    'is_online' => !$isPos,
                    'orders' => 0,
                    'tickets' => 0,
                    'revenue' => 0.0,
                    'cash' => 0.0,
                    'card' => 0.0,
                    'online' => 0.0,
                    'ticket_types' => [],
                    'first_sale_at' => null,
                    'last_sale_at' => null,
                ];
            }
            $bucket =& $buckets[$label];
            $bucket['orders'] += 1;
            $bucket['tickets'] += $tickets->count();
            $bucket['revenue'] += $orderTicketRevenue;
            $bucket[$paymentBucket] += $orderTicketRevenue;

            $ts = $order->paid_at ?? $order->created_at;
            $tsIso = $ts?->toIso8601String();
            if ($tsIso) {
                if (!$bucket['first_sale_at'] || $tsIso < $bucket['first_sale_at']) {
                    $bucket['first_sale_at'] = $tsIso;
                }
                if (!$bucket['last_sale_at'] || $tsIso > $bucket['last_sale_at']) {
                    $bucket['last_sale_at'] = $tsIso;
                }
            }

            foreach ($tickets as $t) {
                $ttId = $t->ticket_type_id ?? 0;
                $ttName = is_array($t->ticketType?->name)
                    ? ($t->ticketType->name['ro']
                        ?? $t->ticketType->name['en']
                        ?? reset($t->ticketType->name)
                        ?? '—')
                    : ($t->ticketType?->name ?? '—');

                if (!isset($bucket['ticket_types'][$ttId])) {
                    $bucket['ticket_types'][$ttId] = [
                        'id' => $ttId,
                        'name' => $ttName,
                        'count' => 0,
                        'amount' => 0.0,
                    ];
                }
                $bucket['ticket_types'][$ttId]['count'] += 1;
                $bucket['ticket_types'][$ttId]['amount'] += (float) ($t->price ?? 0);

                if (!isset($ticketTypeTotals[$ttId])) {
                    $ticketTypeTotals[$ttId] = [
                        'id' => $ttId,
                        'name' => $ttName,
                        'count' => 0,
                        'amount' => 0.0,
                    ];
                }
                $ticketTypeTotals[$ttId]['count'] += 1;
                $ticketTypeTotals[$ttId]['amount'] += (float) ($t->price ?? 0);
            }
            unset($bucket);

            $totals['orders'] += 1;
            $totals['tickets'] += $tickets->count();
            $totals['revenue'] += $orderTicketRevenue;
            $totals[$paymentBucket] += $orderTicketRevenue;
        }

        // ── Standalone invitations (no marketplace order) ──
        // The InviteBatch flow creates Ticket rows with order_id = null for
        // every invitation. They don't fit any staff member's bucket — but
        // they should still appear in the report so totals match the events
        // dashboard. Group them by emitter: batches with
        // marketplace_organizer_id are issued by the organizer's own admin
        // ("Invitații – organizator"); batches without are issued by the
        // marketplace operator ("Invitații – admin marketplace").
        $standaloneTickets = \App\Models\Ticket::query()
            ->where('event_id', $eventId)
            ->whereNull('order_id')
            ->whereIn('status', ['valid', 'used'])
            ->where('meta->is_invitation', true)
            ->with('ticketType:id,name')
            ->get(['id', 'ticket_type_id', 'price', 'meta', 'created_at']);

        if ($standaloneTickets->isNotEmpty()) {
            $batchIds = $standaloneTickets
                ->pluck('meta.invite_batch_id')
                ->filter()
                ->unique()
                ->map(fn ($v) => (int) $v)
                ->all();
            $batchById = !empty($batchIds)
                ? \App\Models\InviteBatch::whereIn('id', $batchIds)
                    ->get(['id', 'marketplace_organizer_id'])
                    ->keyBy('id')
                : collect();

            foreach ($standaloneTickets as $t) {
                $batchId = isset($t->meta['invite_batch_id'])
                    ? (int) $t->meta['invite_batch_id']
                    : null;
                $batch = $batchId ? ($batchById[$batchId] ?? null) : null;
                $isOrganizerInvite = $batch && $batch->marketplace_organizer_id;
                $label = $isOrganizerInvite
                    ? 'Invitații – organizator'
                    : 'Invitații – admin marketplace';

                if (!isset($buckets[$label])) {
                    $buckets[$label] = [
                        'name' => $label,
                        'is_online' => false,
                        'is_invitation_bucket' => true,
                        'orders' => 0,
                        'tickets' => 0,
                        'revenue' => 0.0,
                        'cash' => 0.0,
                        'card' => 0.0,
                        'online' => 0.0,
                        'ticket_types' => [],
                        'first_sale_at' => null,
                        'last_sale_at' => null,
                    ];
                }
                $bucket =& $buckets[$label];
                $bucket['tickets'] += 1;
                // revenue stays 0 — invitations are free
                $ts = $t->created_at;
                $tsIso = $ts?->toIso8601String();
                if ($tsIso) {
                    if (!$bucket['first_sale_at'] || $tsIso < $bucket['first_sale_at']) {
                        $bucket['first_sale_at'] = $tsIso;
                    }
                    if (!$bucket['last_sale_at'] || $tsIso > $bucket['last_sale_at']) {
                        $bucket['last_sale_at'] = $tsIso;
                    }
                }

                $ttId = $t->ticket_type_id ?? 0;
                $ttName = is_array($t->ticketType?->name)
                    ? ($t->ticketType->name['ro']
                        ?? $t->ticketType->name['en']
                        ?? reset($t->ticketType->name)
                        ?? '—')
                    : ($t->ticketType?->name ?? '—');
                if (!isset($bucket['ticket_types'][$ttId])) {
                    $bucket['ticket_types'][$ttId] = [
                        'id' => $ttId,
                        'name' => $ttName,
                        'count' => 0,
                        'amount' => 0.0,
                    ];
                }
                $bucket['ticket_types'][$ttId]['count'] += 1;
                unset($bucket);
            }

            // Roll standalone-invitation ticket counts into the overall
            // totals so summary cards reflect them too. Revenue stays at
            // zero (these are free).
            $totals['tickets'] += $standaloneTickets->count();
        }

        // Convert ticket_types maps to ordered arrays
        $staff = array_map(function ($b) {
            $b['ticket_types'] = array_values($b['ticket_types']);
            usort($b['ticket_types'], fn ($a, $z) => $z['count'] <=> $a['count']);
            // Round monetary values
            foreach (['revenue', 'cash', 'card', 'online'] as $k) {
                $b[$k] = round($b[$k], 2);
            }
            foreach ($b['ticket_types'] as &$tt) {
                $tt['amount'] = round($tt['amount'], 2);
            }
            unset($tt);
            return $b;
        }, array_values($buckets));

        // Sort: highest revenue first (online bucket may or may not lead;
        // organizer wants to see top earners at a glance).
        usort($staff, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);

        // Rebuild ticket_types_overall directly from the tickets table so
        // it matches the marketplace dashboard's "Tip bilet" panel. The
        // order-based aggregation above misses standalone invitations
        // (created via InviteBatch without a marketplace order) and any
        // other ticket emitted outside the standard checkout path. The
        // staff-bucket breakdowns above are intentionally orders-based
        // (only orders have a staff member), but the overall lineup
        // should reflect total tickets in circulation.
        $allTickets = \App\Models\Ticket::query()
            ->where('event_id', $eventId)
            ->whereIn('status', ['valid', 'used'])
            ->with('ticketType:id,name')
            ->get(['id', 'ticket_type_id', 'price', 'status']);

        $ticketTypeTotals = [];
        foreach ($allTickets as $t) {
            $ttId = $t->ticket_type_id ?? 0;
            $ttName = is_array($t->ticketType?->name)
                ? ($t->ticketType->name['ro']
                    ?? $t->ticketType->name['en']
                    ?? reset($t->ticketType->name)
                    ?? '—')
                : ($t->ticketType?->name ?? '—');
            if (!isset($ticketTypeTotals[$ttId])) {
                $ticketTypeTotals[$ttId] = [
                    'id' => $ttId,
                    'name' => $ttName,
                    'count' => 0,
                    'amount' => 0.0,
                ];
            }
            $ticketTypeTotals[$ttId]['count'] += 1;
            $ticketTypeTotals[$ttId]['amount'] += (float) ($t->price ?? 0);
        }
        // Backfill ticket types that have zero tickets — keeps the full
        // event lineup visible for planning.
        foreach ($event->ticketTypes as $tt) {
            if (isset($ticketTypeTotals[$tt->id])) continue;
            $name = is_array($tt->name)
                ? ($tt->name['ro'] ?? $tt->name['en'] ?? reset($tt->name) ?? '—')
                : ($tt->name ?? '—');
            $ticketTypeTotals[$tt->id] = [
                'id' => $tt->id,
                'name' => $name,
                'count' => 0,
                'amount' => 0.0,
            ];
        }

        $ticketTypeTotals = array_values($ticketTypeTotals);
        usort($ticketTypeTotals, fn ($a, $b) => $b['count'] <=> $a['count']);
        foreach ($ticketTypeTotals as &$tt) {
            $tt['amount'] = round($tt['amount'], 2);
        }
        unset($tt);

        foreach (['revenue', 'cash', 'card', 'online'] as $k) {
            $totals[$k] = round($totals[$k], 2);
        }

        // Check-in attribution per operator. tickets.checked_in_by stores
        // the operator's NAME as free text (e.g. "Ionescu-Posea Doina"),
        // not a User FK — legacy scan endpoints write the scanner's display
        // name directly. Old historic scans have checked_in_at populated
        // but checked_in_by NULL (legacy code paths that never captured
        // the operator); those collapse into a single "Operator necunoscut"
        // bucket so the organizer still sees the total scan count without
        // an N+1 of anonymous lines.
        $scannedTickets = \App\Models\Ticket::query()
            ->where('event_id', $eventId)
            ->whereNotNull('checked_in_at')
            ->get(['id', 'ticket_type_id', 'checked_in_at', 'checked_in_by', 'checked_in_via', 'meta']);

        $scanBuckets = []; // keyed by lowercased name or '__unknown__'
        $scanViaTotals = [];
        $scanTotal = 0;

        foreach ($scannedTickets as $t) {
            $scanTotal++;
            $via = $t->checked_in_via ?: 'unknown';
            $scanViaTotals[$via] = ($scanViaTotals[$via] ?? 0) + 1;

            $rawName = trim((string) ($t->checked_in_by ?? ''));
            // Defensive: if a future migration ever swaps the column to an
            // FK, a numeric string here would still produce a stable
            // grouping key. We never try to resolve it against users —
            // historically the value IS the display name.
            $key = $rawName !== '' ? 'n:' . mb_strtolower($rawName) : '__unknown__';

            if (!isset($scanBuckets[$key])) {
                $scanBuckets[$key] = [
                    'name' => $rawName !== '' ? $rawName : 'Operator necunoscut',
                    'is_unknown' => $rawName === '',
                    'scans' => 0,
                    'pass_entries' => 0,
                    'via' => [],
                    'first_scan_at' => null,
                    'last_scan_at' => null,
                ];
            }
            $scanBuckets[$key]['scans']++;
            if (!empty($t->meta['pass_id'])) {
                $scanBuckets[$key]['pass_entries']++;
            }
            if ($via !== 'unknown') {
                $scanBuckets[$key]['via'][$via] = ($scanBuckets[$key]['via'][$via] ?? 0) + 1;
            }
            $tsIso = $t->checked_in_at?->toIso8601String();
            if ($tsIso) {
                if (!$scanBuckets[$key]['first_scan_at'] || $tsIso < $scanBuckets[$key]['first_scan_at']) {
                    $scanBuckets[$key]['first_scan_at'] = $tsIso;
                }
                if (!$scanBuckets[$key]['last_scan_at'] || $tsIso > $scanBuckets[$key]['last_scan_at']) {
                    $scanBuckets[$key]['last_scan_at'] = $tsIso;
                }
            }
        }

        $scanners = array_values($scanBuckets);
        // Sort: known operators first (DESC by scans), unknown bucket last
        // so it doesn't dominate the top of the table even when it carries
        // the bulk of legacy scans.
        usort($scanners, function ($a, $b) {
            if ($a['is_unknown'] !== $b['is_unknown']) {
                return $a['is_unknown'] ? 1 : -1;
            }
            return $b['scans'] <=> $a['scans'];
        });

        $title = is_array($event->title)
            ? ($event->title['ro'] ?? $event->title['en'] ?? reset($event->title))
            : $event->title;

        return $this->success([
            'event' => [
                'id' => $event->id,
                'title' => $title,
                'date' => $event->event_date?->format('Y-m-d')
                    ?? $event->range_start_date?->format('Y-m-d'),
                'currency' => 'RON',
            ],
            'totals' => $totals,
            'ticket_types_overall' => $ticketTypeTotals,
            'staff' => $staff,
            'scans' => [
                'total' => $scanTotal,
                'by_via' => $scanViaTotals,
                'operators' => $scanners,
            ],
        ]);
    }

    /**
     * Get available event categories for the marketplace
     */
    public function categories(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $categories = \App\Models\MarketplaceEventCategory::where('marketplace_client_id', $organizer->marketplace_client_id)
            ->where('is_visible', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function ($cat) {
                $name = is_array($cat->name) ? ($cat->name['ro'] ?? $cat->name['en'] ?? array_values($cat->name)[0] ?? '') : $cat->name;
                return [
                    'id' => $cat->id,
                    'name' => $name,
                    'slug' => $cat->slug,
                    'icon' => $cat->icon,
                    'icon_emoji' => $cat->icon_emoji,
                    'event_type_ids' => $cat->event_type_ids ?? [],
                ];
            });

        return $this->success(['categories' => $categories]);
    }

    /**
     * Get event genres filtered by event type IDs
     */
    public function genres(Request $request): JsonResponse
    {
        $this->requireOrganizer($request);

        $typeIds = $request->input('type_ids', []);
        if (!is_array($typeIds) || empty($typeIds)) {
            return $this->success(['genres' => []]);
        }

        $genres = \App\Models\EventGenre::query()
            ->whereExists(function ($sub) use ($typeIds) {
                $sub->selectRaw('1')
                    ->from('event_type_event_genre as eteg')
                    ->whereColumn('eteg.event_genre_id', 'event_genres.id')
                    ->whereIn('eteg.event_type_id', $typeIds);
            })
            ->orderBy('name')
            ->get()
            ->map(function ($genre) {
                $name = is_array($genre->name) ? ($genre->name['ro'] ?? $genre->name['en'] ?? array_values($genre->name)[0] ?? '') : $genre->name;
                return [
                    'id' => $genre->id,
                    'name' => $name,
                    'slug' => $genre->slug,
                ];
            });

        return $this->success(['genres' => $genres]);
    }

    /**
     * Search venues available for the marketplace
     */
    public function venues(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $search = $request->input('search', '');

        $query = \App\Models\Venue::query()
            ->where(function ($q) use ($organizer) {
                $q->whereNull('marketplace_client_id')
                    ->orWhere('marketplace_client_id', $organizer->marketplace_client_id)
                    // și locațiile legate de marketplace prin parteneri, ca în panoul
                    // marketplace și pe site (ex. Aula BCU Iași avea alt marketplace_client_id)
                    ->orWhereHas('marketplaceClients', fn ($m) => $m->where('marketplace_client_id', $organizer->marketplace_client_id));
            });

        if (strlen($search) >= 2) {
            $searchLower = mb_strtolower($search);
            $query->where(function ($q) use ($searchLower) {
                $q->whereRaw('unaccent(LOWER(name)) LIKE unaccent(?)', ["%{$searchLower}%"])
                    ->orWhereRaw('unaccent(LOWER(city)) LIKE unaccent(?)', ["%{$searchLower}%"])
                    ->orWhereRaw('unaccent(LOWER(address)) LIKE unaccent(?)', ["%{$searchLower}%"]);
            });
        }

        $venues = $query
            ->withExists(['marketplaceClients as linked_to_marketplace' => fn ($m) => $m->where('marketplace_client_id', $organizer->marketplace_client_id)])
            ->orderByRaw('CASE WHEN marketplace_client_id IS NOT NULL THEN 0 ELSE 1 END')
            ->orderBy('name')
            ->limit(50)
            ->get()
            ->map(function ($venue) use ($organizer) {
                $name = is_array($venue->name) ? ($venue->name['ro'] ?? $venue->name['en'] ?? array_values($venue->name)[0] ?? '') : $venue->name;
                return [
                    'id' => $venue->id,
                    'name' => $name,
                    'city' => $venue->city,
                    'address' => $venue->address,
                    'capacity' => $venue->capacity,
                    'website_url' => $venue->website_url,
                    'is_marketplace' => $venue->marketplace_client_id === $organizer->marketplace_client_id
                        || (bool) $venue->linked_to_marketplace,
                ];
            });

        return $this->success(['venues' => $venues]);
    }

    /**
     * Search artists available for the marketplace
     */
    public function artists(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $search = $request->input('search', '');

        $query = \App\Models\Artist::query()
            ->where(function ($q) use ($organizer) {
                $q->whereNull('marketplace_client_id')
                    ->orWhere('marketplace_client_id', $organizer->marketplace_client_id);
            })
            // is_active is true for active artists, but legacy/imported rows
            // often have NULL — accept either so they're searchable.
            ->where(function ($q) {
                $q->where('is_active', true)->orWhereNull('is_active');
            });

        if (strlen($search) >= 2) {
            // PostgreSQL LIKE is case-sensitive and accent-sensitive; use the
            // unaccent() extension + LOWER() so "ana", "ANA", and "Ană" all
            // match the same artist.
            $term = '%' . mb_strtolower($search) . '%';
            $query->whereRaw('unaccent(LOWER(name)) LIKE unaccent(?)', [$term]);
        }

        $artists = $query->orderBy('name')
            ->limit(100)
            ->get()
            ->map(function ($artist) {
                return [
                    'id' => $artist->id,
                    'name' => $artist->name,
                    'slug' => $artist->slug,
                    'image' => $artist->main_image_url,
                ];
            });

        return $this->success(['artists' => $artists]);
    }

    /**
     * Create a new artist for the marketplace
     */
    public function storeArtist(Request $request): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $baseSlug = \Illuminate\Support\Str::slug($validated['name']);
        $slug = $baseSlug;
        $i = 1;
        while (\App\Models\Artist::where('slug', $slug)->exists()) {
            $i++;
            $slug = $baseSlug . '-' . $i;
        }

        $artist = \App\Models\Artist::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'marketplace_client_id' => $organizer->marketplace_client_id,
            'is_active' => true,
        ]);

        return $this->success([
            'artist' => [
                'id' => $artist->id,
                'name' => $artist->name,
                'slug' => $artist->slug,
                'image' => null,
            ],
        ], 'Artist created', 201);
    }

    /**
     * Get goals for an event
     */
    public function goals(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $goals = EventGoal::forEvent($eventId)
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($goal) {
                // Update progress before returning
                $goal->updateProgress();

                return [
                    'id' => $goal->id,
                    'type' => $goal->type,
                    'type_label' => $goal->type_label,
                    'type_icon' => $goal->type_icon,
                    'type_color' => $goal->type_color,
                    'name' => $goal->name,
                    'target_value' => $goal->target_value,
                    'current_value' => $goal->current_value,
                    'formatted_target' => $goal->formatted_target,
                    'formatted_current' => $goal->formatted_current,
                    'progress_percent' => (float) $goal->progress_percent,
                    'progress_status' => $goal->progress_status,
                    'deadline' => $goal->deadline?->toDateString(),
                    'days_remaining' => $goal->days_remaining,
                    'remaining' => $goal->remaining,
                    'status' => $goal->status,
                    'is_achieved' => $goal->isAchieved(),
                    'is_overdue' => $goal->isOverdue(),
                    'achieved_at' => $goal->achieved_at?->toIso8601String(),
                    'notes' => $goal->notes,
                    'created_at' => $goal->created_at->toIso8601String(),
                ];
            });

        return $this->success([
            'goals' => $goals,
            'types' => EventGoal::TYPE_CONFIG,
        ]);
    }

    /**
     * Create a new goal for an event
     */
    public function storeGoal(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $validated = $request->validate([
            'type' => 'required|string|in:revenue,tickets,visitors,conversion_rate',
            'name' => 'required|string|max:255',
            'target_value' => 'required|numeric|min:1',
            'deadline' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
            'email_alerts' => 'nullable|boolean',
            'in_app_alerts' => 'nullable|boolean',
            'alert_email' => 'nullable|email',
        ]);

        // Convert target value to appropriate format (cents for revenue, percentage * 100 for conversion)
        $targetValue = match ($validated['type']) {
            'revenue' => (int) ($validated['target_value'] * 100), // Convert to cents
            'conversion_rate' => (int) ($validated['target_value'] * 100), // Convert percentage to integer
            default => (int) $validated['target_value'],
        };

        $goal = EventGoal::create([
            'event_id' => $eventId,
            'type' => $validated['type'],
            'name' => $validated['name'],
            'target_value' => $targetValue,
            'current_value' => 0,
            'progress_percent' => 0,
            'deadline' => $validated['deadline'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'email_alerts' => $validated['email_alerts'] ?? false,
            'in_app_alerts' => $validated['in_app_alerts'] ?? true,
            'alert_email' => $validated['alert_email'] ?? $organizer->email,
            'alert_thresholds' => EventGoal::DEFAULT_THRESHOLDS,
            'status' => EventGoal::STATUS_ACTIVE,
        ]);

        // Update progress immediately
        $goal->updateProgress();

        return $this->success([
            'goal' => [
                'id' => $goal->id,
                'type' => $goal->type,
                'type_label' => $goal->type_label,
                'name' => $goal->name,
                'target_value' => $goal->target_value,
                'current_value' => $goal->current_value,
                'formatted_target' => $goal->formatted_target,
                'formatted_current' => $goal->formatted_current,
                'progress_percent' => (float) $goal->progress_percent,
                'deadline' => $goal->deadline?->toDateString(),
                'status' => $goal->status,
            ],
        ], 'Goal created', 201);
    }

    /**
     * Update a goal
     */
    public function updateGoal(Request $request, int $eventId, int $goalId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $goal = EventGoal::where('id', $goalId)
            ->where('event_id', $eventId)
            ->first();

        if (!$goal) {
            return $this->error('Goal not found', 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'target_value' => 'sometimes|numeric|min:1',
            'deadline' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
            'email_alerts' => 'nullable|boolean',
            'in_app_alerts' => 'nullable|boolean',
            'status' => 'sometimes|string|in:active,achieved,missed,cancelled',
        ]);

        if (isset($validated['target_value'])) {
            $validated['target_value'] = match ($goal->type) {
                'revenue' => (int) ($validated['target_value'] * 100),
                'conversion_rate' => (int) ($validated['target_value'] * 100),
                default => (int) $validated['target_value'],
            };
        }

        $goal->update($validated);
        $goal->updateProgress();

        return $this->success([
            'goal' => [
                'id' => $goal->id,
                'type' => $goal->type,
                'name' => $goal->name,
                'target_value' => $goal->target_value,
                'progress_percent' => (float) $goal->progress_percent,
                'status' => $goal->status,
            ],
        ], 'Goal updated');
    }

    /**
     * Delete a goal
     */
    public function deleteGoal(Request $request, int $eventId, int $goalId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $goal = EventGoal::where('id', $goalId)
            ->where('event_id', $eventId)
            ->first();

        if (!$goal) {
            return $this->error('Goal not found', 404);
        }

        $goal->delete();

        return $this->success(null, 'Goal deleted');
    }

    /**
     * Get milestones/campaigns for an event
     */
    public function milestones(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $milestones = EventMilestone::forEvent($eventId)
            ->orderByDesc('start_date')
            ->get()
            ->map(function ($milestone) {
                return [
                    'id' => $milestone->id,
                    'type' => $milestone->type,
                    'type_label' => $milestone->getTypeLabel(),
                    'type_icon' => $milestone->getTypeIcon(),
                    'type_color' => $milestone->getTypeColor(),
                    'title' => $milestone->title,
                    'description' => $milestone->description,
                    'start_date' => $milestone->start_date?->toDateString(),
                    'end_date' => $milestone->end_date?->toDateString(),
                    'budget' => (float) $milestone->budget,
                    'currency' => $milestone->currency ?? 'RON',
                    'is_ad_campaign' => $milestone->isAdCampaign(),
                    'has_budget' => $milestone->hasBudget(),
                    'impressions' => $milestone->impressions,
                    'clicks' => $milestone->clicks,
                    'conversions' => $milestone->conversions,
                    'attributed_revenue' => (float) $milestone->attributed_revenue,
                    'roi' => (float) $milestone->roi,
                    'roas' => (float) $milestone->roas,
                    'cac' => (float) $milestone->cac,
                    'utm_source' => $milestone->utm_source,
                    'utm_medium' => $milestone->utm_medium,
                    'utm_campaign' => $milestone->utm_campaign,
                    'is_active' => $milestone->is_active,
                    'created_at' => $milestone->created_at->toIso8601String(),
                ];
            });

        return $this->success([
            'milestones' => $milestones,
            'types' => EventMilestone::TYPE_LABELS,
        ]);
    }

    /**
     * Create a new milestone/campaign for an event
     */
    public function storeMilestone(Request $request, int $eventId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $validated = $request->validate([
            'type' => 'required|string|in:campaign_fb,campaign_google,campaign_tiktok,campaign_instagram,campaign_other,email,price,announcement,press,lineup,custom',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'budget' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|max:3',
            'platform_campaign_id' => 'nullable|string|max:100',
            'attribution_window_days' => 'nullable|integer|min:1|max:90',
            'utm_source' => 'nullable|string|max:100',
            'utm_medium' => 'nullable|string|max:100',
            'utm_campaign' => 'nullable|string|max:100',
            'utm_content' => 'nullable|string|max:100',
            'utm_term' => 'nullable|string|max:100',
            'impact_metric' => 'nullable|string|max:50',
            'baseline_value' => 'nullable|numeric',
            'post_value' => 'nullable|numeric',
        ]);

        $milestone = EventMilestone::create([
            'event_id' => $eventId,
            'marketplace_client_id' => $organizer->marketplace_client_id,
            'type' => $validated['type'],
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'budget' => $validated['budget'] ?? null,
            'currency' => $validated['currency'] ?? 'RON',
            'platform_campaign_id' => $validated['platform_campaign_id'] ?? null,
            'attribution_window_days' => $validated['attribution_window_days'] ?? 7,
            'utm_source' => $validated['utm_source'] ?? null,
            'utm_medium' => $validated['utm_medium'] ?? null,
            'utm_campaign' => $validated['utm_campaign'] ?? null,
            'utm_content' => $validated['utm_content'] ?? null,
            'utm_term' => $validated['utm_term'] ?? null,
            'impact_metric' => $validated['impact_metric'] ?? null,
            'baseline_value' => $validated['baseline_value'] ?? null,
            'post_value' => $validated['post_value'] ?? null,
            'is_active' => true,
        ]);

        // Auto-generate UTM parameters if not provided
        if (!$milestone->utm_campaign) {
            $milestone->autoGenerateUtmParameters();
            $milestone->save();
        }

        return $this->success([
            'milestone' => [
                'id' => $milestone->id,
                'type' => $milestone->type,
                'type_label' => $milestone->getTypeLabel(),
                'title' => $milestone->title,
                'start_date' => $milestone->start_date?->toDateString(),
                'end_date' => $milestone->end_date?->toDateString(),
                'budget' => (float) $milestone->budget,
                'utm_campaign' => $milestone->utm_campaign,
            ],
        ], 'Milestone created', 201);
    }

    /**
     * Update a milestone
     */
    public function updateMilestone(Request $request, int $eventId, int $milestoneId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $milestone = EventMilestone::where('id', $milestoneId)
            ->where('event_id', $eventId)
            ->first();

        if (!$milestone) {
            return $this->error('Milestone not found', 404);
        }

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string|max:2000',
            'start_date' => 'sometimes|date',
            'end_date' => 'nullable|date',
            'budget' => 'nullable|numeric|min:0',
            'impressions' => 'nullable|integer|min:0',
            'clicks' => 'nullable|integer|min:0',
            'conversions' => 'nullable|integer|min:0',
            'attributed_revenue' => 'nullable|numeric|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $milestone->update($validated);

        // Recalculate metrics if budget or revenue changed
        if (isset($validated['budget']) || isset($validated['attributed_revenue']) || isset($validated['conversions'])) {
            $milestone->updateCalculatedMetrics();
        }

        return $this->success([
            'milestone' => [
                'id' => $milestone->id,
                'type' => $milestone->type,
                'title' => $milestone->title,
                'budget' => (float) $milestone->budget,
                'roi' => (float) $milestone->roi,
                'roas' => (float) $milestone->roas,
            ],
        ], 'Milestone updated');
    }

    /**
     * Delete a milestone
     */
    public function deleteMilestone(Request $request, int $eventId, int $milestoneId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $event = Event::where('id', $eventId)
            ->where('marketplace_organizer_id', $organizer->id)
            ->first();

        if (!$event) {
            return $this->error('Event not found', 404);
        }

        $milestone = EventMilestone::where('id', $milestoneId)
            ->where('event_id', $eventId)
            ->first();

        if (!$milestone) {
            return $this->error('Milestone not found', 404);
        }

        $milestone->delete();

        return $this->success(null, 'Milestone deleted');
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

    /**
     * Get localized title from Event model
     */
    protected function getLocalizedTitle(Event $event): string
    {
        $title = $event->title;
        if (is_array($title)) {
            return $title['ro'] ?? $title['en'] ?? array_values($title)[0] ?? '';
        }
        return $title ?? '';
    }

    /**
     * Get localized field from Event model
     */
    protected function getLocalizedField(Event $event, string $field): string
    {
        $value = $event->$field;
        if (is_array($value)) {
            return $value['ro'] ?? $value['en'] ?? array_values($value)[0] ?? '';
        }
        return $value ?? '';
    }

    /**
     * Get event status string for API response
     */
    protected function getEventStatus(Event $event): string
    {
        if ($event->is_cancelled) {
            return 'cancelled';
        }
        if ($event->is_postponed) {
            return 'postponed';
        }
        if (!$event->is_published) {
            // Rejected by admin — organizer can edit and resubmit.
            if ($event->rejected_at) {
                return 'rejected';
            }
            // Submitted, waiting for approval.
            if ($event->submitted_at) {
                return 'pending_review';
            }
            return 'draft';
        }
        return 'published';
    }

    /**
     * Get starts_at datetime from Event model
     */
    protected function getStartsAt(Event $event): ?string
    {
        // Use start_date accessor which handles all duration modes (single_day, range, multi_day, recurring)
        $date = $event->start_date;
        if ($date) {
            $time = match ($event->duration_mode) {
                'range' => $event->range_start_time ?? $event->start_time ?? '00:00',
                default => $event->start_time ?? '00:00',
            };
            return $this->buildNaiveIso($date->format('Y-m-d'), $time);
        }
        return null;
    }

    /**
     * Get ends_at datetime from Event model
     */
    protected function getEndsAt(Event $event): ?string
    {
        // Finalul real in ora locala (amanare, final dupa miezul noptii),
        // folosit de aplicatie ca sa nu treaca evenimentul in „trecut” prea devreme
        try {
            $end = $event->getEffectiveEndDatetime(true);
            if ($end) {
                return $end->copy()->setTimezone(\App\Support\MarketplaceTz::tz($event->marketplaceClient))->format('Y-m-d\TH:i:s');
            }
        } catch (\Throwable $e) {
        }

        // Use end_date accessor for range/multi_day, fall back to start_date for single_day
        $endDate = $event->end_date ?? $event->start_date;
        if ($endDate) {
            $endTime = match ($event->duration_mode) {
                'range' => $event->range_end_time ?? $event->end_time ?? '23:59',
                default => $event->end_time ?? '23:59',
            };
            return $this->buildNaiveIso($endDate->format('Y-m-d'), $endTime);
        }
        return null;
    }

    /**
     * Get doors_open_at datetime from Event model
     */
    protected function getDoorsAt(Event $event): ?string
    {
        if ($event->event_date && $event->door_time) {
            return $this->buildNaiveIso($event->event_date->format('Y-m-d'), $event->door_time);
        }
        return null;
    }

    /**
     * Build a "naïve" ISO datetime string (no Z, no offset). JS Date parses
     * this in the browser's local timezone, so the date the admin entered
     * (e.g. May 1 22:30) is rendered exactly as entered, regardless of the
     * server's app.timezone (UTC).
     *
     * Carbon::parse('2026-05-01 22:30')->toIso8601String() would produce
     * '2026-05-01T22:30:00+00:00', and a browser in UTC+3 would shift it
     * to May 2 01:30 → wrong day shown.
     */
    protected function buildNaiveIso(string $date, ?string $time): string
    {
        $time = $time ?: '00:00';
        // Normalize HH:MM → HH:MM:00 so the browser parses it consistently.
        if (substr_count($time, ':') === 1) {
            $time .= ':00';
        }
        return $date . 'T' . $time;
    }

    /**
     * Check if event is in the past (finished)
     */
    protected function isEventPast(Event $event): bool
    {
        $endDate = $this->getEndsAt($event);
        if (!$endDate) {
            // If no end date, use start date
            $endDate = $this->getStartsAt($event);
        }

        if (!$endDate) {
            return false;
        }

        return Carbon::parse($endDate)->isPast();
    }

    /**
     * Check if event can be edited
     * Events cannot be edited if they are:
     * - Finished (in the past)
     * - Cancelled
     */
    protected function isEventEditable(Event $event): bool
    {
        // Cannot edit if cancelled
        if ($event->is_cancelled) {
            return false;
        }

        // Cannot edit if event has finished
        if ($this->isEventPast($event)) {
            return false;
        }

        return true;
    }

    /**
     * Get price range string
     */
    protected function getPriceRange(Event $event): ?string
    {
        $prices = $event->ticketTypes->pluck('display_price')->filter()->values();
        if ($prices->isEmpty()) {
            return null;
        }
        $min = $prices->min();
        $max = $prices->max();
        if ($min === $max) {
            return number_format($min, 2) . ' RON';
        }
        return number_format($min, 2) . ' - ' . number_format($max, 2) . ' RON';
    }

    /**
     * Get seating map data for POS seat selection
     */
    public function seatingMap(Request $request, int $event): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $eventModel = Event::where('id', $event)
            ->where('marketplace_organizer_id', $organizer->id)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$eventModel) {
            return $this->error('Event not found', 404);
        }

        if (!$eventModel->seating_layout_id) {
            return $this->error('Event does not have a seating layout', 404);
        }

        // Get the published event seating layout
        $layout = \App\Models\Seating\EventSeatingLayout::where('event_id', $eventModel->id)
            ->published()
            ->latest('published_at')
            ->first();

        if (!$layout) {
            return $this->error('No published seating layout found', 404);
        }

        // Use pre-computed json_geometry (instant, no DB tree traversal)
        $geometry = $layout->json_geometry;
        if (is_string($geometry)) {
            $geometry = json_decode($geometry, true);
        }

        $canvas = $geometry['canvas'] ?? ['width' => 1000, 'height' => 800];
        $sections = $geometry['sections'] ?? [];

        // If geometry is missing section positions (old snapshot), fall back to DB
        if (!empty($sections) && !isset($sections[0]['x'])) {
            $seatingLayout = \App\Models\Seating\SeatingLayout::with(['sections'])->find($eventModel->seating_layout_id);
            if ($seatingLayout) {
                $canvas = ['width' => $seatingLayout->canvas_w ?? 1000, 'height' => $seatingLayout->canvas_h ?? 800];
                $sectionPositions = [];
                foreach ($seatingLayout->sections as $s) {
                    $sectionPositions[$s->name] = [
                        'x' => (int) $s->x_position, 'y' => (int) $s->y_position,
                        'width' => (int) $s->width, 'height' => (int) $s->height,
                        'rotation' => (float) ($s->rotation ?? 0),
                        'metadata' => $s->metadata ?? [],
                    ];
                }
                foreach ($sections as &$sec) {
                    $pos = $sectionPositions[$sec['name']] ?? null;
                    if ($pos) {
                        $sec['x'] = $pos['x'];
                        $sec['y'] = $pos['y'];
                        $sec['width'] = $pos['width'];
                        $sec['height'] = $pos['height'];
                        $sec['rotation'] = $pos['rotation'];
                        $sec['metadata'] = $pos['metadata'];
                    }
                }
                unset($sec);
            }
        }

        // Get event seat statuses (1 query)
        $eventSeats = \App\Models\Seating\EventSeat::where('event_seating_id', $layout->id)
            ->get()
            ->keyBy('seat_uid');

        // Get ticket types with seating assignments (1 query + 2 eager loads)
        $ticketTypes = TicketType::where('event_id', $eventModel->id)
            ->whereIn('status', ['active', 'on_sale', 'published'])
            ->with(['seatingRows', 'seatingSections'])
            ->get();

        // Build lookup maps for ticket type assignment
        $rowIdToTT = [];
        $sectionNameToTT = [];
        $sectionNameToId = [];

        // Load section/row IDs for mapping
        $seatingLayout = $seatingLayout ?? \App\Models\Seating\SeatingLayout::with(['sections.rows'])->find($eventModel->seating_layout_id);
        if ($seatingLayout) {
            $rowIdMap = []; // "sectionName|rowLabel" => row_id
            foreach ($seatingLayout->sections as $s) {
                $sectionNameToId[$s->name] = $s->id;
                foreach ($s->rows as $r) {
                    $rowIdMap[$s->name . '|' . $r->label] = $r->id;
                }
            }
        }

        foreach ($ticketTypes as $tt) {
            foreach ($tt->seatingRows as $row) {
                $rowIdToTT[$row->id] = $tt;
            }
            foreach ($tt->seatingSections as $section) {
                $sectionNameToTT[$section->name] = $tt;
            }
        }

        // Merge status + ticket type info directly into geometry seats
        foreach ($sections as &$sec) {
            foreach ($sec['rows'] as &$row) {
                foreach ($row['seats'] as &$seat) {
                    $uid = $seat['seat_uid'];
                    $eventSeat = $eventSeats->get($uid);
                    $seat['status'] = $eventSeat->status ?? 'available';

                    // Resolve ticket type: row-level first, then section-level
                    $tt = null;
                    $rowKey = $sec['name'] . '|' . $row['label'];
                    if (isset($rowIdMap[$rowKey]) && isset($rowIdToTT[$rowIdMap[$rowKey]])) {
                        $tt = $rowIdToTT[$rowIdMap[$rowKey]];
                    }
                    if (!$tt && isset($sectionNameToId[$sec['name']])) {
                        $secId = $sectionNameToId[$sec['name']];
                        // Check seatingSections pivot
                        foreach ($ticketTypes as $candidate) {
                            if ($candidate->seatingSections->contains('id', $secId)) {
                                $tt = $candidate;
                                break;
                            }
                        }
                    }

                    $seat['ticket_type_id'] = $tt?->id;
                    $seat['ticket_type_name'] = $tt?->name;
                    $seat['price'] = $tt ? (float) $tt->display_price : 0;
                    $seat['color'] = $tt?->color ?? '#8B5CF6';
                }
            }
        }
        unset($sec, $row, $seat);

        // Format ticket types for legend (with is_entry_ticket)
        $ticketTypesData = $ticketTypes->map(fn($tt) => [
            'id' => $tt->id,
            'name' => $tt->name,
            'price' => (float) $tt->display_price,
            'color' => $tt->color ?? '#8B5CF6',
            'currency' => $tt->currency ?? 'RON',
            'is_entry_ticket' => (bool) $tt->is_entry_ticket,
            'meta' => $tt->isTestPos() ? ['is_test' => true] : null,
        ]);

        return $this->success([
            'event_seating_id' => $layout->id,
            'canvas' => $canvas,
            'sections' => $sections,
            'ticket_types' => $ticketTypesData,
        ]);
    }

    /**
     * Format event for list
     */
    protected function formatEvent(Event $event): array
    {
        // Get localized venue name (venue.name is a translatable JSON field)
        $venueName = null;
        if ($event->venue) {
            $venueName = $event->venue->getTranslation('name') ?? null;
        }

        // Calculate days until event
        $daysUntil = null;
        $eventDate = $this->getStartsAt($event);
        if ($eventDate) {
            $eventDateTime = Carbon::parse($eventDate);
            $daysUntil = (int) now()->startOfDay()->diffInDays($eventDateTime->startOfDay(), false);
        }

        // Mobile categorization helper. The mobile app's categorizeEvent() only
        // looks at `event_date || starts_at`, so a multi-day/range event whose
        // start is in the past gets mistakenly marked 'past' even while still
        // running (and the scanner shows "Eveniment s-a încheiat"). When today
        // is inside [start_date .. end_date], expose `event_date` = NOW so the
        // app categorizes it as live/today and check-in stays available.
        $eventDateForMobile = null;
        $sd = $event->start_date;
        $ed = $event->end_date ?? $sd;
        if ($sd && $ed && !$event->is_cancelled && !$event->is_postponed) {
            $rangeStart = Carbon::parse($sd->format('Y-m-d') . ' 00:00:00');
            $rangeEnd = Carbon::parse($ed->format('Y-m-d') . ' 23:59:59');
            $now = Carbon::now();
            if ($now->greaterThanOrEqualTo($rangeStart)
                && $now->lessThanOrEqualTo($rangeEnd)
                && !$now->isSameDay($sd)) {
                $eventDateForMobile = Carbon::now()->format('Y-m-d\TH:i:s');
            }
        }

        return [
            'id' => $event->id,
            'name' => $this->getLocalizedTitle($event),
            'slug' => $event->slug,
            'starts_at' => $this->getStartsAt($event),
            'ends_at' => $this->getEndsAt($event),
            'event_date' => $eventDateForMobile,
            'venue_id' => $event->venue_id,
            'venue_name' => $venueName,
            'venue_address' => $event->venue?->address ?? $event->address ?? null,
            'venue_city' => $event->venue?->city ?? $event->marketplaceCity?->name ?? null,
            'category' => $event->marketplaceEventCategory?->name ?? null,
            'status' => $this->getEventStatus($event),
            'image' => $this->getStorageUrl($event->poster_url),
            'tickets_sold' => $event->total_tickets_sold,
            'tickets_paid' => $event->total_tickets_paid,
            'invitations' => $event->total_invitations,
            'revenue' => (float) $event->total_revenue,
            'views' => $event->views_count ?? 0,
            'days_until' => $daysUntil,
            'price_range' => $this->getPriceRange($event),
            'is_cancelled' => (bool) $event->is_cancelled,
            'is_postponed' => (bool) $event->is_postponed,
            'is_sold_out' => (bool) ($event->is_sold_out ?? false),
            'is_door_sales_only' => (bool) ($event->is_door_sales_only ?? false),
            'is_past' => $this->isEventPast($event),
            'is_editable' => $this->isEventEditable($event),
            'commission_rate' => $event->commission_rate !== null ? (float) $event->commission_rate : null,
            'use_fixed_commission' => (bool) $event->use_fixed_commission,
            'effective_commission_rate' => (float) $event->getEffectiveCommissionRate(),
            'commission_mode' => $event->getEffectiveCommissionMode(),
            'has_seating' => (bool) $event->seating_layout_id,
            'display_template' => $event->display_template ?? 'standard',
            'venue_config' => is_array($event->venue_config) ? $event->venue_config : (object) [],
        ];
    }

    /**
     * Convert storage path to full URL
     */
    protected function getStorageUrl(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }
        // If it's already a full URL, return as-is
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        // Get the core storage base URL
        // Uses APP_URL/storage as the base, which should be the core server URL
        $baseUrl = rtrim(config('app.url'), '/') . '/storage';

        // Clean the path - remove leading slashes and 'storage/' prefix if present
        $cleanPath = ltrim($path, '/');
        if (str_starts_with($cleanPath, 'storage/')) {
            $cleanPath = substr($cleanPath, 8);
        }

        return $baseUrl . '/' . $cleanPath;
    }

    /**
     * Format event with details
     */
    protected function formatEventDetailed(Event $event): array
    {
        // Format genres if loaded
        $genres = [];
        $genreIds = [];
        if ($event->relationLoaded('eventGenres')) {
            $genres = $event->eventGenres->map(function ($genre) {
                $name = is_array($genre->name) ? ($genre->name['ro'] ?? $genre->name['en'] ?? array_values($genre->name)[0] ?? '') : $genre->name;
                return [
                    'id' => $genre->id,
                    'name' => $name,
                    'slug' => $genre->slug,
                ];
            })->toArray();
            $genreIds = $event->eventGenres->pluck('id')->toArray();
        }

        // Format artists if loaded
        $artists = [];
        $artistIds = [];
        if ($event->relationLoaded('artists')) {
            $artists = $event->artists->map(function ($artist) {
                return [
                    'id' => $artist->id,
                    'name' => $artist->name,
                    'slug' => $artist->slug,
                    'image' => $artist->main_image_url,
                ];
            })->toArray();
            $artistIds = $event->artists->pluck('id')->toArray();
        }

        // Get localized venue name (venue.name is a translatable JSON field)
        $venueName = null;
        if ($event->venue) {
            $venueName = $event->venue->getTranslation('name') ?? null;
        }

        return [
            'id' => $event->id,
            'name' => $this->getLocalizedTitle($event),
            'slug' => $event->slug,
            'description' => $this->getLocalizedField($event, 'description'),
            'ticket_terms' => $this->getLocalizedField($event, 'ticket_terms'),
            'thank_you_message' => $this->getLocalizedField($event, 'thank_you_message'),
            'short_description' => $this->getLocalizedField($event, 'short_description'),
            'starts_at' => $this->getStartsAt($event),
            'ends_at' => $this->getEndsAt($event),
            'doors_open_at' => $this->getDoorsAt($event),
            'venue_id' => $event->venue_id,
            'venue_name' => $venueName,
            'venue_address' => $event->venue?->address ?? $event->address,
            'venue_city' => $event->venue?->city ?? $event->marketplaceCity?->name ?? null,
            // Event web presence. The schema has THREE columns:
            //   - website_url        = venue website (auto-filled when a venue is
            //                          selected in admin; legacy field organizer
            //                          previously wrote into for "Website eveniment")
            //   - event_website_url  = the event's own website (admin label
            //                          "Website Eveniment")
            //   - facebook_url       = the event's Facebook URL
            // Organizer JS prefers event_website_url and falls back to
            // website_url so legacy data still shows up.
            'website_url' => $event->website_url,
            'event_website_url' => $event->event_website_url,
            'facebook_url' => $event->facebook_url,
            'video_url' => $event->video_url,
            'marketplace_event_category_id' => $event->marketplace_event_category_id,
            'category' => $event->marketplaceEventCategory?->name ?? null,
            'genre_ids' => $genreIds,
            'genres' => $genres,
            'artist_ids' => $artistIds,
            'artists' => $artists,
            'tags' => null,
            'image' => $this->getStorageUrl($event->poster_url),
            'cover_image' => $this->getStorageUrl($event->hero_image_url),
            'gallery' => null,
            'status' => $this->getEventStatus($event),
            'is_public' => $event->is_published,
            // When the organizer is allowed to edit live events, the frontend
            // turns "Trimite spre aprobare" into "Salvează & Publică" and skips
            // the submit-for-approval step (changes publish immediately).
            'allow_live_edits' => (bool) ($event->marketplaceOrganizer?->allow_live_edits ?? false),
            'has_pending_changes' => $event->pending_changes_status === 'pending',
            // Comision: organizatorul alege doar modul, pe tot evenimentul, cât timp nu e publicat și nu are vânzări.
            'commission_mode' => $event->commission_mode,
            'effective_commission_mode' => $event->getEffectiveCommissionMode(),
            'commission_mode_locked' => (bool) $event->is_published || $event->commissionModeLocked(),
            'is_featured' => $event->is_featured,
            'is_sold_out' => (bool) ($event->is_sold_out ?? false),
            'door_sales_only' => (bool) ($event->door_sales_only ?? false),
            'is_cancelled' => (bool) ($event->is_cancelled ?? false),
            'cancel_reason' => $event->cancel_reason,
            'is_postponed' => (bool) ($event->is_postponed ?? false),
            'postponed_date' => $event->postponed_date?->format('Y-m-d'),
            'postponed_start_time' => $event->postponed_start_time,
            'postponed_door_time' => $event->postponed_door_time,
            'postponed_end_time' => $event->postponed_end_time,
            'postponed_reason' => $event->postponed_reason,
            'capacity' => $event->total_capacity,
            'max_tickets_per_order' => 10,
            'sales_start_at' => null,
            'sales_end_at' => null,
            'rejection_reason' => $event->rejection_reason,
            'rejected_at' => $event->rejected_at?->toIso8601String(),
            'tickets_sold' => $event->total_tickets_sold,
            'tickets_paid' => $event->total_tickets_paid,
            'invitations' => $event->total_invitations,
            'revenue' => (float) $event->total_revenue,
            'views' => $event->views_count ?? 0,
            // PERF P2/8 — fetch the per-ticket-type stats hash ONCE outside
            // the loop instead of running 2 COUNTs per ticket type per
            // render. For a 5-type event this collapses 10 queries to 0
            // (cache hit) or 2 (cache miss — GROUP BY queries inside the
            // service compute step). See EventStatsCache::compute().
            'ticket_types' => (function () use ($event) {
                $stats = \App\Services\EventStatsCache::get($event->id);
                $perType = $stats['per_ticket_type'] ?? [];
                return $event->ticketTypes->map(function ($tt) use ($event, $perType) {
                $validTickets = (int) ($perType[$tt->id]['sold'] ?? 0);
                $checkedIn = (int) ($perType[$tt->id]['checked_in'] ?? 0);

                // Available count — for seated events, try to count real
                // event_seats with status='available' that map to this
                // ticket type (via the row / section pivots). On ANY
                // error, fall back to the simple quota - sold math so a
                // broken seat count never blanks the ticket list.
                $hasSeats = (bool) $tt->hasSeatingAssigned();
                $defaultAvailable = $tt->quota_total ? max(0, $tt->quota_total - $validTickets) : 0;
                $available = $defaultAvailable;
                if ($hasSeats && $event->seating_layout_id) {
                    try {
                        $available = $this->countAvailableSeatsForTicketType($tt, $event);
                    } catch (\Throwable $e) {
                        \Log::warning('countAvailableSeatsForTicketType failed', [
                            'ticket_type_id' => $tt->id,
                            'event_id' => $event->id,
                            'error' => $e->getMessage(),
                        ]);
                        $available = $defaultAvailable;
                    }
                }

                // "Bilet gratuit cu cod" config (null for regular types). Free
                // types also expose their real max_per_order (the edit form
                // pre-fills it); regular types keep the legacy constant.
                $freeWithCode = $this->extractFreeWithCode($tt);

                return [
                    'id' => $tt->id,
                    'name' => $tt->name,
                    'description' => $tt->description,
                    'price' => (float) $tt->display_price,
                    'currency' => $tt->currency ?? 'RON',
                    'quantity' => $tt->quota_total,
                    // Test POS: aplicatiile aduna quantity_sold × price pe toate
                    // tipurile (dashboard, rapoarte) — trimitem 0 ca biletele de
                    // test sa nu intre in totaluri. `available` ramane real, ca
                    // vanzarea de test sa functioneze in continuare.
                    'quantity_sold' => $tt->isTestPos() ? 0 : $validTickets,
                    'available' => $available,
                    'min_per_order' => 1,
                    'max_per_order' => $freeWithCode !== null ? (int) ($tt->max_per_order ?: 3) : 10,
                    'status' => $tt->status === 'active' ? 'on_sale' : $tt->status,
                    'is_visible' => $tt->status === 'active',
                    'is_entry_ticket' => (bool) ($tt->is_entry_ticket ?? false),
                    // Aplicatiile POS (ambilet-app2, tixello-app, PWA scan-app)
                    // recunosc biletul Test POS DOAR dupa meta.is_test: eticheta
                    // TEST, blocarea cosurilor mixte, source = 'pos_test'. Fara
                    // cheia asta il vindeau ca bilet real ('pos_app'). Serverul
                    // decide oricum sursa (OrdersController::create).
                    'meta' => $tt->isTestPos() ? ['is_test' => true] : null,
                    'has_seats' => $hasSeats,
                    'color' => $tt->color ?? null,
                    'checked_in' => $tt->isTestPos() ? 0 : $checkedIn,
                    'is_sold_out' => (bool) ($tt->is_sold_out ?? false),
                    'free_with_code' => $freeWithCode,
                    // The edit form skips it (invitations come from "Invitații").
                    'is_invitation' => (bool) ($tt->meta['is_invitation'] ?? false),
                    // Varianta POS: formularul o afișează sub biletul original.
                    'pos_source_ticket_type_id' => (int) ($tt->meta['pos_source_ticket_type_id'] ?? 0) ?: null,
                ];
                });
            })(),
            'has_seating' => (bool) $event->seating_layout_id,
            'created_at' => $event->created_at?->toIso8601String(),
        ];
    }

    // ==================== FREE TICKETS WITH CODE ("bilet gratuit cu cod") ====================
    //
    // A free type is a regular ticket_types row: price 0, is_declarable,
    // max_per_order = free tickets per order, capacity = optional declared
    // stock, meta.free_with_code = { enabled, code, trigger_ticket_type_ids,
    // seats_from_ticket_type_id }. The organizer wizard sends it as a
    // ticket_types[] row carrying `free_with_code` (+ `id` when editing).
    // These rows never go through the legacy delete/recreate or live-edit
    // append paths: they are created / updated (meta merged) / disabled, and
    // never deleted.

    /**
     * Extra validation rules for ticket_types[] rows (shared by store/update).
     */
    protected function freeWithCodeValidationRules(): array
    {
        return [
            'ticket_types.*.id' => 'nullable|integer',
            'ticket_types.*.free_with_code' => 'nullable|array',
            'ticket_types.*.free_with_code.enabled' => 'nullable|boolean',
            'ticket_types.*.free_with_code.code' => 'nullable|string|max:30',
            'ticket_types.*.free_with_code.trigger_ticket_type_ids' => 'nullable|array',
            'ticket_types.*.free_with_code.trigger_ticket_type_ids.*' => 'integer',
            'ticket_types.*.free_with_code.seats_from_ticket_type_id' => 'nullable|integer',
        ];
    }

    /**
     * Normalized meta.free_with_code of a ticket type, or null for regular types.
     */
    protected function extractFreeWithCode(TicketType $tt): ?array
    {
        $meta = is_array($tt->meta) ? $tt->meta : [];
        $fwc = $meta['free_with_code'] ?? null;
        if (!is_array($fwc)) {
            return null;
        }
        // No code = not a free-with-code type (same rule as
        // TicketType::isFreeWithCode). The Filament section used to leave
        // {"code": null} on every ticket type it saved — treating that as a
        // free type hid ALL of an event's tickets from the organizer form.
        if (trim((string) ($fwc['code'] ?? '')) === '') {
            return null;
        }
        $seatsFrom = $fwc['seats_from_ticket_type_id'] ?? null;

        return [
            'enabled' => (bool) ($fwc['enabled'] ?? false),
            'code' => strtoupper(trim((string) ($fwc['code'] ?? ''))),
            'trigger_ticket_type_ids' => $this->normalizeIdList($fwc['trigger_ticket_type_ids'] ?? []),
            'seats_from_ticket_type_id' => (is_numeric($seatsFrom) && (int) $seatsFrom > 0) ? (int) $seatsFrom : null,
        ];
    }

    protected function normalizeIdList($ids): array
    {
        if (!is_array($ids)) {
            return [];
        }
        $out = [];
        foreach ($ids as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $out[(int) $id] = (int) $id;
            }
        }
        return array_values($out);
    }

    /**
     * Split validated ticket_types rows into [regular rows, free-with-code rows].
     */
    protected function splitFreeWithCodeRows(?array $rows): array
    {
        $paid = [];
        $free = [];
        foreach ($rows ?? [] as $row) {
            if (is_array($row) && is_array($row['free_with_code'] ?? null)) {
                $free[] = $row;
            } else {
                $paid[] = $row;
            }
        }
        return [$paid, $free];
    }

    /**
     * Ids of the event's system invitation ticket types (meta.is_invitation).
     */
    protected function invitationTicketTypeIds(Event $event): array
    {
        return TicketType::where('event_id', $event->id)
            ->get(['id', 'meta'])
            ->filter(fn (TicketType $tt) => !empty($tt->meta['is_invitation']))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Organizers can't add invitations as ticket types: a 0 lei "Invitație"
     * row is sold on the public page. Invitations are issued from the
     * "Invitații" section instead.
     *  - rows named like the event's system invitation type are dropped
     *    (the edit form sends back every type it loaded);
     *  - any other invitation-like name is refused with a 422, except on a
     *    live event when the type already exists (live edit only appends new
     *    names, so resending it changes nothing).
     */
    protected function guardInvitationTicketRows(?Event $event, array $rows): array
    {
        $plainName = function ($name): string {
            if (is_array($name)) {
                $name = $name['ro'] ?? $name['en'] ?? reset($name) ?: '';
            }
            return mb_strtolower(trim((string) $name));
        };

        $existing = $event ? TicketType::where('event_id', $event->id)->get(['id', 'name', 'meta']) : collect();
        $systemNames = $existing->filter(fn ($tt) => !empty($tt->meta['is_invitation']))
            ->map(fn ($tt) => $plainName($tt->name))->all();
        $existingNames = $existing->map(fn ($tt) => $plainName($tt->name))->all();

        $kept = [];
        foreach ($rows as $i => $row) {
            $name = $plainName($row['name'] ?? '');
            if ($name !== '' && in_array($name, $systemNames, true)) {
                continue;
            }
            if (str_contains(Str::ascii($name), 'invitat')
                && !($event?->is_published && in_array($name, $existingNames, true))) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "ticket_types.{$i}.name" => 'Invitațiile nu se adaugă ca tip de bilet, pentru că ar apărea la vânzare în pagina evenimentului. Le emiți din secțiunea Invitații.',
                ]);
            }
            $kept[] = $row;
        }

        return $kept;
    }

    /**
     * Ids of the event's existing free-with-code ticket types.
     */
    protected function freeWithCodeTicketTypeIds(Event $event): array
    {
        return TicketType::where('event_id', $event->id)
            ->get(['id', 'meta'])
            ->filter(fn (TicketType $tt) => $this->extractFreeWithCode($tt) !== null)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Validate + normalize free-with-code rows and match each one to an
     * existing free type of the event (by id, then by code). Throws a 422
     * ValidationException on invalid code / max / duplicate code. Must run
     * BEFORE the store/update transaction (its catch would turn it into 500).
     */
    protected function resolveFreeWithCodeRows(?Event $event, array $rows): array
    {
        if (empty($rows)) {
            return [];
        }

        $existingFree = collect();
        if ($event && $event->exists) {
            $existingFree = TicketType::where('event_id', $event->id)
                ->get(['id', 'meta'])
                ->filter(fn (TicketType $tt) => $this->extractFreeWithCode($tt) !== null)
                ->keyBy('id');
        }
        $codeOf = fn (TicketType $tt) => $this->extractFreeWithCode($tt)['code'] ?? '';

        $errors = [];
        $seenCodes = [];
        $usedTargets = [];
        $out = [];

        foreach ($rows as $row) {
            $fwc = $row['free_with_code'];
            $enabled = (!array_key_exists('enabled', $fwc) || $fwc['enabled'] === null)
                ? true
                : filter_var($fwc['enabled'], FILTER_VALIDATE_BOOLEAN);
            $code = strtoupper(trim((string) ($fwc['code'] ?? '')));
            $name = trim((string) ($row['name'] ?? ''));

            if ($code !== '' && !preg_match('/^[A-Z0-9-]{3,30}$/', $code)) {
                $errors[] = "Codul „{$code}” nu este valid: folosește 3–30 caractere (litere A–Z, cifre sau cratimă).";
            } elseif ($enabled && $code === '') {
                $errors[] = 'Introdu codul de flyer pentru biletele gratuite „' . ($name !== '' ? $name : 'bilet gratuit') . '”.';
            }

            $max = $row['max_per_order'] ?? null;
            $max = ($max === null || $max === '') ? null : (int) $max;
            if ($max !== null && ($max < 1 || $max > 10)) {
                $errors[] = 'Numărul maxim de bilete gratuite pe comandă trebuie să fie între 1 și 10.';
            }

            if ($code !== '') {
                if (isset($seenCodes[$code])) {
                    $errors[] = "Codul {$code} este folosit de mai multe tipuri de bilet la acest eveniment.";
                }
                $seenCodes[$code] = true;
            }

            // Match an existing FREE type only (an id pointing at a regular
            // type is ignored — a paid type is never converted).
            $target = null;
            if (!empty($row['id']) && $existingFree->has((int) $row['id'])) {
                $target = $existingFree->get((int) $row['id']);
            }
            if (!$target && $code !== '') {
                $target = $existingFree->first(fn (TicketType $tt) => $codeOf($tt) === $code);
            }
            if ($target) {
                if (isset($usedTargets[$target->id])) {
                    $errors[] = 'Același tip de bilet gratuit apare de două ori în formular.';
                }
                $usedTargets[$target->id] = true;
            }
            if ($code !== '') {
                $conflict = $existingFree->first(
                    fn (TicketType $tt) => (!$target || (int) $tt->id !== (int) $target->id) && $codeOf($tt) === $code
                );
                if ($conflict) {
                    $errors[] = "Codul {$code} este deja folosit de alt tip de bilet la acest eveniment.";
                }
            }

            $out[] = [
                'target_id' => $target ? (int) $target->id : null,
                'enabled' => (bool) $enabled,
                'code' => $code,
                'name' => $name !== '' ? $name : 'Copil însoțit',
                'has_description' => array_key_exists('description', $row),
                'description' => $row['description'] ?? null,
                'has_quantity' => array_key_exists('quantity', $row),
                'quantity' => isset($row['quantity']) && $row['quantity'] !== '' ? (int) $row['quantity'] : null,
                'max_per_order' => $max,
                'has_trigger_ids' => array_key_exists('trigger_ticket_type_ids', $fwc),
                'trigger_ticket_type_ids' => $this->normalizeIdList($fwc['trigger_ticket_type_ids'] ?? []),
                'has_seats_from' => array_key_exists('seats_from_ticket_type_id', $fwc),
                'seats_from_ticket_type_id' => (isset($fwc['seats_from_ticket_type_id']) && is_numeric($fwc['seats_from_ticket_type_id']) && (int) $fwc['seats_from_ticket_type_id'] > 0)
                    ? (int) $fwc['seats_from_ticket_type_id']
                    : null,
            ];
        }

        if (!empty($errors)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'ticket_types' => array_values(array_unique($errors)),
            ]);
        }

        return $out;
    }

    /**
     * Create / update / disable free-with-code ticket types (rows from
     * resolveFreeWithCodeRows). Never deletes. On update meta is MERGED
     * (other meta keys + unknown free_with_code keys are preserved) and
     * commission / is_declarable are left as-is (admin edits win).
     * trigger / seats_from ids are kept only when they point at a regular
     * ticket type of this event (stale ids → [] / null = automatic).
     */
    protected function applyFreeWithCodeRows(Event $event, array $rows): void
    {
        if (empty($rows)) {
            return;
        }

        $all = TicketType::where('event_id', $event->id)->get();
        $paidIds = $all->filter(fn (TicketType $tt) => $this->extractFreeWithCode($tt) === null)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $cleanTriggers = fn (array $ids) => array_values(array_intersect($ids, $paidIds));
        $cleanSeatsFrom = fn ($id) => ($id !== null && in_array((int) $id, $paidIds, true)) ? (int) $id : null;

        foreach ($rows as $row) {
            $target = $row['target_id'] ? $all->firstWhere('id', $row['target_id']) : null;

            if (!$target) {
                if (!$row['enabled']) {
                    continue; // nothing saved yet → nothing to disable
                }
                TicketType::create([
                    'event_id' => $event->id,
                    'name' => $row['name'],
                    'description' => $row['description'],
                    'currency' => 'RON',
                    'price_max' => 0,
                    'capacity' => $row['quantity'], // null becomes -1 = unlimited
                    'min_per_order' => 1,
                    'max_per_order' => $row['max_per_order'] ?? 3,
                    'quota_sold' => 0,
                    'status' => 'active',
                    'is_declarable' => true,
                    'commission_type' => 'fixed',
                    'commission_fixed' => 0,
                    'commission_mode' => 'included',
                    'meta' => [
                        'free_with_code' => [
                            'enabled' => true,
                            'code' => $row['code'],
                            'trigger_ticket_type_ids' => $cleanTriggers($row['trigger_ticket_type_ids']),
                            'seats_from_ticket_type_id' => $cleanSeatsFrom($row['seats_from_ticket_type_id']),
                        ],
                    ],
                ]);
                continue;
            }

            $meta = is_array($target->meta) ? $target->meta : [];
            $prevRaw = is_array($meta['free_with_code'] ?? null) ? $meta['free_with_code'] : [];
            $prev = $this->extractFreeWithCode($target) ?? [
                'enabled' => false, 'code' => '', 'trigger_ticket_type_ids' => [], 'seats_from_ticket_type_id' => null,
            ];
            $wasEnabled = (bool) $prev['enabled'];

            $meta['free_with_code'] = array_merge($prevRaw, [
                'enabled' => $row['enabled'],
                'code' => $row['code'] !== '' ? $row['code'] : $prev['code'],
                'trigger_ticket_type_ids' => $cleanTriggers(
                    $row['has_trigger_ids'] ? $row['trigger_ticket_type_ids'] : $prev['trigger_ticket_type_ids']
                ),
                'seats_from_ticket_type_id' => $cleanSeatsFrom(
                    $row['has_seats_from'] ? $row['seats_from_ticket_type_id'] : $prev['seats_from_ticket_type_id']
                ),
            ]);

            $updates = ['name' => $row['name'], 'meta' => $meta];
            if ($row['max_per_order'] !== null) {
                $updates['max_per_order'] = $row['max_per_order'];
            }
            if ($row['has_description']) {
                $updates['description'] = $row['description'];
            }
            if ($row['has_quantity']) {
                $updates['capacity'] = $row['quantity'];
            }
            if ($row['enabled']) {
                // Enforce a free ticket: no base price, no sale price.
                $updates['price_max'] = 0;
                $updates['price'] = null;
            }
            // Disabled free type must not surface as a plain 0-lei ticket on
            // the site (public listing = status 'active'). Only flip status on
            // an enabled/disabled TRANSITION so an admin's manual status wins.
            if ($wasEnabled && !$row['enabled'] && $target->status === 'active') {
                $updates['status'] = 'hidden';
            } elseif (!$wasEnabled && $row['enabled'] && $target->status === 'hidden') {
                $updates['status'] = 'active';
            }

            $target->fill($updates);
            $target->save();
        }
    }

    /**
     * Library venue → city, address and tax registry come from the venue
     * record (organizer-typed values are ignored); manual venue → the typed
     * city is matched to a marketplace city. Mirrors the Filament venue
     * picker, so organizer-created events don't reach the admin with an
     * empty "Oraș" / Tax Registry.
     */
    protected function syncEventLocation(Event $event, ?string $typedCity): void
    {
        $venue = $event->venue_id ? \App\Models\Venue::find($event->venue_id) : null;
        $updates = [];

        if ($venue) {
            $venueAddress = $venue->address ?? $venue->full_address ?? null;
            if ($venueAddress) {
                $updates['address'] = $venueAddress;
            }
            if (!$event->marketplace_tax_registry_id) {
                $registry = \App\Models\MarketplaceTaxRegistry::matchForVenue($venue, (int) $event->marketplace_client_id);
                if ($registry) {
                    $updates['marketplace_tax_registry_id'] = $registry->id;
                }
            }
        }

        $city = \App\Models\MarketplaceCity::matchByName(
            (int) $event->marketplace_client_id,
            $venue?->city ?: $typedCity
        );
        if ($city) {
            $updates['marketplace_city_id'] = $city->id;
        }

        if ($updates) {
            $event->update($updates);
        }
    }

    /**
     * Count available seats (status='available') in event_seats for the
     * latest published event seating layout, filtered to seats whose
     * (section_code, row_label) matches one of the ticket type's row or
     * section assignments. Returns 0 when nothing maps. Used by the
     * mobile SalesScreen to show "X locuri disponibile" per seated
     * ticket type without making a second seating-map round-trip.
     */
    protected function countAvailableSeatsForTicketType(TicketType $tt, Event $event): int
    {
        $layout = \App\Models\Seating\EventSeatingLayout::where('event_id', $event->id)
            ->published()
            ->latest('published_at')
            ->first();

        if (!$layout) {
            return 0;
        }

        $sectionNames = $tt->seatingSections()->pluck('name')->all();
        $rowPairs = $tt->seatingRows()
            ->with('section:id,name')
            ->get()
            ->filter(fn ($r) => $r->section)
            ->map(fn ($r) => [$r->section->name, $r->label])
            ->all();

        if (empty($sectionNames) && empty($rowPairs)) {
            return 0;
        }

        // event_seats column is `section_name` (not `section_code`).
        // Build the predicate manually so the first clause is a regular
        // where (not orWhere) — Laravel's grammar emits cleaner SQL.
        $query = \App\Models\Seating\EventSeat::where('event_seating_id', $layout->id)
            ->where('status', 'available')
            ->where(function ($q) use ($sectionNames, $rowPairs) {
                $first = true;
                if (!empty($sectionNames)) {
                    $q->whereIn('section_name', $sectionNames);
                    $first = false;
                }
                foreach ($rowPairs as [$secName, $rowLabel]) {
                    $clause = function ($qq) use ($secName, $rowLabel) {
                        $qq->where('section_name', $secName)
                           ->where('row_label', $rowLabel);
                    };
                    if ($first) {
                        $q->where($clause);
                        $first = false;
                    } else {
                        $q->orWhere($clause);
                    }
                }
            });

        return (int) $query->count();
    }

    /**
     * Mask a name for privacy - show only first and last letter of each word
     * Example: "John Doe" -> "J**n D*e"
     */
    private function maskName(string $name): string
    {
        if (empty($name) || $name === 'Unknown') {
            return $name;
        }

        $words = explode(' ', $name);
        $maskedWords = [];

        foreach ($words as $word) {
            $length = mb_strlen($word);
            if ($length <= 2) {
                $maskedWords[] = str_repeat('*', $length);
            } elseif ($length === 3) {
                $maskedWords[] = mb_substr($word, 0, 1) . '*' . mb_substr($word, -1);
            } else {
                $maskedWords[] = mb_substr($word, 0, 1) . str_repeat('*', $length - 2) . mb_substr($word, -1);
            }
        }

        return implode(' ', $maskedWords);
    }

    /**
     * Mask an email for privacy - blur local part and domain
     * Example: "john@example.com" -> "j***@e*****.com"
     */
    private function maskEmail(string $email): string
    {
        if (empty($email) || !str_contains($email, '@')) {
            return $email ? str_repeat('*', mb_strlen($email)) : '';
        }

        $parts = explode('@', $email);
        $local = $parts[0];
        $domain = $parts[1];

        // Mask local part
        $localLength = mb_strlen($local);
        if ($localLength <= 1) {
            $maskedLocal = '*';
        } elseif ($localLength <= 3) {
            $maskedLocal = mb_substr($local, 0, 1) . str_repeat('*', $localLength - 1);
        } else {
            $maskedLocal = mb_substr($local, 0, 1) . str_repeat('*', 3);
        }

        // Mask domain (before TLD)
        $domainParts = explode('.', $domain);
        if (count($domainParts) >= 2) {
            $domainName = $domainParts[0];
            $tld = implode('.', array_slice($domainParts, 1));
            $domainNameLength = mb_strlen($domainName);
            if ($domainNameLength <= 1) {
                $maskedDomain = '*';
            } else {
                $maskedDomain = mb_substr($domainName, 0, 1) . str_repeat('*', min(5, $domainNameLength - 1));
            }
            $maskedDomainFull = $maskedDomain . '.' . $tld;
        } else {
            $maskedDomainFull = str_repeat('*', mb_strlen($domain));
        }

        return $maskedLocal . '@' . $maskedDomainFull;
    }

    /**
     * Ensure the venue_gates table exists, auto-create if migration not yet run
     */
    private function ensureVenueGatesTable(): void
    {
        $schema = \Illuminate\Support\Facades\Schema::class;
        if (!$schema::hasTable('venue_gates')) {
            $schema::create('venue_gates', function (\Illuminate\Database\Schema\Blueprint $table) {
                $table->id();
                $table->foreignId('venue_id')->constrained()->cascadeOnDelete();
                $table->foreignId('marketplace_organizer_id')->nullable()->constrained('marketplace_organizers')->nullOnDelete();
                $table->string('name');
                $table->string('type')->default('entry');
                $table->string('location')->nullable();
                $table->boolean('is_active')->default(true);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
                $table->index(['venue_id', 'type']);
                $table->index(['venue_id', 'marketplace_organizer_id']);
            });
            return;
        }
        // Self-heal: pe prod migratia 2026_06_03_120000 poate sa nu fi rulat.
        // Adauga coloana + index daca lipsesc; altfel operatiile de create/list
        // filtreaza pe o coloana inexistenta si erorile 500 sunt silentioase.
        if (!$schema::hasColumn('venue_gates', 'marketplace_organizer_id')) {
            $schema::table('venue_gates', function (\Illuminate\Database\Schema\Blueprint $table) {
                $table->foreignId('marketplace_organizer_id')
                    ->nullable()
                    ->after('venue_id')
                    ->constrained('marketplace_organizers')
                    ->nullOnDelete();
                $table->index(['venue_id', 'marketplace_organizer_id']);
            });
        }
    }

    /**
     * List gates for a venue
     */
    public function venueGates(Request $request, int $venueId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        // Try with marketplace_client_id first, then fallback to just venue id
        $venue = \App\Models\Venue::where('id', $venueId)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$venue) {
            $venue = \App\Models\Venue::find($venueId);
        }

        if (!$venue) {
            return $this->error('Venue not found', 404);
        }

        $this->ensureVenueGatesTable();
        // Filtrare: doar portile organizatorului curent SAU legacy NULL
        // (create inainte de migratia 2026_06_03_120000 care a adaugat coloana).
        // Motivatie: pe un venue partajat de mai multi organizatori, backfill-ul
        // 2026_06_10 populeaza doar single-owner venues. Restul raman NULL si
        // aparent 'invizibile' pentru toti — user-ul semnalase ca vede portile
        // altor organizatori (in realitate erau portile legacy NULL). Cu filtru
        // OR NULL, fiecare organizator vede propriile porti + legacy shared.
        // Bug precedent: unele porti nou create nu apareau in lista pentru ca
        // filtrul strict '=$organizer->id' excludea toate valorile != org-ul
        // curent, inclusiv unele salvate cu id-uri inconsistente (ex. proxy
        // admin acting on behalf) — acum cade in categoria propriu-organizer.
        $gates = $venue->gates()
            ->where(function ($q) use ($organizer) {
                $q->where('marketplace_organizer_id', $organizer->id)
                  ->orWhereNull('marketplace_organizer_id');
            })
            ->orderBy('sort_order')
            ->get();

        return $this->success([
            'venue' => [
                'id' => $venue->id,
                'name' => $venue->getTranslation('name', 'ro') ?? $venue->name,
                'address' => $venue->address,
                'city' => $venue->city,
            ],
            'gates' => $gates->map(fn($g) => [
                'id' => $g->id,
                'name' => $g->name,
                'type' => $g->type,
                'location' => $g->location,
                'is_active' => $g->is_active,
                'sort_order' => $g->sort_order,
            ]),
        ]);
    }

    /**
     * Create a gate for a venue
     */
    public function createVenueGate(Request $request, int $venueId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        // Try with marketplace_client_id first, then fallback to just venue id
        $venue = \App\Models\Venue::where('id', $venueId)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$venue) {
            $venue = \App\Models\Venue::find($venueId);
        }

        if (!$venue) {
            return $this->error('Venue not found', 404);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:entry,vip,pos,exit',
            'location' => 'nullable|string|max:255',
        ]);

        $this->ensureVenueGatesTable();

        $maxSort = $venue->gates()->max('sort_order') ?? 0;

        $gate = \App\Models\VenueGate::create([
            'venue_id' => $venue->id,
            // Bug-fix: salveaza organizer-ul care creeaza poarta, ca sa apara
            // doar pentru el la list (cand mai mulți organizatori folosesc
            // acelasi venue fizic).
            'marketplace_organizer_id' => $organizer->id,
            'name' => $request->name,
            'type' => $request->type,
            'location' => $request->location,
            'is_active' => true,
            'sort_order' => $maxSort + 1,
        ]);

        return $this->success([
            'gate' => [
                'id' => $gate->id,
                'name' => $gate->name,
                'type' => $gate->type,
                'location' => $gate->location,
                'is_active' => $gate->is_active,
                'sort_order' => $gate->sort_order,
            ],
        ], 'Gate created', 201);
    }

    /**
     * Update a gate
     */
    public function updateVenueGate(Request $request, int $venueId, int $gateId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $venue = \App\Models\Venue::where('id', $venueId)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$venue) {
            $venue = \App\Models\Venue::find($venueId);
        }

        if (!$venue) {
            return $this->error('Venue not found', 404);
        }

        $gate = $venue->gates()->where('id', $gateId)->first();
        if (!$gate) {
            return $this->error('Gate not found', 404);
        }
        // Bug-fix: blocheaza modificarea portilor altor organizatori care folosesc
        // acelasi venue. Portile legacy (organizer_id=NULL) raman editabile by all.
        if ($gate->marketplace_organizer_id && $gate->marketplace_organizer_id !== $organizer->id) {
            return $this->error('Această poartă aparține altui organizator.', 403);
        }

        $request->validate([
            'name' => 'sometimes|string|max:255',
            'type' => 'sometimes|string|in:entry,vip,pos,exit',
            'location' => 'nullable|string|max:255',
            'is_active' => 'sometimes|boolean',
        ]);

        $gate->update($request->only(['name', 'type', 'location', 'is_active']));

        return $this->success([
            'gate' => [
                'id' => $gate->id,
                'name' => $gate->name,
                'type' => $gate->type,
                'location' => $gate->location,
                'is_active' => $gate->is_active,
                'sort_order' => $gate->sort_order,
            ],
        ]);
    }

    /**
     * Delete a gate
     */
    public function deleteVenueGate(Request $request, int $venueId, int $gateId): JsonResponse
    {
        $organizer = $this->requireOrganizer($request);

        $venue = \App\Models\Venue::where('id', $venueId)
            ->where('marketplace_client_id', $organizer->marketplace_client_id)
            ->first();

        if (!$venue) {
            $venue = \App\Models\Venue::find($venueId);
        }

        if (!$venue) {
            return $this->error('Venue not found', 404);
        }

        $gate = $venue->gates()->where('id', $gateId)->first();
        if (!$gate) {
            return $this->error('Gate not found', 404);
        }
        // Bug-fix: nu permite stergerea portilor altor organizatori care folosesc
        // acelasi venue. Portile legacy (organizer_id=NULL) raman deletable.
        if ($gate->marketplace_organizer_id && $gate->marketplace_organizer_id !== $organizer->id) {
            return $this->error('Această poartă aparține altui organizator.', 403);
        }

        $gate->delete();

        return $this->success(null, 'Gate deleted');
    }

    /**
     * Resolve any private venue-owner notes attached to a ticket's context
     * (ticket / order / customer). Venue-type tenants can leave notes that are
     * intentionally visible to marketplace scan users (per product spec).
     *
     * Returns an empty array when the event's venue is not owned by a tenant,
     * when no notes exist, or on unexpected errors.
     */
    protected function resolveVenueNotesForTicket(\App\Models\Ticket $ticket): array
    {
        try {
            $eventId = $ticket->event_id;
            if (!$eventId) return [];

            $event = Event::with('venue:id,tenant_id')->find($eventId);
            $venueTenantId = $event?->venue?->tenant_id;
            if (!$venueTenantId) return [];

            return VenueOwnerNote::forTicketContext((int) $venueTenantId, $ticket)
                ->map(function (VenueOwnerNote $n) {
                    $a = $n->author;
                    return [
                        'id' => (string) $n->id,
                        'target_type' => $n->target_type,
                        'note' => $n->note,
                        'created_at' => $n->created_at?->toIso8601String(),
                        'author' => $a ? [
                            'name' => $a->name,
                        ] : null,
                    ];
                })->values()->toArray();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
