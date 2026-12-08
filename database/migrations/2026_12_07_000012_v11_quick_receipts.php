<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V11 Phase 1 — Quick Receipt (سند القبض السريع).
 *
 *  - quick_receipts: one printable receipt header per collection, carrying a
 *    unique per-company number and a unique per-company idempotency key so a
 *    double-submitted form can never create a second set of payments/postings.
 *  - payments.quick_receipt_id: nullable link from each invoice payment that the
 *    receipt allocated. Existing payments keep NULL and are untouched.
 *
 * Additive only: no existing column is changed or dropped and no row is
 * rewritten — safe on a database that holds real customer data.
 * Never run migrate:fresh / db:wipe on production.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('quick_receipts')) {
            Schema::create('quick_receipts', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('number', 40);
                $t->string('idempotency_key', 64);
                $t->foreignId('contact_id')->constrained()->restrictOnDelete();
                $t->foreignId('lease_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('financial_account_id')->constrained()->restrictOnDelete();
                $t->decimal('amount', 15, 3);
                $t->date('paid_on');
                $t->string('method', 30);
                $t->string('reference', 120)->nullable();
                $t->text('notes')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->unique(['company_id', 'number'], 'quick_receipt_number_unique');
                $t->unique(['company_id', 'idempotency_key'], 'quick_receipt_idempotency_unique');
                $t->index(['company_id', 'paid_on']);
            });
        }

        if (! Schema::hasColumn('payments', 'quick_receipt_id')) {
            Schema::table('payments', function (Blueprint $t) {
                $t->foreignId('quick_receipt_id')->nullable()->constrained('quick_receipts')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Rolling back keeps every payment and ledger entry: only the link column and the
        // receipt headers are removed. The payments themselves remain valid invoice payments.
        if (Schema::hasColumn('payments', 'quick_receipt_id')) {
            Schema::table('payments', function (Blueprint $t) {
                $t->dropConstrainedForeignId('quick_receipt_id');
            });
        }
        Schema::dropIfExists('quick_receipts');
    }
};
