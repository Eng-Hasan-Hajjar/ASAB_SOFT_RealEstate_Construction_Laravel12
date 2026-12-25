<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Operational document handover batch to the external accountant. Never creates ledger postings. */
class FinancialHandoverBatch extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['handover_date' => 'date:Y-m-d', 'confirmed_at' => 'datetime'];

    public const STATUS_LABELS = ['prepared' => 'دفعة محضّرة', 'confirmed' => 'تسليم مؤكد'];

    public function company() { return $this->belongsTo(Company::class); }
    public function items() { return $this->hasMany(FinancialHandoverItem::class, 'batch_id')->orderBy('id'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function confirmer() { return $this->belongsTo(User::class, 'confirmed_by'); }

    public function totals(): array
    {
        $rows = $this->relationLoaded('items') ? $this->getRelation('items') : $this->items()->get();
        $totals = ['receipt' => 0.0, 'disbursement' => 0.0, 'net' => 0.0, 'count' => $rows->count(), 'currency' => $this->currency];
        foreach ($rows as $r) {
            if ($r->voucher_type === 'receipt') $totals['receipt'] = round($totals['receipt'] + (float) $r->amount, 3);
            elseif ($r->voucher_type === 'disbursement') $totals['disbursement'] = round($totals['disbursement'] + (float) $r->amount, 3);
        }
        $totals['net'] = round($totals['receipt'] - $totals['disbursement'], 3);
        return $totals;
    }
}
