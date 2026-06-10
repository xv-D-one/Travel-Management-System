<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tms_nurses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('org_id')->constrained('tms_organisations')->cascadeOnDelete();
            $table->foreignId('cluster_id')->nullable()->constrained('tms_clusters')->nullOnDelete();
            $table->string('full_name', 120);
            $table->string('phone', 20)->nullable();
            $table->string('employee_id', 40)->nullable()->unique();
            $table->text('home_address');
            $table->decimal('home_lat', 10, 8)->nullable();
            $table->decimal('home_lng', 11, 8)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('home_branch')->nullable();
            $table->string('zone')->nullable();
            $table->string('band')->nullable();
            $table->string('tier')->nullable();
            $table->string('payment_mode')->nullable();
            $table->string('preferred_shift')->default('Night');
            $table->string('booking_team')->default('A - Team');
            $table->string('mode_of_transport')->default('Self Transport');
            $table->text('quick_notes')->nullable();
            $table->text('onboarding_steps')->nullable();
            $table->string('gender')->default('Male');
            $table->string('whatsapp_number')->nullable();
            $table->string('working_type')->default('Part Time');
            $table->integer('max_hours_week')->default(30);
            $table->boolean('is_permanent')->default(false);
            $table->string('ni_number')->nullable();
            $table->date('first_vaccine_dose')->nullable();
            $table->date('second_vaccine_dose')->nullable();
            $table->string('company_assigned')->default('Wonder Staff');
            $table->string('home_type')->nullable();
            $table->boolean('covid_pass')->default(false);
            $table->string('username')->nullable();
            $table->string('password_masked')->nullable();
            $table->timestamps();

            $table->index(['org_id', 'cluster_id']);
            $table->index(['home_lat', 'home_lng']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tms_nurses');
    }
};
