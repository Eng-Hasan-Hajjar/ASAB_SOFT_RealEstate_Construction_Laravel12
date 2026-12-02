@extends('documents.layout')
@section('doc-title','تقرير عداد')
@section('doc-number','رقم التقرير: '.$number.' · الفترة: '.$from.' → '.$to)
@section('doc-body')
<table class="doc-kv">
 <tr><td class="k">رقم العداد</td><td>{{ $meter->meter_number }}</td><td class="k">النوع</td><td>{{ $meter->utility_type_label }}</td></tr>
 <tr><td class="k">العقار / الوحدة</td><td>{{ $property?->name ?? '—' }} {{ $unit? ' / '.$unit->code : '' }}</td><td class="k">الحالة</td><td>{{ $meter->status_label }}</td></tr>
</table>
<table class="doc-table">
 <thead><tr><th>التاريخ</th><th>القراءة</th><th>الاستهلاك</th><th>التكلفة التقديرية</th></tr></thead>
 <tbody>
 @forelse($readings as $r)
  <tr>
   <td>{{ $r->reading_date?->toDateString() }}</td>
   <td>{{ $r->value }}</td>
   <td>{{ $r->consumption === null ? 'قراءة تأسيسية' : $r->consumption }}</td>
   <td>{{ $r->consumption === null ? '—' : $company->money(round($r->consumption * (float) $meter->tariff_per_unit, 3)) }}</td>
  </tr>
 @empty
  <tr><td colspan="4">لا توجد قراءات في هذه الفترة.</td></tr>
 @endforelse
 </tbody>
</table>
<div class="amount-box">
 <div class="words">إجمالي الاستهلاك خلال الفترة (بدون القراءات التأسيسية)</div>
 <div class="amount">{{ $totalConsumption }} وحدة</div>
 <div class="words">التكلفة التقديرية: {{ $company->money(round($totalConsumption * (float) $meter->tariff_per_unit, 3)) }}</div>
</div>
<div class="sign-row">
 <div class="sign-cell">إعداد<br>.....................</div>
 <div class="sign-cell">اعتماد<br>.....................</div>
</div>
@endsection
