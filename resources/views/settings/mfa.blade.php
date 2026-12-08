@extends('layouts.app')
@section('title','التحقق الثنائي')
@section('content')
<div class="page-heading"><div><span class="eyebrow">TWO-FACTOR SIGN-IN</span><h1>التحقق الثنائي (MFA)</h1>
<p>يضيف رمزاً متغيراً من تطبيق مصادقة على جوالك إلى كلمة المرور. موصى به بشدة لمالك المنصة ومديري الشركات.</p></div>
<a class="btn btn-outline" href="{{ route('profile.edit') }}">ملفي</a></div>
<section class="panel narrow-panel">
@if($recovery)
 <div class="flash success" role="status"><b>رموز الاسترداد — احفظها الآن في مكان آمن، لن تظهر مرة أخرى:</b>
  <pre dir="ltr" style="margin:8px 0 0;font-size:15px">{{ implode("\n",$recovery) }}</pre></div>
@endif
@if($user->hasMfa())
 <p>✅ مفعّل منذ {{ $user->mfa_enabled_at->format('Y-m-d') }} · رموز الاسترداد المتبقية: {{ count($user->mfa_recovery_codes ?? []) }}</p>
 @unless($user->isPlatformOwner() && config('asab.enforce_owner_mfa'))
 <form method="POST" action="{{ route('mfa.disable') }}" class="form-stack">@csrf @method('DELETE')
  <label class="field-label" for="dpw">كلمة المرور الحالية</label><input id="dpw" type="password" name="current_password" required autocomplete="current-password">
  <label class="field-label" for="dcode">رمز التحقق الحالي</label><input id="dcode" name="code" required inputmode="numeric" dir="ltr">
  <button class="btn btn-outline" type="submit">تعطيل التحقق الثنائي</button>
 </form>
 @endunless
@else
 <ol>
  <li>ثبّت تطبيق مصادقة (Google Authenticator أو Microsoft Authenticator أو 1Password…).</li>
  <li>أضف حساباً جديداً بإدخال المفتاح التالي يدوياً (نوع: مبني على الوقت):<br><code dir="ltr" style="font-size:16px;letter-spacing:2px;word-break:break-all">{{ trim(chunk_split($secret,4,' ')) }}</code>
   <br><small class="tiny-label">أو استخدم الرابط: <code dir="ltr" style="word-break:break-all">{{ $uri }}</code></small></li>
  <li>أدخل الرمز الظاهر في التطبيق مع كلمة المرور لتأكيد التفعيل.</li>
 </ol>
 <form method="POST" action="{{ route('mfa.enable') }}" class="form-stack">@csrf
  <label class="field-label" for="code">الرمز من التطبيق</label><input id="code" name="code" required inputmode="numeric" autocomplete="one-time-code" dir="ltr" maxlength="12">
  <label class="field-label" for="pw">كلمة المرور الحالية</label><input id="pw" type="password" name="current_password" required autocomplete="current-password">
  <button class="btn btn-primary" type="submit">تفعيل التحقق الثنائي</button>
 </form>
@endif
</section>
@endsection
