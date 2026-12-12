<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Evaluation extends Model
{
    protected $fillable = [
        'brand',
        'model',
        'storage',
        'damage_description',
        'lock_status',
        'asking_price',
        'estimated_part_cost',
        'estimated_labor_risk',
        'estimated_resale_price',
        'estimated_parts_value',
        'max_recommended_offer',
        'projected_net_profit',
        'projected_margin_pct',
        'verdict',
        'risk_level',
        'agent_analysis',
    ];

    protected $casts = [
        'agent_analysis' => 'array',
    ];
}
