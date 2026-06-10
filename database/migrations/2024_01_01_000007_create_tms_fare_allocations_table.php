<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tms_fare_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained('tms_trips')->cascadeOnDelete();
            $table->decimal('driver_distance_km', 8, 3)->default(0)
                  ->comment('Total km the driver travels — basis for fare calculation');
            $table->decimal('mileage_rate_per_km', 8, 4)->default(0)
                  ->comment('£/km rate locked at time of calculation');
            $table->decimal('base_fare', 10, 2)->default(0)
                  ->comment('driver_distance_km × mileage_rate_per_km');
            $table->smallInteger('waiting_minutes')->unsigned()->default(0);
            $table->decimal('waiting_charge', 10, 2)->default(0)
                  ->comment('FLOOR(waiting_minutes / 15) × £2.50');
            $table->decimal('addons', 10, 2)->default(0);
            $table->enum('fuel_adjustment_type', ['percentage', 'flat'])->default('percentage');
            $table->decimal('fuel_adjustment_value', 8, 2)->default(0);
            $table->decimal('fuel_adjustment_amt', 10, 2)->default(0)
                  ->comment('Computed £ amount of fuel adjustment');
            $table->decimal('total_fare', 10, 2)->default(0);
            $table->tinyInteger('nurse_count')->unsigned()->default(1)
                  ->comment('Number of nurses on this trip (determines share)');
            $table->decimal('per_nurse', 10, 2)->default(0)
                  ->comment('Per-nurse fare share = total_fare / nurse_count');
            $table->dateTime('calculated_at');
            $table->timestamps();

            $table->index('trip_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tms_fare_allocations');
    }
};
