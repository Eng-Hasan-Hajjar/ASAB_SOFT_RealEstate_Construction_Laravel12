@extends('layouts.app')
@section('title', $unit ? 'ملف الوحدة '.$unit->code : 'ملف العقار '.$property->name)
@section('content')
@php
 $company=\App\Support\Workspace::company();
 $route=$unit ? fn($p=[])=>route('operations.unit',['unit'=>$unit->id]+$p) : fn($p=[])=>route('operations.property',['property'=>$property->id]+$p);
 $loc=$unit ? ['unit_id'=>$unit->id] : ['property_id'=>$property->id];
@endphp
<div class="page-heading">
 <div><span class="eyebrow">{{ $unit ? 'UNIT OPERATIONS FILE' : 'PROPERTY OPERATIONS FILE' }}</span>
  <h1>{{ $unit ? 'الوحدة '.$unit->code.' — '.$property->name : $property->name }}</h1>
  <p>{{ $property->city }}{{ $property->district ? ' · '.$property->district : '' }} · الفترة {{ $from }} ← {{ $to }}@if($property->company_capacity) · صفة الشركة: {{ \App\Models\Lease::CAPACITIES[$property->company_capacity] ?? $property->company_capacity }}@endif</p></div>
 <div class="doc-actions">
  @if($finance)<a class="btn btn-primary" href="{{ route('vouchers.create',['type'=>'disbursement']+$loc+($unit?['property_id'=>$property->id]:[])) }}">+ سند صرف</a>@endif
  @if(\App\Support\ModuleRegistry::canWrite(\App\Support\Workspace::role(),'tickets'))<a class="btn btn-outline" href="{{ route('modules.create','tickets') }}">+ طلب صيانة</a>@endif
  <a class="btn btn-outline" href="{{ $unit ? route('modules.preview',['units',$unit->id]) : route('modules.show',['properties',$property->id]) }}">البيانات الأساسية</a>
  @if($unit)<a class="btn btn-outline" href="{{ route('operations.property',$property->id) }}">ملف العقار</a>@endif
 </div>
</div>
<nav class="v11-chips" aria-label="الفترة">@foreach(\App\Http\Controllers\PropertyOperationsController::PERIODS as $k=>$l)@continue($k==='custom')<a class="v11-chip {{ ($f['period']??'month')===$k?'is-on':'' }}" href="{{ $route(['period'=>$k]) }}">{{ $l }}</a>@endforeach</nav>
<form class="v12-filterbar" method="GET" action="{{ $route() }}"><input type="hidden" name="period" value="custom"><label>من<input type="date" name="from" value="{{ $from }}"></label><label>إلى<input type="date" name="to" value="{{ $to }}"></label><button class="btn btn-primary">مدى مخصص</button></form>
<nav class="v11-chips" aria-label="أقسام الملف"><a class="v11-chip" href="#ops-maint">الصيانة</a>@if($finance)<a class="v11-chip" href="#ops-money">المصروفات والسندات</a>@endif<a class="v11-chip" href="#ops-meters">العدادات</a><a class="v11-chip" href="#ops-staff">الحراس والمهام</a>@if(!$unit)<a class="v11-chip" href="#ops-units">الوحدات</a>@else<a class="v11-chip" href="#ops-leases">العقود</a>@endif</nav>

@if($finance && $money)
@php($t=$money['totals'])
<section class="panel" id="ops-money" style="margin-top:12px"><div class="panel-head"><h3>الحركات المالية للفترة</h3><span class="tiny-label">من القيود المرحّلة فقط — كل سند محسوب مرة واحدة، دون التحويلات الداخلية</span></div>
 <div class="finance-tiles">
  <a class="stat-card" href="{{ route('finance.index',['from'=>$from,'to'=>$to,'direction'=>'out']+$loc) }}"><span>مصروفات تشغيلية مدفوعة</span><strong>{{ $company->money($t['expense']) }}</strong><small class="muted">الفترة السابقة {{ $company->money($money['previous']['expense']) }}</small></a>
  <a class="stat-card" href="{{ route('finance.index',['from'=>$from,'to'=>$to,'direction'=>'in']+$loc) }}"><span>إيرادات تشغيلية محصلة</span><strong>{{ $company->money($t['revenue']) }}</strong><small class="muted">إيجار + سعي + رسوم (صافي العكوس)</small></a>
  <div class="stat-card"><span>تأمينات (التزام) صافي الفترة</span><strong>{{ $company->money($t['deposit']) }}</strong><small class="muted">ليست إيراداً</small></div>
  <div class="stat-card"><span>أموال الملاك (أمانات) صافي الفترة</span><strong>{{ $company->money($t['owner']) }}</strong></div>
  <div class="stat-card"><span>صافي التدفق النقدي</span><strong>{{ $company->money($t['net_cash']) }}</strong><small class="muted">ليس صافي الربح المحاسبي</small></div>
  @if(!$unit && $money['common'])<a class="stat-card" href="{{ route('vouchers.index',['property_id'=>$property->id,'scope'=>'property_common','from'=>$from,'to'=>$to]) }}"><span>مصروف الأجزاء المشتركة</span><strong>{{ $company->money($money['common']['expense']) }}</strong><small class="muted">بدون وحدة — لا يوزّع على الوحدات حتى اعتماد سياسة توزيع</small></a>@endif
  @if($unit && $money['property_totals'])<div class="stat-card"><span>حصة الوحدة من مصروف العقار</span><strong>{{ $money['property_totals']['expense']>0 ? number_format($t['expense']*100/$money['property_totals']['expense'],1).'%' : '—' }}</strong><small class="muted">مصروف العقار {{ $company->money($money['property_totals']['expense']) }}</small></div>@endif
 </div>
 <div class="content-grid">
  <div><h4>حسب التصنيف</h4><div class="table-scroll"><table class="data-table"><thead><tr><th>التصنيف</th><th>الطبيعة</th><th>الاتجاه</th><th>العدد</th><th>المبلغ</th></tr></thead><tbody>
  @forelse($money['by_category'] as $row)<tr><td><a href="{{ route('finance.index',['from'=>$from,'to'=>$to,'category'=>$row->category]+$loc) }}">{{ \App\Support\FinanceClassification::label($row->category) }}</a></td><td>{{ \App\Support\FinanceClassification::CLASS_LABELS[\App\Support\FinanceClassification::classOf($row->category,$row->direction)] ?? '' }}</td><td>{{ $row->direction==='in'?'وارد':'صادر' }}</td><td>{{ $row->n }}</td><td>{{ $company->money($row->total) }}</td></tr>@empty<tr><td colspan="5" class="empty-small">لا توجد قيود في الفترة.</td></tr>@endforelse
  </tbody></table></div></div>
  <div><h4>السندات المباشرة <a class="tiny-label" href="{{ route('vouchers.index',['from'=>$from,'to'=>$to]+$loc) }}">عرض الكل</a></h4><div class="simple-list">
  @forelse($money['vouchers'] as $v)<a class="simple-row" href="{{ route('vouchers.show',$v->id) }}" target="_blank"><div><b>{{ $v->number }} — {{ $v->kindLabel() }}</b><small>{{ $v->voucher_date?->format('Y-m-d') }} · {{ $v->unit ? 'وحدة '.$v->unit->code : 'عام العقار' }} · {{ \App\Models\Voucher::STATUS_LABELS[$v->status] }}</small></div><span>{{ $company->money($v->amount) }}</span></a>@empty<div class="empty-small">لا توجد سندات في الفترة.</div>@endforelse
  </div></div>
 </div>
</section>
@endif

<section class="panel" id="ops-maint" style="margin-top:18px"><div class="panel-head"><h3>الصيانة</h3><span class="tiny-label">مغلق في الفترة: {{ $closedCount }} · متوسط زمن الإغلاق: {{ $avgClose!==null ? $avgClose.' يوم' : '—' }}</span></div>
 @if($recurring->isNotEmpty())<p class="soft-note">أعطال متكررة (3+ خلال 180 يوماً): @foreach($recurring as $cat=>$n){{ \App\Models\MaintenanceTicket::CATEGORIES[$cat] ?? $cat }} ({{ $n }}) @endforeach — مؤشر يحتاج مراجعة وليس حكماً.</p>@endif
 <div class="table-scroll"><table class="data-table"><thead><tr><th>المرجع</th><th>العنوان</th>@unless($unit)<th>الوحدة</th>@endunless<th>الحالة</th><th>المنفذ / المسؤول</th><th>فُتح منذ</th><th>الموعد</th></tr></thead><tbody>
 @forelse($tickets as $tk)<tr><td><a href="{{ route('maintenance.show',$tk->id) }}">{{ $tk->reference }}</a></td><td>{{ $tk->title }}</td>@unless($unit)<td>{{ $tk->unit?->code ?? 'مشترك' }}</td>@endunless<td><span class="status-pill">{{ \App\Models\MaintenanceTicket::statusLabels()[$tk->status] ?? $tk->status }}</span></td><td>{{ $tk->worker?->name ?? $tk->assignee?->name ?? '—' }}{{ $tk->responsibleWorker ? ' / '.$tk->responsibleWorker->name : '' }}</td><td>{{ in_array($tk->status,\App\Models\MaintenanceTicket::OPEN_STATUSES,true) ? $tk->created_at?->diffInDays(now()).' يوم' : '—' }}</td><td>{{ $tk->scheduled_on?->format('Y-m-d') ?? $tk->due_on ?? '—' }}</td></tr>@empty<tr><td colspan="7" class="empty-small">لا توجد طلبات صيانة في الفترة.</td></tr>@endforelse
 </tbody></table></div>
 <p><a href="{{ route('maintenance.index',['show'=>'all']+($unit?['property_id'=>$property->id,'unit_id'=>$unit->id]:['property_id'=>$property->id])) }}">كل طلبات {{ $unit ? 'الوحدة' : 'العقار' }} في لوحة الصيانة</a></p>
</section>

<section class="panel" id="ops-meters" style="margin-top:18px"><div class="panel-head"><h3>العدادات والاستهلاك</h3><span class="tiny-label">الاستهلاك × التعرفة تقدير فقط ولا يُجمع مع المصروف المدفوع (سندات الكهرباء/الماء)</span></div>
 <div class="simple-list">@forelse($meterRows as $row)<a class="simple-row" href="{{ route('meters.show',$row['meter']->id) }}"><div><b>{{ $row['meter']->utility_type_label }} — {{ $row['meter']->meter_number }}</b><small>{{ $row['summary']['consumption']!==null ? number_format($row['summary']['consumption'],3).' '.$row['meter']->unit_label : 'لا قراءات كافية' }}{{ $row['summary']['incomplete'] ? ' · فترة غير مكتملة' : '' }}</small></div><span>@if($finance && $row['summary']['estimated_cost']!==null)تقدير {{ $company->money($row['summary']['estimated_cost']) }}@endif</span></a>@empty<div class="empty-small">لا توجد عدادات نشطة.</div>@endforelse</div>
</section>

<section class="panel" id="ops-staff" style="margin-top:18px"><div class="content-grid">
 <div><h3>الحراس والمسؤولون</h3><div class="simple-list">@forelse($guards as $g)<a class="simple-row" href="{{ route('workers.show',$g->worker_id) }}"><div><b>{{ $g->worker?->name }} — {{ \App\Models\WorkerAssignment::ROLES[$g->role] ?? $g->role }}</b><small>{{ $g->starts_on?->format('Y-m-d') }} ← {{ $g->ends_on?->format('Y-m-d') ?? 'حالياً' }}{{ $g->unit ? ' · وحدة '.$g->unit->code : '' }}{{ $g->worker?->phone ? ' · '.$g->worker->phone : '' }}</small></div></a>@empty<div class="empty-small">لا يوجد حارس أو مسؤول مكلّف.</div>@endforelse</div></div>
 <div><h3>المهام</h3><div class="simple-list">@forelse($tasks as $tsk)<div class="simple-row"><div><b>{{ $tsk->title }}</b><small>{{ $tsk->worker?->name ?? 'غير مسندة' }} · {{ \App\Models\WorkerTask::STATUS_LABELS[$tsk->status] }}{{ $tsk->due_on ? ' · '.$tsk->due_on->format('Y-m-d') : '' }}{{ $tsk->isOverdue() ? ' · متأخرة' : '' }}</small></div></div>@empty<div class="empty-small">لا توجد مهام.</div>@endforelse</div>
  <p><a href="{{ route('workers.tasks',['property_id'=>$property->id]) }}">كل مهام العقار</a></p></div>
</div></section>

@if(!$unit)
<section class="panel" id="ops-units" style="margin-top:18px"><div class="panel-head"><h3>الوحدات</h3></div><div class="table-scroll"><table class="data-table"><thead><tr><th>الوحدة</th><th>الحالة</th><th></th></tr></thead><tbody>
@foreach($property->units as $u)<tr><td>{{ $u->code }}</td><td><span class="status-pill">{{ \App\Models\Unit::statusLabels()[$u->occupancy_status] }}</span></td><td><a class="table-action" href="{{ route('operations.unit',['unit'=>$u->id,'period'=>$f['period']]+(($f['period']??'')==='custom'?['from'=>$from,'to'=>$to]:[])) }}">ملف الوحدة</a></td></tr>@endforeach
</tbody></table></div></section>
@else
<section class="panel" id="ops-leases" style="margin-top:18px"><div class="panel-head"><h3>عقود الوحدة (حالية وسابقة)</h3></div><div class="simple-list">@forelse($leases as $l)<a class="simple-row" href="{{ route('leases.show',$l->id) }}"><div><b>{{ $l->contract_number }} — {{ $l->contact?->name }}</b><small>{{ $l->starts_on }} ← {{ $l->ends_on }} · {{ $l->effective_status }}</small></div></a>@empty<div class="empty-small">لا توجد عقود.</div>@endforelse</div></section>
@endif
@endsection
