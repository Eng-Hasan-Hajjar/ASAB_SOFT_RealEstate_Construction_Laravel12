@php
  $t=$template; $W=(float)$t->paper_width_mm; $H=(float)$t->paper_height_mm; $ox=(float)$t->offset_x_mm; $oy=(float)$t->offset_y_mm;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $calibration ? 'معايرة قالب: '.$t->name : 'طباعة على نموذج مطبوع مسبقاً' }}</title>
<style>
 /* V11-F38–F42: only the variable data is printed, at fixed millimetre positions, on the
    company's own pre-printed form. Print with "Actual size / 100%" and no headers/footers. */
 @page{size:{{ $W }}mm {{ $H }}mm;margin:0}
 *{box-sizing:border-box}
 html,body{margin:0;padding:0;background:#eef1f5}
 .sheet{position:relative;width:{{ $W }}mm;height:{{ $H }}mm;margin:12mm auto;background:#fff;overflow:hidden;box-shadow:0 2px 14px #0002;
   font-family:'Courier New','Tahoma',monospace;font-size:{{ $t->font_size_pt }}pt;color:#000;line-height:1.25}
 .f{position:absolute;white-space:nowrap;overflow:hidden;text-overflow:clip}
 .f.wrap{white-space:normal;line-height:1.3}
 .calib .f{outline:1px dashed #d33;background:#ffe4e480;color:#a00;font-size:9pt}
 .grid{position:absolute;inset:0;background-image:linear-gradient(#0001 1px,transparent 1px),linear-gradient(90deg,#0001 1px,transparent 1px),linear-gradient(#0003 1px,transparent 1px),linear-gradient(90deg,#0003 1px,transparent 1px);
   background-size:1mm 1mm,1mm 1mm,10mm 10mm,10mm 10mm}
 .ruler{position:absolute;font:7pt Arial;color:#555}
 .toolbar{display:flex;gap:10px;justify-content:center;padding:10px;background:#0B2439;font:13px Tahoma,Arial}
 .toolbar button,.toolbar a{padding:8px 14px;border-radius:8px;border:0;background:#fff;color:#0B2439;text-decoration:none;cursor:pointer;font:inherit}
 .note{max-width:{{ max($W,160) }}mm;margin:0 auto;color:#44586c;font:12px/1.8 Tahoma,Arial;padding:0 8px}
 .void{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font:bold 28pt Arial;color:#c00;transform:rotate(-18deg);opacity:.85}
 @media print{html,body{background:#fff}.toolbar,.note{display:none}.sheet{margin:0;box-shadow:none}}
</style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">🖨 طباعة</button><a href="javascript:history.back()">رجوع</a></div>
<p class="note">{{ $calibration ? 'اطبع هذه الصفحة على ورقة بيضاء بالمقاس الفعلي (100%) وضعها فوق النموذج المطبوع أمام الضوء. عدّل الإزاحة العامة أولاً ثم مواضع الحقول.' : 'للطابعات النقطية والنماذج المطبوعة: اختر مقاس الورق المطابق وطباعة بالمقاس الفعلي (100%) وألغِ رؤوس وتذييلات الصفحة.' }}</p>
<div class="sheet {{ $calibration ? 'calib' : '' }}">
 @if($calibration)
  <div class="grid"></div>
  @for($x=10;$x<$W;$x+=10)<span class="ruler" style="top:1mm;right:{{ $x }}mm">{{ $x }}</span>@endfor
  @for($y=10;$y<$H;$y+=10)<span class="ruler" style="right:1mm;top:{{ $y }}mm">{{ $y }}</span>@endfor
 @endif
 @foreach(($t->fields ?? []) as $key=>$f)
  @continue(empty($f['on']) || !array_key_exists($key,$values) || ($values[$key]===null || $values[$key]==='') && !$calibration)
  <div class="f {{ in_array($key,['amount_words','invoices'],true)?'wrap':'' }}" data-field="{{ $key }}" style="right:{{ (float)$f['x']+$ox }}mm;top:{{ (float)$f['y']+$oy }}mm;width:{{ (float)$f['w'] }}mm">{{ $values[$key] }}</div>
 @endforeach
 @if(!empty($voided))<div class="void">ملغى</div>@endif
</div>
</body>
</html>
