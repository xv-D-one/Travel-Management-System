<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add trip timing + per-passenger km to tms_trips.
     * Add shift schedule, role, and CRM reference to tms_bookings.
     * Add role/grade to tms_nurses.
     */
    public function up(): void
    {
        // ── tms_trips ────────────────────────────────────────────────────────
        Schema::table('tms_trips', function (Blueprint $table) {
            if (!Schema::hasColumn('tms_trips', 'trip_start_time')) {
                $table->dateTime('trip_start_time')->nullable()
                      ->after('scheduled_at')
                      ->comment('Timestamp when driver departed from base');
            }
            if (!Schema::hasColumn('tms_trips', 'trip_end_time')) {
                $table->dateTime('trip_end_time')->nullable()
                      ->after('trip_start_time')
                      ->comment('Timestamp when driver returned to base');
            }
            if (!Schema::hasColumn('tms_trips', 'trip_duration_minutes')) {
                $table->unsignedSmallInteger('trip_duration_minutes')->nullable()
                      ->after('trip_end_time')
                      ->comment('Computed: trip_end_time - trip_start_time in minutes');
            }
            if (!Schema::hasColumn('tms_trips', 'total_km')) {
                $table->decimal('total_km', 8, 3)->nullable()
                      ->after('trip_duration_minutes')
                      ->comment('Full loop distance: base → pickups → hospitals → base');
            }
            if (!Schema::hasColumn('tms_trips', 'per_passenger_km')) {
                $table->json('per_passenger_km')->nullable()
                      ->after('total_km')
                      ->comment('Array of {staff_id, staff_name, pickup_point, drop_point, km}');
            }
        });

        // ── tms_bookings ─────────────────────────────────────────────────────
        Schema::table('tms_bookings', function (Blueprint $table) {
            if (!Schema::hasColumn('tms_bookings', 'crm_booking_id')) {
                $table->string('crm_booking_id', 40)->nullable()
                      ->after('booking_ref')
                      ->comment('CRM canonical booking ID, e.g. CRM12345');
            }
            if (!Schema::hasColumn('tms_bookings', 'role')) {
                $table->string('role', 60)->nullable()
                      ->after('crm_booking_id')
                      ->comment('Staff role/grade for this booking, e.g. RGN, HCA, Nurse');
            }
            if (!Schema::hasColumn('tms_bookings', 'shift_date')) {
                $table->date('shift_date')->nullable()
                      ->after('role')
                      ->comment('Date of the shift being served by this transport booking');
            }
            if (!Schema::hasColumn('tms_bookings', 'shift_start')) {
                $table->dateTime('shift_start')->nullable()
                      ->after('shift_date')
                      ->comment('Shift start datetime from CRM');
            }
            if (!Schema::hasColumn('tms_bookings', 'shift_end')) {
                $table->dateTime('shift_end')->nullable()
                      ->after('shift_start')
                      ->comment('Shift end datetime from CRM');
            }
        });

        // ── tms_nurses ───────────────────────────────────────────────────────
        Schema::table('tms_nurses', function (Blueprint $table) {
            if (!Schema::hasColumn('tms_nurses', 'role')) {
                $table->string('role', 60)->nullable()
                      ->after('full_name')
                      ->comment('Staff role/grade, e.g. RGN, HCA, Band 5 Nurse');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tms_trips', function (Blueprint $table) {
            $cols = ['trip_start_time', 'trip_end_time', 'trip_duration_minutes', 'total_km', 'per_passenger_km'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('tms_trips', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('tms_bookings', function (Blueprint $table) {
            $cols = ['crm_booking_id', 'role', 'shift_date', 'shift_start', 'shift_end'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('tms_bookings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('tms_nurses', function (Blueprint $table) {
            if (Schema::hasColumn('tms_nurses', 'role')) {
                $table->dropColumn('role');
            }
        });
    }
};
