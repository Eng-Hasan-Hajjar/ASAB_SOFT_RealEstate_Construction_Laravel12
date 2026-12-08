<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** V11-F32 — a company-defined payment method. `code` is what payments.method stores. */
class PaymentMethod extends Model {
 protected $guarded=['id'];
 protected $casts=['is_active'=>'boolean','is_system'=>'boolean'];
}
