<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('part_price_caches', function (Blueprint $table) {
            $table->id();
            $table->string('cache_key')->unique();
            $table->string('brand');
            $table->string('model');
            $table->string('damage_signature');
            $table->decimal('estimated_part_cost', 10, 2);
            $table->decimal('estimated_labor_risk', 10, 2);
            $table->decimal('estimated_resale_clean', 10, 2);
            $table->decimal('estimated_parts_value', 10, 2);
            $table->json('salvageable_parts')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_price_caches');
    }
};
