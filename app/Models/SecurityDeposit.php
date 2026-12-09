<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * V13 — refundable security deposit (التأمين / الضمان). A LIABILITY, never rent income.
 * Received / refunded amounts are derived from posted vouchers; deductions require an explicit,
 * documented approval and are never created automatically from a maintenance ticket.
 */
class SecurityDeposit extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['amount' => 'decimal:3', 'refundable_on' => 'date:Y-m-d'];
    public const STATUS_LABELS = ['pending' => 'لم يُقبض بعد', 'held' => 'مقبوض لدى الشركة', 'external' => 'محفوظ لدى جهة أخرى', 'partially_refunded' => 'مردود جزئياً', 'refunded' => 'مردود بالكامل', 'settled' => 'مسوّى نهائياً', 'cancelled' => 'ملغى'];
    public const HOLDERS = ['company' => 'شركة الإدارة (حساب مخوّل)', 'owner' => 'المالك مباشرة', 'external' => 'جهة خارجية / مرجع حفظ خارجي'];

    public function contact() { return $this->belongsTo(Contact::class)->withTrashed(); }
    public function property() { return $this->belongsTo(Property::class)->withTrashed(); }
    public function unit() { return $this->belongsTo(Unit::class)->withTrashed(); }
    public function lease() { return $this->belongsTo(Lease::class); }
    public function vouchers() { return $this->hasMany(Voucher::class); }
    public function deductions() { return $this->hasMany(DepositDeduction::class); }

    public function received(): float { return round((float) $this->vouchers()->where('voucher_type', 'receipt')->where('status', 'posted')->sum('amount'), 3); }
    public function refunded(): float { return round((float) $this->vouchers()->where('voucher_type', 'disbursement')->where('status', 'posted')->sum('amount'), 3); }
    public function approvedDeductions(): float { return round((float) $this->deductions()->where('status', 'approved')->sum('amount'), 3); }
    /** Amount still owed back to the payer out of what the company actually received. */
    public function heldBalance(): float { return max(0, round($this->received() - $this->refunded() - $this->approvedDeductions(), 3)); }

    public function refreshStatus(): void
    {
        if (in_array($this->status, ['cancelled', 'settled'], true)) return;
        if ($this->holder !== 'company') { $this->update(['status' => 'external']); return; }
        $received = $this->received(); $refunded = $this->refunded(); $deducted = $this->approvedDeductions();
        $status = match (true) {
            $received <= 0.0004 => 'pending',
            $refunded <= 0.0004 && $deducted <= 0.0004 => 'held',
            $refunded + $deducted + 0.0004 >= $received => 'refunded',
            default => 'partially_refunded',
        };
        $this->update(['status' => $status]);
    }
}
