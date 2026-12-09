@extends('layouts.app')
@section('title','الإحصائيات الشاملة')
@section('content')
<div class="page-heading v12-heading"><div><span class="eyebrow">V12 / VERIFIED OPERATIONS</span><h1>الإحصائيات الشاملة</h1><p>ماذا حدث؟ لماذا يستحق الانتباه؟ وأين السجل الداعم؟ كل بطاقة تفتح السجلات المطابقة ضمن صلاحياتك.</p></div><span class="v12-updated">آخر احتساب<br><b>{{ $generatedAt->format('Y-m-d H:i') }}</b></span></div>
@include('analytics._tabs')
@include('analytics._filters')
<div class="v12-groups">
@foreach($groups as $group)
  <section class="v12-group" aria-labelledby="v12-group-{{ $group['key'] }}">
    <header><div><h2 id="v12-group-{{ $group['key'] }}">{{ $group['title'] }}</h2><p>{{ $group['note'] }}</p></div><span>{{ count($group['metrics']) }} مؤشر</span></header>
    <div class="v12-metric-grid">
    @foreach($group['metrics'] as $metric)
      <a class="v12-metric {{ $metric['empty']?'is-empty':'' }}" href="{{ $metric['url'] }}">
        <span class="v12-metric-label">{{ $metric['label'] }}</span>
        <strong dir="auto">{{ $metric['display'] }}</strong>
        <span class="v12-definition">{{ $metric['definition'] }}</span>
        @if($metric['note'])<span class="v12-note">{{ $metric['note'] }}</span>@endif
        <span class="v12-drill">عرض السجلات الداعمة <span aria-hidden="true">←</span></span>
      </a>
    @endforeach
    </div>
  </section>
@endforeach
</div>
@endsection
