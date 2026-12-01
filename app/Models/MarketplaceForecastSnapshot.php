<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The month forecast as it stood at the end of one day (one row per
 * marketplace, day and model version).
 */
class MarketplaceForecastSnapshot extends Model
{
    protected $fillable = [
        'marketplace_client_id', 'month', 'as_of_date', 'as_of_day', 'model',
        'predicted_sales', 'predicted_tickets', 'mtd_sales', 'mtd_tickets',
        'sales_series', 'tickets_series', 'backfilled',
    ];

    protected $casts = [
        'as_of_date' => 'date',
        'predicted_sales' => 'float',
        'mtd_sales' => 'float',
        'sales_series' => 'array',
        'tickets_series' => 'array',
        'backfilled' => 'boolean',
    ];
}
