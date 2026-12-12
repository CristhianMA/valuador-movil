<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->string('brand');
            $table->string('model');
            $table->string('storage')->nullable();
            $table->text('damage_description');
            $table->string('lock_status');
            $table->decimal('asking_price', 10, 2);
            $table->decimal('estimated_part_cost', 10, 2);
            $table->decimal('estimated_labor_risk', 10, 2);
            $table->decimal('estimated_resale_price', 10, 2);
            $table->decimal('estimated_parts_value', 10, 2);
            $table->decimal('max_recommended_offer', 10, 2);
            $table->decimal('projected_net_profit', 10, 2);
            $table->decimal('projected_margin_pct', 5, 2);
            $table->string('verdict');
            $table->string('risk_level');
            $table->json('agent_analysis');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluations');
    }
};
