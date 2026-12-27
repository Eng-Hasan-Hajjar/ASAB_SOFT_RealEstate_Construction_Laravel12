@extends('documents.layout')
@section('doc-title','تقرير عقار')
@section('doc-number','رقم التقرير: '.$number)
@section('doc-body')
<table class="doc-kv">
 <tr><td class="k">اسم العقار</td><td>{{ $property->name }}</td><td class="k">الحالة</td><td>{{ ['active'=>'نشط','under_maintenance'=>'تحت الصيانة','inactive'=>'غير نشط'][$property->status] ?? $property->status }}</td></tr>
 <tr><td class="k">الموقع</td><td>{{ $property->city }}{{ $property->district ? ' — '.$property->district : '' }}</td><td class="k">التصنيف</td><td>{{ ['residential'=>'سكني','commercial'=>'تجاري','mixed'=>'متعدد الاستخدامات','land'=>'أرض'][$property->category] ?? $property->category }}</td></tr>
</table>
<table class="doc-kv">
 <tr>
  <td class="k">إجمالي الوحدات</td><td>{{ $units->count() }}</td>
  <td class="k">مؤجرة</td><td>{{ $counts['occupied'] ?? 0 }}</td>
  <td class="k">متاحة</td><td>{{ $counts['available'] ?? 0 }}</td>
 </tr>
 <tr>
  <td class="k">محجوزة</td><td>{{ $counts['reserved'] ?? 0 }}</td>
  <td class="k">صيانة / غير نشطة</td><td>{{ ($counts['maintenance'] ?? 0) + ($counts['inactive'] ?? 0) }}</td>
  <td class="k">عقود سارية / مستحقات مفتوحة</td><td>{{ $activeLeases }} / {{ $openInvoices }}</td>
 </tr>
</table>
<table class="doc-table">
 <thead><tr><th>الوحدة</th><th>النوع</th><th>الطابق</th><th>الحالة التشغيلية</th>@if($canViewRent)<th>الإيجار</th>@endif</tr></thead>
 <tbody>
 @forelse($units as $u)
  <tr>
   <td>{{ $u->code }}</td>
   <td>{{ ['apartment'=>'شقة','villa'=>'فيلا','office'=>'مكتب','shop'=>'محل','warehouse'=>'مستودع','other'=>'أخرى'][$u->type] ?? $u->type }}</td>
   <td>{{ $u->floor ?? '—' }}</td>
   <td>{{ \App\Models\Unit::statusLabels()[$u->occupancy_status] ?? $u->occupancy_status }}</td>
   @if($canViewRent)<td>{{ $company->money($u->monthly_rent) }}</td>@endif
  </tr>
 @empty
  <tr><td colspan="{{ $canViewRent ? 5 : 4 }}">لا توجد وحدات مسجلة لهذا العقار.</td></tr>
 @endforelse
 </tbody>
</table>
@if(!$canViewRent)<p style="color:#8296a8;font-size:11px">🔒 أسعار الإيجار محجوبة عن هذا التقرير حسب صلاحياتك.</p>@endif
<div class="sign-row">
 <div class="sign-cell">إعداد<br>.....................</div>
 <div class="sign-cell">اعتماد<br>.....................</div>
</div>
@endsection
