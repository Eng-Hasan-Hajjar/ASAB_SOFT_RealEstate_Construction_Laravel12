@extends('layouts.app')

@section('title', 'لوحة المؤشرات')

@section('content')
@php
  $role = $home['role'];
  $money = fn($v) => \App\Support\Workspace::company()->money($v);
  $finance = in_array($role, ['company_admin','manager','accountant'], true);
  $qr = ['url'=>route('quick-receipt.index'),'icon'=>'wallet','title'=>'سند قبض سريع','text'=>'ابحث عن المستأجر وسجّل الدفعة في خطوة واحدة','primary'=>true];
  $constructionOn = \App\Support\Workspace::company()->moduleEnabled('construction');
  $canTickets = array_key_exists('tickets', \App\Support\ModuleRegistry::modulesForRole($role));
  $tk = ['url'=>route('maintenance.index'),'icon'=>'tools','title'=>'الصيانة غير المنفذة','text'=>$home['urgent_tickets'] ? $home['urgent_tickets'].' طلب عاجل أو عالي الأولوية' : 'طلبات مفتوحة أو قيد التنفيذ','count'=>$metrics['tickets'] ?? 0,'alert'=>$home['urgent_tickets']>0];
  $inv = ['url'=>route('invoices.index'),'icon'=>'document','title'=>'المستحقات الإيجارية','text'=>$home['overdue_invoices'] ? $home['overdue_invoices'].' استحقاق متأخر · '.$money($metrics['unpaid'] ?? 0) : 'المتبقي '.$money($metrics['unpaid'] ?? 0),'count'=>$home['open_invoices'],'alert'=>$home['overdue_invoices']>0];
  $todayA = ['url'=>route('quick-receipt.index').'#qrTodayTitle','icon'=>'chart','title'=>'تحصيلات اليوم','text'=>$home['today_count'].' عملية · '.$money($home['today_collections'])];
  $exp = ['url'=>route('leases.index',['alert'=>$home['expired_open'] ? 'expired_open' : 'expiring']),'icon'=>'calendar','title'=>'عقود تنتهي قريباً','text'=>$home['expired_open'] ? $home['expired_open'].' عقد منتهٍ لم يُغلق · خلال '.$home['alert_days'].' يوماً' : 'خلال '.$home['alert_days'].' يوماً','count'=>$home['expiring'],'alert'=>$home['expired_open']>0];
  $explorer = ['url'=>route('explorer.index'),'icon'=>'layers','title'=>'الواجهة التفاعلية','text'=>'العقارات والوحدات وحالة الإشغال'];
  $leaseNew = ['url'=>route('leases.create'),'icon'=>'document','title'=>'عقد إيجار جديد','text'=>'إنشاء عقد وربطه بالوحدة'];
  $finA = ['url'=>route('finance.index'),'icon'=>'wallet','title'=>'الصندوق والبنوك','text'=>'الأرصدة والحركات والمصروفات'];
  $resv = ['url'=>route('reservations.index'),'icon'=>'calendar','title'=>'الحجوزات','text'=>'متابعة الإشغال اليومي'];
  $inq = ['url'=>route('inquiries.index'),'icon'=>'mail','title'=>'استفسارات الزوار','text'=>'الرد على طلبات الموقع'];
  $rep = ['url'=>route('reports.index'),'icon'=>'chart','title'=>'التقارير','text'=>'التقارير المالية والتشغيلية'];
  $actions = match ($role) {
    'company_admin','manager' => [$qr, $tk, $inv, $exp, $todayA, $explorer],
    'accountant' => [$qr, $inv, $todayA, $finA, $exp],
    'agent' => [$tk, $explorer, $leaseNew, $resv, $inq],
    default => [$explorer, $tk, $rep],
  };
@endphp
<section class="v11-home" aria-labelledby="v11HomeTitle">
  <div class="v11-home-head">
    <div>
      <span class="eyebrow">ASAB SOFT · {{ \App\Support\Workspace::company()->name }}</span>
      <h1 id="v11HomeTitle">صباح الإنجاز، {{ explode(' ', auth()->user()->name)[0] }} <span class="heading-star">✦</span></h1>
      <p>أهم أعمالك اليوم {{ now()->format('Y/m/d') }} — بقية الوظائف في القائمة الجانبية.</p>
    </div>
    <a class="btn btn-dark" href="{{ route('assistant.index') }}">✧ اسأل المساعد المحلي</a>
  </div>
  <nav class="v11-actions" aria-label="الإجراءات السريعة">
    @foreach($actions as $a)
      <a class="v11-action {{ !empty($a['primary']) ? 'is-primary' : '' }} {{ !empty($a['alert']) ? 'is-alert' : '' }}" href="{{ $a['url'] }}">
        <span class="v11-action-top"><span class="v11-ico"><x-ops-icon :name="$a['icon']" /></span>@isset($a['count'])<span class="v11-count">{{ number_format($a['count']) }}</span>@endisset</span>
        <b>{{ $a['title'] }}</b><small>{{ $a['text'] }}</small>
      </a>
    @endforeach
  </nav>
  <div class="v11-focus-lists">
    @if($canTickets)
    <section class="panel" aria-labelledby="v11Tickets">
      <div class="panel-head"><h3 id="v11Tickets">طلبات صيانة بانتظار التنفيذ</h3><a class="tiny-label" href="{{ route('maintenance.index') }}">لوحة الصيانة</a></div>
      <ul class="v11-mini-list">
        @forelse($tickets as $ticket)
          <li><span><b><a href="{{ route('maintenance.show',$ticket->id) }}">{{ $ticket->title }}</a></b><small>{{ \App\Models\MaintenanceTicket::statusLabels()[$ticket->status] ?? $ticket->status }} · {{ ['low'=>'منخفضة','medium'=>'متوسطة','high'=>'عالية','urgent'=>'عاجلة'][$ticket->priority] ?? $ticket->priority }}</small></span><small>{{ $ticket->due_on ?: '—' }}</small></li>
        @empty
          <li class="empty-small">لا توجد طلبات صيانة مفتوحة.</li>
        @endforelse
      </ul>
    </section>
    @endif
    <section class="panel" aria-labelledby="v11Leases">
      <div class="panel-head"><h3 id="v11Leases">عقود تنتهي خلال {{ $home['alert_days'] }} يوماً</h3><a class="tiny-label" href="{{ route('leases.index') }}">الكل</a></div>
      <ul class="v11-mini-list">
        @forelse($leases as $lease)
          <li><span><b>{{ $lease->contact?->name }}</b><small>{{ $lease->contract_number }} · {{ $lease->unit?->code }}</small></span><small>{{ $lease->ends_on }}</small></li>
        @empty
          <li class="empty-small">لا توجد عقود قريبة الانتهاء.</li>
        @endforelse
      </ul>
    </section>
  </div>
</section>

<details class="v11-more">
<summary>اختصارات إضافية ولوحة المؤشرات التفصيلية</summary>
<div class="dashboard-quick-links" style="margin-bottom:16px">
  <a class="quick-feature" href="{{ route('asab.history.rentals') }}">▤ <span><b>سجل الإيجارات التاريخي</b><small>تاريخ الوحدات والعقود والمبالغ</small></span> ←</a>
  @if(in_array(\App\Support\Workspace::role(), ['company_admin','manager','accountant'], true))
  <a class="quick-feature" href="{{ route('asab.history.finance') }}">◉ <span><b>مراجعة التحصيلات السابقة</b><small>نقدي وبنكي — حركات سابقة للمراجعة</small></span> ←</a>
  @endif
</div>

    <div class="dashboard-quick-links">
        <a class="quick-feature" href="{{ route('modules.create', 'properties') }}">
            ⌂ <span><b>إضافة عقار</b><small>إنشاء سجل عقاري جديد</small></span> ←
        </a>
        <a class="quick-feature" href="{{ route('modules.create', 'units') }}">
            ▤ <span><b>إضافة وحدة</b><small>تحديد تفاصيل وسعر الوحدة</small></span> ←
        </a>
        <a class="quick-feature" href="{{ route('listings.index') }}">
            ◈ <span><b>إعلانات الموقع</b><small>نشر العقارات للزوار</small></span> ←
        </a>
        <a class="quick-feature" href="{{ route('public.home') }}" target="_blank" rel="noopener noreferrer">
            ↗ <span><b>الموقع العام</b><small>المعاينة المباشرة للزوار</small></span>
        </a>
    </div>

    <div class="dashboard-quick-links v3-quick-links">
        <a class="quick-feature" href="{{ route('finance.index') }}">
            ◉ <span><b>الصندوق والبنوك</b><small>تحصيل ومصاريف وتحويلات</small></span> ←
        </a>
        <a class="quick-feature" href="{{ route('reports.index') }}">
            ▥ <span><b>التقارير الشهرية</b><small>حسب العقار والتاريخ</small></span> ←
        </a>
        <a class="quick-feature" href="{{ route('reservations.index') }}">
            ◷ <span><b>الحجوزات</b><small>متابعة إشغال الوحدات</small></span> ←
        </a>
        @if(in_array(\App\Support\Workspace::role(),['company_admin','manager','accountant'],true))
        <a class="quick-feature" href="{{ route('imports.index') }}">
            ⇧ <span><b>استيراد البيانات</b><small>منطقة مراجعة آمنة</small></span> ←
        </a>
        @endif
    </div>

    <div class="banner">
        <div class="banner-copy">
            <span class="badge-light">ASAB INTELLIGENCE</span>
            <h2>وضوح أكثر. قرارات أسرع.<br><span>منصة واحدة لكل أعمالك.</span></h2>
            <p>تابع عقاراتك ووحداتك ومستأجريك وسنداتك وصيانتك من لوحة تحكم مترابطة.</p>
            <div class="banner-actions">
                <a href="{{ route('modules.index', 'properties') }}" class="btn btn-mint">استعراض العقارات ←</a>
                @if($constructionOn)<a href="{{ route('modules.index', 'projects') }}" class="btn btn-glass">المشاريع والأعمال</a>@endif
            </div>
        </div>
        <div class="banner-graphic" aria-hidden="true">
            <div class="graphic-circle g1"></div>
            <div class="graphic-circle g2"></div>
            <div class="graphic-circle g3"></div>
            <div class="graphic-center">✧</div>
            <span class="graphic-node gn1">▦</span>
            <span class="graphic-node gn2">◈</span>
            <span class="graphic-node gn3">▣</span>
        </div>
    </div>

    @php
        $statCards = [
            ['key' => 'properties', 'label' => 'إجمالي العقارات', 'icon' => '⌂', 'tone' => 'blue'],
            ['key' => 'units', 'label' => 'إجمالي الوحدات', 'icon' => '▦', 'tone' => 'cyan'],
            ['key' => 'available', 'label' => 'وحدات متاحة', 'icon' => '◈', 'tone' => 'green'],
            ['key' => 'leases', 'label' => 'العقود النشطة', 'icon' => '▣', 'tone' => 'violet'],
            ['key' => 'tickets', 'label' => 'طلبات الصيانة المفتوحة', 'icon' => '⚒', 'tone' => 'orange'],
            ...($constructionOn ? [['key' => 'projects', 'label' => 'مشاريع قيد التنفيذ', 'icon' => '◫', 'tone' => 'blue']] : []),
            ['key' => 'leads', 'label' => 'فرص تجارية جديدة', 'icon' => '◎', 'tone' => 'cyan'],
        ];
        $maxCollection = max(1, (float) collect($months)->max('amount'));
    @endphp

    <div class="stats-grid">
        @foreach ($statCards as $card)
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-icon {{ $card['tone'] }}">{{ $card['icon'] }}</span>
                    <span class="stat-arrow">↗</span>
                </div>
                <strong>{{ number_format($metrics[$card['key']] ?? 0) }}</strong>
                <span>{{ $card['label'] }}</span>
            </div>
        @endforeach

        <div class="stat-card money-card">
            <span class="stat-icon green">＄</span>
            <strong>{{ \App\Support\Workspace::company()->money($metrics['payments'] ?? 0) }}</strong>
            <span>التحصيل خلال هذا الشهر</span>
        </div>
    </div>

    <div class="content-grid">
        <section class="panel">
            <div class="panel-head">
                <div><span class="eyebrow">CASH FLOW</span><h3>مؤشر التحصيل خلال 6 أشهر</h3></div>
                <span class="tiny-label">{{ \App\Support\Workspace::company()->currency }}</span>
            </div>
            <div class="bars" role="img" aria-label="رسم توضيحي للتحصيل الشهري">
                @foreach ($months as $month)
                    <div class="bar-column">
                        <span class="bar-value">{{ number_format($month['amount'], 0) }}</span>
                        <div class="bar-track">
                            <div class="bar-fill" style="height: {{ max(4, ($month['amount'] / $maxCollection) * 100) }}%"></div>
                        </div>
                        <small>{{ $month['month'] }}</small>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="panel">
            <div class="panel-head">
                <div><span class="eyebrow">PRIORITIES</span><h3>تنبيهات تستحق المتابعة</h3></div>
            </div>
            <div class="priority-list">
                <div class="priority-row">
                    <div class="priority-icon red">!</div>
                    <div>
                        <strong>الرصيد المتبقي بالمستحقات</strong>
                        <p>{{ \App\Support\Workspace::company()->money(max(0, $metrics['unpaid'] ?? 0)) }}</p>
                    </div>
                    <a href="{{ route('invoices.index') }}">عرض ←</a>
                </div>
                <div class="priority-row">
                    <div class="priority-icon orange">⌁</div>
                    <div><strong>عقود تنتهي خلال 45 يوماً</strong><p>{{ $leases->count() }} عقد بحاجة للمتابعة</p></div>
                    <a href="{{ route('leases.index') }}">عرض ←</a>
                </div>
                <div class="priority-row">
                    <div class="priority-icon teal">✦</div>
                    <div><strong>المساعد المحلي</strong><p>اسأله عن الصيانة والعقود والمشاريع</p></div>
                    <a href="{{ route('assistant.index') }}">اسأل ←</a>
                </div>
            </div>
        </section>
    </div>

    <div class="content-grid">
        <section class="panel">
            <div class="panel-head">
                <div><span class="eyebrow">RENTALS</span><h3>عقود على وشك الانتهاء</h3></div>
                <a href="{{ route('leases.index') }}" class="text-link">الكل ←</a>
            </div>
            @if ($leases->isEmpty())
                <div class="empty-small">لا توجد عقود قريبة الانتهاء.</div>
            @else
                <div class="simple-list">
                    @foreach ($leases as $lease)
                        <div class="simple-row">
                            <span class="list-avatar">▣</span>
                            <div>
                                <b>{{ $lease->contract_number }}</b>
                                <small>{{ $lease->unit?->code }} · {{ $lease->contact?->name }}</small>
                            </div>
                            <span class="date-chip">{{ $lease->ends_on }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        @if($constructionOn)
        <section class="panel">
            <div class="panel-head">
                <div><span class="eyebrow">PROJECTS</span><h3>تقدم المشاريع والأعمال</h3></div>
                <a href="{{ route('modules.index', 'projects') }}" class="text-link">عرض المشاريع ←</a>
            </div>
            @if ($projects->isEmpty())
                <div class="empty-small">لا توجد مشاريع مضافة بعد.</div>
            @else
                @foreach ($projects as $project)
                    <div class="project-progress">
                        <div><strong>{{ $project->name }}</strong><span>{{ $project->progress }}%</span></div>
                        <div class="progress-track">
                            <div style="width: {{ $project->progress }}%"></div>
                        </div>
                    </div>
                @endforeach
            @endif
        </section>
        @endif
    </div>
</details>
@endsection
