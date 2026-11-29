@extends('layouts.app')
@section('title','استهلاك الوحدة '.$unit->code)
@section('content')
<div class="page-heading"><div><span class="eyebrow">UNIT CONSUMPTION</span><h1>استهلاك الوحدة {{ $unit->code }}</h1><p>{{ $unit->property?->name }} — آخر ١٢ شهراً لكل عداد. القيم الناقصة لا تُحسب صفراً.</p></div><a class="btn btn-outline" href="{{ route('meters.index') }}">← العدادات</a></div>
@forelse($meters as $m)
<div class="panel table-panel"><div class="panel-head"><h3>{{ $m->utility_type_label }} — عداد {{ $m->meter_number }}</h3><a class="table-action" href="{{ route('meters.show',$m) }}">سجل القراءات ←</a></div><div class="table-scroll"><table class="data-table"><thead><tr><th>الشهر</th><th>الاستهلاك</th><th>فترة القياس</th><th>المستأجر</th>@if($financeVisible)<th>التكلفة التقديرية</th>@endif<th>ملاحظات</th></tr></thead><tbody>
@foreach($rows as $row)@continue($row['meter']->id!==$m->id)<tr>
<td>{{ $row['month']->translatedFormat('F Y') }}</td>
<td class="dir-ltr">@if($row['summary']['consumption']===null)<span class="status-pill">لا بيانات</span>@else{{ number_format($row['summary']['consumption'],3) }} {{ $m->unit_label }}@endif</td>
<td class="dir-ltr">{{ $row['summary']['coverage_from'] ?? '—' }} ← {{ $row['summary']['coverage_to'] ?? '—' }}</td>
<td>@if($row['tenant']['status']==='transition')<span class="status-pill">تبديل مستأجر — مراجعة</span>@elseif($row['tenant']['contact']){{ $row['tenant']['contact']->name }}@else—@endif</td>
@if($financeVisible)<td dir="ltr">{{ $row['summary']['estimated_cost']===null?'—':\App\Support\Workspace::company()->money($row['summary']['estimated_cost']) }}</td>@endif
<td>@if($row['summary']['incomplete'] && $row['summary']['consumption']!==null)<small>تغطية جزئية</small>@endif @if($row['summary']['reset_in_period'])<small>تصفير عداد</small>@endif</td>
</tr>@endforeach
</tbody></table></div></div>
@empty
<div class="panel"><div class="empty-state">لا توجد عدادات مرتبطة بهذه الوحدة بعد.</div></div>
@endforelse
@endsection
