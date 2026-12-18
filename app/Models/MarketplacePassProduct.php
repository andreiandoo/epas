<?php

namespace App\Models;

use App\Support\MarketplaceTz;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketplacePassProduct extends Model
{
    protected $fillable = [
        'marketplace_client_id', 'marketplace_organizer_id', 'name', 'slug', 'description', 'terms',
        'entries_paid', 'entries_bonus', 'max_entries_per_event', 'valid_until',
        'sales_start_at', 'sales_end_at', 'max_sales', 'eligibility', 'status', 'currency',
        'cancel_hours', 'max_active_events',
        'kind', 'tagline', 'audience', 'highlights', 'gift_text', 'accent_color', 'cover_image', 'logo_image',
        'reference_ticket_price', 'sort_order',
        'reservations_open_at', 'booking_window_days', 'gift_event_id', 'gift_ticket_type_id', 'gift_tickets',
        'sales_group', 'validity_months', 'validity_starts_on', 'excluded_titles',
    ];

    /** Tipurile de abonament, pentru filtrele de pe pagina publică. */
    public const KINDS = [
        'copii'    => 'Spectacole pentru copii',
        'teatru'   => 'Teatru',
        'muzica'   => 'Muzică clasică',
        'concerte' => 'Concerte',
        'opera'    => 'Operă și balet',
        'comedie'  => 'Stand-up și comedie',
        'altele'   => 'Altele',
    ];

    protected $casts = [
        'entries_paid'          => 'integer',
        'entries_bonus'         => 'integer',
        'max_entries_per_event' => 'integer',
        'max_sales'             => 'integer',
        'cancel_hours'          => 'integer',
        'max_active_events'     => 'integer',
        'valid_until'           => 'date',
        'highlights'            => 'array',
        'excluded_titles'       => 'array',
        'reference_ticket_price' => 'decimal:2',
        'sort_order'            => 'integer',
        'booking_window_days'   => 'integer',
        'gift_tickets'          => 'integer',
        'validity_months'       => 'integer',
        'validity_starts_on'    => 'date',
    ];

    /** Ecranele de eveniment arată câmpurile de abonament doar dacă există abonamente. */
    public static function marketplaceHasAny(?int $clientId): bool
    {
        static $cache = [];

        if (!$clientId) {
            return false;
        }

        return $cache[$clientId] ??= rescue(fn () => static::where('marketplace_client_id', $clientId)->exists(), false, false);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(MarketplaceOrganizer::class, 'marketplace_organizer_id');
    }

    /** Alte societăți ale aceluiași organizator; principalul rămâne marketplace_organizer_id. */
    public function extraOrganizers(): BelongsToMany
    {
        return $this->belongsToMany(MarketplaceOrganizer::class, 'marketplace_pass_product_organizers', 'pass_product_id', 'marketplace_organizer_id')
            ->withTimestamps();
    }

    public static function hasExtraOrganizersTable(): bool
    {
        static $exists = null;

        return $exists ??= \Illuminate\Support\Facades\Schema::hasTable('marketplace_pass_product_organizers');
    }

    /** Organizatorul principal, apoi celelalte societăți. */
    public function organizerIds(): array
    {
        $ids = [(int) $this->marketplace_organizer_id];
        if (static::hasExtraOrganizersTable()) {
            $ids = array_merge($ids, $this->extraOrganizers->pluck('id')->map(fn ($id) => (int) $id)->all());
        }

        return array_values(array_unique(array_filter($ids)));
    }

    public function giftEvent(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'gift_event_id');
    }

    public function giftTicketType(): BelongsTo
    {
        return $this->belongsTo(TicketType::class, 'gift_ticket_type_id');
    }

    public function hasGift(): bool
    {
        return $this->gift_event_id && $this->gift_ticket_type_id && (int) $this->gift_tickets > 0;
    }

    /**
     * De când se poate rezerva la un spectacol care începe la $start: cea mai
     * târzie dintre deschiderea rezervărilor și fereastra de zile. Ora locală.
     */
    public function bookingOpensAt(?Carbon $start = null): ?Carbon
    {
        $tz = MarketplaceTz::DEFAULT_TIMEZONE;
        $dates = [];
        if ($this->reservations_open_at) {
            $dates[] = Carbon::parse($this->reservations_open_at, $tz);
        }
        if ($start && (int) $this->booking_window_days > 0) {
            $dates[] = $start->copy()->setTimezone($tz)->subDays((int) $this->booking_window_days)->startOfDay();
        }

        return $dates ? max($dates) : null;
    }

    public function variants(): HasMany
    {
        return $this->hasMany(MarketplacePassVariant::class, 'pass_product_id')->orderBy('sort_order')->orderBy('id');
    }

    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'marketplace_pass_product_events', 'pass_product_id', 'event_id');
    }

    public function passes(): HasMany
    {
        return $this->hasMany(MarketplacePass::class, 'pass_product_id');
    }

    /** Abonamentele care împart limita de vânzare (același sales_group), inclusiv acesta. */
    public function salesGroupIds(): array
    {
        if (!$this->sales_group) {
            return [(int) $this->id];
        }

        return static::where('marketplace_client_id', $this->marketplace_client_id)
            ->where('sales_group', $this->sales_group)
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Vândute și în plată (fără probe), pe tot grupul cu limită comună. */
    public function passesTaken(): array
    {
        $counts = MarketplacePass::whereIn('pass_product_id', $this->salesGroupIds())
            ->whereIn('status', ['pending', 'active'])
            ->whereNull('meta->test')
            ->selectRaw('status, COUNT(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        return ['active' => (int) ($counts['active'] ?? 0), 'pending' => (int) ($counts['pending'] ?? 0)];
    }

    /**
     * Până când e valabil un abonament cumpărat acum. Cu validity_months, lunile
     * curg de la cumpărare sau de la deschiderea rezervărilor, dacă e mai târziu,
     * dar nu trec de valid_until.
     */
    public function validUntilFor(?Carbon $at = null): Carbon
    {
        $cap = $this->valid_until->copy();
        if ((int) $this->validity_months < 1) {
            return $cap;
        }

        $tz = MarketplaceTz::DEFAULT_TIMEZONE;
        $start = ($at ?? Carbon::now())->copy()->setTimezone($tz)->startOfDay();
        if ($this->validity_starts_on) {
            // „Valabil de la” are întâietate: rezervările se pot deschide mai devreme
            $start = max($start, Carbon::parse($this->validity_starts_on->format('Y-m-d'), $tz)->startOfDay());
        } elseif ($this->reservations_open_at) {
            $start = max($start, Carbon::parse($this->reservations_open_at, $tz)->startOfDay());
        }
        $until = $start->addMonthsNoOverflow((int) $this->validity_months)->subDay();

        return Carbon::parse(min($until->format('Y-m-d'), $cap->format('Y-m-d')));
    }

    public function entriesTotal(): int
    {
        return (int) $this->entries_paid + (int) $this->entries_bonus;
    }

    /** Abonamentul poate fi folosit la acest eveniment (viitor, neanulat, în valabilitate)? */
    public function acceptsEvent(Event $event, ?Carbon $now = null, bool $ignoreValidityStart = false): bool
    {
        if ($event->is_cancelled) {
            return false;
        }

        $today = ($now ?? Carbon::now())->copy()->setTimezone(MarketplaceTz::DEFAULT_TIMEZONE)->format('Y-m-d');
        $moved = $event->is_postponed && $event->postponed_date;
        $start = $moved ? $event->postponed_date : ($event->event_date ?? $event->range_start_date);
        $end = $moved ? $event->postponed_date : ($event->range_end_date ?? $event->event_date ?? $event->range_start_date);

        if ($end && $end->format('Y-m-d') < $today) {
            return false;
        }
        if ($start && $this->valid_until && $start->format('Y-m-d') > $this->valid_until->format('Y-m-d')) {
            return false;
        }
        // spectacolele dinainte de „Valabil de la” nu intră
        if (!$ignoreValidityStart && $start && $this->validity_starts_on && $start->format('Y-m-d') < $this->validity_starts_on->format('Y-m-d')) {
            return false;
        }

        if ($this->excludesTitle($event)) {
            return false;
        }

        if ($this->eligibility === 'selected') {
            return $this->events->contains('id', $event->id);
        }
        // toate ale organizatorilor, mai puțin cele din listă
        if ($this->eligibility === 'except' && $this->events->contains('id', $event->id)) {
            return false;
        }

        return in_array((int) $event->marketplace_organizer_id, $this->organizerIds(), true);
    }

    /** Titlul conține una dintre seriile excluse (fără diacritice, litere mari sau mici). */
    public function excludesTitle(Event $event): bool
    {
        $words = array_values(array_filter(array_map(
            fn ($w) => self::fold((string) $w),
            (array) ($this->excluded_titles ?? [])
        )));
        if (!$words) {
            return false;
        }

        $raw = $event->getAttributes()['title'] ?? null;
        $titles = is_string($raw) && str_starts_with(ltrim($raw), '{')
            ? array_values((array) json_decode($raw, true))
            : [(string) $raw];
        foreach ($titles as $title) {
            $title = self::fold(is_string($title) ? $title : '');
            foreach ($words as $w) {
                if ($title !== '' && str_contains($title, $w)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function fold(string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower(\Illuminate\Support\Str::ascii($s))));
    }

    /** Se poate cumpăra acum? Statusul nu contează aici: "hidden" se vinde prin link direct. */
    public function isOnSale(?Carbon $now = null): bool
    {
        $now = $now ?? Carbon::now();
        $local = $now->copy()->setTimezone(MarketplaceTz::DEFAULT_TIMEZONE)->format('Y-m-d H:i:s');

        if ($this->sales_start_at && $local < $this->sales_start_at) {
            return false;
        }
        if ($this->sales_end_at && $local > $this->sales_end_at) {
            return false;
        }

        return $this->valid_until && substr($local, 0, 10) <= $this->valid_until->format('Y-m-d');
    }
}
