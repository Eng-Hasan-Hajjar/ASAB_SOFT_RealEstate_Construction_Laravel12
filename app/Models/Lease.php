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
