@extends('documents.layout')
@section('doc-title','سند قبض')
@section('doc-number','رقم السند الآلي: '.$receipt->number)
@section('doc-body')
@php
  $firstLease = $receipt->lease ?? $receipt->payments->whereNull('reverses_payment_id')->first()?->invoice?->lease;
@endphp
@if($receipt->isVoided())
 <div class="doc-banner" style="border:2px solid #c00;color:#c00"><b>سند ملغى</b> بتاريخ {{ $receipt->voided_at->format('Y-m-d H:i') }}{{ $receipt->voider ? ' بواسطة '.$receipt->voider->name : '' }} — السبب: {{ $receipt->void_reason }}<br><small>أُلغيت الدفعات بقيود عكسية؛ السجل الأصلي محفوظ.</small></div>
@endif
<table class="doc-kv">
 <tr><td class="k">استلمنا من</td><td>{{ $receipt->contact?->name ?? '—' }}{{ $receipt->contact?->phone ? ' — '.$receipt->contact->phone : '' }}</td><td class="k">تاريخ القبض</td><td><span dir="ltr">{{ $receipt->paid_on?->format('Y-m-d') }}</span></td></tr>
 <tr><td class="k">طريقة الدفع</td><td>{{ \App\Support\PaymentMethods::label($company->id, $receipt->method) }}</td><td class="k">الحساب المالي</td><td>{{ $receipt->account?->name ?? '—' }}</td></tr>
 @if($firstLease || $receipt->lease_id)
 <tr><td class="k">العقد</td><td>{{ $firstLease?->contract_number ?? '—' }}</td><td class="k">العقار / الوحدة</td><td>{{ $firstLease?->unit?->property?->name }} / {{ $firstLease?->unit?->code }}</td></tr>
 @endif
 <tr><td class="k">الرقم المرجعي الخارجي</td><td>{{ $receipt->external_ref ?: '—' }}</td><td class="k">مرجع التحويل / الإيصال</td><td>{{ $receipt->reference ?: '—' }}</td></tr>
@if($receipt->coverage_from || $receipt->coverage_to)
 <tr><td class="k">فترة تغطية الإيجار (اختياري)</td><td colspan="3"><span dir="ltr">{{ $receipt->coverage_from?->format('Y-m-d') ?? '—' }} → {{ $receipt->coverage_to?->format('Y-m-d') ?? '—' }}</span></td></tr>
@endif
</table>
<div class="amount-box">
 <div>المبلغ المستلم</div>
 <div class="amount">{{ $company->money($receipt->amount) }}</div>
 <div class="words">{{ \App\Support\ArabicAmount::money($receipt->amount, $company->currency) }}</div>
</div>
<table class="doc-table">
 <thead><tr><th>مرجع الاستحقاق</th><th>العقد / الوحدة</th><th>قيمة الاستحقاق</th><th>المسدد بهذا السند</th><th>المتبقي بعد السداد</th></tr></thead>
 <tbody>
 @foreach($receipt->payments as $p)
  <tr @if($p->reverses_payment_id || $p->amount < 0) style="color:#b91c1c" @endif>
   <td>{{ $p->invoice?->number }}@if($p->reverses_payment_id) (عكس) @endif</td>
   <td>{{ $p->invoice?->lease?->contract_number ?? '—' }}{{ $p->invoice?->lease?->unit ? ' / '.$p->invoice->lease->unit->code : '' }}</td>
   <td>{{ $company->money($p->invoice?->amount) }}</td>
   <td>{{ $company->money($p->amount) }}</td>
   <td>{{ $company->money($p->invoice?->balance) }}</td>
  </tr>
 @endforeach
 </tbody>
</table>
@if($receipt->notes)<p style="margin:8px 0"><b>البيان:</b> {{ $receipt->notes }}</p>@endif
<p style="font-size:10px;color:#52687c;margin:6px 0 0">سند قبض لاستلام مبلغ فعلي — مستند تحصيل داخلي وليس مستنداً ضريبياً إلكترونياً. فترة التغطية الإيجارية (عند إدخالها) مستقلة عن تاريخ القبض الفعلي.</p>
<table class="doc-sign" role="presentation">
 <tr>
  <td><div class="line"><span class="lbl">المستلم (المنشئ)</span><span class="nm">{{ $receipt->creator?->name ?: '.........................' }}</span></div></td>
  <td style="width:22px"></td>
  <td><div class="line"><span class="lbl">المحاسب</span><span class="nm">.........................<br>التوقيع والختم</span></div></td>
  <td style="width:22px"></td>
  <td><div class="line"><span class="lbl">توقيع الدافع</span><span class="nm">.........................<br>بعد الاستلام</span></div></td>
 </tr>
</table>
@unless($pdfMode ?? false)
<div class="no-print" style="margin:22px auto 0;max-width:820px;padding:14px 18px;border:1px dashed #c8d3de;border-radius:10px;background:#f8fafc;font-family:Tahoma,Arial,sans-serif">
 <p style="margin:0 0 10px"><a href="{{ route('quick-receipt.preprinted',$receipt->id) }}" target="_blank">طباعة على سند مطبوع مسبقاً (قالب الشركة)</a> · <a href="{{ route('quick-receipt.index') }}">سند قبض جديد</a></p>
 @if(!$receipt->isVoided() && in_array(\App\Support\Workspace::role(),['company_admin','manager'],true))
 <form method="POST" action="{{ route('quick-receipt.void',$receipt->id) }}" class="js-confirm" data-confirm="سيُلغى السند بقيود عكسية ولن يُحذف. متابعة؟" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
  @csrf
  <label for="voidReason"><b>إلغاء السند</b></label>
  <input id="voidReason" name="reason" required minlength="5" maxlength="500" placeholder="سبب الإلغاء (إلزامي)" style="flex:1;min-width:220px;padding:8px;border:1px solid #c8d3de;border-radius:6px">
  <button type="submit" style="padding:8px 14px;border:1px solid #c00;color:#c00;background:#fff;border-radius:6px;cursor:pointer">إلغاء بقيد عكسي</button>
 </form>
 @if($errors->any())<p style="color:#c00">{{ $errors->first() }}</p>@endif
 @endif
</div>
@endunless
@endsection
