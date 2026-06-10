<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tms_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_ref', 20)->unique();
            $table->foreignId('trip_id')->constrained('tms_trips')->cascadeOnDelete();
            $table->foreignId('org_id')->constrained('tms_organisations');
            $table->foreignId('nurse_id')->nullable()->constrained('tms_nurses')->nullOnDelete()
                  ->comment('The nurse being transported in this booking slot');

            // Nurse pickup/dropoff (may differ from trip zone — e.g. exact home address)
            $table->text('pickup_address');
            $table->decimal('pickup_lat', 10, 8)->nullable();
            $table->decimal('pickup_lng', 11, 8)->nullable();
            $table->text('dropoff_address');
            $table->decimal('dropoff_lat', 10, 8)->nullable();
            $table->decimal('dropoff_lng', 11, 8)->nullable();

            $table->decimal('distance_km', 8, 3)->default(0)
                  ->comment('Individual leg distance in km for this nurse');
            $table->smallInteger('waiting_minutes')->unsigned()->default(0);
            $table->decimal('fare_share', 10, 2)->default(0.00)
                  ->comment('Per-nurse fare share after equal split of total trip fare');
            $table->enum('status', ['pending', 'confirmed', 'cancelled', 'no_show'])->default('pending');
            $table->dateTime('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['trip_id', 'status']);
            $table->index('nurse_id');
            $table->index('booking_ref');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tms_bookings');
    }
};
