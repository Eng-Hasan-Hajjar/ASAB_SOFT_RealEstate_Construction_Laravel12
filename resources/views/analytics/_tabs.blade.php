<nav class="v11-chips v12-tabs" aria-label="أقسام التحليلات">
  <a class="v11-chip {{ request()->routeIs('analytics.index')?'is-on':'' }}" href="{{ route('analytics.index') }}" @if(request()->routeIs('analytics.index')) aria-current="page" @endif>الإحصائيات الشاملة</a>
  <a class="v11-chip {{ request()->routeIs('analytics.insights')?'is-on':'' }}" href="{{ route('analytics.insights') }}" @if(request()->routeIs('analytics.insights')) aria-current="page" @endif>التحليل الذكي</a>
  @if(in_array(\App\Support\Workspace::role(),['company_admin','manager','accountant'],true))<a class="v11-chip {{ request()->routeIs('analytics.finance')?'is-on':'' }}" href="{{ route('analytics.finance') }}" @if(request()->routeIs('analytics.finance')) aria-current="page" @endif>الرقابة المالية</a>@endif
  <a class="v11-chip {{ request()->routeIs('notifications.*')?'is-on':'' }}" href="{{ route('notifications.index') }}">مركز الإشعارات</a>
</nav>
