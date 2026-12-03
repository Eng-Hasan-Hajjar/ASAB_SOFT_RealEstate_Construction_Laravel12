@extends('public.layout')

@section('title', ($en = request()->query('lang') === 'en') ? 'ASAB SOFT | Smart Real Estate & Construction Platform' : 'عصب سوفت | منصة إدارة العقارات والمقاولات الذكية')

@push('head')
<link rel="stylesheet" href="{{ asset('assets/css/homepage.css') }}?v=2027.3">
@endpush

@push('scripts')
<script type="module" src="{{ asset('assets/js/homepage-city.js') }}?v=2027.3"></script>
<script defer src="{{ asset('assets/js/homepage.js') }}?v=2027.3"></script>
@endpush

@php
$en = request()->query('lang') === 'en';
$t = function (array $pair) use ($en) {
    return $en ? $pair[1] : $pair[0];
};
$typeLabels = [
    'apartment' => $t(['الشقق', 'Apartments']),
    'villa' => $t(['الفلل', 'Villas']),
    'office' => $t(['المكاتب', 'Offices']),
    'shop' => $t(['المحلات', 'Retail']),
    'warehouse' => $t(['المستودعات', 'Warehouses']),
    'other' => $t(['أخرى', 'Other']),
];
$workflow = [
    [$t(['العقار', 'Property']), $t(['الأصل الأساسي وبيانات النشر.', 'The core asset and publishing data.'])],
    [$t(['الوحدة', 'Unit']), $t(['المساحة والسعر والتوافر.', 'Area, price and availability.'])],
    [$t(['المستأجر', 'Tenant']), $t(['جهة الاتصال المرتبطة بالعقد.', 'The contact linked to the lease.'])],
    [$t(['العقد', 'Lease']), $t(['المدة والإيجار والحالة.', 'Term, rent and status.'])],
    [$t(['الفاتورة', 'Invoice']), $t(['استحقاق مالي موثق.', 'A documented financial due.'])],
    [$t(['التحصيل', 'Collection']), $t(['مدفوعات وسندات وقيود.', 'Payments, vouchers and postings.'])],
    [$t(['التقارير', 'Reports']), $t(['مؤشرات إدارية ومالية.', 'Administrative and financial indicators.'])],
];
$aiQuestions = [
    $t(['ما العقارات المتاحة للإيجار؟', 'Which properties are available for rent?']),
    $t(['ما الوحدات المتوفرة في الخبر؟', 'Which units are available in Khobar?']),
    $t(['هل توجد شقق من غرفتين وصالة؟', 'Are there two-bedroom apartments with a living room?']),
    $t(['كيف أبحث عن وحدة عقارية؟', 'How do I search for a property unit?']),
];
$benefits = [
    $t(['مركزية المعلومات', 'Centralized information']),
    $t(['تنظيم الأصول العقارية', 'Organized property assets']),
    $t(['متابعة العقود والاستحقاقات', 'Contract and dues follow-up']),
    $t(['تحسين إدارة التحصيل', 'Better collection management']),
    $t(['تقليل المهام اليدوية المتكررة', 'Less repetitive manual work']),
    $t(['وضوح الصلاحيات والمسؤوليات', 'Clear permissions and ownership']),
    $t(['قابلية التوسع', 'Scalability']),
    $t(['حلول ذكاء اصطناعي', 'AI solutions']),
];
$faqs = [
    [$t(['هل تعرض الصفحة بيانات داخلية؟', 'Does this page expose internal data?']), $t(['لا. تعرض الصفحة العامة العقارات المنشورة والوحدات المتاحة فقط، ولا تعرض بيانات الشركات أو المستأجرين أو العقود أو الإيرادات.', 'No. The public page only shows published properties and available units; it never exposes company, tenant, lease or revenue data.'])],
    [$t(['هل البحث يستخدم فلاتر حقيقية؟', 'Does the search use real filters?']), $t(['نعم. يرسل النموذج إلى صفحة العقارات العامة باستخدام عوامل التصفية المدعومة فقط في النظام الحالي.', 'Yes. The form submits to the public catalogue using only the filters supported by the current system.'])],
    [$t(['هل المساعد الذكي هنا متصل ببيانات العملاء؟', 'Is the assistant here connected to customer data?']), $t(['لا. قسم المساعد في الصفحة الرئيسية عرض توضيحي آمن داخل المتصفح، بينما المساعد الفعلي يبقى داخل المنصة وبصلاحيات المستخدمين.', 'No. The homepage assistant is a safe in-browser demo; the real assistant stays inside the platform under user permissions.'])],
    [$t(['هل يمكن استخدام المنصة بالعربية والإنجليزية؟', 'Can the platform be used in Arabic and English?']), $t(['الواجهة العامة لهذه الصفحة تدعم العربية افتراضياً مع نسخة إنجليزية محدودة عبر lang=en، وتبقى الواجهات الإدارية كما هي.', 'This public homepage supports Arabic by default with a limited English mode via lang=en; admin interfaces remain unchanged.'])],
];
@endphp

@section('content')
<div class="home2027" data-lang="{{ $en ? 'en' : 'ar' }}">
<section class="hp-hero" id="hero">
  <div class="pub-container hp-hero-layout">
    <div class="hp-hero-main">
      <div class="hp-hero-copy">
        <p class="hp-kicker"><span></span>{{ $t(['منصة عقارية ومقاولات ذكية', 'Smart real-estate and construction platform']) }}</p>
        <h1>{{ $t(['مستقبل إدارة العقارات يبدأ من هنا', 'The future of real-estate operations starts here']) }}</h1>
        <p class="hp-lead">{{ $t(['منصة عربية أولاً تجمع العقارات والوحدات والعقود والفواتير والمقاولات والتقارير في نظام واحد آمن متعدد الشركات.', 'An Arabic-first platform that unifies properties, units, leases, invoices, construction and reports in one secure multi-company system.']) }}</p>
        <div class="hp-actions">
          <a class="hp-btn primary" href="{{ route('public.catalogue') }}">{{ $t(['اكتشف العقارات', 'Explore properties']) }}</a>
          <a class="hp-btn ghost" href="#solutions">{{ $t(['اكتشف حلول الشركات', 'Discover business solutions']) }}</a>
          <a class="hp-btn dark" href="{{ auth()->check() ? (\App\Support\Workspace::ownerHome() ? route('platform.index') : route('dashboard')) : route('login') }}">{{ $t(['دخول لوحة التحكم', 'Open dashboard']) }}</a>
        </div>
      </div>
      <div class="hp-hero-visual" aria-hidden="true">
        <div class="hp-city-shell">
          <canvas id="smart-city"></canvas>
          <div class="hp-city-fallback"><span></span><span></span><span></span><span></span><span></span><span></span></div>
        </div>
        <div class="hp-orbit-card one"><b>{{ $t(['إدارة العقارات', 'Property management']) }}</b><small>{{ $t(['أصول ووحدات وحالات', 'Assets, units and states']) }}</small></div>
        <div class="hp-orbit-card two"><b>{{ $t(['العقود والإيجارات', 'Leases & contracts']) }}</b><small>{{ $t(['استحقاقات وتحصيل', 'Due dates and collection']) }}</small></div>
        <div class="hp-orbit-card three"><b>{{ $t(['التقارير الذكية', 'Smart reports']) }}</b><small>{{ $t(['قراءة تشغيلية أوضح', 'Clearer operational view']) }}</small></div>
      </div>
    </div>

    <form class="hp-search" id="search" method="GET" action="{{ route('public.catalogue') }}" aria-label="{{ $t(['البحث العقاري', 'Property search']) }}">
      <div class="hp-search-tabs" role="group" aria-label="{{ $t(['نوع العرض', 'Listing intent']) }}">
        <button type="button" class="active" data-intent="" aria-pressed="true">{{ $t(['الكل', 'All']) }}</button>
        <button type="button" data-intent="rent" aria-pressed="false">{{ $t(['للإيجار', 'For rent']) }}</button>
        <button type="button" data-intent="sale" aria-pressed="false">{{ $t(['للبيع', 'For sale']) }}</button>
      </div>
      <input type="hidden" name="intent" id="hp-intent" value="">
      <label>
        <span>{{ $t(['ابحث', 'Search']) }}</span>
        <input name="q" placeholder="{{ $t(['المدينة، الحي أو اسم العقار', 'City, district or property name']) }}" autocomplete="off">
      </label>
      <label>
        <span>{{ $t(['الدولة', 'Country']) }}</span>
        <select name="country">
          <option value="">{{ $t(['كل الدول', 'All countries']) }}</option>
          <option value="SA">{{ $t(['السعودية', 'Saudi Arabia']) }}</option>
          <option value="BH">{{ $t(['البحرين', 'Bahrain']) }}</option>
        </select>
      </label>
      <label>
        <span>{{ $t(['نوع الوحدة', 'Unit type']) }}</span>
        <select name="type">
          <option value="">{{ $t(['كل الأنواع', 'All types']) }}</option>
          @foreach(['apartment' => 'شقة', 'villa' => 'فيلا', 'office' => 'مكتب', 'shop' => 'محل', 'warehouse' => 'مستودع', 'other' => 'أخرى'] as $key => $label)
            <option value="{{ $key }}">{{ $en ? ucfirst($key) : $label }}</option>
          @endforeach
        </select>
      </label>
      <button class="hp-search-submit" type="submit">{{ $t(['ابحث الآن', 'Search now']) }}</button>
      <details class="hp-advanced">
        <summary>{{ $t(['فلاتر متقدمة', 'Advanced filters']) }}</summary>
        <div>
          <label><span>{{ $t(['المدينة', 'City']) }}</span><input name="city" placeholder="{{ $t(['مثل الدمام أو المنامة', 'e.g. Dammam or Manama']) }}"></label>
          <label><span>{{ $t(['غرف على الأقل', 'Min rooms']) }}</span><input type="number" min="0" max="20" name="rooms"></label>
          <label><span>{{ $t(['السعر من', 'Price from']) }}</span><input type="number" min="0" name="min"></label>
          <label><span>{{ $t(['إلى', 'To']) }}</span><input type="number" min="0" name="max"></label>
        </div>
      </details>
    </form>

    <div class="hp-live" aria-label="{{ $t(['إحصائيات المنصة العامة', 'Public platform statistics']) }}">
      <div><strong data-count="{{ $metrics['listings'] }}">{{ $metrics['listings'] }}</strong><span>{{ $t(['عقار منشور', 'Published properties']) }}</span></div>
      <div><strong data-count="{{ $metrics['units'] }}">{{ $metrics['units'] }}</strong><span>{{ $t(['وحدة متاحة', 'Available units']) }}</span></div>
      <div><strong data-count="{{ $metrics['cities'] }}">{{ $metrics['cities'] }}</strong><span>{{ $t(['مدينة', 'Cities']) }}</span></div>
      <div><strong data-count="{{ $metrics['countries'] }}">{{ $metrics['countries'] }}</strong><span>{{ $t(['دولة', 'Countries']) }}</span></div>
    </div>
  </div>
</section>

<section class="hp-section hp-cats" id="categories"><div class="pub-container">
  <div class="hp-head" data-reveal>
    <div><span>{{ $t(['تصفح حسب التصنيف', 'Browse by category']) }}</span><h2>{{ $t(['اكتشف العقار الذي يناسب تطلعاتك', 'Find the asset that matches your ambition']) }}</h2></div>
    <a href="{{ route('public.catalogue') }}">{{ $t(['كل العقارات', 'All properties']) }}</a>
  </div>
  <div class="hp-cat-grid">
    @forelse($typeLabels as $type => $label)
      @if(($unitTypes[$type] ?? 0) > 0)
        <a class="hp-cat" href="{{ route('public.catalogue', ['type' => $type]) }}"><i data-icon="{{ $type }}"></i><b>{{ $label }}</b><span>{{ $unitTypes[$type] }} {{ $t(['وحدة متاحة', 'available units']) }}</span></a>
      @endif
    @empty
      <div class="hp-empty"><h3>{{ $t(['لا توجد تصنيفات منشورة بعد', 'No published categories yet']) }}</h3><p>{{ $t(['ستظهر التصنيفات تلقائياً عندما تنشر الشركات وحدات متاحة.', 'Categories appear automatically once companies publish available units.']) }}</p></div>
    @endforelse
    @if(collect($typeLabels)->keys()->every(fn($type) => ($unitTypes[$type] ?? 0) === 0))
      <div class="hp-empty wide"><h3>{{ $t(['لا توجد وحدات متاحة حالياً', 'No available units right now']) }}</h3><p>{{ $t(['هذه الحالة تعكس البيانات العامة الحالية فقط ولا تضيف أي عقارات تجريبية.', 'This state reflects current public data only and adds no demo properties.']) }}</p></div>
    @endif
  </div>
</div></section>

<section class="hp-section hp-listings" id="listings"><div class="pub-container">
  <div class="hp-head" data-reveal>
    <div><span>{{ $t(['أحدث العقارات', 'Latest listings']) }}</span><h2>{{ $t(['عقارات منشورة من السوق الحقيقي', 'Published properties from the live marketplace']) }}</h2></div>
    <a href="{{ route('public.catalogue') }}">{{ $t(['عرض الكل', 'View all']) }}</a>
  </div>
  <div class="hp-cards">
    @forelse($latest as $property)
      @include('public.partials.card', ['property' => $property])
    @empty
      <div class="hp-empty wide">
        <h3>{{ $t(['السوق جاهز للانطلاق', 'The marketplace is ready']) }}</h3>
        <p>{{ $t(['لا توجد وحدات متاحة للعرض العام حالياً. يمكن للشركات نشر الوحدات من لوحة الإعلانات.', 'No public units are available right now. Companies can publish units from the listings dashboard.']) }}</p>
        <a class="hp-btn dark" href="{{ route('login') }}">{{ $t(['دخول الإدارة', 'Management sign in']) }}</a>
      </div>
    @endforelse
  </div>
</div></section>

<section class="hp-section hp-cities" id="cities"><div class="pub-container">
  <div class="hp-head" data-reveal>
    <div><span>{{ $t(['المدن والأسواق', 'Cities & markets']) }}</span><h2>{{ $t(['انتشار حقيقي يعتمد على البيانات المنشورة', 'Real coverage based on published data']) }}</h2></div>
    <a href="{{ route('public.catalogue') }}">{{ $t(['ابحث في السوق', 'Search the market']) }}</a>
  </div>
  <div class="hp-city-grid">
    @forelse($cities as $city)
      <a class="hp-city" href="{{ route('public.catalogue', ['country' => $city->country_code, 'city' => $city->city]) }}">
        <span>{{ $city->country_code }}</span>
        <b>{{ $city->city }}</b>
        <small>{{ $city->properties_count }} {{ $t(['عقار منشور', 'published properties']) }}</small>
      </a>
    @empty
      <div class="hp-empty wide">
        <h3>{{ $t(['لا توجد مدن منشورة بعد', 'No published cities yet']) }}</h3>
        <p>{{ $t(['عند توفر عقارات منشورة ستظهر المدن هنا تلقائياً دون أرقام وهمية.', 'When published properties exist, their cities will appear here automatically without invented numbers.']) }}</p>
      </div>
    @endforelse
  </div>
</div></section>

<section class="hp-section hp-solutions" id="solutions"><div class="pub-container">
  <div class="hp-head center" data-reveal>
    <div>
      <span>{{ $t(['منظومة متكاملة', 'One connected system']) }}</span>
      <h2>{{ $t(['كل إدارة العقارات في مكان واحد', 'All property operations in one place']) }}</h2>
      <p>{{ $t(['وحدات النظام المعروضة هنا موجودة فعلياً داخل المشروع، وتُعرض كقيمة تسويقية لا كلوحة تحكم.', 'The modules shown here exist in the product today and are presented as business value, not as an admin panel.']) }}</p>
    </div>
  </div>
  <div class="hp-bento">
    <a class="hp-tile large" href="{{ route('public.catalogue') }}"><i>01</i><h3>{{ $t(['إدارة العقارات والأصول', 'Properties & assets']) }}</h3><p>{{ $t(['تنظيم العقارات والوحدات والحالات والتوافر والنشر العام مع عزل كل شركة.', 'Organize properties, units, statuses, availability and public publishing with per-company isolation.']) }}</p></a>
    <a class="hp-tile" href="{{ route('login') }}"><i>02</i><h3>{{ $t(['الإيجارات والعقود', 'Leasing & contracts']) }}</h3><p>{{ $t(['المستأجرون والعقود والتجديدات والاستحقاقات والفواتير والمدفوعات.', 'Tenants, contracts, renewals, dues, invoices and payments.']) }}</p></a>
    <a class="hp-tile" href="{{ route('login') }}"><i>03</i><h3>{{ $t(['الإدارة المالية', 'Finance']) }}</h3><p>{{ $t(['فواتير وتحصيل ومصروفات وتقارير مالية بحسب صلاحيات كل مستخدم.', 'Invoices, collection, expenses and financial reports according to user permissions.']) }}</p></a>
    <a class="hp-tile tall" href="{{ route('login') }}"><i>04</i><h3>{{ $t(['المقاولات والمشاريع', 'Construction & projects']) }}</h3><p>{{ $t(['متابعة المشاريع والمراحل والميزانيات والمصروفات دون تغيير منطق التشغيل الحالي.', 'Track projects, phases, budgets and expenses without changing current operations.']) }}</p></a>
    <a class="hp-tile" href="{{ route('login') }}"><i>05</i><h3>{{ $t(['الكهرباء والمياه', 'Utilities']) }}</h3><p>{{ $t(['عدادات وقراءات واستهلاك وتكاليف مرتبطة بالوحدات والفترات.', 'Meters, readings, consumption and costs linked to units and periods.']) }}</p></a>
    <a class="hp-tile" href="{{ route('login') }}"><i>06</i><h3>{{ $t(['الصيانة', 'Maintenance']) }}</h3><p>{{ $t(['طلبات الصيانة وتكاليفها ومتابعة حالتها ضمن صلاحيات الشركة.', 'Maintenance requests, costs and status follow-up inside company permissions.']) }}</p></a>
    <a class="hp-tile" href="{{ route('login') }}"><i>07</i><h3>{{ $t(['المستخدمون والصلاحيات', 'Users & permissions']) }}</h3><p>{{ $t(['أدوار واضحة وصلاحيات لكل عقار وبيانات كل شركة معزولة.', 'Clear roles, per-property grants and isolated company data.']) }}</p></a>
    <a class="hp-tile" href="#assistant"><i>08</i><h3>{{ $t(['المساعد العقاري الذكي', 'AI real-estate assistant']) }}</h3><p>{{ $t(['إجابات من بيانات النظام المصرح بها فقط، دون إرسال بيانات العملاء إلى خدمة خارجية.', 'Answers only from authorized system data, without sending customer data to external AI.']) }}</p></a>
  </div>
</div></section>

<section class="hp-section hp-workflow" id="workflow"><div class="pub-container">
  <div class="hp-head center" data-reveal><div><span>{{ $t(['دورة العمل', 'Operating loop']) }}</span><h2>{{ $t(['من العقار إلى التقرير في خط واحد', 'From property to report in one line']) }}</h2></div></div>
  <div class="hp-flow" role="group" aria-label="{{ $t(['ترابط العمليات العقارية', 'Real-estate workflow']) }}" data-reveal>
    @foreach($workflow as $index => $node)
      <button class="hp-node" type="button" data-flow="{{ $node[1] }}" aria-pressed="false" aria-controls="flow-desc"><span data-step="{{ $index + 1 }}"></span><b>{{ $node[0] }}</b></button>
    @endforeach
  </div>
  <p class="hp-flow-desc" id="flow-desc" aria-live="polite">{{ $t(['اضغط على أي مرحلة لقراءة دورها داخل المنظومة.', 'Select any stage to read its role inside the system.']) }}</p>
</div></section>

<section class="hp-section hp-ai" id="assistant"><div class="pub-container hp-ai-grid">
  <div>
    <span class="hp-kicker dark latin"><span></span> AI-POWERED REAL ESTATE INTELLIGENCE</span>
    <h2>{{ $t(['تحدث مع عقاراتك بذكاء', 'Talk to your portfolio intelligently']) }}</h2>
    <p>{{ $t(['المساعد الحالي داخل المنصة محلي ومخصص للمستخدمين المصرح لهم. هذا العرض التوضيحي لا يتصل ببيانات العملاء ولا يرسل شيئاً إلى خدمة خارجية.', 'The current in-platform assistant is local and permission-based. This public demo does not touch customer data or send anything to an external service.']) }}</p>
    <div class="hp-ai-examples">
      @foreach($aiQuestions as $q)
        <button type="button" data-ai-question="{{ $q }}">{{ $q }}</button>
      @endforeach
    </div>
  </div>
  <div class="hp-chat" aria-live="polite">
    <div class="hp-chat-head"><b>{{ $t(['عرض توضيحي آمن', 'Safe front-end demo']) }}</b><span>{{ $t(['لا توجد بيانات حقيقية هنا', 'No real customer data here']) }}</span></div>
    <div class="hp-chat-body" id="ai-demo" role="log" aria-live="polite" aria-relevant="additions"><div class="msg in">{{ $t(['أهلًا بك. اسأل عن البحث العقاري العام أو عن قدرات المنظومة.', 'Welcome. Ask about public property search or platform capabilities.']) }}</div></div>
    <form class="hp-chat-form" id="ai-form">
      <label class="hp-sr-only" for="ai-question">{{ $t(['سؤالك للعرض التوضيحي', 'Your demo question']) }}</label>
      <input id="ai-question" name="question" maxlength="240" placeholder="{{ $t(['اكتب سؤالاً توضيحياً…', 'Type a demo question…']) }}" autocomplete="off">
      <button type="submit">{{ $t(['إرسال', 'Send']) }}</button>
    </form>
  </div>
</div></section>

<section class="hp-section hp-whatsapp" id="whatsapp"><div class="pub-container hp-wa-grid">
  <div class="hp-phone" role="img" aria-label="{{ $t(['محاكاة توضيحية لمحادثة عقارية عبر واتساب، وليست محادثة حقيقية', 'Illustrative WhatsApp property conversation, not a live chat']) }}" data-reveal>
    <div class="hp-phone-screen">
      <div class="wa-head">{{ $t(['المساعد العقاري الذكي عبر واتساب', 'Smart real-estate assistant over WhatsApp']) }}</div>
      <div class="wa-body" id="wa-demo">
        <div class="wa-msg client">{{ $t(['هل تتوفر شقة مفروشة في الخبر؟', 'Do you have a furnished apartment in Khobar?']) }}</div>
        <div class="wa-msg bot">{{ $t(['أهلًا بك، هل ترغب في إيجار شهري أم سنوي؟', 'Welcome. Do you prefer monthly or yearly rent?']) }}</div>
        <div class="wa-msg client">{{ $t(['شهري، غرفتان وصالة.', 'Monthly, two bedrooms and a living room.']) }}</div>
        <div class="wa-msg bot">{{ $t(['يمكنني مساعدتك في البحث عن الخيارات المطابقة لاحتياجاتك.', 'I can help you search options that match your needs.']) }}</div>
      </div>
    </div>
  </div>
  <div class="hp-wa-copy" data-reveal>
    <span>{{ $t(['خدمة مستقبلية معلنة بوضوح', 'Clearly marked upcoming service']) }}</span>
    <h2>{{ $t(['المساعد العقاري الذكي عبر واتساب', 'Smart real-estate assistant over WhatsApp']) }}</h2>
    <p>{{ $t(['المحادثة المعروضة محاكاة توضيحية فقط. الربط الفعلي مع واتساب يحتاج إلى إعداد الخدمة واعتماد العميل، ولا يتم عرض أي بيانات داخلية هنا.', 'The conversation shown is a demo simulation only. Real WhatsApp integration requires service setup and customer approval, and no internal data is shown here.']) }}</p>
    <a class="hp-btn primary" href="https://asabsoft.ai" rel="noopener noreferrer">{{ $t(['تعرف على حلول الذكاء الاصطناعي', 'Explore AI solutions']) }}</a>
  </div>
</div></section>

<section class="hp-section hp-dashboard" id="dashboard"><div class="pub-container hp-dash-grid">
  <div class="hp-dash-copy" data-reveal>
    <span>{{ $t(['استعراض لوحة التحكم', 'Dashboard preview']) }}</span>
    <h2>{{ $t(['شركة واحدة. عمليات مترابطة. رؤية أوضح.', 'One company. Connected operations. Clearer visibility.']) }}</h2>
    <p>{{ $t(['نموذج بصري توضيحي فقط؛ لا يعرض بيانات حقيقية للعملاء ولا يعدل لوحة التحكم الفعلية.', 'An illustrative visual only; it shows no real customer data and does not modify the actual dashboard.']) }}</p>
  </div>
  <div class="hp-monitor" role="img" aria-label="{{ $t(['رسم توضيحي للوحة عمليات عقارية، دون بيانات حقيقية', 'Illustration of a real-estate operations dashboard with no real data']) }}" data-reveal>
    <div class="hp-monitor-bar"><span></span><span></span><span></span></div>
    <div class="hp-monitor-body">
      <div class="mock-sidebar"><b>ASAB SOFT</b><span>{{ $t(['العقارات', 'Properties']) }}</span><span>{{ $t(['العقود', 'Leases']) }}</span><span>{{ $t(['الفواتير', 'Invoices']) }}</span><span>{{ $t(['التقارير', 'Reports']) }}</span></div>
      <div class="mock-main">
        <div class="mock-heading"><b>{{ $t(['لوحة العمليات', 'Operations overview']) }}</b><span>{{ $t(['عرض توضيحي', 'Demo']) }}</span></div>
        <i><span>{{ $t(['الوحدات', 'Units']) }}</span></i><i><span>{{ $t(['الاستحقاقات', 'Dues']) }}</span></i><i><span>{{ $t(['التحصيل', 'Collection']) }}</span></i>
        <div class="mock-chart"></div>
      </div>
    </div>
    <small>{{ $t(['نموذج بصري بلا أرقام أو بيانات عملاء', 'Visual mockup with no metrics or customer data']) }}</small>
  </div>
</div></section>

<section class="hp-section hp-business" id="business"><div class="pub-container">
  <div class="hp-head center" data-reveal><div><span>{{ $t(['لأصحاب الأعمال', 'For owners & developers']) }}</span><h2>{{ $t(['أدر أعمالك العقارية بطريقة أكثر ذكاءً', 'Run your real-estate business more intelligently']) }}</h2></div></div>
  <div class="hp-benefits">
    @foreach($benefits as $benefit)
      <div><span></span>{{ $benefit }}</div>
    @endforeach
  </div>
  <div class="hp-actions center">
    <a class="hp-btn primary" href="{{ route('login') }}">{{ $t(['دخول إدارة الشركات', 'Business sign in']) }}</a>
    <a class="hp-btn ghost" href="https://asabsoft.com" rel="noopener noreferrer">{{ $t(['تواصل مع عصب سوفت', 'Contact ASAB SOFT']) }}</a>
  </div>
</div></section>

<section class="hp-section hp-why" id="why"><div class="pub-container hp-why-grid">
  <div>
    <span>{{ $t(['لماذا عصب سوفت', 'Why ASAB SOFT']) }}</span>
    <h2>{{ $t(['تقنية عملية مبنية حول تشغيلك اليومي', 'Practical technology built around daily operations']) }}</h2>
    <p>{{ $t(['نركز على الربط الحقيقي بين العقار والوحدة والعقد والفاتورة والتحصيل، مع عزل البيانات بين الشركات وصلاحيات واضحة لكل مستخدم.', 'We focus on the real link between property, unit, lease, invoice and collection, with company data isolation and clear user permissions.']) }}</p>
  </div>
  <div class="hp-proof">
    <div><b>{{ $t(['عزل متعدد الشركات', 'Multi-company isolation']) }}</b><span>{{ $t(['بيانات كل شركة مستقلة داخل النظام نفسه.', 'Each company keeps isolated data inside the same system.']) }}</span></div>
    <div><b>{{ $t(['صلاحيات دقيقة', 'Granular permissions']) }}</b><span>{{ $t(['وصول بحسب الدور والعقار والوحدة التنظيمية.', 'Access by role, property and organizational scope.']) }}</span></div>
    <div><b>{{ $t(['دورة مالية موثقة', 'Documented finance loop']) }}</b><span>{{ $t(['من الاستحقاق إلى الفاتورة فالدفع والتقرير.', 'From due to invoice to payment and report.']) }}</span></div>
    <div><b>{{ $t(['جاهزية للذكاء الاصطناعي', 'AI-ready architecture']) }}</b><span>{{ $t(['مساعد محلي ضمن الصلاحيات دون إرسال بيانات حساسة للخارج.', 'A local assistant within permissions without sending sensitive data outside.']) }}</span></div>
  </div>
</div></section>

<section class="hp-section hp-faq" id="faq"><div class="pub-container">
  <div class="hp-head center" data-reveal><div><span>{{ $t(['أسئلة شائعة', 'FAQ']) }}</span><h2>{{ $t(['إجابات واضحة قبل البدء', 'Clear answers before you start']) }}</h2></div></div>
  <div class="hp-faq-list">
    @foreach($faqs as $faq)
      <details><summary>{{ $faq[0] }}</summary><p>{{ $faq[1] }}</p></details>
    @endforeach
  </div>
</div></section>

<section class="hp-final" id="contact"><div class="pub-container">
  <div class="hp-final-card">
    <span>{{ $t(['ابدأ الآن', 'Start now']) }}</span>
    <h2>{{ $t(['حوّل إدارة العقارات من ملفات متفرقة إلى نظام واحد', 'Turn scattered property files into one operating system']) }}</h2>
    <p>{{ $t(['استعرض العقارات المتاحة، أو ادخل إلى لوحة الإدارة إذا كانت شركتك تستخدم المنصة بالفعل.', 'Browse available properties, or sign in to management if your company already uses the platform.']) }}</p>
    <div class="hp-actions center">
      <a class="hp-btn primary" href="{{ route('public.catalogue') }}">{{ $t(['استعراض العقارات', 'Browse properties']) }}</a>
      <a class="hp-btn ghost light" href="{{ route('login') }}">{{ $t(['تسجيل الدخول', 'Sign in']) }}</a>
    </div>
  </div>
</div></section>
</div>
@endsection
