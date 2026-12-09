<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
class AuthController extends Controller {
 public function create(){return view('auth.login');}
 public function store(Request $request){
  $credentials=$request->validate(['email'=>['required','email'],'password'=>['required','string']]);
  if (!Auth::attempt($credentials,$request->boolean('remember'))) {
   // V11-F84: failed sign-ins are recorded (e-mail hash only, never the password) for security monitoring.
   \App\Services\Audit::record('login_failed','auth',null,'محاولة دخول فاشلة · '.substr(hash('sha256',mb_strtolower($credentials['email'])),0,12).' · '.$request->ip(),null);
   throw ValidationException::withMessages(['email'=>'بيانات الدخول غير صحيحة.']);
  }
  $user=Auth::user();
  // V11-F84/F85: accounts with two-factor sign-in finish login only after a valid code.
  if($user->hasMfa()){
   Auth::logout();
   $request->session()->regenerate();
   $request->session()->put(['mfa.user_id'=>$user->id,'mfa.remember'=>$request->boolean('remember'),'mfa.expires'=>time()+300]);
   return redirect()->route('mfa.challenge');
  }
  $request->session()->regenerate();
  $user->forceFill(['last_login_at'=>now()])->save();
  return redirect()->intended($user->isPlatformOwner()?route('platform.index'):($user->role==='field_worker'?route('field.index'):route('dashboard')));
 }
 public function destroy(Request $request){Auth::logout();$request->session()->invalidate();$request->session()->regenerateToken();return redirect()->route('login');}
}
