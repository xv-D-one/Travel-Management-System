<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tms_trips', function (Blueprint $table) {
            $table->id();
            $table->string('trip_id', 20)->unique()
                  ->comment('Human-readable ID: NSG_TRIP0001, NSG_TRIP0002 ...');
            $table->foreignId('org_id')->constrained('tms_organisations');
            $table->foreignId('cluster_id')->nullable()->constrained('tms_clusters')->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('tms_drivers')->nullOnDelete();
            $table->enum('direction', ['inbound', 'outbound'])
                  ->comment('inbound = nurse going TO facility; outbound = nurse going home');
            $table->enum('status', ['pending', 'active', 'completed', 'cancelled'])->default('pending');
            $table->text('pickup_zone_address')->nullable()
                  ->comment('The collection zone / starting point for this trip');
            $table->decimal('pickup_zone_lat', 10, 8)->nullable();
            $table->decimal('pickup_zone_lng', 11, 8)->nullable();
            $table->text('dropoff_zone_address')->nullable()
                  ->comment('The destination zone (e.g. hospital address)');
            $table->decimal('dropoff_zone_lat', 10, 8)->nullable();
            $table->decimal('dropoff_zone_lng', 11, 8)->nullable();
            $table->decimal('driver_distance_km', 8, 3)->default(0)
                  ->comment('Total km the driver travels for this trip');
            $table->dateTime('scheduled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('direction');
            $table->index('scheduled_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tms_trips');
    }
};
