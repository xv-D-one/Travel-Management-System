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
        Schema::table('tms_bookings', function (Blueprint $table) {
            $table->dateTime('pickup_time')->nullable()->after('shift_end');
        });

        Schema::table('tms_trips', function (Blueprint $table) {
            $table->decimal('org_wallet_contribution', 10, 2)->default(0.00)->after('per_passenger_share');
        });

        Schema::table('tms_fare_allocations', function (Blueprint $table) {
            $table->decimal('org_wallet_contribution', 10, 2)->default(0.00)->after('per_nurse');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tms_bookings', function (Blueprint $table) {
            $table->dropColumn('pickup_time');
        });

        Schema::table('tms_trips', function (Blueprint $table) {
            $table->dropColumn('org_wallet_contribution');
        });

        Schema::table('tms_fare_allocations', function (Blueprint $table) {
            $table->dropColumn('org_wallet_contribution');
        });
    }
};
