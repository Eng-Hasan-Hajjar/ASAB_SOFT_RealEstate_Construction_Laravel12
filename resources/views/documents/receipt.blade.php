@extends('documents.layout')
@section('doc-title','سند قبض')
@section('doc-number','رقم السند الآلي: '.$number)
@section('doc-body')
@if($payment->amount < 0 || $payment->reverses_payment_id)
 <div class="doc-banner" style="border:2px solid #b91c1c;color:#b91c1c">إشعار عكس / استرداد دفعة — المبلغ بالسالب لأنها حركة عكسية على سند سابق.</div>
@endif
<table class="doc-kv">
 <tr><td class="k">استلمنا من</td><td>{{ $contact?->name ?? '—' }}</td><td class="k">تاريخ الدفع</td><td><span dir="ltr">{{ $payment->paid_on }}</span></td></tr>
 <tr><td class="k">طريقة الدفع</td><td>{{ \App\Support\PaymentMethods::label($company->id, $payment->method) }}</td><td class="k">الحساب المالي</td><td>{{ $account?->name ?? '—' }}{{ $account ? ' ('.($account->type==='cash'?'صندوق':'بنك').')' : '' }}</td></tr>
 <tr><td class="k">الفاتورة المرجعية</td><td>{{ $invoice?->number ?? '—' }}</td><td class="k">رقم العقد</td><td>{{ $lease?->contract_number ?? '—' }}</td></tr>
 <tr><td class="k">العقار / الوحدة</td><td colspan="3">{{ $property?->name ?? '—' }}@if($unit) — وحدة {{ $unit->code }}@endif</td></tr>
 @if(!empty($externalRef))<tr><td class="k">الرقم المرجعي الخارجي</td><td>{{ $externalRef }}</td><td class="k">مرجع التحويل / الإيصال</td><td>{{ $payment->reference ?: '—' }}</td></tr>
 @elseif($payment->reference)<tr><td class="k">مرجع التحويل / الإيصال</td><td colspan="3">{{ $payment->reference }}</td></tr>@endif
</table>
<div class="amount-box">
 <div>{{ $payment->amount < 0 ? 'مبلغ العكس المسترد' : 'المبلغ المستلم' }}</div>
 <div class="amount">{{ $company->money(abs((float) $payment->amount)) }}</div>
 <div class="words">{{ \App\Support\ArabicAmount::money(abs((float) $payment->amount), $company->currency) }}</div>
 @if($invoice)
 <div class="words" style="margin-top:6px">إجمالي الفاتورة: {{ $company->money($invoice->amount) }} · المدفوع حتى تاريخه: {{ $company->money($invoice->paid) }} · المتبقي: {{ $company->money($invoice->balance) }}</div>
 @endif
</div>
@if($payment->notes)<p style="margin:8px 0"><b>ملاحظات:</b> {{ $payment->notes }}</p>@endif
<table class="doc-sign" role="presentation">
 <tr>
  <td><div class="line"><span class="lbl">المستلم (المنشئ)</span><span class="nm">{{ $receiver ?: '.........................' }}</span></div></td>
  <td style="width:22px"></td>
  <td><div class="line"><span class="lbl">المحاسب</span><span class="nm">.........................<br>التوقيع والختم</span></div></td>
  <td style="width:22px"></td>
  <td><div class="line"><span class="lbl">توقيع الدافع</span><span class="nm">.........................<br>بعد الاستلام</span></div></td>
 </tr>
</table>
@endsection
