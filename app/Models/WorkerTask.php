<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V13 — dated task for a guard / technician / cleaner (no financial effect). */
class WorkerTask extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['due_on' => 'date:Y-m-d', 'completed_at' => 'datetime'];
    public const STATUS_LABELS = ['pending' => 'بانتظار التنفيذ', 'in_progress' => 'قيد التنفيذ', 'done' => 'منجزة', 'cancelled' => 'ملغاة'];
    public const TYPES = ['general' => 'عامة', 'cleaning' => 'نظافة', 'inspection' => 'جولة تفقد', 'security' => 'حراسة وسلامة', 'maintenance' => 'صيانة'];
    public const PRIORITIES = ['low' => 'منخفضة', 'medium' => 'متوسطة', 'high' => 'عالية', 'urgent' => 'عاجلة'];
    public function worker() { return $this->belongsTo(Worker::class); }
    public function property() { return $this->belongsTo(Property::class)->withTrashed(); }
    public function unit() { return $this->belongsTo(Unit::class)->withTrashed(); }
    public function ticket() { return $this->belongsTo(MaintenanceTicket::class, 'maintenance_ticket_id'); }
    public function completer() { return $this->belongsTo(User::class, 'completed_by'); }
    public function isOverdue(): bool { return in_array($this->status, ['pending', 'in_progress'], true) && $this->due_on && $this->due_on->toDateString() < today()->toDateString(); }
}
