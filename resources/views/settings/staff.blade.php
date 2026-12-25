@extends('layouts.app')
@section('title','حسابات الدخول والصلاحيات')
@section('content')
<div class="page-heading"><div><span class="eyebrow">ACCOUNTS & ROLES</span><h1>حسابات الدخول والصلاحيات</h1><p>حسابات الدخول هنا منفصلة عن <a href="{{ route('workers.index') }}">دليل الموظفين والعمال</a> — لا تنشئ حساب دخول لكل عامل إلا عند الحاجة لاستخدام المنصة بنفسه.</p></div></div>

@if(session('success'))<div class="soft-note" style="background:#f0fdf4;border-color:#16a34a;margin-bottom:10px">{{ session('success') }}</div>@endif
@if(session('activation_url'))
 <div class="soft-note" style="background:#eff6ff;border-color:#2563eb;margin-bottom:12px">
  <b>رابط تفعيل خاص (لا تشاركه في مجموعات عامة):</b>
  <div style="display:flex;gap:8px;margin-top:6px;direction:ltr"><input id="actUrl" value="{{ session('activation_url') }}" readonly style="flex:1;padding:8px" dir="ltr"><button type="button" class="btn btn-outline" onclick="document.getElementById('actUrl').select();document.execCommand('copy')">نسخ الرابط</button></div>
 </div>
@endif
@if($errors->any())<div class="soft-note" style="background:#fef2f2;border-color:#dc2626;color:#991b1b;margin-bottom:10px">{{ $errors->first() }}</div>@endif

<div class="content-grid">
 <section class="panel edit-panel"><h3>إنشاء حساب دخول جديد</h3>
  <p class="tiny-label">لحساب شركة إضافي باسم «أسوار الخليج»: أدخل البريد الإلكتروني الحقيقي المؤكد للشركة فقط واترك تفعيل الرابط آمناً مفعّلاً. لا يُنشئ النظام بريداً خارجياً ولا ينشر كلمة مرور. حساب عمر الحالي لا يتأثر.</p>
  <div style="margin-bottom:8px"><button type="button" class="btn btn-outline" onclick="document.getElementById('stName').value='أسوار الخليج'">تعبئة اسم «أسوار الخليج»</button></div>
  <form action="{{ route('staff.store') }}" method="POST" class="form-stack">@csrf
   <label class="field-label">الاسم المعروض (الكامل أو المختصر) *</label><input id="stName" name="name" value="{{ old('name') }}" required maxlength="255">
   <label class="field-label">رقم الجوال (اختياري)</label><input name="phone" value="{{ old('phone') }}" dir="ltr" maxlength="40">
   <label class="field-label">البريد الإلكتروني الحقيقي المؤكد *</label><input name="email" type="email" dir="ltr" value="{{ old('email') }}" required maxlength="255" placeholder="name@company-domain.sa">
   <label class="field-label">الدور التشغيلي *</label>
   <select name="role">
    <option value="manager" @selected(old('role')==='manager')>مدير المكتب — صلاحيات إدارية وتشغيلية معتمدة</option>
    <option value="agent" @selected(old('role')==='agent')>مساعد إداري — عقارات ومستأجرون وعقود وتحصيل دون اعتماد مالي حر</option>
    <option value="accountant" @selected(old('role')==='accountant')>محاسب — مستندات مالية وتقارير وتسليم للمحاسب</option>
    <option value="field_worker" @selected(old('role')==='field_worker')>فني صيانة / عامل نظافة (دخول) — المهام الموكلة له فقط</option>
    <option value="viewer" @selected(old('role')==='viewer')>مالك عقار / اطلاع محدود — يُحدد نطاقه من الأعمدة بالأدنى</option>
    @if(\App\Support\Workspace::role()==='company_admin')<option value="company_admin" @selected(old('role')==='company_admin')>مدير الشركة — كامل صلاحيات الشركة</option>@endif
   </select>
   <label style="font-size:13px;display:block;margin-top:6px"><input type="checkbox" name="send_activation" value="1" id="sendAct" @checked(old('send_activation', true))> إصدار رابط تفعيل آمن بدلاً من تحديد كلمة مرور (مُوصى به — لا تُطبع أو تُنشر كلمة مرور)</label>
   <div id="pwBox" style="display:none">
    <label class="field-label">كلمة مرور أولية (اختياري إن فعّل رابط التفعيل)</label><input name="password" id="pwInput" type="password" minlength="12" autocomplete="new-password">
    <label class="field-label">تأكيد كلمة المرور</label><input name="password_confirmation" id="pwInput2" type="password" minlength="12" autocomplete="new-password">
   </div>
   <details style="margin-top:4px"><summary style="cursor:pointer;font-size:13px;font-weight:700">نطاق العقارات المخولة (اختياري — للموظف المحدود ومالك العقار)</summary>
    <div style="max-height:160px;overflow:auto;padding:6px;border:1px solid #e2e8f0;border-radius:6px;margin-top:6px">
     @foreach($properties as $p)<label style="display:block;font-size:12px"><input type="checkbox" name="property_ids[]" value="{{ $p->id }}"> {{ $p->name }}</label>@endforeach
    </div>
   </details>
   <button class="btn btn-primary full">إنشاء حساب الدخول بأمان</button>
  </form>
 </section>

 <section class="panel"><div class="panel-head"><h3>حسابات الدخول الحالية</h3><span class="tiny-label">الحسابات القائمة وأرصدة وأذونات عمر الحالية لا تُمسّ</span></div><div class="simple-list">@forelse($users as $u)<div class="company-row"><span class="list-avatar">{{ mb_substr($u->name,0,1) }}</span><div><strong>{{ $u->name }}</strong><small>{{ $u->email }}{{ $u->phone ? ' · '.$u->phone : '' }} · {{ ['company_admin'=>'مدير الشركة','manager'=>'مدير المكتب','agent'=>'مساعد إداري / عمليات','accountant'=>'محاسب','viewer'=>'اطلاع محدود / مالك','field_worker'=>'فني / عامل ميداني'][$u->role]??$u->role }}</small></div>@if($u->id!==auth()->id())<a class="table-action" href="{{ route('staff.permissions',$u) }}">الدور والصلاحيات</a><form method="POST" action="{{ route('staff.toggle',$u) }}" class="js-confirm" data-confirm="تأكيد تغيير حالة هذا الحساب؟">@csrf @method('PATCH')<button class="toggle-status {{ $u->is_active?'enabled':'disabled' }}">{{ $u->is_active?'نشط':'موقوف' }}</button></form>@else<span class="status-pill">حسابك</span>@endif</div>@empty<div class="empty-small">لا يوجد حسابات موظفين بعد.</div>@endforelse</div>{{ $users->links() }}</section>
</div>
@endsection
@push('scripts')<script>document.addEventListener('DOMContentLoaded',()=>{const cb=document.getElementById('sendAct'),box=document.getElementById('pwBox');function sync(){box.style.display=cb.checked?'none':'block';}cb.addEventListener('change',sync);sync();});</script>@endpush
