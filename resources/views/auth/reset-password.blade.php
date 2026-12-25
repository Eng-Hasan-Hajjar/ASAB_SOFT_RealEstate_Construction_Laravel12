<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>تفعيل الحساب وتعيين كلمة المرور</title>
<style>
 body{margin:0;background:#f1f5f9;font-family:Tahoma,Arial,sans-serif;color:#1e293b;display:flex;min-height:100vh;align-items:center;justify-content:center}
 .card{background:#fff;width:min(430px,92vw);border-radius:14px;padding:28px;box-shadow:0 10px 30px rgba(13,43,64,.10)}
 h1{font-size:21px;margin:0 0 8px;color:#0d2b40}.muted{color:#64748b;font-size:13px;margin-bottom:18px}
 label{display:block;font-size:13px;font-weight:700;margin:12px 0 5px}
 input{width:100%;box-sizing:border-box;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px}
 button{width:100%;margin-top:18px;background:#0d2b40;color:#fff;border:0;padding:11px;border-radius:8px;font-weight:700;cursor:pointer;font-size:15px}
 .err{color:#b91c1c;font-size:13px;margin-top:8px}
</style></head>
<body><div class="card">
 <h1>تفعيل الحساب / تعيين كلمة المرور</h1>
 <p class="muted">أدخل كلمة مرور قوية (12 حرفاً على الأقل) لإكمال تفعيل حسابك المرتبط بالبريد المؤكد.</p>
 @if($errors->any())<div class="err">{{ $errors->first() }}</div>@endif
 <form method="POST" action="{{ route('password.update') }}">@csrf
  <input type="hidden" name="token" value="{{ $token }}">
  <label for="rpEmail">البريد الإلكتروني للحساب</label><input id="rpEmail" type="email" name="email" dir="ltr" value="{{ $email }}" required>
  <label for="rpPass">كلمة المرور الجديدة</label><input id="rpPass" type="password" name="password" minlength="12" autocomplete="new-password" required>
  <label for="rpPass2">تأكيد كلمة المرور</label><input id="rpPass2" type="password" name="password_confirmation" minlength="12" autocomplete="new-password" required>
  <button type="submit">تأكيد وتفعيل الحساب</button>
 </form>
</div></body></html>
