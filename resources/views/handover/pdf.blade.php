<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8">
<style>
 body{font-family:amiri,sans-serif;font-size:10px;color:#1e293b;direction:rtl}
 h2{margin:3px 0}table{width:100%;border-collapse:collapse;margin:7px 0}th,td{border:1px solid #94a3b8;padding:4px;text-align:right;vertical-align:top}th{background:#eef2f6}
 .muted{color:#475569;font-size:9px}
</style></head><body>
<table style="border:none"><tr>
 <td style="border:none;width:18%">@if($company->documentLogoDataUri())<img src="{{ $company->documentLogoDataUri() }}" style="max-width:75px;max-height:50px">@endif</td>
 <td style="border:none"><h2>ملخص دفعة التسليم المالي {{ $batch->reference }}</h2><div>{{ $company->name }} · العملة: {{ $batch->currency }}@if($company->commercial_register) · س.ت: {{ $company->commercial_register }}@endif</div></td>
 <td style="border:none">تاريخ التسليم: {{ $batch->handover_date?->format('Y-m-d') }}<br>الحالة: {{ \App\Models\FinancialHandoverBatch::STATUS_LABELS[$batch->status] ?? $batch->status }}</td>
</tr></table>
<table><tr><th>عدد السندات</th><th>إجمالي القبض</th><th>إجمالي الصرف</th><th>الصافي</th><th>أُعدّت بواسطة</th><th>أكّدها / التاريخ</th></tr>
<tr><td>{{ $totals['count'] }}</td><td>{{ number_format($totals['receipt'],2) }}</td><td>{{ number_format($totals['disbursement'],2) }}</td><td>{{ number_format($totals['net'],2) }}</td><td>{{ $batch->creator?->name }}</td><td>{{ $batch->confirmer?->name ?: 'غير مؤكدة' }} {{ $batch->confirmed_at?->format('Y-m-d H:i') }}</td></tr></table>
<table>
 <thead><tr><th>#</th><th>رقم السند</th><th>المرجع الخارجي</th><th>التاريخ</th><th>النوع</th><th>الطرف</th><th>البيان</th><th>المبلغ</th><th>الحالة الحالية</th></tr></thead>
 <tbody>
 @foreach($batch->items as $item)
  <tr><td>{{ $loop->iteration }}</td><td>{{ $item->number }}</td><td>{{ $item->external_ref ?: '—' }}</td><td>{{ $item->voucher_date?->format('Y-m-d') }}</td>
   <td>{{ $item->voucher_type==='receipt'?'قبض':'صرف' }}</td><td>{{ $item->party_name }}</td><td>{{ $item->description }}</td><td>{{ number_format((float)$item->amount,2) }}</td>
   <td>{{ $item->voucher ? (\App\Models\Voucher::STATUS_LABELS[$item->voucher->status] ?? $item->voucher->status) : '—' }}</td></tr>
 @endforeach
 </tbody>
</table>
<p class="muted">هذه الدفعة إقفال وثائقي تشغيلي لتسليم المستندات للمحاسب للترحيل في النظام المحاسبي الخارجي، وليست إقفال فترة محاسبية رسمية ولا تُنشئ قيوداً إضافية. سند القبض ليس فاتورة ضريبية تلقائياً. إعادة الطباعة أو إصدار PDF لا تُعد تأكيداً جديداً للتسليم.</p>
<div>سلّمها المحاسب الداخلي / المخول: {{ $batch->confirmer?->name ?: '........................' }} &nbsp;&nbsp;&nbsp; استلمها المحاسب الخارجي (توقيع وختم): ........................</div>
<div style="margin-top:10px;border-top:1px solid #64748b;padding-top:5px">{{ $company->documentFooterText() }}</div>
</body></html>
