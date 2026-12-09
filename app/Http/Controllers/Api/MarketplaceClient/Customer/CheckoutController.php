<?php

namespace App\Http\Controllers\Api\MarketplaceClient\Customer;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\Coupon\CouponCode;
use App\Models\MarketplaceCart;
use App\Models\MarketplaceClient;
use App\Models\MarketplaceCustomer;
use App\Models\MarketplaceEvent;
use App\Models\MarketplaceOrganizerPromoCode;
use App\Models\MarketplaceTicketType;
use App\Models\MarketplacePromoCode;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\Activity;
use App\Models\ActivityBooking;
use App\Services\Marketplace\AccountPasswordSync;
use App\Services\Marketplace\BuyXGetYOffer;
use App\Services\Seating\SeatHoldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CheckoutController extends BaseController
{
    public function __construct(
        protected SeatHoldService $seatHoldService
    ) {}
    /**
     * Create order from cart (checkout)
     */
    public function checkout(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            'customer' => 'required|array',
            // Diacriticele înainte de @ trec de regula email, dar mailul nu poate fi livrat
            'customer.email' => ['required', 'email', 'max:255', 'regex:/^[\x21-\x7E]+@/'],
            'customer.first_name' => 'required|string|max:255',
            'customer.last_name' => 'required|string|max:255',
            'customer.phone' => 'nullable|string|max:50',
            'customer.password' => 'nullable|string|min:8', // Optional account creation
            'beneficiaries' => 'nullable|array',
            'beneficiaries.*.name' => 'required_with:beneficiaries|string|max:255',
            'beneficiaries.*.email' => 'nullable|email|max:255',
            'items' => 'nullable|array', // Accept items directly from frontend
            'items.*.quantity' => 'required_with:items|integer|min:1',
            'payment_method' => 'nullable|string|in:card,card_cultural,cash,transfer',
            'accept_terms' => 'required|accepted',
            'promo_code' => 'nullable|string|max:50',
            // "Bilet gratuit cu cod": flyer code per event id, e.g. {"4713": "FAMILIE4713"}
            'free_codes' => 'nullable|array',
            'free_codes.*' => 'nullable|string|max:50',
            'ticket_insurance' => 'nullable|boolean',
            'ticket_insurance_amount' => 'nullable|numeric|min:0',
            'cultural_card_surcharge' => 'nullable|numeric|min:0',
            'preview_token' => 'nullable|string',
            // Locale preferat al clientului (RO/HU/EN/...). Optional. Daca lipseste
            // sau nu e in whitelist, Order.locale ramane NULL si pipeline-ul
            // foloseste 'ro' ca fallback (backward compat 100%).
            'locale' => 'nullable|string|max:8',
            // Loyalty points to pay with (logged-in customer, same email) and the friend's referral code, if any.
            // See MarketplaceLoyaltyService: points never touch discount_amount, the organizer is paid in full.
            'points_to_use' => 'nullable|integer|min:0|max:10000000',
            'referral_code' => 'nullable|string|max:20',
            // Factură pe persoană juridică (CUI românesc; restul datelor vin de la ANAF)
            'invoice_company' => 'nullable|array',
            'invoice_company.cui' => 'nullable|string|max:20',
            // Card cadou: o parte (sau tot) se plătește din soldul cardului
            'gift_card' => 'nullable|array',
            'gift_card.code' => 'nullable|string|max:30',
            'gift_card.pin' => 'nullable|string|max:10',
        ], [
            'customer.email.regex' => 'Adresa de email nu poate conține diacritice (ă, â, î, ș, ț) înainte de @. Verifică adresa, ca să primești biletele.',
        ]);

        // "Ion@x.ro" and "ion@x.ro" are the same client; without this the first capital
        // typed by a phone keyboard created a second account.
        $validated['customer']['email'] = MarketplaceCustomer::normalizeEmail($validated['customer']['email']);

        // B6: Captura locale-ului efectiv pentru order-urile create in acest flow.
        // Whitelist strict din config → zero risc de injection. NULL daca nu e valid.
        $availableLocales = config('locales.available', []);
        $checkoutLocale = null;
        if (!empty($validated['locale']) && in_array($validated['locale'], $availableLocales, true)) {
            $checkoutLocale = $validated['locale'];
        }

        // Determine if this is a test order via valid preview token
        $isTestOrder = false;
        $previewToken = $request->input('preview_token');
        if ($previewToken) {
            // Validate token against at least the first event in the items
            $firstEventId = $request->input('items.0.event.id') ?? $request->input('items.0.event_id');
            if ($firstEventId && $this->validatePreviewToken($previewToken, (int) $firstEventId)) {
                $isTestOrder = true;
            }
        }

        // The marketplace's own VAT (on the commission added on top of the price
        // and on the insurance fee). 0 unless the marketplace is a VAT payer at
        // the time of the sale, so other marketplaces are unchanged.
        $marketplaceVatRate = $isTestOrder ? 0.0 : $client->vatRate();

        // Get ticket insurance data. The client sends the NET insurance fee; the
        // customer pays it plus the marketplace VAT. $insuranceAmount is the gross
        // (what is charged), as stored in meta.insurance_amount until now.
        $hasInsurance = $request->boolean('ticket_insurance');
        $insuranceNet = $hasInsurance ? round((float) $request->input('ticket_insurance_amount', 0), 2) : 0;
        $insuranceVat = ($marketplaceVatRate > 0 && $insuranceNet > 0) ? round($insuranceNet * $marketplaceVatRate / 100, 2) : 0;
        $insuranceAmount = round($insuranceNet + $insuranceVat, 2);
        $insurancePerTicket = 0; // Will be calculated after we know total ticket count

        // Try to get items from request body first (frontend sends localStorage cart)
        $requestItems = $request->input('items', []);
        $cartItems = [];

        if (!empty($requestItems)) {
            // Convert frontend items format to cart format
            foreach ($requestItems as $item) {
                // Activity cart item (bilete.online activities flow). Shape:
                //   { type: 'activity', activity: {id,slug,organizer_id},
                //     variant: {id,name,price}, booking_date: 'YYYY-MM-DD',
                //     slot_start_time: 'HH:MM:SS' (timed products only),
                //     quantity | participants_count: N,
                //     addons: [{id, qty}], components: [{item_id, slot_start_time}],
                //     meta: {vehicle_plate} }
                // We normalise into a flat row tagged type=activity so the
                // event flow below can `continue;` past it cleanly. Checks
                // happen in ActivityOrderBuilder (day tickets have no time).
                if (($item['type'] ?? null) === 'activity') {
                    $activityId       = $item['activity']['id']         ?? $item['activity_id']       ?? null;
                    $variantId        = $item['variant']['id']          ?? $item['variant_id']        ?? null;
                    $bookingDate      = $item['booking_date']           ?? null;
                    $slotStartTime    = $item['slot_start_time']        ?? null;
                    $slotEndTime      = $item['slot_end_time']          ?? null;
                    $participants     = (int) ($item['participants_count'] ?? $item['quantity'] ?? 1);
                    $variantPrice     = (float) ($item['variant']['price'] ?? $item['price'] ?? 0);
                    $variantName      = $item['variant']['name']        ?? $item['variant_name']      ?? 'Bilet';

                    if ($activityId && $variantId && $bookingDate && $participants > 0) {
                        $cartItems[] = [
                            'type'               => 'activity',
                            'activity_id'        => (int) $activityId,
                            'variant_id'         => (int) $variantId,
                            'booking_date'       => $bookingDate,
                            'slot_start_time'    => $slotStartTime,
                            'slot_end_time'      => $slotEndTime,
                            'participants_count' => $participants,
                            // legacy alias — some downstream code reads $item['quantity']
                            'quantity'           => $participants,
                            'price'              => $variantPrice,
                            'variant_name'       => $variantName,
                            'addons'             => is_array($item['addons'] ?? null) ? $item['addons'] : [],
                            'components'         => is_array($item['components'] ?? null) ? $item['components'] : [],
                            'meta'               => is_array($item['meta'] ?? null) ? $item['meta'] : [],
                        ];
                    }
                    continue;
                }

                // Support both new AmbiletCart format and legacy format
                $eventId = $item['event']['id'] ?? $item['event_id'] ?? null;
                $ticketTypeId = $item['ticketType']['id'] ?? $item['ticket_type_id'] ?? null;
                $quantity = $item['quantity'] ?? 1;
                $price = $item['ticketType']['price'] ?? $item['price'] ?? 0;
                $ticketTypeName = $item['ticketType']['name'] ?? $item['ticket_type_name'] ?? 'Bilet';

                // Extract performance_id from cart item (from event data or direct field)
                $performanceId = $item['event']['performance_id'] ?? $item['performance_id'] ?? null;

                if ($eventId && $ticketTypeId) {
                    $cartItem = [
                        'event_id' => $eventId,
                        'ticket_type_id' => $ticketTypeId,
                        'performance_id' => $performanceId,
                        'quantity' => $quantity,
                        'price' => $price,
                        'ticket_type_name' => $ticketTypeName,
                    ];

                    // Preserve seat information if present
                    if (!empty($item['seat_uids'])) {
                        $cartItem['seat_uids'] = $item['seat_uids'];
                        $cartItem['event_seating_id'] = $item['event_seating_id'] ?? null;
                        $cartItem['seats'] = $item['seats'] ?? [];
                    }

                    // Preserve leisure venue metadata (visit_date, vehicle_info, tour_slot_time)
                    $cartItem['visit_date'] = $item['meta']['visit_date'] ?? $item['visit_date'] ?? null;
                    $cartItem['vehicle_info'] = $item['meta']['vehicle_info'] ?? $item['vehicle_info'] ?? null;
                    $cartItem['meta'] = $item['meta'] ?? null;

                    $cartItems[] = $cartItem;
                }
            }
        }

        // Fall back to database cart if no items in request
        if (empty($cartItems)) {
            $sessionId = $this->getSessionId($request);
            $cart = MarketplaceCart::bySession($sessionId, $client->id)->first();

            if (!$cart || $cart->isEmpty()) {
                return $this->error('Cart is empty', 400);
            }

            $cartItems = $cart->items ?? [];
        }

        if (empty($cartItems)) {
            return $this->error('Cart is empty', 400);
        }

        // Activity-aware split. Activity items go through a dedicated flow
        // (bookings + slot capacity instead of event ticket types). Mixed
        // carts are rejected for v1 — the two flows touch different stock
        // models and combining them in one transaction is footgun-prone.
        $activityCartItems = [];
        $eventCartItems    = [];
        foreach ($cartItems as $ci) {
            if (($ci['type'] ?? null) === 'activity') {
                $activityCartItems[] = $ci;
            } else {
                $eventCartItems[] = $ci;
            }
        }

        if (!empty($activityCartItems) && !empty($eventCartItems)) {
            return $this->error(
                'Coșul conține atât bilete la evenimente cât și rezervări pentru activități. Te rugăm să le finalizezi separat.',
                400
            );
        }

        if (!empty($activityCartItems)) {
            return $this->processActivityCheckout(
                $request,
                $client,
                $activityCartItems,
                $validated,
                $isTestOrder
            );
        }

        // "Cumperi X primești Y gratis": split each offer line into its paid
        // line and a free "Invitatie" line before any stock / seat check.
        if (BuyXGetYOffer::enabledFor($client)) {
            $cartItems = $this->applyBuyXGetYOffers($cartItems);
        }

        // Validate cart items are still available
        $validationErrors = $this->validateCartItemsForCheckout($cartItems, $isTestOrder);

        // Seat-level check for seated items (seats grabbed by someone else while
        // the customer was deciding). Merged so the customer sees the exact
        // reason per item, seats included.
        $seatErrors = $this->validateSeatAvailabilityForCheckout($cartItems);
        foreach ($seatErrors as $seatKey => $seatMsg) {
            // Prefer the more specific seat message over a generic quota one.
            $validationErrors[$seatKey] = $seatMsg;
        }

        if (!empty($validationErrors)) {
            // info, not warning — this is a normal business event (sold-out
            // race / expired hold), not an application error. Customer sees
            // a clean message and the app handles it correctly.
            Log::channel('marketplace')->info('Checkout validation failed', [
                'client_id' => $client->id,
                'cart_items' => $cartItems,
                'errors' => $validationErrors,
            ]);

            // Build a customer-facing message that carries the actual reason(s):
            // a single specific reason reads best on its own; multiple reasons
            // are listed. The frontend surfaces `message` directly, so the
            // customer sees WHY (sold out / only N left / general capacity
            // reached / seats taken meanwhile) instead of a vague notice.
            $reasons = array_values($validationErrors);
            $message = count($reasons) === 1
                ? $reasons[0]
                : 'Unele produse din coș nu mai sunt disponibile: ' . implode(' • ', $reasons);

            return $this->error($message, 400, [
                'items' => $validationErrors,
                'reasons' => $reasons,
            ]);
        }

        // "Bilet gratuit cu cod" — checked before any stock is touched.
        $freeCodeError = $this->validateFreeWithCodeItems(
            $cartItems,
            (array) ($validated['free_codes'] ?? []),
            (string) $validated['customer']['email']
        );
        if ($freeCodeError !== null) {
            return $this->error($freeCodeError, 422, ['code' => 'free_code_invalid']);
        }

        // Calculate per-ticket insurance amount
        if ($hasInsurance && $insuranceAmount > 0) {
            // Free offer tickets carry no insurance.
            $totalTicketCount = collect($cartItems)
                ->reject(fn ($item) => ($item['offer']['role'] ?? null) === 'free')
                ->sum(fn($item) => (int) ($item['quantity'] ?? 1));
            $insurancePerTicket = $totalTicketCount > 0 ? round($insuranceAmount / $totalTicketCount, 2) : 0;
        }

        try {
            DB::beginTransaction();

            // Find or create customer. firstOrCreate is atomic — closes the
            // race window the where->first + create pattern had under
            // concurrent checkouts on the same email (was firing 23505
            // unique violations on marketplace_customers tens of times a
            // week as "Checkout failed").
            $plainPassword = $validated['customer']['password'] ?? null;
            $autoCreatedPassword = null;
            // Same email already has an organizer / venue account with another password: the client stays a guest.
            if ($plainPassword && rescue(fn () => app(AccountPasswordSync::class)
                ->conflictingAccounts($client->id, $validated['customer']['email'], $plainPassword, 'customer'), [])) {
                $plainPassword = null;
            }

            $customer = MarketplaceCustomer::firstOrCreate(
                [
                    'marketplace_client_id' => $client->id,
                    'email' => $validated['customer']['email'],
                ],
                [
                    'first_name' => $validated['customer']['first_name'],
                    'last_name' => $validated['customer']['last_name'],
                    'phone' => $validated['customer']['phone'] ?? null,
                    'password' => $plainPassword ? Hash::make($plainPassword) : null,
                    'status' => 'active',
                ]
            );
            $checkoutLocale = $checkoutLocale ?? $this->preferredLocale($customer);

            if ($customer->wasRecentlyCreated) {
                if ($plainPassword) {
                    $autoCreatedPassword = $plainPassword;
                }
            } else {
                // Existing customer: the checkout is not logged in, so it must not rewrite someone
                // else's account (anyone can type any email) nor set a password on it.
                $this->refreshExistingCustomer($customer, $validated['customer']);
                // No password yet and "create account" ticked: the set-password link goes to that
                // inbox (email below); the posted password is never applied to an existing account.
                if (!$customer->password && $plainPassword) {
                    $autoCreatedPassword = true;
                }
            }

            // Process all cart items into a single order (supports multi-event carts)
            $subtotal = 0;
            $totalCommission = 0;
            $totalOnTopCommission = 0;
            $totalCommissionVat = 0.0;
            $processedItems = [];
            $seatedItemsMeta = [];
            $eventIds = [];
            $primaryEvent = null;
            $primaryMarketplaceEvent = null;
            $primaryOrganizerId = null;
            $cartOrganizerIds = [];

            foreach ($cartItems as $item) {
                $eventId = $item['event_id'] ?? null;
                $quantity = (int) $item['quantity'];
                $ticketTypeId = $item['ticket_type_id'];

                // Resolve event
                $marketplaceEvent = MarketplaceEvent::find($eventId);
                $event = Event::with(['tenant', 'marketplaceOrganizer'])->find($eventId);

                if (!$event && !$marketplaceEvent) {
                    Log::channel('marketplace')->warning('Checkout: Event not found', ['event_id' => $eventId]);
                    continue;
                }

                // Track primary event (first one) for order-level fields
                if (!$primaryEvent && $event) {
                    $primaryEvent = $event;
                    $primaryMarketplaceEvent = $marketplaceEvent;
                    $primaryOrganizerId = $event->marketplace_organizer_id ?? $marketplaceEvent?->marketplace_organizer_id;
                }
                if ($eventId) {
                    $eventIds[$eventId] = true;
                }
                // organizatorii din coș (0 = eveniment fără organizator)
                $cartOrganizerIds[(int) ($event?->marketplace_organizer_id ?? $marketplaceEvent?->marketplace_organizer_id ?? 0)] = true;

                // Resolve ticket type
                $mktTicketType = null;
                $ticketType = null;

                if ($marketplaceEvent) {
                    $mktTicketType = MarketplaceTicketType::where('id', $ticketTypeId)
                        ->where('marketplace_event_id', $marketplaceEvent->id)
                        ->lockForUpdate()
                        ->first();
                }

                if (!$mktTicketType) {
                    $ticketType = TicketType::where('id', $ticketTypeId)
                        ->when($event, fn ($q) => $q->where('event_id', $event->id))
                        ->lockForUpdate()
                        ->first();
                }

                if (!$ticketType && !$mktTicketType) {
                    throw new \Exception("Ticket type not found: {$ticketTypeId}");
                }

                // Check availability and update stock
                // Skip stock validation and decrement for test orders (allows repeated testing)
                if (!$isTestOrder) {
                    if ($mktTicketType) {
                        $available = $mktTicketType->quantity === null
                            ? PHP_INT_MAX
                            : max(0, $mktTicketType->quantity - ($mktTicketType->quantity_sold ?? 0) - ($mktTicketType->quantity_reserved ?? 0));

                        if ($available < $quantity) {
                            throw new \Exception("Not enough tickets for {$mktTicketType->name}");
                        }

                        $mktTicketType->increment('quantity_sold', $quantity);

                        if ($mktTicketType->quantity !== null && ($mktTicketType->quantity_sold >= $mktTicketType->quantity)) {
                            $mktTicketType->update(['status' => 'sold_out']);
                        }
                    } elseif ($ticketType) {
                        // Shared pool pre-check. We still do a read-then-check
                        // here because the pool is computed from a SUM across
                        // sibling ticket types; pushing it into the conditional
                        // UPDATE below requires a correlated subquery that
                        // doesn't compose well in Eloquent. The pool is a
                        // best-effort guard — the authoritative per-ticket-type
                        // cap is enforced atomically just below.
                        $event = $ticketType->event;
                        if ($event && $event->general_quota !== null && !$ticketType->is_independent_stock) {
                            $soldNonIndep = $event->ticketTypes()
                                ->where('is_independent_stock', false)
                                ->sum('quota_sold');
                            $poolRemaining = max(0, $event->general_quota - (int) $soldNonIndep);
                            if ($poolRemaining < $quantity) {
                                throw new \Exception("Not enough tickets for {$ticketType->name}");
                            }
                        }

                        if ($ticketType->quota_total !== null && $ticketType->quota_total >= 0) {
                            // Atomic check + increment. The conditional WHERE
                            // is what protects against TOCTOU: read + compare +
                            // increment in a single SQL UPDATE that Postgres
                            // serializes across concurrent transactions. If
                            // another checkout has already filled the cap,
                            // affected = 0 and we throw — no over-sale.
                            //
                            // Previous code path was: SELECT availability →
                            // PHP check → separate UPDATE quota_sold. With
                            // double-decrement bug fixed, races would still
                            // creep through on a hot cap; this closes the
                            // window for good. Incident: event 4563, 110-cap
                            // exceeded by 13 (2026-06-16).
                            $affected = TicketType::where('id', $ticketType->id)
                                ->whereRaw('(COALESCE(quota_sold, 0) + ?) <= quota_total', [$quantity])
                                ->update([
                                    'quota_sold' => DB::raw('COALESCE(quota_sold, 0) + ' . (int) $quantity),
                                ]);
                            if ($affected === 0) {
                                throw new \Exception("Not enough tickets for {$ticketType->name}");
                            }

                            // Refresh the in-memory model so the low-stock
                            // alert below reads the post-increment value
                            // (the atomic UPDATE bypassed Eloquent's casts).
                            $ticketType->refresh();

                            // Check low stock alert
                            $this->checkLowStockAlert($ticketType);
                        } elseif (($item['offer']['role'] ?? null) === 'free') {
                            // Offer invitations: the "Invitatie" type has no cap,
                            // but they count in the event pool (general_quota,
                            // checked above) like any issued invitation.
                            TicketType::where('id', $ticketType->id)->increment('quota_sold', $quantity);
                        } else {
                            // quota_total NULL / negative = unlimited. No
                            // counter to increment — just let it through.
                        }
                    }

                    // Date capacity check for leisure venue events
                    $visitDate = $item['visit_date'] ?? null;
                    if ($visitDate && $mktTicketType && $mktTicketType->daily_capacity) {
                        $dateCap = \App\Models\MarketplaceEventDateCapacity::where('marketplace_event_id', $eventId)
                            ->where('marketplace_ticket_type_id', $ticketTypeId)
                            ->where('visit_date', $visitDate)
                            ->lockForUpdate()
                            ->first();

                        if (!$dateCap) {
                            $dateCap = \App\Models\MarketplaceEventDateCapacity::create([
                                'marketplace_event_id' => $eventId,
                                'marketplace_ticket_type_id' => $ticketTypeId,
                                'visit_date' => $visitDate,
                                'capacity' => $mktTicketType->daily_capacity,
                                'sold' => 0,
                                'reserved' => 0,
                            ]);
                        }

                        if ($dateCap->is_closed) {
                            throw new \Exception("Tickets for {$mktTicketType->name} are not available on {$visitDate}");
                        }

                        if ($dateCap->available < $quantity) {
                            throw new \Exception("Not enough tickets for {$mktTicketType->name} on {$visitDate}");
                        }

                        $dateCap->increment('sold', $quantity);
                    }
                }

                // Determine unit price
                if ($mktTicketType) {
                    // For leisure venues, use effective price (includes pricing rules + date overrides)
                    $visitDate = $item['visit_date'] ?? null;
                    if ($visitDate && $marketplaceEvent?->isLeisureVenue()) {
                        $dateOverride = null;
                        $dateCap = \App\Models\MarketplaceEventDateCapacity::where('marketplace_event_id', $eventId)
                            ->where('marketplace_ticket_type_id', $ticketTypeId)
                            ->where('visit_date', $visitDate)
                            ->first();
                        if ($dateCap && $dateCap->price_override !== null) {
                            $dateOverride = (float) $dateCap->price_override;
                        }
                        $unitPrice = $marketplaceEvent->getEffectivePrice($mktTicketType, $visitDate, $dateOverride);
                    } else {
                        $unitPrice = (float) $mktTicketType->price;
                    }
                } elseif ($ticketType) {
                    $unitPrice = ($ticketType->sale_price_cents ?? $ticketType->price_cents) / 100;
                } else {
                    $unitPrice = (float) ($item['price'] ?? 0);
                }

                $isFreeOfferItem = ($item['offer']['role'] ?? null) === 'free';
                if ($isFreeOfferItem) {
                    $unitPrice = 0.0;
                }

                $itemTotal = $unitPrice * $quantity;
                $subtotal += $itemTotal;

                // Calculate per-item commission
                // Fallback rate from event > organizer > tenant > client
                $defaultCommissionRate = $event?->commission_rate
                    ?? $event?->marketplaceOrganizer?->commission_rate
                    ?? $event?->tenant?->commission_rate
                    ?? $client->commission_rate
                    ?? 5;
                $defaultCommissionMode = $event?->commission_mode
                    ?? $event?->marketplaceOrganizer?->default_commission_mode
                    ?? $client->commission_mode
                    ?? 'included';
                // Floor comision per bilet — DOAR cand organizator opt-in via
                // commission_use_floor === true. Cand bifat: comisionul per bilet
                // nu poate fi mai mic decat fixed_commission_default. Cand NU
                // bifat (default pentru toti org-urii existenti): floor-ul e 0
                // -> zero impact fata de comportamentul dinainte.
                // The organizer floor applies to every ticket, 0-lei ones included, unless the
                // type opts out: free-with-code companion, or custom fixed commission of 0.
                $organizerFloorPerTicket = ($event?->marketplaceOrganizer?->commission_use_floor
                        && !($ticketType instanceof TicketType && !$ticketType->allowsCommissionFloor()))
                    ? (float) ($event?->marketplaceOrganizer?->fixed_commission_default ?? 0)
                    : 0.0;

                // Use ticket-type commission override if available
                $itemCommission = 0;
                $itemCommissionMode = $defaultCommissionMode;
                $itemCommissionRate = $defaultCommissionRate;

                if ($ticketType && $ticketType->commission_type) {
                    // Ticket type has its own commission settings
                    $itemCommission = $ticketType->calculateCommission($unitPrice, $defaultCommissionRate, $defaultCommissionMode) * $quantity;
                    $effective = $ticketType->getEffectiveCommission($defaultCommissionRate, $defaultCommissionMode);
                    $itemCommissionRate = $effective['rate'];
                    $itemCommissionMode = $effective['mode'];
                } else {
                    // Use default rate + apply per-ticket floor din organizer
                    $perTicketPct = round($unitPrice * ($defaultCommissionRate / 100), 2);
                    $perTicketEffective = $organizerFloorPerTicket > 0
                        ? max($perTicketPct, $organizerFloorPerTicket)
                        : $perTicketPct;
                    $itemCommission = round($perTicketEffective * $quantity, 2);
                }
                // Aplica floor si pe cazul cu commission_type ticket-type override,
                // in caz ca ticket type-ul are commission_fixed=0 dar organizatorul
                // are un floor global. Doar cand fara commission_fixed propriu.
                if ($ticketType && $ticketType->commission_type && $organizerFloorPerTicket > 0) {
                    $minTotal = round($organizerFloorPerTicket * $quantity, 2);
                    if ($itemCommission < $minTotal) {
                        $itemCommission = $minTotal;
                    }
                }
                // Offer invitations never carry commission, floor included.
                if ($isFreeOfferItem) {
                    $itemCommission = 0.0;
                }
                $totalCommission += $itemCommission;

                // Track on-top commission per item, plus the marketplace VAT on it
                // (the customer pays commission + VAT; included commission carries
                // no VAT here, it is invoiced to the organizer with VAT).
                $itemCommissionVat = 0.0;
                if (in_array($itemCommissionMode, ['on_top', 'added_on_top'])) {
                    $totalOnTopCommission += $itemCommission;
                    if ($marketplaceVatRate > 0 && $itemCommission > 0) {
                        $itemCommissionVat = round($itemCommission * $marketplaceVatRate / 100, 2);
                        $totalCommissionVat += $itemCommissionVat;
                    }
                }

                // Seat-consistency safety net. For seated events the cart
                // item MUST carry exactly as many seat_uids as the quantity
                // — otherwise the ticket-creation loop below silently emits
                // tickets with no seat metadata (no row/seat, not blocked
                // on the map). This protected one observed case where a
                // customer ended up with 3 paid tickets and zero seats
                // because a front-end edge case stripped seat_uids while
                // leaving quantity intact. Reject the whole checkout so
                // they go back and re-pick instead of paying for blanks.
                $itemSeatUids = $item['seat_uids'] ?? [];
                // `has_seating` is not a column — it is computed by the event
                // API (type has rows/sections assigned AND the event has a seat
                // map). Mirror that here, otherwise a client that sends only a
                // quantity (no seat picker) gets tickets without a seat.
                $hasSeatedTicketType = $ticketType
                    && $event
                    && config('seating.enforce_seats_at_checkout', true)
                    && $ticketType->hasSeatingAssigned()
                    && \App\Models\Seating\EventSeatingLayout::where('event_id', $event->id)->published()->exists();
                if (!empty($item['event_seating_id']) || $hasSeatedTicketType || !empty($itemSeatUids)) {
                    if (count($itemSeatUids) !== (int) $quantity) {
                        Log::channel('marketplace')->warning('Checkout: seat/quantity mismatch on seated item', [
                            'client_id' => $client->id,
                            'event_id' => $event?->id ?? $marketplaceEvent?->id,
                            'ticket_type_id' => $ticketType?->id ?? $mktTicketType?->id,
                            'quantity' => $quantity,
                            'seat_uids_count' => count($itemSeatUids),
                            'event_seating_id' => $item['event_seating_id'] ?? null,
                        ]);
                        return $this->error(
                            'Numărul de bilete nu corespunde cu locurile alese pentru ' . ($ticketType?->name ?? $mktTicketType?->name ?? 'unul dintre tipurile de bilete') . '. Te rugăm să te întorci pe pagina evenimentului și să alegi din nou locurile.',
                            422,
                            [
                                'code' => 'seat_quantity_mismatch',
                                'ticket_type_id' => $ticketType?->id ?? $mktTicketType?->id,
                                'expected_seats' => (int) $quantity,
                                'received_seats' => count($itemSeatUids),
                            ]
                        );
                    }
                }

                $processedItems[] = [
                    'event' => $event,
                    'marketplace_event' => $marketplaceEvent,
                    'ticket_type' => $ticketType,
                    'marketplace_ticket_type' => $mktTicketType,
                    'performance_id' => $item['performance_id'] ?? null,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'total' => $itemTotal,
                    'commission_amount' => $itemCommission,
                    'commission_rate' => $itemCommissionRate,
                    'commission_mode' => $itemCommissionMode,
                    'commission_vat' => $itemCommissionVat,
                    'refundable' => (bool) ($mktTicketType?->is_refundable ?? $ticketType?->is_refundable ?? false),
                    'seat_uids' => $item['seat_uids'] ?? [],
                    'seats' => $item['seats'] ?? [],
                    'event_seating_id' => $item['event_seating_id'] ?? null,
                    'visit_date' => $item['visit_date'] ?? null,
                    'vehicle_info' => $item['vehicle_info'] ?? null,
                    'offer' => $item['offer'] ?? null,
                ];

                // Collect seated items for order meta
                if (!empty($item['seat_uids']) && !empty($item['event_seating_id'])) {
                    $seatedItemsMeta[] = [
                        'event_seating_id' => (int) $item['event_seating_id'],
                        'seat_uids' => $item['seat_uids'],
                    ];
                }
            }

            // Two-phase guard against duplicate pending orders from the same
            // customer for the same event:
            //
            // Phase 1 (dedupe — same seats):
            //   Customer re-clicks Cumpără on the same seats. Return the
            //   existing pending order, do NOT create a new one.
            //
            // Phase 2 (auto-cancel — different seats, same event):
            //   Customer switches seats and tries again. Cancel the
            //   previous pending order(s) for this event so the customer
            //   only ever has 1 active pending order per (customer, event).
            //   Releases the old seats automatically.
            //
            // Test orders (source=test_order) skip both guards — QA may
            // need rapid duplicate inserts.
            if (!empty($seatedItemsMeta) && !$isTestOrder) {
                $allRequestedSeatUids = collect($seatedItemsMeta)
                    ->flatMap(fn ($i) => $i['seat_uids'] ?? [])
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                // Resolve event ids touched by the new cart (each processed
                // item carries its own event reference; the order's
                // event_id is null for multi-event flows).
                $newEventIds = collect($processedItems)
                    ->map(fn ($pi) => $pi['event']?->id ?? $pi['marketplace_event']?->id)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                if (!empty($allRequestedSeatUids) && !empty($newEventIds)) {
                    $existingPending = Order::where('marketplace_customer_id', $customer->id)
                        ->where('marketplace_client_id', $client->id)
                        ->where('status', 'pending')
                        ->where(function ($q) {
                            $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                        })
                        ->where('created_at', '>=', now()->subHour())
                        ->where(function ($q) use ($newEventIds) {
                            $q->whereIn('event_id', $newEventIds)
                              ->orWhereIn('marketplace_event_id', $newEventIds);
                        })
                        ->orderByDesc('created_at')
                        ->get(['id', 'order_number', 'total', 'currency', 'meta', 'event_id', 'marketplace_event_id', 'created_at', 'expires_at']);

                    $ordersToCancel = [];
                    foreach ($existingPending as $candidate) {
                        $candidateSeatedItems = is_array($candidate->meta)
                            ? ($candidate->meta['seated_items'] ?? [])
                            : [];
                        $candidateSeatUids = collect($candidateSeatedItems)
                            ->flatMap(fn ($i) => $i['seat_uids'] ?? [])
                            ->filter()
                            ->all();
                        $overlap = array_intersect($allRequestedSeatUids, $candidateSeatUids);

                        if (!empty($overlap)) {
                            // Phase 1: same seats → return existing order.
                            Log::channel('marketplace')->warning('Checkout: dedupe — same customer + overlapping seats', [
                                'customer_id' => $customer->id,
                                'existing_order_id' => $candidate->id,
                                'overlap_seat_uids' => array_values($overlap),
                                'requested_seat_uids' => $allRequestedSeatUids,
                            ]);
                            // Nothing of this request is kept (same as before, the transaction
                            // was simply never committed). Same shape as a new checkout, so the
                            // page goes on to pay the existing order instead of failing.
                            DB::rollBack();
                            return $this->success([
                                'order_id' => $candidate->id,
                                'order_number' => $candidate->order_number,
                                'total' => (float) $candidate->total,
                                'currency' => $candidate->currency,
                                'duplicate' => true,
                                'message' => 'Ai deja o comandă în așteptare pentru aceste locuri. Te trimitem la plata existentă.',
                                'orders' => [[
                                    'id' => $candidate->id,
                                    'order_number' => $candidate->order_number,
                                    'total' => (float) $candidate->total,
                                    'currency' => $candidate->currency,
                                    'expires_at' => $candidate->expires_at?->toIso8601String(),
                                    'download_key' => \App\Support\OrderAccessKey::make($candidate->order_number),
                                    'duplicate' => true,
                                ]],
                                'customer' => [
                                    'id' => $customer->id,
                                    'email' => $customer->email,
                                    'name' => $customer->first_name . ' ' . $customer->last_name,
                                    'has_account' => $customer->password !== null,
                                ],
                                'payment_required' => (float) $candidate->total > 0,
                            ], 'Existing pending order returned');
                        }

                        // Phase 2: different seats, same event → queue for
                        // cancellation. We collect first then cancel after
                        // the loop so a thrown error halfway doesn't leave
                        // half-cancelled state visible to the customer.
                        $ordersToCancel[] = $candidate;
                    }

                    // Phase 2 execute: cancel + release seats for each
                    // queued previous order. Wrapped in a transaction so
                    // either all cancellations succeed or none.
                    if (!empty($ordersToCancel)) {
                        DB::transaction(function () use ($ordersToCancel, $customer) {
                            foreach ($ordersToCancel as $oldOrder) {
                                $oldSeatedItems = is_array($oldOrder->meta)
                                    ? ($oldOrder->meta['seated_items'] ?? [])
                                    : [];
                                $releasedSeats = 0;

                                foreach ($oldSeatedItems as $item) {
                                    if (empty($item['event_seating_id']) || empty($item['seat_uids'])) continue;
                                    // Release ONLY held seats — the status='held'
                                    // filter is sufficient on its own; sold
                                    // seats live in status='sold' and never
                                    // match this update. The previous extra
                                    // sold_to_ticket_id defensive guard
                                    // referenced a column that doesn't exist
                                    // on event_seats and crashed the whole
                                    // checkout (SQLSTATE 42703).
                                    $releasedSeats += \App\Models\Seating\EventSeat::query()
                                        ->where('event_seating_id', $item['event_seating_id'])
                                        ->whereIn('seat_uid', $item['seat_uids'])
                                        ->where('status', 'held')
                                        ->update([
                                            'status' => 'available',
                                            'version' => DB::raw('version + 1'),
                                            'last_change_at' => now(),
                                        ]);

                                    // Drop only this order's own holds (keep
                                    // active holds of other in-checkout
                                    // sessions intact, even if they happened
                                    // to be on the same seats — those will
                                    // re-grab via the available state we just
                                    // restored).
                                    \App\Models\Seating\SeatHold::where('event_seating_id', $item['event_seating_id'])
                                        ->whereIn('seat_uid', $item['seat_uids'])
                                        ->where('expires_at', '<=', now()->addMinutes(60))
                                        ->delete();
                                }

                                // Cancel pending tickets of the old order.
                                \App\Models\Ticket::where('order_id', $oldOrder->id)
                                    ->where('status', 'pending')
                                    ->update(['status' => 'cancelled']);

                                // Mark order cancelled. Don't touch quota_sold
                                // — pending tickets never decremented it on
                                // checkout (only paid/valid tickets do).
                                $oldOrder->update([
                                    'status' => 'cancelled',
                                    'payment_status' => 'cancelled',
                                ]);

                                Log::channel('marketplace')->info('Checkout: auto-cancelled previous pending order for same customer/event with different seats', [
                                    'customer_id' => $customer->id,
                                    'cancelled_order_id' => $oldOrder->id,
                                    'released_seat_count' => $releasedSeats,
                                ]);
                            }
                        });
                    }
                }
            }

            // The seats must be this customer's: not on another live order, held for this
            // order (re-held if the map hold ran out and nobody took them).
            if (!empty($seatedItemsMeta)) {
                $seatClaimError = $this->claimSeatsForOrder($seatedItemsMeta, $this->getSessionId($request), (int) $customer->id, $client->id);
                if ($seatClaimError !== null) {
                    DB::rollBack();
                    return $this->error($seatClaimError, 400, [
                        'code' => 'seats_taken',
                        'reasons' => [$seatClaimError],
                    ]);
                }
            }

            // Apply discount from promo code
            $discount = 0;
            $promoCode = null;
            $promoCodeInput = $request->input('promo_code');
            // Indices into $processedItems that the promo is eligible for.
            // Set inside the matching branch below; used after the discount
            // block to allocate per-ticket discount_amount so views display
            // the correct discounted price only on tickets the coupon
            // actually applied to (instead of spreading proportionally
            // across all tickets in mixed-eligibility carts).
            $eligibleItemIndices = null;

            if ($promoCodeInput) {
                $promoCodeInput = strtoupper(trim($promoCodeInput));

                // Build cart data for validation. Lines of a "Cumperi X primești
                // Y" offer are left out: the offer is already the discount, a
                // promo code never stacks on it.
                $promoItems = collect($processedItems)->filter(fn ($pi) => empty($pi['offer']));
                $promoCartData = [
                    'event_id' => $primaryEvent?->id ?? $primaryMarketplaceEvent?->id,
                    'total' => round((float) $promoItems->sum('total'), 2),
                    'ticket_count' => $promoItems->sum('quantity'),
                    'items' => $promoItems->values()->map(fn ($pi) => [
                        'event_id' => $pi['event']?->id ?? $pi['marketplace_event']?->id,
                        // CouponCodes use TicketType IDs, organizer promos use MarketplaceTicketType IDs
                        'ticket_type_id' => $pi['ticket_type']?->id ?? $pi['marketplace_ticket_type']?->id,
                        'marketplace_ticket_type_id' => $pi['marketplace_ticket_type']?->id,
                        'quantity' => $pi['quantity'],
                        'total' => $pi['total'],
                    ])->all(),
                ];

                // 1. Try organizer promo codes (mkt_promo_codes)
                $orgPromo = MarketplaceOrganizerPromoCode::where('marketplace_client_id', $client->id)
                    ->where('code', $promoCodeInput)
                    ->first();

                $promoRejectReason = null;
                if ($orgPromo) {
                    $validation = $orgPromo->validateForCart($promoCartData, $customer->email);
                    if (!$validation['valid']) {
                        $promoRejectReason = $validation['reason'] ?? null;
                    }
                    if ($validation['valid']) {
                        $calculation = $orgPromo->calculateDiscount($promoCartData);
                        $discount = $calculation['discount_amount'];
                        $promoCode = [
                            'code' => $orgPromo->code,
                            'type' => $orgPromo->type,
                            'value' => (float) $orgPromo->value,
                            'source' => 'organizer',
                            'id' => $orgPromo->id,
                        ];

                        // Track which line items the promo is eligible for
                        // — mirror the same `applies_to` filter the model
                        // uses internally to compute the discount amount.
                        $appliesTo = $orgPromo->applies_to;
                        $eligibleItemIndices = [];
                        if ($appliesTo === 'specific_event') {
                            $targetEventId = (int) $orgPromo->marketplace_event_id;
                            foreach ($processedItems as $idx => $pi) {
                                $eId = (int) ($pi['event']?->id ?? $pi['marketplace_event']?->id ?? 0);
                                if ($eId === $targetEventId) {
                                    $eligibleItemIndices[] = $idx;
                                }
                            }
                        } elseif ($appliesTo === 'ticket_type') {
                            $allowedIds = $orgPromo->getApplicableTicketTypeIdsList();
                            foreach ($processedItems as $idx => $pi) {
                                $ttId = (int) ($pi['marketplace_ticket_type']?->id ?? $pi['ticket_type']?->id ?? 0);
                                if ($ttId > 0 && in_array($ttId, $allowedIds, true)) {
                                    $eligibleItemIndices[] = $idx;
                                }
                            }
                        } elseif ($appliesTo === 'all_events') {
                            // doar liniile de pe evenimentele organizatorilor codului
                            foreach ($processedItems as $idx => $pi) {
                                $eId = (int) ($pi['event']?->id ?? $pi['marketplace_event']?->id ?? 0);
                                if ($orgPromo->coversEvent($eId)) {
                                    $eligibleItemIndices[] = $idx;
                                }
                            }
                        } else {
                            // unrecognized → whole cart
                            $eligibleItemIndices = array_keys($processedItems);
                        }
                    }
                }

                // 2. Try coupon codes (coupon_codes) if no organizer promo matched
                if (!$promoCode) {
                    $coupon = CouponCode::where('marketplace_client_id', $client->id)
                        ->where('code', $promoCodeInput)
                        ->first();

                    if ($coupon && $coupon->isValid()) {
                        // Build the set of event IDs the coupon applies to, combining
                        // applicable_events (explicit list) with marketplace_organizer_id
                        // (all events of that organizer). Either restriction narrows the
                        // discount base; together they intersect.
                        $applicableEventIdsExplicit = !empty($coupon->applicable_events)
                            ? array_map('intval', $coupon->applicable_events)
                            : null;
                        $organizerEventIds = null;
                        if ($coupon->marketplace_organizer_id) {
                            $organizerEventIds = \App\Models\Event::where('marketplace_organizer_id', $coupon->marketplace_organizer_id)
                                ->pluck('id')
                                ->map(fn ($id) => (int) $id)
                                ->all();
                        }

                        $eventMatches = function ($evId) use ($applicableEventIdsExplicit, $organizerEventIds) {
                            $evId = (int) $evId;
                            if ($applicableEventIdsExplicit !== null && !in_array($evId, $applicableEventIdsExplicit, true)) {
                                return false;
                            }
                            if ($organizerEventIds !== null && !in_array($evId, $organizerEventIds, true)) {
                                return false;
                            }
                            return true;
                        };

                        $applicableTicketTypes = $coupon->applicable_ticket_types ?? [];
                        $hasTicketTypeFilter = !empty($applicableTicketTypes);
                        $hasEventFilter = $applicableEventIdsExplicit !== null || $organizerEventIds !== null;

                        // Compute the discount base over items that pass every configured filter.
                        $discountBase = 0.0;
                        if ($hasTicketTypeFilter || $hasEventFilter) {
                            foreach ($promoCartData['items'] as $item) {
                                $itemEventId = (int) ($item['event_id'] ?? 0);
                                if ($hasEventFilter && !$eventMatches($itemEventId)) {
                                    continue;
                                }
                                if ($hasTicketTypeFilter) {
                                    $ttId = (int) ($item['ticket_type_id'] ?? 0);
                                    if (!in_array($ttId, array_map('intval', $applicableTicketTypes), true)) {
                                        continue;
                                    }
                                }
                                $discountBase += (float) ($item['total'] ?? 0);
                            }
                        } else {
                            $discountBase = (float) $promoCartData['total'];
                        }

                        if ($discountBase > 0) {
                            $discount = $coupon->calculateDiscount($discountBase);
                            $promoCode = [
                                'code' => $coupon->code,
                                'type' => $coupon->discount_type === 'percentage' ? 'percentage' : 'fixed',
                                'value' => (float) $coupon->discount_value,
                                'source' => 'coupon',
                                'id' => $coupon->id,
                            ];

                            // Same predicate the loop above used to build
                            // $discountBase — collect the corresponding
                            // $processedItems indices so we can allocate
                            // the discount per ticket later.
                            $eligibleItemIndices = [];
                            foreach ($processedItems as $idx => $pi) {
                                $itemEventId = (int) ($pi['event']?->id ?? $pi['marketplace_event']?->id ?? 0);
                                if ($hasEventFilter && !$eventMatches($itemEventId)) {
                                    continue;
                                }
                                if ($hasTicketTypeFilter) {
                                    $ttId = (int) ($pi['ticket_type']?->id ?? 0);
                                    if (!in_array($ttId, array_map('intval', $applicableTicketTypes), true)) {
                                        continue;
                                    }
                                }
                                $eligibleItemIndices[] = $idx;
                            }
                            if (empty($eligibleItemIndices)) {
                                // No-filter case: $discountBase fell back
                                // to $subtotal, so every item is eligible.
                                $eligibleItemIndices = array_keys($processedItems);
                            }
                        }
                    }
                }
            } elseif (isset($cart) && $cart->promo_code) {
                // Fallback: read from database cart (legacy)
                $promoCode = $cart->promo_code;
                $discount = (float) ($cart->discount ?? 0);
                // No eligibility info from the legacy cart — assume all
                // items eligible so the discount spreads over the whole
                // cart (matches previous behavior).
                $eligibleItemIndices = array_keys($processedItems);
            }

            // Offer lines never take a share of the promo code.
            if (is_array($eligibleItemIndices)) {
                $beforeOfferFilter = count($eligibleItemIndices);
                $eligibleItemIndices = array_values(array_filter(
                    $eligibleItemIndices,
                    fn ($idx) => empty($processedItems[$idx]['offer'])
                ));
                // The code only matched offer lines: nothing left to discount.
                if ($beforeOfferFilter > 0 && empty($eligibleItemIndices) && $discount > 0) {
                    $discount = 0;
                    $promoCode = null;
                }
            }

            // A code the customer entered but that no longer applies is never dropped silently:
            // the page showed the discounted total, so stop here and say why (nothing is kept).
            if ($promoCodeInput && !$promoCode && !$isTestOrder) {
                DB::rollBack();
                $reason = $promoRejectReason ?? null;
                return $this->error(
                    'Codul de reducere ' . $promoCodeInput . ' nu se mai poate aplica' . ($reason ? ': ' . rtrim($reason, '.') : '') . '. L-am scos din coș, verifică totalul și apasă din nou Plătește.',
                    422,
                    ['code' => 'promo_invalid', 'promo_code' => $promoCodeInput]
                );
            }

            // Allocate the order-level discount across line items.
            // Eligible items share the discount proportionally to their
            // line total; non-eligible items keep their full price. This
            // map is persisted onto each ticket's meta so views and PDFs
            // can show the exact per-ticket discount even when the promo
            // only covered a subset of the cart.
            $discountPerItem = []; // idx in $processedItems => discount RON
            if ($discount > 0 && is_array($eligibleItemIndices) && count($eligibleItemIndices) > 0) {
                $eligibleBase = 0.0;
                foreach ($eligibleItemIndices as $idx) {
                    $eligibleBase += (float) ($processedItems[$idx]['total'] ?? 0);
                }
                if ($eligibleBase > 0) {
                    $allocated = 0.0;
                    $lastIdx = end($eligibleItemIndices);
                    foreach ($eligibleItemIndices as $idx) {
                        if ($idx === $lastIdx) {
                            // Give the remainder to the last eligible
                            // line so allocations sum exactly to $discount
                            // (avoids penny drift from rounding).
                            $discountPerItem[$idx] = round($discount - $allocated, 2);
                        } else {
                            $share = round(((float) $processedItems[$idx]['total'] / $eligibleBase) * $discount, 2);
                            $discountPerItem[$idx] = $share;
                            $allocated += $share;
                        }
                    }
                }
            }

            // Determine primary commission mode (for order-level meta)
            $commissionMode = $primaryEvent?->commission_mode
                ?? $primaryEvent?->marketplaceOrganizer?->default_commission_mode
                ?? $client->commission_mode
                ?? 'included';

            // Calculate weighted average commission rate
            $avgCommissionRate = $subtotal > 0 ? round(($totalCommission / $subtotal) * 100, 2) : 0;

            $netAmount = $subtotal - $discount;

            // Return fee: the page sends it, the server works it out from the settings too. In
            // 'enforce' mode (config payments.server_fees) the server's figure is charged;
            // in 'log' mode the difference is only logged, to check both agree before enforcing.
            $serverFeesEnforced = config('payments.server_fees', 'log') === 'enforce' && !$isTestOrder;
            if ($hasInsurance) {
                $expectedInsuranceNet = $this->expectedInsuranceNet($client, $processedItems);
                if ($expectedInsuranceNet === null || abs($expectedInsuranceNet - $insuranceNet) > 0.01) {
                    Log::channel('marketplace')->warning('Checkout: insurance amount differs from settings', [
                        'client_id' => $client->id,
                        'client_net' => $insuranceNet,
                        'expected_net' => $expectedInsuranceNet,
                        'enforced' => $serverFeesEnforced,
                    ]);
                    if ($serverFeesEnforced) {
                        $insuranceNet = (float) ($expectedInsuranceNet ?? 0);
                        $hasInsurance = $insuranceNet > 0;
                        $insuranceVat = ($marketplaceVatRate > 0 && $insuranceNet > 0) ? round($insuranceNet * $marketplaceVatRate / 100, 2) : 0;
                        $insuranceAmount = round($insuranceNet + $insuranceVat, 2);
                        $insurancePerTicket = ($totalTicketCount ?? 0) > 0 ? round($insuranceAmount / $totalTicketCount, 2) : 0;
                    }
                }
            }

            // Final order total — add only the on-top portion of commission
            $orderTotal = $netAmount;
            if ($hasInsurance && $insuranceAmount > 0) {
                $orderTotal += $insuranceAmount;
            }
            if ($totalOnTopCommission > 0) {
                $orderTotal += $totalOnTopCommission;
            }
            $totalCommissionVat = round($totalCommissionVat, 2);
            if ($totalCommissionVat > 0) {
                $orderTotal += $totalCommissionVat;
            }


            // Cultural card surcharge
            // The client sends it NET; the customer pays it plus the marketplace
            // VAT. $culturalCardSurcharge is the gross (stored as before).
            $culturalCardSurcharge = 0;
            $culturalCardVat = 0.0;
            if ($request->input('payment_method') === 'card_cultural' && $request->has('cultural_card_surcharge')) {
                $culturalCardNet = round((float) $request->input('cultural_card_surcharge'), 2);
                // Same as the page: the surcharge percent on everything before it.
                $culturalPercent = $this->culturalCardSurchargePercent($client);
                $expectedCulturalNet = $culturalPercent === null ? null : round(max(0, $orderTotal) * $culturalPercent / 100, 2);
                if ($expectedCulturalNet === null || abs($expectedCulturalNet - $culturalCardNet) > 0.01) {
                    Log::channel('marketplace')->warning('Checkout: cultural card surcharge differs from settings', [
                        'client_id' => $client->id,
                        'client_net' => $culturalCardNet,
                        'expected_net' => $expectedCulturalNet,
                        'base' => round($orderTotal, 2),
                        'enforced' => $serverFeesEnforced,
                    ]);
                    if ($serverFeesEnforced && $expectedCulturalNet !== null) {
                        $culturalCardNet = $expectedCulturalNet;
                    }
                }
                $culturalCardVat = ($marketplaceVatRate > 0 && $culturalCardNet > 0) ? round($culturalCardNet * $marketplaceVatRate / 100, 2) : 0.0;
                $culturalCardSurcharge = round($culturalCardNet + $culturalCardVat, 2);
                $orderTotal += $culturalCardSurcharge;
            }

            // ============================================================
            // Loyalty points paid at checkout. Taken off the customer total BEFORE the processing fee (the fee applies
            // to what is charged). Capped on the ticket value after promo codes; funded by the marketplace, so they are
            // stored in points_used / points_discount and never in discount_amount (the organizer's promo discount).
            // ============================================================
            $loyalty = app(\App\Services\Gamification\MarketplaceLoyaltyService::class);
            $pointsQuote = ['points' => 0, 'discount' => 0.0, 'error' => null];
            if (!$isTestOrder && (int) ($validated['points_to_use'] ?? 0) > 0) {
                $pointsQuote = $loyalty->quote($client, $this->loyaltyCustomer(), (string) $validated['customer']['email'], max(0.0, (float) $netAmount), (int) $validated['points_to_use']);
                if ($pointsQuote['error']) {
                    DB::rollBack();
                    return $this->error($pointsQuote['error'], 422, ['code' => 'points_invalid']);
                }
                $orderTotal = round($orderTotal - $pointsQuote['discount'], 2);
            }

            // Card cadou: se scade din totalul plătit de client, înaintea taxei de procesare.
            // Organizatorul primește prețul întreg (ca la puncte: nu e reducere).
            $giftCard = null;
            $giftCardAmount = 0.0;
            $giftInput = (array) ($validated['gift_card'] ?? []);
            // La comenzile de test (previzualizare) merge doar un card de test: se scade prețul real, comanda rămâne 0.
            if (!empty($giftInput['code']) && $orderTotal > 0) {
                if (\App\Services\GiftCards\GiftCardGuard::blocked($request, (string) $giftInput['code'])) {
                    DB::rollBack();
                    return $this->error('Prea multe încercări pentru acest card cadou. Încearcă din nou peste o oră.', 429, ['code' => 'gift_card_invalid']);
                }
                try {
                    $giftCard = \App\Services\GiftCards\GiftCardRedemptions::lockUsable($client->id, (string) $giftInput['code'], (string) ($giftInput['pin'] ?? ''), $isTestOrder);
                } catch (\DomainException $e) {
                    DB::rollBack();
                    \App\Services\GiftCards\GiftCardGuard::fail($request, (string) $giftInput['code']);
                    return $this->error($e->getMessage(), 422, ['code' => 'gift_card_invalid']);
                }
                $giftCardAmount = round(min((float) $giftCard->balance, $orderTotal), 2);
                $orderTotal = round($orderTotal - $giftCardAmount, 2);
            }

            // ============================================================
            // F3 — Payment processing fee snapshot
            //
            // Per F1 spec, fee = floor(subtotal * percent / 100) + fixed_cents
            // applied on the customer-visible subtotal (ticket + commission +
            // insurance + cultural surcharge — i.e. $orderTotal up to this
            // point, BEFORE the fee itself).
            //
            // Kill switch: marketplace.payment_fees IS NULL → calculator
            // returns all-zero, $orderTotal stays identical. Backward-compat
            // for Ambilet / Tics is preserved.
            // ============================================================
            $processingFee = [
                'fee_cents'        => 0,
                'pass_to_customer' => false,
                'provider'         => null,
                'percent_rate'     => null,
                'fixed_cents'      => null,
                'active'           => false,
            ];
            $isCardPayment = in_array($request->input('payment_method', 'card'), ['card', 'card_cultural'], true);
            // Only meaningful for paid card transactions — test orders, free
            // orders, and non-card payments skip the snapshot entirely.
            if (! $isTestOrder && $orderTotal > 0 && $isCardPayment) {
                $calc = app(\App\Services\Payments\ProcessingFeeCalculator::class);
                $subtotalCents = (int) round($orderTotal * 100);
                $organizer = $primaryOrganizerId
                    ? \App\Models\MarketplaceOrganizer::find($primaryOrganizerId)
                    : null;
                // Provider key — default 'stripe' for card payments. Marketplaces
                // that haven't configured 'stripe' in payment_fees.providers get
                // all-zero back from the calculator (no fee, no change to total).
                $providerKey = 'stripe';
                $processingFee = $calc->compute($client, $organizer, $providerKey, $subtotalCents);

                if ($processingFee['pass_to_customer'] && $processingFee['fee_cents'] > 0) {
                    $orderTotal += $processingFee['fee_cents'] / 100;
                }
            }

            $currency = isset($cart) ? $cart->currency : ($client->currency ?? 'RON');
            $isMultiEvent = count($eventIds) > 1;
            // Mai multe evenimente, dar toate ale aceluiași organizator: comanda e a lui
            // (altfel nu apare în panoul lui și nu pleacă CAPI / recordSale).
            $singleCartOrganizerId = count($cartOrganizerIds) === 1 ? (array_key_first($cartOrganizerIds) ?: null) : null;

            // Create single order
            // Auto-confirm: test orders AND free orders (total = 0)
            $isFreeOrder = !$isTestOrder && $orderTotal <= 0;
            $isAutoConfirmed = $isTestOrder || $isFreeOrder;
            // plătită integral cu cardul cadou: confirmată pe loc, dar nu e gratuită
            $paidByGiftCard = $isFreeOrder && $giftCardAmount > 0;

            // Newsletter attribution — JS sends `nl` from URL/localStorage
            // (see resources/marketplaces/ambilet/assets/js/newsletter-attribution.js).
            // Validate against the marketplace so a forged value can't
            // credit an unrelated organizer.
            $newsletterAttributionId = null;
            $nlRaw = $request->input('newsletter_attribution_id') ?? $request->input('nl');
            if (is_numeric($nlRaw) && (int) $nlRaw > 0) {
                $nlId = (int) $nlRaw;
                $nlExists = \DB::table('marketplace_newsletters')
                    ->where('id', $nlId)
                    ->where('marketplace_client_id', $client->id)
                    ->exists();
                if ($nlExists) $newsletterAttributionId = $nlId;
            }

            $order = Order::create([
                'marketplace_client_id' => $client->id,
                'marketplace_organizer_id' => $isMultiEvent ? $singleCartOrganizerId : $primaryOrganizerId,
                'newsletter_attribution_id' => $newsletterAttributionId,
                // Strict path: the order carries the ?nl= URL param /
                // localStorage value. Loose 'email_match' is set later by
                // OrderObserver when the URL flow misses (in-app browser,
                // cross-device, cleared storage).
                'attribution_method' => $newsletterAttributionId ? 'url_param' : null,
                'tenant_id' => $primaryEvent?->tenant_id,
                'marketplace_customer_id' => $customer->id,
                'event_id' => $isMultiEvent ? null : ($primaryEvent?->id),
                'marketplace_event_id' => $isMultiEvent ? null : ($primaryMarketplaceEvent?->id),
                'order_number' => ($isTestOrder ? 'TEST-' : 'MKT-') . strtoupper(Str::random(8)),
                'status' => $isAutoConfirmed ? 'completed' : 'pending',
                'payment_status' => $isTestOrder ? 'test' : ($isFreeOrder ? ($paidByGiftCard ? 'paid' : 'free') : 'pending'),
                'subtotal' => $isTestOrder ? 0 : $subtotal,
                'discount_amount' => $isTestOrder ? 0 : $discount,
                'commission_rate' => $isTestOrder ? 0 : $avgCommissionRate,
                'commission_amount' => $isTestOrder ? 0 : $totalCommission,
                'total' => $isTestOrder ? 0 : $orderTotal,
                'points_used' => $pointsQuote['points'],
                'points_discount' => $pointsQuote['discount'],
                // F3 — processing fee snapshot. Zero for marketplaces without
                // payment_fees configured (kill switch active). Stays bit-identical
                // to legacy behavior on Ambilet / Tics.
                'processing_fee_cents'        => $isTestOrder ? 0 : (int) ($processingFee['fee_cents'] ?? 0),
                'processing_fee_passed'       => (bool) ($processingFee['pass_to_customer'] ?? false),
                'processing_fee_provider'     => $processingFee['provider'] ?? null,
                'processing_fee_percent_rate' => $processingFee['percent_rate'] ?? null,
                'processing_fee_fixed_cents'  => $processingFee['fixed_cents'] ?? null,
                'currency' => $currency,
                'locale' => $checkoutLocale,
                'source' => $isTestOrder ? 'test_order' : (($isFreeOrder && !$paidByGiftCard) ? 'marketplace_free' : 'marketplace'),
                'customer_email' => $customer->email,
                'customer_name' => $customer->first_name . ' ' . $customer->last_name,
                'customer_phone' => $customer->phone,
                'expires_at' => $isAutoConfirmed ? null : now()->addMinutes(15),
                'paid_at' => $isAutoConfirmed ? now() : null,
                'meta' => array_merge([
                    'cart_id' => isset($cart) ? $cart->id : null,
                    'promo_code' => $promoCode,
                    'loyalty_points' => $pointsQuote['points'] > 0 ? ['used' => $pointsQuote['points'], 'discount' => $pointsQuote['discount']] : null,
                    'beneficiaries' => $validated['beneficiaries'] ?? [],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    // Real visitor signals for the server-side Purchase (Meta CAPI / TikTok)
                    ...\App\Support\VisitorSignals::from($request),
                    ...\App\Support\WhitelabelOrder::checkoutMeta($request),
                    'ticket_insurance' => $hasInsurance && $insuranceAmount > 0,
                    'insurance_amount' => $hasInsurance ? $insuranceAmount : 0,
                    'cultural_card_surcharge' => $culturalCardSurcharge > 0 ? $culturalCardSurcharge : null,
                    'payment_method' => $isTestOrder ? 'test' : ($paidByGiftCard ? 'gift_card' : $request->input('payment_method', 'card')),
                    'commission_mode' => $commissionMode,
                    'commission_details' => collect($processedItems)->map(fn ($pi) => [
                        'ticket_type' => ($pi['marketplace_ticket_type']?->name ?? $pi['ticket_type']?->name ?? 'Bilet'),
                        'quantity' => $pi['quantity'],
                        'unit_price' => $pi['unit_price'],
                        'total' => $pi['total'],
                        'commission_rate' => $pi['commission_rate'],
                        'commission_amount' => $pi['commission_amount'],
                        'commission_mode' => $pi['commission_mode'],
                    ] + ($marketplaceVatRate > 0 ? ['commission_vat' => $pi['commission_vat'] ?? 0.0] : []))->all(),
                    'multi_event' => $isMultiEvent,
                    'event_ids' => array_keys($eventIds),
                    'seated_items' => $seatedItemsMeta,
                ], $isTestOrder ? ['is_test_order' => true] : [],
                // Marketplace VAT snapshot (only for VAT-payer marketplaces). The
                // amounts above stay NET (commission_amount, commission_details);
                // insurance_amount is the gross the customer paid.
                $marketplaceVatRate > 0 ? [
                    'vat_rate' => $marketplaceVatRate,
                    'commission_on_top_amount' => round($totalOnTopCommission, 2),
                    'commission_vat_amount' => $totalCommissionVat,
                    'insurance_net' => $hasInsurance ? $insuranceNet : 0,
                    'insurance_vat' => $hasInsurance ? $insuranceVat : 0,
                    'cultural_card_vat' => $culturalCardVat,
                ] : []),
            ]);

            // Card cadou: suma iese de pe card odată cu comanda (rând blocat mai sus).
            // Se întoarce prin GiftCardRedemptionObserver dacă comanda nu se plătește.
            if ($giftCard && $giftCardAmount > 0) {
                $order->forceFill(['gift_card_amount' => $giftCardAmount, 'gift_card_codes' => [$giftCard->code]])->saveQuietly();
                try {
                    \App\Services\GiftCards\GiftCardRedemptions::consume($giftCard, $giftCardAmount, $order);
                } catch (\DomainException $e) {
                    DB::rollBack();
                    return $this->error($e->getMessage(), 422, ['code' => 'gift_card_invalid']);
                }
            }

            // The points leave the balance with the order (locked: two tabs can't spend them twice). Given back by
            // LoyaltyOrderObserver if the order is never paid or is refunded.
            if ($pointsQuote['points'] > 0) {
                $loyalty->spendForOrder($order, $pointsQuote['points']);
            }
            $this->rememberReferral($client->id, $customer->id, $validated['referral_code'] ?? null);

            // Create order items and pending tickets
            $ticketIndex = 0;
            foreach ($processedItems as $idx => $item) {
                $itemDiscountTotal = (float) ($discountPerItem[$idx] ?? 0);
                $perTicketDiscount = ($item['quantity'] > 0 && $itemDiscountTotal > 0)
                    ? round($itemDiscountTotal / $item['quantity'], 2)
                    : 0;
                $mtt = $item['marketplace_ticket_type'];
                $tt = $item['ticket_type'];
                $event = $item['event'];
                $marketplaceEvent = $item['marketplace_event'];

                if ($mtt) {
                    $itemName = is_array($mtt->name)
                        ? ($mtt->name['ro'] ?? $mtt->name['en'] ?? array_values($mtt->name)[0] ?? 'Bilet')
                        : ($mtt->name ?? 'Bilet');
                } elseif ($tt) {
                    $itemName = is_array($tt->name)
                        ? ($tt->name['ro'] ?? $tt->name['en'] ?? array_values($tt->name)[0] ?? 'Bilet')
                        : ($tt->name ?? 'Bilet');
                } else {
                    $itemName = 'Bilet';
                }

                $itemOffer = is_array($item['offer'] ?? null) ? $item['offer'] : null;
                $isFreeOfferItem = ($itemOffer['role'] ?? null) === 'free';
                if ($isFreeOfferItem && !empty($itemOffer['label'])) {
                    $itemName = $itemOffer['label'];
                }

                $orderItem = $order->items()->create([
                    'ticket_type_id' => $tt->id ?? $mtt->id ?? null,
                    'performance_id' => $item['performance_id'] ?? null,
                    'name' => $itemName,
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'total' => $item['total'],
                    'meta' => array_filter([
                        'event_id' => $event?->id ?? $marketplaceEvent?->id,
                        'offer' => $itemOffer ? \Illuminate\Support\Arr::except($itemOffer, ['label']) : null,
                    ], fn ($v) => $v !== null),
                ]);

                for ($i = 0; $i < $item['quantity']; $i++) {
                    $beneficiary = $validated['beneficiaries'][$ticketIndex] ?? null;

                    $seatUid = $item['seat_uids'][$i] ?? null;
                    $seatInfo = null;
                    if ($seatUid && !empty($item['seats'])) {
                        foreach ($item['seats'] as $seat) {
                            if (($seat['seat_uid'] ?? null) === $seatUid) {
                                $seatInfo = $seat;
                                break;
                            }
                        }
                    }

                    $seatLabel = null;
                    $seatMeta = null;

                    if ($seatUid) {
                        $labelParts = [];
                        if ($seatInfo) {
                            if (!empty($seatInfo['section_name'])) {
                                $labelParts[] = $seatInfo['section_name'];
                            }
                            if (!empty($seatInfo['row_label'])) {
                                $labelParts[] = 'Row ' . $seatInfo['row_label'];
                            }
                            if (!empty($seatInfo['seat_label'])) {
                                $labelParts[] = 'Seat ' . $seatInfo['seat_label'];
                            }
                        }
                        $seatLabel = !empty($labelParts) ? implode(', ', $labelParts) : $seatUid;

                        $seatMeta = [
                            'seat_uid' => $seatUid,
                            'event_seating_id' => $item['event_seating_id'],
                            'section_name' => $seatInfo['section_name'] ?? null,
                            'row_label' => $seatInfo['row_label'] ?? null,
                            'seat_number' => $seatInfo['seat_label'] ?? null,
                        ];
                    }

                    $ticketMeta = $seatMeta ?? [];
                    // "Cumperi X primești Y": both sides of the group carry it, so a
                    // refund can take the whole offer back together.
                    if ($itemOffer) {
                        $ticketMeta['offer'] = \Illuminate\Support\Arr::except($itemOffer, ['label']);
                        if ($isFreeOfferItem) {
                            $ticketMeta['is_invitation'] = true;
                            $ticketMeta['label_override'] = $itemOffer['label'] ?? $itemName;
                        }
                    }
                    if ($hasInsurance && $insurancePerTicket > 0 && !$isFreeOfferItem) {
                        $ticketMeta['has_insurance'] = true;
                        $ticketMeta['insurance_amount'] = $insurancePerTicket;
                    }
                    if ($discount > 0) {
                        // Always write per-ticket discount when the order
                        // has any discount — including 0 for ineligible
                        // tickets in mixed-eligibility carts. The 0
                        // explicitly tells getEffectivePrice "don't fall
                        // back to the proportional approximation for this
                        // ticket", so non-covered tickets display their
                        // full price instead of an incorrect fraction.
                        $ticketMeta['discount_amount'] = $perTicketDiscount;
                    }

                    // Leisure venue metadata
                    if (!empty($item['visit_date'])) {
                        $ticketMeta['visit_date'] = $item['visit_date'];
                    }
                    if (!empty($item['vehicle_info'])) {
                        $ticketMeta['vehicle_info'] = $item['vehicle_info'];
                    }
                    // Tour slot time (guided tours)
                    $tourSlot = $item['meta']['tour_slot_time'] ?? $item['tour_slot_time'] ?? null;
                    if ($tourSlot) {
                        $ticketMeta['tour_slot_time'] = $tourSlot;
                    }

                    // Detecteaza pachet — daca da, creez bilet "umbrella" (pt raportare)
                    // + N bilete-componente scanabile (unul pentru fiecare package_output).
                    // Consistent cu flow-ul POS (LeisureController::posSale line 1259-1365).
                    // Fara asta, un pachet cumparat online genera 1 singur bilet cu numele
                    // pachetului -> nu poti scana componentele la intrare.
                    $isPackage = ($tt && ($tt->service_category ?? null) === 'package');
                    $packageOutputs = ($isPackage && is_array($tt->meta['package_outputs'] ?? null))
                        ? $tt->meta['package_outputs']
                        : [];

                    $mainTicket = Ticket::create([
                        'marketplace_client_id' => $client->id,
                        'tenant_id' => $event?->tenant_id,
                        'order_id' => $order->id,
                        'order_item_id' => $orderItem->id,
                        'event_id' => $event?->id,
                        'marketplace_event_id' => $marketplaceEvent?->id,
                        'ticket_type_id' => $tt->id ?? null,
                        'marketplace_ticket_type_id' => $mtt->id ?? null,
                        'performance_id' => $item['performance_id'] ?? null,
                        'marketplace_customer_id' => $customer->id,
                        'code' => strtoupper(Str::random(8)),
                        'barcode' => Str::uuid()->toString(),
                        // B6: ticket mosteneste locale-ul order-ului (NULL = fallback 'ro' la randare)
                        'locale' => $checkoutLocale,
                        'status' => $isAutoConfirmed ? 'valid' : 'pending',
                        'price' => $isTestOrder ? 0 : $item['unit_price'],
                        'seat_label' => $seatLabel,
                        // Denormalised seat_uid for the partial unique index
                        // (migration 2026_05_22_110000). Kept in sync with
                        // meta.seat_uid so the DB can enforce the
                        // no-double-booking invariant. Null for general
                        // admission tickets.
                        'seat_uid' => $seatUid ?? null,
                        'attendee_name' => $beneficiary['name'] ?? null,
                        'attendee_email' => $beneficiary['email'] ?? null,
                        'meta' => $this->buildTicketMeta($ticketMeta, $isPackage, $packageOutputs, $tt),
                    ]);

                    // Fan-out pachet: pentru fiecare package_output, creez N bilete-componente
                    // (cu price=0, meta.from_package=true si meta.parent_package_ticket_id).
                    // Componentele sunt scanabile la intrare; parintele apare pe raport ca tranzactie.
                    if ($isPackage && !empty($packageOutputs)) {
                        $this->fanOutPackageComponents(
                            $mainTicket,
                            $packageOutputs,
                            $order,
                            $orderItem,
                            $client,
                            $event,
                            $marketplaceEvent,
                            $customer,
                            $beneficiary,
                            $checkoutLocale,
                            $isAutoConfirmed,
                            $item['visit_date'] ?? null
                        );
                    }

                    $ticketIndex++;
                }

                // Leisure group ticket bonus: la fiecare multiplu de min_per_order
                // cumparat, emite +1 bilet GRATUIT pentru ghid daca operatorul
                // a bifat group_includes_guide. Bilet emis pe acelasi ticket_type
                // (pentru raportare/control acces), pret 0, marcat cu
                // meta.guide_bonus=true + meta.label_override pentru randare PDF.
                if (
                    isset($tt) && $tt
                    && !empty($tt->meta['is_group_ticket'])
                    && !empty($tt->meta['group_includes_guide'])
                ) {
                    // Emite 1 SINGUR bilet gratuit pentru ghid pe order, indiferent de multipli.
                    // Vechea logica proportionala (intdiv qty/min) genera 3 ghizi pentru qty=24 min=8
                    // — nu aveam nevoie de asta (1 ghid coordoneaza tot grupul, nu 3).
                    $minPerGroup = max(1, (int) ($tt->min_per_order ?? 1));
                    $bonusCount = ((int) $item['quantity']) >= $minPerGroup ? 1 : 0;
                    $guideLabel = trim((string) ($tt->meta['group_guide_label'] ?? '')) ?: 'Ghid grup';
                    if ($bonusCount > 0) {
                        // Guide bonus tickets are real rows in the tickets table
                        // in active state (valid/pending) — same as the paid ones —
                        // so quota_sold has to count them or it drifts by 1 per
                        // group order. The atomic reservation loop above only
                        // incremented by $quantity (paid), not by $quantity+bonus.
                        // Increment separately here so the fix stays local to the
                        // bonus branch — no impact on the reservation cap check
                        // (paid quantity is what customers can select against the
                        // cap; the +1 guide is a business decision that CAN push
                        // effective attendance above quota_total, which is the
                        // organizer's setup responsibility). Idempotency: this
                        // runs once per order-item, so double-fire is impossible.
                        if (! $isTestOrder) {
                            TicketType::where('id', $tt->id)->increment('quota_sold', $bonusCount);
                        }
                    }
                    for ($g = 0; $g < $bonusCount; $g++) {
                        Ticket::create([
                            'marketplace_client_id' => $client->id,
                            'tenant_id' => $event?->tenant_id,
                            'order_id' => $order->id,
                            'order_item_id' => $orderItem->id,
                            'event_id' => $event?->id,
                            'marketplace_event_id' => $marketplaceEvent?->id,
                            'ticket_type_id' => $tt->id ?? null,
                            'marketplace_ticket_type_id' => $mtt->id ?? null,
                            'performance_id' => $item['performance_id'] ?? null,
                            'marketplace_customer_id' => $customer->id,
                            'code' => strtoupper(Str::random(8)),
                            'barcode' => Str::uuid()->toString(),
                            'locale' => $checkoutLocale,
                            'status' => $isAutoConfirmed ? 'valid' : 'pending',
                            'price' => 0,
                            'meta' => [
                                'guide_bonus' => true,
                                'label_override' => $guideLabel,
                                'visit_date' => $item['visit_date'] ?? null,
                            ],
                        ]);
                    }
                }
            }

            // Increment promo code usage
            if ($promoCode && isset($promoCode['code'])) {
                $promoSource = $promoCode['source'] ?? null;
                if ($promoSource === 'organizer' && !empty($promoCode['id'])) {
                    $orgPromoModel = MarketplaceOrganizerPromoCode::find($promoCode['id']);
                    if ($orgPromoModel) {
                        $orgPromoModel->recordUsage($order, $discount, $customer, $request->ip());
                    }
                } elseif ($promoSource === 'coupon' && !empty($promoCode['id'])) {
                    CouponCode::where('id', $promoCode['id'])->increment('current_uses');
                } else {
                    // Legacy fallback
                    MarketplacePromoCode::where('code', $promoCode['code'])->increment('times_used');
                }
            }

            // Extend seat holds to match order expiration
            $orderExpiresAt = now()->addMinutes(15);
            foreach ($seatedItemsMeta as $seatedItem) {
                \App\Models\Seating\SeatHold::where('event_seating_id', $seatedItem['event_seating_id'])
                    ->whereIn('seat_uid', $seatedItem['seat_uids'])
                    ->update(['expires_at' => $orderExpiresAt]);

                Log::channel('marketplace')->info('Checkout: Extended seat holds for payment', [
                    'client_id' => $client->id,
                    'event_seating_id' => $seatedItem['event_seating_id'],
                    'seat_count' => count($seatedItem['seat_uids']),
                    'hold_extended_to' => $orderExpiresAt->toIso8601String(),
                ]);
            }

            // Build event name for response
            $eventName = 'Comandă';
            if ($primaryEvent) {
                $title = $primaryEvent->getTranslation('title', 'ro');
                if (is_string($title) && $title !== '') {
                    $eventName = $title;
                } elseif (is_array($title)) {
                    $eventName = $title['ro'] ?? $title['en'] ?? reset($title) ?: 'Event';
                }
                if ($isMultiEvent) {
                    $eventName .= ' + ' . (count($eventIds) - 1) . ' alt' . (count($eventIds) > 2 ? 'e evenimente' : ' eveniment');
                }
            }

            // Clear the cart if it exists in database
            if (isset($cart)) {
                $cart->clearItems();
                $cart->save();
            }

            DB::commit();

            // Plătită integral cu cardul cadou: nu trece prin plată, deci soldul
            // organizatorului se reface din bilete (prețul întreg)
            if ($paidByGiftCard && $order->marketplace_organizer_id) {
                \App\Jobs\RecomputeOrganizerBalanceJob::schedule((int) $order->marketplace_organizer_id);
            }

            // Free orders never reach the payment callback, so their seats are marked sold here
            // (PaymentController does the same after a paid order).
            if ($isFreeOrder && !empty($seatedItemsMeta)) {
                foreach ($seatedItemsMeta as $seatedItem) {
                    try {
                        $confirmResult = $this->seatHoldService->confirmPurchase(
                            (int) $seatedItem['event_seating_id'],
                            $seatedItem['seat_uids'],
                            'free-order',
                            0
                        );
                        if (!empty($confirmResult['failed'])) {
                            app(\App\Http\Controllers\Api\MarketplaceClient\PaymentController::class)
                                ->confirmSeatsOneByOne($order, (int) $seatedItem['event_seating_id'], (array) $seatedItem['seat_uids'], $this->seatHoldService);
                        }
                    } catch (\Throwable $e) {
                        Log::channel('marketplace')->error('Failed to confirm seats for free order', [
                            'order_id' => $order->id,
                            'event_seating_id' => $seatedItem['event_seating_id'],
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            }

            // Confirmarea email pentru comenzile FREE / TEST auto-confirmate DIRECT in checkout.
            // Pentru comenzile paid, email-ul se trimite din PaymentController dupa Netopia
            // callback (line 407-410 in PaymentController). Free orders (100% discount code /
            // ticket gratuit) nu ajung in PaymentController -> daca nu trimitem aici, clientul
            // NU primeste niciun email de confirmare.
            if ($isAutoConfirmed && !$isTestOrder && $order->customer_email && $client) {
                try {
                    // sendOrderConfirmationEmail e public method pe PaymentController — o instantiem
                    // via container ca sa mostenim toate dependintele. E logica identica cu email-ul
                    // trimis pentru comenzile paid.
                    app(\App\Http\Controllers\Api\MarketplaceClient\PaymentController::class)
                        ->sendOrderConfirmationEmail($order);
                } catch (\Throwable $e) {
                    Log::channel('marketplace')->error('Failed to send free-order confirmation email', [
                        'order_id' => $order->id,
                        'customer_email' => $order->customer_email,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // Send account created email with set-password link
            // Uses marketplace mail transport (same as order confirmation) for reliable delivery
            if ($autoCreatedPassword) {
                try {
                    // Generate password reset token so user can set their own password
                    $setPasswordToken = \Illuminate\Support\Str::random(64);
                    DB::table('marketplace_password_resets')
                        ->where('email', $customer->email)
                        ->where('type', 'customer')
                        ->where('marketplace_client_id', $client->id)
                        ->delete();
                    DB::table('marketplace_password_resets')->insert([
                        'email' => $customer->email,
                        'type' => 'customer',
                        'marketplace_client_id' => $client->id,
                        'token' => Hash::make($setPasswordToken),
                        'created_at' => now(),
                    ]);

                    $this->sendAccountCreatedEmail($client, $customer, $setPasswordToken);
                } catch (\Exception $e) {
                    Log::channel('marketplace')->warning('Failed to send account created email', [
                        'customer_id' => $customer->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // Build response (keep orders array format for backwards compatibility)
            $orders = [[
                'id' => $order->id,
                'order_number' => $order->order_number,
                'event' => [
                    'id' => $primaryEvent?->id ?? $primaryMarketplaceEvent?->id,
                    'name' => $eventName,
                ],
                'subtotal' => (float) $order->subtotal,
                'discount' => (float) $order->discount_amount,
                'insurance' => (float) ($hasInsurance ? $insuranceAmount : 0),
                'insurance_vat' => (float) ($hasInsurance ? $insuranceVat : 0),
                'commission_vat' => (float) $totalCommissionVat,
                'cultural_card_vat' => (float) $culturalCardVat,
                'vat_rate' => (float) $marketplaceVatRate,
                'points_used' => (int) $order->points_used,
                'points_discount' => (float) $order->points_discount,
                'gift_card_amount' => (float) $giftCardAmount,
                'total' => (float) $order->total,
                'currency' => $order->currency,
                'expires_at' => $order->expires_at?->toIso8601String(),
                // Unlocks the tickets on the thank-you page without logging in
                'download_key' => \App\Support\OrderAccessKey::make($order->order_number),
            ]];

            // Factură pe persoană juridică: firma se verifică la ANAF și se
            // salvează pe comandă; facturile pornesc la plată. Nu oprește checkout-ul.
            if (!$isTestOrder && is_array($request->input('invoice_company'))) {
                try {
                    app(\App\Services\Invoicing\CompanyInvoiceService::class)
                        ->attachFromCheckout($order, $request->input('invoice_company'));
                } catch (\Throwable $e) {
                    Log::channel('marketplace')->warning('Company invoice attach failed', [
                        'order_id' => $order->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            Log::channel('marketplace')->info('Checkout completed', [
                'client_id' => $client->id,
                'customer_id' => $customer->id,
                'order_id' => $order->id,
                'multi_event' => $isMultiEvent,
                'event_count' => count($eventIds),
                'total' => (float) $order->total,
            ]);

            return $this->success([
                'orders' => $orders,
                'customer' => [
                    'id' => $customer->id,
                    'email' => $customer->email,
                    'name' => $customer->first_name . ' ' . $customer->last_name,
                    'has_account' => $customer->password !== null,
                ],
                'payment_required' => (float) $order->total > 0,
            ], 'Checkout successful', 201);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::channel('marketplace')->error('Checkout failed', [
                'client_id' => $client->id,
                'error' => $e->getMessage(),
            ]);

            return $this->error('Checkout failed: ' . $e->getMessage(), 400);
        }
    }

    /**
     * Activity checkout flow.
     *
     * Mirrors the event checkout but reserves capacity on `activity_bookings`
     * + creates one Order with `event_id=null, source=marketplace_activity`.
     * The product side (access tickets, experiences, packages: validation,
     * seats, prices, commission, bookings, tickets) lives in
     * App\Services\Activities\ActivityOrderBuilder; this method keeps the
     * customer, the order, loyalty points and the processing fee. Each cart
     * line becomes one OrderItem and one ActivityBooking (pending_payment,
     * held for as long as the order can be paid) plus its tickets; a package
     * also gets one booking per component.
     *
     * Once the Order transitions to paid/confirmed (Netopia webhook,
     * PaymentController, or auto-confirmation for test/free orders), the
     * ActivityBookingOrderObserver flips bookings → paid (released hold
     * = capacity permanent) and tickets → valid.
     *
     * If the user abandons checkout, the ReleaseExpiredActivityHoldsCommand
     * cancels the booking ~ every minute and the slot capacity is returned.
     *
     * Insurance / promo codes are intentionally NOT applied in v1 — the
     * bilete.online activities pages don't surface them yet. The flow is
     * structurally compatible if those features are added later.
     */
    protected function processActivityCheckout(
        Request $request,
        $client,
        array $cartItems,
        array $validated,
        bool $isTestOrder
    ): JsonResponse {
        // Same locale whitelist as checkout(); the variable there is not in
        // this method's scope, and reading it here threw "Undefined variable"
        // on every activity checkout.
        $checkoutLocale = null;
        if (!empty($validated['locale']) && in_array($validated['locale'], config('locales.available', []), true)) {
            $checkoutLocale = $validated['locale'];
        }

        try {
            DB::beginTransaction();

            // Find or create customer (same logic as event checkout — see the
            // comment on the event branch for why this is firstOrCreate
            // instead of where->first + create).
            $plainPassword = $validated['customer']['password'] ?? null;
            $autoCreatedPassword = null;
            // Same email already has an organizer / venue account with another password: the client stays a guest.
            if ($plainPassword && rescue(fn () => app(AccountPasswordSync::class)
                ->conflictingAccounts($client->id, $validated['customer']['email'], $plainPassword, 'customer'), [])) {
                $plainPassword = null;
            }

            $customer = MarketplaceCustomer::firstOrCreate(
                [
                    'marketplace_client_id' => $client->id,
                    'email' => $validated['customer']['email'],
                ],
                [
                    'first_name' => $validated['customer']['first_name'],
                    'last_name'  => $validated['customer']['last_name'],
                    'phone'      => $validated['customer']['phone'] ?? null,
                    'password'   => $plainPassword ? Hash::make($plainPassword) : null,
                    'status'     => 'active',
                ]
            );
            $checkoutLocale = $checkoutLocale ?? $this->preferredLocale($customer);

            if ($customer->wasRecentlyCreated) {
                if ($plainPassword) {
                    $autoCreatedPassword = $plainPassword;
                }
            } else {
                // Existing customer: the checkout is not logged in, so it must not rewrite someone
                // else's account (anyone can type any email) nor set a password on it.
                $this->refreshExistingCustomer($customer, $validated['customer']);
                // No password yet and "create account" ticked: the set-password link goes to that
                // inbox (email below); the posted password is never applied to an existing account.
                if (!$customer->password && $plainPassword) {
                    $autoCreatedPassword = true;
                }
            }

            // Products: lock, validate, check seats and price every line
            // (throws ActivityCartException with a message for the customer).
            $builder = app(\App\Services\Activities\ActivityOrderBuilder::class);
            $builder->lockProducts($cartItems);
            $staged = $builder->stage($cartItems, $client);

            $subtotal             = $staged['subtotal'];
            $totalCommission      = $staged['commission'];
            // Part of the commission added on top of the ticket prices (the
            // rest is already inside the prices, so no double charging).
            $commissionAddedOnTop = $staged['commission_on_top'];
            $organizerIds         = $staged['organizer_ids'];
            $primaryActivity      = $staged['lines'][0]['activity'];
            $primaryOrganizerId   = $staged['lines'][0]['organizer_id'];

            // Processing fee snapshot. Kill switch = NULL payment_fees on
            // marketplace_clients leaves fee_cents=0 (no impact on RON total).
            //
            // Customer-facing total starts with ticket subtotal + any
            // "added_on_top" commission. Processing fee (computed below) is
            // calculated AGAINST this combined value so the % component
            // covers the commission too — matches the cart/checkout summary
            // labels customers saw on /finalizare.
            $orderTotal     = $subtotal + $commissionAddedOnTop;

            // Loyalty points paid at checkout (same rules as the event flow above), before the processing fee.
            $loyalty     = app(\App\Services\Gamification\MarketplaceLoyaltyService::class);
            $pointsQuote = ['points' => 0, 'discount' => 0.0, 'error' => null];
            // Points are worth money in the marketplace's currency. An order in an operator's own, different currency
            // (staged currency set and not the marketplace's) cannot be part-paid with them yet.
            $marketplaceCurrency = strtoupper((string) ($client->currency ?? '')) ?: 'RON';
            if (!$isTestOrder && (int) ($validated['points_to_use'] ?? 0) > 0
                && ($staged['currency'] ?? null) !== null && $staged['currency'] !== $marketplaceCurrency) {
                DB::rollBack();
                return $this->error('Points can be used only on orders in ' . $marketplaceCurrency . '.', 422, ['code' => 'points_invalid']);
            }
            if (!$isTestOrder && (int) ($validated['points_to_use'] ?? 0) > 0) {
                $pointsQuote = $loyalty->quote($client, $this->loyaltyCustomer(), (string) $validated['customer']['email'], max(0.0, (float) $subtotal), (int) $validated['points_to_use']);
                if ($pointsQuote['error']) {
                    DB::rollBack();
                    return $this->error($pointsQuote['error'], 422, ['code' => 'points_invalid']);
                }
                $orderTotal = round($orderTotal - $pointsQuote['discount'], 2);
            }
            $processingFee  = [
                'fee_cents'        => 0,
                'pass_to_customer' => false,
                'provider'         => null,
                'percent_rate'     => null,
                'fixed_cents'      => null,
                'active'           => false,
            ];
            $isCardPayment  = in_array($request->input('payment_method', 'card'), ['card', 'card_cultural'], true);
            if (!$isTestOrder && $orderTotal > 0 && $isCardPayment) {
                $calc       = app(\App\Services\Payments\ProcessingFeeCalculator::class);
                $cents      = (int) round($orderTotal * 100);
                $organizer  = $primaryOrganizerId
                    ? \App\Models\MarketplaceOrganizer::find($primaryOrganizerId)
                    : null;
                $processingFee = $calc->compute($client, $organizer, 'stripe', $cents);
                if ($processingFee['pass_to_customer'] && $processingFee['fee_cents'] > 0) {
                    $orderTotal += $processingFee['fee_cents'] / 100;
                }
            }

            // The currency of the operator's prices when he chose one (ActivityOrderBuilder::stage refuses a basket
            // with two); otherwise the marketplace's, as always.
            $currency        = ($staged['currency'] ?? null) ?: ($client->currency ?? 'RON');
            $isMultiOrganizer = count($organizerIds) > 1;
            $isFreeOrder     = !$isTestOrder && $orderTotal <= 0;
            $isAutoConfirmed = $isTestOrder || $isFreeOrder;

            $order = Order::create([
                'marketplace_client_id'    => $client->id,
                'marketplace_organizer_id' => $isMultiOrganizer ? null : $primaryOrganizerId,
                'tenant_id'                => null,
                'marketplace_customer_id'  => $customer->id,
                'event_id'                 => null,
                'marketplace_event_id'     => null,
                'order_number'             => ($isTestOrder ? 'TEST-' : 'ACT-') . strtoupper(Str::random(8)),
                'status'                   => $isAutoConfirmed ? 'completed' : 'pending',
                'payment_status'           => $isTestOrder ? 'test' : ($isFreeOrder ? 'free' : 'pending'),
                'subtotal'                 => $isTestOrder ? 0 : $subtotal,
                'discount_amount'          => 0,
                'commission_rate'          => 0, // commission tracked per-line in meta; aggregate not needed for activities v1
                'commission_amount'        => $isTestOrder ? 0 : $totalCommission,
                'total'                    => $isTestOrder ? 0 : $orderTotal,
                'points_used'              => $pointsQuote['points'],
                'points_discount'          => $pointsQuote['discount'],
                'processing_fee_cents'     => $isTestOrder ? 0 : (int) ($processingFee['fee_cents'] ?? 0),
                'processing_fee_passed'    => (bool) ($processingFee['pass_to_customer'] ?? false),
                'processing_fee_provider'  => $processingFee['provider'] ?? null,
                'processing_fee_percent_rate' => $processingFee['percent_rate'] ?? null,
                'processing_fee_fixed_cents'  => $processingFee['fixed_cents'] ?? null,
                'currency'                 => $currency,
                'locale'                   => $checkoutLocale,
                'source'                   => $isTestOrder ? 'test_order' : 'marketplace_activity',
                'customer_email'           => $customer->email,
                'customer_name'            => $customer->first_name . ' ' . $customer->last_name,
                'customer_phone'           => $customer->phone,
                'expires_at'               => $isAutoConfirmed ? null : now()->addMinutes(15),
                'paid_at'                  => $isAutoConfirmed ? now() : null,
                'meta' => [
                    'beneficiaries'      => $validated['beneficiaries'] ?? [],
                    'ip_address'         => $request->ip(),
                    'user_agent'         => $request->userAgent(),
                    ...\App\Support\VisitorSignals::from($request),
                    ...\App\Support\WhitelabelOrder::checkoutMeta($request),
                    'payment_method'     => $isTestOrder ? 'test' : $request->input('payment_method', 'card'),
                    'order_type'         => 'activity',
                    'loyalty_points'     => $pointsQuote['points'] > 0 ? ['used' => $pointsQuote['points'], 'discount' => $pointsQuote['discount']] : null,
                    'activity_ids'       => array_values(array_unique(array_map(fn ($l) => $l['activity']->id, $staged['lines']))),
                    'multi_organizer'    => $isMultiOrganizer,
                    'commission_details' => array_map(fn ($l) => [
                        'activity'          => $l['title'],
                        'variant'           => $l['variant_name'],
                        'participants'      => $l['quantity'],
                        'unit_price'        => $l['unit_price'],
                        'addons_total'      => $l['addons_total'],
                        'line_total'        => $l['line_total'],
                        'commission'        => $l['commission'],
                        'commission_rate'   => $l['commission_rate'],
                        'commission_mode'   => $l['commission_mode'],
                        'organizer_id'      => $l['organizer_id'],
                    ], $staged['lines']),
                    // Aggregate split so reports + the admin order view can
                    // distinguish "Commission already in ticket price"
                    // (included) from "Commission added on top of the
                    // ticket price" (added_on_top). Total = subtotal +
                    // commission_added_on_top + processing_fee.
                    'commission_added_on_top' => $commissionAddedOnTop,
                ],
            ]);

            if ($pointsQuote['points'] > 0) {
                $loyalty->spendForOrder($order, $pointsQuote['points']);
            }
            $this->rememberReferral($client->id, $customer->id, $validated['referral_code'] ?? null);

            // Order items, bookings (seats held while the order can be paid)
            // and tickets; ActivityBookingOrderObserver moves them to paid.
            $builder->persist(
                $order,
                $staged,
                $customer,
                $validated['beneficiaries'] ?? [],
                $isAutoConfirmed,
                $isTestOrder,
                $checkoutLocale
            );

            DB::commit();

            // Auto-account email (same pathway as event checkout).
            if ($autoCreatedPassword) {
                try {
                    $setPasswordToken = \Illuminate\Support\Str::random(64);
                    DB::table('marketplace_password_resets')
                        ->where('email', $customer->email)
                        ->where('type', 'customer')
                        ->where('marketplace_client_id', $client->id)
                        ->delete();
                    DB::table('marketplace_password_resets')->insert([
                        'email'                 => $customer->email,
                        'type'                  => 'customer',
                        'marketplace_client_id' => $client->id,
                        'token'                 => Hash::make($setPasswordToken),
                        'created_at'            => now(),
                    ]);
                    $this->sendAccountCreatedEmail($client, $customer, $setPasswordToken);
                } catch (\Exception $e) {
                    Log::channel('marketplace')->warning('Activity checkout: account email failed', [
                        'customer_id' => $customer->id,
                        'error'       => $e->getMessage(),
                    ]);
                }
            }

            // A free order is confirmed here, without a payment callback, so
            // its confirmation e-mail goes out now.
            if ($isFreeOrder) {
                try {
                    app(\App\Services\Activities\ActivityOrderEmail::class)->send($order->fresh());
                } catch (\Throwable $e) {
                    Log::channel('marketplace')->warning('Activity checkout: free order e-mail failed', [
                        'order_id' => $order->id,
                        'error'    => $e->getMessage(),
                    ]);
                }
            }

            $primaryTitle = $primaryActivity
                ? (is_array($primaryActivity->title)
                    ? ($primaryActivity->title['ro'] ?? $primaryActivity->title['en'] ?? array_values($primaryActivity->title)[0] ?? 'Activitate')
                    : $primaryActivity->title)
                : 'Activitate';

            Log::channel('marketplace')->info('Activity checkout completed', [
                'client_id'    => $client->id,
                'customer_id'  => $customer->id,
                'order_id'     => $order->id,
                'booking_count' => count($staged['lines']),
                'total'        => (float) $order->total,
            ]);

            return $this->success([
                'orders' => [[
                    'id'           => $order->id,
                    'order_number' => $order->order_number,
                    'event'        => [
                        'id'   => null,
                        'name' => $primaryTitle . (count($staged['lines']) > 1 ? ' + ' . (count($staged['lines']) - 1) . ' alte' : ''),
                    ],
                    'subtotal'     => (float) $order->subtotal,
                    'discount'     => 0.0,
                    'insurance'    => 0.0,
                    'points_used'     => (int) $order->points_used,
                    'points_discount' => (float) $order->points_discount,
                    'total'        => (float) $order->total,
                    'currency'     => $order->currency,
                    'expires_at'   => $order->expires_at?->toIso8601String(),
                ]],
                'customer' => [
                    'id'          => $customer->id,
                    'email'       => $customer->email,
                    'name'        => $customer->first_name . ' ' . $customer->last_name,
                    'has_account' => $customer->password !== null,
                ],
                'payment_required' => (float) $order->total > 0,
            ], 'Checkout successful', 201);

        } catch (\App\Services\Activities\ActivityCartException $e) {
            DB::rollBack();

            return $this->error($e->getMessage(), 409, ['code' => 'activity_unavailable']);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::channel('marketplace')->error('Activity checkout failed', [
                'client_id' => $client->id,
                'error'     => $e->getMessage(),
            ]);

            return $this->error('Checkout failed: ' . $e->getMessage(), 400);
        }
    }

    /**
     * The insurance fee is still taken from the client (net). Log when it differs
     * from what the marketplace settings give for this cart, so the client value
     * can be replaced by the server one once the logs are clean.
     */
    /**
     * The NET return fee from the marketplace settings, the way the checkout page works it out:
     * fixed price per paid ticket, or a percent of the ticket price, on every ticket or only on
     * the refundable ones. Null when the fee is not offered.
     */
    protected function expectedInsuranceNet($client, array $processedItems): ?float
    {
        $settings = $client->getTicketInsuranceSettings();
        if (!$settings) {
            return null;
        }

        $eligible = array_filter($processedItems, fn ($pi) => ($settings['apply_to'] ?? 'all') !== 'refundable_only' || !empty($pi['refundable']));
        $qty = array_sum(array_map(fn ($pi) => (int) $pi['quantity'], $eligible));

        return ($settings['price_type'] ?? 'fixed') === 'percentage'
            ? round(array_sum(array_map(fn ($pi) => (float) $pi['total'], $eligible)) * ((float) $settings['price_percentage'] / 100), 2)
            : round((float) $settings['price'] * $qty, 2);
    }

    /** Cultural card surcharge percent from the Netopia settings, null when the option is off. */
    protected function culturalCardSurchargePercent($client): ?float
    {
        $pivot = \App\Models\MarketplaceClientMicroservice::where('marketplace_client_id', $client->id)
            ->whereHas('microservice', fn ($q) => $q->where('slug', 'payment-netopia'))
            ->where('status', 'active')
            ->first();
        $settings = $pivot?->settings ?? [];
        if (is_string($settings)) {
            $settings = json_decode($settings, true) ?? [];
        }
        if (empty($settings['cultural_card_enabled'])) {
            return null;
        }

        return (float) ($settings['cultural_card_surcharge_percent'] ?? 4);
    }

    /**
     * Language the customer picked in /cont/setari, used when the site sends none.
     * 'ro' (the column default) returns null so existing orders keep Order.locale = NULL.
     */
    protected function preferredLocale(MarketplaceCustomer $customer): ?string
    {
        $locale = $customer->locale;

        return $locale && $locale !== 'ro' && in_array($locale, config('locales.available', []), true) ? $locale : null;
    }

    /**
     * Profile fields of an existing customer from a checkout. The checkout works without an account and
     * the email is whatever was typed, so only the customer logged in on that account may change them;
     * otherwise only empty fields are filled (an order never rewrites another person's name or phone).
     */
    protected function refreshExistingCustomer(MarketplaceCustomer $customer, array $data): void
    {
        $fields = [
            'first_name' => $data['first_name'] ?? null,
            'last_name' => $data['last_name'] ?? null,
            'phone' => $data['phone'] ?? null,
        ];
        $loggedIn = $this->loyaltyCustomer();

        if ($loggedIn && $loggedIn->id === $customer->id) {
            $customer->update(array_filter($fields, fn ($v) => $v !== null && $v !== '') + ['phone' => $customer->phone]);

            return;
        }

        $fill = [];
        foreach ($fields as $key => $value) {
            if (($customer->{$key} === null || $customer->{$key} === '') && $value !== null && $value !== '') {
                $fill[$key] = $value;
            }
        }
        if ($fill) {
            $customer->update($fill);
        }
    }

    /**
     * The logged-in customer, when the request carries their token (the checkout itself works without an account).
     */
    protected function loyaltyCustomer(): ?MarketplaceCustomer
    {
        try {
            $user = auth('sanctum')->user();
        } catch (\Throwable $e) {
            return null;
        }

        return $user instanceof MarketplaceCustomer ? $user : null;
    }

    /**
     * A friend's referral code that came with the checkout: linked after the transaction commits, so a problem with it
     * can never break the order.
     */
    protected function rememberReferral(int $clientId, int $customerId, ?string $code): void
    {
        $code = trim((string) $code);
        if ($code === '') {
            return;
        }
        DB::afterCommit(function () use ($clientId, $customerId, $code) {
            try {
                app(\App\Services\Gamification\MarketplaceLoyaltyService::class)->attachReferral($clientId, $customerId, $code, 'checkout');
            } catch (\Throwable $e) {
                Log::channel('marketplace')->warning('Referral from checkout not linked', ['customer_id' => $customerId, 'error' => $e->getMessage()]);
            }
        });
    }

    /**
     * Get checkout summary (preview before checkout)
     */
    public function summary(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);
        $sessionId = $this->getSessionId($request);

        $cart = MarketplaceCart::bySession($sessionId, $client->id)->first();

        if (!$cart || $cart->isEmpty()) {
            return $this->error('Cart is empty', 400);
        }

        // Group items by event
        $itemsByEvent = collect($cart->items)->groupBy('event_id');
        $summary = [];

        foreach ($itemsByEvent as $eventId => $items) {
            $event = MarketplaceEvent::with('organizer:id,name')->find($eventId);
            if (!$event) {
                continue;
            }

            $eventSubtotal = $items->sum(fn($item) => $item['price'] * $item['quantity']);

            $summary[] = [
                'event' => [
                    'id' => $event->id,
                    'name' => $event->name,
                    'date' => $event->starts_at->toIso8601String(),
                    'venue' => $event->venue_name,
                    'city' => $event->venue_city,
                    'organizer' => $event->organizer?->name,
                ],
                'items' => $items->map(fn($item) => [
                    'ticket_type' => $item['ticket_type_name'],
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                    'total' => $item['price'] * $item['quantity'],
                ])->values(),
                'subtotal' => $eventSubtotal,
            ];
        }

        // F3 — preview processing fee when the marketplace has opted in.
        // Kill switch: payment_fees=NULL → calculator returns zero → no fee
        // in response → frontend renders identically to legacy.
        $paymentMethod = $request->input('payment_method', 'card');
        $isCardPayment = in_array($paymentMethod, ['card', 'card_cultural'], true);
        $processingFeePayload = null;
        if ($isCardPayment) {
            $calc = app(\App\Services\Payments\ProcessingFeeCalculator::class);
            $feeBaseCents = (int) round(((float) $cart->total) * 100);
            $fee = $calc->compute($client, null, 'stripe', $feeBaseCents);
            if ($fee['active'] && $fee['pass_to_customer'] && $fee['fee_cents'] > 0) {
                $processingFeePayload = [
                    'amount'       => round($fee['fee_cents'] / 100, 2),
                    'currency'     => $cart->currency,
                    'provider'     => $fee['provider'],
                    'percent_rate' => $fee['percent_rate'],
                    'fixed'        => round(((int) $fee['fixed_cents']) / 100, 2),
                    'label'        => 'Taxă procesare card',
                ];
            }
        }
        $cartTotal = (float) $cart->total + (float) ($processingFeePayload['amount'] ?? 0);

        return $this->success([
            'summary' => $summary,
            'cart' => [
                'subtotal' => (float) $cart->subtotal,
                'discount' => (float) $cart->discount,
                'processing_fee' => $processingFeePayload,
                'total' => $cartTotal,
                'currency' => $cart->currency,
                'promo_code' => $cart->promo_code ? $cart->promo_code['code'] : null,
            ],
            'expires_at' => $cart->expires_at?->toIso8601String(),
        ]);
    }

    /**
     * "Bilet gratuit cu cod": a cart may hold tickets of a hidden 0-lei ticket
     * type only when (1) that event's flyer code was supplied and is active,
     * (2) the order also buys ≥1 paid ticket at that event (one of the
     * configured trigger types, when set), (3) the free quantity stays within
     * the type's max_per_order and (4) this customer hasn't already used the
     * code on a paid order. Returns the customer-facing error, or null.
     */
    protected function validateFreeWithCodeItems(array $cartItems, array $freeCodes, string $email): ?string
    {
        $ttIds = collect($cartItems)->pluck('ticket_type_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($ttIds->isEmpty()) {
            return null;
        }
        $types = TicketType::whereIn('id', $ttIds)->get()->keyBy('id');
        if (!$types->contains(fn (TicketType $tt) => $tt->isFreeWithCode())) {
            return null;
        }

        // Quantities per ticket type — only rows whose event matches the
        // ticket type's own event (guards against id collisions).
        $qtyByType = [];
        foreach ($cartItems as $ci) {
            // Tickets of a "Cumperi X primești Y" offer don't unlock free-with-code ones.
            if (!empty($ci['offer'])) {
                continue;
            }
            $tt = $types->get((int) ($ci['ticket_type_id'] ?? 0));
            if ($tt && (int) $tt->event_id === (int) ($ci['event_id'] ?? 0)) {
                $qtyByType[$tt->id] = ($qtyByType[$tt->id] ?? 0) + (int) ($ci['quantity'] ?? 1);
            }
        }
        $codes = collect($freeCodes)->mapWithKeys(fn ($c, $eventId) => [(int) $eventId => strtoupper(trim((string) $c))]);

        foreach ($types->filter(fn (TicketType $tt) => $tt->isFreeWithCode() && ($qtyByType[$tt->id] ?? 0) > 0) as $free) {
            $cfg = $free->freeWithCodeConfig();
            $name = is_array($free->name) ? ($free->name['ro'] ?? reset($free->name)) : $free->name;

            if (!$free->freeCodeMatches($codes->get((int) $free->event_id))) {
                return "Biletele «{$name}» se pot obține doar cu un cod valid pentru acest eveniment.";
            }

            $max = (int) ($free->max_per_order ?: 3);
            if ($qtyByType[$free->id] > $max) {
                return "Poți primi maximum {$max} bilete «{$name}» într-o comandă.";
            }

            $paidQty = 0;
            foreach ($types as $tt) {
                if ((int) $tt->event_id !== (int) $free->event_id || $tt->isFreeWithCode()) {
                    continue;
                }
                if (!empty($cfg['trigger_ticket_type_ids']) && !in_array((int) $tt->id, $cfg['trigger_ticket_type_ids'], true)) {
                    continue;
                }
                if ((int) ($tt->sale_price_cents ?? $tt->price_cents) <= 0) {
                    continue;
                }
                $paidQty += $qtyByType[$tt->id] ?? 0;
            }
            if ($paidQty < 1) {
                return "Pentru biletele «{$name}» adaugă în comandă și un bilet plătit la acest eveniment.";
            }

            $alreadyUsed = Ticket::where('ticket_type_id', $free->id)
                ->whereHas('order', fn ($q) => $q
                    ->whereRaw('LOWER(customer_email) = ?', [mb_strtolower(trim($email))])
                    ->whereIn('status', ['paid', 'confirmed', 'completed', 'partially_refunded']))
                ->exists();
            if ($alreadyUsed) {
                return "Ai folosit deja codul {$cfg['code']} pentru acest eveniment.";
            }
        }

        return null;
    }

    /**
     * Validate cart items for checkout (accepts array of items)
     * Note: Marketplace sells tenant events, so we use TicketType model (not MarketplaceTicketType)
     */
    protected function validateCartItemsForCheckout(array $items, bool $isTestOrder = false): array
    {
        $errors = [];

        foreach ($items as $key => $item) {
            $ticketTypeId = $item['ticket_type_id'] ?? null;
            $itemEventId = $item['event_id'] ?? null;
            $quantity = (int) ($item['quantity'] ?? 1);

            if (!$ticketTypeId) {
                Log::channel('marketplace')->debug('Validation: missing ticket_type_id', ['item' => $item]);
                $errors[$key] = 'Produs invalid: lipsește tipul de bilet.';
                continue;
            }

            // Determine which model by checking event context
            $mktTicketType = null;
            $ticketType = null;

            // Check MarketplaceTicketType if event_id matches a MarketplaceEvent
            if ($itemEventId) {
                $mktTicketType = MarketplaceTicketType::where('id', $ticketTypeId)
                    ->where('marketplace_event_id', $itemEventId)
                    ->first();
            }

            if ($mktTicketType) {
                $ttName = $this->ticketTypeDisplayName($mktTicketType);
                if ($mktTicketType->status === 'sold_out') {
                    $errors[$key] = "Biletul „{$ttName}” s-a epuizat.";
                    continue;
                }
                if ($mktTicketType->status !== 'on_sale' && $mktTicketType->status !== 'active') {
                    $errors[$key] = "Biletul „{$ttName}” nu mai este disponibil momentan.";
                    continue;
                }

                $available = $mktTicketType->quantity === null
                    ? PHP_INT_MAX
                    : max(0, $mktTicketType->quantity - ($mktTicketType->quantity_sold ?? 0) - ($mktTicketType->quantity_reserved ?? 0));

                if ($quantity > $available) {
                    $errors[$key] = $available <= 0
                        ? "Biletul „{$ttName}” s-a epuizat."
                        : "Au mai rămas doar {$available} bilete la „{$ttName}” (ai cerut {$quantity}).";
                }
                continue;
            }

            // Fallback: try TicketType (tenant ticket types)
            $ticketType = TicketType::with('event')
                ->where('id', $ticketTypeId)
                ->when($itemEventId, fn ($q) => $q->where('event_id', $itemEventId))
                ->first();

            if (!$ticketType) {
                Log::channel('marketplace')->debug('Validation: ticket type not found', ['ticket_type_id' => $ticketTypeId]);
                $errors[$key] = 'Acest tip de bilet nu mai există.';
                continue;
            }

            $ttName = $this->ticketTypeDisplayName($ticketType);

            if ($ticketType->status !== 'active') {
                $errors[$key] = "Biletul „{$ttName}” nu mai este disponibil momentan.";
                continue;
            }

            if ($ticketType->is_sold_out) {
                $errors[$key] = "Biletul „{$ttName}” s-a epuizat.";
                continue;
            }

            if (!$ticketType->event || (!$ticketType->event->is_published && !$isTestOrder)) {
                $errors[$key] = 'Evenimentul nu mai este disponibil.';
                continue;
            }

            // Anularea lasă evenimentul publicat și tipurile de bilete active,
            // deci fără blocajul ăsta un coș vechi sau o pagină din cache
            // putea încă finaliza comanda.
            if ($ticketType->event->is_cancelled) {
                $errors[$key] = 'Evenimentul a fost anulat. Biletele nu mai sunt disponibile.';
                continue;
            }

            // Event-level Sold Out blocks every ticket type, including seating
            // events whose per-type is_sold_out was not cascaded yet (older data
            // toggled before the cascade shipped). Server-side backstop to the
            // frontend seat-map gate.
            if ($ticketType->event->is_sold_out && !$isTestOrder) {
                $errors[$key] = 'Evenimentul este epuizat (Sold Out).';
                continue;
            }

            // "Doar la intrare": tickets are sold at the door only (the organizer's POS goes
            // through its own endpoint), so the online checkout refuses them whatever the page shows.
            if (!empty($ticketType->event->door_sales_only) && !$isTestOrder) {
                $errors[$key] = 'Biletele pentru acest eveniment se vând doar la intrare.';
                continue;
            }

            $ownAvailable = ($ticketType->quota_total === null || $ticketType->quota_total < 0)
                ? PHP_INT_MAX
                : max(0, $ticketType->quota_total - ($ticketType->quota_sold ?? 0));

            // Track whether the shared event pool (general_quota) is the limiting
            // factor — this is the case where a ticket type still looks available
            // on its own quota, but the event's total capacity (sales + issued
            // invitations, all counted in quota_sold) has been reached.
            $available = $ownAvailable;
            $poolIsLimiter = false;
            $event = $ticketType->event;
            if ($event && $event->general_quota !== null && !$ticketType->is_independent_stock) {
                $soldNonIndep = $event->ticketTypes()
                    ->where('is_independent_stock', false)
                    ->sum('quota_sold');
                $poolRemaining = max(0, $event->general_quota - (int) $soldNonIndep);
                if ($poolRemaining < $ownAvailable) {
                    $poolIsLimiter = true;
                }
                $available = min($ownAvailable, $poolRemaining);
            }

            if ($quantity > $available) {
                if ($poolIsLimiter) {
                    $errors[$key] = $available <= 0
                        ? 'Capacitatea totală a evenimentului a fost atinsă (bilete vândute + invitații emise). Nu mai sunt locuri disponibile.'
                        : "Au mai rămas doar {$available} locuri în total la eveniment (capacitatea generală aproape atinsă), deși biletul apare disponibil. Ai cerut {$quantity}.";
                } else {
                    $errors[$key] = $available <= 0
                        ? "Biletul „{$ttName}” s-a epuizat."
                        : "Au mai rămas doar {$available} bilete la „{$ttName}” (ai cerut {$quantity}).";
                }
            }
        }

        return $errors;
    }

    /**
     * Flatten a (possibly translatable) ticket-type name to a plain string.
     */
    protected function ticketTypeDisplayName($ticketType): string
    {
        $name = $ticketType->name ?? null;
        if (is_array($name)) {
            $name = $name['ro'] ?? $name['en'] ?? (reset($name) ?: '');
        }
        $name = trim((string) $name);

        return $name !== '' ? $name : 'bilet';
    }

    /**
     * Inside the checkout transaction: the seats go to this order only if nobody else has them.
     * Refused when a seat is sold/blocked or on another customer's live pending order. A seat
     * whose map hold ran out (available again, or still 'held' with no live hold) is held again
     * for this session. A live hold of another visitor is logged, refused only in enforce mode.
     * Returns the customer-facing message, or null when every seat is now held for this order.
     */
    protected function claimSeatsForOrder(array $seatedItems, string $sessionId, int $customerId, int $clientId): ?string
    {
        $enforceOwner = config('payments.seat_owner_check', 'log') === 'enforce';
        $label = function ($s) {
            $parts = array_filter([
                $s->section_name ? (string) $s->section_name : null,
                $s->row_label ? 'rând ' . $s->row_label : null,
                $s->seat_label ? 'loc ' . $s->seat_label : null,
            ]);
            return $parts ? implode(' ', $parts) : $s->seat_uid;
        };

        foreach ($seatedItems as $item) {
            $seatingId = (int) ($item['event_seating_id'] ?? 0);
            $uids = array_values(array_unique(array_filter((array) ($item['seat_uids'] ?? []))));
            if (!$seatingId || !$uids) {
                continue;
            }

            $seats = \App\Models\Seating\EventSeat::query()
                ->where('event_seating_id', $seatingId)
                ->whereIn('seat_uid', $uids)
                ->lockForUpdate()
                ->get(['id', 'seat_uid', 'seat_label', 'row_label', 'section_name', 'status']);

            if ($seats->count() < count($uids)) {
                return 'Unele locuri alese nu mai există pe hartă. Te rugăm să alegi din nou locurile.';
            }

            $taken = $seats->whereIn('status', ['sold', 'blocked', 'disabled']);
            if ($taken->isNotEmpty()) {
                return 'Locurile alese (' . $taken->map($label)->implode(', ') . ') nu mai sunt disponibile, au fost ocupate între timp. Te rugăm să alegi alte locuri.';
            }

            // Another customer's order that can still be paid
            $otherOrders = Order::query()
                ->where('status', 'pending')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(fn ($q) => $q->whereNull('marketplace_customer_id')->orWhere('marketplace_customer_id', '!=', $customerId))
                ->whereHas('tickets', fn ($q) => $q->whereIn('seat_uid', $uids)->where('status', 'pending'))
                ->get(['id', 'order_number', 'meta']);
            $onOtherOrder = [];
            foreach ($otherOrders as $other) {
                foreach ((array) ($other->meta['seated_items'] ?? []) as $si) {
                    if ((int) ($si['event_seating_id'] ?? 0) === $seatingId) {
                        $onOtherOrder = array_merge($onOtherOrder, array_intersect($uids, (array) ($si['seat_uids'] ?? [])));
                    }
                }
            }
            if ($onOtherOrder) {
                Log::channel('marketplace')->warning('Checkout: seats on another pending order', [
                    'client_id' => $clientId,
                    'customer_id' => $customerId,
                    'event_seating_id' => $seatingId,
                    'seat_uids' => array_values(array_unique($onOtherOrder)),
                    'other_orders' => $otherOrders->pluck('order_number')->all(),
                ]);
                $names = $seats->whereIn('seat_uid', $onOtherOrder)->map($label)->implode(', ');
                return "Locurile alese ({$names}) sunt rezervate de altă persoană, care e în curs de plată. Te rugăm să alegi alte locuri.";
            }

            $liveHolds = \App\Models\Seating\SeatHold::query()
                ->where('event_seating_id', $seatingId)
                ->whereIn('seat_uid', $uids)
                ->where('expires_at', '>', now())
                ->get(['seat_uid', 'session_uid']);
            $foreign = $liveHolds->where('session_uid', '!=', $sessionId)->pluck('seat_uid')->unique()->values()->all();
            $foreign = array_values(array_diff($foreign, $liveHolds->where('session_uid', $sessionId)->pluck('seat_uid')->all()));
            if ($foreign) {
                Log::channel('marketplace')->warning('Checkout: seats held by another session', [
                    'client_id' => $clientId,
                    'customer_id' => $customerId,
                    'event_seating_id' => $seatingId,
                    'seat_uids' => $foreign,
                    'enforced' => $enforceOwner,
                ]);
                if ($enforceOwner) {
                    $names = $seats->whereIn('seat_uid', $foreign)->map($label)->implode(', ');
                    return "Locurile alese ({$names}) sunt rezervate în coșul altei persoane. Te rugăm să alegi alte locuri.";
                }
            }

            // Hold ran out: hold the seat again for this order
            $withLiveHold = $liveHolds->pluck('seat_uid')->all();
            $toHold = $seats->filter(fn ($s) => !in_array($s->seat_uid, $withLiveHold, true));
            if ($toHold->isNotEmpty()) {
                \App\Models\Seating\EventSeat::query()
                    ->whereIn('id', $toHold->pluck('id'))
                    ->where('status', 'available')
                    ->update(['status' => 'held', 'version' => DB::raw('version + 1'), 'last_change_at' => now()]);
                \App\Models\Seating\SeatHold::query()
                    ->where('event_seating_id', $seatingId)
                    ->whereIn('seat_uid', $toHold->pluck('seat_uid'))
                    ->where('expires_at', '<=', now())
                    ->delete();
                foreach ($toHold as $s) {
                    \App\Models\Seating\SeatHold::create([
                        'event_seating_id' => $seatingId,
                        'seat_uid' => $s->seat_uid,
                        'session_uid' => $sessionId,
                        'expires_at' => now()->addMinutes(15),
                    ]);
                }
                Log::channel('marketplace')->info('Checkout: re-held seats whose hold had run out', [
                    'client_id' => $clientId,
                    'event_seating_id' => $seatingId,
                    'seat_uids' => $toHold->pluck('seat_uid')->values()->all(),
                ]);
            }
        }

        return null;
    }

    /**
     * For seated items, verify the requested seats are still free right before
     * the order is created. If someone else bought them in the meantime (seat
     * now status='sold'), return a Romanian message naming the seats and the
     * time they were taken.
     */
    protected function validateSeatAvailabilityForCheckout(array $items): array
    {
        $errors = [];

        foreach ($items as $key => $item) {
            $eventSeatingId = $item['event_seating_id'] ?? null;
            $seatUids = $item['seat_uids'] ?? [];

            if (empty($eventSeatingId) || empty($seatUids)) {
                continue;
            }

            $taken = \App\Models\Seating\EventSeat::query()
                ->where('event_seating_id', $eventSeatingId)
                ->whereIn('seat_uid', $seatUids)
                ->whereIn('status', ['sold', 'blocked', 'disabled'])
                ->get(['seat_uid', 'seat_label', 'row_label', 'section_name', 'status', 'last_change_at']);

            if ($taken->isEmpty()) {
                continue;
            }

            $labels = $taken->map(function ($s) {
                $parts = array_filter([
                    $s->section_name ? (string) $s->section_name : null,
                    $s->row_label ? 'rând ' . $s->row_label : null,
                    $s->seat_label ? 'loc ' . $s->seat_label : null,
                ]);
                return $parts ? implode(' ', $parts) : $s->seat_uid;
            })->implode(', ');

            $soldAt = optional($taken->max('last_change_at'));
            $timeStr = $soldAt ? \Illuminate\Support\Carbon::parse($soldAt)->timezone(config('app.timezone'))->format('H:i') : null;

            $errors[$key] = $timeStr
                ? "Locurile alese ({$labels}) au fost achiziționate între timp de altă persoană (la ora {$timeStr}). Te rugăm să alegi alte locuri."
                : "Locurile alese ({$labels}) nu mai sunt disponibile — au fost ocupate între timp. Te rugăm să alegi alte locuri.";
        }

        return $errors;
    }

    /**
     * Validate cart items for checkout (accepts MarketplaceCart object)
     * @deprecated Use validateCartItemsForCheckout instead
     */
    protected function validateCartForCheckout(MarketplaceCart $cart): array
    {
        return $this->validateCartItemsForCheckout($cart->items ?? []);
    }

    /**
     * Get session ID from request
     */
    protected function getSessionId(Request $request): string
    {
        // Try header first
        if ($sessionId = $request->header('X-Session-ID')) {
            return $sessionId;
        }

        // Try cookie
        if ($sessionId = $request->cookie('session_id')) {
            return $sessionId;
        }

        // Try Laravel session (may not be available on API routes)
        try {
            if ($request->hasSession() && ($sessionId = $request->session()->getId())) {
                return $sessionId;
            }
        } catch (\Exception $e) {
            // Session not available, fall through to fallback
        }

        // Fallback: generate deterministic ID from IP and user agent
        return md5($request->ip() . $request->userAgent());
    }

    /**
     * Send account created email via marketplace mail transport.
     */
    protected function sendAccountCreatedEmail($client, MarketplaceCustomer $customer, string $setPasswordToken): void
    {
        $siteName = $client->name ?? 'bilete.online';
        $domain = $client->domain ? rtrim($client->domain, '/') : config('app.url');
        if ($domain && !str_starts_with($domain, 'http')) {
            $domain = 'https://' . $domain;
        }

        $setPasswordUrl = $domain . '/reset-password?' . http_build_query([
            'token' => $setPasswordToken,
            'email' => $customer->email,
        ]);

        $firstName = $customer->first_name ?: 'Client';
        $subject = "Contul tău pe {$siteName}";

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;background:#f8fafc">'
            . '<div style="max-width:600px;margin:0 auto;padding:40px 20px">'
            . '<div style="background:white;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.08)">'
            . '<div style="background:linear-gradient(135deg,#A51C30 0%,#8B1728 100%);padding:32px;text-align:center">'
            . '<h1 style="color:white;margin:0;font-size:24px">Bine ai venit!</h1>'
            . '</div>'
            . '<div style="padding:32px">'
            . '<p style="font-size:16px;color:#1e293b;margin:0 0 16px">Salut ' . htmlspecialchars($firstName) . ',</p>'
            . '<p style="font-size:15px;color:#475569;margin:0 0 16px">Ți-am creat automat un cont pe <strong>' . htmlspecialchars($siteName) . '</strong> folosind datele de la ultima ta comandă.</p>'
            . '<p style="font-size:15px;color:#475569;margin:0 0 8px"><strong>Email:</strong> ' . htmlspecialchars($customer->email) . '</p>'
            . '<p style="font-size:15px;color:#475569;margin:0 0 24px">Setează-ți o parolă pentru a-ți activa contul:</p>'
            . '<div style="text-align:center;margin:24px 0">'
            . '<a href="' . htmlspecialchars($setPasswordUrl) . '" style="display:inline-block;background:#A51C30;color:white;text-decoration:none;padding:14px 32px;border-radius:8px;font-weight:600;font-size:16px">Setează parola</a>'
            . '</div>'
            . '<p style="font-size:13px;color:#94a3b8;margin:16px 0 0;text-align:center">Linkul expiră în 60 de minute.</p>'
            . '</div>'
            . '<div style="padding:16px 32px;background:#f8fafc;text-align:center;border-top:1px solid #e2e8f0">'
            . '<p style="font-size:13px;color:#94a3b8;margin:0">Echipa ' . htmlspecialchars($siteName) . '</p>'
            . '</div>'
            . '</div></div></body></html>';

        $this->sendMarketplaceEmail($client, $customer->email, $firstName, $subject, $html, [
            'marketplace_customer_id' => $customer->id,
            'template_slug' => 'account_created',
        ]);
    }

    /**
     * Check if ticket type stock dropped below alert threshold and send notification.
     */
    protected function checkLowStockAlert(TicketType $ticketType): void
    {
        try {
            $event = $ticketType->event;
            if (!$event) return;

            $client = $event->marketplaceClient ?? \App\Models\MarketplaceClient::find($event->marketplace_client_id);
            if (!$client) return;

            $settings = $client->settings ?? [];
            $threshold = $settings['stock_alert_threshold'] ?? null;
            $alertEmail = $settings['stock_alert_email'] ?? null;

            if (!$threshold || !$alertEmail) return;

            // Calculate remaining
            $remaining = $event->getAvailableForTicketType($ticketType);

            // Only alert when crossing the threshold (remaining <= threshold AND remaining + qty_just_sold > threshold)
            if ($remaining > (int) $threshold) return;

            $ttName = is_array($ticketType->name) ? ($ticketType->name['ro'] ?? $ticketType->name['en'] ?? '') : $ticketType->name;
            $eventName = is_array($event->title) ? ($event->title['ro'] ?? $event->title['en'] ?? '') : ($event->title ?? '');
            $organizer = $event->marketplaceOrganizer;

            // Try to use email template
            $template = \App\Models\MarketplaceEmailTemplate::where('marketplace_client_id', $client->id)
                ->where('slug', 'stock_low_alert')
                ->where('is_active', true)
                ->first();

            $venue = $event->venue;
            $venueName = $venue ? (is_array($venue->name) ? ($venue->name['ro'] ?? $venue->name['en'] ?? '') : $venue->name) : '';
            $venueCity = $venue?->city ?? '';
            $eventDate = $event->event_date?->format('d.m.Y') ?? '';

            $variables = [
                'ticket_type' => $ttName,
                'event_name' => $eventName,
                'event_date' => $eventDate,
                'venue_name' => $venueName,
                'venue_city' => $venueCity,
                'remaining_stock' => $remaining,
                'organizer_name' => $organizer?->name ?? $organizer?->company_name ?? 'Organizator',
                'organizer_email' => $organizer?->email ?? '',
                'admin_url' => "https://{$client->domain}/marketplace/events/{$event->id}/edit?tab=bilete",
            ];

            if ($template) {
                // MarketplaceEmailTemplate exposes a single render() helper
                // that returns ['subject', 'body_html', 'body_text']. The
                // earlier processSubject() / processBody() calls referenced
                // methods that don't exist on the class — every attempt was
                // throwing BadMethodCallException and the outer catch was
                // silently logging "Failed to send low stock alert", so no
                // alert was ever delivered for marketplaces with a template
                // configured (template 32 / stock_low_alert / Ambilet).
                $rendered = $template->render($variables);
                $subject = $rendered['subject'];
                $html = $rendered['body_html'];
            } else {
                $subject = "⚠ Alertă stoc: {$ttName} — {$eventName}";
                $html = "<div style='font-family:sans-serif;font-size:14px;color:#333;'>"
                    . "Stocul pentru <strong>{$ttName}</strong> ({$eventName}) a scăzut la <strong>{$remaining}</strong> bilete."
                    . "</div>";
            }

            // Build recipient list: admin alert email + optionally organizer
            $recipients = array_filter([$alertEmail]);

            // Check if organizer should also be notified. EventResource's
            // CheckboxList saves organizer_notifications as a numerically-
            // indexed list of selected slugs (['stock_low_alert', ...]) —
            // the previous check used $orgNotifications['stock_low_alert']
            // which only matches the associative shape, so the organizer
            // email was never appended even when the toggle was active.
            // Normalize both shapes into a slug set before lookup.
            $orgNotifications = $event->organizer_notifications ?? [];
            $notifySlugs = [];
            if (is_array($orgNotifications)) {
                foreach ($orgNotifications as $k => $v) {
                    if (is_int($k) && is_string($v)) {
                        // Indexed: value is the slug
                        $notifySlugs[$v] = true;
                    } elseif (is_string($k) && $v) {
                        // Associative legacy: key is slug, value truthy = enabled
                        $notifySlugs[$k] = true;
                    }
                }
            }
            if (!empty($notifySlugs['stock_low_alert']) && $organizer?->email) {
                $recipients[] = $organizer->email;
            }

            $recipients = array_unique($recipients);

            // Route through marketplace transport so the slug is auto-routed to the
            // transactional provider (stock_low_alert is in EmailRouting whitelist).
            foreach ($recipients as $recipient) {
                \App\Http\Controllers\Api\MarketplaceClient\BaseController::sendViaMarketplace(
                    $client,
                    $recipient,
                    '',
                    $subject,
                    $html,
                    [
                        'template_slug' => 'stock_low_alert',
                        'metadata' => [
                            'ticket_type_id' => $ticketType->id,
                            'event_id' => $event->id,
                            'remaining' => $remaining,
                            'threshold' => $threshold,
                        ],
                    ]
                );
            }

            \Log::info('Low stock alert sent', [
                'ticket_type_id' => $ticketType->id,
                'event_id' => $event->id,
                'remaining' => $remaining,
                'threshold' => $threshold,
                'recipients' => $recipients,
                'email' => $alertEmail,
            ]);
        } catch (\Exception $e) {
            \Log::warning('Failed to send low stock alert', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Construieste meta-ul biletului principal, adaugand marker-e pentru pachet.
     * Cand tt.service_category = 'package', biletul primeste 'is_package_umbrella=true'
     * + 'service_category=package' + 'package_outputs' snapshot pentru raportare.
     * Consistent cu POS flow (LeisureController::posSale meta la line 1286-1293).
     */
    /**
     * "Cumperi X primești Y gratis". Each cart line whose ticket type has the
     * rule becomes the paid line plus a free line on the event's "Invitatie"
     * type, both tagged with the same offer group.
     *
     *  - seated: the customer picked every seat; inside each group of X+Y seats
     *    the first X are paid and the last Y free;
     *  - not seated: quantity is what the customer pays for, the free tickets
     *    are added on top.
     */
    protected function applyBuyXGetYOffers(array $cartItems): array
    {
        $out = [];
        foreach ($cartItems as $item) {
            $item = (array) $item;
            $ttId = (int) ($item['ticket_type_id'] ?? 0);
            $eventId = (int) ($item['event_id'] ?? 0);
            $tt = ($ttId && $eventId)
                ? TicketType::with('event')->where('id', $ttId)->where('event_id', $eventId)->first()
                : null;
            $rule = BuyXGetYOffer::ruleFor($tt);
            if (!$rule || !$tt->event) {
                $out[] = $item;
                continue;
            }

            $seatUids = array_values(array_filter((array) ($item['seat_uids'] ?? [])));
            $seats = is_array($item['seats'] ?? null) ? $item['seats'] : [];
            $pickSeats = fn (array $uids) => array_values(array_filter(
                $seats,
                fn ($s) => in_array($s['seat_uid'] ?? null, $uids, true)
            ));

            if (!empty($seatUids)) {
                [$paidIdx, $freeIdx] = BuyXGetYOffer::splitSeats($rule, count($seatUids));
                $paidSeatUids = array_map(fn ($i) => $seatUids[$i], $paidIdx);
                $freeSeatUids = array_map(fn ($i) => $seatUids[$i], $freeIdx);
                $paidQty = count($paidSeatUids);
                $freeQty = count($freeSeatUids);
            } else {
                $paidSeatUids = $freeSeatUids = [];
                $paidQty = max(1, (int) ($item['quantity'] ?? 1));
                $freeQty = BuyXGetYOffer::freeFor($rule, $paidQty);
            }

            $paidName = $this->ticketTypeDisplayName($tt);
            $offer = [
                'rule' => 'buy_x_get_y',
                'buy' => $rule['buy'],
                'get' => $rule['get'],
                'group' => 'o' . count($out) . '-' . Str::lower(Str::random(8)),
                'ticket_type_id' => $tt->id,
                'ticket_type_name' => $paidName,
            ];

            $paid = $item;
            $paid['quantity'] = $paidQty;
            if (!empty($seatUids)) {
                $paid['seat_uids'] = $paidSeatUids;
                $paid['seats'] = $pickSeats($paidSeatUids);
            }
            // A line too short for the offer still counts as paid, no group.
            if ($freeQty > 0) {
                $paid['offer'] = $offer + ['role' => 'paid'];
            }
            $out[] = $paid;

            if ($freeQty > 0) {
                $invitation = BuyXGetYOffer::invitationTicketType($tt->event);
                $free = [
                    'event_id' => $item['event_id'],
                    'ticket_type_id' => $invitation->id,
                    'performance_id' => $item['performance_id'] ?? null,
                    'quantity' => $freeQty,
                    'price' => 0,
                    'ticket_type_name' => 'Invitatie',
                    'visit_date' => $item['visit_date'] ?? null,
                    'vehicle_info' => null,
                    'meta' => null,
                    'offer' => $offer + [
                        'role' => 'free',
                        'label' => BuyXGetYOffer::freeTicketLabel($rule, $paidName),
                    ],
                ];
                if (!empty($freeSeatUids)) {
                    $free['seat_uids'] = $freeSeatUids;
                    $free['event_seating_id'] = $item['event_seating_id'] ?? null;
                    $free['seats'] = $pickSeats($freeSeatUids);
                }
                $out[] = $free;
            }
        }

        return $out;
    }

    protected function buildTicketMeta(array $ticketMeta, bool $isPackage, array $packageOutputs, $tt): ?array
    {
        if ($isPackage) {
            $ticketMeta['is_package_umbrella'] = true;
            $ticketMeta['service_category'] = 'package';
            if (!empty($packageOutputs)) {
                $ticketMeta['package_outputs'] = $packageOutputs;
            }
            if ($tt && ($tt->issuing_company ?? null)) {
                $ticketMeta['issuing_company'] = $tt->issuing_company;
            }
        }
        return !empty($ticketMeta) ? $ticketMeta : null;
    }

    /**
     * Emite bilete-componente pentru pachetul cumparat online. Pentru fiecare
     * package_output (ticket_type_id, variant_id, qty), creez qty bilete cu:
     *  - price = 0 (pretul e in parintele "umbrella")
     *  - meta.from_package = true
     *  - meta.parent_package_ticket_id = umbrella.id
     *  - meta.visit_date + meta.variant + meta.issuing_company
     *
     * Fara componentele astea, un pachet cumparat online genera 1 singur bilet cu
     * numele pachetului -> operatorul de la poarta nu putea scana produsele reale.
     * Consistent cu POS flow (LeisureController::posSale line 1305-1364).
     */
    protected function fanOutPackageComponents(
        Ticket $umbrella,
        array $packageOutputs,
        Order $order,
        $orderItem,
        MarketplaceClient $client,
        $event,
        $marketplaceEvent,
        MarketplaceCustomer $customer,
        ?array $beneficiary,
        ?string $checkoutLocale,
        bool $isAutoConfirmed,
        ?string $visitDate
    ): void {
        $componentIds = collect($packageOutputs)->pluck('ticket_type_id')->filter()->unique();
        if ($componentIds->isEmpty()) return;

        $componentTypes = TicketType::query()->whereIn('id', $componentIds)->get()->keyBy('id');

        foreach ($packageOutputs as $row) {
            $compId = (int) ($row['ticket_type_id'] ?? 0);
            if (!$compId) continue;
            $compTt = $componentTypes->get($compId);
            if (!$compTt) continue;

            $compQty = max(1, (int) ($row['qty'] ?? 1));
            $compVariant = null;
            if (!empty($row['variant_id']) && is_array($compTt->meta['variants'] ?? null)) {
                foreach ($compTt->meta['variants'] as $cv) {
                    if (!is_array($cv) || empty($cv['label'])) continue;
                    $cvid = $cv['id'] ?? \Illuminate\Support\Str::slug($cv['label']);
                    if ($cvid === $row['variant_id']) {
                        $compVariant = [
                            'id' => $cvid,
                            'label' => $cv['label'],
                            'duration_minutes' => $cv['duration_minutes'] ?? null,
                        ];
                        break;
                    }
                }
            }

            for ($c = 0; $c < $compQty; $c++) {
                Ticket::create([
                    'marketplace_client_id' => $client->id,
                    'tenant_id' => $event?->tenant_id,
                    'order_id' => $order->id,
                    'order_item_id' => $orderItem->id,
                    'event_id' => $event?->id,
                    'marketplace_event_id' => $marketplaceEvent?->id,
                    'ticket_type_id' => $compTt->id,
                    'marketplace_customer_id' => $customer->id,
                    'code' => strtoupper(Str::random(8)),
                    'barcode' => Str::uuid()->toString(),
                    'locale' => $checkoutLocale,
                    'status' => $isAutoConfirmed ? 'valid' : 'pending',
                    'price' => 0, // componentele nu au pret propriu; pretul e in parintele "umbrella"
                    'attendee_name' => $beneficiary['name'] ?? null,
                    'attendee_email' => $beneficiary['email'] ?? null,
                    'meta' => array_filter([
                        'from_package' => true,
                        'parent_package_ticket_id' => $umbrella->id,
                        'service_category' => $compTt->service_category ?? 'access',
                        'issuing_company' => $compTt->issuing_company ?? 'primary',
                        'visit_date' => $visitDate,
                        'variant' => $compVariant,
                    ], fn ($v) => $v !== null),
                ]);
            }

            // Package components each occupy a real slot on their own
            // ticket_type — a package sale for 2 people that includes 3
            // activities inserts 6 component tickets. The umbrella's atomic
            // reservation earlier only covered the package TT itself, so
            // without this the component TTs' quota_sold stays flat while
            // real active tickets accumulate — every package sale under-
            // counts each component's quota_sold by $compQty. Not gated by
            // component.quota_total: if organizer left components as
            // unlimited (-1), the increment is harmless bookkeeping;
            // if they set a real cap, this keeps availability honest.
            TicketType::where('id', $compTt->id)->increment('quota_sold', $compQty);
        }
    }
}
