<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Operational maintenance cost line linked to a maintenance ticket. Never posts to the ledger by itself. */
class MaintenanceCostLine extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['work_date' => 'date:Y-m-d', 'material_cost' => 'decimal:3', 'labor_cost' => 'decimal:3', 'quantity' => 'decimal:3', 'unit_price' => 'decimal:3', 'total_cost' => 'decimal:3'];

    public const DESCRIPTION_SUGGESTIONS = ['تغيير شطاف', 'إصلاح الإنارة', 'أعمال النجارة', 'إصلاح تسرب المياه'];

    public function ticket() { return $this->belongsTo(MaintenanceTicket::class, 'maintenance_ticket_id'); }
    public function property() { return $this->belongsTo(Property::class); }
    public function unit() { return $this->belongsTo(Unit::class); }
    public function worker() { return $this->belongsTo(Worker::class); }
    public function voucher() { return $this->belongsTo(Voucher::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}
