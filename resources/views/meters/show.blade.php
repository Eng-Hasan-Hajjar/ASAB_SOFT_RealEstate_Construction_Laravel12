@extends('layouts.app')
@section('title','عداد '.$meter->meter_number)
@section('content')
<div class="page-heading"><div><span class="eyebrow">UTILITY METER</span><h1>عداد {{ $meter->utility_type_label }} — {{ $meter->meter_number }}</h1><p>{{ $meter->property?->name }} / الوحدة {{ $meter->unit?->code }} · الحالة: {{ $meter->status_label }}@if($financeVisible && $meter->tariff_per_unit !== null) · التعرفة: {{ $meter->tariff_per_unit }} لكل {{ $meter->unit_label }}@endif</p></div><div class="doc-actions">{{-- V10-F03 --}}<a class="btn btn-outline" target="_blank" href="{{ route('documents.meter',$meter) }}"><x-ops-icon name="printer" /> تقرير العداد</a><a class="btn btn-outline" target="_blank" href="{{ route('documents.meter',['meter'=>$meter,'pdf'=>1]) }}"><x-ops-icon name="download" /> PDF</a><a class="btn btn-outline" href="{{ route('meters.index') }}">← كل العدادات</a></div></div>

<div class="panel"><div class="panel-head"><h3>استهلاك الشهر الحالي — {{ $monthLabel }}</h3><span class="tiny-label">تقدير آلي</span></div>
<div class="form-grid">
<div class="form-field"><label>الاستهلاك المحتسب</label><div class="cell-strong">@if($summary['consumption']===null)غير معروف — لا قراءات كافية@else{{ number_format($summary['consumption'],3) }} {{ $meter->unit_label }}@endif</div></div>
<div class="form-field"><label>فترة القياس الفعلية</label><div class="dir-ltr">{{ $summary['coverage_from'] ?? '—' }} ← {{ $summary['coverage_to'] ?? '—' }}</div></div>
<div class="form-field"><label>المستأجر خلال الفترة</label><div>@if($tenant['status']==='transition')<span class="status-pill">أكثر من مستأجر — يحتاج تقسيماً</span>@elseif($tenant['contact']){{ $tenant['contact']->name }}@if($tenant['note']) <small>({{ $tenant['note'] }})</small>@endif @elseلا يوجد عقد معتمد@endif</div></div>
@if($financeVisible)<div class="form-field"><label>التكلفة التقديرية (قابلة للمراجعة)</label><div class="cell-strong">{{ $summary['estimated_cost']===null?'غير متاحة':\App\Support\Workspace::company()->money($summary['estimated_cost']) }}</div><small>تقدير = الاستهلاك × التعرفة. ليست فاتورة ولا دفعة محصلة.</small></div>@endif
</div>
@if($summary['incomplete'] && $summary['consumption']!==null)<p><small>تنبيه: القراءات لا تغطي كامل الشهر؛ الرقم يخص فترة القياس الفعلية فقط ولا يُفترض صفر خارجها.</small></p>@endif
@if($summary['reset_in_period'])<p><small>تنبيه: يوجد تصفير/استبدال عداد ضمن هذه الفترة؛ راجع القراءات قبل الاعتماد.</small></p>@endif
</div>

@if($canWrite && $meter->status==='active')
<div class="panel edit-panel"><div class="panel-head"><h3>تسجيل قراءة جديدة</h3><span class="tiny-label">إدخال يدوي</span></div>
<form method="POST" action="{{ route('meters.readings.store',$meter) }}">@csrf
<div class="form-grid">
<div class="form-field"><label>تاريخ القراءة *</label><input type="date" name="reading_date" value="{{ old('reading_date',today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>@error('reading_date')<small class="field-error">{{ $message }}</small>@enderror</div>
<div class="form-field"><label>القراءة الحالية *</label><input type="number" min="0" step="0.001" name="value" value="{{ old('value') }}" required>@error('value')<small class="field-error">{{ $message }}</small>@enderror</div>
<div class="form-field"><label>تصفير / استبدال العداد</label><select name="is_reset"><option value="0" @selected(!old('is_reset'))>لا — قراءة اعتيادية</option><option value="1" @selected(old('is_reset'))>نعم — تم استبدال أو تصفير العداد</option></select><small>فعّلها فقط عند تغيير العداد فعلياً؛ تسمح بقراءة أقل من السابقة.</small></div>
<div class="form-field wide"><label>ملاحظات</label><input name="notes" maxlength="2000" value="{{ old('notes') }}">@error('notes')<small class="field-error">{{ $message }}</small>@enderror</div>
</div>
<div class="form-actions"><button class="btn btn-primary" type="submit">✓ حفظ القراءة</button></div></form></div>
@endif

<div class="panel table-panel"><div class="panel-head"><h3>سجل القراءات</h3><span class="tiny-label">آخر ٦٠ قراءة</span></div><div class="table-scroll"><table class="data-table"><thead><tr><th>التاريخ</th><th>القراءة</th><th>السابقة</th><th>الاستهلاك</th><th>تصفير</th><th>ملاحظات</th></tr></thead><tbody>
@forelse($readings as $r)<tr>
<td class="dir-ltr">{{ $r->reading_date->toDateString() }}</td>
<td class="dir-ltr">{{ number_format((float)$r->value,3) }}</td>
<td class="dir-ltr">{{ $r->previous_value===null?'—':number_format((float)$r->previous_value,3) }}</td>
<td class="dir-ltr">{{ $r->consumption===null?'قراءة تأسيسية':number_format((float)$r->consumption,3).' '.$meter->unit_label }}</td>
<td>@if($r->is_reset)<span class="status-pill">تصفير/استبدال</span>@endif</td>
<td>{{ $r->notes }}</td>
</tr>@empty<tr><td colspan="6"><div class="empty-state">لا توجد قراءات مسجلة بعد. أدخل القراءة التأسيسية أولاً.</div></td></tr>@endforelse
</tbody></table></div></div>

@if($canWrite)
<div class="panel edit-panel"><div class="panel-head"><h3>إعدادات العداد</h3><span class="tiny-label">تعرفة وحالة</span></div>
<form method="POST" action="{{ route('meters.update',$meter) }}">@csrf @method('PATCH')
<div class="form-grid">
<div class="form-field"><label>التعرفة لكل {{ $meter->unit_label }}</label><input type="number" min="0" step="0.000001" name="tariff_per_unit" value="{{ old('tariff_per_unit',$meter->tariff_per_unit) }}">@error('tariff_per_unit')<small class="field-error">{{ $message }}</small>@enderror</div>
<div class="form-field"><label>حالة العداد</label><select name="status">@foreach(\App\Models\Meter::statusLabels() as $key=>$label)<option value="{{ $key }}" @selected(old('status',$meter->status)===$key)>{{ $label }}</option>@endforeach</select>@error('status')<small class="field-error">{{ $message }}</small>@enderror</div>
<div class="form-field wide"><label>ملاحظات</label><input name="notes" maxlength="2000" value="{{ old('notes',$meter->notes) }}">@error('notes')<small class="field-error">{{ $message }}</small>@enderror</div>
</div>
<div class="form-actions"><button class="btn btn-primary" type="submit">✓ حفظ الإعدادات</button></div></form></div>
@endif
@endsection
