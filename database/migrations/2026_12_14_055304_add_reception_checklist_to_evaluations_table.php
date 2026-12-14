<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->json('reception_checklist')->nullable()->after('sold_price');
            $table->text('reception_notes')->nullable()->after('reception_checklist');
        });
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropColumn(['reception_checklist', 'reception_notes']);
        });
    }
};
