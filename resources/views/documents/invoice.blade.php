@extends('documents.layout')
@section('doc-title','فاتورة')
@section('doc-number','رقم الفاتورة: '.$number)
@section('doc-body')
<table class="doc-kv">
 <tr><td class="k">العميل</td><td>{{ $contact?->name ?? '—' }}</td><td class="k">تاريخ الإصدار</td><td>{{ $invoice->issued_on }}</td></tr>
 <tr><td class="k">تاريخ الاستحقاق</td><td>{{ $invoice->due_on }}</td><td class="k">العقار / الوحدة</td><td>{{ $property?->name ?? '—' }} {{ $unit? ' / '.$unit->code : '' }}</td></tr>
 @if($invoice->period_start)<tr><td class="k">فترة الإيجار</td><td colspan="3">{{ $invoice->period_start }} → {{ $invoice->period_end }}</td></tr>@endif
 @if($invoice->description)<tr><td class="k">البيان</td><td colspan="3">{{ $invoice->description }}</td></tr>@endif
</table>
<div class="amount-box">
 <div>قيمة الفاتورة</div>
 <div class="amount">{{ $company->money($invoice->amount) }}</div>
 <div class="words">المدفوع: {{ $company->money($invoice->paid) }} · المتبقي: {{ $company->money($invoice->balance) }} · الحالة: {{ ['paid'=>'مسددة','partial'=>'مسددة جزئياً','unpaid'=>'غير مسددة','cancelled'=>'ملغاة'][$invoice->status] ?? $invoice->status }}</div>
</div>
@if($invoice->payments->isNotEmpty())
<h3 style="color:#0B2439;font-size:14px;margin:14px 0 6px">الدفعات المسجلة</h3>
<table class="doc-table">
 <thead><tr><th>التاريخ</th><th>الطريقة</th><th>المرجع</th><th>المبلغ</th></tr></thead>
 <tbody>
 @foreach($invoice->payments as $p)
  <tr><td>{{ $p->paid_on }}</td><td>{{ ['cash'=>'نقداً','transfer'=>'تحويل','cheque'=>'شيك','card'=>'بطاقة'][$p->method] ?? $p->method }}</td><td>{{ $p->reference ?? '—' }}</td><td>{{ $company->money($p->amount) }}</td></tr>
 @endforeach
 </tbody>
</table>
@endif
<div class="sign-row">
 <div class="sign-cell">إعداد<br>.....................</div>
 <div class="sign-cell">اعتماد<br>.....................</div>
</div>
@endsection
