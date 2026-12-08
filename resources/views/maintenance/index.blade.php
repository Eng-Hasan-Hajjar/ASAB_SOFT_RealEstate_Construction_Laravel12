@extends('layouts.app')
@section('title','لوحة الصيانة')
@section('content')
@php($canWrite=\App\Support\ModuleRegistry::canWrite(\App\Support\Workspace::role(),'tickets'))
<div class="page-heading">
  <div><span class="eyebrow">MANAGED PROPERTY MAINTENANCE</span><h1>لوحة الصيانة</h1>
  <p>صيانة العقارات المُدارة — منفصلة عن المقاولات والتشغيل التجاري. الصيانة الاعتيادية لا تُنشئ أي رسوم أو قيود مالية.</p></div>
  @if($canWrite)<a class="btn btn-primary" href="{{ route('modules.create','tickets') }}">+ طلب صيانة</a>@endif
</div>
<nav class="v11-chips" aria-label="تصفية الطلبات">
  <a class="v11-chip {{ empty($filters['mine']) && empty($filters['priority']) && ($filters['show']??'open')==='open' ? 'is-on':'' }}" href="{{ route('maintenance.index') }}">غير المنفذة</a>
  <a class="v11-chip {{ !empty($filters['mine'])?'is-on':'' }}" href="{{ route('maintenance.index',['mine'=>1]) }}">المسندة إليّ</a>
  <a class="v11-chip {{ ($filters['priority']??'')==='urgent'?'is-on':'' }}" href="{{ route('maintenance.index',['priority'=>'urgent']) }}">العاجلة</a>
  <a class="v11-chip {{ ($filters['show']??'')==='all'?'is-on':'' }}" href="{{ route('maintenance.index',['show'=>'all']) }}">الكل</a>
</nav>
<div class="v11-board">
@foreach($labels as $status=>$label)
  <section class="panel" aria-labelledby="col-{{ $status }}">
    <div class="panel-head"><h3 id="col-{{ $status }}">{{ $label }}</h3><span class="tiny-label">{{ $counts[$status] ?? 0 }}</span></div>
    @forelse($tickets->get($status, collect()) as $t)
      <a class="v11-ticket {{ in_array($t->priority,['urgent','high'],true)?'is-urgent':'' }}" href="{{ route('maintenance.show',$t->id) }}">
        <b>{{ $t->title }}</b>
        <small>{{ $t->property?->name }}{{ $t->unit ? ' / '.$t->unit->code : '' }}{{ $t->contact ? ' · '.$t->contact->name : '' }}</small>
        <small>{{ $t->reference }} · {{ ['low'=>'منخفضة','medium'=>'متوسطة','high'=>'عالية','urgent'=>'عاجلة'][$t->priority] ?? $t->priority }}{{ $t->assignee ? ' · '.$t->assignee->name : ' · بدون مسؤول' }}{{ $t->source==='phone_portal' ? ' · عبر الجوال':'' }}</small>
      </a>
    @empty
      <div class="empty-small">لا توجد طلبات.</div>
    @endforelse
  </section>
@endforeach
</div>
@endsection
