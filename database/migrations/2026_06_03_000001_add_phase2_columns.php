<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add high_cost flag to tms_trips if it doesn't exist
        if (!Schema::hasColumn('tms_trips', 'high_cost')) {
            Schema::table('tms_trips', function (Blueprint $table) {
                $table->boolean('high_cost')->default(false)
                      ->after('driver_distance_km')
                      ->comment('True when total trip fare exceeds £70 threshold');
            });
        }

        // 2. Add role and phone to users table if they don't exist
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'role')) {
                $table->string('role', 20)->default('booking_agent')
                      ->after('email')
                      ->comment('admin | booking_agent');
            }
            if (!Schema::hasColumn('users', 'phone')) {
                $table->string('phone', 20)->nullable()->after('name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tms_trips', function (Blueprint $table) {
            if (Schema::hasColumn('tms_trips', 'high_cost')) {
                $table->dropColumn(['high_cost']);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $columnsToDrop = [];
            if (Schema::hasColumn('users', 'role')) {
                $columnsToDrop[] = 'role';
            }
            if (Schema::hasColumn('users', 'phone')) {
                $columnsToDrop[] = 'phone';
            }
            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};

