@extends('documents.layout')
@section('doc-title','سند صرف')
@section('doc-number','رقم السند الآلي: '.$number)
@section('doc-body')
<table class="doc-kv">
 <tr><td class="k">صُرف إلى</td><td>{{ $contact?->name ?? '—' }}</td><td class="k">تاريخ القيد</td><td><span dir="ltr">{{ $entry->posted_on?->toDateString() }}</span></td></tr>
 <tr><td class="k">الحساب المالي</td><td>{{ $account?->name ?? '—' }} ({{ $account?->type==='cash'?'صندوق':'بنك' }})</td><td class="k">التصنيف المحاسبي</td><td>{{ \App\Support\FinanceClassification::label($entry->category) }}</td></tr>
 <tr><td class="k">العقار / الوحدة</td><td colspan="3">{{ $property?->name ?? 'عام على مستوى الشركة' }}@if($unit) — وحدة {{ $unit->code }}@endif</td></tr>
 @if(!empty($externalRef) || $entry->bank_reference)
 <tr><td class="k">الرقم المرجعي الخارجي</td><td>{{ $externalRef ?: '—' }}</td><td class="k">المرجع البنكي / التحويل</td><td>{{ $entry->bank_reference ?: '—' }}</td></tr>
 @endif
</table>
<div class="amount-box">
 <div>المبلغ المصروف</div>
 <div class="amount">{{ $company->money($entry->amount) }}</div>
 <div class="words">{{ \App\Support\ArabicAmount::money(abs((float) $entry->amount), $company->currency) }}</div>
</div>
@if($entry->description)<p style="margin:8px 0"><b>البيان / الغرض من الصرف:</b> {{ $entry->description }}</p>@endif
<table class="doc-sign" role="presentation">
 <tr>
  <td><div class="line"><span class="lbl">أمين الصندوق</span><span class="nm">.........................<br>التوقيع</span></div></td>
  <td style="width:22px"></td>
  <td><div class="line"><span class="lbl">المحاسب / الاعتماد</span><span class="nm">.........................<br>التوقيع والختم</span></div></td>
  <td style="width:22px"></td>
  <td><div class="line"><span class="lbl">توقيع المستلم</span><span class="nm">.........................<br>استلمت المبلغ كاملاً</span></div></td>
 </tr>
</table>
@endsection
