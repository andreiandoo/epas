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
        'reference_ticket_price' => 'decimal:2',
        'sort_order'            => 'integer',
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

    public function entriesTotal(): int
    {
        return (int) $this->entries_paid + (int) $this->entries_bonus;
    }

    /** Abonamentul poate fi folosit la acest eveniment (viitor, neanulat, în valabilitate)? */
    public function acceptsEvent(Event $event, ?Carbon $now = null): bool
    {
        if ($event->is_cancelled) {
            return false;
        }

        $today = ($now ?? Carbon::now())->copy()->setTimezone(MarketplaceTz::DEFAULT_TIMEZONE)->format('Y-m-d');
        $start = $event->event_date ?? $event->range_start_date;
        $end = $event->range_end_date ?? $event->event_date ?? $event->range_start_date;

        if ($end && $end->format('Y-m-d') < $today) {
            return false;
        }
        if ($start && $this->valid_until && $start->format('Y-m-d') > $this->valid_until->format('Y-m-d')) {
            return false;
        }

        if ($this->eligibility === 'selected') {
            return $this->events->contains('id', $event->id);
        }

        return in_array((int) $event->marketplace_organizer_id, $this->organizerIds(), true);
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
