<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('harvests', function (Blueprint $table) {
            $table->string('vehicle_number', 50)->nullable()->after('buyer_name');
            $table->decimal('gross_weight_kg', 10, 2)->default(0)->after('total_weight_kg');
            $table->decimal('tare_weight_kg', 8, 2)->default(0)->after('gross_weight_kg');
        });

        // Backfill gross_weight_kg for existing records where tare was not tracked separately.
        DB::table('harvests')->update([
            'gross_weight_kg' => DB::raw('total_weight_kg'),
            'tare_weight_kg' => 0,
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('harvests', function (Blueprint $table) {
            $table->dropColumn(['vehicle_number', 'gross_weight_kg', 'tare_weight_kg']);
        });
    }
};
