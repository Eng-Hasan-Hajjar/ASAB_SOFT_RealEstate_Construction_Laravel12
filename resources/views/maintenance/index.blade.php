@extends('layouts.app')
@section('title','لوحة الصيانة')
@section('content')
@php($canWrite=\App\Support\ModuleRegistry::canWrite(\App\Support\Workspace::role(),'tickets'))
<div class="page-heading">
  <div><span class="eyebrow">MANAGED PROPERTY MAINTENANCE</span><h1>لوحة الصيانة</h1>
  <p>صيانة العقارات والوحدات المُدارة (ضمن العقارات والأملاك). الطلب نفسه لا يُنشئ رسوماً أو قيوداً؛ التكلفة الفعلية تُسجل بسند صرف مرتبط بالطلب مرة واحدة.</p></div>
  @if($canWrite)<a class="btn btn-primary" href="{{ route('modules.create','tickets') }}">+ طلب صيانة</a>@endif
</div>
<nav class="v11-chips" aria-label="تصفية الطلبات">
  <a class="v11-chip {{ empty($filters['mine']) && empty($filters['priority']) && ($filters['show']??'open')==='open' ? 'is-on':'' }}" href="{{ route('maintenance.index') }}">غير المنفذة</a>
  <a class="v11-chip {{ !empty($filters['mine'])?'is-on':'' }}" href="{{ route('maintenance.index',['mine'=>1]) }}">المسندة إليّ</a>
  <a class="v11-chip {{ ($filters['priority']??'')==='urgent'?'is-on':'' }}" href="{{ route('maintenance.index',['priority'=>'urgent']) }}">العاجلة</a>
  <a class="v11-chip {{ ($filters['show']??'')==='all'?'is-on':'' }}" href="{{ route('maintenance.index',['show'=>'all']) }}">الكل</a>
</nav>
<form class="v12-filterbar" method="GET" action="{{ route('maintenance.index') }}">
 <input type="hidden" name="show" value="all">
 @if(!empty($filters['property_id']))<input type="hidden" name="property_id" value="{{ $filters['property_id'] }}">@endif
 @if(!empty($filters['unit_id']))<input type="hidden" name="unit_id" value="{{ $filters['unit_id'] }}">@endif
 <label>نطاق الطلبات<select name="status"><option value="">الحالة الافتراضية</option><option value="open" @selected(($filters['status']??'')==='open')>مفتوحة</option><option value="overdue" @selected(($filters['status']??'')==='overdue')>متأخرة</option><option value="completed" @selected(($filters['status']??'')==='completed')>مكتملة</option></select></label>
 <label>الأولوية<select name="priority"><option value="">الكل</option>@foreach(['urgent_high'=>'عالية وعاجلة','urgent'=>'عاجلة','high'=>'عالية','medium'=>'متوسطة','low'=>'منخفضة'] as $key=>$label)<option value="{{ $key }}" @selected(($filters['priority']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
 <label>نوع المشكلة<select name="category"><option value="">الكل</option>@foreach(\App\Models\MaintenanceTicket::CATEGORIES as $key=>$label)<option value="{{ $key }}" @selected(($filters['category']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
 <label>النطاق<select name="scope"><option value="">الكل</option><option value="common" @selected(($filters['scope']??'')==='common')>أجزاء مشتركة (بدون وحدة)</option><option value="unit" @selected(($filters['scope']??'')==='unit')>وحدة محددة</option></select></label>
 @if(!empty($filters['worker_id']))<input type="hidden" name="worker_id" value="{{ $filters['worker_id'] }}">@endif
 <label>إغلاق من<input type="date" name="from" value="{{ $filters['from']??'' }}"></label><label>إغلاق إلى<input type="date" name="to" value="{{ $filters['to']??'' }}"></label>
 <button class="btn btn-primary">تطبيق</button><a class="btn btn-link" href="{{ route('maintenance.index') }}">مسح</a>
</form>
<div class="v11-board">
@foreach($labels as $status=>$label)
  <section class="panel" aria-labelledby="col-{{ $status }}">
    <div class="panel-head"><h3 id="col-{{ $status }}">{{ $label }}</h3><span class="tiny-label">{{ $counts[$status] ?? 0 }}</span></div>
    @forelse($tickets->get($status, collect()) as $t)
      <a class="v11-ticket {{ in_array($t->priority,['urgent','high'],true)?'is-urgent':'' }}" href="{{ route('maintenance.show',$t->id) }}">
        <b>{{ $t->title }}</b>
        <small>{{ $t->property?->name }}{{ $t->unit ? ' / '.$t->unit->code : '' }}{{ $t->contact ? ' · '.$t->contact->name : '' }}</small>
        <small>{{ $t->reference }} · {{ ['low'=>'منخفضة','medium'=>'متوسطة','high'=>'عالية','urgent'=>'عاجلة'][$t->priority] ?? $t->priority }}{{ $t->assignee ? ' · '.$t->assignee->name : ' · بدون مسؤول' }}{{ $t->worker ? ' · المنفذ: '.$t->worker->name : '' }}{{ $t->source==='phone_portal' ? ' · عبر الجوال':'' }}</small>
      </a>
    @empty
      <div class="empty-small">لا توجد طلبات.</div>
    @endforelse
  </section>
@endforeach
</div>
@endsection
