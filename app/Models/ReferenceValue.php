<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** V11-F34 — a company-defined extra option for an extendable dropdown (see App\Support\ReferenceLists). */
class ReferenceValue extends Model {
 protected $guarded=['id'];
 protected $casts=['is_active'=>'boolean'];
}
