@extends('layouts.app')
@section('title','تسجيل تأمين')
@section('content')
<div class="page-heading"><div><span class="eyebrow">SECURITY DEPOSIT</span><h1>تسجيل تأمين / ضمان قابل للاسترداد</h1><p>حدّد الجهة التي تحتفظ بالتأمين وفق العقد. لا يُفترض أن شركة الإدارة تحتفظ به دائماً. التأمين التزام وليس إيراداً.</p></div><a class="btn btn-outline" href="{{ route('deposits.index') }}">سجل التأمينات</a></div>
<form class="panel edit-panel" method="POST" action="{{ route('deposits.store') }}">@csrf
 <div class="form-grid">
  @include('leasing._links')
  <div class="form-field"><label for="dAmount">المبلغ المتفق عليه <span class="required">*</span></label><input id="dAmount" type="number" step="0.001" min="0.001" name="amount" required value="{{ old('amount',$lease?->deposit>0?$lease->deposit:null) }}"></div>
  <div class="form-field"><label for="dHolder">جهة الحفظ <span class="required">*</span></label><select id="dHolder" name="holder" data-native>@foreach(\App\Models\SecurityDeposit::HOLDERS as $k=>$l)<option value="{{ $k }}" @selected(old('holder')===$k)>{{ $l }}</option>@endforeach</select></div>
  <div class="form-field"><label for="dHolderName">اسم جهة الحفظ (إن لم تكن الشركة)</label><input id="dHolderName" name="holder_name" maxlength="160" value="{{ old('holder_name') }}"></div>
  <div class="form-field"><label for="dExt">مرجع الحفظ الخارجي</label><input id="dExt" name="external_reference" maxlength="190" value="{{ old('external_reference') }}"></div>
  <div class="form-field"><label for="dRef">تاريخ استحقاق الرد</label><input id="dRef" type="date" name="refundable_on" value="{{ old('refundable_on',$lease?->ends_on) }}"></div>
  <div class="form-field wide"><label for="dNotes">ملاحظات</label><textarea id="dNotes" name="notes" rows="2" maxlength="2000">{{ old('notes') }}</textarea></div>
 </div>
 <div class="form-actions"><button class="btn btn-primary" type="submit">حفظ سجل التأمين</button></div>
</form>
@endsection
