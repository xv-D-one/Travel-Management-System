<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tms_shift_configurations', function (Blueprint $table) {
            $table->id();
            $table->string('shift_name', 40)->unique();
            $table->string('start_time', 10)->nullable();
            $table->string('end_time', 10)->nullable();
            $table->string('unit_break', 10)->nullable();
            $table->string('staff_break', 10)->nullable();
            $table->integer('units_hours')->default(0);
            $table->integer('staffs_hours')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tms_shift_configurations');
    }
};
