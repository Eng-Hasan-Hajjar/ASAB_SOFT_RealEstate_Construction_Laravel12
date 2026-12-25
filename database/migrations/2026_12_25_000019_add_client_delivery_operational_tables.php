<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive operational tables only. No ledger, balance, opening-balance or user changes. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'phone')) {
            Schema::table('users', function (Blueprint $t) { $t->string('phone', 40)->nullable()->after('email'); });
        }
        if (! Schema::hasColumn('financial_accounts', 'responsible_user_id')) {
            Schema::table('financial_accounts', function (Blueprint $t) { $t->unsignedBigInteger('responsible_user_id')->nullable()->after('bank_name'); });
        }

        Schema::create('maintenance_cost_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->foreignId('maintenance_ticket_id')->constrained('maintenance_tickets')->cascadeOnDelete();
            $t->unsignedBigInteger('property_id');
            $t->unsignedBigInteger('unit_id')->nullable();
            $t->date('work_date');
            $t->string('description', 500);
            $t->unsignedBigInteger('worker_id')->nullable();
            $t->unsignedBigInteger('voucher_id')->nullable();
            $t->decimal('material_cost', 14, 3)->default(0);
            $t->decimal('labor_cost', 14, 3)->default(0);
            $t->decimal('quantity', 12, 3)->nullable();
            $t->decimal('unit_price', 14, 3)->nullable();
            $t->decimal('total_cost', 14, 3)->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'property_id', 'work_date'], 'mcl_company_prop_date_idx');
            $t->index(['company_id', 'unit_id'], 'mcl_company_unit_idx');
        });

        Schema::create('financial_handover_batches', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('reference', 60);
            $t->date('handover_date');
            $t->string('status', 20)->default('prepared');
            $t->string('currency', 10)->default('SAR');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('confirmed_by')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'reference'], 'ho_batch_company_ref_uq');
            $t->index(['company_id', 'status'], 'ho_batch_company_status_idx');
        });

        Schema::create('financial_handover_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->foreignId('batch_id')->constrained('financial_handover_batches')->cascadeOnDelete();
            $t->unsignedBigInteger('voucher_id');
            $t->string('voucher_type', 20);
            $t->string('number', 60);
            $t->string('external_ref', 120)->nullable();
            $t->date('voucher_date');
            $t->decimal('amount', 14, 3);
            $t->string('currency', 10);
            $t->string('party_name', 255)->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'voucher_id'], 'ho_item_company_voucher_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_handover_items');
        Schema::dropIfExists('financial_handover_batches');
        Schema::dropIfExists('maintenance_cost_lines');
        if (Schema::hasColumn('users', 'phone')) Schema::table('users', fn (Blueprint $t) => $t->dropColumn('phone'));
        if (Schema::hasColumn('financial_accounts', 'responsible_user_id')) Schema::table('financial_accounts', fn (Blueprint $t) => $t->dropColumn('responsible_user_id'));
    }
};
