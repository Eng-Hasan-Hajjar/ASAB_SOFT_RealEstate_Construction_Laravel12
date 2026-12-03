<!DOCTYPE html>
@php
    $publicHome = request()->routeIs('public.home');
    $publicEnglish = $publicHome && request()->query('lang') === 'en';
@endphp
<html lang="{{ $publicEnglish ? 'en' : 'ar' }}" dir="{{ $publicEnglish ? 'ltr' : 'rtl' }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#081B2A">
<meta name="description" content="@yield('meta_description','عصب سوفت — منصة عقارية سعودية تربط اكتشاف العقارات بإدارة الأملاك والإيجارات والمقاولات والتقارير والمساعد العقاري الذكي.')">
<meta property="og:type" content="website">
<meta property="og:title" content="@yield('title','السوق العقاري') | عصب سوفت ASAB SOFT">
<meta property="og:description" content="@yield('meta_description','منصة عقارية متكاملة للبحث والإدارة والتشغيل.')">
<meta property="og:locale" content="{{ $publicEnglish ? 'en_US' : 'ar_SA' }}">
<link rel="canonical" href="{{ url()->current() }}">
<title>@yield('title','السوق العقاري') | عصب سوفت ASAB SOFT</title>
<link rel="icon" type="image/svg+xml" href="{{ asset($publicHome ? 'assets/images/asab-soft-icon.svg' : 'assets/images/brand.svg') }}">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
@if($publicHome)
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
@else
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Alexandria:wght@500;600;700;800&family=Inter:wght@500;600;700;800&display=swap" rel="stylesheet">
@endif
<link rel="stylesheet" href="{{ asset('assets/css/marketplace.css') }}?v=3">
@stack('head')
</head>
<body class="{{ $publicHome ? 'public-home ' : '' }}{{ $publicEnglish ? 'public-en' : 'public-ar' }}">
<a class="skip" href="#main">{{ $publicEnglish ? 'Skip to content' : 'الانتقال إلى المحتوى' }}</a>
<div class="topline"><div class="pub-container topline-inner"><span>{{ $publicEnglish ? 'ASAB SOFT | Integrated real estate & construction systems' : 'عصب سوفت | حلول عقارية ومقاولات متكاملة' }}</span><span>{{ $publicEnglish ? 'Saudi Arabia · Bahrain' : 'السعودية · البحرين' }}</span></div></div>
<header class="pub-header" id="site-header"><div class="pub-container pub-nav">
<a class="pub-brand" href="{{ route('public.home') }}" aria-label="{{ $publicEnglish ? 'ASAB SOFT home' : 'عصب سوفت — الرئيسية' }}">
@if($publicHome)
<img class="pub-brand-logo" src="{{ asset('assets/images/asab-soft-logo-full-light.svg') }}" alt="ASAB SOFT | عصب سوفت" width="340" height="64">
@else
<span class="brand-square"><img src="{{ asset('assets/images/brand.svg') }}" alt=""></span><span><strong>{{ $publicEnglish ? 'ASAB SOFT' : 'عصب سوفت' }}</strong><small>ASAB SOFT REAL ESTATE</small></span>
@endif
</a>
<button class="nav-toggle" id="nav-toggle" aria-controls="pub-links" aria-expanded="false" aria-label="{{ $publicEnglish ? 'Open site menu' : 'فتح قائمة الموقع' }}" data-label-open="{{ $publicEnglish ? 'Open site menu' : 'فتح قائمة الموقع' }}" data-label-close="{{ $publicEnglish ? 'Close site menu' : 'إغلاق قائمة الموقع' }}"><span></span><span></span><span></span></button>
<nav id="pub-links" class="pub-links" aria-label="{{ $publicEnglish ? 'Main navigation' : 'التنقل الرئيسي' }}">
<a href="{{ route('public.home') }}" class="{{ request()->routeIs('public.home')?'current':'' }}">{{ $publicEnglish ? 'Home' : 'الرئيسية' }}</a>
<a href="{{ route('public.catalogue') }}" class="{{ request()->routeIs('public.catalogue','public.property')?'current':'' }}">{{ $publicEnglish ? 'Browse properties' : 'تصفح العقارات' }}</a>
<a href="{{ route('public.home') }}#solutions">{{ $publicEnglish ? 'Solutions' : 'الحلول العقارية' }}</a>
<a href="{{ route('public.home') }}#workflow">{{ $publicEnglish ? 'Workflow' : 'ترابط العمليات' }}</a>
<a href="{{ route('public.home') }}#assistant">{{ $publicEnglish ? 'AI assistant' : 'المساعد الذكي' }}</a>
<a href="{{ route('public.home') }}#contact">{{ $publicEnglish ? 'Contact' : 'تواصل معنا' }}</a>
@if($publicHome)
<a class="lang-switch" href="{{ $publicEnglish ? route('public.home') : route('public.home',['lang'=>'en']) }}">{{ $publicEnglish ? 'العربية' : 'English' }}</a>
@endif
<a class="pub-login" href="{{ auth()->check()?(\App\Support\Workspace::ownerHome()?route('platform.index'):route('dashboard')):route('login') }}">{{ auth()->check()?($publicEnglish?'Dashboard':'لوحة التحكم'):($publicEnglish?'Business sign in':'دخول الشركات') }} ↗</a>
</nav>
</div></header>
@if(session('success'))<div class="pub-container pub-alert" role="status">✓ {{ session('success') }}</div>@endif
@if($errors->any())<div class="pub-container pub-alert err" role="alert"><strong>{{ $publicEnglish ? 'Please correct the following:' : 'يرجى تصحيح التالي:' }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<main id="main">@yield('content')</main>
<footer class="pub-footer"><div class="pub-container footer-grid">
<div>
@if($publicHome)
<a href="{{ route('public.home') }}"><img class="footer-brand-logo" src="{{ asset('assets/images/asab-soft-logo-full-dark.svg') }}" alt="ASAB SOFT | عصب سوفت" width="340" height="64"></a>
@else
<a href="{{ route('public.home') }}" class="footer-logo">{{ $publicEnglish ? 'ASAB SOFT' : 'عصب سوفت' }} <span>ASAB SOFT</span></a>
@endif
<p>{{ $publicEnglish ? 'A public marketplace front for properties published by registered companies. Availability and prices remain subject to the publishing company confirmation.' : 'واجهة تسويقية لعقارات الشركات المسجلة. بيانات التوافر والأسعار تخضع لتأكيد الجهة العارضة.' }}</p>
</div>
<div><strong>{{ $publicEnglish ? 'Explore' : 'استكشف' }}</strong><a href="{{ route('public.catalogue') }}">{{ $publicEnglish ? 'Published properties' : 'العقارات المعروضة' }}</a><a href="{{ route('public.home') }}#solutions">{{ $publicEnglish ? 'Property & construction management' : 'إدارة الأملاك والمقاولات' }}</a><a href="{{ route('login') }}">{{ $publicEnglish ? 'Management sign in' : 'دخول الإدارة' }}</a></div>
<div><strong>{{ $publicEnglish ? 'Company' : 'الشركة' }}</strong><a href="https://asabsoft.com" rel="noopener noreferrer">asabsoft.com</a><a href="https://asabsoft.ai" rel="noopener noreferrer">asabsoft.ai</a><span>{{ $publicEnglish ? 'Saudi Arabia · Bahrain' : 'المملكة العربية السعودية · مملكة البحرين' }}</span></div>
</div><div class="pub-container footer-bottom">© {{ now()->year }} {{ $publicEnglish ? 'ASAB SOFT. All rights reserved.' : 'عصب سوفت · جميع الحقوق محفوظة.' }} <span>Laravel 12 · Built for growth</span></div></footer>
<script src="{{ asset('assets/js/marketplace.js') }}?v=4" defer></script>
@stack('scripts')
</body></html>
