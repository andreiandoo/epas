<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplacePassVariant extends Model
{
    protected $fillable = ['pass_product_id', 'category', 'price', 'sort_order'];

    protected $casts = ['price' => 'decimal:2'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(MarketplacePassProduct::class, 'pass_product_id');
    }
}
