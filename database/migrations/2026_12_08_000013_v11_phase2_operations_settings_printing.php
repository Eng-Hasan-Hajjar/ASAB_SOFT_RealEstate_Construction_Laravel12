<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V11 Phase 2 — leases/schedules, maintenance workflow, company settings & definitions,
 * pre-printed receipt templates, receipt voiding.
 *
 * ADDITIVE ONLY: new tables and new nullable / defaulted columns. No existing column is changed
 * or dropped and no existing row is rewritten. Every step is guarded with hasTable/hasColumn so a
 * re-run is harmless. Never run migrate:fresh / db:wipe on a database with real data.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- Company identity & settings (F31, F35–F37) -------------------------------------
        Schema::table('companies', function (Blueprint $t) {
            if (! Schema::hasColumn('companies', 'address')) $t->string('address', 255)->nullable();
            if (! Schema::hasColumn('companies', 'tax_number')) $t->string('tax_number', 60)->nullable();
            if (! Schema::hasColumn('companies', 'commercial_register')) $t->string('commercial_register', 60)->nullable();
            if (! Schema::hasColumn('companies', 'email')) $t->string('email', 160)->nullable();
            if (! Schema::hasColumn('companies', 'document_footer')) $t->string('document_footer', 500)->nullable();
            if (! Schema::hasColumn('companies', 'settings')) $t->json('settings')->nullable();
        });

        // ---- Payment methods (F32) ----------------------------------------------------------
        if (! Schema::hasTable('payment_methods')) {
            Schema::create('payment_methods', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('code', 40);
                $t->string('name', 100);
                $t->enum('account_type', ['cash', 'bank', 'any'])->default('any');
                $t->boolean('is_active')->default(true);
                $t->boolean('is_system')->default(false);
                $t->unsignedSmallInteger('sort')->default(100);
                $t->timestamps();
                $t->unique(['company_id', 'code']);
            });
        }

        // ---- Reference values for dropdowns (F34, F36) -------------------------------------
        if (! Schema::hasTable('reference_values')) {
            Schema::create('reference_values', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('list_key', 60);      // e.g. units.type
                $t->string('code', 60);
                $t->string('label', 120);
                $t->boolean('is_active')->default(true);
                $t->unsignedSmallInteger('sort')->default(100);
                $t->timestamps();
                $t->unique(['company_id', 'list_key', 'code']);
            });
        }

        // ---- Lease payment schedule (F18, F19, F24) ----------------------------------------
        Schema::table('leases', function (Blueprint $t) {
            if (! Schema::hasColumn('leases', 'contract_value')) $t->decimal('contract_value', 15, 3)->nullable();
            if (! Schema::hasColumn('leases', 'renewed_from_id')) $t->foreignId('renewed_from_id')->nullable()->constrained('leases')->nullOnDelete();
        });
        if (! Schema::hasTable('lease_installments')) {
            Schema::create('lease_installments', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('lease_id')->constrained()->restrictOnDelete();
                $t->unsignedSmallInteger('sequence');
                $t->date('due_on');
                $t->date('period_start')->nullable();
                $t->date('period_end')->nullable();
                $t->decimal('amount', 15, 3);
                $t->string('status', 20)->default('scheduled'); // scheduled | invoiced | cancelled
                $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
                $t->string('note', 255)->nullable();
                $t->timestamps();
                $t->unique(['lease_id', 'sequence']);
                $t->index(['company_id', 'status', 'due_on']);
            });
        }

        // ---- Short-stay check-in / check-out (F22) -----------------------------------------
        Schema::table('reservations', function (Blueprint $t) {
            if (! Schema::hasColumn('reservations', 'checked_in_at')) $t->timestamp('checked_in_at')->nullable();
            if (! Schema::hasColumn('reservations', 'checked_out_at')) $t->timestamp('checked_out_at')->nullable();
        });

        // ---- Maintenance workflow (F25–F29) ------------------------------------------------
        Schema::table('maintenance_tickets', function (Blueprint $t) {
            if (! Schema::hasColumn('maintenance_tickets', 'reference')) $t->string('reference', 40)->nullable();
            if (! Schema::hasColumn('maintenance_tickets', 'source')) $t->string('source', 20)->default('staff');
            if (! Schema::hasColumn('maintenance_tickets', 'is_billable')) $t->boolean('is_billable')->default(false);
            if (! Schema::hasColumn('maintenance_tickets', 'lease_id')) $t->foreignId('lease_id')->nullable()->constrained()->nullOnDelete();
        });
        if (! Schema::hasTable('maintenance_ticket_events')) {
            Schema::create('maintenance_ticket_events', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('maintenance_ticket_id')->constrained()->cascadeOnDelete();
                $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $t->string('event', 30);           // created | status | assigned | note
                $t->string('from_status', 25)->nullable();
                $t->string('to_status', 25)->nullable();
                $t->string('note', 1000)->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index(['maintenance_ticket_id', 'id']);
            });
        }

        // ---- Pre-printed receipt templates (F38–F42) ---------------------------------------
        if (! Schema::hasTable('print_templates')) {
            Schema::create('print_templates', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('document_type', 30)->default('receipt');
                $t->string('name', 100);
                $t->decimal('paper_width_mm', 6, 1)->default(210);
                $t->decimal('paper_height_mm', 6, 1)->default(148);
                $t->decimal('offset_x_mm', 5, 1)->default(0);
                $t->decimal('offset_y_mm', 5, 1)->default(0);
                $t->decimal('font_size_pt', 4, 1)->default(12);
                $t->json('fields');
                $t->boolean('is_default')->default(false);
                $t->timestamps();
                $t->index(['company_id', 'document_type']);
            });
        }

        // ---- Receipt voiding by reversal (F15) ---------------------------------------------
        Schema::table('quick_receipts', function (Blueprint $t) {
            if (! Schema::hasColumn('quick_receipts', 'voided_at')) $t->timestamp('voided_at')->nullable();
            if (! Schema::hasColumn('quick_receipts', 'voided_by')) $t->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            if (! Schema::hasColumn('quick_receipts', 'void_reason')) $t->string('void_reason', 500)->nullable();
        });
        Schema::table('payments', function (Blueprint $t) {
            if (! Schema::hasColumn('payments', 'reverses_payment_id')) $t->foreignId('reverses_payment_id')->nullable()->constrained('payments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Rollback removes only the structures added here. Reversal payments created by a void
        // stay as ordinary (negative) payments so balances remain correct; their link column is
        // dropped. Do NOT roll back on production once receipts were voided — restore code only.
        Schema::table('payments', function (Blueprint $t) {
            if (Schema::hasColumn('payments', 'reverses_payment_id')) $t->dropConstrainedForeignId('reverses_payment_id');
        });
        Schema::table('quick_receipts', function (Blueprint $t) {
            if (Schema::hasColumn('quick_receipts', 'voided_by')) $t->dropConstrainedForeignId('voided_by');
            foreach (['voided_at', 'void_reason'] as $c) if (Schema::hasColumn('quick_receipts', $c)) $t->dropColumn($c);
        });
        Schema::dropIfExists('print_templates');
        Schema::dropIfExists('maintenance_ticket_events');
        Schema::table('maintenance_tickets', function (Blueprint $t) {
            if (Schema::hasColumn('maintenance_tickets', 'lease_id')) $t->dropConstrainedForeignId('lease_id');
            foreach (['reference', 'source', 'is_billable'] as $c) if (Schema::hasColumn('maintenance_tickets', $c)) $t->dropColumn($c);
        });
        Schema::table('reservations', function (Blueprint $t) {
            foreach (['checked_in_at', 'checked_out_at'] as $c) if (Schema::hasColumn('reservations', $c)) $t->dropColumn($c);
        });
        Schema::dropIfExists('lease_installments');
        Schema::table('leases', function (Blueprint $t) {
            if (Schema::hasColumn('leases', 'renewed_from_id')) $t->dropConstrainedForeignId('renewed_from_id');
            if (Schema::hasColumn('leases', 'contract_value')) $t->dropColumn('contract_value');
        });
        Schema::dropIfExists('reference_values');
        Schema::dropIfExists('payment_methods');
        Schema::table('companies', function (Blueprint $t) {
            foreach (['address', 'tax_number', 'commercial_register', 'email', 'document_footer', 'settings'] as $c) {
                if (Schema::hasColumn('companies', $c)) $t->dropColumn($c);
            }
        });
    }
};
