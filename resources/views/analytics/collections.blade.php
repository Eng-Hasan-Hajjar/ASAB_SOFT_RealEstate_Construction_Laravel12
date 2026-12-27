@extends('layouts.app')
@section('title','سجل التحصيلات')
@section('content')
<div class="page-heading"><div><span class="eyebrow">PAYMENT EVIDENCE / READ ONLY</span><h1>سجل التحصيلات</h1><p>دفعات استحقاقات الإيجار الفعلية خلال الفترة. القيد العكسي يظهر بإشارته، ولا ينشئ هذا العرض أي سند أو قيد جديد.</p></div><a class="btn btn-outline" href="{{ route('analytics.index',$scope->queryParameters()) }}">عودة للإحصائيات</a></div>
@include('analytics._tabs')
@include('analytics._filters')
<div class="finance-tiles"><div class="stat-card"><span>إجمالي الدفعات</span><strong>{{ \App\Support\Workspace::company()->money($total) }}</strong></div><div class="stat-card"><span>عدد الدفعات</span><strong>{{ number_format($count) }}</strong><small>الفترة {{ $scope->label() }}</small></div></div>
<section class="panel table-panel"><div class="table-scroll"><table class="data-table"><thead><tr><th>الدفع</th><th>المستحق الإيجاري</th><th>المستأجر</th><th>العقار / الوحدة</th><th>المبلغ</th><th>الطريقة</th><th>الترحيل</th><th></th></tr></thead><tbody>
@forelse($payments as $payment)<tr><td dir="ltr">{{ $payment->paid_on }}</td><td>{{ $payment->invoice?->number }}</td><td>{{ $payment->invoice?->contact?->name }}</td><td>{{ $payment->invoice?->lease?->unit?->property?->name??'—' }} / {{ $payment->invoice?->lease?->unit?->code??'—' }}</td><td>{{ \App\Support\Workspace::company()->money($payment->amount) }}</td><td>{{ $payment->method }}</td><td>{{ $payment->ledgerEntry?'مرحلة':'تحتاج تسوية' }}</td><td><a class="table-action" href="{{ route('invoices.show',$payment->invoice_id) }}">الاستحقاق</a>@if($payment->ledgerEntry)<a class="table-action" target="_blank" href="{{ route('documents.receipt',$payment->id) }}">السند</a>@endif</td></tr>@empty<tr><td colspan="8" class="empty-small">لا توجد دفعات في الفترة والنطاق المختارين.</td></tr>@endforelse
</tbody></table></div>{{ $payments->links() }}</section>
@endsection
