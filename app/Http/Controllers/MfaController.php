<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * V11-F84/F85 — two-factor sign-in (TOTP + single-use recovery codes) for any account, required for the
 * platform owner when ASAB_ENFORCE_OWNER_MFA=true. A used code cannot be replayed (per-user step cache).
 */
class MfaController extends Controller
{
    // ---- second step of login ---------------------------------------------------------------
    public function challenge(Request $request)
    {
        abort_unless($this->pending($request), 404);
        return view('auth.mfa');
    }

    public function verify(Request $request)
    {
        $user = $this->pending($request);
        if (!$user) return redirect()->route('login')->withErrors(['email' => 'انتهت مهلة خطوة التحقق. سجّل الدخول من جديد.']);
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        if (!$this->checkCode($user, $data['code'])) {
            Audit::record('mfa_failed', 'users', $user->id, 'رمز تحقق ثنائي غير صحيح', $user->company_id);
            return back()->withErrors(['code' => 'الرمز غير صحيح أو مستخدم سابقاً.']);
        }
        $remember = (bool) $request->session()->pull('mfa.remember', false);
        $request->session()->forget(['mfa.user_id', 'mfa.expires']);
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        Audit::record('login', 'users', $user->id, 'تسجيل دخول بتحقق ثنائي', $user->company_id);
        return redirect()->intended($user->isPlatformOwner() ? route('platform.index') : ($user->role === 'field_worker' ? route('field.index') : route('dashboard')));
    }

    private function pending(Request $request): ?User
    {
        if (!$request->session()->has('mfa.user_id') || $request->session()->get('mfa.expires', 0) < time()) return null;
        return User::where('is_active', true)->find($request->session()->get('mfa.user_id'));
    }

    /** TOTP (no replay) or a single-use recovery code. */
    public static function checkCode(User $user, string $code): bool
    {
        if (!$user->hasMfa()) return false;
        $step = Totp::verify($user->mfa_secret, $code);
        if ($step !== null) {
            $key = 'mfa-used:'.$user->id.':'.$step;
            if (Cache::has($key)) return false;
            Cache::put($key, true, 120);
            return true;
        }
        $codes = $user->mfa_recovery_codes ?? [];
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        foreach ($codes as $i => $hash) {
            if (Hash::check($normalized, $hash)) {
                unset($codes[$i]);
                $user->forceFill(['mfa_recovery_codes' => array_values($codes)])->save();
                Audit::record('mfa_recovery_used', 'users', $user->id, 'استخدام رمز استرداد (متبقٍ '.count($codes).')', $user->company_id);
                return true;
            }
        }
        return false;
    }

    // ---- enrolment from the profile --------------------------------------------------------
    public function setup(Request $request)
    {
        $user = $request->user();
        if (!$user->hasMfa() && !$request->session()->has('mfa.setup_secret')) $request->session()->put('mfa.setup_secret', Totp::generateSecret());
        $secret = $request->session()->get('mfa.setup_secret');
        return view('settings.mfa', ['user' => $user, 'secret' => $secret, 'uri' => $secret ? Totp::uri($secret, $user->email) : null,
            'recovery' => $request->session()->pull('mfa.recovery_plain')]);
    }

    public function enable(Request $request)
    {
        $user = $request->user();
        $secret = $request->session()->get('mfa.setup_secret');
        abort_if($user->hasMfa() || !$secret, 422);
        $data = $request->validate(['code' => ['required', 'string', 'max:12'], 'current_password' => ['required', 'current_password']]);
        if (Totp::verify($secret, $data['code']) === null) return back()->withErrors(['code' => 'الرمز غير صحيح. تأكد من وقت الجهاز وأعد المحاولة.']);
        $plain = collect(range(1, 8))->map(fn () => strtoupper(Str::random(5).'-'.Str::random(5)))->all();
        $user->forceFill(['mfa_secret' => $secret, 'mfa_enabled_at' => now(),
            'mfa_recovery_codes' => array_map(fn ($c) => Hash::make(str_replace('-', '', $c)), $plain)])->save();
        $request->session()->forget('mfa.setup_secret');
        $request->session()->flash('mfa.recovery_plain', $plain);
        Audit::record('mfa_enabled', 'users', $user->id, 'تفعيل التحقق الثنائي', $user->company_id);
        return redirect()->route('mfa.setup')->with('success', 'تم تفعيل التحقق الثنائي. احفظ رموز الاسترداد الآن؛ لن تظهر مرة أخرى.');
    }

    public function disable(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasMfa(), 422);
        $data = $request->validate(['code' => ['required', 'string', 'max:32'], 'current_password' => ['required', 'current_password']]);
        abort_if($user->isPlatformOwner() && config('asab.enforce_owner_mfa'), 422, 'التحقق الثنائي إلزامي لمالك المنصة ولا يمكن تعطيله.');
        if (!self::checkCode($user, $data['code'])) return back()->withErrors(['code' => 'الرمز غير صحيح.']);
        $user->forceFill(['mfa_secret' => null, 'mfa_enabled_at' => null, 'mfa_recovery_codes' => null])->save();
        Audit::record('mfa_disabled', 'users', $user->id, 'تعطيل التحقق الثنائي', $user->company_id);
        return redirect()->route('mfa.setup')->with('success', 'تم تعطيل التحقق الثنائي.');
    }

    // ---- step-up confirmation for sensitive owner actions (backup downloads) -----------------
    public function confirm(Request $request)
    {
        $user = $request->user();
        $rules = ['current_password' => ['required', 'current_password']];
        if ($user->hasMfa()) $rules['code'] = ['required', 'string', 'max:32'];
        $data = $request->validate($rules);
        if ($user->hasMfa() && !self::checkCode($user, $data['code'])) return back()->withErrors(['code' => 'رمز التحقق غير صحيح.']);
        $request->session()->put('sensitive_confirmed_at', time());
        Audit::record('sensitive_confirmed', 'users', $user->id, 'تأكيد هوية لعملية حساسة', null);
        return back()->with('success', 'تم التأكيد. يمكنك تنزيل النسخ خلال 10 دقائق.');
    }

    public static function recentlyConfirmed(Request $request): bool
    {
        return (int) $request->session()->get('sensitive_confirmed_at', 0) > time() - 600;
    }
}
