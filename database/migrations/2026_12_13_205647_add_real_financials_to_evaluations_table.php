<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->decimal('actual_part_cost', 10, 2)->nullable()->after('paid_price');
            $table->decimal('sold_price', 10, 2)->nullable()->after('actual_part_cost');
        });
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropColumn(['actual_part_cost', 'sold_price']);
        });
    }
};
