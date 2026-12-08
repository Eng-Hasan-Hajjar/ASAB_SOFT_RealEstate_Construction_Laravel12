<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V11 Phase 3 — support access with customer consent, plans & subscriptions, owner MFA.
 *
 * ADDITIVE ONLY: new tables and new nullable columns on users. No existing row is changed.
 * Guarded with hasTable/hasColumn. Never run migrate:fresh / db:wipe on real data.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- F77–F80, F89: consented, time-boxed, scoped support access --------------------
        if (! Schema::hasTable('support_access_grants')) {
            Schema::create('support_access_grants', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $t->string('reason', 500);
                $t->enum('scope', ['read_only', 'full'])->default('read_only');
                $t->unsignedSmallInteger('duration_minutes')->default(60);
                $t->string('status', 20)->default('pending'); // pending | approved | denied | revoked | expired | ended
                $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('decided_at')->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('started_at')->nullable();
                $t->timestamp('ended_at')->nullable();
                $t->string('decision_note', 500)->nullable();
                $t->timestamps();
                $t->index(['company_id', 'status']);
            });
        }

        // ---- F62, F64–F68, F90: plans & subscriptions -------------------------------------
        if (! Schema::hasTable('plans')) {
            Schema::create('plans', function (Blueprint $t) {
                $t->id();
                $t->string('code', 40)->unique();
                $t->string('name', 120);
                $t->json('modules');                       // optional module groups the plan includes
                $t->unsignedInteger('max_users')->nullable();
                $t->unsignedInteger('max_units')->nullable();
                $t->decimal('price', 12, 3)->default(0);
                $t->string('currency', 3)->default('SAR');
                $t->unsignedSmallInteger('period_months')->default(12);
                $t->boolean('is_active')->default(true);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('company_subscriptions')) {
            Schema::create('company_subscriptions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
                $t->foreignId('plan_id')->nullable()->constrained('plans')->nullOnDelete();
                $t->string('edition', 20)->default('saas');   // saas | installed
                $t->date('starts_on');
                $t->date('ends_on');
                $t->unsignedSmallInteger('grace_days')->default(14);
                $t->string('status', 20)->default('active');   // trial | active | suspended | cancelled
                $t->string('suspension_reason', 500)->nullable();
                $t->string('notes', 1000)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('subscription_events')) {
            Schema::create('subscription_events', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $t->string('action', 30);                     // created | renewed | extended | suspended | resumed | cancelled | plan_changed
                $t->date('from_ends_on')->nullable();
                $t->date('to_ends_on')->nullable();
                $t->string('note', 500)->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index(['company_id', 'id']);
            });
        }

        // ---- F84, F85: TOTP MFA for platform owners / high-privilege accounts --------------
        Schema::table('users', function (Blueprint $t) {
            if (! Schema::hasColumn('users', 'mfa_secret')) $t->text('mfa_secret')->nullable();          // encrypted cast
            if (! Schema::hasColumn('users', 'mfa_recovery_codes')) $t->text('mfa_recovery_codes')->nullable(); // encrypted, hashed codes
            if (! Schema::hasColumn('users', 'mfa_enabled_at')) $t->timestamp('mfa_enabled_at')->nullable();
            if (! Schema::hasColumn('users', 'last_login_at')) $t->timestamp('last_login_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            foreach (['mfa_secret', 'mfa_recovery_codes', 'mfa_enabled_at', 'last_login_at'] as $c) if (Schema::hasColumn('users', $c)) $t->dropColumn($c);
        });
        Schema::dropIfExists('subscription_events');
        Schema::dropIfExists('company_subscriptions');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('support_access_grants');
    }
};
