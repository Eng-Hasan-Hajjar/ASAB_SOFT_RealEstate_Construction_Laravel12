@extends('layouts.app')
@section('title',$record->exists ? 'قالب طباعة: '.$record->name : 'قالب طباعة جديد')
@section('content')
@php($fields = array_replace(\App\Models\PrintTemplate::defaultFields(), $record->fields ?? []))
<div class="page-heading">
  <div><span class="eyebrow">PRE-PRINTED RECEIPT TEMPLATE</span><h1>{{ $record->exists ? $record->name : 'قالب طباعة جديد' }}</h1>
  <p>المسافات بالمليمتر من الزاوية العليا اليمنى للورقة. اطبع صفحة المعايرة على ورقة بيضاء وطابقها مع النموذج المطبوع.</p></div>
  <div class="doc-actions">
    @if($record->exists)<a class="btn btn-outline" target="_blank" href="{{ route('print-templates.calibrate',$record->id) }}">🖨 صفحة المعايرة</a>@endif
    <a class="btn btn-outline" href="{{ route('settings.index',['tab'=>'printing']) }}">القوالب</a>
  </div>
</div>
<section class="panel">
<form method="POST" action="{{ $record->exists ? route('print-templates.update',$record->id) : route('print-templates.store') }}" data-tpl-form>
  @csrf @if($record->exists) @method('PUT') @endif
  <div class="v11-qr-fields">
    <div><label class="field-label" for="tName">اسم القالب *</label><input id="tName" name="name" required maxlength="100" value="{{ old('name',$record->name) }}"></div>
    <div><label class="field-label" for="tPreset">مقاس جاهز</label><select id="tPreset" data-native data-preset><option value="">مخصص</option><option value="210x148">A5 أفقي 210×148</option><option value="148x210">A5 عمودي 148×210</option><option value="210x297">A4 210×297</option><option value="241x140">ورق مستمر 9.5×5.5 إنش</option><option value="241x279">ورق مستمر 9.5×11 إنش</option></select></div>
    <div><label class="field-label" for="tW">عرض الورقة (mm) *</label><input id="tW" type="number" step="0.1" name="paper_width_mm" required value="{{ old('paper_width_mm',$record->paper_width_mm) }}" data-w></div>
    <div><label class="field-label" for="tH">ارتفاع الورقة (mm) *</label><input id="tH" type="number" step="0.1" name="paper_height_mm" required value="{{ old('paper_height_mm',$record->paper_height_mm) }}" data-h></div>
    <div><label class="field-label" for="tOx">إزاحة أفقية عامة (mm)</label><input id="tOx" type="number" step="0.1" name="offset_x_mm" required value="{{ old('offset_x_mm',$record->offset_x_mm) }}"></div>
    <div><label class="field-label" for="tOy">إزاحة رأسية عامة (mm)</label><input id="tOy" type="number" step="0.1" name="offset_y_mm" required value="{{ old('offset_y_mm',$record->offset_y_mm) }}"></div>
    <div><label class="field-label" for="tF">حجم الخط (pt)</label><input id="tF" type="number" step="0.5" name="font_size_pt" required value="{{ old('font_size_pt',$record->font_size_pt) }}"></div>
    <div><label class="v11-switch"><input type="checkbox" name="is_default" value="1" @checked(old('is_default',$record->is_default))><span><b>القالب الافتراضي</b></span></label></div>
  </div>
  <h3 class="v11-qr-h">مواضع الحقول</h3>
  <div class="table-scroll"><table class="data-table">
    <thead><tr><th>طباعة</th><th>الحقل</th><th>من اليمين X</th><th>من الأعلى Y</th><th>العرض</th></tr></thead>
    <tbody>
    @foreach($labels as $k=>$label)
      <tr>
        <td><input type="checkbox" name="fields[{{ $k }}][on]" value="1" @checked($fields[$k]['on'] ?? false) aria-label="طباعة {{ $label }}"></td>
        <td>{{ $label }}</td>
        @foreach(['x','y','w'] as $a)<td><input type="number" step="0.5" name="fields[{{ $k }}][{{ $a }}]" value="{{ $fields[$k][$a] }}" required style="width:90px" aria-label="{{ $label }} {{ $a }}"></td>@endforeach
      </tr>
    @endforeach
    </tbody>
  </table></div>
  <div class="v11-qr-submit"><button class="btn btn-primary" type="submit">حفظ القالب</button></div>
</form>
@if($record->exists)
  <form method="POST" action="{{ route('print-templates.destroy',$record->id) }}" class="js-confirm" data-confirm="حذف القالب؟" style="margin-top:12px">@csrf @method('DELETE')<button class="btn btn-outline" type="submit">حذف القالب</button></form>
@endif
<div class="flash" style="margin-top:16px"><b>الطابعات النقطية (Dot Matrix):</b> المتصفح يرسل الصفحة كرسومات عبر تعريف الطابعة. اضبط في تعريف الطابعة مقاس ورق مخصصاً مطابقاً للقالب، واختر في نافذة الطباعة «المقاس الفعلي/100%» وألغِ رؤوس الصفحة وتذييلها وهوامشها. الطباعة النصية الخام (ESC/P) غير مدعومة من المتصفح؛ إن احتجتموها فتتطلب برنامج طباعة محلياً.</div>
</section>
@push('scripts')
<script>
(function(){var p=document.querySelector('[data-preset]');if(!p)return;p.addEventListener('change',function(){if(!p.value)return;var v=p.value.split('x');document.querySelector('[data-w]').value=v[0];document.querySelector('[data-h]').value=v[1];});})();
</script>
@endpush
@endsection
