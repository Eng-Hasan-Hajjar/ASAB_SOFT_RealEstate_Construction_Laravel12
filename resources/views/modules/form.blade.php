@extends('layouts.app')
@section('title',($item?'تعديل ':'إضافة ').$def['singular'])
@section('content')
<div class="page-heading"><div><span class="eyebrow">{{ $def['title'] }}</span><h1>{{ $item?'تعديل':'إضافة' }} {{ $def['singular'] }}</h1><p>املأ الحقول بدقة. الحقول المشار إليها بنجمة مطلوبة.</p></div><a class="btn btn-outline" href="{{ route('modules.index',$module) }}">← العودة للقائمة</a></div>
{{-- V10-F05: review summary + confirmation before saving (js-review-form); return-to-edit stays one click away. --}}
<form class="panel edit-panel js-review-form" method="POST" enctype="multipart/form-data" data-singular="{{ $def['singular'] }}" data-mode="{{ $item?'edit':'create' }}" action="{{ $item?route('modules.update',[$module,$item->id]):route('modules.store',$module) }}">@csrf @if($item)@method('PUT')@endif
<div class="panel-head"><h3>البيانات الأساسية</h3><span class="tiny-label">{{ $def['singular'] }}</span></div>
<div class="form-grid">
{{-- V13: a unit picker next to a property picker only lists that property's units (asab-v13.js; server re-validates). --}}
@php($unitOwner=isset($def['fields']['unit_id'],$def['fields']['property_id']) && ($def['fields']['unit_id']['source']??'')==='units' ? \App\Models\Unit::where('company_id',\App\Support\Workspace::companyId())->pluck('property_id','id') : collect())
@foreach($def['fields'] as $name=>$field)
@continue($name==='identity_reference' && !in_array(\App\Support\Workspace::role(),['company_admin','manager'],true))
@php($val=old($name,$module==='units' && $name==='status' && $item && $item->occupancy_status==='available' ? 'available' : ($item?->{$name}??($prefill[$name]??null))))
<div class="form-field {{ $field['type']==='textarea'?'wide':'' }}"><label for="{{ $name }}">{{ $field['label'] }} @if($field['required']??false)<span class="required">*</span>@endif</label>
@php($original=$item?->{$name}??null)
@if($field['type']==='textarea')
<textarea id="{{ $name }}" name="{{ $name }}" rows="4" data-review-field data-label="{{ $field['label'] }}" @if($item) data-original="{{ $original }}" @endif {{ ($field['required']??false)?'required':'' }}>{{ $val }}</textarea>
@elseif(in_array($field['type'],['select','relation'],true))
<select id="{{ $name }}" name="{{ $name }}" data-review-field data-label="{{ $field['label'] }}" @if($item) data-original="{{ $original }}" @endif {{ ($field['required']??false)?'required':'' }} @if($field['type']==='relation') data-searchable @endif @if($name==='unit_id' && $unitOwner->isNotEmpty()) data-units-of="property_id" @endif>
<option value="">— اختر —</option>
@foreach(($field['type']==='select'?$field['options']:$options[$name]) as $key=>$label)
<option value="{{ $key }}" @selected((string)$val===(string)$key) @if($name==='unit_id' && $unitOwner->has($key)) data-property="{{ $unitOwner[$key] }}" @endif>{{ $label }}</option>
@endforeach
</select>
@else
<input id="{{ $name }}" name="{{ $name }}" type="{{ match($field['type']){'date'=>'date','money','number','progress'=>'number','email'=>'email',default=>'text'} }}" value="{{ $val }}" data-review-field data-label="{{ $field['label'] }}" @if($item) data-original="{{ $original }}" @endif @if(in_array($field['type'],['money','number','progress'],true)) step="{{ $field['type']==='money'?'0.001':($field['type']==='progress'?'1':'any') }}" @endif @if($field['type']==='progress') min="0" max="100" @endif {{ ($field['required']??false)?'required':'' }} {{ ($module==='units' && $name==='monthly_rent' && ($priceLocked??false))?'readonly title="لا تملك صلاحية تعديل السعر لهذا العقار"':'' }}>
@endif
@error($name)<small class="field-error">{{ $message }}</small>@enderror
</div>
@endforeach
</div>
@if(in_array($module,['properties','units'],true))@include('modules.gallery-form')@endif
<div class="form-actions"><button class="btn btn-primary" type="submit">✓ حفظ البيانات</button><a href="{{ route('modules.index',$module) }}" class="btn btn-outline">إلغاء</a></div></form>
@endsection
