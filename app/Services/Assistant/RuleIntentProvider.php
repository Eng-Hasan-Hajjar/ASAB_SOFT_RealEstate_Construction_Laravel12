<?php
namespace App\Services\Assistant;

/**
 * Default, always-available classifier: deterministic rules over concepts (MSA, Saudi, Levantine, English).
 * Honest limits: it understands the vocabulary and combinations below, not arbitrary language; unknown
 * questions return null and the caller says so instead of guessing.
 */
final class RuleIntentProvider implements IntentProvider
{
    public function classify(string $q, array $c): ?array
    {
        $has = fn (string ...$k) => (bool) array_intersect_key($c, array_flip($k));
        $all = fn (string ...$k) => count(array_intersect_key($c, array_flip($k))) === count($k);
        $r = fn (string $intent, float $conf = 0.9) => ['intent' => $intent, 'confidence' => $conf, 'concepts' => $c];

        if ($has('summary') && !$has('expense', 'receipt', 'maintenance', 'lease', 'commission', 'deposit') || preg_match('/(?:شو|وش|ايش|ماذا|ما)\s+(?:عندي|لدي|يحتاج|المطلوب)|ما الذي يحتاج|what needs/u', $q)) return $r('attention_summary');
        if ($has('approval') && $has('voucher', 'expense', 'receipt')) return $r('pending_vouchers');
        if ($has('commission')) return $r('commissions_due');
        if ($has('deposit')) return $r($has('refund') || preg_match('/(?:يجب|لازم|مستحق|نرجع|نرد)/u', $q) ? 'deposits_refundable' : 'deposits_held');
        if ($has('guard') && !$has('expense')) return $r('property_guards');
        if ($has('task') || ($has('worker') && $has('overdue'))) return $r('worker_tasks');
        if ($has('worker') && !$has('expense', 'maintenance')) return $r('workers_list', 0.8);
        if ($has('anomaly') && $has('electricity', 'water', 'consumption')) return $r('utility_anomalies');
        if ($has('consumption') && !$has('expense')) return null; // meter consumption → existing utilities module
        if ($has('electricity', 'water') && preg_match('/تقدير|تقديري|تعرفه|كيلوواط/u', $q)) return null; // meter estimate, not paid expense
        if ($has('maintenance') && $has('recurring')) return $r('maintenance_recurring');
        if ($has('ranking') && ($has('net', 'receipt', 'expense') || ($has('property') && $has('net')))) return $r('property_ranking');
        if ($has('net') && $has('property', 'unit')) return $r('property_ranking', 0.8);
        if ($has('gap')) return $r('collection_gap');
        if ($has('occupancy') || preg_match('/نسبه (?:الاشغال|الشغور)/u', $q)) return $r('occupancy');
        if ($has('maintenance') && !$has('expense')) return $r('maintenance_status');
        if ($has('expense') || ($has('electricity', 'water') && preg_match('/(?:فاتوره|فواتير|دفعنا|علي|علينا|عليّ|بكم|كلف)/u', $q))) return $r($has('trend') ? 'expense_trend' : 'expenses');
        if ($has('account') || ($has('balance') && !$has('tenant'))) return $r('account_balances');
        if ($has('voucher') || ($has('receipt') && !$has('overdue', 'unpaid'))) return $r('receipts');
        if ($has('overdue') && ($has('rent', 'tenant', 'who', 'payments') || preg_match('/(?:ما دفع|مادفع|لم يدفع|ما سدد)/u', $q))) return $r('overdue_rent');
        if ($has('overdue') && $has('lease')) return $r('overdue_rent', 0.7);
        if ($has('unpaid') && !$has('commission', 'deposit')) return $r('unpaid_invoices', 0.85);
        if ($has('lease') && $has('expiring')) return $r('expiring_leases');
        if ($has('lease') && $has('ended')) return $r('ended_leases');
        if ($has('reservation')) return $r('reservations');
        if ($has('tenant') && !$has('payments')) return $r('tenants');
        if ($has('property') && $has('occupied') && !$has('unit')) return $r('occupied_properties');
        if ($has('unit', 'property') && $has('available')) return $r('available_units');
        if ($has('available') && preg_match('/(?:^|\s)(?:شي|اشي|في شي|في)?\s*(?:شاغر|فاضي)/u', $q)) return $r('available_units', 0.75);
        if ($has('unit') && $has('occupied')) return $r('occupied_units');
        if ($has('unit', 'property') && $has('inactive')) return $r('inactive_units');
        if ($has('unit') && $has('reserved')) return $r('reserved_units');
        if ($has('lease') && $has('count', 'current')) return $r('leases_summary', 0.8);
        return null;
    }
}
