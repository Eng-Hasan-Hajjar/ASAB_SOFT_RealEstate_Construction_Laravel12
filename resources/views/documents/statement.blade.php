@extends('documents.layout')
@section('doc-title','كشف حساب مستأجر')
@section('doc-number','رقم الكشف: '.$number.' · الفترة: '.$from.' → '.$to)
@section('doc-body')
<table class="doc-kv">
 <tr><td class="k">العميل</td><td>{{ $contact->name }}</td><td class="k">الجوال</td><td>{{ $contact->phone ?? '—' }}</td></tr>
</table>
<h3 style="color:#0B2439;font-size:14px;margin:14px 0 6px">الفواتير خلال الفترة</h3>
<table class="doc-table">
 <thead><tr><th>رقم الفاتورة</th><th>تاريخ الإصدار</th><th>الاستحقاق</th><th>العقار / الوحدة</th><th>المبلغ</th><th>المدفوع</th><th>الحالة</th></tr></thead>
 <tbody>
 @forelse($invoices as $inv)
  <tr>
   <td>{{ $inv->number }}</td><td>{{ $inv->issued_on }}</td><td>{{ $inv->due_on }}</td>
   <td>{{ $inv->lease?->unit?->property?->name ?? '—' }}{{ $inv->lease?->unit ? ' / '.$inv->lease->unit->code : '' }}</td>
   <td>{{ $company->money($inv->amount) }}</td><td>{{ $company->money($inv->payments->sum('amount')) }}</td>
   <td>{{ ['paid'=>'مسددة','partial'=>'جزئية','unpaid'=>'غير مسددة','cancelled'=>'ملغاة'][$inv->status] ?? $inv->status }}</td>
  </tr>
 @empty
  <tr><td colspan="7">لا توجد فواتير في هذه الفترة.</td></tr>
 @endforelse
 </tbody>
</table>
@if($payments->isNotEmpty())
<h3 style="color:#0B2439;font-size:14px;margin:14px 0 6px">الدفعات المسجلة خلال الفترة</h3>
<table class="doc-table">
 <thead><tr><th>التاريخ</th><th>الفاتورة</th><th>الطريقة</th><th>المبلغ</th></tr></thead>
 <tbody>
 @foreach($payments as $p)
  <tr><td>{{ $p->paid_on }}</td><td>{{ $invoices->firstWhere('id',$p->invoice_id)?->number ?? $p->invoice_id }}</td><td>{{ ['cash'=>'نقداً','transfer'=>'تحويل','cheque'=>'شيك','card'=>'بطاقة'][$p->method] ?? $p->method }}</td><td>{{ $company->money($p->amount) }}</td></tr>
 @endforeach
 </tbody>
</table>
@endif
<div class="amount-box">
 <div class="words">إجمالي الفواتير: {{ $company->money($totalInvoiced) }} · إجمالي المدفوع: {{ $company->money($totalPaid) }}</div>
 <div class="amount">الرصيد المستحق: {{ $company->money($balance) }}</div>
</div>
<div class="sign-row">
 <div class="sign-cell">إعداد<br>.....................</div>
 <div class="sign-cell">مراجعة<br>.....................</div>
 <div class="sign-cell">توقيع العميل بالاطلاع<br>.....................</div>
</div>
@endsection
