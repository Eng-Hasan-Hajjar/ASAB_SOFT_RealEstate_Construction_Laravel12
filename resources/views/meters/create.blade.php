@extends('layouts.app')
@section('title','تسجيل عداد جديد')
@section('content')
<div class="page-heading"><div><span class="eyebrow">UTILITY METERS</span><h1>تسجيل عداد جديد</h1><p>اربط العداد بالوحدة ونوع الخدمة. يمكن وجود أكثر من عداد للوحدة الواحدة.</p></div><a class="btn btn-outline" href="{{ route('meters.index') }}">← العودة للعدادات</a></div>
<form class="panel edit-panel" method="POST" action="{{ route('meters.store') }}">@csrf
<div class="panel-head"><h3>بيانات العداد</h3><span class="tiny-label">عداد</span></div>
<div class="form-grid">
<div class="form-field"><label>الوحدة العقارية *</label><select name="unit_id" required data-searchable><option value="">— اختر الوحدة —</option>@foreach($units as $u)<option value="{{ $u->id }}" @selected(old('unit_id',$prefill['unit_id']??null)==$u->id)>{{ $u->property?->name }} / {{ $u->code }}</option>@endforeach</select>@error('unit_id')<small class="field-error">{{ $message }}</small>@enderror</div>
<div class="form-field"><label>نوع الخدمة *</label><select name="utility_type" required>@foreach(\App\Models\Meter::typeLabels() as $key=>$label)<option value="{{ $key }}" @selected(old('utility_type')===$key)>{{ $label }}</option>@endforeach</select>@error('utility_type')<small class="field-error">{{ $message }}</small>@enderror</div>
<div class="form-field"><label>رقم العداد *</label><input name="meter_number" maxlength="90" value="{{ old('meter_number') }}" required>@error('meter_number')<small class="field-error">{{ $message }}</small>@enderror</div>
<div class="form-field"><label>التعرفة لكل وحدة قياس (بعملة الشركة)</label><input type="number" min="0" step="0.000001" name="tariff_per_unit" value="{{ old('tariff_per_unit') }}" placeholder="مثال: 0.30">@error('tariff_per_unit')<small class="field-error">{{ $message }}</small>@enderror</div>
<div class="form-field wide"><label>ملاحظات</label><textarea name="notes" rows="3">{{ old('notes') }}</textarea>@error('notes')<small class="field-error">{{ $message }}</small>@enderror</div>
</div>
<div class="form-actions"><button class="btn btn-primary" type="submit">✓ حفظ العداد</button><a href="{{ route('meters.index') }}" class="btn btn-outline">إلغاء</a></div></form>
@endsection
