<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/**
 * V11-F77–F80/F89 — a customer-approved, time-boxed, scoped permission for the platform owner to open
 * one company's workspace. Without an approved, unexpired, unrevoked grant there is no access.
 */
class SupportAccessGrant extends Model {
 protected $guarded=['id'];
 protected $casts=['decided_at'=>'datetime','expires_at'=>'datetime','started_at'=>'datetime','ended_at'=>'datetime'];
 public function company(){return $this->belongsTo(Company::class);}
 public function requester(){return $this->belongsTo(User::class,'requested_by');}
 public function decider(){return $this->belongsTo(User::class,'decided_by');}
 public function isUsable():bool{return $this->status==='approved' && $this->expires_at && $this->expires_at->isFuture();}
 public static function statusLabels():array{return ['pending'=>'بانتظار موافقة العميل','approved'=>'موافق عليه','denied'=>'مرفوض','revoked'=>'سحب العميل الموافقة','expired'=>'انتهت المدة','ended'=>'أُنهي'];}
 public static function scopeLabels():array{return ['read_only'=>'قراءة فقط','full'=>'قراءة وتعديل'];}
}
