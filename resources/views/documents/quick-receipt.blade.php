@extends('documents.layout')
@php($methods = \App\Models\QuickReceipt::methodLabels())
@section('doc-title','سند قبض')
@section('doc-number','رقم السند: '.$receipt->number)
@section('doc-body')
@if($receipt->isVoided())
 <div style="border:2px solid #c00;color:#c00;border-radius:8px;padding:10px 14px;margin-bottom:12px;text-align:center"><b>سند ملغى</b> بتاريخ {{ $receipt->voided_at->format('Y-m-d H:i') }}{{ $receipt->voider ? ' بواسطة '.$receipt->voider->name : '' }} — السبب: {{ $receipt->void_reason }}<br><small>أُلغيت الدفعات بقيود عكسية؛ السجل الأصلي محفوظ.</small></div>
@endif
<table class="doc-kv">
 <tr><td class="k">استلمنا من</td><td>{{ $receipt->contact?->name ?? '—' }}</td><td class="k">تاريخ القبض</td><td>{{ $receipt->paid_on?->format('Y-m-d') }}</td></tr>
 <tr><td class="k">طريقة الدفع</td><td>{{ $methods[$receipt->method] ?? $receipt->method }}</td><td class="k">الحساب</td><td>{{ $receipt->account?->name ?? '—' }}</td></tr>
 @if($receipt->lease)<tr><td class="k">العقد</td><td>{{ $receipt->lease->contract_number }}</td><td class="k">العقار / الوحدة</td><td>{{ $receipt->lease->unit?->property?->name }} / {{ $receipt->lease->unit?->code }}</td></tr>@endif
 @if($receipt->reference)<tr><td class="k">مرجع العملية</td><td colspan="3">{{ $receipt->reference }}</td></tr>@endif
</table>
<div class="amount-box">
 <div>المبلغ المستلم</div>
 <div class="amount">{{ $company->money($receipt->amount) }}</div>
</div>
<table class="doc-table">
 <thead><tr><th>الفاتورة</th><th>العقد / الوحدة</th><th>قيمة الفاتورة</th><th>المسدد بهذا السند</th><th>المتبقي بعد السداد</th></tr></thead>
 <tbody>
 @foreach($receipt->payments as $p)
  <tr @if($p->reverses_payment_id) style="color:#c00" @endif>
   <td>{{ $p->invoice?->number }}</td>
   <td>{{ $p->invoice?->lease?->contract_number ?? '—' }}{{ $p->invoice?->lease?->unit ? ' / '.$p->invoice->lease->unit->code : '' }}</td>
   <td>{{ $company->money($p->invoice?->amount) }}</td>
   <td>{{ $company->money($p->amount) }}</td>
   <td>{{ $company->money($p->invoice?->balance) }}</td>
  </tr>
 @endforeach
 </tbody>
</table>
@if($receipt->notes)<p><b>ملاحظات:</b> {{ $receipt->notes }}</p>@endif
<div class="sign-row">
 <div class="sign-cell">المستلم<br>{{ $receipt->creator?->name ?? '.....................' }}</div>
 <div class="sign-cell">المحاسب<br>.....................</div>
 <div class="sign-cell">توقيع الدافع<br>.....................</div>
</div>
@unless($pdfMode ?? false)
<div class="no-print" style="margin-top:22px;padding-top:14px;border-top:1px dashed #c8d3de;font-family:Tahoma,Arial,sans-serif">
 <style>@media print{.no-print{display:none!important}}</style>
 <p><a href="{{ route('quick-receipt.preprinted',$receipt->id) }}" target="_blank">🖨 طباعة على سند مطبوع مسبقاً (قالب الشركة)</a> · <a href="{{ route('quick-receipt.index') }}">سند قبض جديد</a></p>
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
