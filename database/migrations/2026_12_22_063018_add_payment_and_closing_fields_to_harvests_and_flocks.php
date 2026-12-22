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
            $table->string('payment_status', 20)->default('paid')->after('revenue');
            $table->decimal('paid_amount', 15, 2)->default(0)->after('payment_status');
            $table->date('paid_at')->nullable()->after('paid_amount');
        });

        // Backfill existing harvest rows as paid in full so historical CashFlow remains consistent.
        DB::table('harvests')->update([
            'payment_status' => 'paid',
            'paid_amount' => DB::raw('CASE WHEN gross_revenue > 0 THEN gross_revenue ELSE revenue END'),
            'paid_at' => DB::raw('harvest_date'),
        ]);

        Schema::table('flocks', function (Blueprint $table) {
            $table->unsignedInteger('closing_discrepancy')->default(0)->after('closed_at');
            $table->text('closing_notes')->nullable()->after('closing_discrepancy');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('flocks', function (Blueprint $table) {
            $table->dropColumn(['closing_discrepancy', 'closing_notes']);
        });

        Schema::table('harvests', function (Blueprint $table) {
            $table->dropColumn(['payment_status', 'paid_amount', 'paid_at']);
        });
    }
};
