<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive V12 notification storage. No existing rows or financial tables are changed. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('operational_alerts')) {
            Schema::create('operational_alerts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->string('alert_key', 190);
                $table->string('type', 60);
                $table->string('severity', 20)->default('info');
                $table->string('title');
                $table->string('reason', 1000);
                $table->string('route_name', 120);
                $table->json('route_params')->nullable();
                $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
                $table->boolean('financial')->default(false);
                $table->string('status', 20)->default('active');
                $table->timestamp('detected_at');
                $table->timestamp('resolved_at')->nullable();
                $table->json('payload')->nullable();
                $table->timestamps();
                $table->unique(['company_id', 'alert_key'], 'operational_alert_key_unique');
                $table->index(['company_id', 'status', 'type'], 'operational_alert_list_index');
                $table->index(['company_id', 'property_id'], 'operational_alert_property_index');
            });
        }
        if (!Schema::hasTable('operational_alert_states')) {
            Schema::create('operational_alert_states', function (Blueprint $table) {
                $table->id();
                $table->foreignId('operational_alert_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamp('read_at')->nullable();
                $table->timestamp('archived_at')->nullable();
                $table->timestamps();
                $table->unique(['operational_alert_id', 'user_id'], 'operational_alert_user_unique');
                $table->index(['user_id', 'read_at'], 'operational_alert_read_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_alert_states');
        Schema::dropIfExists('operational_alerts');
    }
};
