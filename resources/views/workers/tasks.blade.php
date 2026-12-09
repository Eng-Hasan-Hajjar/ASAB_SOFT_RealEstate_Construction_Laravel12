@extends('layouts.app')
@section('title','مهام العاملين والحراس')
@section('content')
@php($canTask=in_array(\App\Support\Workspace::role(),['company_admin','manager','agent'],true))
<div class="page-heading"><div><span class="eyebrow">BUILDING TASKS</span><h1>مهام الحراس والفنيين</h1><p>مهام مؤرخة بأولوية ومسؤول وتاريخ إنجاز، مع تسجيل من حدّثها. لا أثر مالي للمهام.</p></div><a class="btn btn-outline" href="{{ route('workers.index') }}">العاملون</a></div>
<nav class="v11-chips">@foreach([''=>'الكل','open'=>'المفتوحة','overdue'=>'المتأخرة','done'=>'المنجزة','cancelled'=>'الملغاة'] as $k=>$l)<a class="v11-chip {{ ($f['status']??'')===$k?'is-on':'' }}" href="{{ route('workers.tasks',array_filter(['status'=>$k,'property_id'=>$f['property_id']??null,'worker_id'=>$f['worker_id']??null])) }}">{{ $l }}</a>@endforeach</nav>
@if($canTask)
<details class="panel v11-more" @if($errors->any()) open @endif><summary>+ مهمة جديدة</summary>
<form method="POST" action="{{ route('workers.tasks.store') }}" class="form-grid">@csrf
 <div class="form-field"><label for="tTitle">العنوان *</label><input id="tTitle" name="title" required maxlength="190" value="{{ old('title') }}"></div>
 <div class="form-field"><label for="tWorker">العامل</label><select id="tWorker" name="worker_id" data-searchable><option value="">غير مسندة</option>@foreach($workers as $w)<option value="{{ $w->id }}">{{ $w->name }} — {{ $w->roleLabel() }}</option>@endforeach</select></div>
 <div class="form-field"><label for="tProp">العقار *</label><select id="tProp" name="property_id" required data-native><option value="">اختر</option>@foreach($properties as $p)<option value="{{ $p->id }}" @selected((int)old('property_id',$f['property_id']??0)===$p->id)>{{ $p->name }}</option>@endforeach</select></div>
 <div class="form-field"><label for="tUnit">الوحدة</label><select id="tUnit" name="unit_id" data-units-of="tProp" data-native><option value="">كامل العقار / أجزاء مشتركة</option>@foreach($units as $u)<option value="{{ $u->id }}" data-property="{{ $u->property_id }}">{{ $u->code }}</option>@endforeach</select></div>
 <div class="form-field"><label for="tType">النوع</label><select id="tType" name="task_type" data-native>@foreach(\App\Models\WorkerTask::TYPES as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
 <div class="form-field"><label for="tPri">الأولوية</label><select id="tPri" name="priority" data-native>@foreach(\App\Models\WorkerTask::PRIORITIES as $k=>$l)<option value="{{ $k }}" @selected($k==='medium')>{{ $l }}</option>@endforeach</select></div>
 <div class="form-field"><label for="tDue">تاريخ الاستحقاق</label><input id="tDue" type="date" name="due_on"></div>
 <div class="form-field"><label for="tTicket">طلب صيانة مرتبط</label><select id="tTicket" name="maintenance_ticket_id" data-searchable><option value="">بدون</option>@foreach($tickets as $tk)<option value="{{ $tk->id }}">{{ $tk->reference }} — {{ $tk->title }}</option>@endforeach</select></div>
 <div class="form-field wide"><label for="tDesc">الوصف</label><textarea id="tDesc" name="description" rows="2" maxlength="3000"></textarea></div>
 <div class="form-actions"><button class="btn btn-primary">إضافة المهمة</button></div>
</form></details>
@endif
<section class="panel table-panel"><div class="table-scroll"><table class="data-table"><thead><tr><th>المهمة</th><th>العامل</th><th>العقار / الوحدة</th><th>الأولوية</th><th>الاستحقاق</th><th>الحالة</th><th>التحديث</th></tr></thead><tbody>
@forelse($tasks as $t)<tr @class(['is-overdue'=>$t->isOverdue()])><td>{{ $t->title }}@if($t->ticket)<br><a class="tiny-label" href="{{ route('maintenance.show',$t->maintenance_ticket_id) }}">{{ $t->ticket->reference }}</a>@endif</td><td>{{ $t->worker?->name ?? 'غير مسندة' }}</td><td>{{ $t->property?->name }}{{ $t->unit?' / '.$t->unit->code:'' }}</td><td>{{ \App\Models\WorkerTask::PRIORITIES[$t->priority] ?? $t->priority }}</td><td>{{ $t->due_on?->format('Y-m-d') ?? '—' }}</td><td><span class="status-pill">{{ \App\Models\WorkerTask::STATUS_LABELS[$t->status] }}</span>@if($t->progress_note)<br><small class="tiny-label">{{ $t->progress_note }}</small>@endif</td>
 <td>@if($canTask)<form method="POST" action="{{ route('workers.tasks.update',$t->id) }}" style="display:flex;gap:4px">@csrf @method('PATCH')<select name="status" data-native>@foreach(\App\Models\WorkerTask::STATUS_LABELS as $k=>$l)<option value="{{ $k }}" @selected($t->status===$k)>{{ $l }}</option>@endforeach</select><input name="progress_note" maxlength="2000" placeholder="ملاحظة"><button class="table-action">حفظ</button></form>@endif</td></tr>
@empty<tr><td colspan="7" class="empty-small">لا توجد مهام.</td></tr>@endforelse
</tbody></table></div>{{ $tasks->links() }}</section>
@endsection
