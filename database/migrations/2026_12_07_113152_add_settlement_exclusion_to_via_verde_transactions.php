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
        Schema::table('via_verde_transactions', function (Blueprint $table) {
            $table->timestamp('settlement_excluded_at')->nullable()->after('assignment_status');
            $table->foreignId('settlement_excluded_driver_id')
                ->nullable()
                ->after('settlement_excluded_at')
                ->constrained('drivers')
                ->nullOnDelete();
            $table->string('settlement_exclusion_reason')->nullable()->after('settlement_excluded_driver_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('via_verde_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('settlement_excluded_driver_id');
            $table->dropColumn([
                'settlement_excluded_at',
                'settlement_exclusion_reason',
            ]);
        });
    }
};
