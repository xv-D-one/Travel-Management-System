<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tms_bookings', function (Blueprint $table) {
            $table->foreignId('hospital_id')->nullable()->constrained('tms_hospitals')->nullOnDelete();
        });

        Schema::table('tms_nurses', function (Blueprint $table) {
            $table->foreignId('hospital_id')->nullable()->constrained('tms_hospitals')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tms_nurses', function (Blueprint $table) {
            $table->dropForeign(['hospital_id']);
            $table->dropColumn('hospital_id');
        });

        Schema::table('tms_bookings', function (Blueprint $table) {
            $table->dropForeign(['hospital_id']);
            $table->dropColumn('hospital_id');
        });
    }
};
