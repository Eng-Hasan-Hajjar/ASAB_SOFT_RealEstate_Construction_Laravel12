<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8">
<style>
 body{font-family:amiri,sans-serif;font-size:10px;color:#1e293b;direction:rtl}
 h2{margin:4px 0}table{width:100%;border-collapse:collapse;margin:8px 0}th,td{border:1px solid #94a3b8;padding:4px;text-align:right;vertical-align:top}th{background:#eef2f6}
 .muted{color:#475569;font-size:9px}.lease{background:#e2e8f0;font-weight:bold}
</style></head><body>
<table style="border:none"><tr>
 <td style="border:none;width:20%">@if($company->documentLogoDataUri())<img src="{{ $company->documentLogoDataUri() }}" style="max-width:80px;max-height:55px">@endif</td>
 <td style="border:none"><h2>كشف التحصيل الإيجاري للوحدة {{ $unit->code }}</h2><div>{{ $company->name }} — المبنى: {{ $unit->property?->name }} — العملة: {{ $company->currency }}</div></td>
 <td style="border:none">التاريخ: {{ $st['today'] }}<br><span class="muted">المنطقة الزمنية: {{ $st['timezone'] }}</span></td>
</tr></table>
<p class="muted">فترة التغطية وتاريخ الاستحقاق من جدول العقد ولا يُشتقان من تاريخ الدفع. المسدد هو المبلغ المخصص على استحقاق القسط صافي قيود العكس.</p>
<table><tr><th>إجمالي المستحق</th><th>إجمالي المسدد المخصص</th><th>إجمالي المتبقي</th><th>عدد الأقساط المعروضة</th></tr>
<tr><td>{{ number_format($st['totals']['due'],2) }}</td><td>{{ number_format($st['totals']['paid'],2) }}</td><td>{{ number_format($st['totals']['remaining'],2) }}</td><td>{{ $st['totals']['count'] }}</td></tr></table>
<table>
 <thead><tr><th>المستأجر / العقد</th><th>الفترة من</th><th>الفترة إلى</th><th>الاستحقاق</th><th>المستحق</th><th>المسدد</th><th>المتبقي</th><th>تاريخ الدفع الفعلي</th><th>السند / المرجع الخارجي</th><th>الحالة</th></tr></thead>
 <tbody>
 @forelse($st['rows'] as $r)
  <tr>
   <td>{{ $r['tenant_name'] }}<br><span class="muted">{{ $r['contract_number'] }}</span></td><td dir="ltr">{{ $r['from'] ?: '—' }}</td><td dir="ltr">{{ $r['to'] ?: '—' }}</td><td dir="ltr">{{ $r['due_on'] ?: '—' }}</td>
   <td>{{ number_format($r['due'],2) }}</td><td>{{ number_format($r['paid'],2) }}</td><td>{{ number_format($r['remaining'],2) }}</td>
   <td dir="ltr">{{ $r['payment_dates'] ? implode('، ',$r['payment_dates']) : '—' }}</td>
   <td>@foreach($r['receipts'] as $rc){{ $rc['number'] }}{{ $rc['voided'] ? '(ملغى)' : '' }}{{ $rc['external_ref'] ? ' / '.$rc['external_ref'] : '' }}<br>@endforeach</td>
   <td>{{ \App\Services\UnitRentStatement::STATUS_LABELS[$r['status']] }}</td>
  </tr>
 @empty<tr><td colspan="10">لا توجد بنود ضمن الفلاتر.</td></tr>@endforelse
 </tbody>
</table>
<p>السندات المباشرة المقبوضة غير المخصصة على دفعات الجدول (مبلغ إرشادي منفصل لا يدخل في المتبقي أعلاه): <b>{{ number_format($st['unallocated_total'],2) }} {{ $company->currency }}</b> ({{ $st['unallocated']->count() }} سند).</p>
<div style="margin-top:18px;border-top:1px solid #64748b;padding-top:6px;font-size:10px">{{ $company->documentFooterText() }}@if($company->document_footer) — {{ $company->document_footer }}@endif</div>
</body></html>
