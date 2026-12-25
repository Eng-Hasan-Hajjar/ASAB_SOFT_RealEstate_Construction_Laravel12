@extends('layouts.app')
@section('title','جدول إدارة الوحدات')
@section('content')
<style>
 .uw-table{font-size:12.5px}
 .uw-table td,.uw-table th{padding:7px 9px;white-space:nowrap}
 .uw-pill{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700}
 .uw-occupied{background:#e6f4ea;color:#17633a}.uw-available{background:#eef4ff;color:#1d4ed8}.uw-other{background:#f1f5f9;color:#475569}
 .uw-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:12px 0}
 .uw-tabs a{padding:7px 12px;border-radius:8px;background:#fff;border:1px solid #dbe4ee;text-decoration:none;color:#1e3a5f;font-weight:600;font-size:13px}
 .uw-tabs a.active{background:#0d2b40;color:#fff;border-color:#0d2b40}
 @media print{.sidebar,.topbar,.no-print,nav,footer{display:none!important}.panel{box-shadow:none;border:none}body{background:#fff}.uw-table td,.uw-table th{white-space:normal}}
</style>
<div class="page-heading no-print"><div><span class="eyebrow">EXCEL-LIKE UNIT GRID</span><h1>جدول إدارة الوحدات التشغيلي</h1><p>اختر المبنى واعرض وحداته بترتيب طبيعي للأرقام (1، 2، 3، 10…). كل وحدة تفتح ملفاً موحّداً بست علامات تبويب.</p></div>
 <div class="doc-actions"><button type="button" class="btn btn-outline" onclick="window.print()">🖨 طباعة</button><a class="btn btn-dark" href="{{ request()->fullUrlWithQuery(['export'=>'csv']) }}">تصدير CSV / Excel</a></div></div>

<form class="period-toolbar panel no-print" method="GET" action="{{ route('property-units.index') }}">
 <div><label class="field-label">المبنى / العقار</label><select name="property_id"><option value="">كل المباني المخولة</option>@foreach($properties as $p)<option value="{{ $p->id }}" @selected((string)($f['property_id']??'')===(string)$p->id)>{{ $p->name }}</option>@endforeach</select></div>
 <div><label class="field-label">الحالة الإشغالية</label><select name="occupancy"><option value="">الكل</option><option value="occupied" @selected(($f['occupancy']??'')==='occupied')>مؤجرة / مشغولة</option><option value="vacant" @selected(($f['occupancy']??'')==='vacant')>شاغرة / متاحة</option><option value="maintenance" @selected(($f['occupancy']??'')==='maintenance')>صيانة</option><option value="inactive" @selected(($f['occupancy']??'')==='inactive')>غير نشطة</option></select></div>
 <div><label class="field-label">بحث برقم الوحدة أو اسم المستأجر</label><input name="q" value="{{ $f['q']??'' }}" placeholder="مثال: 10 أو اسم مستأجر"></div>
 <div><label class="field-label">عقود نشطة من</label><input type="date" name="from" value="{{ $f['from']??'' }}"></div>
 <div><label class="field-label">إلى تاريخ</label><input type="date" name="to" value="{{ $f['to']??'' }}"></div>
 <button class="btn btn-primary" type="submit">عرض</button><a class="btn btn-outline" href="{{ route('property-units.index') }}">إعادة ضبط</a>
</form>

<div class="finance-tiles">
 <div class="stat-card"><span>عدد الوحدات</span><strong>{{ $summary['total'] }}</strong></div>
 <div class="stat-card"><span>المشغولة / المؤجرة</span><strong>{{ $summary['occupied'] }}</strong></div>
 <div class="stat-card"><span>الشاغرة / المتاحة</span><strong>{{ $summary['available'] }}</strong></div>
</div>

<section class="panel">
 <div class="panel-head"><h3>الوحدات (ترتيب طبيعي لرقم الوحدة)</h3><span class="tiny-label">{{ $paginator->total() }} نتيجة</span></div>
 <div class="table-scroll"><table class="data-table uw-table">
  <thead><tr><th>الوحدة</th><th>المبنى / العقار</th><th>الطابق</th><th>النوع</th><th>الإشغال</th><th>المستأجر الحالي</th><th>الإيجار</th><th class="no-print">ملف الوحدة</th></tr></thead>
  <tbody>@forelse($paginator as $u)
   @php($cl = ($currentLeases[$u->id] ?? collect())->first())
   <tr>
    <td><a href="{{ route('unit-workspace.show',$u) }}"><strong>{{ $u->code }}</strong></a></td>
    <td>{{ $u->property?->name }}</td><td>{{ $u->floor_label }}</td><td>{{ $u->type ?: '—' }}</td>
    <td><span class="uw-pill {{ $u->occupancy_status==='occupied'?'uw-occupied':($u->occupancy_status==='available'?'uw-available':'uw-other') }}">{{ \App\Models\Unit::statusLabels()[$u->occupancy_status] ?? $u->occupancy_status }}</span></td>
    <td>{{ $cl?->contact?->name ?: '—' }}</td>
    <td>{{ \App\Support\PropertyAccess::priceLabel(auth()->user(), $u->property_id, 'rent', $u->monthly_rent, \App\Support\Workspace::company()) }}</td>
    <td class="no-print"><a class="table-action" href="{{ route('unit-workspace.show',$u) }}">الملف الموحد</a> <a class="table-action" href="{{ route('operations.unit',$u) }}">ملف العمليات</a></td>
   </tr>
  @empty<tr><td colspan="8" class="empty-small">لا توجد وحدات تطابق الفلاتر المحددة ضمن نطاق صلاحيتك.</td></tr>@endforelse</tbody>
 </table></div>
 <div class="no-print">{{ $paginator->links() }}</div>
</section>
@endsection
