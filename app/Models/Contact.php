<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Contact extends Model {
 use SoftDeletes; // V10-F04: tenants/owners are restorable from the recycle bin.
 protected function casts():array {return ['identity_reference'=>'encrypted'];}
 protected $table='contacts';
 protected $guarded=['id'];
 public function leases(){return $this->hasMany(Lease::class);}
 public function invoices(){return $this->hasMany(Invoice::class);}
 public function rentalHistory(){return $this->hasMany(AsabRentalHistory::class);}
 public function activeLeases(){return $this->hasMany(Lease::class)->current();}
 public function deletedBy(){return $this->belongsTo(User::class,'deleted_by');}
}
