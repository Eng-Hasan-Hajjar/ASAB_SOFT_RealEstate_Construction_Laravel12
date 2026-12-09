<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Lease extends Model
{
    protected $guarded = ['id'];

    public function unit() { return $this->belongsTo(Unit::class); }
    public function contact() { return $this->belongsTo(Contact::class); }
    public function invoices() { return $this->hasMany(Invoice::class); }
    public function installments() { return $this->hasMany(LeaseInstallment::class)->orderBy('sequence'); }
    public function renewedFrom() { return $this->belongsTo(Lease::class, 'renewed_from_id'); }
    // V13: commission, deposit and direct vouchers stay SEPARATE from rent; frozen clauses; Ejar reference.
    public function commissions() { return $this->hasMany(BrokerageCommission::class); }
    public function securityDeposits() { return $this->hasMany(SecurityDeposit::class); }
    public function vouchers() { return $this->hasMany(Voucher::class); }
    public function contractSnapshot() { return $this->hasOne(LeaseContractSnapshot::class); }
    public function owner() { return $this->belongsTo(Contact::class, 'owner_contact_id'); }
    public const CAPACITIES = ['owner' => 'الشركة مالكة / مؤجرة', 'manager' => 'الشركة مدير أملاك لحساب مالك', 'broker' => 'الشركة وسيط فقط'];
    public const EJAR_STATUSES = ['not_registered' => 'غير موثق في إيجار', 'registered' => 'موثق في إيجار (مرجع مُدخل)', 'expired' => 'منتهٍ', 'cancelled' => 'ملغى'];

    /** V11-F20: alert state for an approved lease — expiring soon, or past its end date and still not closed. */
    public function alertState(int $days = 45): ?string
    {
        if ($this->status !== 'active') return null;
        $today = today()->toDateString();
        if ($this->ends_on < $today) return 'expired_open';
        if ($this->ends_on <= today()->addDays($days)->toDateString()) return 'expiring';
        return null;
    }

    public function scopeCurrent(Builder $query, ?string $date = null): Builder
    {
        $date ??= today()->toDateString();
        return $query->where('status', 'active')->where('starts_on', '<=', $date)->where('ends_on', '>=', $date);
    }

    public function getEffectiveStatusAttribute(): string
    {
        if ($this->status !== 'active') return $this->status;
        $date = today()->toDateString();
        return $this->ends_on < $date ? 'ended' : ($this->starts_on > $date ? 'upcoming' : 'active');
    }
}
