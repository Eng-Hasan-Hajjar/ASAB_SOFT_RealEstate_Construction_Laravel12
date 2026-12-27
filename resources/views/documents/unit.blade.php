@extends('documents.layout')
@section('doc-title','تقرير وحدة عقارية')
@section('doc-number','رقم التقرير: '.$number)
@section('doc-body')
<table class="doc-kv">
 <tr><td class="k">الوحدة</td><td>{{ $unit->code }} — {{ ['apartment'=>'شقة','villa'=>'فيلا','office'=>'مكتب','shop'=>'محل','warehouse'=>'مستودع','other'=>'أخرى'][$unit->type] ?? $unit->type }}</td><td class="k">العقار</td><td>{{ $property?->name ?? '—' }}</td></tr>
 <tr><td class="k">الحالة التشغيلية</td><td>{{ \App\Models\Unit::statusLabels()[$unit->occupancy_status] ?? $unit->occupancy_status }}</td><td class="k">الطابق / المساحة</td><td>{{ $unit->floor ?? '—' }} / {{ $unit->area ? $unit->area.' م²' : '—' }}</td></tr>
 @if($canViewRent)<tr><td class="k">الإيجار</td><td colspan="3">{{ $company->money($unit->monthly_rent) }}</td></tr>@endif
</table>
@if($lease)
<h3 style="color:#0B2439;font-size:14px;margin:14px 0 6px">العقد الحالي</h3>
<table class="doc-kv">
 <tr><td class="k">رقم العقد</td><td>{{ $lease->contract_number }}</td><td class="k">المستأجر</td><td>{{ $lease->contact?->name ?? '—' }}</td></tr>
 <tr><td class="k">الفترة</td><td>{{ $lease->starts_on }} → {{ $lease->ends_on }}</td><td class="k">قيمة العقد</td><td>{{ $company->money($lease->rent_amount) }}</td></tr>
</table>
@endif
<h3 style="color:#0B2439;font-size:14px;margin:14px 0 6px">آخر المستحقات الإيجارية</h3>
<table class="doc-table">
 <thead><tr><th>الرقم</th><th>الإصدار</th><th>المبلغ</th><th>المدفوع</th><th>الحالة</th></tr></thead>
 <tbody>
 @forelse($invoices as $inv)
  <tr><td>{{ $inv->number }}</td><td>{{ $inv->issued_on }}</td><td>{{ $company->money($inv->amount) }}</td><td>{{ $company->money($inv->payments->sum('amount')) }}</td><td>{{ ['paid'=>'مسددة','partial'=>'جزئية','unpaid'=>'غير مسددة','cancelled'=>'ملغاة'][$inv->status] ?? $inv->status }}</td></tr>
 @empty
  <tr><td colspan="5">لا توجد مستحقات إيجارية مسجلة لهذه الوحدة.</td></tr>
 @endforelse
 </tbody>
</table>
@if($meters->isNotEmpty())
<h3 style="color:#0B2439;font-size:14px;margin:14px 0 6px">العدادات</h3>
<table class="doc-table">
 <thead><tr><th>العداد</th><th>النوع</th><th>الحالة</th><th>آخر قراءة</th></tr></thead>
 <tbody>
 @foreach($meters as $m)
  @php($last=$m->readings->first())
  <tr><td>{{ $m->meter_number }}</td><td>{{ $m->utility_type_label }}</td><td>{{ $m->status_label }}</td><td>{{ $last ? $last->value.' ('.$last->reading_date?->toDateString().')' : '—' }}</td></tr>
 @endforeach
 </tbody>
</table>
@endif
<div class="sign-row">
 <div class="sign-cell">إعداد<br>.....................</div>
 <div class="sign-cell">اعتماد<br>.....................</div>
</div>
@endsection
