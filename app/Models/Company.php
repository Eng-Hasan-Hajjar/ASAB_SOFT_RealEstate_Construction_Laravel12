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
  $rel=ltrim((string)$this->logo_path,'/');
  if($rel===''||str_contains($rel,'..'))return null;
  $candidates=[public_path($rel),storage_path('app/'.$rel),\Illuminate\Support\Facades\Storage::disk('local')->path($rel)];
  foreach($candidates as $path){if(is_file($path)&&is_readable($path))return $path;}
  return null;
 }
 /** Base64 data URI so mPDF never fails on local paths containing spaces/backslashes. */
 public function documentLogoDataUri():?string {
  $path=$this->documentLogoPath()?:public_path('assets/images/icon-192.png');
  if(!is_file($path))return null;
  $ext=strtolower(pathinfo($path,PATHINFO_EXTENSION));
  $mime=['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp'][$ext]??'image/png';
  return 'data:'.$mime.';base64,'.base64_encode((string)file_get_contents($path));
 }
 public function documentFooterText():string {
  $name=trim((string)$this->name);
  return 'هذا المستند صادر إلكترونياً عن '.$name.' ويُحفظ ضمن سجلاتها المالية المعتمدة.'.($this->phone?' للاستفسار: '.$this->phone:'');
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
