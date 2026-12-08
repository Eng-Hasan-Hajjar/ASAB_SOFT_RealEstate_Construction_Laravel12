<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** V11-F18 — one planned rent due date of a lease. Planning only: it is never a payment or a ledger entry. */
class LeaseInstallment extends Model {
 protected $guarded=['id'];
 protected $casts=['due_on'=>'date:Y-m-d','period_start'=>'date:Y-m-d','period_end'=>'date:Y-m-d','amount'=>'decimal:3'];
 public function lease(){return $this->belongsTo(Lease::class);}
 public function invoice(){return $this->belongsTo(Invoice::class);}
 public static function statusLabels():array{return ['scheduled'=>'مجدول','invoiced'=>'صدرت فاتورته','cancelled'=>'ملغى'];}
}
