<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>التحقق الثنائي | عصب سوفت</title><link rel="icon" href="{{ asset('assets/images/brand.svg') }}" type="image/svg+xml"><link rel="stylesheet" href="{{ asset('assets/css/app.css') }}"></head><body class="login-body">
<div class="login-wrap"><section class="login-panel" style="margin:auto;max-width:440px"><div class="login-panel-top"><span>✦ خطوة تحقق ثانية</span><h2>أدخل رمز التحقق</h2><p>افتح تطبيق المصادقة على جوالك وأدخل الرمز المكوّن من 6 أرقام، أو أحد رموز الاسترداد.</p></div>
@if($errors->any())<div class="flash danger" role="alert">{{ $errors->first() }}</div>@endif
<form action="{{ route('mfa.verify') }}" method="POST" class="form-stack">@csrf
<label class="field-label" for="code">رمز التحقق</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" dir="ltr" required autofocus maxlength="32">
<button class="btn btn-primary full" type="submit">تحقق ودخول</button></form>
<p style="margin-top:14px"><a href="{{ route('login') }}">رجوع لتسجيل الدخول</a></p></section></div></body></html>
