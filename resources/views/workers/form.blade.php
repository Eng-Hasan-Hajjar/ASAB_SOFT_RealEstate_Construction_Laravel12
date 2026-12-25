@extends('layouts.app')
@section('title',$worker?'تعديل '.$worker->name:'إضافة موظف / عامل للدليل')
@section('content')
<div class="page-heading"><div><span class="eyebrow">WORKER DIRECTORY</span><h1>{{ $worker?'تعديل بيانات: '.$worker->name:'إضافة موظف / عامل (دليل العمالة)' }}</h1><p>سجل دليل مستقل عن حسابات الدخول: أغلب العمال لا يحتاجون حساباً في المنصة. لا يُخترع رقم جوال أو بريد إلكتروني — أدخل ما يتوفر فقط وأكمل الباقي لاحقاً.</p></div><a class="btn btn-outline" href="{{ route('workers.index') }}">دليل الموظفين والعمال</a></div>
<form class="panel edit-panel" method="POST" action="{{ $worker?route('workers.update',$worker->id):route('workers.store') }}">@csrf @if($worker)@method('PUT')@endif
 @if($errors->any())<div class="soft-note" style="border-color:#dc2626;color:#991b1b">{{ $errors->first() }}</div>@endif
 <h3>البيانات الأساسية</h3>
 <div class="form-grid">
  <div class="form-field"><label for="wName">الاسم الكامل أو المختصر *</label><input id="wName" name="name" required maxlength="160" value="{{ old('name',$worker?->name) }}" placeholder="مثال: عمر عبد العزيز"></div>
  <div class="form-field"><label for="wPhone">رقم الجوال (اختياري — استكمله عند توفره)</label><input id="wPhone" name="phone" maxlength="40" inputmode="tel" dir="ltr" value="{{ old('phone',$worker?->phone) }}" placeholder="05xxxxxxxx"></div>
  <div class="form-field"><label for="wRole">المسمى / الوظيفة التشغيلية *</label><select id="wRole" name="job_role" data-native>@foreach(\App\Models\Worker::ROLES as $k=>$l)<option value="{{ $k }}" @selected(old('job_role',$worker?->job_role)===$k)>{{ $l }}</option>@endforeach</select></div>
  <div class="form-field"><label for="wProp">العقار / النطاق المسؤول عنه (اختياري)</label><select id="wProp" name="property_id" data-native><option value="">بدون عقار محدد</option>@foreach(($properties??[]) as $p)<option value="{{ $p->id }}" @selected((int)old('property_id',0)===(int)$p->id)>{{ $p->name }}</option>@endforeach</select><small class="tiny-label">يُحفظ كتكليف مباشر ضمن ملفات العامل في النظام دون تغيير حسابات الدخول.</small></div>
 </div>
 <details style="margin-top:14px"><summary style="cursor:pointer;font-weight:700;color:#0d2b40">بيانات إضافية اختيارية (واتساب، تاريخ البدء، حساب دخول مرتبط، ملاحظات)</summary>
 <div class="form-grid" style="margin-top:12px">
  <div class="form-field"><label for="wStatus">الحالة</label><select id="wStatus" name="status" data-native>@foreach(\App\Models\Worker::STATUS_LABELS as $k=>$l)<option value="{{ $k }}" @selected(old('status',$worker?->status ?? 'active')===$k)>{{ $l }}</option>@endforeach</select></div>
  <div class="form-field"><label for="wWa">رقم واتساب (دولي)</label><input id="wWa" name="whatsapp" maxlength="30" inputmode="tel" dir="ltr" placeholder="+9665XXXXXXXX" value="{{ old('whatsapp',$worker?->whatsapp) }}"><small class="tiny-label">يُحفظ فقط ولا يُرسل النظام رسائل تلقائياً.</small></div>
  <div class="form-field"><label for="wUser">حساب دخول مرتبط (اختياري — لمن لديه صلاحية دخول فقط)</label><select id="wUser" name="user_id" data-native><option value="">بدون حساب دخول</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected((int)old('user_id',$worker?->user_id)===$u->id)>{{ $u->name }} — {{ $u->email }} ({{ $u->role }})</option>@endforeach</select></div>
  <div class="form-field"><label for="wStart">تاريخ بدء العمل</label><input id="wStart" type="date" name="started_on" value="{{ old('started_on',$worker?->started_on?->format('Y-m-d')) }}"></div>
  <div class="form-field"><label for="wAddr">عنوان العمل</label><input id="wAddr" name="work_address" maxlength="255" value="{{ old('work_address',$worker?->work_address) }}"></div>
  <div class="form-field wide"><label for="wNotes">ملاحظات</label><textarea id="wNotes" name="notes" rows="2" maxlength="2000">{{ old('notes',$worker?->notes) }}</textarea></div>
 </div>
 </details>
 <div class="form-actions" style="margin-top:14px"><button class="btn btn-primary" type="submit">حفظ في دليل العمالة</button></div>
</form>
@endsection
