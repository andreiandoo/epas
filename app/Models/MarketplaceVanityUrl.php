<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceVanityUrl extends Model
{
    protected $fillable = [
        'marketplace_client_id',
        'slug',
        'target_type',
        'target_id',
        'target_url',
        'is_active',
        'clicks_count',
        'last_accessed_at',
        'notes',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'clicks_count' => 'integer',
        'last_accessed_at' => 'datetime',
    ];

    public const TYPE_ARTIST = 'artist';
    public const TYPE_EVENT = 'event';
    public const TYPE_VENUE = 'venue';
    public const TYPE_ORGANIZER = 'organizer';
    public const TYPE_EXTERNAL_URL = 'external_url';

    public const TYPES = [
        self::TYPE_ARTIST => 'Artist',
        self::TYPE_EVENT => 'Eveniment',
        self::TYPE_VENUE => 'Locație',
        self::TYPE_ORGANIZER => 'Organizator',
        self::TYPE_EXTERNAL_URL => 'URL extern',
    ];

    /** Resolved targets for the current request, keyed "type:id" (null = not found). */
    protected static array $targetCache = [];

    /**
     * Type labels translated at display time.
     *
     * @return array<string,string>
     */
    public static function typeLabels(): array
    {
        return array_map(fn ($label) => __($label), self::TYPES);
    }

    /**
     * Load the targets of a batch of records with one query per type, so
     * listing them does not query once per row.
     */
    public static function preloadTargets(iterable $records): void
    {
        $idsByType = [];
        foreach ($records as $record) {
            if ($record->target_id && ! array_key_exists($record->target_type . ':' . $record->target_id, self::$targetCache)) {
                $idsByType[$record->target_type][$record->target_id] = $record->target_id;
            }
        }

        $models = [
            self::TYPE_ARTIST => Artist::class,
            self::TYPE_EVENT => Event::class,
            self::TYPE_VENUE => Venue::class,
            self::TYPE_ORGANIZER => MarketplaceOrganizer::class,
        ];

        foreach ($idsByType as $type => $ids) {
            if (! isset($models[$type])) {
                continue;
            }
            $found = $models[$type]::query()->whereIn('id', array_values($ids))->get()->keyBy('id');
            foreach ($ids as $id) {
                self::$targetCache[$type . ':' . $id] = $found->get($id);
            }
        }
    }

    public function marketplaceClient(): BelongsTo
    {
        return $this->belongsTo(MarketplaceClient::class);
    }

    /**
     * Resolve the target model based on target_type and target_id.
     */
    public function resolveTarget(): ?Model
    {
        if (!$this->target_id) return null;

        $cacheKey = $this->target_type . ':' . $this->target_id;
        if (array_key_exists($cacheKey, self::$targetCache)) {
            return self::$targetCache[$cacheKey];
        }

        return match ($this->target_type) {
            self::TYPE_ARTIST => Artist::find($this->target_id),
            self::TYPE_EVENT => Event::find($this->target_id),
            self::TYPE_VENUE => Venue::find($this->target_id),
            self::TYPE_ORGANIZER => MarketplaceOrganizer::find($this->target_id),
            default => null,
        };
    }

    /**
     * Build the canonical internal URL path for this vanity URL's target.
     */
    public function getTargetUrl(): ?string
    {
        if ($this->target_type === self::TYPE_EXTERNAL_URL) {
            return $this->target_url;
        }

        $target = $this->resolveTarget();
        if (!$target) return null;

        return match ($this->target_type) {
            self::TYPE_ARTIST => '/artist/' . $target->slug,
            self::TYPE_EVENT => '/bilete/' . $target->slug,
            self::TYPE_VENUE => '/locatie/' . $target->slug,
            self::TYPE_ORGANIZER => '/organizator/' . $target->slug,
            default => null,
        };
    }

    /**
     * Get a human-readable label for the target (for admin tables).
     */
    public function getTargetLabel(): ?string
    {
        if ($this->target_type === self::TYPE_EXTERNAL_URL) {
            return $this->target_url;
        }

        $target = $this->resolveTarget();
        if (!$target) return null;

        $resolveName = function ($model, string $field = 'name'): string {
            $raw = $model->getRawOriginal($field);
            $val = is_string($raw) ? (json_decode($raw, true) ?? $raw) : $raw;
            if (is_array($val)) return $val['ro'] ?? $val['en'] ?? reset($val) ?: '#' . $model->id;
            return $val ?: '#' . $model->id;
        };

        return match ($this->target_type) {
            self::TYPE_VENUE => $resolveName($target, 'name'),
            self::TYPE_EVENT => $resolveName($target, 'title'),
            self::TYPE_ARTIST, self::TYPE_ORGANIZER => $target->name ?? '#' . $target->id,
            default => null,
        };
    }

    public function recordHit(): void
    {
        $this->forceFill([
            'clicks_count' => $this->clicks_count + 1,
            'last_accessed_at' => now(),
        ])->saveQuietly();
    }
}
