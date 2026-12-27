<?php
namespace App\Services;

use App\Models\{Invoice, Lease, LeaseInstallment};
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * V11-F18/F19/F24 — lease payment schedule, decoupled from the contract term.
 *
 * The contract term is starts_on..ends_on; the payment frequency is billing_cycle (rent_amount is
 * the amount PER CYCLE, as the lease form already says). The schedule is PLANNING ONLY: an
 * installment is never a payment or a ledger entry. Money moves only when an installment is turned
 * into a real invoice and that invoice is paid through InvoicePaymentPoster.
 *
 * contract_value is fixed when the schedule is first generated; any custom re-planning must keep
 * the same total, so editing dates/splits never silently changes what the tenant owes.
 */
final class LeaseSchedule
{
    public const CYCLE_MONTHS = ['monthly' => 1, 'quarterly' => 3, 'semiannual' => 6, 'yearly' => 12];
    public const CYCLE_LABELS = ['monthly' => 'شهري', 'quarterly' => 'ربع سنوي', 'semiannual' => 'نصف سنوي', 'yearly' => 'سنوي', 'custom' => 'جدول مخصص'];

    /** Build (not save) the default installments for a lease. Last short period is pro-rated by days and flagged. */
    public static function plan(Lease $lease): array
    {
        $months = self::CYCLE_MONTHS[$lease->billing_cycle] ?? null;
        if (!$months) throw ValidationException::withMessages(['billing_cycle' => 'لا يمكن توليد جدول تلقائي لهذه الدورية. استخدم الجدول المخصص.']);
        $start = Carbon::parse($lease->starts_on)->startOfDay();
        $end = Carbon::parse($lease->ends_on)->startOfDay();
        $rent = round((float) $lease->rent_amount, 3);
        $rows = [];
        for ($k = 0; ; $k++) {
            $pStart = $start->copy()->addMonthsNoOverflow($k * $months);
            if ($pStart->gt($end)) break;
            $fullEnd = $start->copy()->addMonthsNoOverflow(($k + 1) * $months)->subDay();
            $pEnd = $fullEnd->gt($end) ? $end->copy() : $fullEnd;
            $amount = $rent; $note = null;
            if ($fullEnd->gt($end)) {
                $fullDays = $pStart->diffInDays($fullEnd) + 1;
                $days = $pStart->diffInDays($pEnd) + 1;
                $amount = round($rent * $days / $fullDays, 3);
                $note = 'فترة جزئية ('.$days.' من '.$fullDays.' يوماً) — مبلغ تناسبي، راجعه قبل إصدار الاستحقاق.';
            }
            $rows[] = ['sequence' => $k + 1, 'due_on' => $pStart->toDateString(), 'period_start' => $pStart->toDateString(),
                'period_end' => $pEnd->toDateString(), 'amount' => $amount, 'note' => $note];
            if ($k > 600) break; // safety net: 50 years of monthly rows
        }
        return $rows;
    }

    /** Create the schedule if the lease has none. Idempotent. Caller holds no lock requirements. */
    public static function generate(Lease $lease): Collection
    {
        return DB::transaction(function () use ($lease) {
            $locked = Lease::where('company_id', $lease->company_id)->lockForUpdate()->findOrFail($lease->id);
            if (LeaseInstallment::where('lease_id', $locked->id)->exists()) {
                return LeaseInstallment::where('lease_id', $locked->id)->orderBy('sequence')->get();
            }
            $rows = self::plan($locked);
            foreach ($rows as $r) LeaseInstallment::create($r + ['company_id' => $locked->company_id, 'lease_id' => $locked->id, 'status' => 'scheduled']);
            // Link invoices that already exist for the same period (e.g. from the monthly generator).
            self::linkExistingInvoices($locked);
            $locked->update(['contract_value' => round(array_sum(array_column($rows, 'amount')), 3)]);
            return LeaseInstallment::where('lease_id', $locked->id)->orderBy('sequence')->get();
        });
    }

    public static function linkExistingInvoices(Lease $lease): void
    {
        $invoices = Invoice::where('company_id', $lease->company_id)->where('lease_id', $lease->id)->whereNotNull('period_start')->get()->keyBy(fn ($i) => (string) $i->period_start);
        foreach (LeaseInstallment::where('lease_id', $lease->id)->where('status', 'scheduled')->get() as $inst) {
            $inv = $invoices->get($inst->period_start?->format('Y-m-d'));
            if ($inv) $inst->update(['status' => 'invoiced', 'invoice_id' => $inv->id]);
        }
    }

    /**
     * Replace the not-yet-invoiced part of the schedule with custom rows, keeping contract_value.
     * @param array<int,array{due_on:string,amount:float|string,note?:?string}> $rows
     */
    public static function replaceScheduled(Lease $lease, array $rows): void
    {
        DB::transaction(function () use ($lease, $rows) {
            $locked = Lease::where('company_id', $lease->company_id)->lockForUpdate()->findOrFail($lease->id);
            abort_unless(in_array($locked->status, ['draft', 'active'], true), 422, 'لا يمكن تعديل جدول عقد مغلق.');
            abort_if($locked->contract_value === null, 422, 'ولّد الجدول الافتراضي أولاً لتثبيت قيمة العقد.');
            $kept = LeaseInstallment::where('lease_id', $locked->id)->where('status', '!=', 'scheduled')->get();
            $keptTotal = round((float) $kept->where('status', 'invoiced')->sum('amount'), 3);
            $newTotal = round(array_sum(array_map(fn ($r) => round((float) $r['amount'], 3), $rows)), 3);
            $target = round((float) $locked->contract_value, 3);
            if (abs($keptTotal + $newTotal - $target) > 0.0005) {
                throw ValidationException::withMessages(['rows' => 'مجموع الجدول ('.number_format($keptTotal + $newTotal, 3).') يجب أن يساوي قيمة العقد ('.number_format($target, 3).'). تعديل الجدول لا يغير قيمة العقد.']);
            }
            foreach ($rows as $r) {
                if ($r['due_on'] < $locked->starts_on || $r['due_on'] > $locked->ends_on) {
                    throw ValidationException::withMessages(['rows' => 'تاريخ الاستحقاق '.$r['due_on'].' خارج مدة العقد.']);
                }
            }
            LeaseInstallment::where('lease_id', $locked->id)->where('status', 'scheduled')->delete();
            // Two-phase resequence to respect unique(lease_id, sequence).
            LeaseInstallment::where('lease_id', $locked->id)->update(['sequence' => DB::raw('sequence + 10000')]);
            $all = $kept->map(fn ($i) => ['model' => $i, 'due_on' => $i->due_on->format('Y-m-d')])->all();
            foreach ($rows as $r) $all[] = ['model' => null, 'due_on' => $r['due_on'], 'row' => $r];
            usort($all, fn ($a, $b) => [$a['due_on'], $a['model'] ? 0 : 1] <=> [$b['due_on'], $b['model'] ? 0 : 1]);
            foreach ($all as $n => $item) {
                // Query update: the in-memory model still holds the pre-shift sequence, so a model
                // ->update() would see "no change" and silently skip it.
                if ($item['model']) { LeaseInstallment::whereKey($item['model']->id)->update(['sequence' => $n + 1]); continue; }
                LeaseInstallment::create(['company_id' => $locked->company_id, 'lease_id' => $locked->id, 'sequence' => $n + 1,
                    'due_on' => $item['row']['due_on'], 'amount' => round((float) $item['row']['amount'], 3),
                    'note' => $item['row']['note'] ?? null, 'status' => 'scheduled']);
            }
            if ($locked->billing_cycle !== 'custom') $locked->update(['billing_cycle' => 'custom']);
        });
    }

    /** Turn one scheduled installment into a real invoice (or link the existing invoice of that period). */
    public static function issueInvoice(Lease $lease, LeaseInstallment $installment): Invoice
    {
        return DB::transaction(function () use ($lease, $installment) {
            $inst = LeaseInstallment::where('company_id', $lease->company_id)->where('lease_id', $lease->id)->lockForUpdate()->findOrFail($installment->id);
            $l = Lease::where('company_id', $lease->company_id)->findOrFail($lease->id);
            if ($inst->status !== 'scheduled') throw ValidationException::withMessages(['installment' => 'هذا القسط صدرت فاتورته أو أُلغي.']);
            if (!in_array($l->status, ['active', 'ended'], true)) throw ValidationException::withMessages(['installment' => 'لا تُصدر استحقاقات لمسودة عقد أو عقد ملغى.']);
            $existing = $inst->period_start
                ? Invoice::where('company_id', $l->company_id)->where('lease_id', $l->id)->whereDate('period_start', $inst->period_start->format('Y-m-d'))->first() : null;
            $invoice = $existing ?? Invoice::create([
                'company_id' => $l->company_id, 'lease_id' => $l->id, 'contact_id' => $l->contact_id,
                'number' => 'INS-'.$l->id.'-'.str_pad((string) $inst->sequence, 3, '0', STR_PAD_LEFT).'-'.strtoupper(bin2hex(random_bytes(2))),
                'issued_on' => today()->toDateString(), 'due_on' => $inst->due_on->format('Y-m-d'),
                'period_start' => $inst->period_start?->format('Y-m-d'), 'period_end' => $inst->period_end?->format('Y-m-d'),
                'amount' => $inst->amount, 'status' => 'unpaid', 'origin' => 'lease_schedule',
                'description' => 'قسط رقم '.$inst->sequence.' من عقد '.$l->contract_number,
            ]);
            $inst->update(['status' => 'invoiced', 'invoice_id' => $invoice->id]);
            return $invoice;
        });
    }

    /** On lease closure: future scheduled installments are cancelled (never deleted, never invoiced). */
    public static function cancelAfter(Lease $lease, string $date): int
    {
        return LeaseInstallment::where('lease_id', $lease->id)->where('status', 'scheduled')->whereDate('due_on', '>', $date)
            ->update(['status' => 'cancelled', 'note' => 'أُلغي بإغلاق العقد بتاريخ '.$date]);
    }
}
