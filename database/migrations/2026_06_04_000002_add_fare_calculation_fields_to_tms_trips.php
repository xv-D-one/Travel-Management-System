<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tms_trips', function (Blueprint $table) {
            $table->decimal('total_approved_miles', 8, 2)->default(0.00)
                  ->after('driver_distance_km')
                  ->comment('Operator-approved mileage/distance in miles');
            
            $table->decimal('mileage_rate', 8, 4)->default(0.4500)
                  ->after('total_approved_miles')
                  ->comment('Approved mileage rate in £ per mile (HMRC standard is 0.45)');
            
            $table->integer('waiting_minutes')->default(0)
                  ->after('mileage_rate')
                  ->comment('Driver waiting time in minutes');
            
            $table->json('add_ons')->nullable()
                  ->after('waiting_minutes')
                  ->comment('Array of {type, amount, applied_to} items');
            
            $table->decimal('mileage_correction', 8, 2)->default(0.00)
                  ->after('add_ons')
                  ->comment('Adjustment for mileage errors');
            
            $table->decimal('fuel_surcharge', 8, 2)->default(0.00)
                  ->after('mileage_correction')
                  ->comment('Fuel adjustment surcharge');

            $table->decimal('driver_pay', 10, 2)->default(0.00)
                  ->after('fuel_surcharge')
                  ->comment('Total computed pay for driver');

            $table->decimal('cost_pool', 10, 2)->default(0.00)
                  ->after('driver_pay')
                  ->comment('Total computed cost pool');

            $table->decimal('per_passenger_share', 10, 2)->default(0.00)
                  ->after('cost_pool')
                  ->comment('Cost share per nurse passenger');
        });
    }

    public function down(): void
    {
        Schema::table('tms_trips', function (Blueprint $table) {
            $table->dropColumn([
                'total_approved_miles',
                'mileage_rate',
                'waiting_minutes',
                'add_ons',
                'mileage_correction',
                'fuel_surcharge',
                'driver_pay',
                'cost_pool',
                'per_passenger_share',
            ]);
        });
    }
};
