<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V13 — the clause text frozen onto a lease at signature time. Later template changes never touch it. */
class LeaseContractSnapshot extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['clauses' => 'array', 'extra_clauses' => 'array', 'frozen_at' => 'datetime', 'legal_reviewed_on' => 'date:Y-m-d'];
    public function lease() { return $this->belongsTo(Lease::class); }
    public function freezer() { return $this->belongsTo(User::class, 'frozen_by'); }
}
