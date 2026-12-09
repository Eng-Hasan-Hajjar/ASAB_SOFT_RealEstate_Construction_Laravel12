@extends('layouts.app')
@section('title','تأمين '.$record->number)
@section('content')
@php($company=\App\Support\Workspace::company())
@php($mgr=in_array(\App\Support\Workspace::role(),['company_admin','manager'],true))
<div class="page-heading"><div><span class="eyebrow">SECURITY DEPOSIT · {{ $record->number }}</span><h1>{{ $record->payer_name }}</h1><p>{{ $record->property?->name }}{{ $record->unit?' / '.$record->unit->code:'' }}{{ $record->lease?' · عقد '.$record->lease->contract_number:'' }} · {{ \App\Models\SecurityDeposit::HOLDERS[$record->holder] }}{{ $record->holder_name?' — '.$record->holder_name:'' }}</p></div>
 <div class="doc-actions">@if($record->holder==='company' && !in_array($record->status,['settled','cancelled'],true))
  @if($record->received() + 0.0004 < (float)$record->amount)<a class="btn btn-primary" href="{{ route('vouchers.create',['type'=>'receipt','kind'=>'security_deposit','security_deposit_id'=>$record->id]) }}">قبض التأمين</a>@endif
  @if($record->heldBalance()>0)<a class="btn btn-primary" href="{{ route('vouchers.create',['type'=>'disbursement','kind'=>'deposit_refund','security_deposit_id'=>$record->id]) }}">رد التأمين (سند صرف)</a>@endif
 @endif<a class="btn btn-outline" href="{{ route('deposits.index') }}">التأمينات</a></div></div>
@if($record->holder!=='company')<div class="flash" role="status">هذا التأمين محفوظ لدى {{ \App\Models\SecurityDeposit::HOLDERS[$record->holder] }}{{ $record->external_reference ? ' — مرجع: '.$record->external_reference : '' }}. لا يُقبض أو يُرد من حسابات الشركة ولا يظهر في أرصدتها.</div>@endif
<div class="finance-tiles"><div class="stat-card"><span>المتفق عليه</span><strong>{{ $company->money($record->amount) }}</strong></div><div class="stat-card"><span>المقبوض</span><strong>{{ $company->money($record->received()) }}</strong></div><div class="stat-card"><span>المردود</span><strong>{{ $company->money($record->refunded()) }}</strong></div><div class="stat-card"><span>خصومات معتمدة</span><strong>{{ $company->money($record->approvedDeductions()) }}</strong></div><div class="stat-card"><span>الرصيد المحفوظ (التزام)</span><strong>{{ $company->money($record->heldBalance()) }}</strong><small class="muted">{{ \App\Models\SecurityDeposit::STATUS_LABELS[$record->status] }}</small></div></div>
<div class="content-grid">
<section class="panel"><div class="panel-head"><h3>السندات</h3></div><div class="simple-list">@forelse($record->vouchers as $v)<a class="simple-row" href="{{ route('vouchers.show',$v->id) }}" target="_blank"><div><b>{{ $v->number }}</b><small>{{ $v->voucher_type==='receipt'?'قبض':'رد' }} · {{ $v->voucher_date?->format('Y-m-d') }} · {{ \App\Models\Voucher::STATUS_LABELS[$v->status] }}</small></div><span>{{ $company->money($v->amount) }}</span></a>@empty<div class="empty-small">لا توجد سندات.</div>@endforelse</div></section>
<section class="panel"><div class="panel-head"><h3>الخصومات</h3><span class="tiny-label">لا خصم تلقائي من بلاغ صيانة؛ يلزم مستند وقرار الإدارة</span></div>
 <div class="simple-list">@forelse($record->deductions as $d)<div class="simple-row"><div><b>{{ $company->money($d->amount) }} — {{ \App\Models\DepositDeduction::STATUS_LABELS[$d->status] }}</b><small>{{ $d->reason }} · مستند: {{ $d->document_reference }}{{ $d->ticket?' · صيانة '.$d->ticket->reference:'' }} · اقترحه {{ $d->proposer?->name }}{{ $d->decider?' · قرار '.$d->decider->name.': '.$d->decision_note:'' }}</small></div>
  @if($d->status==='proposed' && $mgr)<form method="POST" action="{{ route('deposits.deductions.decide',[$record->id,$d->id]) }}" style="display:flex;gap:6px">@csrf<input name="decision_note" required minlength="3" maxlength="500" placeholder="مبرر القرار"><button name="decision" value="approved" class="table-action">اعتماد</button><button name="decision" value="rejected" class="table-action danger-text">رفض</button></form>@endif
 </div>@empty<div class="empty-small">لا توجد خصومات.</div>@endforelse</div>
 @if($record->holder==='company' && $record->heldBalance()>0)
 <form method="POST" action="{{ route('deposits.deductions.propose',$record->id) }}" class="form-stack" style="margin-top:12px">@csrf
  <label class="field-label">اقتراح خصم موثق</label><input type="number" name="amount" step="0.001" min="0.001" required placeholder="المبلغ"><input name="reason" required minlength="5" maxlength="500" placeholder="السبب"><input name="document_reference" required maxlength="190" placeholder="رقم/مرجع المستند أو المحضر">
  <select name="maintenance_ticket_id" data-native><option value="">بدون طلب صيانة</option>@foreach($tickets as $t)<option value="{{ $t->id }}">{{ $t->reference ?: '#'.$t->id }} — {{ $t->title }}</option>@endforeach</select>
  <button class="btn btn-outline" type="submit">حفظ الاقتراح</button></form>@endif
</section></div>
@if($mgr && !in_array($record->status,['settled','cancelled'],true))
<form method="POST" action="{{ route('deposits.settle',$record->id) }}" class="panel js-confirm" data-confirm="تسوية نهائية للتأمين؟" style="margin-top:16px;display:flex;gap:8px">@csrf<input name="note" required minlength="5" maxlength="500" placeholder="ملاحظة التسوية (مثل محضر الإخلاء)"><button class="btn btn-outline">تسوية نهائية</button></form>
@endif
@endsection
