<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>طلب صيانة | {{ $company->name }}</title>
<style>
 :root{color-scheme:light dark;--bg:#f3f6fb;--card:#fff;--ink:#172c44;--muted:#4c6379;--line:#d9e3ee;--accent:#006558;--danger:#a52d27}
 @media (prefers-color-scheme:dark){:root{--bg:#101826;--card:#172338;--ink:#ecf4fe;--muted:#b3c4d9;--line:#354760;--accent:#7de8d2;--danger:#ffc3bf}}
 *{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font-family:'IBM Plex Sans Arabic',Tahoma,Arial,sans-serif;line-height:1.8}
 main{max-width:520px;margin:0 auto;padding:24px 16px}
 .card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:22px}
 h1{font-size:22px;margin:0 0 4px}p{color:var(--muted);margin:0 0 16px}
 label{display:block;font-weight:600;margin:12px 0 4px}
 input,textarea,select{width:100%;min-height:46px;padding:10px 12px;border:1px solid var(--line);border-radius:10px;background:var(--bg);color:var(--ink);font:inherit;font-size:16px}
 button{margin-top:16px;width:100%;min-height:48px;border:0;border-radius:12px;background:var(--accent);color:#fff;font:inherit;font-weight:700;cursor:pointer}
 @media (prefers-color-scheme:dark){button{color:#102b26}}
 .err{background:#ffedea;color:#a52d27;padding:10px 12px;border-radius:10px;margin-bottom:12px}
 .ok{background:#d5f5eb;color:#124d47;padding:12px;border-radius:10px;margin-bottom:12px}
 .unit{padding:10px 12px;border:1px dashed var(--line);border-radius:10px;margin-bottom:8px}
 :focus-visible{outline:3px solid var(--accent);outline-offset:2px}
</style>
</head>
<body><main>
 <div class="card">
  <h1>طلب صيانة</h1>
  <p>{{ $company->name }}</p>
  @if(session('portal_reference'))<div class="ok" role="status">تم استلام طلبك. رقم الطلب: <b dir="ltr">{{ session('portal_reference') }}</b>. ستتابع الإدارة الطلب.</div>@endif
  @if($errors->any())<div class="err" role="alert">{{ $errors->first() }}</div>@endif
  @if(!$lease)
   <form method="POST" action="{{ route('maintenance.portal.verify',$company->slug) }}">@csrf
    <p>للتحقق من هويتك أدخل رقم الجوال المسجل لدينا ورقم عقد الإيجار الساري.</p>
    <label for="phone">رقم الجوال</label><input id="phone" name="phone" inputmode="tel" autocomplete="tel" dir="ltr" required maxlength="30" value="{{ old('phone') }}">
    <label for="contract">رقم العقد</label><input id="contract" name="contract_number" dir="ltr" required maxlength="90" autocomplete="off">
    <button type="submit">تحقق</button>
   </form>
  @else
   <div class="unit">الوحدة: <b>{{ $lease->unit?->property?->name }} / {{ $lease->unit?->code }}</b></div>
   <form method="POST" action="{{ route('maintenance.portal.store',$company->slug) }}">@csrf
    <label for="title">وصف مختصر للمشكلة</label><input id="title" name="title" required maxlength="180" value="{{ old('title') }}">
    <label for="desc">التفاصيل</label><textarea id="desc" name="description" rows="4" maxlength="3000">{{ old('description') }}</textarea>
    <label for="prio">الأولوية</label><select id="prio" name="priority"><option value="medium">عادية</option><option value="urgent">عاجلة (تسريب، كهرباء، أمان)</option></select>
    <button type="submit">إرسال الطلب</button>
   </form>
  @endif
 </div>
</main></body></html>
