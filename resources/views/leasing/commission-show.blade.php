@extends('layouts.app')
@section('title','عمولة '.$record->number)
@section('content')
@php($company=\App\Support\Workspace::company())
<div class="page-heading"><div><span class="eyebrow">COMMISSION · {{ $record->number }}</span><h1>{{ $record->payer_name }}</h1><p>{{ $record->property?->name }}{{ $record->unit?' / '.$record->unit->code:'' }}{{ $record->lease?' · عقد '.$record->lease->contract_number:'' }}</p></div>
 <div class="doc-actions">@if(in_array($record->status,['due','partial'],true))<a class="btn btn-primary" href="{{ route('vouchers.create',['type'=>'receipt','kind'=>'commission','brokerage_commission_id'=>$record->id]) }}">تسجيل قبض بسند</a>@endif<a class="btn btn-outline" href="{{ route('commissions.index') }}">العمولات</a></div></div>
<div class="finance-tiles"><div class="stat-card"><span>المستحق</span><strong>{{ $company->money($record->amount) }}</strong><small class="muted">{{ $record->basis==='percent' ? number_format((float)$record->percent,3).'% من '.$company->money($record->base_amount) : 'مبلغ محدد' }}</small></div><div class="stat-card"><span>المقبوض (سندات مرحّلة)</span><strong>{{ $company->money($record->paidAmount()) }}</strong></div><div class="stat-card"><span>المتبقي</span><strong>{{ $company->money($record->remaining()) }}</strong><small class="muted">{{ \App\Models\BrokerageCommission::STATUS_LABELS[$record->status] }}</small></div></div>
<section class="panel"><div class="panel-head"><h3>سندات القبض</h3></div><div class="simple-list">@forelse($record->vouchers as $v)<a class="simple-row" href="{{ route('vouchers.show',$v->id) }}" target="_blank"><div><b>{{ $v->number }}</b><small>{{ $v->voucher_date?->format('Y-m-d') }} · {{ \App\Models\Voucher::STATUS_LABELS[$v->status] }}</small></div><span>{{ $company->money($v->amount) }}</span></a>@empty<div class="empty-small">لا توجد سندات بعد.</div>@endforelse</div>
 <p class="tiny-label">مرجع الاتفاق: {{ $record->agreement_reference ?: '—' }} @if($record->notes)· {{ $record->notes }}@endif</p></section>
@if(in_array(\App\Support\Workspace::role(),['company_admin','manager'],true) && $record->status!=='cancelled')
<form method="POST" action="{{ route('commissions.cancel',$record->id) }}" class="panel js-confirm" data-confirm="إلغاء استحقاق العمولة؟" style="margin-top:16px;display:flex;gap:8px">@csrf<input name="reason" required minlength="5" maxlength="500" placeholder="سبب الإلغاء"><button class="btn btn-outline" type="submit">إلغاء الاستحقاق</button></form>
@endif
@endsection
