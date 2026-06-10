<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tms_bookings', function (Blueprint $table) {
            $table->string('nurse_trip_id', 30)->nullable()->unique()->after('booking_ref');
            $table->string('direction', 20)->default('inbound')->after('nurse_trip_id');
            
            $table->index('nurse_trip_id');
        });
    }

    public function down(): void
    {
        Schema::table('tms_bookings', function (Blueprint $table) {
            $table->dropColumn(['nurse_trip_id', 'direction']);
        });
    }
};
