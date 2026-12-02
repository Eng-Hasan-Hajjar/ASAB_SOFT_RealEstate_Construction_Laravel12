@extends('documents.layout')
@section('doc-title','عقد إيجار')
@section('doc-number','رقم العقد: '.$number)
@section('doc-body')
<table class="doc-kv">
 <tr><td class="k">المؤجر</td><td>{{ $company->name }}</td><td class="k">المستأجر</td><td>{{ $contact?->name ?? '—' }}</td></tr>
 <tr><td class="k">العقار / الوحدة</td><td>{{ $property?->name ?? '—' }} {{ $unit? ' / '.$unit->code : '' }}</td><td class="k">حالة العقد</td><td>{{ ['draft'=>'مسودة','active'=>'ساري','ended'=>'منتهي','cancelled'=>'ملغي'][$lease->status] ?? $lease->status }}</td></tr>
 <tr><td class="k">بداية العقد</td><td>{{ $lease->starts_on }}</td><td class="k">نهاية العقد</td><td>{{ $lease->ends_on }}</td></tr>
 <tr><td class="k">دورية الفوترة</td><td>{{ ['monthly'=>'شهري','quarterly'=>'ربع سنوي','yearly'=>'سنوي'][$lease->billing_cycle] ?? $lease->billing_cycle }}</td><td class="k">التأمين</td><td>{{ $company->money($lease->deposit) }}</td></tr>
</table>
<div class="amount-box">
 <div>قيمة الإيجار التعاقدية</div>
 <div class="amount">{{ $company->money($lease->rent_amount) }}</div>
</div>
@if($lease->notes)<p><b>بنود وملاحظات:</b> {{ $lease->notes }}</p>@endif
<p style="font-size:12px;color:#44586c">أقر الطرفان بصحة البيانات الواردة أعلاه وبأن هذه النسخة صادرة عن نظام إدارة العقارات المعتمد لدى المؤجر، وتُعد مرجعاً لبيانات العقد المسجل إلكترونياً.</p>
<div class="sign-row">
 <div class="sign-cell">المؤجر / المفوض<br>.....................</div>
 <div class="sign-cell">المستأجر<br>.....................</div>
 <div class="sign-cell">الشاهد<br>.....................</div>
</div>
@endsection
