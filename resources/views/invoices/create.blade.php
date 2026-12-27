@extends('layouts.app')
@section('title','إصدار مطالبة مالية')
@section('content')
<div class="page-heading"><div><span class="eyebrow">RENT DUE / PAYMENT REQUEST</span><h1>مطالبة مالية جديدة (استحقاق إيجار)</h1><p>مطالبة مالية داخلية قابلة للتحصيل — لا تُسجَّل كقبض مالي حتى يُستلم المبلغ ويُصدر له سند قبض، وليست مستنداً ضريبياً إلكترونياً معتمداً.</p></div><a href="{{ route('invoices.index') }}" class="btn btn-outline">رجوع للمستحقات</a></div>
<form class="panel edit-panel" action="{{ route('invoices.store') }}" method="POST">@csrf<div class="panel-head"><h3>بيانات المطالبة المالية</h3></div><div class="form-grid">
<div class="form-field"><label>المستأجر *</label><select name="contact_id" required data-searchable><option value="">اختر المستأجر</option>@foreach($contacts as $c)<option value="{{ $c->id }}" @selected(old('contact_id')==$c->id)>{{ $c->name }}</option>@endforeach</select></div>
<div class="form-field"><label>العقد المرتبط (اختياري)</label><select name="lease_id" data-searchable><option value="">مطالبة مالية دون عقد</option>@foreach($leases as $l)<option value="{{ $l->id }}" @selected(old('lease_id')==$l->id)>{{ $l->contract_number }}</option>@endforeach</select></div>
<div class="form-field"><label>المبلغ المستحق *</label><input type="number" step="0.001" min="0.001" name="amount" dir="ltr" value="{{ old('amount') }}" required></div>
<div class="form-field"><label>تاريخ الإصدار *</label><input type="date" name="issued_on" dir="ltr" value="{{ old('issued_on',today()->toDateString()) }}" required></div>
<div class="form-field"><label>تاريخ الاستحقاق *</label><input type="date" name="due_on" dir="ltr" value="{{ old('due_on',today()->addMonth()->toDateString()) }}" required></div>
<div class="form-field"><label>بداية فترة تغطية الإيجار (اختياري)</label><input type="date" name="period_start" dir="ltr" value="{{ old('period_start') }}"></div>
<div class="form-field"><label>نهاية فترة تغطية الإيجار (اختياري)</label><input type="date" name="period_end" dir="ltr" value="{{ old('period_end') }}"></div>
<div class="form-field wide"><label>البيان / الوصف</label><textarea name="description" rows="3">{{ old('description') }}</textarea></div></div><div class="form-actions"><button class="btn btn-primary">حفظ وإصدار المطالبة المالية</button></div></form>
@endsection
