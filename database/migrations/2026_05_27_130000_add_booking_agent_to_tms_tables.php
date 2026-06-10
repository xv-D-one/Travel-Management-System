<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tms_bookings', function (Blueprint $table) {
            $table->foreignId('booking_agent_id')->nullable()->after('org_id')->constrained('users')->nullOnDelete();
            $table->foreignId('org_id')->nullable()->change();
        });

        Schema::table('tms_trips', function (Blueprint $table) {
            $table->foreignId('booking_agent_id')->nullable()->after('org_id')->constrained('users')->nullOnDelete();
            $table->foreignId('org_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('tms_bookings', function (Blueprint $table) {
            $table->dropForeign(['booking_agent_id']);
            $table->dropColumn('booking_agent_id');
        });

        Schema::table('tms_trips', function (Blueprint $table) {
            $table->dropForeign(['booking_agent_id']);
            $table->dropColumn('booking_agent_id');
        });
    }
};
