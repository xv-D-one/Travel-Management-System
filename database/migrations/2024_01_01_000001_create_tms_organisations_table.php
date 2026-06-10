<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tms_organisations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('contact_email', 120)->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->enum('fuel_adjustment_type', ['percentage', 'flat'])->default('percentage');
            $table->decimal('fuel_adjustment_value', 8, 2)->default(0.00)
                  ->comment('Percentage (e.g. 8.00 = 8%) or flat GBP amount');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tms_organisations');
    }
};
