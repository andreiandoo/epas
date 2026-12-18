<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** O sumă din abonamente datorată organizatorului (consum la spectacol sau rest la expirare). */
class MarketplacePassSettlement extends Model
{
    public const CONSUMPTION = 'consumption';
    public const EXPIRY = 'expiry';

    protected $fillable = [
        'key', 'marketplace_client_id', 'marketplace_organizer_id', 'pass_id', 'pass_product_id', 'type',
        'event_id', 'redemption_id', 'entries', 'gross', 'commission', 'commission_mode', 'net', 'currency', 'settled_on',
    ];

    protected $casts = [
        'entries'    => 'integer',
        'gross'      => 'decimal:2',
        'commission' => 'decimal:2',
        'net'        => 'decimal:2',
        'settled_on' => 'date',
    ];

    public function pass(): BelongsTo
    {
        return $this->belongsTo(MarketplacePass::class, 'pass_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(MarketplacePassProduct::class, 'pass_product_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(MarketplaceOrganizer::class, 'marketplace_organizer_id');
    }
}
