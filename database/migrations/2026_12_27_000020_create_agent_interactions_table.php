<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('agent_interactions')) return;
        Schema::create('agent_interactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->index();
            $t->string('channel', 20)->index();
            $t->string('conversation_id', 40)->index();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('linked_status', 24)->index();
            $t->string('principal_role', 40)->nullable();
            $t->string('intent', 60)->index();
            $t->text('message');
            $t->text('response');
            $t->string('action_state', 24)->index();
            $t->string('action_status', 60)->nullable();
            $t->string('record_ref', 120)->nullable();
            $t->boolean('db_verified')->default(false);
            $t->unsignedInteger('duration_ms')->default(0);
            $t->string('trace_id', 40)->default('');
            $t->timestamps();
            $t->index(['company_id', 'created_at'], 'agent_inter_company_created_idx');
            $t->index(['company_id', 'action_state'], 'agent_inter_company_state_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_interactions');
    }
};
