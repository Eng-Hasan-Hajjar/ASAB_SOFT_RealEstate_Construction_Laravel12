<?php

namespace App\Services;

use App\Models\{Company, FinancialHandoverBatch, FinancialHandoverItem, User, Voucher};
use App\Support\PropertyAccess;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Operational daily handover to the accountant's external program.
 * Only groups existing posted vouchers into numbered, confirmed batches.
 * NEVER creates, reverses or modifies ledger entries, balances or vouchers.
 */
final class HandoverService
{
    public static function timezone(Company $company): string
    {
        return $company->country_code === 'BH' ? 'Asia/Bahrain' : 'Asia/Riyadh';
    }

    public static function eligibleQuery(int $companyId, array $f, ?User $user = null)
    {
        $q = Voucher::where('company_id', $companyId)->where('status', 'posted')
            ->whereNotIn('id', DB::table('financial_handover_items')->where('company_id', $companyId)->select('voucher_id'));
        if ($user && PropertyAccess::restricted($user)) $q->whereIn('property_id', PropertyAccess::grantedPropertyIds($user));
        if (!empty($f['type'])) $q->where('voucher_type', $f['type']);
        if (empty($f['include_all'])) {
            if (!empty($f['from'])) $q->whereDate('voucher_date', '>=', $f['from']);
        }
        if (!empty($f['to'])) $q->whereDate('voucher_date', '<=', $f['to']);
        if (!empty($f['account_id'])) $q->where('financial_account_id', (int) $f['account_id']);
        if (!empty($f['q'])) {
            $like = \App\Http\Controllers\QuickReceiptController::likePattern($f['q']);
            $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('external_ref', 'like', $like)->orWhere('description', 'like', $like)->orWhere('party_name', 'like', $like));
        }
        return $q;
    }

    /** Count older unhanded vouchers excluded by an explicit lower date bound (never hidden silently). */
    public static function olderUnhandedCount(int $companyId, array $f, ?User $user = null): int
    {
        if (empty($f['from']) || !empty($f['include_all'])) return 0;
        $ff = $f; $ff['include_all'] = true; $ff['to'] = null;
        return (int) self::eligibleQuery($companyId, $ff, $user)->whereDate('voucher_date', '<', $f['from'])->count();
    }

    public static function createBatch(int $companyId, array $voucherIds, string $handoverDate, ?string $notes, User $user): FinancialHandoverBatch
    {
        try {
            return DB::transaction(function () use ($companyId, $voucherIds, $handoverDate, $notes, $user) {
                $company = Company::whereKey($companyId)->lockForUpdate()->firstOrFail();
                $currency = $company->currency ?: 'SAR';

                $vouchers = Voucher::where('company_id', $companyId)->where('status', 'posted')->whereIn('id', $voucherIds)->lockForUpdate()->get();
                if ($user && PropertyAccess::restricted($user)) {
                    $granted = PropertyAccess::grantedPropertyIds($user);
                    $vouchers = $vouchers->filter(fn ($v) => $v->property_id !== null && in_array((int) $v->property_id, $granted, true))->values();
                }
                $already = FinancialHandoverItem::where('company_id', $companyId)->whereIn('voucher_id', $vouchers->pluck('id'))->pluck('voucher_id')->all();
                $vouchers = $vouchers->reject(fn ($v) => in_array((int) $v->id, array_map('intval', $already), true))->values();
                if ($vouchers->isEmpty()) {
                    throw ValidationException::withMessages(['voucher_ids' => 'لم تُدرج أي سند جديد: السندات المحددة مُدرجة مسبقاً في دفعة تسليم أو غير مرحّلة.']);
                }

                $seq = (int) FinancialHandoverBatch::where('company_id', $companyId)->count() + 1;
                $ref = 'HO-'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
                while (FinancialHandoverBatch::where('company_id', $companyId)->where('reference', $ref)->exists()) {
                    $seq++; $ref = 'HO-'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
                }

                $batch = FinancialHandoverBatch::create([
                    'company_id' => $companyId, 'reference' => $ref, 'handover_date' => $handoverDate, 'status' => 'prepared',
                    'currency' => $currency, 'created_by' => $user->id, 'notes' => $notes ?: null,
                ]);
                foreach ($vouchers as $v) {
                    FinancialHandoverItem::create([
                        'company_id' => $companyId, 'batch_id' => $batch->id, 'voucher_id' => $v->id,
                        'voucher_type' => $v->voucher_type, 'number' => $v->number, 'external_ref' => $v->external_ref,
                        'voucher_date' => $v->voucher_date?->toDateString(), 'amount' => (float) $v->amount, 'currency' => $currency,
                        'party_name' => $v->party_name, 'description' => $v->description,
                    ]);
                }
                Audit::record('created', 'financial_handover_batches', $batch->id, 'إعداد دفعة تسليم للمحاسب '.$ref.' ('.$vouchers->count().' سند)');
                return $batch->fresh(['items']);
            });
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['voucher_ids' => 'تعذّر إدراج أحد السندات لأنه أُدرج في دفعة أخرى بالتوازي. حدّث الصفحة وحاول مجدداً.']);
        }
    }

    public static function confirmBatch(int $companyId, int $batchId, User $user): FinancialHandoverBatch
    {
        return DB::transaction(function () use ($companyId, $batchId, $user) {
            $batch = FinancialHandoverBatch::where('company_id', $companyId)->lockForUpdate()->findOrFail($batchId);
            if ($batch->status === 'confirmed') return $batch; // idempotent: repeated confirmation never duplicates
            $batch->update(['status' => 'confirmed', 'confirmed_by' => $user->id, 'confirmed_at' => now()]);
            Audit::record('confirmed', 'financial_handover_batches', $batch->id, 'تأكيد تسليم الدفعة '.$batch->reference.' للمحاسب');
            return $batch->fresh();
        });
    }
}
