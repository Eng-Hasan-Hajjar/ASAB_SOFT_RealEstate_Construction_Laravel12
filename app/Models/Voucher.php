<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * V13 — direct receipt / disbursement voucher (سند قبض مباشر / سند صرف).
 * Financial record: never deleted. Posting creates exactly one ledger entry; voiding adds one
 * reversing entry. Rent against dues still goes through QuickReceipt + InvoicePaymentPoster.
 */
class Voucher extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['voucher_date' => 'date:Y-m-d', 'coverage_from' => 'date:Y-m-d', 'coverage_to' => 'date:Y-m-d', 'amount' => 'decimal:3', 'approved_at' => 'datetime', 'voided_at' => 'datetime'];

    public const STATUS_LABELS = ['pending_approval' => 'بانتظار الاعتماد', 'posted' => 'مرحّل', 'voided' => 'ملغى بقيد عكسي', 'rejected' => 'مرفوض'];
    public const TYPE_LABELS = ['receipt' => 'سند قبض', 'disbursement' => 'سند صرف'];

    public function account() { return $this->belongsTo(FinancialAccount::class, 'financial_account_id'); }
    public function contact() { return $this->belongsTo(Contact::class)->withTrashed(); }
    public function property() { return $this->belongsTo(Property::class)->withTrashed(); }
    public function unit() { return $this->belongsTo(Unit::class)->withTrashed(); }
    public function lease() { return $this->belongsTo(Lease::class); }
    public function ticket() { return $this->belongsTo(MaintenanceTicket::class, 'maintenance_ticket_id'); }
    public function worker() { return $this->belongsTo(Worker::class); }
    public function commission() { return $this->belongsTo(BrokerageCommission::class, 'brokerage_commission_id'); }
    public function deposit() { return $this->belongsTo(SecurityDeposit::class, 'security_deposit_id'); }
    public function ledgerEntry() { return $this->belongsTo(LedgerEntry::class, 'ledger_entry_id'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
    public function voider() { return $this->belongsTo(User::class, 'voided_by'); }

    public function isPosted(): bool { return $this->status === 'posted'; }
    public function isVoided(): bool { return $this->status === 'voided'; }
    public function kindLabel(): string { return \App\Support\VoucherKinds::label($this->voucher_type, $this->kind, (int) $this->company_id); }
    public function locationLabel(): string
    {
        if ($this->unit) return ($this->property?->name ?? '').' / '.$this->unit->code;
        if ($this->property) return $this->property->name.' (أجزاء مشتركة / عام العقار)';
        return 'عام على مستوى الشركة';
    }
}
