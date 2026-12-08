<?php
namespace App\Http\Controllers;
use App\Models\{Company,User};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class PlatformController extends Controller {
 public function index(){
  // V11-F76/F81: the owner console shows companies, subscriptions, licences and aggregate counts only —
  // no tenant, contract or payment details. Operational data needs an approved support session.
  $companies=Company::query()->withCount('users')->with(['subscription.plan'])->orderByDesc('id')->paginate(15);
  $totals=['companies'=>Company::count(),'active'=>Company::where('is_active',true)->count(),'users'=>User::count()];
  $backups=app(\App\Services\BackupManager::class)->list();
  $grants=\App\Models\SupportAccessGrant::whereIn('company_id',$companies->pluck('id'))->whereIn('status',['pending','approved'])->latest('id')->get()
   ->filter(fn($g)=>$g->status==='pending'||$g->isUsable())->groupBy('company_id');
  $plans=\App\Models\Plan::where('is_active',true)->orderBy('name')->get();
  $states=$companies->getCollection()->mapWithKeys(fn($c)=>[$c->id=>\App\Support\Subscriptions::state($c)]);
  $enforcement=config('subscriptions.enforcement','off');
  return view('platform.index',compact('companies','totals','backups','grants','plans','states','enforcement'));
 }
 // V10-F07: manual full backup (platform owner only — route is super_admin-protected).
 public function runBackup(){
  $info=app(\App\Services\BackupManager::class)->runFull(auth()->id());
  Audit::record('backup','backups',0,'تشغيل نسخ احتياطي يدوي: '.$info['status'],null);
  return back()->with($info['status']==='success'?'success':'error',$info['status']==='success'?'تم إنشاء النسخة الاحتياطية بنجاح.':'فشل إنشاء النسخة — راجع سجل الخادم.');
 }
 public function downloadBackup(Request $request,string $name){
  abort_unless(preg_match('/^[A-Za-z0-9\-_]+$/',$name),404);
  $path=app(\App\Services\BackupManager::class)->filePath($name);
  abort_unless($path,404);
  // V11-F86: a full database download needs a fresh identity confirmation (password + MFA code when enabled).
  if(!\App\Http\Controllers\MfaController::recentlyConfirmed($request)){
   return redirect()->route('platform.index')->withErrors(['confirm'=>'لأمان البيانات: أكّد كلمة المرور (ورمز التحقق إن وُجد) قبل تنزيل النسخة.']);
  }
  Audit::record('backup_download','backups',0,'تنزيل نسخة احتياطية: '.$name,null);
  return response()->download($path,basename($path),['Cache-Control'=>'no-store']);
 }
 public function store(Request $request){
  $data=$request->validate([
   'name'=>['required','string','max:160'],'slug'=>['required','alpha_dash','max:100','unique:companies,slug'],
   'country_code'=>['required',Rule::in(['SA','BH'])],'city'=>['nullable','string','max:100'],
   'owner_name'=>['required','string','max:255'],'owner_email'=>['required','email','max:255','unique:users,email'],
   'owner_password'=>['required','string','min:12','confirmed'],
  ]);
  $company=DB::transaction(function()use($data){
   $company=Company::create(['name'=>$data['name'],'slug'=>$data['slug'],'country_code'=>$data['country_code'],'currency'=>$data['country_code']==='BH'?'BHD':'SAR','city'=>$data['city']??null,'is_active'=>true]);
   User::create(['company_id'=>$company->id,'name'=>$data['owner_name'],'email'=>$data['owner_email'],'password'=>$data['owner_password'],'role'=>'company_admin','is_active'=>true]);
   return $company;
  });
  Audit::record('created','companies',$company->id,'إضافة شركة جديدة',null);
  return back()->with('success','تم إنشاء الشركة وحساب مديرها بنجاح.');
 }
 public function toggle(Company $company){ $company->update(['is_active'=>!$company->is_active]);Audit::record('updated','companies',$company->id,'تغيير حالة الشركة',null);return back()->with('success','تم تحديث حالة الشركة.'); }
 /**
  * V11-F77/F78: the owner asks the customer for support access (reason, scope, duration).
  * Nothing is opened until the company's own admin approves it.
  */
 public function requestSupport(Request $request,Company $company){
  abort_unless($company->is_active,422,'الشركة متوقفة.');
  $data=$request->validate(['reason'=>['required','string','min:10','max:500'],'scope'=>['required',Rule::in(['read_only','full'])],
   'duration_minutes'=>['required','integer','min:15','max:480']]);
  abort_if(\App\Models\SupportAccessGrant::where('company_id',$company->id)->where('status','pending')->exists(),422,'يوجد طلب دعم معلق لهذه الشركة.');
  $g=\App\Models\SupportAccessGrant::create($data+['company_id'=>$company->id,'requested_by'=>auth()->id(),'status'=>'pending']);
  Audit::record('support_request','support_session',$g->id,'طلب دعم فني ('.$data['scope'].'، '.$data['duration_minutes'].' دقيقة): '.$data['reason'],$company->id);
  return back()->with('success','أُرسل طلب الدعم إلى مدير الشركة للموافقة.');
 }
 /** V11-F77/F89: entering a workspace requires an approved, unexpired grant for THAT company. */
 public function enter(Request $request,Company $company){
  abort_unless($company->is_active,422,'الشركة متوقفة.');
  $grant=\App\Models\SupportAccessGrant::where('company_id',$company->id)->where('status','approved')->where('expires_at','>',now())->latest('id')->first();
  abort_unless($grant,403,'لا توجد موافقة سارية من العميل على جلسة دعم فني. أرسل طلب دعم وانتظر موافقة مدير الشركة.');
  $request->session()->regenerate();
  $request->session()->put(['platform_company_id'=>$company->id,'support_grant_id'=>$grant->id]);
  if(!$grant->started_at)$grant->update(['started_at'=>now()]);
  Audit::record('support_start','support_session',$grant->id,'بدء جلسة دعم فني ('.$grant->scope.') حتى '.$grant->expires_at->format('Y-m-d H:i'),$company->id);
  return redirect()->route('dashboard')->with('success','جلسة دعم فني لدى '.$company->name.' ('.(\App\Models\SupportAccessGrant::scopeLabels()[$grant->scope]).') حتى '.$grant->expires_at->format('H:i').'.');
 }
 public function leave(Request $request){
  $grantId=$request->session()->get('support_grant_id');$companyId=$request->session()->get('platform_company_id');
  \App\Support\Workspace::forgetGrantCache();
  $request->session()->forget(['platform_company_id','support_grant_id']);
  if($grantId)Audit::record('support_leave','support_session',(int)$grantId,'مغادرة مالك المنصة لمساحة العميل',$companyId?(int)$companyId:null);
  return redirect()->route('platform.index')->with('success','عدت إلى لوحة مالك المنصة.');
 }
}
