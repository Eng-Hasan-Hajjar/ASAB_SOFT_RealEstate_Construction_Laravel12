<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('doc-title','مستند') | {{ $company->name ?? 'عصب سوفت' }}</title>
<style>
 /* V10-F03 — unified A4 RTL document shell. Inline CSS only, so the same markup
    feeds both the browser print page and the mPDF renderer (ArabicPdf). */
 *{box-sizing:border-box}
 body{margin:0;background:#eef1f5;color:#1c2b3a;font-family:'Amiri','Segoe UI',Tahoma,Arial,sans-serif;font-size:13px;line-height:1.9}
 .doc-sheet{max-width:800px;margin:24px auto;background:#fff;padding:34px 36px;box-shadow:0 4px 24px rgba(10,30,50,.12);border-radius:6px}
 .doc-head{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:3px double #0B2439;padding-bottom:14px;margin-bottom:18px}
 .doc-brand{display:flex;align-items:center;gap:12px}
 .doc-brand img{height:58px;width:auto}
 .doc-company{font-size:12px;color:#44586c;line-height:1.7;text-align:left}
 .doc-company b{display:block;font-size:15px;color:#0B2439}
 .doc-title{text-align:center;margin:8px 0 4px;font-size:20px;color:#0B2439}
 .doc-number{text-align:center;color:#66798c;font-size:12px;margin-bottom:16px}
 .doc-kv{width:100%;border-collapse:collapse;margin-bottom:14px}
 .doc-kv td{padding:6px 10px;border:1px solid #d5dde6;vertical-align:top}
 .doc-kv td.k{background:#f4f7fa;font-weight:700;width:26%;color:#0B2439}
 .doc-table{width:100%;border-collapse:collapse;margin:10px 0 16px}
 .doc-table th{background:#0B2439;color:#fff;padding:7px 9px;font-size:12px;border:1px solid #0B2439}
 .doc-table td{padding:7px 9px;border:1px solid #d5dde6;text-align:center}
 .doc-table tr:nth-child(even) td{background:#f7f9fb}
 .amount-box{border:2px solid #0B2439;border-radius:8px;padding:12px 16px;text-align:center;margin:14px 0}
 .amount-box .amount{font-size:22px;font-weight:700;color:#0B2439}
 .amount-box .words{color:#44586c;font-size:12px}
 .sign-row{display:flex;justify-content:space-between;gap:24px;margin-top:44px;text-align:center}
 .sign-cell{flex:1;border-top:1px solid #7d90a3;padding-top:8px;color:#44586c;font-size:12px}
 .doc-foot{margin-top:26px;padding-top:10px;border-top:1px solid #d5dde6;color:#8296a8;font-size:11px;text-align:center}
 .print-toolbar{position:sticky;top:0;z-index:10;display:flex;gap:10px;justify-content:center;padding:10px;background:#0B2439;border-radius:0 0 12px 12px;max-width:800px;margin:0 auto}
 .print-toolbar button,.print-toolbar a{border:0;border-radius:8px;padding:9px 18px;font-weight:700;font-size:13px;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:6px}
 .print-toolbar .tb-print{background:#1F6FEB;color:#fff}
 .print-toolbar .tb-pdf{background:#fff;color:#0B2439}
 .print-toolbar .tb-close{background:transparent;color:#cfe0ef;border:1px solid rgba(255,255,255,.35)}
 @media print{
  body{background:#fff}
  .print-toolbar{display:none !important}
  .doc-sheet{box-shadow:none;margin:0;max-width:none;border-radius:0;padding:10mm 6mm}
  @page{size:A4;margin:12mm 12mm 16mm 12mm}
 }
</style>
</head>
<body>
 @unless($pdfMode ?? false)
 <div class="print-toolbar">
  <button type="button" class="tb-print" onclick="window.print()">🖨 طباعة</button>
  <a class="tb-pdf" href="{{ request()->fullUrlWithQuery(['pdf'=>1]) }}">⬇ تنزيل PDF</a>
  <button type="button" class="tb-close" onclick="window.close();if(!window.closed)history.back();">✕ إغلاق</button>
 </div>
 @endunless
 <div class="doc-sheet">
  <div class="doc-head">
   <div class="doc-brand">
    @php($logo=$company?->documentLogoPath() ?: public_path('assets/images/brand.svg'))
    {{-- V11-F35: the company's own logo (from Settings) on screen too, served privately. --}}
    <img src="{{ ($pdfMode ?? false) ? $logo : ($company?->documentLogoPath() && auth()->check() ? route('settings.logo') : asset('assets/images/brand.svg')) }}" alt="">
    <div>
     <b style="font-size:17px;color:#0B2439">{{ $company->name ?? 'عصب سوفت' }}</b><br>
     <span style="font-size:11px;color:#66798c">ASAB SOFT · إدارة العقارات والمقاولات</span>
    </div>
   </div>
   <div class="doc-company">
    <b>{{ $company->name ?? '' }}</b>
    {{ $company?->city ? $company->city.' — ' : '' }}{{ $company?->country_code==='BH'?'مملكة البحرين':'المملكة العربية السعودية' }}<br>
    @if($company?->address){{ $company->address }}<br>@endif
    @if($company?->phone)<span dir="ltr">{{ $company->phone }}</span><br>@endif
    @if($company?->tax_number)الرقم الضريبي: <span dir="ltr">{{ $company->tax_number }}</span><br>@endif
    @if($company?->commercial_register)السجل التجاري: <span dir="ltr">{{ $company->commercial_register }}</span><br>@endif
    العملة: {{ $company?->currency }} · تاريخ الإصدار: {{ now()->toDateString() }}
   </div>
  </div>
  <h1 class="doc-title">@yield('doc-title')</h1>
  <div class="doc-number">@yield('doc-number')</div>
  @yield('doc-body')
  <div class="doc-foot">
   @if($company?->document_footer){{ $company->document_footer }}<br>@endif
   مستند صادر إلكترونياً من منصة عصب سوفت — {{ $company->name ?? '' }} · أُنشئ في {{ now()->format('Y-m-d H:i') }}
   @unless($pdfMode ?? false)<br>للطباعة الورقية استخدم زر «طباعة» أعلاه؛ إعادة الطباعة لا تُنشئ قيوداً أو سندات جديدة.@endunless
  </div>
 </div>
</body>
</html>
