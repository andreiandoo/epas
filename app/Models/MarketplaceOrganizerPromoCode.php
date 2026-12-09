<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class MarketplaceOrganizerPromoCode extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'mkt_promo_codes';

    protected $fillable = [
        'marketplace_client_id',
        'marketplace_organizer_id',
        'marketplace_event_id',
        'code',
        'name',
        'description',
        'type',
        'value',
        'applies_to',
        'ticket_type_id',
        'applicable_ticket_type_ids',
        'min_purchase_amount',
        'max_discount_amount',
        'min_tickets',
        'usage_limit',
        'usage_limit_per_customer',
        'usage_count',
        'starts_at',
        'expires_at',
        'status',
        'is_public',
        'metadata',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'min_purchase_amount' => 'decimal:2',
        'max_discount_amount' => 'decimal:2',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'is_public' => 'boolean',
        'metadata' => 'array',
        'applicable_ticket_type_ids' => 'array',
    ];

    /**
     * Resolve effective list of allowed ticket type IDs:
     *  - if applicable_ticket_type_ids array set → use it
     *  - else fallback to single ticket_type_id (legacy)
     */
    public function getApplicableTicketTypeIdsList(): array
    {
        $ids = $this->applicable_ticket_type_ids;
        if (is_array($ids) && count($ids) > 0) {
            return array_map('intval', $ids);
        }
        return $this->ticket_type_id ? [(int) $this->ticket_type_id] : [];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($promoCode) {
            if (empty($promoCode->code)) {
                $promoCode->code = strtoupper(Str::random(8));
            } else {
                $promoCode->code = strtoupper($promoCode->code);
            }
        });
    }

    // =========================================
    // Relationships
    // =========================================

    public function marketplaceClient(): BelongsTo
    {
        return $this->belongsTo(MarketplaceClient::class);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(MarketplaceOrganizer::class, 'marketplace_organizer_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'marketplace_event_id');
    }

    public function ticketType(): BelongsTo
    {
        return $this->belongsTo(TicketType::class, 'ticket_type_id');
    }

    public function usage(): HasMany
    {
        return $this->hasMany(MarketplacePromoCodeUsage::class, 'promo_code_id');
    }

    // =========================================
    // Status Checks
    // =========================================

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isExpired(): bool
    {
        if ($this->expires_at && $this->expires_at->isPast()) {
            return true;
        }

        return $this->status === 'expired';
    }

    public function isExhausted(): bool
    {
        if ($this->usage_limit && $this->usage_count >= $this->usage_limit) {
            return true;
        }

        return $this->status === 'exhausted';
    }

    public function hasStarted(): bool
    {
        if (!$this->starts_at) {
            return true;
        }

        return $this->starts_at->isPast();
    }

    // =========================================
    // Validation
    // =========================================

    /**
     * Check if the promo code is valid for use
     */
    public function isValid(): bool
    {
        if (!$this->isActive()) {
            return false;
        }

        if (!$this->hasStarted()) {
            return false;
        }

        if ($this->isExpired()) {
            return false;
        }

        if ($this->isExhausted()) {
            return false;
        }

        return true;
    }

    /**
     * Validate promo code for a specific cart
     */
    public function validateForCart(array $cart, ?string $customerEmail = null, ?int $customerId = null): array
    {
        // Surface the specific reason instead of the generic "nu este activ".
        // Order matches isValid()'s short-circuit order so the message reflects
        // the first failing check (active → started → not expired → not exhausted).
        if (!$this->isActive()) {
            return ['valid' => false, 'reason' => 'Codul promoțional este dezactivat'];
        }
        if (!$this->hasStarted()) {
            $when = $this->starts_at?->format('d.m.Y');
            return ['valid' => false, 'reason' => $when
                ? "Codul promoțional este valabil începând cu {$when}"
                : 'Codul promoțional nu este încă valid'];
        }
        if ($this->isExpired()) {
            $when = $this->expires_at?->format('d.m.Y');
            return ['valid' => false, 'reason' => $when
                ? "Codul promoțional a expirat pe {$when}"
                : 'Codul promoțional a expirat'];
        }
        if ($this->isExhausted()) {
            return ['valid' => false, 'reason' => 'Codul promoțional a atins limita de utilizări'];
        }

        // „Toate evenimentele” = ale organizatorului codului (și ale celor asociați pe
        // același site whitelabel); restul coșului nu contează pentru cod
        if ($this->applies_to === 'all_events') {
            $cart = $this->cartForOrganizers($cart);
            if ($cart === null) {
                return ['valid' => false, 'reason' => 'Codul promoțional nu este valid pentru evenimentele din coș'];
            }
        }

        // Check minimum purchase amount
        $cartTotal = $cart['total'] ?? 0;
        if ($this->min_purchase_amount && $cartTotal < (float) $this->min_purchase_amount) {
            return [
                'valid' => false,
                'reason' => "Suma minimă de achiziție este {$this->min_purchase_amount}",
            ];
        }

        // Check minimum tickets
        $ticketCount = $cart['ticket_count'] ?? count($cart['items'] ?? []);
        if ($this->min_tickets && $ticketCount < $this->min_tickets) {
            return [
                'valid' => false,
                'reason' => "Sunt necesare minim {$this->min_tickets} bilete",
            ];
        }

        // Check per-customer usage limit
        if ($this->usage_limit_per_customer && $customerEmail) {
            $customerUsageCount = $this->usage()
                ->where('customer_email', $customerEmail)
                ->count();

            if ($customerUsageCount >= $this->usage_limit_per_customer) {
                return ['valid' => false, 'reason' => 'Ai folosit deja acest cod promoțional'];
            }
        }

        // Check event applicability
        if ($this->applies_to === 'specific_event' && $this->marketplace_event_id) {
            // orice eveniment din coș, nu doar primul
            $cartEventIds = collect($cart['items'] ?? [])->pluck('event_id')->filter()->map(fn ($id) => (int) $id);
            if ($cartEventIds->isEmpty() && ! empty($cart['event_id'])) {
                $cartEventIds = collect([(int) $cart['event_id']]);
            }
            if ($cartEventIds->isNotEmpty() && ! $cartEventIds->contains((int) $this->marketplace_event_id)) {
                return ['valid' => false, 'reason' => 'Codul promoțional nu este valid pentru acest eveniment'];
            }
        }

        // Check ticket type applicability
        if ($this->applies_to === 'ticket_type') {
            $allowedIds = $this->getApplicableTicketTypeIdsList();
            if (count($allowedIds) > 0) {
                $hasApplicableTicket = false;
                foreach ($cart['items'] ?? [] as $item) {
                    $ttId = (int) ($item['ticket_type_id'] ?? 0);
                    if ($ttId && in_array($ttId, $allowedIds, true)) {
                        $hasApplicableTicket = true;
                        break;
                    }
                }

                if (!$hasApplicableTicket) {
                    return ['valid' => false, 'reason' => 'Codul promoțional nu este valid pentru tipurile de bilete selectate'];
                }
            }
        }

        return ['valid' => true, 'reason' => null];
    }

    // =========================================
    // Discount Calculation
    // =========================================

    /**
     * Calculate discount amount for a cart
     */
    public function calculateDiscount(array $cart): array
    {
        $subtotal = (float) ($cart['total'] ?? 0);
        $applicableAmount = $this->getApplicableAmount($cart);

        if ($this->type === 'percentage') {
            $discount = $applicableAmount * ((float) $this->value / 100);
        } else {
            $discount = min((float) $this->value, $applicableAmount);
        }

        // Apply max discount cap
        if ($this->max_discount_amount && $discount > (float) $this->max_discount_amount) {
            $discount = (float) $this->max_discount_amount;
        }

        $discount = round($discount, 2);

        return [
            'discount_amount' => $discount,
            'original_amount' => $subtotal,
            'final_amount' => max(0, $subtotal - $discount),
            'applied_to' => $this->applies_to,
        ];
    }

    /** @var array<int, int>|null */
    protected ?array $promoOrganizerIdsCache = null;

    /**
     * Organizatorii pe ale căror evenimente merge un cod „toate evenimentele”:
     * al codului plus cei asociați cu el pe același site whitelabel (în ambele sensuri).
     *
     * @return array<int, int>
     */
    public function promoOrganizerIds(): array
    {
        if ($this->promoOrganizerIdsCache !== null) {
            return $this->promoOrganizerIdsCache;
        }

        $ids = [(int) $this->marketplace_organizer_id];
        $organizer = $this->organizer;
        if ($organizer) {
            $ids = array_merge($ids, $organizer->whitelabelOrganizerIds());
            foreach (MarketplaceOrganizer::whitelabelHostIds($organizer) as $hostId) {
                $host = MarketplaceOrganizer::find($hostId);
                if ($host) {
                    $ids = array_merge($ids, $host->whitelabelOrganizerIds());
                }
            }
        }

        return $this->promoOrganizerIdsCache = array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    /** True dacă evenimentul (events sau marketplace_events) e al unui organizator al codului. */
    public function coversEvent(?int $eventId): bool
    {
        if (! $eventId) {
            return false;
        }

        return in_array($this->organizerOfEvent($eventId), $this->promoOrganizerIds(), true);
    }

    /** @var array<int, int|null> */
    protected array $eventOrganizerCache = [];

    protected function organizerOfEvent(int $eventId): ?int
    {
        $cache = &$this->eventOrganizerCache;
        if (! array_key_exists($eventId, $cache)) {
            $org = Event::whereKey($eventId)->value('marketplace_organizer_id')
                ?? MarketplaceEvent::whereKey($eventId)->value('marketplace_organizer_id');
            $cache[$eventId] = $org ? (int) $org : null;
        }

        return $cache[$eventId];
    }

    /**
     * Coșul redus la liniile de pe evenimentele organizatorilor codului.
     * Null dacă nu rămâne nimic. Fără linii trimise, judecăm după event_id-ul coșului.
     */
    protected function cartForOrganizers(array $cart): ?array
    {
        $items = $cart['items'] ?? [];
        if (empty($items)) {
            return $this->coversEvent(isset($cart['event_id']) ? (int) $cart['event_id'] : null) ? $cart : null;
        }

        $kept = array_values(array_filter($items, fn ($item) => $this->coversEvent(
            (int) ($item['event_id'] ?? $cart['event_id'] ?? 0)
        )));
        if (empty($kept)) {
            return null;
        }

        $cart['items'] = $kept;
        $cart['total'] = round(array_sum(array_map(fn ($i) => (float) ($i['total'] ?? 0), $kept)), 2);
        $cart['ticket_count'] = (int) array_sum(array_map(fn ($i) => (int) ($i['quantity'] ?? 1), $kept));

        return $cart;
    }

    /**
     * Get the amount the discount should be applied to
     */
    protected function getApplicableAmount(array $cart): float
    {
        if ($this->applies_to === 'all_events') {
            return (float) ($this->cartForOrganizers($cart)['total'] ?? 0);
        }

        if ($this->applies_to === 'specific_event' && $this->marketplace_event_id) {
            $total = 0;
            foreach ($cart['items'] ?? [] as $item) {
                if (($item['event_id'] ?? null) == $this->marketplace_event_id) {
                    $total += (float) ($item['total'] ?? 0);
                }
            }
            return $total;
        }

        if ($this->applies_to === 'ticket_type') {
            $allowedIds = $this->getApplicableTicketTypeIdsList();
            if (count($allowedIds) > 0) {
                $total = 0;
                foreach ($cart['items'] ?? [] as $item) {
                    $ttId = (int) ($item['ticket_type_id'] ?? 0);
                    if ($ttId && in_array($ttId, $allowedIds, true)) {
                        $total += (float) ($item['total'] ?? 0);
                    }
                }
                return $total;
            }
        }

        return (float) ($cart['total'] ?? 0);
    }

    // =========================================
    // Usage Tracking
    // =========================================

    /**
     * Record usage of this promo code
     */
    public function recordUsage(Order $order, float $discountApplied, ?MarketplaceCustomer $customer = null, ?string $ipAddress = null): MarketplacePromoCodeUsage
    {
        $usage = $this->usage()->create([
            'order_id' => $order->id,
            'marketplace_customer_id' => $customer?->id,
            'customer_email' => $order->customer_email,
            'discount_applied' => $discountApplied,
            'order_total' => $order->total,
            'ip_address' => $ipAddress,
        ]);

        // Increment usage count
        $this->increment('usage_count');

        // Check if exhausted
        if ($this->usage_limit && $this->usage_count >= $this->usage_limit) {
            $this->update(['status' => 'exhausted']);
        }

        return $usage;
    }

    // =========================================
    // Actions
    // =========================================

    /**
     * Activate the promo code
     */
    public function activate(): void
    {
        $this->update(['status' => 'active']);
    }

    /**
     * Deactivate the promo code
     */
    public function deactivate(): void
    {
        $this->update(['status' => 'inactive']);
    }

    /**
     * Get formatted discount description
     */
    public function getFormattedDiscount(): string
    {
        if ($this->type === 'percentage') {
            return "{$this->value}%";
        }

        return number_format($this->value, 2) . ' RON';
    }

    // =========================================
    // Scopes
    // =========================================

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeForOrganizer($query, int $organizerId)
    {
        return $query->where('marketplace_organizer_id', $organizerId);
    }

    public function scopeForEvent($query, int $eventId)
    {
        return $query->where(function ($q) use ($eventId) {
            $q->where('applies_to', 'all_events')
              ->orWhere(function ($q2) use ($eventId) {
                  $q2->where('applies_to', 'specific_event')
                     ->where('marketplace_event_id', $eventId);
              });
        });
    }

    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    public function scopeValid($query)
    {
        return $query->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('starts_at')
                  ->orWhere('starts_at', '<=', now());
            })
            ->where(function ($q) {
                $q->whereNull('expires_at')
                  ->orWhere('expires_at', '>', now());
            })
            ->where(function ($q) {
                $q->whereNull('usage_limit')
                  ->orWhereRaw('usage_count < usage_limit');
            });
    }
}
