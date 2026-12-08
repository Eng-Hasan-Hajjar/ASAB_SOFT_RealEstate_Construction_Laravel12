{{--
  V11-F93 — unified ASAB SOFT error page.
  Deliberately self-contained: inline CSS and inline SVG, no auth(), no session, no database, no
  Workspace, no layout inheritance — so it still renders when the database or session is down.
  Never prints stack traces, SQL, file paths or environment values. Only a short, authored message
  for selected 4xx codes is shown (messages written by us in abort() calls); 404 and all 5xx never
  echo exception text (Laravel's 404 text can contain model class names).
--}}
@php
  $code = (int) ($code ?? 500);
  $pages = [
    400 => ['طلب غير صالح', 'تعذر فهم الطلب. تحقق من البيانات وأعد المحاولة.', 'Bad request', 'The request could not be understood. Please check and try again.', ['back','home']],
    401 => ['يلزم تسجيل الدخول', 'سجّل الدخول للوصول إلى هذه الصفحة.', 'Sign-in required', 'Please sign in to continue.', ['login','home']],
    402 => ['الاشتراك يحتاج تجديداً', 'بيانات شركتك محفوظة ومتاحة للقراءة والتصدير، والإضافة والتعديل متوقفان حتى تجديد الاشتراك.', 'Subscription renewal required', 'Your data is safe and available to read and export. Changes are paused until the subscription is renewed.', ['back','home']],
    403 => ['لا تملك صلاحية', 'هذه الصفحة أو العملية خارج صلاحيات حسابك. تواصل مع مدير الشركة إن كنت تحتاجها.', 'Access denied', 'This page or action is outside your account permissions.', ['back','home']],
    404 => ['الصفحة غير موجودة', 'الرابط غير صحيح أو أن السجل غير متاح لحسابك.', 'Page not found', 'The link is wrong or the record is not available to your account.', ['back','home']],
    405 => ['طريقة الطلب غير مسموحة', 'لا يمكن تنفيذ هذا الإجراء بهذه الطريقة. عد إلى الصفحة السابقة واستخدم الزر المخصص.', 'Method not allowed', 'This action cannot be performed this way. Go back and use the provided button.', ['back','home']],
    408 => ['انتهت مهلة الطلب', 'استغرق الطلب وقتاً أطول من المسموح. أعد المحاولة.', 'Request timeout', 'The request took too long. Please try again.', ['retry','home']],
    409 => ['تعارض في البيانات', 'تغيّرت البيانات أثناء العملية أو يوجد تعارض. حدّث الصفحة وراجع قبل الإعادة.', 'Conflict', 'The data changed or conflicts with another record. Refresh and review before retrying.', ['retry','back']],
    419 => ['انتهت صلاحية الجلسة', 'انتهت صلاحية الصفحة لحمايتك. حدّث الصفحة ثم أعد الإرسال، وسجّل الدخول إن طُلب منك.', 'Page expired', 'This page expired to protect you. Refresh it and submit again, signing in if asked.', ['back','login']],
    422 => ['تعذر قبول البيانات', 'بعض المدخلات غير صحيحة. عد إلى النموذج وصحّح الحقول المشار إليها.', 'Unprocessable data', 'Some input is invalid. Go back and correct the highlighted fields.', ['back','home']],
    429 => ['محاولات كثيرة', 'أرسلت طلبات كثيرة خلال وقت قصير. انتظر قليلاً ثم أعد المحاولة.', 'Too many requests', 'Too many attempts in a short time. Please wait a moment and try again.', ['retry','home']],
    500 => ['خطأ داخلي', 'حدث خطأ غير متوقع وسُجّل للفريق التقني. لم تُعرض أي تفاصيل تقنية. أعد المحاولة بعد قليل.', 'Internal error', 'An unexpected error occurred and was logged. Please try again shortly.', ['retry','home']],
    502 => ['بوابة غير صالحة', 'تعذر على الخادم الوسيط الحصول على رد صحيح. أعد المحاولة بعد قليل.', 'Bad gateway', 'The gateway received an invalid response. Please try again shortly.', ['retry','home']],
    503 => ['الخدمة غير متاحة مؤقتاً', 'المنصة في صيانة أو تحت ضغط مؤقت. بياناتك محفوظة. أعد المحاولة بعد دقائق.', 'Service temporarily unavailable', 'The platform is under maintenance or temporary load. Your data is safe.', ['retry']],
    504 => ['انتهت مهلة البوابة', 'لم يصل رد الخادم في الوقت المحدد. أعد المحاولة؛ إن كانت عملية مالية فتحقق من سجلها قبل تكرارها.', 'Gateway timeout', 'The server did not respond in time. If this was a payment, check its record before retrying.', ['retry','home']],
  ];
  $fallback = $code >= 500 ? $pages[500] : $pages[400];
  [$ta, $ma, $te, $me, $actions] = $pages[$code] ?? $fallback;
  $authored = '';
  if (in_array($code, [402, 403, 409, 422], true) && isset($exception) && method_exists($exception, 'getMessage')) {
    $m = trim((string) $exception->getMessage());
    if ($m !== '' && !preg_match('/(App\\\\|SQLSTATE|\\.php|\\/var\\/|\\/home\\/|Exception)/u', $m)) $authored = mb_substr($m, 0, 300);
  }
  // Arabic first by default (the product's language — many Arabic users have English-language browsers).
  // English first only on explicit request, using the public site's existing ?lang=en convention.
  $en = request()->query('lang') === 'en' || str_contains((string) request()->headers->get('referer', ''), 'lang=en');
  $labels = ['back' => ['رجوع', 'Go back'], 'home' => ['الصفحة الرئيسية', 'Home'], 'login' => ['تسجيل الدخول', 'Sign in'], 'retry' => ['إعادة المحاولة', 'Try again']];
  $hrefs = ['back' => 'javascript:history.back()', 'home' => url('/'), 'login' => url('/login'), 'retry' => 'javascript:location.reload()'];
@endphp
<!DOCTYPE html>
<html lang="{{ $en ? 'en' : 'ar' }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $code }} · {{ $en ? $te : $ta }} | ASAB SOFT عصب سوفت</title>
<style>
 :root{color-scheme:light dark;--bg:#f3f6fb;--card:#fff;--ink:#172c44;--muted:#4c6379;--line:#d9e3ee;--accent:#006558;--on:#fff}
 @media (prefers-color-scheme:dark){:root{--bg:#101826;--card:#172338;--ink:#ecf4fe;--muted:#b3c4d9;--line:#354760;--accent:#7de8d2;--on:#102b26}}
 *{box-sizing:border-box}html,body{margin:0;min-height:100%}
 body{display:flex;align-items:center;justify-content:center;padding:24px 16px;background:var(--bg);color:var(--ink);font-family:'IBM Plex Sans Arabic','Segoe UI',Tahoma,Arial,sans-serif;line-height:1.8}
 main{width:100%;max-width:560px;background:var(--card);border:1px solid var(--line);border-radius:20px;padding:32px 28px;box-shadow:0 12px 40px #0b243914}
 .brand{display:flex;align-items:center;gap:10px;font-weight:700;margin-bottom:22px}.brand small{display:block;font-weight:500;color:var(--muted);font-size:11px;letter-spacing:1px}
 .code{font-size:64px;font-weight:800;line-height:1;color:var(--accent);margin:0 0 6px;font-family:Manrope,'Segoe UI',Arial,sans-serif}
 h1{font-size:22px;margin:0 0 8px}p{margin:0 0 12px;color:var(--muted)}
 .authored{padding:10px 12px;border-radius:10px;background:var(--bg);border:1px dashed var(--line);color:var(--ink);margin-bottom:12px}
 .alt{border-top:1px solid var(--line);margin-top:18px;padding-top:14px;font-size:14px}.alt h2{font-size:16px;margin:0 0 4px}
 .actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:18px}
 .actions a{display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:10px 18px;border-radius:12px;border:1px solid var(--line);color:var(--ink);text-decoration:none;font-weight:700}
 .actions a:first-child{background:var(--accent);border-color:var(--accent);color:var(--on)}
 a:focus-visible{outline:3px solid var(--accent);outline-offset:2px}
 .ref{margin-top:16px;font-size:12px;color:var(--muted)}
</style>
</head>
<body>
<main role="main" aria-labelledby="t">
 <div class="brand"><svg width="38" height="38" viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="12" fill="#0B2439"/><path d="M10 26h7l4-9 6 17 4-8h7" fill="none" stroke="#3ce0c2" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
  <span>عصب سوفت<small>ASAB SOFT</small></span></div>
 <p class="code" aria-hidden="true">{{ $code }}</p>
 @if($en)
  <h1 id="t">{{ $te }}</h1><p>{{ $me }}</p>
  @if($authored)<div class="authored" dir="rtl" lang="ar">{{ $authored }}</div>@endif
  <div class="alt" dir="rtl" lang="ar"><h2>{{ $ta }}</h2><p>{{ $ma }}</p></div>
 @else
  <h1 id="t">{{ $ta }}</h1><p>{{ $ma }}</p>
  @if($authored)<div class="authored">{{ $authored }}</div>@endif
  <div class="alt" dir="ltr" lang="en"><h2>{{ $te }}</h2><p>{{ $me }}</p></div>
 @endif
 <div class="actions">@foreach($actions as $a)<a href="{{ $hrefs[$a] }}">{{ $labels[$a][$en ? 1 : 0] }}</a>@endforeach</div>
 <p class="ref">HTTP {{ $code }} · {{ now()->format('Y-m-d H:i') }}</p>
</main>
</body>
</html>
