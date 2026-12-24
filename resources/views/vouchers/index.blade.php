@extends('layouts.app')
@section('title','سجل السندات')
@section('content')
@php($company=\App\Support\Workspace::company())
<div class="page-heading">
 <div><span class="eyebrow">VOUCHERS REGISTER</span><h1>السندات</h1><p>سندات القبض المباشرة وسندات الصرف. كل سند مرحّل له قيد واحد في الحركات المالية؛ الإلغاء بقيد عكسي فقط. سندات قبض الإيجار من المستحقات موجودة في «سند قبض سريع».</p></div>
 <div class="doc-actions"><a class="btn btn-primary" href="{{ route('vouchers.create','receipt') }}">+ سند قبض مباشر</a><a class="btn btn-primary" href="{{ route('vouchers.create','disbursement') }}">+ سند صرف جديد</a><a class="btn btn-outline" href="{{ route('quick-receipt.index') }}">قبض إيجار</a></div>
</div>
<nav class="v11-chips" aria-label="تصفية سريعة">
 <a class="v11-chip {{ empty($f['type'])&&empty($f['status'])?'is-on':'' }}" href="{{ route('vouchers.index') }}">الكل</a>
 <a class="v11-chip {{ ($f['type']??'')==='receipt'?'is-on':'' }}" href="{{ route('vouchers.index',['type'=>'receipt']) }}">سندات القبض</a>
 <a class="v11-chip {{ ($f['type']??'')==='disbursement'?'is-on':'' }}" href="{{ route('vouchers.index',['type'=>'disbursement']) }}">سندات الصرف</a>
 <a class="v11-chip {{ ($f['status']??'')==='pending_approval'?'is-on':'' }}" href="{{ route('vouchers.index',['status'=>'pending_approval']) }}">بانتظار الاعتماد ({{ $totals['pending'] }})</a>
 <a class="v11-chip {{ ($f['scope']??'')==='general'?'is-on':'' }}" href="{{ route('vouchers.index',['scope'=>'general','type'=>'disbursement']) }}">مصروفات عامة للشركة</a>
 <a class="v11-chip {{ ($f['status']??'')==='voided'?'is-on':'' }}" href="{{ route('vouchers.index',['status'=>'voided']) }}">الملغاة</a>
</nav>
<form class="v12-filterbar" method="GET" action="{{ route('vouchers.index') }}">
 <label>النوع<select name="type" data-native><option value="">الكل</option>@foreach(\App\Models\Voucher::TYPE_LABELS as $k=>$l)<option value="{{ $k }}" @selected(($f['type']??'')===$k)>{{ $l }}</option>@endforeach</select></label>
 <label>التصنيف<select name="kind" data-native><option value="">الكل</option>
  <optgroup label="قبض">@foreach(\App\Support\VoucherKinds::options('receipt',$company->id) as $k=>$l)<option value="{{ $k }}" @selected(($f['kind']??'')===$k)>{{ $l }}</option>@endforeach</optgroup>
  <optgroup label="صرف">@foreach(\App\Support\VoucherKinds::options('disbursement',$company->id) as $k=>$l)<option value="{{ $k }}" @selected(($f['kind']??'')===$k)>{{ $l }}</option>@endforeach</optgroup>
 </select></label>
 <label>الحالة<select name="status" data-native><option value="">الكل</option>@foreach(\App\Models\Voucher::STATUS_LABELS as $k=>$l)<option value="{{ $k }}" @selected(($f['status']??'')===$k)>{{ $l }}</option>@endforeach</select></label>
 <label>العقار<select name="property_id" id="fProp" data-native><option value="">الكل</option>@foreach($properties as $p)<option value="{{ $p->id }}" @selected((int)($f['property_id']??0)===$p->id)>{{ $p->name }}</option>@endforeach</select></label>
 <label>النطاق<select name="scope" data-native><option value="">الكل</option><option value="general" @selected(($f['scope']??'')==='general')>عام للشركة</option><option value="property_common" @selected(($f['scope']??'')==='property_common')>عقار بلا وحدة</option><option value="unit" @selected(($f['scope']??'')==='unit')>وحدة محددة</option></select></label>
 <label>من<input type="date" name="from" value="{{ $f['from']??'' }}"></label><label>إلى<input type="date" name="to" value="{{ $f['to']??'' }}"></label>
 <label>بحث<input name="q" value="{{ $f['q']??'' }}" placeholder="رقم السند / الطرف / المرجع"></label>
 @foreach(['unit_id','maintenance_ticket_id','worker_id','contact_id','lease_id','treatment'] as $hidden)@if(!empty($f[$hidden]))<input type="hidden" name="{{ $hidden }}" value="{{ $f[$hidden] }}">@endif @endforeach
 <button class="btn btn-primary">تطبيق</button><a class="btn btn-link" href="{{ route('vouchers.index') }}">مسح</a>
</form>
<div class="finance-tiles">
 <div class="stat-card"><span>مجموع سندات القبض المرحّلة</span><strong>{{ $company->money($totals['receipts']) }}</strong><small class="muted">ضمن الفلتر الحالي؛ يشمل التأمين والأمانات (ليست كلها إيراداً)</small></div>
 <div class="stat-card"><span>مجموع سندات الصرف المرحّلة</span><strong>{{ $company->money($totals['disbursements']) }}</strong><small class="muted">يشمل رد التأمين وتسليم أمانات الملاك إن وُجدت</small></div>
 <div class="stat-card"><span>عدد السندات</span><strong>{{ $vouchers->total() }}</strong></div>
</div>
<section class="panel table-panel"><div class="table-scroll"><table class="data-table">
 <thead><tr><th>الرقم</th><th>النوع</th><th>التصنيف</th><th>التاريخ</th><th>الطرف</th><th>المكان</th><th>الحساب</th><th>المبلغ</th><th>الحالة</th><th></th></tr></thead>
 <tbody>
 @forelse($vouchers as $v)
  <tr @class(['is-overdue'=>$v->status==='pending_approval'])>
   <td><b>{{ $v->number }}</b>@if($v->external_ref)<br><small class="tiny-label">مرجع خارجي: {{ $v->external_ref }}</small>@endif</td><td>{{ \App\Models\Voucher::TYPE_LABELS[$v->voucher_type] }}</td><td>{{ $v->kindLabel() }}</td>
   <td>{{ $v->voucher_date?->format('Y-m-d') }}</td><td>{{ $v->party_name }}<br><small class="tiny-label">{{ $v->party_phone }}</small></td>
   <td>{{ $v->property ? $v->property->name.($v->unit?' / '.$v->unit->code:' (عام العقار)') : 'عام الشركة' }}</td>
   <td>{{ $v->account?->name }}</td><td>{{ $company->money($v->amount) }}</td>
   <td><span class="status-pill">{{ \App\Models\Voucher::STATUS_LABELS[$v->status] ?? $v->status }}</span></td>
   <td><a class="table-action" href="{{ route('vouchers.show',$v->id) }}" target="_blank">عرض/طباعة</a></td>
  </tr>
 @empty
  <tr><td colspan="10" class="empty-small">لا توجد سندات مطابقة.</td></tr>
 @endforelse
 </tbody></table></div>{{ $vouchers->links() }}</section>
@endsection
