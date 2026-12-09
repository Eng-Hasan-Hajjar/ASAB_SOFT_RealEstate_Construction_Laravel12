@extends('layouts.app')
@section('title','الإعدادات والتعريفات')
@section('content')
@php
  $isAdmin = \App\Support\Workspace::role()==='company_admin';
  $tabs = ['company'=>'بيانات الشركة والهوية','methods'=>'طرق الدفع','currency'=>'العملات','lists'=>'القوائم والتعريفات','modules'=>'الوحدات الاختيارية','printing'=>'قوالب الطباعة'];
  $accountTypes = ['cash'=>'صندوق نقدي','bank'=>'حساب بنكي','any'=>'أي حساب'];
@endphp
<div class="page-heading">
  <div><span class="eyebrow">COMPANY SETTINGS</span><h1>الإعدادات والتعريفات</h1>
  <p>تهيئة النظام بحسب احتياج {{ $company->name }}: الهوية والمستندات، طرق الدفع، القوائم، الوحدات الاختيارية، والطباعة.</p></div>
</div>
<nav class="v11-chips" aria-label="أقسام الإعدادات">
  @foreach($tabs as $k=>$label)<a class="v11-chip {{ $tab===$k?'is-on':'' }}" href="{{ route('settings.index',['tab'=>$k]) }}" @if($tab===$k) aria-current="page" @endif>{{ $label }}</a>@endforeach
  <a class="v11-chip" href="{{ route('support-access.index') }}">الدعم الفني والوصول</a>
</nav>

@if($tab==='company')
<section class="panel">
  <div class="panel-head"><h3>بيانات الشركة الظاهرة في النظام والمستندات</h3>@unless($isAdmin)<span class="tiny-label">للعرض فقط — التعديل لمدير الشركة</span>@endunless</div>
  <form method="POST" action="{{ route('settings.company') }}" enctype="multipart/form-data" class="v11-qr-fields">
    @csrf @method('PUT')
    @foreach(['name'=>'اسم الشركة *','phone'=>'الهاتف','email'=>'البريد الإلكتروني','city'=>'المدينة','address'=>'العنوان','tax_number'=>'الرقم الضريبي','commercial_register'=>'السجل التجاري'] as $f=>$label)
      <div><label class="field-label" for="co_{{ $f }}">{{ $label }}</label><input id="co_{{ $f }}" name="{{ $f }}" value="{{ old($f,$company->$f) }}" @if($f==='name') required @endif @disabled(!$isAdmin) @if(in_array($f,['email','phone','tax_number','commercial_register'])) dir="ltr" @endif></div>
    @endforeach
    <div class="v11-span-2"><label class="field-label" for="co_app_name">اسم التطبيق لهذه الشركة</label><input id="co_app_name" name="app_name" maxlength="80" value="{{ old('app_name',$company->setting('branding.app_name',$company->name)) }}" @disabled(!$isAdmin)><small class="tiny-label">يظهر في manifest واسم زر التثبيت كـ «عصب سوفت — الاسم». لا يغيّر هوية عصب سوفت أو بيانات الشركة القانونية.</small></div>
    <div class="v11-span-2"><label class="field-label" for="co_footer">تذييل المستندات المطبوعة</label><input id="co_footer" name="document_footer" maxlength="500" value="{{ old('document_footer',$company->document_footer) }}" @disabled(!$isAdmin)></div>
    <div><label class="field-label" for="co_logo">الشعار (PNG/JPG/WebP حتى 1MB)</label><input id="co_logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp" @disabled(!$isAdmin)>
      @if($company->documentLogoPath())<p><img src="{{ route('settings.logo') }}" alt="الشعار الحالي" style="max-height:60px"></p><label><input type="checkbox" name="remove_logo" value="1" @disabled(!$isAdmin)> إزالة الشعار</label>@endif</div>
    <div><span class="field-label">الدولة والعملة</span><p>{{ $company->country_code==='BH'?'البحرين':'السعودية' }} · {{ $company->currency }}</p></div>
    @php($subState=\App\Support\Subscriptions::state($company))
    <div><span class="field-label">الاشتراك (يديره عصب سوفت)</span><p>{{ \App\Support\Subscriptions::LABELS[$subState['state']] }}@if($subState['sub']) · {{ $subState['sub']->plan?->name ?? 'بدون باقة' }} · حتى {{ $subState['sub']->ends_on->format('Y-m-d') }}@endif</p></div>
    @if($isAdmin)<div class="v11-span-2"><button class="btn btn-primary" type="submit">حفظ بيانات الشركة</button></div>@endif
  </form>
</section>
@endif

@if($tab==='methods')
<section class="panel">
  <div class="panel-head"><h3>طرق الدفع</h3><span class="tiny-label">تظهر في سند القبض وصفحة الفاتورة، ويتحقق الخادم منها عند الترحيل.</span></div>
  <div class="table-scroll"><table class="data-table">
    <thead><tr><th>الاسم</th><th>نوع الحساب المسموح</th><th>الحالة</th><th>إجراءات</th></tr></thead>
    <tbody>
    @foreach($methods as $m)
      <tr>
        <td colspan="3">
          <form method="POST" action="{{ route('settings.methods.update',$m->id) }}" class="v11-inline-row">@csrf @method('PUT')
            <input name="name" value="{{ $m->name }}" maxlength="100" required aria-label="اسم طريقة الدفع">
            <select name="account_type" data-native aria-label="نوع الحساب">@foreach($accountTypes as $k=>$l)<option value="{{ $k }}" @selected($m->account_type===$k)>{{ $l }}</option>@endforeach</select>
            <label><input type="checkbox" name="is_active" value="1" @checked($m->is_active)> مفعلة</label>
            <button class="table-action" type="submit">حفظ</button>
            @if($m->is_system)<span class="tiny-label">أساسية</span>@endif
            @if(in_array($m->code,$usedMethods,true))<span class="tiny-label">مستخدمة</span>@endif
          </form>
        </td>
        <td>@if(!$m->is_system && !in_array($m->code,$usedMethods,true))<form method="POST" action="{{ route('settings.methods.destroy',$m->id) }}" class="inline-form js-confirm" data-confirm="حذف طريقة الدفع «{{ $m->name }}»؟">@csrf @method('DELETE')<button class="table-action danger-text" type="submit">حذف</button></form>@else<span class="tiny-label">يمكن تعطيلها فقط</span>@endif</td>
      </tr>
    @endforeach
    </tbody>
  </table></div>
  <form method="POST" action="{{ route('settings.methods.store') }}" class="v11-inline-row" style="margin-top:14px">@csrf
    <input name="name" maxlength="100" required placeholder="طريقة جديدة، مثلاً: شيك أو STC Pay" aria-label="اسم طريقة جديدة">
    <select name="account_type" data-native aria-label="نوع الحساب">@foreach($accountTypes as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
    <button class="btn btn-primary" type="submit">إضافة</button>
  </form>
</section>
@endif

@if($tab==='currency')
<section class="panel">
  <div class="panel-head"><h3>العملة الأساسية</h3></div>
  <p><b>{{ $company->currency }}</b> — كل المبالغ والقيود والتقارير تُسجَّل بهذه العملة.</p>
  <p class="tiny-label">{{ $hasFinance ? 'لا يمكن تغيير العملة الأساسية بعد وجود فواتير أو دفعات أو قيود، لأن ذلك يفسد الأرصدة السابقة.' : 'لا توجد سجلات مالية بعد؛ تغيير العملة الأساسية يتم عبر مالك المنصة مع دولة الشركة.' }}</p>
  <div class="v11-switch" aria-disabled="true">
    <input type="checkbox" disabled aria-label="العملات المتعددة">
    <span><b>تحصيل بعملات متعددة (USD، EUR…) — غير مفعّل</b>
    <small>غير مكتمل عمداً: يتطلب تسجيل عملة كل عملية وسعر صرفها، والعملة الأساسية، وفروق إعادة التقييم، وتقارير وتسويات بالعملتين. لن يُفعَّل بإضافة اسم عملة فقط.</small></span>
  </div>
</section>
@endif

@if($tab==='lists')
<section class="panel">
  <div class="panel-head"><h3>القوائم والتعريفات</h3><span class="tiny-label">أضف قيماً إلى القوائم المنسدلة. القيم الأساسية تبقى دائماً، والقيمة المستخدمة لا تُحذف بل تُعطّل.</span></div>
  @foreach(\App\Support\ReferenceLists::EXTENDABLE as $key=>$def)
    <h4 style="margin:18px 0 6px">{{ $def['title'] }}</h4>
    <p class="tiny-label">الأساسية: {{ implode('، ', \App\Support\ReferenceLists::builtIn($key)) }}</p>
    @foreach($refValues->get($key, collect()) as $v)
      <div class="v11-inline-row">
        <form method="POST" action="{{ route('settings.values.update',$v->id) }}" class="v11-inline-row">@csrf @method('PUT')
          <input name="label" value="{{ $v->label }}" maxlength="120" required aria-label="القيمة">
          <label><input type="checkbox" name="is_active" value="1" @checked($v->is_active)> مفعلة</label>
          <button class="table-action" type="submit">حفظ</button>
        </form>
        <form method="POST" action="{{ route('settings.values.destroy',$v->id) }}" class="inline-form js-confirm" data-confirm="حذف القيمة «{{ $v->label }}»؟">@csrf @method('DELETE')<button class="table-action danger-text" type="submit">حذف</button></form>
      </div>
    @endforeach
    <form method="POST" action="{{ route('settings.values.store') }}" class="v11-inline-row">@csrf
      <input type="hidden" name="list_key" value="{{ $key }}">
      <input name="label" maxlength="120" required placeholder="قيمة جديدة" aria-label="قيمة جديدة في {{ $def['title'] }}">
      <button class="btn btn-outline" type="submit">إضافة</button>
    </form>
  @endforeach
</section>
@endif

@if($tab==='modules')
<section class="panel">
  <div class="panel-head"><h3>الوحدات الاختيارية والتنبيهات</h3>@unless($isAdmin)<span class="tiny-label">للعرض فقط — التعديل لمدير الشركة</span>@endunless</div>
  <form method="POST" action="{{ route('settings.modules') }}">@csrf @method('PUT')
    <label class="v11-switch"><input type="checkbox" name="construction" value="1" @checked($company->moduleEnabled('construction')) @disabled(!$isAdmin)>
      <span><b>المقاولات والتشغيل التجاري</b><small>المشاريع والمهام والمصروفات والمقاولون. التعطيل يخفيها من القائمة ويمنع الإضافة والتعديل، والبيانات السابقة تبقى محفوظة ومقروءة. لا يؤثر على إدارة العقارات أو صيانتها.</small>
      @unless($company->moduleEnabled('construction'))<small><a href="{{ route('modules.index','projects') }}">عرض بيانات المشاريع السابقة</a> · <a href="{{ route('modules.index','expenses') }}">المصروفات السابقة</a></small>@endunless</span></label>
    <label class="v11-switch"><input type="checkbox" name="crm" value="1" @checked($company->moduleEnabled('crm')) @disabled(!$isAdmin)>
      <span><b>الفرص التجارية CRM</b><small>متابعة العملاء المحتملين. التعطيل لا يحذف أي فرصة مسجلة.</small>
      @unless($company->moduleEnabled('crm'))<small><a href="{{ route('modules.index','leads') }}">عرض الفرص السابقة</a></small>@endunless</span></label>
    <label class="v11-switch"><input type="checkbox" name="maintenance_portal" value="1" @checked($company->setting('maintenance_portal')) @disabled(!$isAdmin)>
      <span><b>طلبات الصيانة من المستأجرين عبر رقم الجوال</b><small>صفحة عامة يدخل فيها المستأجر رقم جواله المسجل ورقم عقده الساري للتحقق قبل تسجيل الطلب. الرابط: <code dir="ltr">{{ route('maintenance.portal',$company->slug) }}</code></small></span></label>
    <div style="max-width:260px"><label class="field-label" for="alertDays">التنبيه قبل انتهاء العقد (أيام)</label><input id="alertDays" type="number" name="lease_alert_days" min="7" max="180" value="{{ $company->setting('lease_alert_days') }}" @disabled(!$isAdmin)></div>
    <fieldset class="v12-thresholds" @disabled(!$isAdmin)><legend>عتبات التحليل والتنبيه الداخلي</legend>
      <div><label class="field-label" for="expensePercent">زيادة المصروف (%)</label><input id="expensePercent" type="number" step="0.1" min="1" max="1000" name="expense_increase_percent" value="{{ old('expense_increase_percent',$company->setting('analytics.expense_increase_percent',30)) }}"></div>
      <div><label class="field-label" for="expenseMinimum">الحد الأدنى للزيادة ({{ $company->currency }})</label><input id="expenseMinimum" type="number" step="0.001" min="0" name="expense_increase_minimum" value="{{ old('expense_increase_minimum',$company->setting('analytics.expense_increase_minimum',1000)) }}"></div>
      <div><label class="field-label" for="utilityPercent">تفاوت الاستهلاك (%)</label><input id="utilityPercent" type="number" step="0.1" min="1" max="1000" name="utility_increase_percent" value="{{ old('utility_increase_percent',$company->setting('analytics.utility_increase_percent',50)) }}"></div>
      <div><label class="field-label" for="utilityAbsolute">الحد الأدنى لتفاوت الاستهلاك</label><input id="utilityAbsolute" type="number" step="0.001" min="0" name="utility_increase_absolute" value="{{ old('utility_increase_absolute',$company->setting('analytics.utility_increase_absolute',100)) }}"></div>
      <p class="tiny-label">تعمل العتبات على بيانات الشركة فقط. تفاوت الاستهلاك يحتاج أربعة أشهر مكتملة، وهو مؤشر مراجعة وليس اتهاماً أو حكماً آلياً.</p>
      <div><label class="field-label" for="voucherThreshold">حد اعتماد السندات ({{ $company->currency }}) — فارغ = بلا اعتماد</label><input id="voucherThreshold" type="number" step="0.001" min="0" name="voucher_approval_threshold" value="{{ old('voucher_approval_threshold',$company->setting('vouchers.approval_threshold')) }}"></div>
      <div><label class="field-label" for="rentHorizon">إصدار مستحق الإيجار تلقائياً عند القبض حتى (يوماً قادمة)</label><input id="rentHorizon" type="number" min="0" max="366" name="rent_issue_horizon_days" value="{{ old('rent_issue_horizon_days',$company->setting('rent.issue_horizon_days',31)) }}"></div>
      <p class="tiny-label">السند الذي يتجاوز الحد ويُنشئه غير المدير ينتظر اعتماد المدير ولا يؤثر في الأرصدة قبل ذلك. الدفعات المقدمة/الرصيد الدائن غير مفعّلة حتى اعتماد سياسة محاسبية.</p>
    </fieldset>
    <div class="v11-switch" aria-disabled="true"><input type="checkbox" disabled aria-label="الرصيد المقدم"><span><b>الأرصدة الدائنة والدفعات المقدمة — غير مفعّل</b><small>يحتاج قراراً محاسبياً معتمداً من صاحب المشروع. حالياً يُرفض أي مبلغ يتجاوز المستحق، ولا تُنشأ فواتير وهمية.</small></span></div>
    @if($isAdmin)<button class="btn btn-primary" type="submit">حفظ الإعدادات</button>@endif
  </form>
</section>
@endif

@if($tab==='printing')
<section class="panel">
  <div class="panel-head"><h3>قوالب الطباعة على سندات مطبوعة مسبقاً</h3><a class="btn btn-primary" href="{{ route('print-templates.create') }}">+ قالب جديد</a></div>
  <p class="tiny-label">تُطبع البيانات المتغيرة فقط (الاسم، المبلغ، التاريخ، الرقم…) فوق نموذجكم الورقي. طباعة PDF والطباعة الرقمية المعتادة تبقى متاحة كما هي.</p>
  <div class="simple-list">
    @forelse($templates as $t)
      <div class="company-row"><span class="list-avatar">🖨</span><div><strong>{{ $t->name }} @if($t->is_default)<span class="status-badge badge-available">الافتراضي</span>@endif</strong><small dir="ltr">{{ $t->paper_width_mm }} × {{ $t->paper_height_mm }} mm</small></div>
        <a class="table-action" href="{{ route('print-templates.edit',$t->id) }}">تعديل</a><a class="table-action" target="_blank" href="{{ route('print-templates.calibrate',$t->id) }}">صفحة المعايرة</a></div>
    @empty
      <div class="empty-small">لا توجد قوالب بعد.</div>
    @endforelse
  </div>
</section>
@endif
@endsection
