<?php
namespace App\Services;
use App\Models\ActivityLog;
use App\Support\Workspace;
use Illuminate\Support\Facades\Auth;
class Audit {
 // Never written to the audit trail, regardless of what the caller passes in.
 private const SENSITIVE_KEYS=['password','remember_token','token','secret','api_key','_token'];
 public static function record(string $action,string $entity,?int $id,string $summary,?int $companyId=null,?array $old=null,?array $new=null):void {
  ActivityLog::create([
   'company_id'=>$companyId??Workspace::companyId(),
   'user_id'=>Auth::id(),
   'action'=>$action,
   'entity_type'=>$entity,
   'entity_id'=>$id,
   'summary'=>mb_substr($summary,0,240),
   'old_values'=>$old!==null?self::sanitize($old):null,
   'new_values'=>$new!==null?self::sanitize($new):null,
  ]);
 }
 /** Keep the audit payload small and free of secrets. */
 private static function sanitize(array $values):array {
  $clean=[];
  foreach($values as $key=>$value){
   $key=(string)$key;
   foreach(self::SENSITIVE_KEYS as $sensitive){if(str_contains(mb_strtolower($key),$sensitive))continue 2;}
   if($value instanceof \DateTimeInterface)$value=$value->format('Y-m-d H:i:s');
   elseif(is_bool($value))$value=$value?1:0;
   elseif(is_object($value))continue;
   if(is_string($value)&&mb_strlen($value)>500)$value=mb_substr($value,0,500).'…';
   $clean[$key]=$value;
  }
  return $clean;
 }
 /** Field-level diff between two attribute snapshots (only changed keys). */
 public static function diff(array $before,array $after):array {
  $old=[];$new=[];
  foreach($after as $key=>$value){
   if(!array_key_exists($key,$before)||$before[$key]!=$value){$old[$key]=$before[$key]??null;$new[$key]=$value;}
  }
  return [$old,$new];
 }
}
