<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinancialHandoverItem extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['voucher_date' => 'date:Y-m-d', 'amount' => 'decimal:3'];

    public function batch() { return $this->belongsTo(FinancialHandoverBatch::class, 'batch_id'); }
    public function voucher() { return $this->belongsTo(Voucher::class); }
}
