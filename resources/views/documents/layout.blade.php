<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('doc-title','مستند') | {{ $company->name ?? 'عصب سوفت' }}</title>
<style>
 /* V10-F03 — unified A4 RTL document shell. Inline CSS only, table-based header
    and signature blocks so browser print and mPDF render identically. */
 *{box-sizing:border-box}
 body{margin:0;background:#eef1f5;color:#1c2b3a;font-family:'Amiri','Segoe UI',Tahoma,Arial,sans-serif;font-size:13px;line-height:1.85}
 .doc-sheet{max-width:820px;margin:20px auto;background:#fff;padding:32px 36px;box-shadow:0 4px 24px rgba(10,30,50,.12);border-radius:6px}
 .doc-head-table{width:100%;border-collapse:collapse;border-bottom:3px double #0B2439;padding-bottom:12px;margin-bottom:16px}
 .doc-head-table td{vertical-align:top;padding:0 0 12px 0;border-bottom:2px solid #0B2439}
 .doc-brand-name{font-size:19px;font-weight:700;color:#0B2439;display:block;margin-top:4px}
 .doc-brand-sub{font-size:11px;color:#52687d;display:block;margin-top:2px}
 .doc-logo{height:66px;max-width:170px;width:auto;display:block;margin-bottom:4px}
 .doc-company{font-size:12px;color:#3d5266;line-height:1.85;text-align:left}
 .doc-company b{display:block;font-size:15px;color:#0B2439}
 .doc-title{text-align:center;margin:12px 0 4px;font-size:22px;color:#0B2439;font-weight:700}
 .doc-number{text-align:center;color:#42586c;font-size:13px;margin-bottom:18px}
 .doc-kv{width:100%;border-collapse:collapse;margin-bottom:14px}
 .doc-kv td{padding:7px 10px;border:1px solid #d3dde7;vertical-align:top;font-size:12.5px}
 .doc-kv td.k{background:#f2f6fa;font-weight:700;width:21%;color:#0B2439}
 .doc-table{width:100%;border-collapse:collapse;margin:10px 0 16px}
 .doc-table thead{display:table-header-group}
 .doc-table th{background:#0B2439;color:#fff;padding:8px 8px;font-size:12px;border:1px solid #0B2439}
 .doc-table td{padding:7px 8px;border:1px solid #d3dde7;text-align:center;font-size:12px}
 .doc-table tr:nth-child(even) td{background:#f7f9fb}
 .amount-box{border:2px solid #0B2439;border-radius:8px;background:#f8fbfd;padding:12px 16px;text-align:center;margin:14px 0;page-break-inside:avoid}
 .amount-box .amount{font-size:25px;font-weight:700;color:#0B2439;margin:2px 0}
 .amount-box .words{color:#3d5266;font-size:12.5px;margin-top:4px}
 .doc-banner{border-radius:8px;padding:10px 14px;margin-bottom:14px;text-align:center;font-weight:700;page-break-inside:avoid}
 .doc-sign{width:100%;border-collapse:collapse;margin-top:48px;table-layout:fixed;page-break-inside:avoid}
 .doc-sign td{vertical-align:top;text-align:center;font-size:12px;color:#2f4558;padding:0}
 .doc-sign .line{border-top:1px solid #6e8296;padding-top:8px}
 .doc-sign .lbl{font-weight:700;color:#0B2439;display:block;margin-bottom:18px}
 .doc-sign .nm{color:#42586c;font-size:11.5px;display:block}
 .sign-row{display:table;width:100%;table-layout:fixed;margin-top:44px;text-align:center;border-collapse:collapse;page-break-inside:avoid}
 .sign-cell{display:table-cell;border-top:1px solid #7d90a3;padding:8px 6px 0;color:#44586c;font-size:12px}
 .doc-foot{margin-top:28px;padding-top:10px;border-top:1px solid #cfd9e3;color:#5b7084;font-size:11px;text-align:center;line-height:1.8;page-break-inside:avoid}
 .doc-foot .foot-strong{color:#334b60;font-size:11.5px}
 .print-toolbar{position:sticky;top:0;z-index:10;display:flex;flex-wrap:wrap;gap:8px;justify-content:center;padding:10px;background:#0B2439;border-radius:0 0 12px 12px;max-width:980px;margin:0 auto}
 .print-toolbar button,.print-toolbar a{border:0;border-radius:8px;padding:9px 15px;font-weight:700;font-size:13px;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:6px;font-family:Tahoma,Arial,sans-serif}
 .print-toolbar .tb-print{background:#1F6FEB;color:#fff}
 .print-toolbar .tb-pdf{background:#fff;color:#0B2439}
 .print-toolbar .tb-wa{background:#25D366;color:#072d17}
 .print-toolbar .tb-mail{background:#e6eefb;color:#0B3B75}
 .print-toolbar .tb-share{background:#2c4d6d;color:#fff;border:1px solid rgba(255,255,255,.35)}
 .print-toolbar .tb-close{background:transparent;color:#cfe0ef;border:1px solid rgba(255,255,255,.35)}
 .doc-meta-bar{max-width:980px;margin:8px auto 0;text-align:center;font-size:11px;color:#52687d;padding:0 12px;font-family:Tahoma,Arial,sans-serif}
 .doc-meta-bar a{color:#0d6efd;text-decoration:none}
 @media print{
  body{background:#fff}
  .print-toolbar,.doc-meta-bar,.no-print{display:none !important}
  .doc-sheet{box-shadow:none;margin:0;max-width:none;border-radius:0;padding:6mm 4mm}
  @page{size:A4;margin:10mm 10mm 16mm 10mm}
 }
</style>
</head>
<body>
 @unless($pdfMode ?? false)
 @php
  $pdfUrl = request()->fullUrlWithQuery(['pdf' => 1]);
  $titleText = $title ?? 'مستند';
  $shareText = $shareText ?? ($titleText."\n".'الشركة: '.($company->name ?? ''));
  $shareSubject = ($company->name ? $company->name.' — ' : '').$titleText;
  $waUrl = 'https://wa.me/?text='.rawurlencode($shareText);
  $mailUrl = 'mailto:?subject='.rawurlencode($shareSubject).'&body='.rawurlencode($shareText);
 @endphp
 <div class="print-toolbar" role="toolbar" aria-label="أدوات المستند">
  <button type="button" class="tb-print" onclick="window.print()">طباعة</button>
  <a class="tb-pdf" href="{{ $pdfUrl }}">تنزيل PDF</a>
  <a class="tb-wa" href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer">مشاركة واتساب</a>
  <a class="tb-mail" href="{{ $mailUrl }}">مشاركة بالبريد</a>
  <button type="button" class="tb-share" data-doc-share hidden
          data-pdf-url="{{ $pdfUrl }}" data-pdf-name="{{ $pdfFileName ?? ($number ?? ($receipt->number ?? ($voucher->number ?? 'document'))) }}.pdf"
          data-share-title="{{ $shareSubject }}" data-share-text="{{ $shareText }}">مشاركة ملف PDF</button>
  <button type="button" class="tb-close" onclick="window.close();if(!window.closed)history.back();">إغلاق</button>
 </div>
 <div class="doc-meta-bar">المستند خاص ومقيد بصلاحيات شركتك — لا يُنشر برابط عام. لإرفاق ملف PDF داخل واتساب أو البريد استخدم «مشاركة ملف PDF» أو نزّل الملف وأرفقه يدوياً.</div>
 <script>
 (function(){
  var btn=document.querySelector('[data-doc-share]');
  if(!btn||typeof navigator.share!=='function'||typeof window.fetch!=='function')return;
  btn.hidden=false;
  btn.addEventListener('click',function(){
   btn.disabled=true;
   fetch(btn.dataset.pdfUrl,{credentials:'same-origin',headers:{'Accept':'application/pdf'}})
    .then(function(r){if(!r.ok)throw new Error('pdf');return r.blob();})
    .then(function(blob){
     var file=new File([blob],btn.dataset.pdfName,{type:'application/pdf'});
     var payload={title:btn.dataset.shareTitle,text:btn.dataset.shareText,files:[file]};
     if(navigator.canShare&&!navigator.canShare({files:[file]}))return navigator.share({title:btn.dataset.shareTitle,text:btn.dataset.shareText});
     return navigator.share(payload);
    }).catch(function(){}).finally(function(){btn.disabled=false;});
  });
 })();
 </script>
 @endunless
 <div class="doc-sheet">
  <table class="doc-head-table" role="presentation">
   <tr>
    <td style="width:56%">
     <img class="doc-logo" src="{{ ($pdfMode ?? false) ? $company?->documentLogoDataUri() : ($company?->documentLogoPath() && auth()->check() ? route('settings.logo') : asset('assets/images/brand.svg')) }}" alt="{{ $company->name ?? '' }}">
     <span class="doc-brand-name">{{ $company->name ?? 'عصب سوفت' }}</span>
     @if($company?->commercial_register)<span class="doc-brand-sub">س.ت: <span dir="ltr">{{ $company->commercial_register }}</span></span>@endif
    </td>
    <td class="doc-company" style="width:44%">
     <b>{{ $company->name ?? '' }}</b>
     {{ $company?->city ? $company->city.' — ' : '' }}{{ $company?->country_code==='BH'?'مملكة البحرين':'المملكة العربية السعودية' }}<br>
     @if($company?->address){{ $company->address }}<br>@endif
     @if($company?->phone)<span dir="ltr">{{ $company->phone }}</span><br>@endif
     @if($company?->email)<span dir="ltr">{{ $company->email }}</span><br>@endif
     @if($company?->tax_number)الرقم الضريبي: <span dir="ltr">{{ $company->tax_number }}</span><br>@endif
     العملة: {{ $company?->currency }} · تاريخ الطباعة: {{ now()->toDateString() }}
    </td>
   </tr>
  </table>
  <h1 class="doc-title">@yield('doc-title')</h1>
  <div class="doc-number">@yield('doc-number')</div>
  @yield('doc-body')
  <div class="doc-foot">
   @if($company?->document_footer)<div>{{ $company->document_footer }}</div>@endif
   <div class="foot-strong">{{ $company?->documentFooterText() }}</div>
   <div>صُدر عبر نظام عصب سوفت · {{ $company->name ?? '' }} · {{ now()->format('Y-m-d H:i') }}</div>
  </div>
 </div>
@if(request('print') && !($pdfMode ?? false))
<script>window.addEventListener('load',function(){setTimeout(function(){window.print();},120);});</script>
@endif
</body>
</html>
