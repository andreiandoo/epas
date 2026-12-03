<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecapShare extends Model
{
    protected $fillable = ['marketplace_client_id', 'marketplace_customer_id', 'year', 'token', 'model', 'options', 'payload', 'views'];

    protected $casts = [
        'options' => 'array',
        'payload' => 'array',
    ];
}
