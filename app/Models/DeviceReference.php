<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceReference extends Model
{
    protected $fillable = [
        'brand',
        'model',
        'storage',
        'display_cost',
        'battery_cost',
        'back_cover_cost',
        'resale_price',
        'parts_value',
        'notes',
    ];

    protected $casts = [
        'display_cost' => 'decimal:2',
        'battery_cost' => 'decimal:2',
        'back_cover_cost' => 'decimal:2',
        'resale_price' => 'decimal:2',
        'parts_value' => 'decimal:2',
    ];
}
