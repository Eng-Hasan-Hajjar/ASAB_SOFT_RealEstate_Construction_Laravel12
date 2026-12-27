@extends('layouts.app')
@section('title','ربط حسابات الوكيل بالقنوات')
@section('content')
<div class="page-heading"><div><h1>ربط حسابات الوكيل بالقنوات</h1><p>أسوار الخليج · ربط حسابات تيليجرام أو واتساب بأدوار موثقة بالسجل التعريفي (لا بالاسم وحده).</p></div><a class="btn" href="{{ route('agent-knowledge.index') }}">معرفة الوكيل</a></div>
<div class="panel" style="padding:1.25rem;margin-bottom:1rem">
<h2>اعتماد هوية</h2>
<p>اطلب من الشخص أن يكتب «ربط حسابي» للوكيل في قناته (تيليجرام أو واتساب)، ثم يقدم لك الرمز عبر قناة موثوقة. تحقق من هوية الشخص وملكيته لحساب القناة قبل الاعتماد. الرمز صالح عشر دقائق والربط 24 ساعة.</p>
<form method="POST" action="{{ route('agent-operations.bind') }}">
@csrf
<label for="code">رمز الربط</label><input id="code" name="code" required maxlength="12" pattern="[A-Fa-f0-9]{12}" dir="ltr" autocomplete="off" style="display:block;margin:.5rem 0">
<label for="principal">السجل المعتمد</label><select name="principal" id="principal" required style="display:block;width:100%;margin:.5rem 0">
<option value="">اختر السجل الصحيح</option>
@foreach($choices as $role=>$rows)
<optgroup label="{{ ['staff'=>'الموظفون','owner'=>'الملاك','tenant'=>'المستأجرون الحاليون'][$role] }}">
@foreach($rows as $item)
<option value="{{ $role.':'.$item->id }}">{{ $item->name }} — #{{ $item->id }} {{ $role==='staff'?'('.$item->role.')':'' }}</option>
@endforeach
</optgroup>
@endforeach
</select>
<label><input required type="checkbox" name="verified" value="1"> تحققت من الهوية مستقلاً، وأوافق على ربط هذا السجل وصلاحياته بالقناة.</label>
<div style="margin-top:.75rem"><button type="submit" class="btn btn-primary">اعتماد الربط</button></div>
</form>
<p>إنشاء بلاغات المستأجر من المحادثة: {{ $enabled?'مفعّل بحسب إعداد الشركة':'متوقف؛ فعّل بوابة الصيانة من إعدادات الشركة للسماح بذلك' }}.</p>
</div>
<div class="panel" style="padding:1.25rem"><h2>الروابط النشطة</h2>
@forelse($links as $actor=>$link)
<div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:center;margin:.75rem 0">
<span>{{ ['staff'=>'موظف','owner'=>'مالك','tenant'=>'مستأجر'][$link['role']] }} · سجل #{{ $link['id'] }} · ينتهي {{ date('Y-m-d H:i',$link['expires']) }}</span>
<form method="POST" action="{{ route('agent-operations.revoke') }}">@csrf<input type="hidden" name="binding" value="{{ $actor }}"><button class="btn" type="submit">إلغاء الربط</button></form>
</div>
@empty<p>لا توجد روابط فعالة.</p>@endforelse
</div>
@endsection
