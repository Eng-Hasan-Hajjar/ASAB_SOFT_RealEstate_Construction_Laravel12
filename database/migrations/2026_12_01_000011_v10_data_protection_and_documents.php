<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V10.0 — Data protection & professional documents.
 *
 *  - Soft deletes + deleted_by on the administrative records (properties,
 *    units, contacts). Financial records (invoices, payments, ledger entries,
 *    vouchers) are intentionally NOT soft-deletable: they are cancelled or
 *    archived, never removed.
 *  - old_values / new_values on activity_logs so the audit trail can show
 *    field-level before/after (secrets are filtered by the Audit service).
 *  - logo_path on companies for branded printed documents.
 *
 * Additive only — no existing column is changed or dropped, safe to run on a
 * database that holds real customer data. Never run migrate:fresh / db:wipe.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['properties', 'units', 'contacts'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (! Schema::hasColumn($table, 'deleted_at')) $t->softDeletes();
                if (! Schema::hasColumn($table, 'deleted_by')) {
                    $t->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
                }
            });
        }

        Schema::table('activity_logs', function (Blueprint $t) {
            if (! Schema::hasColumn('activity_logs', 'old_values')) $t->json('old_values')->nullable()->after('summary');
            if (! Schema::hasColumn('activity_logs', 'new_values')) $t->json('new_values')->nullable()->after('old_values');
        });

        Schema::table('companies', function (Blueprint $t) {
            if (! Schema::hasColumn('companies', 'logo_path')) $t->string('logo_path')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['properties', 'units', 'contacts'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (Schema::hasColumn($table, 'deleted_by')) $t->dropConstrainedForeignId('deleted_by');
                if (Schema::hasColumn($table, 'deleted_at')) $t->dropSoftDeletes();
            });
        }
        Schema::table('activity_logs', function (Blueprint $t) {
            foreach (['old_values', 'new_values'] as $col) {
                if (Schema::hasColumn('activity_logs', $col)) $t->dropColumn($col);
            }
        });
        Schema::table('companies', function (Blueprint $t) {
            if (Schema::hasColumn('companies', 'logo_path')) $t->dropColumn('logo_path');
        });
    }
};
