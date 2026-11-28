<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MarketplacePass extends Model
{
    protected $fillable = [
        'marketplace_client_id', 'marketplace_organizer_id', 'pass_product_id', 'pass_variant_id',
        'marketplace_customer_id', 'order_id', 'code', 'name', 'category', 'entries_total', 'entries_used',
        'max_entries_per_event', 'amount_paid', 'amount_remaining', 'commission_amount', 'currency',
        'valid_until', 'status', 'activated_at', 'meta',
    ];

    protected $casts = [
        'entries_total'     => 'integer',
        'entries_used'      => 'integer',
        'amount_paid'       => 'decimal:2',
        'amount_remaining'  => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'valid_until'       => 'date',
        'activated_at'      => 'datetime',
        'meta'              => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $pass) {
            if (empty($pass->code)) {
                do {
                    $code = 'AB-' . strtoupper(Str::random(10));
                } while (static::where('code', $code)->exists());
                $pass->code = $code;
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(MarketplacePassProduct::class, 'pass_product_id');
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(MarketplaceOrganizer::class, 'marketplace_organizer_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(MarketplaceCustomer::class, 'marketplace_customer_id');
    }

    public function entriesRemaining(): int
    {
        return max(0, $this->entries_total - $this->entries_used);
    }
}
