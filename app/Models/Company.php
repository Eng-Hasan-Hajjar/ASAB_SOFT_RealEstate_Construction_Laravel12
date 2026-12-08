<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Company extends Model {
 protected $guarded=['id']; protected function casts():array {return ['is_active'=>'boolean','settings'=>'array'];}
 public function users():HasMany {return $this->hasMany(User::class);}
 public function getCurrencySymbolAttribute():string {return $this->currency==='BHD'?'د.ب':'ر.س';}
 public function money($amount):string {return number_format((float)$amount,$this->currency==='BHD'?3:2).' '.$this->currency_symbol;}
 /** V10-F03: absolute path of the company logo for printed documents (null when not set / missing). */
 public function documentLogoPath():?string {
  if(!$this->logo_path)return null;
  $path=public_path($this->logo_path);
  return is_file($path)?$path:(is_file(storage_path('app/'.$this->logo_path))?storage_path('app/'.$this->logo_path):null);
 }
 // ---- V11 Phase 2 settings ------------------------------------------------------------
 /** Defaults keep the current behaviour: optional modules stay ON, public maintenance portal and advance credit OFF. */
 public const SETTING_DEFAULTS=['modules'=>['construction'=>true,'crm'=>true],'lease_alert_days'=>45,'maintenance_portal'=>false,'advance_credit'=>false];
 public function setting(string $key,$default=null){return data_get($this->settings??[],$key,data_get(self::SETTING_DEFAULTS,$key,$default));}
 public function moduleEnabled(string $group):bool{return (bool)$this->setting('modules.'.$group,true);}
 public function putSettings(array $values):void{$s=$this->settings??[];foreach($values as $k=>$v)data_set($s,$k,$v);$this->settings=$s;$this->save();}
 public function paymentMethods():HasMany{return $this->hasMany(PaymentMethod::class);}
 public function subscription(){return $this->hasOne(CompanySubscription::class);}
 public function supportGrants(){return $this->hasMany(SupportAccessGrant::class);}
}
