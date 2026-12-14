<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_references', function (Blueprint $table) {
            $table->id();
            $table->string('brand', 60);
            $table->string('model', 100);
            $table->string('storage', 30)->nullable();
            $table->decimal('display_cost', 10, 2)->default(0);
            $table->decimal('battery_cost', 10, 2)->default(0);
            $table->decimal('back_cover_cost', 10, 2)->default(0);
            $table->decimal('resale_price', 10, 2)->default(0);
            $table->decimal('parts_value', 10, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['brand', 'model', 'storage'], 'device_ref_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_references');
    }
};
