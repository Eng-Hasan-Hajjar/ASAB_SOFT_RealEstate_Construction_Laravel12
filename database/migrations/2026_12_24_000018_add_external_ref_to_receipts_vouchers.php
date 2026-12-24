<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional external reference number on receipts/vouchers. Internal numbering
 * (RV/SV/QR/PV/RC) is untouched; purely additive columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['vouchers', 'quick_receipts'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (! Schema::hasColumn($table, 'external_ref')) {
                    $t->string('external_ref', 120)->nullable()->after('reference');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['vouchers', 'quick_receipts'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (Schema::hasColumn($table, 'external_ref')) $t->dropColumn('external_ref');
            });
        }
    }
};
