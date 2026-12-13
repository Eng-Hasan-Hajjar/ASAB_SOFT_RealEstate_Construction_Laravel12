<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AssistantMessage extends Model {
 protected $table='assistant_messages';
 protected $guarded=['id'];
 protected $casts=['meta'=>'array']; // V13-AI: evidence of the answer (sources, period, method)
}
