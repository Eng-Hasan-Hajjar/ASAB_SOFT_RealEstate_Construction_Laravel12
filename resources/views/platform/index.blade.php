@extends('layouts.app')
@section('title','إدارة المنصة والشركات')
@section('content')
<div class="page-heading"><div><span class="eyebrow">PLATFORM ADMINISTRATION</span><h1>إدارة الشركات والمساحات</h1><p>أنشئ شركة ثم اضغط «فتح مساحة الشركة» لإضافة العقارات والوحدات وإدارة العمل مباشرةً، دون تسجيل الدخول بحساب آخر.</p></div><span class="local-pill">الصلاحية: مالك المنصة فقط</span></div>
<div class="finance-tiles"><div class="stat-card"><span>إجمالي الشركات</span><strong>{{ $totals['companies'] }}</strong></div><div class="stat-card"><span>الشركات النشطة</span><strong>{{ $totals['active'] }}</strong></div><div class="stat-card"><span>حسابات المستخدمين</span><strong>{{ $totals['users'] }}</strong></div></div>
<div class="content-grid"><section class="panel edit-panel"><h3>تأسيس شركة جديدة</h3><p class="muted">تُنشأ مساحة معزولة وحساب مدير للشركة. اختر كلمة مرور قوية يتم تسليمها بأمان.</p><form action="{{ route('platform.companies.store') }}" method="POST" class="form-stack">@csrf
<label class="field-label">اسم الشركة *</label><input name="name" value="{{ old('name') }}" required><label class="field-label">الرمز الإنجليزي الفريد *</label><input name="slug" dir="ltr" value="{{ old('slug') }}" placeholder="dammam-estates" required><label class="field-label">الدولة *</label><select name="country_code"><option value="SA">السعودية · SAR</option><option value="BH">البحرين · BHD</option></select><label class="field-label">المدينة</label><input name="city" value="{{ old('city') }}"><label class="field-label">اسم مدير الشركة *</label><input name="owner_name" value="{{ old('owner_name') }}" required><label class="field-label">بريد مدير الشركة *</label><input name="owner_email" type="email" dir="ltr" value="{{ old('owner_email') }}" required><label class="field-label">كلمة مرور المدير *</label><input name="owner_password" type="password" minlength="12" autocomplete="new-password" required><label class="field-label">تأكيد كلمة المرور *</label><input name="owner_password_confirmation" type="password" minlength="12" autocomplete="new-password" required><button class="btn btn-primary full" type="submit">إنشاء الشركة وحساب المدير</button></form></section>
<section class="panel"><div class="panel-head"><h3>الشركات المسجلة</h3></div><div class="simple-list">@forelse($companies as $company)<div class="company-row"><span class="list-avatar">⌂</span><div><strong>{{ $company->name }}</strong><small>{{ $company->slug }} · {{ $company->country_code }} / {{ $company->currency }} · {{ $company->users_count }} مستخدم</small></div>@if($company->is_active)<form method="POST" action="{{ route('platform.enter',$company) }}">@csrf<button type="submit" class="btn btn-primary" style="min-height:34px;padding:6px 12px">فتح مساحة الشركة</button></form>@endif
<form action="{{ route('platform.companies.toggle',$company) }}" method="POST" class="js-confirm" data-confirm="تأكيد تغيير حالة الشركة؟">@csrf @method('PATCH')<button class="toggle-status {{ $company->is_active?'enabled':'disabled' }}" type="submit">{{ $company->is_active?'نشطة':'موقوفة' }}</button></form></div>@empty<div class="empty-small">لا توجد شركات.</div>@endforelse</div>{{ $companies->links() }}</section></div>

{{-- V10-F07: backups — platform-owner only. Storage outside public/; no web restore button by design. --}}
<section class="panel" style="margin-top:22px">
 <div class="panel-head"><h3>النسخ الاحتياطية</h3><span class="tiny-label">تُحفظ خارج مجلد النشر · استرجاعها إجراء موثّق في بيئة معزولة</span></div>
 <div class="doc-actions" style="margin-bottom:14px">
  <form method="POST" action="{{ route('platform.backups.run') }}" class="inline-form js-confirm" data-title="نسخ احتياطي كامل" data-confirm="سيتم إنشاء نسخة احتياطية كاملة من قاعدة البيانات الآن. النسخة المجدولة اليومية تعمل تلقائياً الساعة 03:00." data-ok="تشغيل النسخ">@csrf
   <button class="btn btn-primary" type="submit"><x-ops-icon name="shield" /> تشغيل نسخ احتياطي كامل الآن</button>
  </form>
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
