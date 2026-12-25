<?php

namespace App\Services;

use App\Models\{Company, Invoice, Lease, LeaseInstallment, Payment, Voucher};

/**
 * Read-only rent collection statement built from actual lease installments and receipt allocations
 * (payments tied to the installment's invoice). Never infers coverage periods from payment dates
 * and never mixes direct/unallocated vouchers into installment paid totals.
 */
final class UnitRentStatement
{
    public const STATUS_LABELS = ['paid' => 'مسدد', 'partial' => 'مسدد جزئياً', 'unpaid' => 'غير مسدد', 'overdue' => 'متأخر'];

    public static function timezone(Company $company): string
    {
        return $company->country_code === 'BH' ? 'Asia/Bahrain' : 'Asia/Riyadh';
    }

    public static function forUnit(int $companyId, int $unitId, array $filters = []): array
    {
        $company = Company::whereKey($companyId)->firstOrFail();
        $today = now(self::timezone($company))->toDateString();

        $leasesQ = Lease::where('company_id', $companyId)->where('unit_id', $unitId)->with('contact')->orderBy('starts_on')->orderBy('id');
        if (!empty($filters['lease_id'])) $leasesQ->where('id', (int) $filters['lease_id']);
        $leases = $leasesQ->get()->keyBy('id');
        $leaseIds = $leases->keys()->all();

        $instQ = LeaseInstallment::where('company_id', $companyId)->whereIn('lease_id', $leaseIds ?: [0])->where('status', '!=', 'cancelled')->orderBy('due_on')->orderBy('sequence');
        $instInvIds = (clone $instQ)->whereNotNull('invoice_id')->pluck('invoice_id')->unique()->all();
        $dateStr = fn ($v) => $v === null || $v === '' ? null : (\Illuminate\Support\Carbon::parse($v)->toDateString());
        $invoices = Invoice::where('company_id', $companyId)->whereIn('id', $instInvIds ?: [0])->get()->keyBy('id');

        $groups = [];
        $linkedInvoiceIds = [];
        foreach ($instQ->get() as $inst) {
            $lease = $leases[$inst->lease_id] ?? null;
            if (!$lease) continue;
            $inv = ($inst->invoice_id && isset($invoices[$inst->invoice_id]) && (int) $invoices[$inst->invoice_id]->lease_id === (int) $lease->id) ? $invoices[$inst->invoice_id] : null;
            $key = $inv ? 'inv:'.$inv->id : 'inst:'.$inst->id;
            if ($inv) $linkedInvoiceIds[$inv->id] = true;
            if (!isset($groups[$key])) {
                $groups[$key] = ['key' => $key, 'lease' => $lease, 'inst_count' => 0, 'due' => 0.0, 'invoice_ids' => [],
                    'from' => null, 'to' => null, 'due_on' => null, 'source' => $inv ? 'installment_invoice' : 'installment'];
            }
            $g = &$groups[$key];
            $g['inst_count']++;
            $g['due'] = round($g['due'] + (float) $inst->amount, 3);
            if ($inv) $g['invoice_ids'][$inv->id] = $inv->id;
            $ps = $inst->period_start?->format('Y-m-d'); $pe = $inst->period_end?->format('Y-m-d'); $due = $inst->due_on?->format('Y-m-d');
            if ($ps && ($g['from'] === null || $ps < $g['from'])) $g['from'] = $ps;
            if ($pe && ($g['to'] === null || $pe > $g['to'])) $g['to'] = $pe;
            if ($due && ($g['due_on'] === null || $due < $g['due_on'])) $g['due_on'] = $due;
            unset($g);
        }

        // Lease invoices without a non-cancelled installment (e.g. manual lease invoices) — included once each.
        $linkedSub = LeaseInstallment::where('company_id', $companyId)->whereNotNull('invoice_id')->where('status', '!=', 'cancelled')->select('invoice_id');
        $orphanInvoices = Invoice::where('company_id', $companyId)->whereIn('lease_id', $leaseIds ?: [0])->where('status', '!=', 'void')
            ->whereNotIn('id', $linkedSub)->get();
        $invoices = $invoices->merge($orphanInvoices->keyBy('id'));
        foreach ($orphanInvoices as $inv) {
            if (isset($linkedInvoiceIds[$inv->id])) continue;
            $lease = $leases[$inv->lease_id] ?? null;
            if (!$lease) continue;
            $key = 'invonly:'.$inv->id;
            $groups[$key] = ['key' => $key, 'lease' => $lease, 'inst_count' => 0, 'due' => round((float) $inv->amount, 3), 'invoice_ids' => [$inv->id],
                'from' => $inv->period_start ? \Illuminate\Support\Carbon::parse($inv->period_start)->toDateString() : null,
                'to' => $inv->period_end ? \Illuminate\Support\Carbon::parse($inv->period_end)->toDateString() : null,
                'due_on' => $dateStr($inv->due_on), 'source' => 'invoice'];
        }

        $allInvoiceIds = [];
        foreach ($groups as $g) foreach ($g['invoice_ids'] as $id) $allInvoiceIds[$id] = $id;
        $paymentsByInvoice = Payment::where('company_id', $companyId)->whereIn('invoice_id', array_keys($allInvoiceIds) ?: [0])
            ->with(['quickReceipt:id,number,external_ref,voided_at', 'ledgerEntry:id,voucher_number', 'reversal:id,reverses_payment_id'])
            ->orderBy('paid_on')->orderBy('id')->get()->groupBy('invoice_id');

        $cancelledCount = LeaseInstallment::where('company_id', $companyId)->whereIn('lease_id', $leaseIds ?: [0])->where('status', 'cancelled')->count();

        $rows = [];
        foreach ($groups as $g) {
            if ($filters['from'] ?? null) {
                // Keep rows overlapping or due within the requested range; never omit rows with an open due date silently.
                $endRef = $g['to'] ?: $g['due_on'];
                if ($endRef && $endRef < $filters['from']) continue;
            }
            if ($filters['to'] ?? null) {
                $startRef = $g['from'] ?: $g['due_on'];
                if ($startRef && $startRef > $filters['to']) continue;
            }
            $pays = collect();
            foreach ($g['invoice_ids'] as $iid) foreach (($paymentsByInvoice[$iid] ?? collect()) as $p) $pays->push($p);
            $paidNet = round((float) $pays->sum(fn ($p) => (float) $p->amount), 3);
            $due = round($g['due'], 3);
            $remaining = max(0.0, round($due - $paidNet, 3));
            if ($remaining <= 0.0004) $status = 'paid';
            elseif ($g['due_on'] && $g['due_on'] < $today) $status = 'overdue';
            elseif ($paidNet > 0.0004) $status = 'partial';
            else $status = 'unpaid';

            $receipts = [];
            $dates = [];
            foreach ($pays as $p) {
                if ($p->reverses_payment_id !== null) continue;
                $isVoid = ($p->quickReceipt && $p->quickReceipt->voided_at !== null) || $p->reversal !== null;
                $dates[] = (string) $p->paid_on;
                $receipts[] = [
                    'id' => $p->id, 'date' => (string) $p->paid_on,
                    'number' => $p->quickReceipt?->number ?: ($p->ledgerEntry?->voucher_number ?: 'P-'.$p->id),
                    'external_ref' => $p->quickReceipt?->external_ref ?: $p->reference,
                    'amount' => (float) $p->amount, 'voided' => $isVoid,
                ];
            }
            if (!empty($filters['status']) && $filters['status'] !== $status) continue;

            $rows[] = [
                'key' => $g['key'], 'lease' => $g['lease'], 'lease_id' => $g['lease']->id, 'tenant_name' => $g['lease']->contact?->name,
                'contract_number' => $g['lease']->contract_number, 'inst_count' => $g['inst_count'], 'source' => $g['source'],
                'from' => $g['from'], 'to' => $g['to'], 'due_on' => $g['due_on'], 'due' => $due, 'paid' => round(max(0.0, $paidNet), 3),
                'remaining' => $remaining, 'status' => $status, 'payment_dates' => array_values(array_unique($dates)),
                'receipts' => $receipts, 'invoice_number' => !empty($g['invoice_ids']) ? ($invoices[reset($g['invoice_ids'])]->number ?? null) : null,
            ];
        }

        usort($rows, fn ($a, $b) => [$a['due_on'] ?? '9999', $a['lease_id'], $a['from'] ?? ''] <=> [$b['due_on'] ?? '9999', $b['lease_id'], $b['from'] ?? '']);

        $totals = ['due' => 0.0, 'paid' => 0.0, 'remaining' => 0.0, 'count' => count($rows), 'overdue_count' => 0];
        foreach ($rows as $r) {
            $totals['due'] = round($totals['due'] + $r['due'], 3);
            $totals['paid'] = round($totals['paid'] + $r['paid'], 3);
            $totals['remaining'] = round($totals['remaining'] + $r['remaining'], 3);
            if ($r['status'] === 'overdue') $totals['overdue_count']++;
        }

        $unallocated = Voucher::where('company_id', $companyId)->where('voucher_type', 'receipt')->where('status', 'posted')
            ->where(fn ($q) => $q->where('unit_id', $unitId)->when($leaseIds, fn ($w) => $w->orWhereIn('lease_id', $leaseIds)))
            ->orderByDesc('voucher_date')->orderByDesc('id')->get(['id', 'voucher_type', 'number', 'external_ref', 'voucher_date', 'amount', 'kind', 'description', 'reference', 'lease_id', 'unit_id', 'company_id']);
        // Direct vouchers are never included in $totals['paid'] — listed explicitly as unallocated to installments.
        $unallocatedTotal = round((float) $unallocated->sum('amount'), 3);

        return ['rows' => $rows, 'totals' => $totals, 'unallocated' => $unallocated, 'unallocated_total' => $unallocatedTotal,
            'cancelled_count' => $cancelledCount, 'today' => $today, 'timezone' => self::timezone($company), 'company' => $company, 'leases' => $leases->values()];
    }
}
