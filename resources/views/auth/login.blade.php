<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>تسجيل الدخول | عصب سوفت</title>
<link rel="icon" href="{{ asset('assets/images/brand.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
<style>
.login-simple-wrap{width:100%;max-width:430px;margin:0 auto}
.login-card{background:#fff;color:#1f3647;border-radius:20px;padding:32px 28px 26px;box-shadow:0 24px 60px rgba(2,9,20,.45);direction:rtl;text-align:right}
.login-brand{display:flex;align-items:center;gap:12px;margin-bottom:22px;padding-bottom:18px;border-bottom:1px solid #edf1f5}
.login-brand img{width:46px;height:46px}
.login-brand b{display:block;font-size:19px;color:#0d2b40}
.login-brand small{display:block;font:10px Arial,sans-serif;letter-spacing:2px;color:#6e8a99;margin-top:2px}
.login-card h1{font-size:24px;margin:0 0 6px;color:#0d2b40}
.login-sub{font-size:13px;color:#718394;margin:0 0 22px}
.login-card label.lbl{display:block;font-weight:700;font-size:12px;color:#334e60;margin-bottom:6px}
.login-card input[type=email],.login-card input[type=password],.login-card input[type=text].pw-input{width:100%;min-height:46px;border:1px solid #d5e1e8;border-radius:10px;padding:10px 12px;font-size:14px;background:#fbfdff;color:#16384d;box-sizing:border-box}
.pw-wrap{position:relative}
.pw-wrap input{padding-left:72px!important}
.pw-toggle{position:absolute;left:6px;top:50%;transform:translateY(-50%);border:0;background:transparent;color:#167c6d;font-weight:700;font-size:12px;padding:6px 8px;cursor:pointer;border-radius:6px}
.pw-toggle:focus-visible{outline:2px solid #20c8a0}
.login-row{display:flex;align-items:center;justify-content:space-between;margin:14px 0 6px;font-size:12px;color:#566e7e}
.login-row .checkbox-line{margin:0}
.login-submit{width:100%;min-height:46px;margin-top:16px;border:0;border-radius:11px;background:#0d3045;color:#fff;font-size:14px;font-weight:700;cursor:pointer}
.login-submit:hover{background:#174a63}
.login-secure{margin:16px 0 0;padding-top:14px;border-top:1px solid #eef2f6;font-size:11px;color:#8396a3;text-align:center;line-height:1.8}
@media(max-width:480px){.login-card{padding:24px 18px;border-radius:16px}}
</style>
</head>
<body class="login-body">
<div class="login-simple-wrap">
 <section class="login-card" aria-labelledby="loginTitle">
  <div class="login-brand">
   <img src="{{ asset('assets/images/brand.svg') }}" alt="شعار عصب سوفت">
   <div><b>عصب سوفت</b><small>ASAB SOFT</small></div>
  </div>
  <h1 id="loginTitle">تسجيل الدخول</h1>
  <p class="login-sub">أدخل بريدك الإلكتروني وكلمة المرور للمتابعة إلى مساحة عملك.</p>
  @if($errors->any())<div class="flash danger" role="alert">{{ $errors->first() }}</div>@endif
  <form action="{{ route('login.store') }}" method="POST" class="form-stack">
   @csrf
   <label class="lbl" for="email">البريد الإلكتروني</label>
   <input id="email" name="email" type="email" inputmode="email" autocomplete="username" autocapitalize="none" spellcheck="false" value="{{ old('email') }}" placeholder="name@company.com" dir="ltr" required autofocus>
   <label class="lbl" for="password" style="margin-top:4px">كلمة المرور</label>
   <div class="pw-wrap">
    <input id="password" name="password" type="password" autocomplete="current-password" placeholder="••••••••••••" required>
    <button type="button" class="pw-toggle" id="pwToggle" aria-label="إظهار كلمة المرور" aria-pressed="false">إظهار</button>
   </div>
   <div class="login-row">
    <label class="checkbox-line"><input type="checkbox" name="remember" value="1" id="remember"> <span>تذكر هذا الجهاز</span></label>
   </div>
   <button class="login-submit" type="submit">دخول</button>
  </form>
  <p class="login-secure">الاتصال محمي بتشفير الجلسة وحدّ المحاولات. إن كان حسابك يفعّل التحقق الثنائي سيُطلب رمز التحقق في الخطوة التالية.<br>الحسابات ينشئها مدير المنصة أو مدير الشركة — لا توجد صفحة تسجيل عامة.</p>
 </section>
</div>
<script>
(function(){
 var btn=document.getElementById('pwToggle'),input=document.getElementById('password');
 if(!btn||!input)return;
 btn.addEventListener('click',function(){
  var show=input.type==='password';
  input.type=show?'text':'password';
  btn.textContent=show?'إخفاء':'إظهار';
  btn.setAttribute('aria-pressed',show?'true':'false');
  btn.setAttribute('aria-label',show?'إخفاء كلمة المرور':'إظهار كلمة المرور');
 });
})();
</script>
</body>
</html>
