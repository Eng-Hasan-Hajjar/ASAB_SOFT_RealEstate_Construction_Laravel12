@extends('layouts.app')
@section('title',$w->name)
@section('content')
@php($canWrite=in_array(\App\Support\Workspace::role(),['company_admin','manager'],true))
@php($canTask=in_array(\App\Support\Workspace::role(),['company_admin','manager','agent'],true))
<div class="page-heading"><div><span class="eyebrow">WORKER · {{ $w->roleLabel() }}</span><h1>{{ $w->name }}</h1><p>{{ \App\Models\Worker::STATUS_LABELS[$w->status] ?? '' }} · <span dir="ltr">{{ $w->phone ?: '—' }}</span>@if($w->whatsapp) · واتساب <a dir="ltr" href="{{ $w->whatsappLink() }}" target="_blank" rel="noopener">{{ $w->whatsapp }}</a>@endif · {{ $w->user ? 'حساب دخول: '.$w->user->email : 'بدون حساب دخول' }}</p></div>
 <div class="doc-actions">@if($canWrite)<a class="btn btn-outline" href="{{ route('workers.edit',$w->id) }}">تعديل</a>@endif<a class="btn btn-outline" href="{{ route('maintenance.index',['show'=>'all','worker_id'=>$w->id]) }}">طلبات صيانته</a><a class="btn btn-outline" href="{{ route('workers.index') }}">العاملون</a></div></div>
<div class="content-grid">
<section class="panel"><div class="panel-head"><h3>التكليفات (تاريخية)</h3><span class="tiny-label">تغيير الحارس لا يمحو السجل</span></div>
 <div class="simple-list">@forelse($w->assignments as $a)<div class="simple-row"><div><b>{{ $a->property?->name }}{{ $a->unit ? ' / '.$a->unit->code : '' }} — {{ \App\Models\WorkerAssignment::ROLES[$a->role] ?? $a->role }}</b><small>{{ $a->starts_on?->format('Y-m-d') }} ← {{ $a->ends_on?->format('Y-m-d') ?? 'حالياً' }}{{ $a->notes ? ' · '.$a->notes : '' }}</small></div>
  @if($canWrite && !$a->ends_on)<form method="POST" action="{{ route('workers.assignments.end',[$w->id,$a->id]) }}" style="display:flex;gap:4px">@csrf @method('PATCH')<input type="date" name="ends_on" value="{{ today()->toDateString() }}" required><button class="table-action">إنهاء</button></form>@endif</div>
 @empty<div class="empty-small">لا توجد تكليفات.</div>@endforelse</div>
 @if($canWrite)
 <form method="POST" action="{{ route('workers.assign',$w->id) }}" class="form-stack" style="margin-top:12px">@csrf
  <label class="field-label" for="aProp">تكليف بعقار</label>
  <select id="aProp" name="property_id" required data-native><option value="">اختر العقار</option>@foreach($properties as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
  <select name="unit_id" data-units-of="aProp" data-native><option value="">كامل العقار</option>@foreach($units as $u)<option value="{{ $u->id }}" data-property="{{ $u->property_id }}">{{ $u->code }}</option>@endforeach</select>
  <select name="role" data-native>@foreach(\App\Models\WorkerAssignment::ROLES as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
  <input type="date" name="starts_on" value="{{ today()->toDateString() }}" required>
  <input name="notes" maxlength="500" placeholder="ملاحظات / الوردية">
  <label class="checkbox-line"><input type="checkbox" name="replace_current" value="1"> إنهاء تكليف من يشغل الدور نفسه في العقار حالياً (يبقى في السجل)</label>
  <button class="btn btn-primary">حفظ التكليف</button></form>
 @endif
</section>
<section class="panel"><div class="panel-head"><h3>المهام</h3></div>
 <div class="simple-list">@forelse($tasks as $t)<div class="simple-row"><div><b>{{ $t->title }}</b><small>{{ $t->property?->name }}{{ $t->unit ? ' / '.$t->unit->code : '' }} · {{ \App\Models\WorkerTask::STATUS_LABELS[$t->status] }}{{ $t->due_on ? ' · '.$t->due_on->format('Y-m-d') : '' }}{{ $t->isOverdue() ? ' · متأخرة' : '' }}{{ $t->completed_at ? ' · أنجزت '.$t->completed_at->format('Y-m-d') : '' }}</small></div>
  @if($canTask && in_array($t->status,['pending','in_progress'],true))<form method="POST" action="{{ route('workers.tasks.update',$t->id) }}" style="display:flex;gap:4px">@csrf @method('PATCH')<select name="status" data-native>@foreach(\App\Models\WorkerTask::STATUS_LABELS as $k=>$l)<option value="{{ $k }}" @selected($t->status===$k)>{{ $l }}</option>@endforeach</select><button class="table-action">حفظ</button></form>@endif</div>
 @empty<div class="empty-small">لا توجد مهام.</div>@endforelse</div>
 <div class="panel-head" style="margin-top:12px"><h3>طلبات الصيانة</h3></div>
 <div class="simple-list">@forelse($tickets as $tk)<a class="simple-row" href="{{ route('maintenance.show',$tk->id) }}"><div><b>{{ $tk->reference }} — {{ $tk->title }}</b><small>{{ $tk->property?->name }}{{ $tk->unit ? ' / '.$tk->unit->code : '' }} · {{ \App\Models\MaintenanceTicket::statusLabels()[$tk->status] ?? $tk->status }} · {{ (int)$tk->worker_id===$w->id ? 'منفذ' : 'مسؤول' }}</small></div></a>@empty<div class="empty-small">لا توجد طلبات.</div>@endforelse</div>
</section></div>
@endsection
