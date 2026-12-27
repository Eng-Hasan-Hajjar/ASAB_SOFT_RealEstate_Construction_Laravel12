<?php
namespace App\Services;

use App\Models\{BrokerageCommission, Company, FinancialAccount, LedgerEntry, SecurityDeposit, User, Voucher};
use App\Support\VoucherKinds;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * V13 — the single place that posts a direct receipt / disbursement voucher.
 *
 *  - ONE database transaction: voucher row + its single ledger entry (+ commission/deposit status).
 *  - Idempotent: unique (company_id, idempotency_key); a repeated submit returns the existing voucher.
 *  - Sequential number per company and voucher type, taken under a company row lock (RV-000001 / SV-000001).
 *  - Above the company approval threshold a voucher created by a non-manager waits as
 *    pending_approval and touches no balance until a manager approves it.
 *  - Void = reversing ledger entry (same category, opposite direction). Nothing is deleted.
 */
final class VoucherPoster
{
    public const PREFIX = ['receipt' => 'RV', 'disbursement' => 'SV'];

    /** @param array<string,mixed> $data validated, company-checked input */
    public static function create(int $companyId, string $type, array $data, User $user, string $role): Voucher
    {
        if ($existing = Voucher::where('company_id', $companyId)->where('idempotency_key', $data['idempotency_key'])->first()) return $existing;
        $def = VoucherKinds::get($type, $data['kind'], $companyId);
        if (!$def) throw ValidationException::withMessages(['kind' => 'نوع السند غير معروف.']);

        return DB::transaction(function () use ($companyId, $type, $data, $user, $role, $def) {
            $company = Company::whereKey($companyId)->lockForUpdate()->firstOrFail();   // serialises numbering
            if ($existing = Voucher::where('company_id', $companyId)->where('idempotency_key', $data['idempotency_key'])->first()) return $existing;
            if ($def[1] === 'liability_advance' && !$company->setting('advance_credit')) {
                throw ValidationException::withMessages(['kind' => 'سياسة الدفعات المقدمة غير مفعّلة. لا يُسجل رصيد دائن قبل اعتماد السياسة المحاسبية من الإدارة.']);
            }
            $threshold = $company->setting('vouchers.approval_threshold');
            $needsApproval = $threshold !== null && $threshold !== '' && (float) $data['amount'] > (float) $threshold
                && !in_array($role, ['company_admin', 'manager'], true);

            $last = (int) Voucher::where('company_id', $companyId)->where('voucher_type', $type)
                ->where('number', 'like', self::PREFIX[$type].'-%')->count();
            $number = self::PREFIX[$type].'-'.str_pad((string) ($last + 1), 6, '0', STR_PAD_LEFT);
            while (Voucher::where('company_id', $companyId)->where('voucher_type', $type)->where('number', $number)->exists()) {
                $last++; $number = self::PREFIX[$type].'-'.str_pad((string) ($last + 1), 6, '0', STR_PAD_LEFT);
            }

            $voucher = Voucher::create([
                'company_id' => $companyId, 'voucher_type' => $type, 'number' => $number, 'idempotency_key' => $data['idempotency_key'],
                // Starts as pending; post() flips it to posted after the balance checks, so the checks never count the voucher itself.
                'kind' => $data['kind'], 'treatment' => $def[1], 'status' => 'pending_approval',
                'document_source' => $data['document_source'] ?? 'manual',
                'party_name' => $data['party_name'], 'party_phone' => $data['party_phone'] ?? null, 'contact_id' => $data['contact_id'] ?? null,
                'property_id' => $data['property_id'] ?? null, 'unit_id' => $data['unit_id'] ?? null, 'lease_id' => $data['lease_id'] ?? null,
                'maintenance_ticket_id' => $data['maintenance_ticket_id'] ?? null, 'worker_id' => $data['worker_id'] ?? null,
                'brokerage_commission_id' => $data['brokerage_commission_id'] ?? null, 'security_deposit_id' => $data['security_deposit_id'] ?? null,
                'financial_account_id' => $data['financial_account_id'], 'amount' => round((float) $data['amount'], 3),
                'voucher_date' => $data['voucher_date'], 'method' => $data['method'], 'reference' => $data['reference'] ?? null,
                'coverage_from' => $data['coverage_from'] ?? null, 'coverage_to' => $data['coverage_to'] ?? null,
                'external_ref' => $data['external_ref'] ?? null,
                'description' => $data['description'], 'attachment_path' => $data['attachment_path'] ?? null, 'attachment_name' => $data['attachment_name'] ?? null,
                'cost_bearer' => $data['cost_bearer'] ?? null, 'created_by' => $user->id,
            ]);
            if (!$needsApproval) self::post($voucher, $user, false);
            return $voucher->fresh();
        });
    }

    /** Business checks re-run under row locks at posting time (create or approval). */
    private static function assertBalances(Voucher $v): void
    {
        $amount = (float) $v->amount;
        if ($v->brokerage_commission_id) {
            $c = BrokerageCommission::where('company_id', $v->company_id)->lockForUpdate()->findOrFail($v->brokerage_commission_id);
            if ($c->status === 'cancelled') throw ValidationException::withMessages(['brokerage_commission_id' => 'العمولة ملغاة.']);
            if ($v->voucher_type === 'receipt' && $amount > $c->remaining() + 0.0004) {
                throw ValidationException::withMessages(['amount' => 'المبلغ يتجاوز المتبقي من العمولة ('.number_format($c->remaining(), 3).').']);
            }
        }
        if ($v->security_deposit_id) {
            $d = SecurityDeposit::where('company_id', $v->company_id)->lockForUpdate()->findOrFail($v->security_deposit_id);
            if ($d->status === 'cancelled') throw ValidationException::withMessages(['security_deposit_id' => 'سجل التأمين ملغى.']);
            if ($d->holder !== 'company') throw ValidationException::withMessages(['security_deposit_id' => 'هذا التأمين محفوظ لدى '.(SecurityDeposit::HOLDERS[$d->holder] ?? $d->holder).'؛ لا يُقبض أو يُرد من حسابات الشركة.']);
            if ($v->voucher_type === 'receipt' && $d->received() + $amount > (float) $d->amount + 0.0004) {
                throw ValidationException::withMessages(['amount' => 'المقبوض سيتجاوز مبلغ التأمين المتفق عليه ('.number_format((float) $d->amount, 3).').']);
            }
            if ($v->voucher_type === 'disbursement' && $amount > $d->heldBalance() + 0.0004) {
                throw ValidationException::withMessages(['amount' => 'مبلغ الرد يتجاوز رصيد التأمين المحفوظ ('.number_format($d->heldBalance(), 3).').']);
            }
        }
        if ($v->kind === 'owner_payout') {
            $held = self::ownerTrustBalance((int) $v->company_id, (int) $v->contact_id);
            if ($amount > $held + 0.0004) throw ValidationException::withMessages(['amount' => 'المبلغ يتجاوز رصيد أمانات المالك المحصّلة ('.number_format($held, 3).').']);
        }
    }

    public static function ownerTrustBalance(int $companyId, int $contactId): float
    {
        $q = Voucher::where('company_id', $companyId)->where('contact_id', $contactId)->where('status', 'posted');
        $in = (float) (clone $q)->where('kind', 'owner_collection')->sum('amount');
        $out = (float) (clone $q)->where('kind', 'owner_payout')->sum('amount');
        return round($in - $out, 3);
    }

    private static function post(Voucher $v, User $user, bool $viaApproval): void
    {
        self::assertBalances($v);
        $account = FinancialAccount::where('company_id', $v->company_id)->where('is_active', true)->findOrFail($v->financial_account_id);
        InvoicePaymentPoster::assertAccountMatchesMethod($account, $v->method);
        $def = VoucherKinds::get($v->voucher_type, $v->kind, (int) $v->company_id);
        $entry = LedgerEntry::create([
            'company_id' => $v->company_id, 'financial_account_id' => $account->id, 'property_id' => $v->property_id, 'unit_id' => $v->unit_id,
            'contact_id' => $v->contact_id, 'created_by' => $user->id, 'posted_on' => $v->voucher_date->format('Y-m-d'),
            'direction' => $v->voucher_type === 'receipt' ? 'in' : 'out', 'category' => $def[2] ?? 'other', 'amount' => $v->amount,
            'voucher_number' => $v->number, 'bank_reference' => $v->reference, 'voucher_id' => $v->id,
            'description' => mb_substr(($v->voucher_type === 'receipt' ? 'سند قبض ' : 'سند صرف ').$v->number.' — '.$def[0].' — '.$v->description, 0, 2000),
        ]);
        $v->update(['status' => 'posted', 'ledger_entry_id' => $entry->id] + ($viaApproval ? ['approved_by' => $user->id, 'approved_at' => now()] : []));
        self::refreshLinks($v);
    }

    public static function approve(int $companyId, int $voucherId, User $user): Voucher
    {
        return DB::transaction(function () use ($companyId, $voucherId, $user) {
            $v = Voucher::where('company_id', $companyId)->lockForUpdate()->findOrFail($voucherId);
            if ($v->status !== 'pending_approval') throw ValidationException::withMessages(['voucher' => 'السند ليس بانتظار الاعتماد.']);
            if ((int) $v->created_by === (int) $user->id) throw ValidationException::withMessages(['voucher' => 'لا يعتمد منشئ السند سنده بنفسه.']);
            self::post($v, $user, true);
            return $v->fresh();
        });
    }

    public static function reject(int $companyId, int $voucherId, User $user, string $reason): Voucher
    {
        return DB::transaction(function () use ($companyId, $voucherId, $user, $reason) {
            $v = Voucher::where('company_id', $companyId)->lockForUpdate()->findOrFail($voucherId);
            if ($v->status !== 'pending_approval') throw ValidationException::withMessages(['voucher' => 'السند ليس بانتظار الاعتماد.']);
            $v->update(['status' => 'rejected', 'voided_by' => $user->id, 'voided_at' => now(), 'void_reason' => $reason]);
            return $v;
        });
    }

    public static function void(int $companyId, int $voucherId, User $user, string $reason): Voucher
    {
        return DB::transaction(function () use ($companyId, $voucherId, $user, $reason) {
            $v = Voucher::where('company_id', $companyId)->lockForUpdate()->findOrFail($voucherId);
            if ($v->status !== 'posted') throw ValidationException::withMessages(['reason' => 'يمكن إلغاء السندات المرحّلة فقط (هذا السند '.(Voucher::STATUS_LABELS[$v->status] ?? $v->status).').']);
            if ($v->security_deposit_id && $v->voucher_type === 'receipt') {
                $d = SecurityDeposit::where('company_id', $companyId)->lockForUpdate()->findOrFail($v->security_deposit_id);
                if ($d->received() - (float) $v->amount < $d->refunded() + $d->approvedDeductions() - 0.0004) {
                    throw ValidationException::withMessages(['reason' => 'رُدّ أو خُصم جزء من هذا التأمين؛ ألغِ سند الرد أو الخصم أولاً.']);
                }
            }
            if ($v->kind === 'owner_collection' && $v->contact_id && self::ownerTrustBalance($companyId, (int) $v->contact_id) - (float) $v->amount < -0.0004) {
                throw ValidationException::withMessages(['reason' => 'سُلّم جزء من هذه الأمانة للمالك؛ ألغِ سند التسليم أولاً.']);
            }
            $orig = LedgerEntry::where('company_id', $companyId)->findOrFail($v->ledger_entry_id);
            $rev = LedgerEntry::create([
                'company_id' => $companyId, 'financial_account_id' => $orig->financial_account_id, 'property_id' => $orig->property_id, 'unit_id' => $orig->unit_id,
                'contact_id' => $orig->contact_id, 'created_by' => $user->id, 'posted_on' => today()->toDateString(),
                'direction' => $orig->direction === 'in' ? 'out' : 'in', 'category' => $orig->category, 'amount' => $orig->amount,
                'voucher_number' => $v->number.'-REV', 'bank_reference' => $orig->bank_reference, 'voucher_id' => $v->id,
                'description' => mb_substr('إلغاء السند '.$v->number.' بقيد عكسي — '.$reason, 0, 2000),
            ]);
            $v->update(['status' => 'voided', 'reversal_ledger_entry_id' => $rev->id, 'voided_by' => $user->id, 'voided_at' => now(), 'void_reason' => $reason]);
            self::refreshLinks($v);
            return $v;
        });
    }

    private static function refreshLinks(Voucher $v): void
    {
        if ($v->brokerage_commission_id) BrokerageCommission::where('company_id', $v->company_id)->find($v->brokerage_commission_id)?->refreshStatus();
        if ($v->security_deposit_id) SecurityDeposit::where('company_id', $v->company_id)->find($v->security_deposit_id)?->refreshStatus();
    }
}
