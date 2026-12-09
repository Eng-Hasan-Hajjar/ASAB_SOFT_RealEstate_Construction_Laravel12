<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V13 (post-meeting 2026-12-09) — property-management operations.
 *
 *  - vouchers: direct receipt vouchers (commission, security deposit, owner collection, fees…) and
 *    disbursement vouchers (maintenance, electricity, water, salaries…, deposit refund). Each posted
 *    voucher owns exactly ONE ledger entry (ledger_entries.voucher_id) and is voided by a reversing
 *    entry, never deleted. Rent is still collected through quick_receipts + InvoicePaymentPoster.
 *  - brokerage_commissions, security_deposits (+ deposit_deductions): balances are derived from
 *    posted vouchers, never typed in, so they cannot drift from the ledger.
 *  - workers / worker_assignments / worker_tasks: staff that may have no login (guards, technicians).
 *  - maintenance ticket enrichment + ticket attachments.
 *  - contract clause templates (versioned) + per-lease frozen clause snapshots + Ejar references.
 *
 * ADDITIVE ONLY: new tables and new nullable/defaulted columns; no column is changed or dropped and
 * no existing row is rewritten. Every step is guarded so a re-run is harmless.
 * Never run migrate:fresh / db:wipe / db:seed on production.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- Workers (may exist without a User login) ----------------------------------------
        if (! Schema::hasTable('workers')) {
            Schema::create('workers', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('name', 160);
                $t->string('job_role', 40)->default('guard');
                $t->string('phone', 40)->nullable();
                $t->string('whatsapp', 20)->nullable();         // E.164, e.g. +966551234567 — stored only, never auto-messaged
                $t->string('status', 20)->default('active');     // active | inactive
                $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $t->string('work_address', 255)->nullable();
                $t->date('started_on')->nullable();
                $t->text('notes')->nullable();
                $t->timestamps();
                $t->index(['company_id', 'job_role', 'status']);
                $t->unique(['company_id', 'user_id'], 'workers_company_user_unique');
            });
        }
        if (! Schema::hasTable('worker_assignments')) {
            Schema::create('worker_assignments', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('worker_id')->constrained()->restrictOnDelete();
                $t->foreignId('property_id')->constrained()->restrictOnDelete();
                $t->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
                $t->string('role', 40)->default('primary_guard');
                $t->date('starts_on');
                $t->date('ends_on')->nullable();                 // history is kept: ending never deletes
                $t->string('notes', 500)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->index(['company_id', 'property_id', 'ends_on']);
                $t->index(['worker_id', 'ends_on']);
            });
        }

        // ---- Maintenance ticket enrichment ---------------------------------------------------
        Schema::table('maintenance_tickets', function (Blueprint $t) {
            if (! Schema::hasColumn('maintenance_tickets', 'reporter_source')) $t->string('reporter_source', 30)->nullable();
            if (! Schema::hasColumn('maintenance_tickets', 'reporter_name')) $t->string('reporter_name', 160)->nullable();
            if (! Schema::hasColumn('maintenance_tickets', 'reporter_phone')) $t->string('reporter_phone', 40)->nullable();
            if (! Schema::hasColumn('maintenance_tickets', 'category')) $t->string('category', 40)->nullable();
            if (! Schema::hasColumn('maintenance_tickets', 'worker_id')) $t->foreignId('worker_id')->nullable()->constrained('workers')->nullOnDelete();
            if (! Schema::hasColumn('maintenance_tickets', 'responsible_worker_id')) $t->foreignId('responsible_worker_id')->nullable()->constrained('workers')->nullOnDelete();
            if (! Schema::hasColumn('maintenance_tickets', 'scheduled_on')) $t->date('scheduled_on')->nullable();
            if (! Schema::hasColumn('maintenance_tickets', 'estimated_cost')) $t->decimal('estimated_cost', 15, 3)->nullable();
            if (! Schema::hasColumn('maintenance_tickets', 'cost_bearer')) $t->string('cost_bearer', 20)->nullable();         // company | owner | tenant (documented only)
            if (! Schema::hasColumn('maintenance_tickets', 'cost_bearer_reference')) $t->string('cost_bearer_reference', 255)->nullable();
        });
        if (! Schema::hasTable('maintenance_ticket_attachments')) {
            Schema::create('maintenance_ticket_attachments', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('maintenance_ticket_id')->constrained()->cascadeOnDelete();
                $t->string('path', 255);
                $t->string('original_name', 190);
                $t->string('mime', 100);
                $t->unsignedInteger('size');
                $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('worker_tasks')) {
            Schema::create('worker_tasks', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('worker_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('property_id')->constrained()->restrictOnDelete();
                $t->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('maintenance_ticket_id')->nullable()->constrained()->nullOnDelete();
                $t->string('title', 190);
                $t->text('description')->nullable();
                $t->string('task_type', 30)->default('general');  // general | cleaning | inspection | security | maintenance
                $t->string('priority', 20)->default('medium');
                $t->date('due_on')->nullable();
                $t->string('status', 20)->default('pending');     // pending | in_progress | done | cancelled
                $t->text('progress_note')->nullable();
                $t->timestamp('completed_at')->nullable();
                $t->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->index(['company_id', 'status', 'due_on']);
                $t->index(['worker_id', 'status']);
            });
        }

        // ---- Property / lease party roles & Ejar references ---------------------------------
        Schema::table('properties', function (Blueprint $t) {
            if (! Schema::hasColumn('properties', 'company_capacity')) $t->string('company_capacity', 20)->nullable();   // owner | manager | broker
            if (! Schema::hasColumn('properties', 'owner_contact_id')) $t->foreignId('owner_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
        });
        Schema::table('leases', function (Blueprint $t) {
            if (! Schema::hasColumn('leases', 'company_capacity')) $t->string('company_capacity', 20)->nullable();
            if (! Schema::hasColumn('leases', 'owner_contact_id')) $t->foreignId('owner_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            if (! Schema::hasColumn('leases', 'ejar_contract_number')) $t->string('ejar_contract_number', 60)->nullable();
            if (! Schema::hasColumn('leases', 'ejar_registered_on')) $t->date('ejar_registered_on')->nullable();
            if (! Schema::hasColumn('leases', 'ejar_status')) $t->string('ejar_status', 30)->nullable();             // not_registered | registered | expired | cancelled (user-entered)
            if (! Schema::hasColumn('leases', 'ejar_document_path')) $t->string('ejar_document_path', 255)->nullable();
            if (! Schema::hasColumn('leases', 'ejar_note')) $t->string('ejar_note', 500)->nullable();
        });

        // ---- Brokerage commission (السعي) -----------------------------------------------------
        if (! Schema::hasTable('brokerage_commissions')) {
            Schema::create('brokerage_commissions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('number', 40);
                $t->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
                $t->string('payer_name', 160);
                $t->string('payer_phone', 40)->nullable();
                $t->string('payer_role', 20)->default('tenant');  // tenant | owner | buyer | other
                $t->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('lease_id')->nullable()->constrained()->nullOnDelete();
                $t->string('basis', 20)->default('fixed');        // fixed | percent
                $t->decimal('percent', 7, 3)->nullable();
                $t->decimal('base_amount', 15, 3)->nullable();
                $t->decimal('amount', 15, 3);
                $t->date('due_on')->nullable();
                $t->string('agreement_reference', 190)->nullable();
                $t->string('status', 20)->default('due');         // due | partial | paid | cancelled — derived from posted vouchers
                $t->text('notes')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('cancelled_at')->nullable();
                $t->string('cancel_reason', 500)->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'number']);
                $t->index(['company_id', 'status', 'due_on']);
            });
        }

        // ---- Refundable security deposit (التأمين / الضمان) ------------------------------------
        if (! Schema::hasTable('security_deposits')) {
            Schema::create('security_deposits', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('number', 40);
                $t->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
                $t->string('payer_name', 160);
                $t->string('payer_phone', 40)->nullable();
                $t->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('lease_id')->nullable()->constrained()->nullOnDelete();
                $t->decimal('amount', 15, 3);                     // agreed amount
                $t->string('holder', 20)->default('company');     // company | owner | external — who keeps the money
                $t->string('holder_name', 160)->nullable();
                $t->string('external_reference', 190)->nullable();
                $t->date('refundable_on')->nullable();
                $t->string('status', 30)->default('pending');     // pending | held | external | partially_refunded | refunded | settled | cancelled
                $t->text('notes')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->unique(['company_id', 'number']);
                $t->index(['company_id', 'status']);
            });
        }
        if (! Schema::hasTable('deposit_deductions')) {
            Schema::create('deposit_deductions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('security_deposit_id')->constrained()->restrictOnDelete();
                $t->foreignId('maintenance_ticket_id')->nullable()->constrained()->nullOnDelete();
                $t->decimal('amount', 15, 3);
                $t->string('reason', 500);
                $t->string('document_reference', 190)->nullable();
                $t->string('status', 20)->default('proposed');    // proposed | approved | rejected — never automatic
                $t->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('decided_at')->nullable();
                $t->string('decision_note', 500)->nullable();
                $t->timestamps();
            });
        }

        // ---- Direct receipt / disbursement vouchers ----------------------------------------------
        if (! Schema::hasTable('vouchers')) {
            Schema::create('vouchers', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('voucher_type', 20);                    // receipt | disbursement
                $t->string('number', 40);
                $t->string('idempotency_key', 64);
                $t->string('kind', 60);                            // commission, security_deposit, … | maintenance, electricity, …
                $t->string('treatment', 30);                       // revenue | liability_deposit | owner_trust | liability_advance | expense | deposit_settlement | owner_payout | refund
                $t->string('status', 20)->default('posted');       // pending_approval | posted | voided | rejected
                $t->string('document_source', 30)->default('manual');
                $t->string('party_name', 160);
                $t->string('party_phone', 40)->nullable();
                $t->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('lease_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('maintenance_ticket_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('worker_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('brokerage_commission_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('security_deposit_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('financial_account_id')->constrained()->restrictOnDelete();
                $t->decimal('amount', 15, 3);
                $t->date('voucher_date');
                $t->string('method', 30);
                $t->string('reference', 120)->nullable();
                $t->string('description', 2000);
                $t->string('attachment_path', 255)->nullable();
                $t->string('attachment_name', 190)->nullable();
                $t->string('cost_bearer', 20)->nullable();
                $t->unsignedBigInteger('ledger_entry_id')->nullable();
                $t->unsignedBigInteger('reversal_ledger_entry_id')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('approved_at')->nullable();
                $t->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('voided_at')->nullable();
                $t->string('void_reason', 500)->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'voucher_type', 'number'], 'vouchers_company_type_number_unique');
                $t->unique(['company_id', 'idempotency_key'], 'vouchers_company_idempotency_unique');
                $t->index(['company_id', 'property_id', 'unit_id', 'voucher_date'], 'vouchers_location_date_index');
                $t->index(['company_id', 'voucher_type', 'kind', 'status'], 'vouchers_type_kind_index');
            });
        }
        Schema::table('ledger_entries', function (Blueprint $t) {
            if (! Schema::hasColumn('ledger_entries', 'voucher_id')) {
                $t->foreignId('voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
                $t->index(['company_id', 'property_id', 'unit_id', 'posted_on'], 'ledger_location_date_index');
            }
        });

        // ---- Versioned contract clause templates -----------------------------------------------
        if (! Schema::hasTable('contract_templates')) {
            Schema::create('contract_templates', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('template_key', 60);                    // stable across versions
                $t->unsignedInteger('version')->default(1);
                $t->string('name', 160);
                $t->string('applies_to', 20)->default('any');      // residential | commercial | any
                $t->string('status', 30)->default('draft');        // draft | pending_legal_approval | approved | retired
                $t->string('source_reference', 255)->nullable();   // where the wording comes from (licensed source)
                $t->string('legal_reviewer', 160)->nullable();
                $t->date('legal_reviewed_on')->nullable();
                $t->text('notes')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('approved_at')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'template_key', 'version'], 'contract_template_version_unique');
            });
        }
        if (! Schema::hasTable('contract_template_clauses')) {
            Schema::create('contract_template_clauses', function (Blueprint $t) {
                $t->id();
                $t->foreignId('contract_template_id')->constrained()->cascadeOnDelete();
                $t->unsignedSmallInteger('sequence');
                $t->string('title', 190);
                $t->text('body');
                $t->boolean('is_conditional')->default(false);
                $t->string('condition_note', 255)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('lease_contract_snapshots')) {
            Schema::create('lease_contract_snapshots', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('lease_id')->constrained()->restrictOnDelete();
                $t->foreignId('contract_template_id')->nullable()->constrained()->nullOnDelete();
                $t->string('template_name', 160);
                $t->unsignedInteger('template_version');
                $t->string('template_status', 30);                 // status AT freeze time (e.g. pending_legal_approval is printed as such)
                $t->string('legal_reviewer', 160)->nullable();
                $t->date('legal_reviewed_on')->nullable();
                $t->json('clauses');                               // frozen copy of the clause text
                $t->json('extra_clauses')->nullable();
                $t->foreignId('frozen_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('frozen_at');
                $t->timestamps();
                $t->unique('lease_id', 'lease_contract_snapshot_unique');
            });
        }
    }

    public function down(): void
    {
        // Rollback on a test database only. On production restore code, not schema, once vouchers exist.
        Schema::dropIfExists('lease_contract_snapshots');
        Schema::dropIfExists('contract_template_clauses');
        Schema::dropIfExists('contract_templates');
        Schema::table('ledger_entries', function (Blueprint $t) {
            if (Schema::hasColumn('ledger_entries', 'voucher_id')) {
                $t->dropIndex('ledger_location_date_index');
                $t->dropConstrainedForeignId('voucher_id');
            }
        });
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('deposit_deductions');
        Schema::dropIfExists('security_deposits');
        Schema::dropIfExists('brokerage_commissions');
        Schema::table('leases', function (Blueprint $t) {
            if (Schema::hasColumn('leases', 'owner_contact_id')) $t->dropConstrainedForeignId('owner_contact_id');
            foreach (['company_capacity', 'ejar_contract_number', 'ejar_registered_on', 'ejar_status', 'ejar_document_path', 'ejar_note'] as $c) if (Schema::hasColumn('leases', $c)) $t->dropColumn($c);
        });
        Schema::table('properties', function (Blueprint $t) {
            if (Schema::hasColumn('properties', 'owner_contact_id')) $t->dropConstrainedForeignId('owner_contact_id');
            if (Schema::hasColumn('properties', 'company_capacity')) $t->dropColumn('company_capacity');
        });
        Schema::dropIfExists('worker_tasks');
        Schema::dropIfExists('maintenance_ticket_attachments');
        Schema::table('maintenance_tickets', function (Blueprint $t) {
            foreach (['worker_id', 'responsible_worker_id'] as $c) if (Schema::hasColumn('maintenance_tickets', $c)) $t->dropConstrainedForeignId($c);
            foreach (['reporter_source', 'reporter_name', 'reporter_phone', 'category', 'scheduled_on', 'estimated_cost', 'cost_bearer', 'cost_bearer_reference'] as $c) if (Schema::hasColumn('maintenance_tickets', $c)) $t->dropColumn($c);
        });
        Schema::dropIfExists('worker_assignments');
        Schema::dropIfExists('workers');
    }
};
