<?php
namespace App\Http\Middleware;
use App\Models\{Company,SupportAccessGrant};
use App\Services\Audit;
use App\Support\Workspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
class EnsureAccountActive {
 public function handle(Request $request,Closure $next):Response {
  $user=$request->user();
  if (!$user || !$user->is_active || ($user->role !== 'super_admin' && (!$user->company || !$user->company->is_active))) {
   auth()->logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
   return redirect()->route('login')->withErrors(['email'=>'الحساب غير مفعّل. تواصل مع إدارة المنصة.']);
  }
  // V11-F85: optional mandatory MFA for the platform owner (ASAB_ENFORCE_OWNER_MFA=true).
  if ($user->isPlatformOwner() && config('asab.enforce_owner_mfa') && !$user->hasMfa() && !$request->routeIs('mfa.*','logout','profile.*')) {
   return redirect()->route('mfa.setup')->withErrors(['code'=>'التحقق الثنائي إلزامي لحساب مالك المنصة. فعّله للمتابعة.']);
  }
  // V11-F77–F80/F89: a platform-owner support session is valid only while the customer's grant is.
  if ($user->isPlatformOwner() && $request->session()->has('platform_company_id')) {
   $company=Company::find($request->session()->get('platform_company_id'));
   $grant=Workspace::grant();
   if (!$company || !$company->is_active || !$grant) {
    $stale=SupportAccessGrant::find($request->session()->get('support_grant_id'));
    if ($stale && $stale->status==='approved' && $stale->expires_at && $stale->expires_at->isPast()) $stale->update(['status'=>'expired','ended_at'=>now()]);
    Workspace::forgetGrantCache();
    $request->session()->forget(['platform_company_id','support_grant_id']);
    if ($stale) Audit::record('support_end','support_session',$stale->id,'إنهاء تلقائي لجلسة الدعم: انتهت المدة أو سُحبت الموافقة',$stale->company_id);
    if (!$request->routeIs('platform.*','logout')) {
     if ($request->expectsJson()) abort(403,'انتهت صلاحية جلسة الدعم الفني.');
     return redirect()->route('platform.index')->withErrors(['support'=>'انتهت صلاحية جلسة الدعم الفني أو سحب العميل موافقته.']);
    }
   } else {
    $write=!in_array($request->method(),['GET','HEAD','OPTIONS'],true);
    if ($grant->scope==='read_only' && $write && !$request->routeIs('platform.leave','logout')) abort(403,'جلسة الدعم الفني للقراءة فقط وفق موافقة العميل.');
    // Platform-wide functions are not part of a customer support session (e.g. backup downloads).
    if ($request->routeIs('platform.backups.*')) abort(403,'لا تتاح النسخ الاحتياطية من داخل جلسة دعم فني. غادر مساحة العميل أولاً.');
    // Every request made inside the customer's workspace is recorded (route + method only, no payload).
    Audit::record($write?'support_action':'support_view','support_session',$grant->id,
     $request->method().' '.($request->route()?->getName() ?? $request->path()),$company->id);
   }
  }
  return $next($request);
 }
}
