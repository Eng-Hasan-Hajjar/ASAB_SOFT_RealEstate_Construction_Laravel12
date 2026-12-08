<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** V11-F62/F64 — a subscription plan (package) and the optional module groups it includes. */
class Plan extends Model {
 protected $guarded=['id'];
 protected $casts=['modules'=>'array','is_active'=>'boolean','price'=>'decimal:3'];
}
