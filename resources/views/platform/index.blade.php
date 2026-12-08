@extends('layouts.app')
@section('title','إدارة المنصة والشركات')
@section('content')
<div class="page-heading"><div><span class="eyebrow">PLATFORM ADMINISTRATION</span><h1>إدارة الشركات والمساحات</h1><p>إدارة الشركات والاشتراكات والتراخيص بمؤشرات إجمالية فقط. الدخول إلى بيانات أي شركة يتطلب طلب دعم فني يوافق عليه مدير الشركة، بمدة وصلاحيات محددة ومسجلة.</p></div><span class="local-pill">الصلاحية: مالك المنصة فقط</span></div>
<div class="finance-tiles"><div class="stat-card"><span>إجمالي الشركات</span><strong>{{ $totals['companies'] }}</strong></div><div class="stat-card"><span>الشركات النشطة</span><strong>{{ $totals['active'] }}</strong></div><div class="stat-card"><span>حسابات المستخدمين</span><strong>{{ $totals['users'] }}</strong></div></div>
<div class="content-grid"><section class="panel edit-panel"><h3>تأسيس شركة جديدة</h3><p class="muted">تُنشأ مساحة معزولة وحساب مدير للشركة. اختر كلمة مرور قوية يتم تسليمها بأمان.</p><form action="{{ route('platform.companies.store') }}" method="POST" class="form-stack">@csrf
<label class="field-label">اسم الشركة *</label><input name="name" value="{{ old('name') }}" required><label class="field-label">الرمز الإنجليزي الفريد *</label><input name="slug" dir="ltr" value="{{ old('slug') }}" placeholder="dammam-estates" required><label class="field-label">الدولة *</label><select name="country_code"><option value="SA">السعودية · SAR</option><option value="BH">البحرين · BHD</option></select><label class="field-label">المدينة</label><input name="city" value="{{ old('city') }}"><label class="field-label">اسم مدير الشركة *</label><input name="owner_name" value="{{ old('owner_name') }}" required><label class="field-label">بريد مدير الشركة *</label><input name="owner_email" type="email" dir="ltr" value="{{ old('owner_email') }}" required><label class="field-label">كلمة مرور المدير *</label><input name="owner_password" type="password" minlength="12" autocomplete="new-password" required><label class="field-label">تأكيد كلمة المرور *</label><input name="owner_password_confirmation" type="password" minlength="12" autocomplete="new-password" required><button class="btn btn-primary full" type="submit">إنشاء الشركة وحساب المدير</button></form></section>
<section class="panel"><div class="panel-head"><h3>الشركات المسجلة</h3><span class="tiny-label">تطبيق الاشتراكات: {{ $enforcement==='read_only' ? 'مفعّل (قراءة فقط بعد السماح)' : 'غير مفعّل — تنبيهات فقط' }}</span></div>
@if($errors->has('support'))<div class="flash danger" role="alert">{{ $errors->first('support') }}</div>@endif
<div class="simple-list">
@forelse($companies as $company)
 @php($st=$states[$company->id] ?? ['state'=>'none','sub'=>null]) @php($g=($grants[$company->id] ?? collect())->first())
 <details class="v11-company">
  <summary class="company-row"><span class="list-avatar">⌂</span><div><strong>{{ $company->name }}</strong><small>{{ $company->slug }} · {{ $company->country_code }} / {{ $company->currency }} · {{ $company->users_count }} مستخدم</small></div>
   <span class="status-badge {{ in_array($st['state'],['expired','suspended','cancelled'])?'badge-occupied':(in_array($st['state'],['expiring','grace'])?'badge-inactive':'badge-available') }}">{{ \App\Support\Subscriptions::LABELS[$st['state']] }}</span>
   @if($g && $g->status==='pending')<span class="status-badge badge-inactive">طلب دعم معلق</span>@elseif($g)<span class="status-badge badge-available">دعم مسموح حتى {{ $g->expires_at->format('H:i') }}</span>@endif
  </summary>
  <div class="v11-company-body">
   <div class="v11-inline-row">
    <form action="{{ route('platform.companies.toggle',$company) }}" method="POST" class="js-confirm" data-confirm="تأكيد تغيير حالة الشركة؟ (تعطيل الشركة يمنع دخول موظفيها)">@csrf @method('PATCH')<button class="toggle-status {{ $company->is_active?'enabled':'disabled' }}" type="submit">{{ $company->is_active?'نشطة':'موقوفة' }}</button></form>
    @if($company->is_active && $g && $g->isUsable())
     <form method="POST" action="{{ route('platform.enter',$company) }}">@csrf<button type="submit" class="btn btn-primary">فتح جلسة الدعم ({{ \App\Models\SupportAccessGrant::scopeLabels()[$g->scope] }})</button></form>
    @endif
   </div>
   @if($company->is_active && !$g)
   <form method="POST" action="{{ route('platform.support.request',$company) }}" class="v11-qr-fields">@csrf
    <div class="v11-span-2"><label class="field-label" for="sr{{ $company->id }}">سبب طلب الدعم الفني *</label><input id="sr{{ $company->id }}" name="reason" required minlength="10" maxlength="500" placeholder="مثلاً: مراجعة خطأ في توليد فواتير شهر ديسمبر بطلب من العميل"></div>
    <div><label class="field-label">الصلاحية</label><select name="scope" data-native><option value="read_only">قراءة فقط</option><option value="full">قراءة وتعديل</option></select></div>
    <div><label class="field-label">المدة (دقيقة)</label><input type="number" name="duration_minutes" min="15" max="480" value="60" required></div>
    <div><button class="btn btn-outline" type="submit">إرسال طلب دعم للعميل</button></div>
   </form>
   @endif
   <h4 class="v11-qr-h">الاشتراك</h4>
   @php($sub=$st['sub'])
   <form method="POST" action="{{ route('platform.subscriptions.save',$company) }}" class="v11-qr-fields">@csrf @method('PUT')
    <div><label class="field-label">الباقة</label><select name="plan_id" data-native><option value="">بدون باقة</option>@foreach($plans as $pl)<option value="{{ $pl->id }}" @selected($sub?->plan_id===$pl->id)>{{ $pl->name }}</option>@endforeach</select></div>
    <div><label class="field-label">الإصدار</label><select name="edition" data-native><option value="saas" @selected(($sub->edition??'saas')==='saas')>سحابي SaaS</option><option value="installed" @selected(($sub->edition??'')==='installed')>نسخة مُنصّبة</option></select></div>
    <div><label class="field-label">البداية</label><input type="date" name="starts_on" required value="{{ $sub?->starts_on?->format('Y-m-d') ?? today()->toDateString() }}"></div>
    <div><label class="field-label">الانتهاء</label><input type="date" name="ends_on" required value="{{ $sub?->ends_on?->format('Y-m-d') ?? today()->addYear()->subDay()->toDateString() }}"></div>
    <div><label class="field-label">أيام السماح</label><input type="number" name="grace_days" min="0" max="90" required value="{{ $sub->grace_days ?? config('subscriptions.default_grace_days') }}"></div>
    <div><label class="field-label">النوع</label><select name="status" data-native><option value="active" @selected(($sub->status??'active')!=='trial')>مدفوع</option><option value="trial" @selected(($sub->status??'')==='trial')>تجريبي</option></select></div>
    <div><button class="btn btn-primary" type="submit">حفظ الاشتراك</button></div>
   </form>
   @if($sub)
   <div class="v11-inline-row">
    <form method="POST" action="{{ route('platform.subscriptions.renew',$company) }}" class="v11-inline-row">@csrf<input type="number" name="months" min="1" max="60" value="12" aria-label="أشهر التجديد" style="max-width:90px"><button class="btn btn-outline" type="submit">تجديد</button></form>
    @if(in_array($sub->status,['suspended','cancelled']))
     <form method="POST" action="{{ route('platform.subscriptions.resume',$company) }}">@csrf<button class="btn btn-outline" type="submit">استئناف</button></form>
    @else
     <form method="POST" action="{{ route('platform.subscriptions.suspend',$company) }}" class="v11-inline-row js-confirm" data-confirm="تعليق إداري للاشتراك؟">@csrf<input name="reason" required minlength="5" maxlength="500" placeholder="سبب التعليق"><button class="btn btn-outline" type="submit">تعليق</button></form>
    @endif
   </div>
   <p class="tiny-label">{{ $st['state']==='grace' ? 'في فترة السماح حتى '.$st['grace_until'] : ($st['days_left']!==null && $st['days_left']>=0 ? 'متبقٍ '.$st['days_left'].' يوماً' : '') }}{{ $sub->suspension_reason ? ' · السبب: '.$sub->suspension_reason : '' }}</p>
   @endif
  </div>
 </details>
@empty<div class="empty-small">لا توجد شركات.</div>@endforelse
</div>{{ $companies->links() }}</section></div>

<section class="panel" style="margin-top:22px">
 <div class="panel-head"><h3>الباقات</h3><span class="tiny-label">تحديد الوحدات بحسب الباقة يعمل فقط عند تفعيل SUBSCRIPTION_PLAN_GATING</span></div>
 <div class="simple-list">@forelse($plans as $pl)<div class="company-row"><span class="list-avatar">★</span><div><strong>{{ $pl->name }}</strong><small dir="ltr">{{ $pl->code }} · {{ number_format((float)$pl->price,2) }} {{ $pl->currency }} / {{ $pl->period_months }} شهراً · {{ implode(', ',$pl->modules ?: ['—']) }}</small></div></div>@empty<div class="empty-small">لا توجد باقات.</div>@endforelse</div>
 <form method="POST" action="{{ route('platform.plans.store') }}" class="v11-qr-fields" style="margin-top:12px">@csrf
  <div><label class="field-label">الرمز *</label><input name="code" dir="ltr" required maxlength="40"></div>
  <div><label class="field-label">الاسم *</label><input name="name" required maxlength="120"></div>
  <div><label class="field-label">السعر *</label><input type="number" step="0.001" min="0" name="price" required value="0"></div>
  <div><label class="field-label">المدة (أشهر) *</label><input type="number" name="period_months" min="1" max="60" value="12" required></div>
  <div class="v11-span-2"><span class="field-label">الوحدات الاختيارية المشمولة</span>
   <label><input type="checkbox" name="modules[]" value="construction"> المقاولات</label> <label><input type="checkbox" name="modules[]" value="crm"> CRM</label> <label><input type="checkbox" name="modules[]" value="maintenance_portal"> بوابة الصيانة</label></div>
  <div><button class="btn btn-outline" type="submit">إضافة باقة</button></div>
 </form>
</section>

{{-- V10-F07: backups — platform-owner only. Storage outside public/; no web restore button by design. --}}
<section class="panel" style="margin-top:22px">
 <div class="panel-head"><h3>النسخ الاحتياطية</h3><span class="tiny-label">تُحفظ خارج مجلد النشر · استرجاعها إجراء موثّق في بيئة معزولة</span></div>
 <div class="doc-actions" style="margin-bottom:14px">
  <form method="POST" action="{{ route('platform.backups.run') }}" class="inline-form js-confirm" data-title="نسخ احتياطي كامل" data-confirm="سيتم إنشاء نسخة احتياطية كاملة من قاعدة البيانات الآن. النسخة المجدولة اليومية تعمل تلقائياً الساعة 03:00." data-ok="تشغيل النسخ">@csrf
   <button class="btn btn-primary" type="submit"><x-ops-icon name="shield" /> تشغيل نسخ احتياطي كامل الآن</button>
  </form>
  @if(!\App\Http\Controllers\MfaController::recentlyConfirmed(request()))
  <form method="POST" action="{{ route('platform.confirm') }}" class="v11-inline-row" style="width:100%">@csrf
   <span class="tiny-label">تنزيل النسخ يتطلب تأكيد الهوية (صالح 10 دقائق):</span>
   <input type="password" name="current_password" required autocomplete="current-password" placeholder="كلمة المرور" aria-label="كلمة المرور">
   @if(auth()->user()->hasMfa())<input name="code" required inputmode="numeric" dir="ltr" placeholder="رمز التحقق" aria-label="رمز التحقق">@endif
   <button class="btn btn-outline" type="submit">تأكيد</button>
  </form>
  @endif
  @if($errors->has('confirm') || $errors->has('code') || $errors->has('current_password'))<div class="flash danger" role="alert" style="width:100%">{{ $errors->first('confirm') ?: ($errors->first('code') ?: $errors->first('current_password')) }}</div>@endif
  @unless(auth()->user()->hasMfa())<span class="tiny-label" style="width:100%">⚠ لم تفعّل التحقق الثنائي لحساب مالك المنصة بعد — <a href="{{ route('mfa.setup') }}">فعّله الآن</a>.</span>@endunless
  <span class="tiny-label" style="align-self:center">تصدير بيانات شركة واحدة يتم عبر الأمر: <code dir="ltr">php artisan asab:backup --company=&lt;id&gt;</code> — لا تستطيع أي شركة الوصول لبيانات غيرها.</span>
 </div>
 <div class="table-scroll"><table class="data-table">
  <thead><tr><th>الاسم</th><th>النوع</th><th>التاريخ</th><th>الحجم</th><th>الحالة</th><th>تنزيل</th></tr></thead>
  <tbody>
  @forelse($backups as $backup)
   <tr>
    <td dir="ltr">{{ $backup['name'] }}</td>
    <td>{{ $backup['kind']==='full'?'نسخة كاملة':'تصدير شركة #'.$backup['company_id'] }}</td>
    <td>{{ \Illuminate\Support\Carbon::parse($backup['created_at'])->format('Y-m-d H:i') }}</td>
    <td>{{ $backup['exists'] ? number_format(($backup['size'] ?? 0)/1024, 1).' KB' : 'الملف مفقود' }}</td>
    <td><span class="status-badge {{ $backup['status']==='success' ? 'badge-available' : 'badge-inactive' }}">{{ $backup['status']==='success'?'ناجحة':'فاشلة' }}</span></td>
    <td>@if($backup['kind']==='full' && ($backup['exists'] ?? false))<a class="table-action" href="{{ route('platform.backups.download',$backup['name']) }}"><x-ops-icon name="download" /> تنزيل</a>@else<span style="color:#8296a8">—</span>@endif</td>
   </tr>
  @empty
   <tr><td colspan="6" class="empty-small">لا توجد نسخ مسجلة بعد — شغّل نسخة يدوياً أو انتظر المجدول اليومي.</td></tr>
  @endforelse
  </tbody>
 </table></div>
</section>
@endsection
