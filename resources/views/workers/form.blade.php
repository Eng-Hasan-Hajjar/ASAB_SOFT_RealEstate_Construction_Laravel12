@extends('layouts.app')
@section('title',$worker?'تعديل '.$worker->name:'عامل / حارس جديد')
@section('content')
<div class="page-heading"><div><span class="eyebrow">WORKER PROFILE</span><h1>{{ $worker?'تعديل '.$worker->name:'عامل / حارس جديد' }}</h1><p>لا يلزم حساب دخول. اربط حساباً فقط إن أردت أن يرى العامل مهامه وعقاراته المخولة (دور «حارس/فني ميداني»).</p></div><a class="btn btn-outline" href="{{ route('workers.index') }}">العاملون</a></div>
<form class="panel edit-panel" method="POST" action="{{ $worker?route('workers.update',$worker->id):route('workers.store') }}">@csrf @if($worker)@method('PUT')@endif
 <div class="form-grid">
  <div class="form-field"><label for="wName">الاسم <span class="required">*</span></label><input id="wName" name="name" required maxlength="160" value="{{ old('name',$worker?->name) }}"></div>
  <div class="form-field"><label for="wRole">الوظيفة <span class="required">*</span></label><select id="wRole" name="job_role" data-native>@foreach(\App\Models\Worker::ROLES as $k=>$l)<option value="{{ $k }}" @selected(old('job_role',$worker?->job_role)===$k)>{{ $l }}</option>@endforeach</select></div>
  <div class="form-field"><label for="wPhone">الجوال الأساسي</label><input id="wPhone" name="phone" maxlength="40" inputmode="tel" dir="ltr" value="{{ old('phone',$worker?->phone) }}"></div>
  <div class="form-field"><label for="wWa">رقم واتساب (دولي)</label><input id="wWa" name="whatsapp" maxlength="30" inputmode="tel" dir="ltr" placeholder="+9665XXXXXXXX" value="{{ old('whatsapp',$worker?->whatsapp) }}"><small class="tiny-label">يُحفظ بالصيغة الدولية (E.164) بعد التحقق. لا يُرسل النظام رسائل تلقائياً.</small></div>
  <div class="form-field"><label for="wStatus">الحالة</label><select id="wStatus" name="status" data-native>@foreach(\App\Models\Worker::STATUS_LABELS as $k=>$l)<option value="{{ $k }}" @selected(old('status',$worker?->status ?? 'active')===$k)>{{ $l }}</option>@endforeach</select></div>
  <div class="form-field"><label for="wUser">حساب دخول مرتبط (اختياري)</label><select id="wUser" name="user_id" data-native><option value="">بدون حساب</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected((int)old('user_id',$worker?->user_id)===$u->id)>{{ $u->name }} — {{ $u->email }} ({{ $u->role }})</option>@endforeach</select></div>
  <div class="form-field"><label for="wStart">تاريخ بدء العمل</label><input id="wStart" type="date" name="started_on" value="{{ old('started_on',$worker?->started_on?->format('Y-m-d')) }}"></div>
  <div class="form-field"><label for="wAddr">عنوان العمل</label><input id="wAddr" name="work_address" maxlength="255" value="{{ old('work_address',$worker?->work_address) }}"></div>
  <div class="form-field wide"><label for="wNotes">ملاحظات</label><textarea id="wNotes" name="notes" rows="2" maxlength="2000">{{ old('notes',$worker?->notes) }}</textarea><small class="tiny-label">لا تُدخل بيانات هوية أو إقامة إلا لضرورة واضحة ووفق أنظمة الخصوصية.</small></div>
 </div>
 <div class="form-actions"><button class="btn btn-primary" type="submit">حفظ</button></div>
</form>
@endsection
