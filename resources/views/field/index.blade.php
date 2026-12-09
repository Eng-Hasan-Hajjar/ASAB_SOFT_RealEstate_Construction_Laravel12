@extends('layouts.app')
@section('title','مهامي')
@section('content')
<div class="page-heading"><div><span class="eyebrow">FIELD PORTAL</span><h1>مهامي — {{ $w->name }}</h1><p>{{ $w->roleLabel() }} · تظهر هنا العقارات المكلّف بها ومهامك وطلبات الصيانة المسندة إليك فقط.</p></div></div>
<div class="content-grid">
<section class="panel"><div class="panel-head"><h3>عقاراتي</h3></div><div class="simple-list">@forelse($assignments as $a)<div class="simple-row"><div><b>{{ $a->property?->name }}{{ $a->unit ? ' / '.$a->unit->code : '' }}</b><small>{{ \App\Models\WorkerAssignment::ROLES[$a->role] ?? $a->role }} · {{ $a->property?->city }} {{ $a->property?->district }} {{ $a->property?->address }}</small></div></div>@empty<div class="empty-small">لا يوجد تكليف حالي.</div>@endforelse</div>
 @if($assignments->isNotEmpty())
 <form method="POST" action="{{ route('field.report') }}" class="form-stack" style="margin-top:12px">@csrf
  <h4>إبلاغ عن عطل</h4>
  <select id="fProp" name="property_id" required data-native>@foreach($assignments->unique('property_id') as $a)<option value="{{ $a->property_id }}">{{ $a->property?->name }}</option>@endforeach</select>
  <select name="unit_id" data-units-of="fProp" data-native><option value="">أجزاء مشتركة / بدون وحدة</option>@foreach($units as $u)<option value="{{ $u->id }}" data-property="{{ $u->property_id }}">{{ $u->code }}</option>@endforeach</select>
  <input name="title" required maxlength="190" placeholder="عنوان العطل">
  <select name="category" data-native><option value="">نوع المشكلة</option>@foreach(\App\Models\MaintenanceTicket::CATEGORIES as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
  <select name="priority" data-native><option value="medium">متوسطة</option><option value="high">عالية</option><option value="urgent">عاجلة</option><option value="low">منخفضة</option></select>
  <textarea name="description" rows="2" maxlength="3000" placeholder="الوصف"></textarea>
  <button class="btn btn-primary">إرسال البلاغ</button></form>
 @endif
</section>
<section class="panel"><div class="panel-head"><h3>المهام المفتوحة</h3></div><div class="simple-list">@forelse($tasks as $t)<div class="simple-row"><div><b>{{ $t->title }}</b><small>{{ $t->property?->name }}{{ $t->unit ? ' / '.$t->unit->code : '' }} · {{ \App\Models\WorkerTask::PRIORITIES[$t->priority] ?? '' }}{{ $t->due_on ? ' · '.$t->due_on->format('Y-m-d') : '' }}{{ $t->isOverdue() ? ' · متأخرة' : '' }}</small>@if($t->description)<small>{{ $t->description }}</small>@endif</div>
 <form method="POST" action="{{ route('field.tasks.update',$t->id) }}" style="display:flex;gap:4px;flex-wrap:wrap">@csrf @method('PATCH')<select name="status" data-native><option value="in_progress" @selected($t->status==='in_progress')>قيد التنفيذ</option><option value="done">منجزة</option></select><input name="progress_note" maxlength="2000" placeholder="ملاحظة"><button class="table-action">حفظ</button></form></div>
 @empty<div class="empty-small">لا توجد مهام مفتوحة.</div>@endforelse</div>
 <div class="panel-head" style="margin-top:12px"><h3>طلبات الصيانة المسندة</h3></div>
 <div class="simple-list">@forelse($tickets as $tk)<div class="simple-row"><div><b>{{ $tk->reference }} — {{ $tk->title }}</b><small>{{ $tk->property?->name }}{{ $tk->unit ? ' / '.$tk->unit->code : ' (مشترك)' }} · {{ \App\Models\MaintenanceTicket::statusLabels()[$tk->status] ?? $tk->status }}{{ $tk->scheduled_on ? ' · موعد '.$tk->scheduled_on->format('Y-m-d') : '' }}</small>@if($tk->description)<small>{{ $tk->description }}</small>@endif</div>
 <form method="POST" action="{{ route('field.tickets.update',$tk->id) }}" style="display:flex;gap:4px;flex-wrap:wrap">@csrf<select name="status" data-native><option value="">بدون تغيير الحالة</option><option value="in_progress">قيد التنفيذ</option><option value="resolved">منجز</option></select><input name="note" required maxlength="1000" placeholder="ملاحظة التنفيذ"><button class="table-action">تسجيل</button></form></div>
 @empty<div class="empty-small">لا توجد طلبات مسندة.</div>@endforelse</div>
 @if($done->isNotEmpty())<div class="panel-head" style="margin-top:12px"><h3>آخر المهام المنجزة</h3></div><div class="simple-list">@foreach($done as $d)<div class="simple-row"><div><b>{{ $d->title }}</b><small>{{ $d->property?->name }} · {{ $d->completed_at?->format('Y-m-d') }}</small></div></div>@endforeach</div>@endif
</section></div>
@endsection
