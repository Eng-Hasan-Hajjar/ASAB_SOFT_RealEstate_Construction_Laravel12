<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** V11-F64–F68/F90 — one company's subscription. Expiry (dates) is kept separate from administrative suspension (status). */
class CompanySubscription extends Model {
 protected $guarded=['id'];
 protected $casts=['starts_on'=>'date:Y-m-d','ends_on'=>'date:Y-m-d'];
 public function plan(){return $this->belongsTo(Plan::class);}
 public function company(){return $this->belongsTo(Company::class);}
}
