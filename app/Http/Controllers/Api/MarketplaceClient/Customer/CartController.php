<?php

namespace App\Http\Controllers\Api\MarketplaceClient\Customer;

use App\Http\Controllers\Api\MarketplaceClient\BaseController;
use App\Models\Event;
use App\Models\MarketplaceCart;
use App\Models\MarketplaceCustomer;
use App\Models\MarketplacePromoCode;
use App\Models\TicketType;
use App\Services\Seating\SeatHoldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class CartController extends BaseController
{
    public function __construct(
        protected SeatHoldService $seatHoldService
    ) {}

    /**
     * Get cart contents
     */
    public function index(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);
        $sessionId = $this->getSessionId($request);
        $customerId = $this->getCustomerId($request);

        $cart = MarketplaceCart::getOrCreate($sessionId, $client->id, $customerId);

        // Refresh prices and validate items
        $this->validateCartItems($cart);

        return $this->success([
            'cart' => $this->formatCart($cart),
        ]);
    }

    /**
     * Add item to cart
     */
    public function addItem(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            'event_id' => 'required|integer',
            'ticket_type_id' => 'required|integer',
            'quantity' => 'required|integer|min:1|max:20',
            'preview_token' => 'nullable|string',
            'performance_id' => 'nullable|integer',
        ]);

        // Check for valid preview token (allows adding unpublished events to cart)
        $previewToken = $validated['preview_token'] ?? null;
        $allowUnpublished = $previewToken && $this->validatePreviewToken($previewToken, $validated['event_id']);

        // Validate event exists and belongs to this marketplace
        $event = $this->findEvent($client->id, $validated['event_id'], $allowUnpublished);

        if (!$event) {
            return $this->error('Event not found or not available', 404);
        }

        // "Doar la intrare": nothing is sold or reserved online (preview/test carts excepted).
        if (!empty($event->door_sales_only) && !$allowUnpublished) {
            return $this->error('Biletele pentru acest eveniment se vând doar la intrare.', 409);
        }

        // Validate ticket type
        $ticketType = $this->findTicketType($event->id, $validated['ticket_type_id']);

        if (!$ticketType) {
            return $this->error('Ticket type not available', 404);
        }

        // Check availability
        $available = $this->getAvailableQuantity($ticketType);

        if ($available < $validated['quantity']) {
            return $this->error('Not enough tickets available', 400, [
                'available' => max(0, $available),
            ]);
        }

        // Check max per order
        if ($ticketType->max_per_order && $validated['quantity'] > $ticketType->max_per_order) {
            return $this->error("Maximum {$ticketType->max_per_order} tickets per order", 400);
        }

        $sessionId = $this->getSessionId($request);
        $customerId = $this->getCustomerId($request);
        $cart = MarketplaceCart::getOrCreate($sessionId, $client->id, $customerId);

        // Resolve performance for multi-day events
        $performanceId = $validated['performance_id'] ?? null;
        $performanceData = [];
        $effectivePrice = $this->getTicketPrice($ticketType);

        if ($performanceId) {
            $performance = \App\Models\Performance::where('id', $performanceId)
                ->where('event_id', $event->id)
                ->first();
            if ($performance) {
                $performanceData = [
                    'performance_id' => $performance->id,
                    'performance_date' => $performance->starts_at->format('Y-m-d'),
                    'performance_time' => $performance->starts_at->format('H:i'),
                    'performance_label' => $performance->label,
                ];
                // Check price override
                $priceOverride = $performance->getEffectivePrice($ticketType);
                if ($priceOverride !== null) {
                    $effectivePrice = $priceOverride / 100;
                }
            }
        }

        // Check if item already exists in cart
        $items = $cart->items ?? [];
        $itemKey = $event->id . '_' . $ticketType->id . ($performanceId ? '_' . $performanceId : '');

        $existingQuantity = $items[$itemKey]['quantity'] ?? 0;
        $totalQuantity = $existingQuantity + $validated['quantity'];

        // Check total quantity against limits
        if ($ticketType->max_per_order && $totalQuantity > $ticketType->max_per_order) {
            return $this->error("Maximum {$ticketType->max_per_order} tickets per order", 400);
        }

        if ($totalQuantity > $available) {
            return $this->error('Not enough tickets available', 400, [
                'available' => max(0, $available - $existingQuantity),
            ]);
        }

        // Add/update item
        $cart->addItem(array_merge([
            'event_id' => $event->id,
            'event_name' => $this->getEventName($event),
            'event_date' => $this->getEventDateIso($event),
            'event_image' => $this->getEventImage($event),
            'ticket_type_id' => $ticketType->id,
            'ticket_type_name' => $ticketType->name,
            'price' => $effectivePrice,
            'quantity' => $validated['quantity'],
            'currency' => $ticketType->currency ?? 'RON',
        ], $performanceData));

        $cart->extendExpiration(30);
        $cart->save();

        return $this->success([
            'cart' => $this->formatCart($cart),
            'message' => 'Item added to cart',
        ]);
    }

    /**
     * Add item with specific seats to cart (for seated events)
     * This method holds the seats for 15 minutes
     */
    public function addItemWithSeats(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            'event_id' => 'required|integer',
            'ticket_type_id' => 'required|integer',
            'event_seating_id' => 'required|integer',
            'seat_uids' => 'required|array|min:1|max:10',
            'seat_uids.*' => 'required|string|max:32',
            'seats' => 'nullable|array', // Optional seat details for display
            'preview_token' => 'nullable|string',
        ]);

        // Check for valid preview token (allows adding unpublished events to cart)
        $previewToken = $validated['preview_token'] ?? null;
        $allowUnpublished = $previewToken && $this->validatePreviewToken($previewToken, $validated['event_id']);

        // Validate event exists and belongs to this marketplace
        $event = $this->findEvent($client->id, $validated['event_id'], $allowUnpublished);

        if (!$event) {
            return $this->error('Event not found or not available', 404);
        }

        // "Doar la intrare": nothing is sold or reserved online (preview/test carts excepted).
        if (!empty($event->door_sales_only) && !$allowUnpublished) {
            return $this->error('Biletele pentru acest eveniment se vând doar la intrare.', 409);
        }

        // Validate ticket type
        $ticketType = $this->findTicketType($event->id, $validated['ticket_type_id']);

        if (!$ticketType) {
            return $this->error('Ticket type not available', 404);
        }

        $sessionId = $this->getSessionId($request);
        $quantity = count($validated['seat_uids']);

        // Check max per order
        if ($ticketType->max_per_order && $quantity > $ticketType->max_per_order) {
            return $this->error("Maximum {$ticketType->max_per_order} tickets per order", 400);
        }

        // Try to hold the seats
        try {
            $holdResult = $this->seatHoldService->holdSeats(
                $validated['event_seating_id'],
                $validated['seat_uids'],
                $sessionId
            );

            // Check if all seats were held
            if (!empty($holdResult['failed'])) {
                $failedUids = array_column($holdResult['failed'], 'seat_uid');
                $reasons = array_column($holdResult['failed'], 'reason');

                Log::info('CartController: Some seats could not be held', [
                    'event_id' => $event->id,
                    'session_id' => $sessionId,
                    'failed' => $holdResult['failed'],
                ]);

                // Release any seats that were held
                if (!empty($holdResult['held'])) {
                    $this->seatHoldService->releaseSeats(
                        $validated['event_seating_id'],
                        $holdResult['held'],
                        $sessionId
                    );
                }

                return $this->error('O parte dintre locurile alese nu mai sunt disponibile — au fost ocupate între timp. Te rugăm să alegi alte locuri.', 409, [
                    'unavailable_seats' => $failedUids,
                    'reasons' => $reasons,
                ]);
            }

            // All seats held successfully - add to cart
            $customerId = $this->getCustomerId($request);
            $cart = MarketplaceCart::getOrCreate($sessionId, $client->id, $customerId);

            // Remove existing item for this ticket type (seats replace, not add)
            $itemKey = $event->id . '_' . $ticketType->id;
            $items = $cart->items ?? [];

            // Release the seats of the previous selection for this item — but
            // only the ones that are NOT part of the new selection. The old
            // list can overlap the seats just held above (the client released
            // them and picked some again); releasing the whole old list put
            // those seats back on sale while they sat in the buyer's cart.
            if (isset($items[$itemKey])) {
                $previousSeatUids = $items[$itemKey]['seat_uids'] ?? [];
                $previousSeatingId = $items[$itemKey]['event_seating_id'] ?? null;
                $staleSeatUids = ((int) $previousSeatingId === (int) $validated['event_seating_id'])
                    ? array_values(array_diff($previousSeatUids, $holdResult['held']))
                    : $previousSeatUids;

                if (!empty($staleSeatUids) && $previousSeatingId) {
                    $this->seatHoldService->releaseSeats(
                        $previousSeatingId,
                        $staleSeatUids,
                        $sessionId
                    );
                }

                // Drop the old entry: MarketplaceCart::addItem() only bumps the
                // quantity of an existing key, which kept the old seat list.
                $cart->removeItem($itemKey);
            }

            // Add/update item with seat information
            $cart->addItem([
                'event_id' => $event->id,
                'event_name' => $this->getEventName($event),
                'event_date' => $this->getEventDateIso($event),
                'event_image' => $this->getEventImage($event),
                'ticket_type_id' => $ticketType->id,
                'ticket_type_name' => $ticketType->name,
                'price' => $this->getTicketPrice($ticketType),
                'quantity' => $quantity,
                'currency' => $ticketType->currency ?? 'RON',
                'event_seating_id' => $validated['event_seating_id'],
                'seat_uids' => $holdResult['held'],
                'seats' => $validated['seats'] ?? [], // Display info (section, row, seat labels)
                'hold_expires_at' => $holdResult['expires_at'],
            ]);

            // Extend cart expiration to match hold TTL (15 minutes)
            $cart->extendExpiration(15);
            $cart->save();

            Log::info('CartController: Added seats to cart', [
                'event_id' => $event->id,
                'ticket_type_id' => $ticketType->id,
                'session_id' => $sessionId,
                'seats_held' => count($holdResult['held']),
                'expires_at' => $holdResult['expires_at'],
            ]);

            return $this->success([
                'cart' => $this->formatCart($cart),
                'message' => 'Seats added to cart',
                'hold_expires_at' => $holdResult['expires_at'],
            ]);

        } catch (\Exception $e) {
            Log::error('CartController: Failed to hold seats', [
                'event_id' => $event->id,
                'session_id' => $sessionId,
                'error' => $e->getMessage(),
            ]);

            return $this->error('Failed to reserve seats. Please try again.', 500);
        }
    }

    /**
     * Release seats for a cart item (without removing the item)
     * Used when customer deselects seats but keeps the ticket type
     */
    public function releaseSeats(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            'event_seating_id' => 'required|integer',
            'seat_uids' => 'required|array|min:1',
            'seat_uids.*' => 'required|string|max:32',
        ]);

        $sessionId = $this->getSessionId($request);

        try {
            $result = $this->seatHoldService->releaseSeats(
                $validated['event_seating_id'],
                $validated['seat_uids'],
                $sessionId
            );

            Log::info('CartController: Released seats', [
                'session_id' => $sessionId,
                'released' => count($result['released']),
            ]);

            return $this->success([
                'released' => $result['released'],
                'message' => 'Seats released',
            ]);

        } catch (\Exception $e) {
            Log::error('CartController: Failed to release seats', [
                'session_id' => $sessionId,
                'error' => $e->getMessage(),
            ]);

            return $this->error('Failed to release seats', 500);
        }
    }

    /**
     * Update cart item quantity
     */
    public function updateItem(Request $request, string $itemKey): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            'quantity' => 'required|integer|min:0|max:20',
        ]);

        $sessionId = $this->getSessionId($request);
        $cart = MarketplaceCart::bySession($sessionId, $client->id)->first();

        if (!$cart) {
            return $this->error('Cart not found', 404);
        }

        $items = $cart->items ?? [];
        if (!isset($items[$itemKey])) {
            return $this->error('Item not found in cart', 404);
        }

        if ($validated['quantity'] === 0) {
            // Remove item
            $cart->removeItem($itemKey);
        } else {
            // Validate availability
            $ticketType = TicketType::find($items[$itemKey]['ticket_type_id']);
            if ($ticketType) {
                $available = $this->getAvailableQuantity($ticketType);

                if ($validated['quantity'] > $available) {
                    return $this->error('Not enough tickets available', 400, [
                        'available' => $available,
                    ]);
                }

                if ($ticketType->max_per_order && $validated['quantity'] > $ticketType->max_per_order) {
                    return $this->error("Maximum {$ticketType->max_per_order} tickets per order", 400);
                }
            }

            $cart->updateItem($itemKey, $validated['quantity']);
        }

        $cart->extendExpiration(30);
        $cart->save();

        return $this->success([
            'cart' => $this->formatCart($cart),
            'message' => 'Cart updated',
        ]);
    }

    /**
     * Remove item from cart (and release any held seats)
     */
    public function removeItem(Request $request, string $itemKey): JsonResponse
    {
        $client = $this->requireClient($request);
        $sessionId = $this->getSessionId($request);

        $cart = MarketplaceCart::bySession($sessionId, $client->id)->first();

        if (!$cart) {
            return $this->error('Cart not found', 404);
        }

        $items = $cart->items ?? [];
        if (!isset($items[$itemKey])) {
            return $this->error('Item not found in cart', 404);
        }

        // Release any held seats before removing the item
        $item = $items[$itemKey];
        if (!empty($item['seat_uids']) && !empty($item['event_seating_id'])) {
            try {
                $this->seatHoldService->releaseSeats(
                    $item['event_seating_id'],
                    $item['seat_uids'],
                    $sessionId
                );

                Log::info('CartController: Released seats on item removal', [
                    'session_id' => $sessionId,
                    'item_key' => $itemKey,
                    'seats_released' => count($item['seat_uids']),
                ]);
            } catch (\Exception $e) {
                Log::warning('CartController: Failed to release seats on item removal', [
                    'session_id' => $sessionId,
                    'error' => $e->getMessage(),
                ]);
                // Continue with removal even if seat release fails
            }
        }

        $cart->removeItem($itemKey);
        $cart->save();

        return $this->success([
            'cart' => $this->formatCart($cart),
            'message' => 'Item removed from cart',
        ]);
    }

    /**
     * Clear cart (and release all held seats)
     */
    public function clear(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);
        $sessionId = $this->getSessionId($request);

        $cart = MarketplaceCart::bySession($sessionId, $client->id)->first();

        if ($cart) {
            // Release all held seats before clearing
            $items = $cart->items ?? [];
            foreach ($items as $itemKey => $item) {
                if (!empty($item['seat_uids']) && !empty($item['event_seating_id'])) {
                    try {
                        $this->seatHoldService->releaseSeats(
                            $item['event_seating_id'],
                            $item['seat_uids'],
                            $sessionId
                        );

                        Log::info('CartController: Released seats on cart clear', [
                            'session_id' => $sessionId,
                            'event_seating_id' => $item['event_seating_id'],
                            'seats_released' => count($item['seat_uids']),
                        ]);
                    } catch (\Exception $e) {
                        Log::warning('CartController: Failed to release seats on cart clear', [
                            'session_id' => $sessionId,
                            'error' => $e->getMessage(),
                        ]);
                        // Continue clearing even if seat release fails
                    }
                }
            }

            $cart->clearItems();
            $cart->save();
        }

        return $this->success([
            'cart' => $cart ? $this->formatCart($cart) : $this->emptyCart(),
            'message' => 'Cart cleared',
        ]);
    }

    /**
     * Apply promo code
     */
    public function applyPromoCode(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);

        $validated = $request->validate([
            'code' => 'required|string|max:50',
        ]);

        $sessionId = $this->getSessionId($request);
        $cart = MarketplaceCart::bySession($sessionId, $client->id)->first();

        if (!$cart || $cart->isEmpty()) {
            return $this->error('Cart is empty', 400);
        }

        // Get event IDs in cart
        $eventIds = collect($cart->items)->pluck('event_id')->unique()->values()->toArray();

        // Find promo code - must be for one of the events in cart
        $promoCode = MarketplacePromoCode::where('code', $validated['code'])
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('valid_from')->orWhere('valid_from', '<=', now());
            })
            ->where(function ($q) {
                $q->whereNull('valid_until')->orWhere('valid_until', '>=', now());
            })
            ->where(function ($q) use ($eventIds) {
                $q->whereNull('marketplace_event_id')
                    ->orWhereIn('marketplace_event_id', $eventIds);
            })
            ->first();

        if (!$promoCode) {
            return $this->error('Invalid or expired promo code', 400);
        }

        // Check usage limits
        if ($promoCode->max_uses !== null && $promoCode->times_used >= $promoCode->max_uses) {
            return $this->error('Promo code has reached its usage limit', 400);
        }

        // Check minimum purchase
        if ($promoCode->min_purchase_amount && $cart->subtotal < $promoCode->min_purchase_amount) {
            return $this->error(
                'Minimum purchase amount is ' . number_format($promoCode->min_purchase_amount, 2) . ' ' . $cart->currency,
                400
            );
        }

        // Apply promo code
        $cart->applyPromoCode([
            'code' => $promoCode->code,
            'discount_type' => $promoCode->discount_type,
            'discount_value' => (float) $promoCode->discount_value,
            'max_discount_amount' => $promoCode->max_discount_amount ? (float) $promoCode->max_discount_amount : null,
            'name' => $promoCode->name ?? $promoCode->code,
        ]);
        $cart->save();

        return $this->success([
            'cart' => $this->formatCart($cart),
            'message' => 'Promo code applied',
        ]);
    }

    /**
     * Remove promo code
     */
    public function removePromoCode(Request $request): JsonResponse
    {
        $client = $this->requireClient($request);
        $sessionId = $this->getSessionId($request);

        $cart = MarketplaceCart::bySession($sessionId, $client->id)->first();

        if (!$cart) {
            return $this->error('Cart not found', 404);
        }

        $cart->removePromoCode();
        $cart->save();

        return $this->success([
            'cart' => $this->formatCart($cart),
            'message' => 'Promo code removed',
        ]);
    }

    // =========================================
    // Helper methods
    // =========================================

    /**
     * Find a published event belonging to the marketplace client
     */
    protected function findEvent(int $clientId, int $eventId, bool $allowUnpublished = false): ?Event
    {
        $query = Event::where('marketplace_client_id', $clientId)
            ->where('id', $eventId);

        if (!$allowUnpublished) {
            $query->where('is_published', true);
        }

        return $query->where(function ($q) {
                $q->whereNull('is_cancelled')->orWhere('is_cancelled', false);
            })
            ->first();
    }

    /**
     * Find an active ticket type for a given event
     */
    protected function findTicketType(int $eventId, int $ticketTypeId): ?TicketType
    {
        return TicketType::where('event_id', $eventId)
            ->where('id', $ticketTypeId)
            ->where('status', 'active')
            ->first();
    }

    /**
     * Get available quantity for a ticket type, respecting shared pool if set.
     */
    protected function getAvailableQuantity(TicketType $ticketType): int
    {
        $ownAvailable = ($ticketType->quota_total === null || $ticketType->quota_total < 0)
            ? PHP_INT_MAX
            : max(0, $ticketType->quota_total - ($ticketType->quota_sold ?? 0));

        // If independent stock or no shared pool, return own availability
        if ($ticketType->is_independent_stock) {
            return $ownAvailable;
        }

        // Check shared pool (general_quota on event)
        $event = $ticketType->event;
        if (!$event || $event->general_quota === null) {
            return $ownAvailable;
        }

        $soldNonIndependent = $event->ticketTypes()
            ->where('is_independent_stock', false)
            ->sum('quota_sold');
        $poolRemaining = max(0, $event->general_quota - (int) $soldNonIndependent);

        return min($ownAvailable, $poolRemaining);
    }

    /**
     * Get ticket price (sale price or regular price, in currency units)
     */
    protected function getTicketPrice(TicketType $ticketType): float
    {
        $cents = $ticketType->sale_price_cents ?? $ticketType->price_cents;
        return $cents ? (float) ($cents / 100) : 0.0;
    }

    /**
     * Get event display name
     */
    protected function getEventName(Event $event): string
    {
        $title = $event->getTranslation('title', 'ro');
        if (is_array($title)) {
            return $title['ro'] ?? $title['en'] ?? reset($title) ?: 'Event';
        }
        return $title ?: 'Event';
    }

    /**
     * Get event date as ISO8601 string
     */
    protected function getEventDateIso(Event $event): string
    {
        $date = $event->event_date ?? $event->range_start_date;
        $time = $event->start_time ?? '00:00:00';

        if ($date) {
            return $date->format('Y-m-d') . 'T' . $time;
        }

        return now()->toIso8601String();
    }

    /**
     * Get event poster image URL
     */
    protected function getEventImage(Event $event): ?string
    {
        if (!$event->poster_url) {
            return null;
        }

        return Storage::disk('public')->url($event->poster_url);
    }

    /**
     * Get session ID from request
     * SECURITY FIX: Generate cryptographically secure session IDs
     */
    protected function getSessionId(Request $request): string
    {
        // Try X-Session-ID header first (sent by proxy)
        $headerSession = $request->header('X-Session-ID');
        if ($headerSession && preg_match('/^[a-zA-Z0-9]{32,64}$/', $headerSession)) {
            return $headerSession;
        }

        // Try Laravel session
        try {
            if ($request->hasSession() && ($sessionId = $request->session()->getId())) {
                if (strlen($sessionId) >= 32) {
                    return $sessionId;
                }
            }
        } catch (\Exception $e) {
            // Session not available, fall through
        }

        // Try cookie (must be validated format)
        $cookieSession = $request->cookie('session_id');
        if ($cookieSession && preg_match('/^[a-zA-Z0-9]{32,64}$/', $cookieSession)) {
            return $cookieSession;
        }

        // SECURITY FIX: Generate cryptographically secure random ID
        return bin2hex(random_bytes(32));
    }

    /**
     * Get customer ID if logged in
     */
    protected function getCustomerId(Request $request): ?int
    {
        $user = $request->user();
        return $user instanceof MarketplaceCustomer ? $user->id : null;
    }

    /**
     * Format cart for response
     */
    protected function formatCart(MarketplaceCart $cart): array
    {
        $items = collect($cart->items ?? [])->map(function ($item, $key) {
            $formattedItem = [
                'key' => $key,
                'event_id' => $item['event_id'],
                'event_name' => $item['event_name'],
                'event_date' => $item['event_date'],
                'event_image' => $item['event_image'] ?? null,
                'ticket_type_id' => $item['ticket_type_id'],
                'ticket_type_name' => $item['ticket_type_name'],
                'price' => (float) $item['price'],
                'quantity' => (int) $item['quantity'],
                'total' => (float) ($item['price'] * $item['quantity']),
                'currency' => $item['currency'] ?? 'RON',
            ];

            // Include seat information if present
            if (!empty($item['seat_uids'])) {
                $formattedItem['has_seats'] = true;
                $formattedItem['event_seating_id'] = $item['event_seating_id'] ?? null;
                $formattedItem['seat_uids'] = $item['seat_uids'];
                $formattedItem['seats'] = $item['seats'] ?? [];
                $formattedItem['hold_expires_at'] = $item['hold_expires_at'] ?? null;
            } else {
                $formattedItem['has_seats'] = false;
            }

            return $formattedItem;
        })->values();

        return [
            'id' => $cart->id,
            'items' => $items,
            'item_count' => $cart->getItemCount(),
            'subtotal' => (float) $cart->subtotal,
            'discount' => (float) $cart->discount,
            'total' => (float) $cart->total,
            'currency' => $cart->currency,
            'promo_code' => $cart->promo_code ? [
                'code' => $cart->promo_code['code'],
                'name' => $cart->promo_code['name'] ?? $cart->promo_code['code'],
                'discount_type' => $cart->promo_code['discount_type'],
                'discount_value' => $cart->promo_code['discount_value'],
            ] : null,
            'expires_at' => $cart->expires_at?->toIso8601String(),
            'is_empty' => $cart->isEmpty(),
        ];
    }

    /**
     * Return empty cart structure
     */
    protected function emptyCart(): array
    {
        return [
            'id' => null,
            'items' => [],
            'item_count' => 0,
            'subtotal' => 0,
            'discount' => 0,
            'total' => 0,
            'currency' => 'RON',
            'promo_code' => null,
            'expires_at' => null,
            'is_empty' => true,
        ];
    }

    /**
     * Validate cart items (check availability, prices)
     */
    protected function validateCartItems(MarketplaceCart $cart): void
    {
        $items = $cart->items ?? [];
        $modified = false;

        foreach ($items as $key => $item) {
            $ticketType = TicketType::with('event')
                ->where('id', $item['ticket_type_id'])
                ->first();

            if (!$ticketType || $ticketType->status !== 'active' || !$ticketType->event || !$ticketType->event->is_published) {
                // Remove unavailable items
                unset($items[$key]);
                $modified = true;
                continue;
            }

            // Check availability
            $available = $this->getAvailableQuantity($ticketType);

            if ($item['quantity'] > $available) {
                if ($available <= 0) {
                    unset($items[$key]);
                } else {
                    $items[$key]['quantity'] = $available;
                }
                $modified = true;
            }

            // Update price if changed
            $currentPrice = $this->getTicketPrice($ticketType);
            if ((float) $item['price'] !== $currentPrice) {
                $items[$key]['price'] = $currentPrice;
                $modified = true;
            }
        }

        if ($modified) {
            $cart->items = $items;
            $cart->recalculate();
            $cart->save();
        }
    }
}
