@extends('layouts.app')
@section('title','عقود الإيجار')
@section('content')
<div class="page-heading"><div><span class="eyebrow">RENTAL OPERATIONS</span><h1>عقود الإيجار</h1><p>إدارة العقود النشطة والمسودات والانتهاء، مع منع تعارض فترات إشغال الوحدة.</p></div>@if(in_array(\App\Support\Workspace::role(),['company_admin','manager','agent'],true))<a href="{{ route('leases.create') }}" class="btn btn-primary">+ عقد إيجار جديد</a>@endif</div>
@php($alertLabels=['current'=>'نافذة اليوم','expiring'=>'تنتهي خلال '.$days.' يوماً','expired_open'=>'منتهية ولم تُغلق','upcoming'=>'تبدأ لاحقاً','cancelled'=>'ملغاة'])
<nav class="v11-chips" aria-label="تنبيهات العقود">
  <a href="{{ route('leases.index') }}" class="v11-chip {{ !$alert?'is-on':'' }}">كل العقود</a>
  @foreach($alertLabels as $k=>$label)<a href="{{ route('leases.index',['alert'=>$k]) }}" class="v11-chip {{ $alert===$k?'is-on':'' }} {{ $k==='expired_open' && $counts[$k] ? 'is-warn':'' }}">{{ $label }} <b>{{ $counts[$k] }}</b></a>@endforeach
  <a href="{{ route('leases.index',['alert'=>'renewals','from'=>$f['from']??null,'to'=>$f['to']??null]) }}" class="v11-chip {{ $alert==='renewals'?'is-on':'' }}">التجديدات</a>
</nav>
@if($alert==='renewals')<form class="v12-filterbar" method="GET" action="{{ route('leases.index') }}"><input type="hidden" name="alert" value="renewals">@if(!empty($f['property_id']))<input type="hidden" name="property_id" value="{{ $f['property_id'] }}">@endif @if(!empty($f['unit_id']))<input type="hidden" name="unit_id" value="{{ $f['unit_id'] }}">@endif<label>إنشاء من<input type="date" name="from" value="{{ $f['from']??'' }}"></label><label>إنشاء إلى<input type="date" name="to" value="{{ $f['to']??'' }}"></label><button class="btn btn-primary">تصفية</button></form>@endif
@if($counts['expired_open'])<div class="flash danger" role="status">⚠ يوجد {{ $counts['expired_open'] }} عقد انتهت مدته ولم يُغلق أو يُجدد. استمرار الدفع لا يُعد تجديداً — جدّد العقد صراحةً أو أغلقه.</div>@endif
<div class="panel table-panel"><div class="table-scroll"><table class="data-table"><thead><tr><th>رقم العقد</th><th>الوحدة</th><th>المستأجر</th><th>الفترة</th><th>الإيجار</th><th>الحالة</th><th></th></tr></thead><tbody>
@forelse($leases as $l)<tr><td class="cell-strong">{{ $l->contract_number }}</td><td>{{ $l->unit?->property?->name }} / {{ $l->unit?->code }}</td><td>{{ $l->contact?->name }}</td><td class="dir-ltr">{{ $l->starts_on }} — {{ $l->ends_on }}</td><td dir="ltr">{{ \App\Support\Workspace::company()->money($l->rent_amount) }}</td><td><span class="status-pill">{{ ['draft'=>'مسودة','active'=>'نشط','upcoming'=>'مجدول','ended'=>'منتهي','cancelled'=>'ملغي'][$l->effective_status]??$l->effective_status }}</span>@if($st=$l->alertState($days))<span class="status-badge {{ $st==='expired_open'?'badge-occupied':'badge-inactive' }}">{{ $st==='expired_open'?'منتهٍ — بانتظار إجراء':'ينتهي قريباً' }}</span>@endif</td><td><a href="{{ route('leases.show',$l) }}" class="table-action">تفاصيل ←</a></td></tr>@empty<tr><td colspan="7"><div class="empty-state">لا توجد عقود مسجلة.</div></td></tr>@endforelse
</tbody></table></div>{{ $leases->links() }}</div>
@endsection
