@extends('layouts.app')
@section('title','طلب صيانة '.$record->reference)
@section('content')
@php($canWrite=\App\Support\ModuleRegistry::canWrite(\App\Support\Workspace::role(),'tickets'))
<div class="page-heading">
  <div><span class="eyebrow">MAINTENANCE · {{ $record->reference }}</span><h1>{{ $record->title }}</h1>
  <p>{{ $record->property?->name }}{{ $record->unit ? ' / '.$record->unit->code : '' }}{{ $record->contact ? ' · '.$record->contact->name : '' }}</p></div>
  <a class="btn btn-outline" href="{{ route('maintenance.index') }}">لوحة الصيانة</a>
</div>
<div class="content-grid">
<section class="panel detail-panel">
  <h3>بيانات الطلب</h3>
  <dl class="details-list">
    <div><dt>الحالة</dt><dd><span class="status-pill">{{ $labels[$record->status] ?? $record->status }}</span></dd></div>
    <div><dt>الأولوية</dt><dd>{{ ['low'=>'منخفضة','medium'=>'متوسطة','high'=>'عالية','urgent'=>'عاجلة'][$record->priority] ?? $record->priority }}</dd></div>
    <div><dt>المسؤول</dt><dd>{{ $record->assignee?->name ?? '—' }}</dd></div>
    <div><dt>المصدر</dt><dd>{{ $record->source==='phone_portal' ? 'المستأجر عبر الجوال (متحقق منه)' : 'موظف' }}</dd></div>
    <div><dt>العقد</dt><dd>{{ $record->lease?->contract_number ?? '—' }}</dd></div>
    <div><dt>الاستحقاق</dt><dd>{{ $record->due_on ?: '—' }}</dd></div>
    <div><dt>الرسوم</dt><dd>{{ $record->is_billable ? 'قابلة للفوترة يدوياً' : 'صيانة اعتيادية مجانية — بلا رسوم' }}</dd></div>
  </dl>
  @if($record->description)<p style="margin-top:12px;white-space:pre-line">{{ $record->description }}</p>@endif
  @if($canWrite)
  <form method="POST" action="{{ route('maintenance.update',$record->id) }}" class="form-stack" style="margin-top:16px">
    @csrf @method('PATCH')
    <label class="field-label" for="mtStatus">الحالة</label>
    <select id="mtStatus" name="status" data-native>@foreach($labels as $k=>$l)<option value="{{ $k }}" @selected($record->status===$k)>{{ $l }}</option>@endforeach</select>
    <label class="field-label" for="mtAssignee">المسؤول عن المتابعة</label>
    <select id="mtAssignee" name="assigned_to" data-searchable><option value="">بدون مسؤول</option>@foreach($staff as $u)<option value="{{ $u->id }}" @selected((int)$record->assigned_to===$u->id)>{{ $u->name }}</option>@endforeach</select>
    <label class="field-label" for="mtNote">ملاحظة للسجل</label>
    <input id="mtNote" name="event_note" maxlength="1000">
    <button class="btn btn-primary" type="submit">حفظ التحديث</button>
  </form>
  @endif
</section>
<section class="panel" aria-labelledby="mtLog">
  <div class="panel-head"><h3 id="mtLog">سجل النشاط</h3></div>
  <ol class="v11-timeline">
    @forelse($record->events as $e)
      <li><b>@switch($e->event)@case('created')إنشاء الطلب@break @case('status')تغيير الحالة: {{ $labels[$e->from_status] ?? $e->from_status }} ← {{ $labels[$e->to_status] ?? $e->to_status }}@break @case('assigned')تكليف@break @default ملاحظة @endswitch</b>
        @if($e->note)<span> — {{ $e->note }}</span>@endif
        <small>{{ $e->created_at?->format('Y-m-d H:i') }} · {{ $e->user?->name ?? ($record->source==='phone_portal' ? 'المستأجر' : 'النظام') }}</small></li>
    @empty
      <li class="empty-small">لا يوجد نشاط مسجل (طلب سابق للإصدار 11).</li>
    @endforelse
  </ol>
</section>
</div>
@endsection
