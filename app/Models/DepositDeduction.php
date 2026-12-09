<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V13 — a documented, explicitly approved deduction from a security deposit (never automatic). */
class DepositDeduction extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['amount' => 'decimal:3', 'decided_at' => 'datetime'];
    public const STATUS_LABELS = ['proposed' => 'مقترح بانتظار القرار', 'approved' => 'معتمد', 'rejected' => 'مرفوض'];
    public function deposit() { return $this->belongsTo(SecurityDeposit::class, 'security_deposit_id'); }
    public function ticket() { return $this->belongsTo(MaintenanceTicket::class, 'maintenance_ticket_id'); }
    public function proposer() { return $this->belongsTo(User::class, 'proposed_by'); }
    public function decider() { return $this->belongsTo(User::class, 'decided_by'); }
}
