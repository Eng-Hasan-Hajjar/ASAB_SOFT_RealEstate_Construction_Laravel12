@extends('layouts.app')
@php($isReceipt = $type === 'receipt')
@section('title', $isReceipt ? 'سند قبض مباشر' : 'سند صرف جديد')
@section('content')
<div class="page-heading">
 <div><span class="eyebrow">{{ $isReceipt ? 'DIRECT RECEIPT VOUCHER' : 'DISBURSEMENT VOUCHER' }}</span>
  <h1>{{ $isReceipt ? 'سند قبض مباشر' : 'سند صرف جديد' }}</h1>
  <p>{{ $isReceipt ? 'لقبض السعي والتأمين والمبالغ المحصّلة لحساب مالك والرسوم دون استحقاق إيجار أو عقد إلزامي. لقبض الإيجار من المستحقات استخدم «سند قبض سريع».' : 'لكل مصروف مدفوع فعلياً: صيانة، كهرباء، ماء، رواتب… على مستوى الشركة أو العقار أو الوحدة. رد التأمين يُسوّى كالتزام لا كمصروف.' }}</p></div>
 <div class="doc-actions">
  @if($isReceipt)<a class="btn btn-outline" href="{{ route('quick-receipt.index') }}">قبض إيجار من المستحقات</a>@endif
  <a class="btn btn-outline" href="{{ route('vouchers.index') }}">سجل السندات</a>
 </div>
</div>
@if($accounts->isEmpty())
 <div class="v12-empty-account"><strong>لا يوجد حساب مالي نشط</strong><p>أنشئ صندوقاً أو حساباً بنكياً من «الحركات المالية» قبل تسجيل السندات.</p><a class="btn btn-outline" href="{{ route('finance.index') }}#add-financial-account">إضافة حساب</a></div>
@endif
<form class="panel edit-panel" method="POST" action="{{ route('vouchers.store',$type) }}" enctype="multipart/form-data" data-kind-form data-once>
 @csrf
 <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key',$idempotencyKey) }}">
 <div class="panel-head"><h3>بيانات السند</h3><span class="tiny-label">الحد الأدنى: الطرف + التصنيف + المبلغ + الحساب + التاريخ + البيان</span></div>
 <div class="form-grid">
  <div class="form-field"><label for="vKind">{{ $isReceipt ? 'نوع المقبوض' : 'تصنيف الصرف' }} <span class="required">*</span></label>
   <select id="vKind" name="kind" required data-kind-source data-native>
    @foreach($kinds as $key=>$d)<option value="{{ $key }}" @selected(old('kind',$prefill['kind']??'')===$key)>{{ $d[0] }}</option>@endforeach
   </select>
   @foreach($kinds as $key=>$d)@if($d[4])<small class="tiny-label" data-hint-for="{{ $key }}" hidden>{{ $d[4] }}</small>@endif @endforeach
  </div>
  <div class="form-field"><label for="vAmount">المبلغ <span class="required">*</span></label><input id="vAmount" type="number" name="amount" min="0.001" step="0.001" required value="{{ old('amount') }}"></div>
  <div class="form-field"><label for="vDate">التاريخ <span class="required">*</span></label><input id="vDate" type="date" name="voucher_date" required value="{{ old('voucher_date',today()->toDateString()) }}"></div>
  <div class="form-field"><label for="vAccount">{{ $isReceipt ? 'حساب التحصيل' : 'الحساب المصروف منه' }} <span class="required">*</span></label>
   <select id="vAccount" name="financial_account_id" required data-native>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected((int)old('financial_account_id')===$a->id)>{{ $a->name }} ({{ $a->type==='cash'?'صندوق':'بنك' }})</option>@endforeach</select></div>
  <div class="form-field"><label for="vMethod">طريقة الدفع <span class="required">*</span></label>
   <select id="vMethod" name="method" required data-native>@foreach($methods as $code=>$label)<option value="{{ $code }}" @selected(old('method')===$code)>{{ $label }}</option>@endforeach</select></div>
  <div class="form-field"><label for="vRef">مرجع التحويل البنكي / الإيصال (اختياري)</label><input id="vRef" name="reference" maxlength="120" value="{{ old('reference') }}"></div>
  <div class="form-field"><label for="vExternalRef">الرقم المرجعي الخارجي (اختياري)</label><input id="vExternalRef" name="external_ref" maxlength="120" value="{{ old('external_ref') }}" placeholder="رقم سند العميل / المورد أو مرجع الورقة"><small class="tiny-label">يظهر بجانب رقم السند الآلي الذي يُولّد تلقائياً ولا يتغير.</small></div>

  <div class="form-field"><label for="vParty">{{ $isReceipt ? 'الدافع (الاسم)' : 'المستلم (الاسم)' }} <span class="required">*</span></label><input id="vParty" name="party_name" maxlength="160" value="{{ old('party_name',$prefill['party_name']??'') }}" placeholder="{{ $isReceipt ? 'مستأجر / مالك / طرف خارجي' : 'فني / مورد / جهة خدمة' }}"></div>
  <div class="form-field"><label for="vPhone">الجوال</label><input id="vPhone" name="party_phone" maxlength="40" inputmode="tel" value="{{ old('party_phone',$prefill['party_phone']??'') }}"></div>
  <div class="form-field"><label for="vContact">جهة الاتصال المسجلة (اختياري — تملأ الاسم والجوال)</label>
   <select id="vContact" name="contact_id" data-searchable data-contact-autofill data-remote="{{ route('lookup','contacts') }}"><option value="">غير محدد</option>
    @if(!empty($prefill['contact_id']) && ($pc=\App\Models\Contact::where('company_id',$company->id)->find($prefill['contact_id'])))<option value="{{ $pc->id }}" selected>{{ $pc->name }}</option>@endif
   </select>
   <small class="tiny-label" data-kinds="owner_collection,owner_payout" hidden data-keep>إلزامي: المالك صاحب الأمانة.</small></div>

  <div class="form-field"><label for="vProperty">العقار</label>
   <select id="vProperty" name="property_id" data-native><option value="">{{ $isReceipt ? 'غير مرتبط بعقار' : 'عام على مستوى الشركة' }}</option>@foreach($properties as $p)<option value="{{ $p->id }}" @selected((int)old('property_id',$prefill['property_id']??0)===$p->id)>{{ $p->name }}{{ $p->city?' — '.$p->city:'' }}</option>@endforeach</select></div>
  <div class="form-field"><label for="vUnit">الوحدة (اختياري)</label>
   <select id="vUnit" name="unit_id" data-units-of="vProperty" data-native><option value="">{{ $isReceipt ? 'بدون وحدة' : 'الأجزاء المشتركة / العقار كاملاً' }}</option>@foreach($units as $u)<option value="{{ $u->id }}" data-property="{{ $u->property_id }}" @selected((int)old('unit_id',$prefill['unit_id']??0)===$u->id)>{{ $u->code }}</option>@endforeach</select></div>
  <div class="form-field"><label for="vLease">العقد (اختياري)</label>
   <select id="vLease" name="lease_id" data-searchable data-remote="{{ route('lookup','leases') }}"><option value="">بدون عقد</option>
    @if(!empty($prefill['lease_id']) && ($pl=\App\Models\Lease::where('company_id',$company->id)->find($prefill['lease_id'])))<option value="{{ $pl->id }}" selected>{{ $pl->contract_number }}</option>@endif
   </select></div>

  @if($isReceipt)
  <div class="form-field" data-kinds="commission"><label for="vCommission">سجل السعي المستحق (اختياري)</label>
   <select id="vCommission" name="brokerage_commission_id" data-native><option value="">قبض سعي دون سجل استحقاق</option>@foreach($commissions as $cm)<option value="{{ $cm->id }}" @selected((int)old('brokerage_commission_id',$prefill['brokerage_commission_id']??0)===$cm->id)>{{ $cm->number }} — {{ $cm->payer_name }} — {{ $company->money($cm->amount) }}</option>@endforeach</select></div>
  <div class="form-field" data-kinds="security_deposit"><label for="vDeposit">سجل التأمين</label>
   <select id="vDeposit" name="security_deposit_id" data-native><option value="">فتح سجل تأمين جديد بهذا المبلغ (الحفظ لدى الشركة)</option>@foreach($deposits as $dp)<option value="{{ $dp->id }}" @selected((int)old('security_deposit_id',$prefill['security_deposit_id']??0)===$dp->id)>{{ $dp->number }} — {{ $dp->payer_name }} — {{ $company->money($dp->amount) }}</option>@endforeach</select>
   <small class="tiny-label">التأمين التزام قابل للاسترداد ولا يُحسب ضمن إيراد الإيجار.</small></div>
  @else
  <div class="form-field" data-kinds="deposit_refund"><label for="vDeposit2">سجل التأمين المراد رده <span class="required">*</span></label>
   <select id="vDeposit2" name="security_deposit_id" data-native><option value="">اختر</option>@foreach($deposits as $dp)<option value="{{ $dp->id }}" @selected((int)old('security_deposit_id',$prefill['security_deposit_id']??0)===$dp->id)>{{ $dp->number }} — {{ $dp->payer_name }} — المحفوظ {{ $company->money($dp->heldBalance()) }}</option>@endforeach</select></div>
  <div class="form-field"><label for="vTicket">طلب الصيانة (اختياري)</label>
   <select id="vTicket" name="maintenance_ticket_id" data-searchable><option value="">غير مرتبط</option>@foreach($tickets as $t)<option value="{{ $t->id }}" @selected((int)old('maintenance_ticket_id',$prefill['maintenance_ticket_id']??0)===$t->id)>{{ $t->reference ?: '#'.$t->id }} — {{ $t->title }}</option>@endforeach</select></div>
  <div class="form-field"><label for="vWorker">العامل / الموظف (اختياري)</label>
   <select id="vWorker" name="worker_id" data-searchable><option value="">غير محدد</option>@foreach($workers as $w)<option value="{{ $w->id }}" @selected((int)old('worker_id',$prefill['worker_id']??0)===$w->id)>{{ $w->name }} — {{ $w->roleLabel() }}</option>@endforeach</select></div>
  <div class="form-field"><label for="vBearer">من يتحمل التكلفة</label>
   <select id="vBearer" name="cost_bearer" data-native><option value="">الشركة (افتراضي)</option>@foreach(\App\Models\MaintenanceTicket::COST_BEARERS as $k=>$l)<option value="{{ $k }}" @selected(old('cost_bearer')===$k)>{{ $l }}</option>@endforeach</select>
   <small class="tiny-label">لا يُحمّل المستأجر تلقائياً؛ اختر ذلك فقط عند وجود اتفاق أو مستند معتمد.</small></div>
  <div class="form-field" data-kinds="maintenance,electricity,water"><label class="checkbox-line"><input type="checkbox" name="confirm_general" value="1" @checked(old('confirm_general'))> مصروف عام للشركة غير مرتبط بعقار (تأكيد)</label></div>
  @endif

  <div class="form-field wide"><label for="vDesc">البيان / الوصف <span class="required">*</span></label><textarea id="vDesc" name="description" rows="2" required minlength="3" maxlength="2000">{{ old('description') }}</textarea></div>
  <div class="form-field"><label for="vFile">مرفق (صورة الإيصال / PDF)</label><input id="vFile" type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf"><small class="tiny-label">حد أقصى 5 ميغابايت. يُحفظ بشكل خاص للشركة.</small></div>
 </div>
 @if($company->setting('vouchers.approval_threshold'))<p class="soft-note">السندات التي تتجاوز {{ $company->money($company->setting('vouchers.approval_threshold')) }} ويُنشئها غير المدير تُحفظ بانتظار اعتماد المدير، ولا تؤثر في الأرصدة قبل الاعتماد.</p>@endif
 <div class="form-actions"><button class="btn btn-primary" type="submit" @disabled($accounts->isEmpty())>✓ حفظ وطباعة {{ $isReceipt ? 'سند القبض' : 'سند الصرف' }}</button><a class="btn btn-outline" href="{{ route('vouchers.index') }}">إلغاء</a></div>
</form>
@push('scripts')
<script>
document.querySelectorAll('form[data-once]').forEach(function(f){f.addEventListener('submit',function(){var b=f.querySelector('button[type=submit]');if(b){setTimeout(function(){b.disabled=true;b.textContent='جارٍ الحفظ…';},0);}});});
(function(){
 var sel=document.querySelector('[data-contact-autofill]'),party=document.getElementById('vParty'),phone=document.getElementById('vPhone');
 if(!sel||!party||!phone)return;
 var lastName='',lastPhone='';
 sel.addEventListener('change',function(){
  var opt=sel.options[sel.selectedIndex],name=opt&&opt.value?opt.textContent.trim():'',ph=opt?String(opt.dataset.hint||'').trim():'';
  if(party.value===''||party.value===lastName){party.value=name;lastName=name;}
  if(phone.value===''||phone.value===lastPhone){if(ph)phone.value=ph;lastPhone=ph;}
 });
})();
</script>
@endpush
@endsection
