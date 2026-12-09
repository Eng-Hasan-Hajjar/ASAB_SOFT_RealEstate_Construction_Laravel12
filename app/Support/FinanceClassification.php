<?php
namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * V13 — single source of truth for what a ledger category MEANS.
 *
 * The meeting of 2026-12-09 requires that money passing through a cash/bank account is not all
 * "income": a refundable security deposit is a liability, rent collected for an external owner is
 * held in trust, and a deposit refund is a liability settlement, not an operating expense.
 * Every report/analytic/alert that wants "revenue" or "operating expense" asks this class instead
 * of summing direction=in / direction=out blindly.
 *
 * Amounts are NETTED per class (in − out for revenue, out − in for expense) so a voided voucher's
 * reversing entry (same category, opposite direction) cancels the original without query changes.
 */
final class FinanceClassification
{
    /** Ledger categories → accounting class. Unknown/custom categories fall back by direction. */
    public const CLASSES = [
        // Operating revenue
        'rent' => 'revenue', 'commission' => 'revenue', 'service_fee' => 'revenue', 'other_income' => 'revenue',
        // Legacy V11 receipt reversal (direction out against a rent receipt) = contra-revenue.
        'reversal' => 'revenue',
        // Liabilities: refundable deposits and advance payments are not income.
        'deposit' => 'deposit', 'deposit_refund' => 'deposit', 'advance' => 'advance',
        // Money collected for, and paid out to, an external owner.
        'owner_trust' => 'owner', 'owner_payout' => 'owner',
        // Operating expenses
        'maintenance' => 'expense', 'utilities' => 'expense', 'electricity' => 'expense', 'water' => 'expense',
        'cleaning' => 'expense', 'security_guard' => 'expense', 'salary' => 'expense', 'wages' => 'expense',
        'supplies' => 'expense', 'materials' => 'expense', 'services' => 'expense', 'government_services' => 'expense',
        'purchases' => 'expense', 'office' => 'expense', 'commission_paid' => 'expense', 'other' => 'expense',
        // Refund of money received (not a deposit) — contra-revenue, shown separately.
        'refund' => 'refund',
        'transfer' => 'transfer',
    ];

    public const CLASS_LABELS = [
        'revenue' => 'إيرادات تشغيلية', 'expense' => 'مصروفات تشغيلية', 'deposit' => 'تأمينات قابلة للاسترداد (التزام)',
        'advance' => 'دفعات مقدمة (التزام)', 'owner' => 'أموال الملاك (أمانات)', 'refund' => 'مبالغ مردودة',
        'transfer' => 'تحويل داخلي', 'unclassified' => 'غير مصنف',
    ];

    public const CATEGORY_LABELS = [
        'rent' => 'إيجار', 'commission' => 'سعي / عمولة', 'service_fee' => 'رسوم خدمة', 'other_income' => 'إيراد آخر',
        'reversal' => 'عكس قبض', 'deposit' => 'تأمين مقبوض', 'deposit_refund' => 'رد تأمين', 'advance' => 'دفعة مقدمة',
        'owner_trust' => 'تحصيل لحساب مالك', 'owner_payout' => 'تسليم للمالك', 'maintenance' => 'صيانة',
        'utilities' => 'خدمات ومرافق', 'electricity' => 'كهرباء', 'water' => 'ماء', 'cleaning' => 'نظافة',
        'security_guard' => 'حراسة', 'salary' => 'رواتب', 'wages' => 'أجور', 'supplies' => 'لوازم',
        'materials' => 'مواد', 'services' => 'خدمات', 'government_services' => 'خدمات حكومية', 'purchases' => 'مشتريات تشغيلية',
        'office' => 'مصروف مكتب', 'commission_paid' => 'عمولة مصروفة', 'refund' => 'رد مبلغ مقبوض', 'general' => 'عام',
        'other' => 'أخرى', 'transfer' => 'تحويل داخلي',
    ];

    public static function classOf(string $category, string $direction): string
    {
        if (isset(self::CLASSES[$category])) return self::CLASSES[$category];
        // Legacy "general" and unknown categories keep the V11/V12 meaning (in = revenue, out = expense).
        return $direction === 'in' ? 'revenue' : 'expense';
    }

    /** @return string[] categories of a class (known categories only). */
    public static function categories(string $class): array
    {
        return array_keys(array_filter(self::CLASSES, fn ($c) => $c === $class));
    }

    /** All categories the manual ledger form/filter accepts. */
    public static function filterCategories(): array
    {
        return array_values(array_unique([...array_keys(self::CATEGORY_LABELS)]));
    }

    public static function label(?string $category): string
    {
        return self::CATEGORY_LABELS[$category] ?? (string) $category;
    }

    /**
     * Net totals per class for a ledger query (transfers excluded).
     * @return array{revenue:float,expense:float,deposit:float,advance:float,owner:float,refund:float,cash_in:float,cash_out:float,net_cash:float,operating_net:float}
     */
    public static function totals(Builder|QueryBuilder $ledger): array
    {
        $rows = (clone $ledger)->whereNull('transfer_group')
            ->selectRaw('category, direction, SUM(amount) total')->groupBy('category', 'direction')->get();
        $out = ['revenue' => 0.0, 'expense' => 0.0, 'deposit' => 0.0, 'advance' => 0.0, 'owner' => 0.0, 'refund' => 0.0, 'cash_in' => 0.0, 'cash_out' => 0.0];
        foreach ($rows as $row) {
            $amount = (float) $row->total;
            $row->direction === 'in' ? $out['cash_in'] += $amount : $out['cash_out'] += $amount;
            $class = self::classOf((string) $row->category, (string) $row->direction);
            if ($class === 'transfer') continue;
            // Revenue/liability/owner balances grow with money in; expense/refund grow with money out.
            $sign = in_array($class, ['expense', 'refund'], true) ? ($row->direction === 'out' ? 1 : -1) : ($row->direction === 'in' ? 1 : -1);
            $out[$class] += $sign * $amount;
        }
        foreach ($out as $k => $v) $out[$k] = round($v, 3);
        $out['net_cash'] = round($out['cash_in'] - $out['cash_out'], 3);
        $out['operating_net'] = round($out['revenue'] - $out['refund'] - $out['expense'], 3);
        return $out;
    }

    /**
     * Restrict a ledger query to ONE accounting class (both directions, transfers excluded), so a drill-down list
     * shows exactly the entries that make up a class total. Unknown/legacy categories follow their direction.
     */
    public static function scopeClass(Builder|QueryBuilder $ledger, string $class): Builder|QueryBuilder
    {
        $known = array_keys(self::CLASSES);
        $cats = self::categories($class);
        return $ledger->whereNull('transfer_group')->where(function ($q) use ($cats, $known, $class) {
            $q->whereIn('category', $cats ?: ['__none__']);
            if ($class === 'revenue') $q->orWhere(fn ($w) => $w->where('direction', 'in')->whereNotIn('category', $known));
            if ($class === 'expense') $q->orWhere(fn ($w) => $w->where('direction', 'out')->whereNotIn('category', $known));
        });
    }

    /** Restrict a ledger query to operating-expense categories (plus legacy general/unknown out-entries). */
    public static function scopeOperatingExpense(Builder|QueryBuilder $ledger): Builder|QueryBuilder
    {
        $excluded = array_keys(array_filter(self::CLASSES, fn ($c) => $c !== 'expense'));
        return $ledger->where('direction', 'out')->whereNull('transfer_group')->whereNotIn('category', $excluded);
    }

    /** Restrict a ledger query to operating-revenue receipts (rent, commission, fees, legacy general). */
    public static function scopeOperatingRevenue(Builder|QueryBuilder $ledger): Builder|QueryBuilder
    {
        $excluded = array_keys(array_filter(self::CLASSES, fn ($c) => $c !== 'revenue'));
        return $ledger->where('direction', 'in')->whereNull('transfer_group')->whereNotIn('category', $excluded);
    }
}
