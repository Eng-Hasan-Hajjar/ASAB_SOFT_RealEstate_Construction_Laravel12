<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
 <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
 <meta name="csrf-token" content="{{ csrf_token() }}">
 <meta name="theme-color" content="#f5f7fb">
 <script>
 try {
   const choice=localStorage.getItem('asab-ui-theme');
   document.documentElement.dataset.theme=choice==='dark'||choice==='light'?choice:(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');
   if(localStorage.getItem('asab-ui-rail')==='1')document.documentElement.dataset.rail='compact';
 } catch (_) {}
 </script>
 @php
  $pwaCompany=\App\Support\Workspace::ownerHome()?null:\App\Support\Workspace::company();
  $pwaName=$pwaCompany?trim((string)$pwaCompany->setting('branding.app_name',$pwaCompany->name)):'';
 @endphp
 <title>@yield('title','لوحة العمليات') | عصب سوفت{{ $pwaName?' — '.$pwaName:' ASAB SOFT' }}</title>
 <link rel="icon" href="{{ asset('assets/images/brand.svg') }}" type="image/svg+xml">
 {{-- V10-F01: PWA — installable internal app. The service worker caches static assets only; never tenant pages or financial data. --}}
 <link rel="manifest" href="{{ $pwaCompany?route('pwa.manifest'):asset('manifest.webmanifest') }}">
 <meta name="mobile-web-app-capable" content="yes">
 <meta name="apple-mobile-web-app-capable" content="yes">
 <meta name="apple-mobile-web-app-title" content="{{ $pwaName?:'عصب سوفت' }}">
 <link rel="apple-touch-icon" href="{{ asset('assets/images/icon-192.png') }}">
 <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}?v=6">
 <link rel="stylesheet" href="{{ asset('assets/css/asab-v6.css') }}?v=6">
 <link rel="stylesheet" href="{{ asset('assets/css/asab-v7.css') }}?v=7.1">
 <link rel="stylesheet" href="{{ asset('assets/css/asab-v10.css') }}?v=10.0">
 {{-- V11 Phase 1: searchable dropdowns, role-based home, quick receipt. --}}
 <link rel="stylesheet" href="{{ asset('assets/css/asab-v11.css') }}?v=11.2">
 {{-- V11 UI: loaded last to resolve legacy app/V6/V7/V10 color collisions. --}}
 <link rel="stylesheet" href="{{ asset('assets/css/asab-v11-ui.css') }}?v=11.3">
 <link rel="stylesheet" href="{{ asset('assets/css/asab-v12.css') }}?v=12.0">
</head>
<body>
 <div class="shell" id="appShell">
  <div class="backdrop" id="navBackdrop"></div>
  <aside class="sidebar" id="sidebar">
   <a href="{{ \App\Support\Workspace::ownerHome()?route('platform.index'):route('dashboard') }}" class="brand" aria-label="عصب سوفت · الصفحة الرئيسية">
    <span class="brand-mark"><img src="{{ asset('assets/images/brand.svg') }}" alt=""></span>
    <span><strong>عصب سوفت</strong><small>ASAB SOFT · OPERATIONS</small></span>
   </a>
   <div class="side-workspace">
    <div class="workspace-avatar">{{ \App\Support\Workspace::ownerHome()?'A':mb_substr(\App\Support\Workspace::company()?->name??'ع',0,1) }}</div>
    <span><small>مساحة العمل</small><b>{{ \App\Support\Workspace::ownerHome()?'مالك المنصة':\App\Support\Workspace::company()?->name }}</b></span>
   </div>
   @php
    $workspaceRole=\App\Support\Workspace::role();
    $ownerHome=\App\Support\Workspace::ownerHome();
    $modules=\App\Support\ModuleRegistry::modulesForRole($workspaceRole);
    $financeVisible=in_array($workspaceRole,['company_admin','manager','accountant'],true);
    $wsCompany=$ownerHome?null:\App\Support\Workspace::company();
    $constructionOn=!$wsCompany||\App\Support\ModuleRegistry::enabled('projects');
    $crmOn=!$wsCompany||\App\Support\ModuleRegistry::enabled('leads');
    // V11-F5: less-used sections fold away (they open automatically when they hold the current page).
    $collapsible=['المقاولات والتشغيل التجاري','النمو والمعرفة','السجلات والمراجعة','إعدادات الإدارة'];
    $sections=$ownerHome ? ['إدارة المنصة'=>[
        ['platform.index','الشركات والعملاء','people','platform.*'],
    ]] : [
        'نظرة عامة'=>[['dashboard','لوحة المؤشرات','dashboard'],['analytics.index','الإحصائيات والتحليل الذكي','chart','analytics.*'],['notifications.index','مركز الإشعارات','bell','notifications.*'],['assistant.index','المساعد المحلي','spark','assistant.*']],
        'العقارات والتأجير'=>[
            ['explorer.index','الواجهة التفاعلية','layers','explorer.*'],
            ['listings.index','إعلانات العقارات والموقع','globe','listings.*'],
            ['inquiries.index','استفسارات الزوار','mail','inquiries.*'],
            ['module:properties',null,'building'],['module:units',null,'door'],['module:contacts',null,'people'],
            ['leases.index','عقود الإيجار','document','leases.*'],
            ['meters.index','عدادات الكهرباء والماء','chart','meters.*'],
            ['reservations.index','الحجوزات والإقامات القصيرة','calendar','reservations.*'],
            // V11-F25: managed-property maintenance lives with property management, not construction.
            ...(isset($modules['tickets'])?[['maintenance.index','صيانة العقارات','tools','maintenance.*']]:[]),
        ],
        'المالية والتقارير'=>[
            ...($financeVisible?[['quick-receipt.index','سند قبض سريع','wallet','quick-receipt.*']]:[]),
            ['invoices.index','الفواتير','document','invoices.*'],
            ['billing.index','توليد فواتير الإيجار الشهرية','calendar','billing.*'],
            ['finance.index','الصندوق والبنوك (الحركات والمصروفات)','wallet','finance.*'],
            ['reports.index','التقارير المالية والتشغيلية','chart','reports.*'],
        ],
        // V11-F30/F37: optional modules disappear from the menu when switched off (history stays readable from Settings).
        ...($constructionOn?['المقاولات والتشغيل التجاري'=>[
            ['module:projects',null,'briefcase'],['module:tasks',null,'check'],['module:expenses',null,'wallet'],
            ['module:contractors',null,'people'],
        ]]:[]),
        'النمو والمعرفة'=>[...($crmOn?[['module:leads',null,'target']]:[]),['module:knowledge',null,'book']],
        'السجلات والمراجعة'=>[
            ['asab.history.rentals','سجل الإيجارات التاريخي','history'],
            ...($financeVisible?[
                ['asab.history.finance','مراجعة التحصيلات المستوردة','wallet','asab.history.finance|asab.receipts.*'],
                ['imports.index','استيراد البيانات','upload','imports.*'],
            ]:[]),
            // V10-F06 / V10-F04 — audit trail & recycle bin (management only).
            ...(in_array($workspaceRole,['company_admin','manager'],true)?[
                ['activity-log.index','سجل النشاطات','shield','activity-log.*'],
                ['trash.index','سلة المحذوفات','trash','trash.*'],
            ]:[]),
        ],
        ...((in_array($workspaceRole,['company_admin','manager'],true))?['إعدادات الإدارة'=>[
            ['settings.index','الإعدادات والتعريفات','settings','settings.*'],
            ['support-access.index','الدعم الفني والوصول','shield','support-access.*'],
            ['staff.index','الموظفون والصلاحيات','people','staff.*'],
        ]]:[]),
    ];
   @endphp
   <nav class="side-nav" aria-label="القائمة الرئيسية">
    @foreach($sections as $heading=>$links)
     @php($fold=in_array($heading,$collapsible,true))
     @php($holdsActive=$fold && collect($links)->contains(fn($l)=>str_starts_with($l[0],'module:') ? request()->is('manage/'.substr($l[0],7).'*') : request()->routeIs(...explode('|',$l[3]??$l[0]))))
     @if($fold)<details class="ops-nav-group ops-nav-fold" @if($holdsActive) open @endif><summary class="nav-heading">{{ $heading }}</summary>@else
     <div class="ops-nav-group"><span class="nav-heading">{{ $heading }}</span>@endif
       @foreach($links as $link)
        @php([$name,$label,$icon,$active]=$link+[3=>null])
        @if(str_starts_with($name,'module:'))
         @php($key=substr($name,7))
         @if(isset($modules[$key]))
          <x-ops-nav :url="route('modules.index',$key)" :label="$modules[$key]['title']" :icon="$icon" :active="request()->is('manage/'.$key.'*')" />
         @endif
        @else
         <x-ops-nav :url="route($name)" :label="$label" :icon="$icon" :active="request()->routeIs(...explode('|',$active??$name))" />
        @endif
       @endforeach
     @if($fold)</details>@else</div>@endif
    @endforeach
    <div class="ops-nav-group">
     <x-ops-nav :url="route('public.home')" label="عرض الموقع العام" icon="globe" :external="true" />
     @if(\App\Support\Workspace::acting())
      <form method="POST" action="{{ route('platform.leave') }}" class="workspace-return">@csrf
       <button type="submit" aria-label="العودة إلى لوحة مالك المنصة" title="العودة إلى لوحة مالك المنصة"><x-ops-icon name="arrow" /> <span class="ops-nav-text">العودة إلى لوحة مالك المنصة</span></button>
      </form>
     @endif
     <x-ops-nav :url="route('profile.edit')" label="ملفي وأمان الحساب" icon="settings" :active="request()->routeIs('profile.*')" />
    </div>
   </nav>
   <div class="sidebar-footer"><span class="live-dot"></span> منصة داخلية قابلة للتوسّع <small>v12.0 · Laravel 12</small></div>
  </aside>
  <div class="main-column">
   <header class="topbar">
    <div class="topbar-title"><button class="menu-btn" id="menuBtn" type="button" aria-label="فتح القائمة" aria-controls="sidebar" aria-expanded="true" title="طي أو فتح القائمة"><x-ops-icon name="menu" /></button>
    <span class="topbar-breadcrumb">عصب سوفت <em>/</em> @yield('title','لوحة العمليات')</span></div>
    <div class="topbar-actions">
     @if($pwaCompany)
      @php($v12Unread=\Illuminate\Support\Facades\Schema::hasTable('operational_alerts')?\App\Http\Controllers\NotificationCenterController::unreadCount($pwaCompany->id,auth()->user()):0)
      <a class="ops-tool v12-bell" href="{{ route('notifications.index') }}" aria-label="مركز الإشعارات، {{ $v12Unread }} غير مقروء" title="مركز الإشعارات"><x-ops-icon name="bell" />@if($v12Unread)<span>{{ min($v12Unread,99) }}</span>@endif</a>
     @endif
     {{-- V10-F01 + V12: shown only when the browser allows installation; hidden once installed. --}}
     <button class="pwa-install-btn" id="pwaInstallBtn" type="button" hidden><x-ops-icon name="install" /> تنزيل تطبيق عصب سوفت{{ $pwaName?' — '.$pwaName:'' }}</button>
     <button class="ops-tool theme-toggle" id="themeToggle" type="button" aria-label="تبديل المظهر" aria-pressed="false" title="تبديل المظهر">
      <x-ops-icon name="moon" class="ops-icon-dark" /><x-ops-icon name="sun" class="ops-icon-light" />
     </button>
     @if(\App\Support\Workspace::acting())<span class="owner-acting-badge">دعم فني بموافقة العميل · {{ \App\Support\Workspace::grant()->scope==='full' ? 'قراءة وتعديل' : 'قراءة فقط' }}</span>@endif
     @if(!\App\Support\Workspace::ownerHome())<span class="country-pill">{{ \App\Support\Workspace::company()?->country_code==='BH'?'🇧🇭 البحرين':'🇸🇦 السعودية' }} <b>{{ \App\Support\Workspace::company()?->currency }}</b></span>@endif
     <span class="profile-chip"><span>{{ mb_substr(auth()->user()->name,0,1) }}</span>{{ auth()->user()->name }}</span>
     <form action="{{ route('logout') }}" method="POST">@csrf<button class="logout-btn" aria-label="تسجيل الخروج" title="تسجيل الخروج"><x-ops-icon name="logout" /></button></form>
    </div>
   </header>
   <main class="content" id="content">
    {{-- V11 Phase 3: support-session and subscription banners (F64, F80). --}}
    @php($v11Grant=\App\Support\Workspace::grant())
    @if($v11Grant)
     <div class="v11-banner is-support" role="status"><span>🛟 جلسة دعم فني لدى {{ \App\Support\Workspace::company()?->name }} — {{ \App\Models\SupportAccessGrant::scopeLabels()[$v11Grant->scope] }} — تنتهي {{ $v11Grant->expires_at->format('H:i') }}. كل الطلبات مسجلة ويراها العميل.</span></div>
    @elseif(!\App\Support\Workspace::ownerHome() && in_array(\App\Support\Workspace::role(),['company_admin','manager'],true) && ($v11Co=\App\Support\Workspace::company()))
     @php($v11Pending=\App\Models\SupportAccessGrant::where('company_id',$v11Co->id)->where('status','pending')->count())
     @php($v11Active=\App\Models\SupportAccessGrant::where('company_id',$v11Co->id)->where('status','approved')->where('expires_at','>',now())->first())
     @if($v11Pending)<div class="v11-banner is-support" role="status"><span>🛟 يوجد {{ $v11Pending }} طلب دعم فني من عصب سوفت بانتظار قراركم.</span><a href="{{ route('support-access.index') }}">مراجعة الطلب</a></div>@endif
     @if($v11Active)<div class="v11-banner is-support" role="status"><span>🛟 سمحتم بجلسة دعم فني ({{ \App\Models\SupportAccessGrant::scopeLabels()[$v11Active->scope] }}) حتى {{ $v11Active->expires_at->format('H:i') }}.</span><a href="{{ route('support-access.index') }}">السجل / سحب الموافقة</a></div>@endif
     @php($v11Sub=\App\Support\Subscriptions::state($v11Co))
     @if(in_array($v11Sub['state'],['expiring','grace','expired','suspended','cancelled'],true))
      <div class="v11-banner {{ in_array($v11Sub['state'],['expired','suspended','cancelled'])?'is-danger':'' }}" role="status"><span>
       @switch($v11Sub['state'])
        @case('expiring') ينتهي اشتراك الشركة خلال {{ $v11Sub['days_left'] }} يوماً ({{ $v11Sub['sub']->ends_on->format('Y-m-d') }}). @break
        @case('grace') انتهى الاشتراك؛ فترة السماح حتى {{ $v11Sub['grace_until'] }}. @break
        @case('suspended') الاشتراك معلّق إدارياً. @break
        @default الاشتراك منتهٍ.
       @endswitch
       {{ \App\Support\Subscriptions::readOnly($v11Co) ? 'البيانات متاحة للقراءة والتصدير فقط حتى التجديد.' : 'بياناتكم محفوظة. تواصل مع عصب سوفت للتجديد.' }}</span></div>
     @endif
    @endif
    @if(session('success'))<div class="flash success" role="status">✓ {{ session('success') }}</div>@endif
    @if($errors->any())<div class="flash danger" role="alert"><b>يرجى مراجعة المدخلات:</b><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @yield('content')
    <footer class="page-footer"><span>© {{ now()->year }} عصب سوفت | ASAB SOFT</span><span>حلول لإدارة العقارات والمقاولات · السعودية والبحرين</span></footer>
   </main>
  </div>
 </div>
<script src="{{ asset('assets/js/app.js') }}?v=7" defer></script>
 <script src="{{ asset('assets/js/asab-v6.js') }}?v=6" defer></script>
 {{-- V10: PWA registration, professional confirm modals, review-before-save, double-submit prevention. --}}
 <script src="{{ asset('assets/js/asab-v10.js') }}?v=10.0" defer></script>
 <script src="{{ asset('assets/js/asab-select.js') }}?v=11.2" defer></script>
 @stack('scripts')
</body>
</html>
