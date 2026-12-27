<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['quick_receipts', 'vouchers'] as $table) {
            if (!Schema::hasTable($table)) continue;
            if (!Schema::hasColumn($table, 'coverage_from') || !Schema::hasColumn($table, 'coverage_to')) {
                Schema::table($table, function (Blueprint $t) use ($table) {
                    if (!Schema::hasColumn($table, 'coverage_from')) $t->date('coverage_from')->nullable();
                    if (!Schema::hasColumn($table, 'coverage_to')) $t->date('coverage_to')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['quick_receipts', 'vouchers'] as $table) {
            if (!Schema::hasTable($table)) continue;
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (Schema::hasColumn($table, 'coverage_from')) $t->dropColumn('coverage_from');
                if (Schema::hasColumn($table, 'coverage_to')) $t->dropColumn('coverage_to');
            });
        }
    }
};
