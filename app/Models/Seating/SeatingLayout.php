<?php

namespace App\Models\Seating;

use App\Models\MarketplaceAdmin;
use App\Models\MarketplaceClient;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SeatingLayout extends Model
{
    protected $fillable = [
        'tenant_id',
        'marketplace_client_id',
        'is_partner',
        'partner_notes',
        'venue_id',
        'name',
        'status',
        'canvas_w',
        'canvas_h',
        'background_image_path',
        'background_image_url',
        'background_scale',
        'background_x',
        'background_y',
        'background_opacity',
        'background_color',
        'version',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'canvas_w' => 'integer',
        'canvas_h' => 'integer',
        'background_scale' => 'float',
        'background_x' => 'integer',
        'background_y' => 'integer',
        'background_opacity' => 'float',
        'version' => 'integer',
        'is_partner' => 'boolean',
    ];

    protected $attributes = [
        'status' => 'draft',
        'canvas_w' => 1920,
        'canvas_h' => 1080,
        'version' => 1,
    ];

    protected $appends = ['canvas_width', 'canvas_height'];

    /**
     * Boot the model
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        // Auto-set tenant_id and created_by on create
        static::creating(function ($layout) {
            // Only set tenant_id if not provided AND user has a tenant_id AND no marketplace_client_id
            // (marketplace layouts don't need tenant_id)
            if (!$layout->tenant_id && !$layout->marketplace_client_id && auth()->check() && isset(auth()->user()->tenant_id)) {
                $layout->tenant_id = auth()->user()->tenant_id;
            }
            // Only set created_by if the authenticated user is a User model (not MarketplaceAdmin)
            if (!$layout->created_by && auth()->check() && auth()->user() instanceof User) {
                $layout->created_by = auth()->id();
            }
            $mpAdmin = static::currentMarketplaceAdmin();
            if ($mpAdmin && static::hasMarketplaceAuthorColumns() && !$layout->created_by_marketplace_admin_id) {
                $layout->created_by_marketplace_admin_id = $mpAdmin->id;
            }
        });

        // Auto-set updated_by on update
        static::updating(function ($layout) {
            // Only set updated_by if the authenticated user is a User model (not MarketplaceAdmin)
            // doar ultimul autor ramane completat, ca Metadate sa arate cine a editat ultimul
            if (auth()->check() && auth()->user() instanceof User) {
                $layout->updated_by = auth()->id();
                if (static::hasMarketplaceAuthorColumns()) {
                    $layout->updated_by_marketplace_admin_id = null;
                }
            } elseif (($mpAdmin = static::currentMarketplaceAdmin()) && static::hasMarketplaceAuthorColumns()) {
                $layout->updated_by_marketplace_admin_id = $mpAdmin->id;
                $layout->updated_by = null;
            }
        });
    }

    protected static ?bool $marketplaceAuthorColumns = null;

    // codul poate ajunge pe server inaintea migrarii
    protected static function hasMarketplaceAuthorColumns(): bool
    {
        return static::$marketplaceAuthorColumns ??= \Illuminate\Support\Facades\Schema::hasColumn('seating_layouts', 'created_by_marketplace_admin_id');
    }

    protected static function currentMarketplaceAdmin(): ?MarketplaceAdmin
    {
        $user = auth()->user();
        if ($user instanceof MarketplaceAdmin) {
            return $user;
        }
        if ($user) {
            return null;
        }
        $mp = auth('marketplace_admin')->user();

        return $mp instanceof MarketplaceAdmin ? $mp : null;
    }

    /**
     * Relationships
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function marketplaceClient(): BelongsTo
    {
        return $this->belongsTo(MarketplaceClient::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(SeatingSection::class, 'layout_id');
    }

    public function eventSnapshots(): HasMany
    {
        return $this->hasMany(EventSeatingLayout::class, 'layout_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function marketplaceCreator(): BelongsTo
    {
        return $this->belongsTo(MarketplaceAdmin::class, 'created_by_marketplace_admin_id');
    }

    public function marketplaceUpdater(): BelongsTo
    {
        return $this->belongsTo(MarketplaceAdmin::class, 'updated_by_marketplace_admin_id');
    }

    public function creatorName(): ?string
    {
        return $this->creator?->name ?? $this->marketplaceCreator?->name;
    }

    public function updaterName(): ?string
    {
        return $this->updater?->name ?? $this->marketplaceUpdater?->name ?? $this->creatorName();
    }

    /**
     * Scopes
     */
    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    /**
     * Check if layout is published
     */
    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    /**
     * Publish the layout
     */
    public function publish(): bool
    {
        $this->status = 'published';
        return $this->save();
    }

    /**
     * Accessor and Mutator for canvas_width (maps to canvas_w)
     */
    public function getCanvasWidthAttribute(): int
    {
        return $this->canvas_w;
    }

    public function setCanvasWidthAttribute($value): void
    {
        $this->attributes['canvas_w'] = $value;
    }

    /**
     * Accessor and Mutator for canvas_height (maps to canvas_h)
     */
    public function getCanvasHeightAttribute(): int
    {
        return $this->canvas_h;
    }

    public function setCanvasHeightAttribute($value): void
    {
        $this->attributes['canvas_h'] = $value;
    }

    /**
     * Copie exacta a hartii (fundal, sectiuni, randuri, locuri), ca draft nou.
     * Pivoturile cu tipuri de bilete nu se copiaza: tin de evenimente, nu de harta.
     */
    public function cloneLayout(string $newName, array $overrides = []): self
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($newName, $overrides) {
            // recitit din DB: modelul venit din tabel are atribute calculate (ex. sections_count)
            $source = static::withoutGlobalScopes()->findOrFail($this->getKey());
            $clone = $source->replicate();
            $clone->fill($overrides);
            $clone->name = $newName;
            $clone->status = 'draft';
            $clone->version = 1;
            $clone->created_by = null;
            $clone->updated_by = null;
            unset($clone->created_by_marketplace_admin_id, $clone->updated_by_marketplace_admin_id);
            $clone->save();

            $now = now();
            $sections = $source->sections()->with('rows.seats')->orderBy('id')->get();

            foreach ($sections as $section) {
                $sectionClone = $section->replicate();
                $sectionClone->layout_id = $clone->id;
                $sectionClone->save();

                $usedUids = [];
                foreach ($section->rows as $row) {
                    $rowClone = $row->replicate();
                    $rowClone->section_id = $sectionClone->id;
                    $rowClone->save();

                    $batch = [];
                    foreach ($row->seats as $seat) {
                        $attrs = $seat->replicate()->getAttributes();
                        unset($attrs['id']);

                        // acelasi format ca in designer; cosul accepta max 32 caractere
                        $uid = $sectionClone->generateSeatUid((string) $rowClone->label, (string) $seat->label);
                        $base = $uid;
                        $n = 2;
                        while (isset($usedUids[$uid])) {
                            $uid = $base . '-' . $n++;
                        }
                        $usedUids[$uid] = true;

                        $attrs['row_id'] = $rowClone->id;
                        $attrs['seat_uid'] = $uid;
                        $attrs['created_at'] = $now;
                        $attrs['updated_at'] = $now;
                        $batch[] = $attrs;
                    }

                    foreach (array_chunk($batch, 500) as $chunk) {
                        SeatingSeat::insert($chunk);
                    }
                }
            }

            return $clone;
        });
    }
}
