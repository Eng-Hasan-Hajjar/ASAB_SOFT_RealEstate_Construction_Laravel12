<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MaintenanceTicket extends Model {
 protected $table='maintenance_tickets';
 protected $guarded=['id'];
 public function property() {return $this->belongsTo(Property::class);}
 public function unit() {return $this->belongsTo(Unit::class);}
 public function assignee() {return $this->belongsTo(User::class,'assigned_to');}
 public function contact() {return $this->belongsTo(Contact::class);}
 public function lease() {return $this->belongsTo(Lease::class);}
 public function events() {return $this->hasMany(MaintenanceTicketEvent::class)->orderBy('id');}
 public const OPEN_STATUSES=['open','in_progress','waiting'];
 public static function statusLabels():array{return ['open'=>'جديد','in_progress'=>'قيد المعالجة','waiting'=>'بانتظار طرف آخر','resolved'=>'مكتمل','closed'=>'مغلق'];}
 protected $casts=['is_billable'=>'boolean','closed_at'=>'datetime'];
}
