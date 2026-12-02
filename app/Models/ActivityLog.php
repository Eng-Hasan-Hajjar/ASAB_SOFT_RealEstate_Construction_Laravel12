<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ActivityLog extends Model {
 protected $table='activity_logs';
 protected $guarded=['id'];
 protected function casts():array {return ['old_values'=>'array','new_values'=>'array'];}
 public function user(){return $this->belongsTo(User::class);}
 public function company(){return $this->belongsTo(Company::class);}
}
