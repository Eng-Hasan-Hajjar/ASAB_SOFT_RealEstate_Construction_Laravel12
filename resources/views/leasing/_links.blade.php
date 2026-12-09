{{-- V13 shared property → unit (→ lease) picker. Units are filtered to the chosen property (asab-v13.js). --}}
<div class="form-field"><label for="lkProperty">العقار</label>
 <select id="lkProperty" name="property_id" data-native><option value="">غير محدد</option>@foreach($properties as $p)<option value="{{ $p->id }}" @selected((int)old('property_id',$lease?->unit?->property_id)===$p->id)>{{ $p->name }}</option>@endforeach</select></div>
<div class="form-field"><label for="lkUnit">الوحدة</label>
 <select id="lkUnit" name="unit_id" data-units-of="lkProperty" data-native><option value="">غير محددة</option>@foreach($units as $u)<option value="{{ $u->id }}" data-property="{{ $u->property_id }}" @selected((int)old('unit_id',$lease?->unit_id)===$u->id)>{{ $u->code }}</option>@endforeach</select></div>
<div class="form-field"><label for="lkLease">العقد (اختياري)</label>
 <select id="lkLease" name="lease_id" data-searchable data-remote="{{ route('lookup','leases') }}"><option value="">بدون عقد</option>@if($lease)<option value="{{ $lease->id }}" selected>{{ $lease->contract_number }}</option>@endif</select></div>
<div class="form-field"><label for="lkContact">جهة الاتصال (اختياري)</label>
 <select id="lkContact" name="contact_id" data-searchable data-remote="{{ route('lookup','contacts') }}"><option value="">غير محدد</option>@if($lease?->contact)<option value="{{ $lease->contact_id }}" selected>{{ $lease->contact->name }}</option>@endif</select></div>
<div class="form-field"><label for="lkPayer">اسم الطرف <span class="required">*</span></label><input id="lkPayer" name="payer_name" required maxlength="160" value="{{ old('payer_name',$lease?->contact?->name) }}"></div>
<div class="form-field"><label for="lkPhone">الجوال</label><input id="lkPhone" name="payer_phone" maxlength="40" value="{{ old('payer_phone',$lease?->contact?->phone) }}"></div>
