<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** V11-F68 — append-only history of a company's subscription. */
class SubscriptionEvent extends Model {
 public const UPDATED_AT=null;
 protected $guarded=['id'];
 protected $casts=['from_ends_on'=>'date:Y-m-d','to_ends_on'=>'date:Y-m-d','created_at'=>'datetime'];
 public function user(){return $this->belongsTo(User::class);}
}
