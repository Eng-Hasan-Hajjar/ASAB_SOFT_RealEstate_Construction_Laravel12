@extends('layouts.app')
@section('title',$template?'تعديل مسودة قالب':'قالب بنود جديد')
@section('content')
@php
 $clauses=old('clauses',$template?$template->clauses->map(fn($c)=>$c->only(['title','body','is_conditional','condition_note']))->all():[['title'=>'','body'=>'','is_conditional'=>false,'condition_note'=>'']]);
@endphp
<div class="page-heading"><div><span class="eyebrow">CLAUSE TEMPLATE {{ $template?'v'.$template->version:'' }}</span><h1>{{ $template?'تعديل مسودة: '.$template->name:'قالب بنود جديد' }}</h1><p>أدخل النص المصرح لكم باستخدامه. لا يقترح النظام صياغة قانونية ولا ينسخ نص العقد الموحد الرسمي.</p></div><a class="btn btn-outline" href="{{ route('contracts.index') }}">القوالب</a></div>
<form class="panel edit-panel" method="POST" action="{{ $template?route('contracts.update',$template->id):route('contracts.store') }}" data-clauses-form>@csrf @if($template)@method('PUT')@endif
 <div class="form-grid">
  <div class="form-field"><label for="tName">اسم القالب <span class="required">*</span></label><input id="tName" name="name" required maxlength="160" value="{{ old('name',$template?->name) }}"></div>
  <div class="form-field"><label for="tApplies">ينطبق على</label><select id="tApplies" name="applies_to" data-native>@foreach(\App\Models\ContractTemplate::APPLIES_TO as $k=>$l)<option value="{{ $k }}" @selected(old('applies_to',$template?->applies_to)===$k)>{{ $l }}</option>@endforeach</select></div>
  <div class="form-field"><label for="tSource">مصدر النص / الترخيص</label><input id="tSource" name="source_reference" maxlength="255" value="{{ old('source_reference',$template?->source_reference) }}" placeholder="مثال: صياغة المستشار القانوني س — بتاريخ …"></div>
  <div class="form-field wide"><label for="tNotes">ملاحظات</label><textarea id="tNotes" name="notes" rows="2">{{ old('notes',$template?->notes) }}</textarea></div>
 </div>
 <h3 style="margin-top:14px">البنود (تُرقّم تلقائياً بالترتيب)</h3>
 <div data-rows>
 @foreach($clauses as $i=>$cl)
  <fieldset class="panel v13-clause" style="margin:10px 0"><legend>بند</legend>
   <input name="clauses[{{ $i }}][title]" required maxlength="190" placeholder="عنوان البند" value="{{ $cl['title'] }}">
   <textarea name="clauses[{{ $i }}][body]" required rows="4" maxlength="10000" placeholder="نص البند">{{ $cl['body'] }}</textarea>
   <label class="checkbox-line"><input type="checkbox" name="clauses[{{ $i }}][is_conditional]" value="1" @checked(!empty($cl['is_conditional']))> بند مشروط</label>
   <input name="clauses[{{ $i }}][condition_note]" maxlength="255" placeholder="متى ينطبق (للبند المشروط)" value="{{ $cl['condition_note'] ?? '' }}">
   <button type="button" class="table-action danger-text" data-del>حذف البند</button>
  </fieldset>
 @endforeach
 </div>
 <button type="button" class="btn btn-outline" data-add>+ إضافة بند</button>
 <div class="form-actions"><button class="btn btn-primary" type="submit">حفظ كمسودة</button></div>
</form>
@push('scripts')
<script>
(function(){var f=document.querySelector('[data-clauses-form]');if(!f)return;var box=f.querySelector('[data-rows]');
function reindex(){box.querySelectorAll('fieldset').forEach(function(fs,n){fs.querySelectorAll('[name]').forEach(function(i){i.name=i.name.replace(/clauses\[\d+\]/,'clauses['+n+']');});});}
box.addEventListener('click',function(e){if(e.target.matches('[data-del]')&&box.children.length>1){e.target.closest('fieldset').remove();reindex();}});
f.querySelector('[data-add]').addEventListener('click',function(){var r=box.lastElementChild.cloneNode(true);r.querySelectorAll('input:not([type=checkbox]),textarea').forEach(function(i){i.value='';});r.querySelectorAll('input[type=checkbox]').forEach(function(i){i.checked=false;});box.appendChild(r);reindex();});})();
</script>
@endpush
@endsection
