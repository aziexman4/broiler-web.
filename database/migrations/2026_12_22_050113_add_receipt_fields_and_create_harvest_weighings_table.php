<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('harvests', function (Blueprint $table) {
            $table->string('receipt_number')->nullable()->after('flock_id');
            $table->text('notes')->nullable()->after('buyer_name');
        });

        Schema::create('harvest_weighings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('harvest_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sack_number');
            $table->unsignedInteger('chicken_count')->default(10);
            $table->decimal('weight_kg', 8, 2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('harvest_weighings');

        Schema::table('harvests', function (Blueprint $table) {
            $table->dropColumn(['receipt_number', 'notes']);
        });
    }
};
