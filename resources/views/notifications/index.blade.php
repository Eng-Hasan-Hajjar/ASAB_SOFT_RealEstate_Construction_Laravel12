@extends('layouts.app')
@section('title','مركز الإشعارات')
@section('content')
<div class="page-heading v12-heading"><div><span class="eyebrow">V12 / INTERNAL ALERTS</span><h1>مركز الإشعارات</h1><p>تنبيهات داخلية مشتقة من سجلات شركتك. القراءة والأرشفة خاصة بحسابك، ولا ترسل رسائل خارجية ولا تنفذ إجراءً مالياً تلقائياً.</p></div><span class="v12-updated">غير مقروء<br><b>{{ $unreadCount }}</b></span></div>
@include('analytics._tabs')
<div class="v12-notification-toolbar">
  <nav class="v12-segmented" aria-label="حالة التنبيهات">
    @foreach(['unread'=>'غير مقروء','all'=>'كل النشط','archived'=>'المؤرشف'] as $key=>$label)
      <a class="{{ request('view','unread')===$key?'active':'' }}" href="{{ route('notifications.index',array_merge(request()->except('page'),['view'=>$key])) }}">{{ $label }}</a>
    @endforeach
  </nav>
  @if($canGenerate)<form method="POST" action="{{ route('notifications.generate') }}">@csrf<button class="btn btn-secondary" type="submit">فحص وتحديث التنبيهات</button></form>@endif
</div>
<form class="v12-filterbar" method="GET" action="{{ route('notifications.index') }}">
  <input type="hidden" name="view" value="{{ request('view','unread') }}">
  <label>النوع<select name="type"><option value="">كل الأنواع</option>@foreach($types as $key=>$label)<option value="{{ $key }}" @selected(request('type')===$key)>{{ $label }}</option>@endforeach</select></label>
  <label>الأولوية<select name="severity"><option value="">كل الأولويات</option><option value="critical" @selected(request('severity')==='critical')>حرجة</option><option value="high" @selected(request('severity')==='high')>عالية</option><option value="warning" @selected(request('severity')==='warning')>تحذير</option><option value="info" @selected(request('severity')==='info')>معلومة</option></select></label>
  <button class="btn btn-primary" type="submit">تصفية</button>
  <a class="btn btn-link" href="{{ route('notifications.index') }}">مسح</a>
</form>
<div class="v12-alert-list">
@forelse($alerts as $alert)
  @php($state=$alert->states->first())
  <article class="v12-alert severity-{{ $alert->severity }} {{ $state?->read_at?'is-read':'' }}">
    <div class="v12-alert-main">
      <div class="v12-alert-meta"><span>{{ $types[$alert->type] ?? $alert->type }}</span><span>{{ \App\Http\Controllers\NotificationCenterController::SEVERITIES[$alert->severity] ?? $alert->severity }}</span><time title="تاريخ الرصد">{{ $alert->detected_at?->format('Y-m-d H:i') }}</time>@if($alert->last_detected_at)<small title="آخر تأكيد للحالة">آخر فحص {{ $alert->last_detected_at->format('Y-m-d H:i') }}</small>@endif</div>
      <h2>{{ $alert->title }}</h2>
      <p>{{ $alert->reason }}</p>
      @if($alert->suggested_action)<p class="v13-alert-action"><b>الإجراء المقترح:</b> {{ $alert->suggested_action }}</p>@endif
      @if($alert->property)<small>العقار: {{ $alert->property->name }}@if($alert->unit) — الوحدة: {{ $alert->unit->code }}@endif</small>@endif
    </div>
    <div class="v12-alert-actions">
      <form method="POST" action="{{ route('notifications.read',$alert) }}">@csrf @method('PATCH')<input type="hidden" name="open" value="1"><button class="btn btn-primary" type="submit">فتح الدليل</button></form>
      @if($state?->read_at)
        <form method="POST" action="{{ route('notifications.unread',$alert) }}">@csrf @method('PATCH')<button class="btn btn-link" type="submit">إعادة لغير مقروء</button></form>
      @else
        <form method="POST" action="{{ route('notifications.read',$alert) }}">@csrf @method('PATCH')<button class="btn btn-link" type="submit">تعليم كمقروء</button></form>
      @endif
      @if($state?->archived_at)
        <form method="POST" action="{{ route('notifications.unarchive',$alert) }}">@csrf @method('PATCH')<button class="btn btn-link" type="submit">إلغاء الأرشفة</button></form>
      @else
        <form method="POST" action="{{ route('notifications.archive',$alert) }}">@csrf @method('PATCH')<button class="btn btn-link" type="submit">أرشفة</button></form>
      @endif
    </div>
  </article>
@empty
  <div class="v12-empty"><h2>لا توجد تنبيهات ضمن هذه التصفية</h2><p>لا يعني ذلك بالضرورة عدم وجود أعمال؛ راجع السجلات أو نفّذ فحص التنبيهات إن كانت لديك صلاحية.</p><a class="btn btn-secondary" href="{{ route('analytics.index') }}">فتح الإحصائيات</a></div>
@endforelse
</div>
{{ $alerts->links() }}
@endsection
