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
 // V13: executor (technician/worker) and responsible person (guard/supervisor) may be staff without a login.
 public function worker() {return $this->belongsTo(Worker::class);}
 public function responsibleWorker() {return $this->belongsTo(Worker::class,'responsible_worker_id');}
 public function attachments() {return $this->hasMany(MaintenanceTicketAttachment::class)->orderBy('id');}
 public function vouchers() {return $this->hasMany(Voucher::class,'maintenance_ticket_id');}
 public function tasks() {return $this->hasMany(WorkerTask::class,'maintenance_ticket_id');}
 /** Actual cost = posted disbursement vouchers linked to the ticket (single source, never typed twice). */
 public function actualCost():float {return round((float)$this->vouchers()->where('voucher_type','disbursement')->where('status','posted')->sum('amount'),3);}
 // V13 workflow: new → under review → assigned → in progress → done/closed (+ cancelled). Legacy values stay valid.
 public const OPEN_STATUSES=['open','under_review','assigned','in_progress','waiting'];
 public static function statusLabels():array{return ['open'=>'جديد','under_review'=>'قيد المراجعة','assigned'=>'مُسند','in_progress'=>'قيد التنفيذ','waiting'=>'بانتظار طرف آخر','resolved'=>'منجز','closed'=>'مغلق','cancelled'=>'ملغى'];}
 public const SOURCES=['tenant'=>'مستأجر','guard'=>'حارس','staff'=>'موظف','manager'=>'مدير','phone_call'=>'اتصال هاتفي','whatsapp_future'=>'وكيل واتساب (مستقبلاً)','phone_portal'=>'بوابة الجوال'];
 public const CATEGORIES=['plumbing'=>'سباكة','electrical'=>'كهرباء','ac'=>'تكييف','carpentry'=>'نجارة','painting'=>'دهان','cleaning'=>'نظافة','elevator'=>'مصاعد','safety'=>'سلامة','general'=>'عام'];
 public const COST_BEARERS=['company'=>'شركة الإدارة','owner'=>'المالك','tenant'=>'المستأجر (باتفاق موثق فقط)'];
 protected $casts=['is_billable'=>'boolean','closed_at'=>'datetime','scheduled_on'=>'date:Y-m-d','estimated_cost'=>'decimal:3'];
}
