@extends('layouts.app')
@section('title','عدادات الكهرباء والماء')
@section('content')
<div class="page-heading"><div><span class="eyebrow">UTILITY METERS</span><h1>عدادات الكهرباء والماء</h1><p>متابعة العدادات وقراءاتها واحتساب الاستهلاك التقديري لكل وحدة.</p></div>@if($canWrite)<a href="{{ route('meters.create') }}" class="btn btn-primary">+ تسجيل عداد جديد</a>@endif</div>
<div class="panel table-panel"><div class="table-scroll"><table class="data-table"><thead><tr><th>رقم العداد</th><th>الخدمة</th><th>العقار / الوحدة</th><th>آخر قراءة</th><th>الحالة</th><th></th></tr></thead><tbody>
@forelse($meters as $m)<tr>
<td class="cell-strong">{{ $m->meter_number }}</td>
<td><span class="status-pill">{{ $m->utility_type_label }}</span></td>
<td>{{ $m->property?->name }} / {{ $m->unit?->code }}</td>
<td class="dir-ltr">{{ $m->readings_max_reading_date ?? 'لا قراءات بعد' }}</td>
<td><span class="status-pill">{{ $m->status_label }}</span></td>
<td><a href="{{ route('meters.show',$m) }}" class="table-action">القراءات ←</a> <a href="{{ route('meters.unit',$m->unit_id) }}" class="table-action">استهلاك الوحدة ←</a></td>
</tr>@empty<tr><td colspan="6"><div class="empty-state">لا توجد عدادات مسجلة. @if($canWrite)ابدأ بتسجيل أول عداد.@endif</div></td></tr>@endforelse
</tbody></table></div>{{ $meters->links() }}</div>
@endsection
