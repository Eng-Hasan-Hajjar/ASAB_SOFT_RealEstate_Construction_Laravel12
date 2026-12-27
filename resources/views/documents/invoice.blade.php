@extends('documents.layout')
@section('doc-title','مطالبة مالية — استحقاق إيجار')
@section('doc-number','رقم المستحق: '.$number)
@section('doc-body')
<table class="doc-kv">
 <tr><td class="k">المستأجر / الدافع</td><td>{{ $contact?->name ?? '—' }}</td><td class="k">تاريخ الإصدار</td><td><span dir="ltr">{{ $invoice->issued_on }}</span></td></tr>
 <tr><td class="k">تاريخ الاستحقاق</td><td><span dir="ltr">{{ $invoice->due_on }}</span></td><td class="k">العقار / الوحدة</td><td>{{ $property?->name ?? '—' }} {{ $unit? ' / '.$unit->code : '' }}</td></tr>
 @if($invoice->period_start)<tr><td class="k">فترة تغطية الإيجار</td><td colspan="3"><span dir="ltr">{{ $invoice->period_start }} → {{ $invoice->period_end }}</span></td></tr>@endif
 @if($invoice->description)<tr><td class="k">البيان</td><td colspan="3">{{ $invoice->description }}</td></tr>@endif
</table>
<div class="amount-box">
 <div>مبلغ الاستحقاق</div>
 <div class="amount">{{ $company->money($invoice->amount) }}</div>
 <div class="words">المسدد فعلياً: {{ $company->money($invoice->paid) }} · المتبقي: {{ $company->money($invoice->balance) }} · الحالة: {{ ['paid'=>'مسدد','partial'=>'مسدد جزئياً','partially_paid'=>'مسدد جزئياً','unpaid'=>'غير مسدد','cancelled'=>'ملغي','void'=>'ملغي'][$invoice->status] ?? $invoice->status }}</div>
</div>
@if($invoice->payments->isNotEmpty())
<h3 style="color:#0B2439;font-size:14px;margin:14px 0 6px">الدفعات المسجلة فعلياً</h3>
<table class="doc-table">
 <thead><tr><th>تاريخ الدفع الفعلي</th><th>الطريقة</th><th>المرجع</th><th>المبلغ</th></tr></thead>
 <tbody>
 @foreach($invoice->payments as $p)
  <tr><td><span dir="ltr">{{ $p->paid_on }}</span></td><td>{{ \App\Support\PaymentMethods::label($company->id ?? null,$p->method) }}</td><td>{{ $p->reference ?? '—' }}</td><td>{{ $company->money($p->amount) }}</td></tr>
 @endforeach
 </tbody>
</table>
@endif
<p style="font-size:11px;color:#52687c;margin:8px 0 0">مطالبة مالية داخلية لاستحقاق الإيجار — لا تُعد سند قبض ولا مستنداً ضريبياً إلكترونياً معتمداً. السند الضريبي أو الإيصال الرسمي خارج نطاق هذا المستند التشغيلي.</p>
<div class="sign-row">
 <div class="sign-cell">إعداد<br>.....................</div>
 <div class="sign-cell">اعتماد<br>.....................</div>
</div>
@endsection
