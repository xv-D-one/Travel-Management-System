<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tms_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 40)
                  ->comment("One of: 'trip','booking','cluster','fare','driver'");
            $table->unsignedBigInteger('entity_id');
            $table->string('action', 60)
                  ->comment("e.g. cluster_assign, booking_confirm, fare_recalc, cancel_reshare");
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->string('performed_by', 80)->default('system')
                  ->comment('User email, or system for automated actions');
            $table->ipAddress('ip_address')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['entity_type', 'entity_id']);
            $table->index('action');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tms_audit_logs');
    }
};
