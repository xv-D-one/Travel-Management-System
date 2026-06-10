<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tms_drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('org_id')->constrained('tms_organisations')->cascadeOnDelete();
            $table->string('full_name', 120);
            $table->string('phone', 20)->nullable();
            $table->string('email', 100)->nullable();
            $table->string('branch', 60)->nullable();
            $table->string('licence_number', 40)->nullable();
            $table->string('car_make', 60)->nullable();
            $table->string('car_model', 60)->nullable();
            $table->string('car_reg', 20)->nullable();
            $table->text('base_address')->nullable();
            $table->decimal('base_lat', 10, 8)->nullable();
            $table->decimal('base_lng', 11, 8)->nullable();
            $table->tinyInteger('car_capacity')->unsigned()->default(4)
                  ->comment('Maximum passengers this vehicle can carry — determines pool size');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tms_drivers');
    }
};
