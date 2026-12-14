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
        'purchase_status',
        'paid_price',
        'actual_part_cost',
        'sold_price',
        'reception_checklist',
        'reception_notes',
        'agent_analysis',
    ];

    protected $casts = [
        'agent_analysis' => 'array',
        'reception_checklist' => 'array',
        'paid_price' => 'decimal:2',
        'actual_part_cost' => 'decimal:2',
        'sold_price' => 'decimal:2',
    ];
}
