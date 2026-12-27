<?php
namespace App\Services;

use App\Models\{FinancialAccount, Invoice, LedgerEntry, Payment};
use Illuminate\Validation\ValidationException;

/**
 * V11 — the single place that turns money received into an invoice payment + its ledger posting.
 *
 * Extracted verbatim from InvoiceController::pay() so the invoice page and the Quick Receipt
 * screen share exactly one financial path (no parallel payment system). The caller MUST wrap the
 * call in DB::transaction(): the invoice row is locked for update, the remaining balance is
 * re-read under the lock, and the payment + ledger entry are written together.
 */
final class InvoicePaymentPoster
{
    /** @deprecated V11 Phase 2 — methods are per company: use App\\Support\\PaymentMethods::activeCodes(). */
    public const METHODS = ['cash', 'transfer', 'card', 'other'];

    /** Remaining balance of an invoice (3-decimal money), read from the payments table. */
    public static function remaining(Invoice $invoice): float
    {
        // Locking ("current") read: under MySQL/MariaDB REPEATABLE READ a plain SELECT inside a
        // transaction can return a snapshot taken before our row locks were granted, which let
        // parallel receipts over-allocate. A shared-lock read always sees the latest committed
        // payments. (Callers already hold the invoice row lock, so this cannot deadlock.)
        $paid = (float) Payment::where('company_id', $invoice->company_id)->where('invoice_id', $invoice->id)->sharedLock()->sum('amount');
        return round((float) $invoice->amount - $paid, 3);
    }

    /**
     * Throws a validation error when the method is not an active company payment method (V11-F32),
     * or when its required account type (cash box / bank) disagrees with the chosen account.
     */
    public static function assertAccountMatchesMethod(FinancialAccount $account, string $method, string $field = 'financial_account_id'): void
    {
        \App\Support\PaymentMethods::assertUsable((int) $account->company_id, $method, $account, $field);
    }

    /**
     * @param array{amount:float|string,paid_on:string,method:string,reference?:?string,notes?:?string,financial_account_id:int} $data
     */
    public static function post(int $companyId, int $invoiceId, array $data, ?int $quickReceiptId = null, string $amountField = 'amount'): Payment
    {
        $record = Invoice::where('company_id', $companyId)->lockForUpdate()->findOrFail($invoiceId);
        abort_if($record->status === 'void', 422, 'لا يمكن الدفع على استحقاق ملغى.');
        $remaining = self::remaining($record);
        $amount = round((float) $data['amount'], 3);
        if ($amount <= 0) throw ValidationException::withMessages([$amountField => 'المبلغ يجب أن يكون أكبر من صفر.']);
        if ($amount > $remaining) {
            throw ValidationException::withMessages([$amountField => 'المبلغ أعلى من الرصيد المتبقي ('.number_format($remaining, 3).').']);
        }
        $account = FinancialAccount::where('company_id', $companyId)->where('is_active', true)->findOrFail($data['financial_account_id']);
        self::assertAccountMatchesMethod($account, $data['method']);

        $payment = Payment::create([
            'company_id' => $companyId, 'invoice_id' => $record->id, 'amount' => $amount, 'paid_on' => $data['paid_on'],
            'method' => $data['method'], 'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null,
            'created_by' => auth()->id(), 'quick_receipt_id' => $quickReceiptId,
        ]);
        $lease = $record->lease;
        LedgerEntry::create([
            'company_id' => $companyId, 'financial_account_id' => $account->id, 'property_id' => $lease?->unit?->property_id,
            'unit_id' => $lease?->unit_id, 'contact_id' => $record->contact_id, 'invoice_id' => $record->id,
            'source_payment_id' => $payment->id, 'created_by' => auth()->id(), 'posted_on' => $data['paid_on'],
            'direction' => 'in', 'category' => $lease ? 'rent' : 'general', 'amount' => $amount,
            'bank_reference' => $data['reference'] ?? null, 'description' => 'تحصيل استحقاق إيجار '.$record->number,
        ]);
        $due = round($remaining - $amount, 3);
        $record->update(['status' => $due <= 0.0001 ? 'paid' : 'partially_paid']);
        return $payment;
    }
}
