<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplacePassRedemption extends Model
{
    protected $fillable = ['pass_id', 'event_id', 'order_id', 'quantity', 'value', 'cancelled_at'];

    protected $casts = [
        'quantity'     => 'integer',
        'value'        => 'decimal:2',
        'cancelled_at' => 'datetime',
    ];

    public function pass(): BelongsTo
    {
        return $this->belongsTo(MarketplacePass::class, 'pass_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
