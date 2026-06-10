<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tms_clusters', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('route_zone', 40)->nullable()
                  ->comment('Geographic zone label e.g. North, Central, Airport');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            // NOTE: pool size is NOT stored here; it is derived from
            // the assigned driver's tms_drivers.car_capacity at runtime.
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tms_clusters');
    }
};
