@extends('documents.layout')
@section('doc-title','سند قبض')
@section('doc-number','رقم السند: '.$number)
@section('doc-body')
<table class="doc-kv">
 <tr><td class="k">استلمنا من</td><td>{{ $contact?->name ?? '—' }}</td><td class="k">تاريخ الدفع</td><td>{{ $payment->paid_on }}</td></tr>
 <tr><td class="k">الفاتورة</td><td>{{ $invoice?->number ?? '—' }}</td><td class="k">طريقة الدفع</td><td>{{ ['cash'=>'نقداً','transfer'=>'تحويل بنكي','cheque'=>'شيك','card'=>'بطاقة'][$payment->method] ?? $payment->method }}</td></tr>
 <tr><td class="k">العقار / الوحدة</td><td>{{ $property?->name ?? '—' }} {{ $unit? ' / '.$unit->code : '' }}</td><td class="k">رقم العقد</td><td>{{ $lease?->contract_number ?? '—' }}</td></tr>
 @if($payment->reference)<tr><td class="k">مرجع العملية</td><td colspan="3">{{ $payment->reference }}</td></tr>@endif
</table>
<div class="amount-box">
 <div>المبلغ المستلم</div>
 <div class="amount">{{ $company->money($payment->amount) }}</div>
 @if($invoice)
 <div class="words">إجمالي الفاتورة: {{ $company->money($invoice->amount) }} · المدفوع حتى تاريخه: {{ $company->money($invoice->paid) }} · المتبقي: {{ $company->money($invoice->balance) }}</div>
 @endif
</div>
@if($payment->notes)<p><b>ملاحظات:</b> {{ $payment->notes }}</p>@endif
<div class="sign-row">
 <div class="sign-cell">المستلم<br>{{ $receiver ?? '.....................' }}</div>
 <div class="sign-cell">المحاسب<br>.....................</div>
 <div class="sign-cell">الاعتماد<br>.....................</div>
</div>
@endsection
