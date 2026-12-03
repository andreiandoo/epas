<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecapSnapshot extends Model
{
    protected $fillable = ['marketplace_client_id', 'marketplace_customer_id', 'year', 'token', 'payload', 'events', 'emailed_at', 'opened_at', 'open_count', 'unsubscribed_at'];

    protected $casts = [
        'payload' => 'array',
        'emailed_at' => 'datetime',
        'opened_at' => 'datetime',
        'unsubscribed_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(MarketplaceCustomer::class, 'marketplace_customer_id');
    }

    public function marketplaceClient()
    {
        return $this->belongsTo(MarketplaceClient::class);
    }
}
