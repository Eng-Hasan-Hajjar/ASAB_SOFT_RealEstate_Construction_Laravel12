<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** V11-F28 — append-only activity line of a maintenance ticket. */
class MaintenanceTicketEvent extends Model {
 public const UPDATED_AT=null;
 protected $guarded=['id'];
 protected $casts=['created_at'=>'datetime'];
 public function user(){return $this->belongsTo(User::class);}
}
