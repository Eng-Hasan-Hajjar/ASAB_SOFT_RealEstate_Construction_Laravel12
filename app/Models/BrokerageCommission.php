<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V13 — brokerage commission (السعي). Kept apart from lease rent and invoices; paid amount comes from posted vouchers. */
class BrokerageCommission extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['amount' => 'decimal:3', 'percent' => 'decimal:3', 'base_amount' => 'decimal:3', 'due_on' => 'date:Y-m-d', 'cancelled_at' => 'datetime'];
    public const STATUS_LABELS = ['due' => 'مستحق', 'partial' => 'مدفوع جزئياً', 'paid' => 'مدفوع', 'cancelled' => 'ملغى'];
    public const PAYER_ROLES = ['tenant' => 'المستأجر', 'owner' => 'المالك', 'buyer' => 'المشتري', 'other' => 'طرف آخر'];

    public function contact() { return $this->belongsTo(Contact::class)->withTrashed(); }
    public function property() { return $this->belongsTo(Property::class)->withTrashed(); }
    public function unit() { return $this->belongsTo(Unit::class)->withTrashed(); }
    public function lease() { return $this->belongsTo(Lease::class); }
    public function vouchers() { return $this->hasMany(Voucher::class); }

    public function paidAmount(): float
    {
        return round((float) $this->vouchers()->where('voucher_type', 'receipt')->where('status', 'posted')->sum('amount'), 3);
    }
    public function remaining(): float { return max(0, round((float) $this->amount - $this->paidAmount(), 3)); }

    /** Recompute status from posted vouchers (called inside the posting/void transaction). */
    public function refreshStatus(): void
    {
        if ($this->status === 'cancelled') return;
        $paid = $this->paidAmount();
        $this->update(['status' => $paid <= 0.0004 ? 'due' : ($paid + 0.0004 >= (float) $this->amount ? 'paid' : 'partial')]);
    }
}
