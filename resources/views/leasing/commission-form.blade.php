@extends('layouts.app')
@section('title','تسجيل سعي / عمولة')
@section('content')
<div class="page-heading"><div><span class="eyebrow">BROKERAGE COMMISSION</span><h1>تسجيل استحقاق سعي</h1><p>السعي منفصل عن قيمة عقد الإيجار وعن التأمين. المبلغ أو النسبة والطرف الملزم يُحددان حسب الاتفاق الموثق؛ لا توجد نسبة ثابتة مفروضة.</p></div><a class="btn btn-outline" href="{{ route('commissions.index') }}">سجل العمولات</a></div>
<form class="panel edit-panel" method="POST" action="{{ route('commissions.store') }}">@csrf
 <div class="form-grid">
  @include('leasing._links')
  <div class="form-field"><label for="cRole">الطرف الملزم بالدفع <span class="required">*</span></label><select id="cRole" name="payer_role" data-native>@foreach(\App\Models\BrokerageCommission::PAYER_ROLES as $k=>$l)<option value="{{ $k }}" @selected(old('payer_role')===$k)>{{ $l }}</option>@endforeach</select></div>
  <div class="form-field"><label for="cBasis">أساس الاحتساب <span class="required">*</span></label><select id="cBasis" name="basis" data-native><option value="fixed" @selected(old('basis')!=='percent')>مبلغ محدد</option><option value="percent" @selected(old('basis')==='percent')>نسبة من مبلغ أساس</option></select></div>
  <div class="form-field"><label for="cAmount">المبلغ (عند المبلغ المحدد)</label><input id="cAmount" type="number" step="0.001" min="0.001" name="amount" value="{{ old('amount') }}"></div>
  <div class="form-field"><label for="cPercent">النسبة % (عند النسبة)</label><input id="cPercent" type="number" step="0.001" min="0.001" max="100" name="percent" value="{{ old('percent') }}"></div>
  <div class="form-field"><label for="cBase">المبلغ الأساس (عند النسبة)</label><input id="cBase" type="number" step="0.001" min="0.001" name="base_amount" value="{{ old('base_amount') }}"></div>
  <div class="form-field"><label for="cDue">تاريخ الاستحقاق</label><input id="cDue" type="date" name="due_on" value="{{ old('due_on',today()->toDateString()) }}"></div>
  <div class="form-field"><label for="cRef">مرجع الاتفاق / المستند</label><input id="cRef" name="agreement_reference" maxlength="190" value="{{ old('agreement_reference') }}"></div>
  <div class="form-field wide"><label for="cNotes">ملاحظات</label><textarea id="cNotes" name="notes" rows="2" maxlength="2000">{{ old('notes') }}</textarea></div>
 </div>
 <div class="form-actions"><button class="btn btn-primary" type="submit">حفظ الاستحقاق</button></div>
</form>
@endsection
