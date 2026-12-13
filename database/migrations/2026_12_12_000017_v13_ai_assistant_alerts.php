<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V13-AI — additive only. Existing rows keep their values; new columns are nullable / defaulted.
 *  - assistant_messages.meta: structured evidence of each answer (sources, period, method) for the audit trail;
 *    + index (company_id, user_id, created_at) for the per-user history query.
 *  - operational_alerts: suggested_action, audience (who may see it: null = everyone allowed by role/grants,
 *    'admin' = company admins only), last_detected_at (refreshed on every run while the condition holds),
 *    occurrences (how many runs confirmed it). Severity now also uses 'high' (column already a string).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_messages', function (Blueprint $t) {
            if (!Schema::hasColumn('assistant_messages', 'meta')) $t->json('meta')->nullable();
        });
        if (!$this->hasIndex('assistant_messages', 'assistant_messages_user_history_index')) {
            Schema::table('assistant_messages', fn (Blueprint $t) => $t->index(['company_id', 'user_id', 'created_at'], 'assistant_messages_user_history_index'));
        }
        Schema::table('operational_alerts', function (Blueprint $t) {
            if (!Schema::hasColumn('operational_alerts', 'suggested_action')) $t->string('suggested_action', 500)->nullable();
            if (!Schema::hasColumn('operational_alerts', 'audience')) $t->string('audience', 20)->nullable();
            if (!Schema::hasColumn('operational_alerts', 'last_detected_at')) $t->timestamp('last_detected_at')->nullable();
            if (!Schema::hasColumn('operational_alerts', 'occurrences')) $t->unsignedInteger('occurrences')->default(1);
        });
    }

    private function hasIndex(string $table, string $name): bool
    {
        try {
            return collect(Schema::getIndexes($table))->contains(fn ($i) => ($i['name'] ?? null) === $name);
        } catch (\Throwable) {
            return false;
        }
    }

    public function down(): void
    {
        Schema::table('operational_alerts', function (Blueprint $t) {
            foreach (['suggested_action', 'audience', 'last_detected_at', 'occurrences'] as $c) if (Schema::hasColumn('operational_alerts', $c)) $t->dropColumn($c);
        });
        if ($this->hasIndex('assistant_messages', 'assistant_messages_user_history_index')) {
            Schema::table('assistant_messages', fn (Blueprint $t) => $t->dropIndex('assistant_messages_user_history_index'));
        }
        Schema::table('assistant_messages', function (Blueprint $t) {
            if (Schema::hasColumn('assistant_messages', 'meta')) $t->dropColumn('meta');
        });
    }
};
