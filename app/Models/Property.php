<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Property extends Model {
 use SoftDeletes; // V10-F04: administrative records move to the recycle bin, never vanish.
 protected $table='properties';
 protected $guarded=['id'];
 protected function casts():array {return ['is_published'=>'boolean','is_featured'=>'boolean','published_at'=>'datetime'];}
 public function media(){return $this->hasMany(PropertyMedia::class)->orderBy('sort_order')->orderBy('id');}
 public function cover(){return $this->hasOne(PropertyMedia::class)->where('is_cover',true);}
 public function inquiries(){return $this->hasMany(PropertyInquiry::class);}
 public function company(){return $this->belongsTo(Company::class);}
 public function units() {return $this->hasMany(Unit::class);}
 public function meters(){return $this->hasMany(Meter::class);}
 public function deletedBy(){return $this->belongsTo(User::class,'deleted_by');}
 // V13 — guards/workers history, maintenance and direct vouchers of the property.
 public function workerAssignments(){return $this->hasMany(WorkerAssignment::class)->orderByDesc('starts_on');}
 public function activeWorkerAssignments(){return $this->hasMany(WorkerAssignment::class)->whereNull('ends_on');}
 public function tickets(){return $this->hasMany(MaintenanceTicket::class);}
 public function vouchers(){return $this->hasMany(Voucher::class);}
 public function owner(){return $this->belongsTo(Contact::class,'owner_contact_id');}
}
