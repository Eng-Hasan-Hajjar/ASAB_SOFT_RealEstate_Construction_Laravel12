<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V13 — dated assignment of a worker to a property (history kept: changing the guard ends, never deletes). */
class WorkerAssignment extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
    public const ROLES = ['primary_guard' => 'حارس أساسي', 'backup_guard' => 'حارس بديل', 'technician' => 'فني مسؤول', 'cleaner' => 'نظافة',
        'supervisor' => 'مشرف', 'property_manager' => 'مدير العقار'];
    public function worker() { return $this->belongsTo(Worker::class); }
    public function property() { return $this->belongsTo(Property::class)->withTrashed(); }
    public function unit() { return $this->belongsTo(Unit::class)->withTrashed(); }
    public function isActive(): bool { return $this->ends_on === null || $this->ends_on->toDateString() >= today()->toDateString(); }
}
