<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartPriceCache extends Model
{
    protected $fillable = [
        'cache_key',
        'brand',
        'model',
        'damage_signature',
        'estimated_part_cost',
        'estimated_labor_risk',
        'estimated_resale_clean',
        'estimated_parts_value',
        'salvageable_parts',
        'expires_at',
    ];

    protected $casts = [
        'salvageable_parts' => 'array',
        'expires_at' => 'datetime',
    ];
}
