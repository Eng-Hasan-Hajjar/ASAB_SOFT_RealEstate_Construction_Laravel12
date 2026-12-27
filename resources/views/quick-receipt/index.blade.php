@extends('layouts.app')
@section('title','سند قبض سريع')
@section('content')
@php
  $company = \App\Support\Workspace::company();
  $methods = \App\Models\QuickReceipt::methodLabels();
  $outstanding = round($invoices->sum('open_balance'), 3);
  $todayTotal = round($today->sum('amount'), 3);
  $issuableTotal = round($issuable->sum('amount'), 3);
  $activeMode = in_array(old('receipt_mode', $receiptMode ?? 'rent'), ['rent','independent'], true) ? old('receipt_mode', $receiptMode ?? 'rent') : 'rent';
@endphp
<div class="page-heading">
  <div>
    <span class="eyebrow">RECEIPT VOUCHER / UNIFIED FORM</span>
    <h1>سند قبض سريع</h1>
    <p>نموذج واحد لقبض الإيجار على استحقاقه أو لقبض مستقل (سعي / تأمين / رسوم / أخرى). يُفتح النموذج مباشرة، ولا يتحول الاستحقاق غير المدفوع إلى سند قبض: السند يُنشأ فقط عند استلام المبلغ فعلياً.</p>
  </div>
  <div class="doc-actions">
    <a class="btn btn-outline" href="{{ route('vouchers.index') }}">عرض السندات المحفوظة</a>
    <a class="btn btn-outline" href="{{ route('invoices.index') }}">المستحقات الإيجارية</a>
    <a class="btn btn-outline" href="{{ route('handover.index') }}">التسليم المالي للمحاسب</a>
  </div>
</div>

@if($errors->any())
  <div class="flash danger" role="alert"><ul style="margin:0;padding-right:18px">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<div class="v11-qr-grid">
<section class="panel v11-qr-main">
  <form method="GET" action="{{ route('quick-receipt.index') }}" class="v11-qr-search" role="search" style="padding-bottom:10px;border-bottom:1px dashed var(--ops-outline,#d9e3ee);margin-bottom:10px">
    <label class="field-label" for="qrQuickSearch">بحث سريع عن مستأجر لعرض استحقاقاته (اختياري)</label>
    <div class="v11-qr-search-row">
      <input id="qrQuickSearch" type="search" name="q" value="{{ $term }}" maxlength="100" placeholder="الاسم أو الجوال أو رقم العقد أو الوحدة…">
      <button class="btn btn-outline" type="submit">بحث</button>
      @if($contact)<a class="btn btn-link" href="{{ route('quick-receipt.index') }}">مسح الاختيار</a>@endif
    </div>
  </form>
  @if($term !== '' && !$contact)
    <div class="simple-list v11-qr-results" style="margin-bottom:12px">
      @forelse($results as $row)
        <a class="company-row" href="{{ route('quick-receipt.index',['contact'=>$row->id]) }}"><span class="list-avatar">{{ mb_substr($row->name,0,1) }}</span><div><strong>{{ $row->name }}</strong><small dir="ltr">{{ $row->phone }}</small></div></a>
      @empty
        <div class="empty-small">لا توجد نتائج مطابقة لـ «{{ $term }}» — يمكنك إدخال اسم الدافع يدوياً في سند قبض مستقل بالأسفل.</div>
      @endforelse
    </div>
  @endif

  <form method="POST" action="{{ route('quick-receipt.store') }}" class="v11-qr-form" data-qr-form>
    @csrf
    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">

    <fieldset class="form-field wide" style="border:0;padding:0;margin:0 0 14px">
      <legend class="field-label" style="margin-bottom:8px">نوع السند *</legend>
      <div style="display:flex;gap:18px;flex-wrap:wrap">
        <label class="v11-switch"><input type="radio" name="receipt_mode" value="rent" data-qr-mode @checked($activeMode==='rent')><span><b>سند قبض إيجار</b><small>مرتبط بالمستأجر واستحقاقات الإيجار أو عقدها</small></span></label>
        <label class="v11-switch"><input type="radio" name="receipt_mode" value="independent" data-qr-mode @checked($activeMode==='independent')><span><b>سند قبض مستقل</b><small>سعي / تأمين / رسوم / مبلغ غير إيجاري</small></span></label>
      </div>
    </fieldset>

    <div class="v11-qr-fields" style="margin-top:0">
      <div>
        <label class="field-label" for="qrPayerContact">الدافع (جهة اتصال) <span class="qr-rent-only">*</span></label>
        <select id="qrPayerContact" name="contact_id" data-searchable data-remote="{{ route('quick-receipt.search') }}" data-placeholder="ابحث بالاسم أو الجوال أو العقد…">
          <option value="">— اختر الدافع أو اكتبه يدوياً —</option>
          @if($contact)<option value="{{ $contact->id }}" selected>{{ $contact->name }}{{ $contact->phone ? ' — '.$contact->phone : '' }}</option>@endif
          @if(old('contact_id') && (!$contact || (int)old('contact_id') !== (int)$contact->id))<option value="{{ old('contact_id') }}" selected>محدد (#{{ old('contact_id') }})</option>@endif
        </select>
      </div>
      <div>
        <label class="field-label" for="qrPartyName">اسم الدافع (للسند المستقل إن لم يُختر من القائمة)</label>
        <input id="qrPartyName" name="party_name" maxlength="160" value="{{ old('party_name', $contact?->name) }}" placeholder="اسم الدافع الكامل">
      </div>
      <div>
        <label class="field-label" for="qrPartyPhone">جوال الدافع (اختياري)</label>
        <input id="qrPartyPhone" name="party_phone" maxlength="40" dir="ltr" value="{{ old('party_phone', $contact?->phone) }}">
      </div>

      <div class="qr-lease-wrap">
        <label class="field-label" for="qrLease">العقد / الاستحقاق المرتبط</label>
        <select id="qrLease" name="lease_id" data-lease-select data-native>
          <option value="">كل عقود الدافع (أقدم استحقاق أولاً)</option>
          @foreach($leases as $lease)<option value="{{ $lease->id }}" @selected((int) old('lease_id', $selectedLeaseId) === (int) $lease->id)>{{ $lease->contract_number }} — {{ $lease->unit?->property?->name }} / {{ $lease->unit?->code }}</option>@endforeach
        </select>
      </div>

      <div>
        <label class="field-label" for="qrProp">العقار (حسب الحالة)</label>
        <select id="qrProp" name="property_id" data-native>
          <option value="">— غير محدد / يُشتق من العقد —</option>
          @foreach($properties as $p)<option value="{{ $p->id }}" @selected((int) old('property_id')===(int)$p->id)>{{ $p->name }}{{ $p->city ? ' — '.$p->city : '' }}</option>@endforeach
        </select>
      </div>
      <div>
        <label class="field-label" for="qrUnit">الوحدة (عند الاقتضاء)</label>
        <select id="qrUnit" name="unit_id" data-unit-select data-native>
          <option value="">— بدون وحدة / أجزاء مشتركة —</option>
          @foreach($units as $u)<option value="{{ $u->id }}" data-property="{{ $u->property_id }}" @selected((int) old('unit_id')===(int)$u->id)>{{ $u->code }}</option>@endforeach
        </select>
      </div>

      <div>
        <label class="field-label" for="qrAmount">المبلغ المستلم *</label>
        <input id="qrAmount" name="amount" type="number" inputmode="decimal" step="0.001" min="0.001" max="{{ $outstanding>0 ? $outstanding : '999999999999.999' }}" value="{{ old('amount', $outstanding>0 ? $outstanding : ($issuable->first()->amount ?? '')) }}" required dir="ltr" data-qr-amount data-total="{{ $outstanding }}">
      </div>
      <div>
        <label class="field-label" for="qrDate">تاريخ الدفع الفعلي *</label>
        <input id="qrDate" name="paid_on" type="date" dir="ltr" value="{{ old('paid_on', today()->toDateString()) }}" required>
        <small class="tiny-label" dir="ltr">YYYY-MM-DD</small>
      </div>
      <div>
        <label class="field-label" for="qrCovFrom">بداية تغطية الإيجار (اختياري)</label>
        <input id="qrCovFrom" name="coverage_from" type="date" dir="ltr" value="{{ old('coverage_from') }}">
        <small class="tiny-label">لا تُغيّر تاريخ القبض الفعلي</small>
      </div>
      <div>
        <label class="field-label" for="qrCovTo">نهاية تغطية الإيجار (اختياري)</label>
        <input id="qrCovTo" name="coverage_to" type="date" dir="ltr" value="{{ old('coverage_to') }}">
        <small class="tiny-label" dir="ltr">YYYY-MM-DD</small>
      </div>
      <div>
        <label class="field-label" for="qrMethod">طريقة الدفع *</label>
        <select id="qrMethod" name="method" required data-qr-method data-native>
          @foreach(\App\Support\PaymentMethods::active($company->id) as $m)<option value="{{ $m->code }}" data-account="{{ $m->account_type }}" @selected(old('method','cash')===$m->code)>{{ $m->name }}</option>@endforeach
        </select>
      </div>
      <div>
        <label class="field-label" for="qrAccount">الصندوق / البنك المعتمد *</label>
        <select id="qrAccount" name="financial_account_id" required data-qr-account data-native>
          <option value="">— اختر الحساب —</option>
          @foreach($accounts as $acc)<option value="{{ $acc->id }}" data-type="{{ $acc->type }}" @selected((int) old('financial_account_id')===$acc->id)>{{ $acc->name }} · {{ $acc->type==='cash'?'صندوق':'بنك' }}</option>@endforeach
        </select>
        @if($accounts->isEmpty())<small class="tiny-label">لا توجد حسابات مالية نشطة — أضفها من <a href="{{ route('finance.index') }}">الصندوق والبنوك</a>.</small>@endif
      </div>
      <div>
        <label class="field-label" for="qrRef">مرجع السند / العملية</label>
        <input id="qrRef" name="reference" maxlength="120" value="{{ old('reference') }}" placeholder="رقم التحويل أو مرجع الإيصال (رقم السند الآلي يُولّد تلقائياً)">
      </div>
      <div>
        <label class="field-label" for="qrExternalRef">المرجع الخارجي (اختياري)</label>
        <input id="qrExternalRef" name="external_ref" maxlength="120" value="{{ old('external_ref') }}" placeholder="رقم إيصال المستأجر أو مرجع دفتر خارجي">
      </div>
      <div class="v11-span-2" style="grid-column:1/-1">
        <label class="field-label" for="qrNotes">الوصف / البيان <span class="qr-ind-only" data-ind-hint>*</span></label>
        <input id="qrNotes" name="notes" maxlength="1000" value="{{ old('notes') }}" placeholder="مثال: سداد إيجار شهر ديسمبر، أو سعي عقار الوحدة 101">
      </div>
    </div>

    <div class="qr-rent-fields" data-dues-panel>
      <h3 class="v11-qr-h">الاستحقاقات الإيجارية المفتوحة</h3>
      @if(!$contact)
        <p class="tiny-label" data-dues-empty-hint>اختر الدافع أعلاه لعرض استحقاقاته المفتوحة، أو اختر عقداً، أو فعّل إصدار المستحق الحالّ من جدول العقد.</p>
      @endif
      <div data-dues-table-wrap @if(!$contact) hidden @endif>
        <div class="table-scroll"><table class="data-table v11-qr-invoices">
          <thead><tr><th scope="col"><span class="sr-only">اختيار</span></th><th>الاستحقاق / مرجعه</th><th>العقد / الوحدة</th><th>تاريخ الاستحقاق</th><th>القيمة</th><th>المتبقي</th></tr></thead>
          <tbody data-dues-body>
          @foreach($invoices as $inv)
            <tr class="{{ $inv->due_on < today()->toDateString() ? 'is-overdue' : '' }}">
              <td><input type="checkbox" name="invoice_ids[]" value="{{ $inv->id }}" data-balance="{{ $inv->open_balance }}" aria-label="اختيار استحقاق {{ $inv->number }}" @checked(in_array($inv->id, array_map('intval', (array) old('invoice_ids', []))))></td>
              <td><a href="{{ route('invoices.show',$inv->id) }}">{{ $inv->number }}</a></td>
              <td>{{ $inv->lease?->contract_number ?? '—' }}{{ $inv->lease?->unit ? ' / '.$inv->lease->unit->code : '' }}</td>
              <td dir="ltr">{{ $inv->due_on }}@if($inv->due_on < today()->toDateString()) <span class="status-badge badge-occupied">متأخرة</span>@endif</td>
              <td>{{ $company->money($inv->amount) }}</td>
              <td><b>{{ $company->money($inv->open_balance) }}</b></td>
            </tr>
          @endforeach
          </tbody>
        </table></div>
      </div>
      @if($contact && $invoices->isEmpty() && $issuable->isEmpty())
        <div class="empty-state" data-dues-empty-state><strong>لا توجد استحقاقات صادرة ولا أقساط حالّة في جدول العقد</strong><p>يمكنك تحويل المبلغ إلى قبض مستقل إن كان تأميناً أو سعياً، أو توليد جدول الدفعات من صفحة العقد.</p></div>
      @endif

      <div class="soft-note v13-issuable" @if($issuable->isEmpty()) hidden @endif data-issue-wrap>
        <label class="v11-switch"><input type="checkbox" name="issue_dues" value="1" data-qr-issue data-extra="{{ $issuableTotal }}" @checked(old('issue_dues', $invoices->isEmpty() && $issuable->isNotEmpty()))><span><b>إصدار المستحق من جدول العقد تلقائياً عند الحاجة</b><small>دون إصدار مطالبة مالية يدوياً: تُصدر الأقساط الحالّة بالترتيب حتى تغطي المبلغ، مرة واحدة فقط لكل قسط.</small></span></label>
        <ul class="tiny-label" data-issuable-list>@foreach($issuable as $inst)<li>{{ $inst->lease?->contract_number }} — قسط {{ $inst->sequence }} — يستحق {{ $inst->due_on->format('Y-m-d') }} — {{ $company->money($inst->amount) }}</li>@endforeach</ul>
      </div>
      <label class="v11-switch" data-oldest-wrap @if($invoices->count() <= 1) style="display:none" @endif><input type="checkbox" name="allocate_oldest" value="1" data-qr-oldest @checked(old('allocate_oldest'))><span><b>التوزيع على الأقدم استحقاقاً</b><small>للمستأجر أكثر من استحقاق إيجار مفتوح: حدّد الاستحقاقات بالأسفل، أو فعّل هذا الخيار صراحةً.</small></span></label>
    </div>

    <div class="qr-ind-fields" data-ind-panel @if($activeMode!=='independent') hidden @endif>
      <h3 class="v11-qr-h">بيانات القبض المستقل (سعي / تأمين / رسوم)</h3>
      <div class="form-grid">
        <div class="form-field"><label class="field-label" for="qrKind">نوع المقبوض / التصنيف *</label>
          <select id="qrKind" name="kind" data-native>
            @foreach($receiptKinds as $k=>$meta)<option value="{{ $k }}" @selected(old('kind')===$k)>{{ $meta[0] }}</option>@endforeach
          </select>
          <small class="tiny-label">التأمين يُسجَّل كالتزام قابل للاسترداد لا كإيراد، ومبلغ الأمانة لحساب المالك لا يدخل في إيراد الشركة.</small>
        </div>
        <div class="form-field"><label class="field-label" for="qrDesc2">ملاحظة توضيحية</label>
          <small class="tiny-label">يُحفظ «الوصف / البيان» أعلاه كنص السند، ويُربط المبلغ بالحساب المالي المختار مباشرة دون إنشاء استحقاق إيجار.</small>
        </div>
      </div>
    </div>

    <div class="v11-qr-submit">
      <button class="btn btn-primary" type="submit" name="form_action" value="save" data-qr-submit>حفظ</button>
      <button class="btn btn-mint" type="submit" name="form_action" value="save_print" data-qr-submit>حفظ وطباعة</button>
      <a class="btn btn-outline" href="{{ route('vouchers.index') }}">عرض السندات المحفوظة</a>
      <span class="tiny-label">يُمنع التكرار بمفتاح إرسال فريد وقفل قاعدة البيانات، ويُعاد فتح السند المحفوظ بعد الحفظ.</span>
    </div>
  </form>
</section>

<aside class="panel v11-qr-today" aria-labelledby="qrTodayTitle">
  <div class="panel-head"><h3 id="qrTodayTitle">تحصيلات اليوم</h3><span class="tiny-label" dir="ltr">{{ today()->format('Y-m-d') }}</span></div>
  <div class="v11-qr-today-total"><span>{{ $today->count() }} عملية</span><b>{{ $company->money($todayTotal) }}</b></div>
  <ul class="v11-qr-today-list">
    @forelse($today as $p)
      <li>
        <div><strong>{{ $p->invoice?->contact?->name ?? '—' }}</strong>@if($p->reverses_payment_id) <span class="v11-voided">عكس</span>@elseif($p->quickReceipt?->isVoided()) <span class="v11-voided">ملغى</span>@endif
          <small>{{ $p->invoice?->number }} · {{ $methods[$p->method] ?? $p->method }}{{ $p->ledgerEntry?->account ? ' · '.$p->ledgerEntry->account->name : '' }}</small></div>
        <div class="v11-qr-today-amt"><b>{{ $company->money($p->amount) }}</b>
          @if($p->quickReceipt)<a href="{{ route('quick-receipt.show',$p->quick_receipt_id) }}" target="_blank" rel="noopener">{{ $p->quickReceipt->number }}</a>
          @else<a href="{{ route('documents.receipt',$p->id) }}" target="_blank" rel="noopener">سند قبض</a>@endif
        </div>
      </li>
    @empty
      <li class="empty-small">لم تُسجّل تحصيلات اليوم بعد.</li>
    @endforelse
  </ul>
</aside>
</div>
@endsection

@push('scripts')
<script>
(function () {
  'use strict';
  var form = document.querySelector('[data-qr-form]');
  if (!form) return;
  var amount = form.querySelector('[data-qr-amount]');
  var duesBody = form.querySelector('[data-dues-body]');
  var duesWrap = form.querySelector('[data-dues-table-wrap]');
  var issueBox = form.querySelector('[data-qr-issue]');
  var issueWrap = form.querySelector('[data-issue-wrap]');
  var oldestWrap = form.querySelector('[data-oldest-wrap]');
  var contactSel = document.getElementById('qrPayerContact');
  var leaseSel = form.querySelector('[data-lease-select]');
  var propSel = document.getElementById('qrProp');
  var unitSel = form.querySelector('[data-unit-select]');
  var partyName = document.getElementById('qrPartyName');
  var notes = document.getElementById('qrNotes');
  var modeRadios = form.querySelectorAll('[data-qr-mode]');
  var moneyFmt = new Intl.NumberFormat('en-US', {minimumFractionDigits: 3, maximumFractionDigits: 3});

  function currentMode() {
    var r = form.querySelector('input[name="receipt_mode"]:checked');
    return r ? r.value : 'rent';
  }
  function applyMode() {
    var mode = currentMode();
    var rentEls = form.querySelectorAll('.qr-rent-fields');
    rentEls.forEach(function (el) {
      el.hidden = (mode !== 'rent');
      el.querySelectorAll('input,select,textarea').forEach(function (inp) { inp.disabled = (mode !== 'rent'); });
    });
    var ind = form.querySelector('[data-ind-panel]');
    if (ind) {
      ind.hidden = (mode !== 'independent');
      ind.querySelectorAll('select,input').forEach(function (inp) { inp.disabled = (mode !== 'independent'); });
    }
    if (notes) notes.required = (mode === 'independent');
    var indHint = form.querySelector('[data-ind-hint]');
    if (indHint) indHint.hidden = (mode !== 'independent');
    if (partyName) partyName.required = (mode === 'independent' && !contactSel.value);
  }
  modeRadios.forEach(function (r) { r.addEventListener('change', applyMode); });

  function syncAccounts() {
    var method = form.querySelector('[data-qr-method]'), account = form.querySelector('[data-qr-account]');
    if (!method || !account) return;
    var opt = method.options[method.selectedIndex];
    var need = opt && opt.dataset.account !== 'any' ? opt.dataset.account : '';
    var firstMatch = null;
    Array.prototype.forEach.call(account.options, function (o) {
      if (!o.value) return;
      var ok = !need || o.dataset.type === need;
      o.hidden = !ok; o.disabled = !ok;
      if (ok && !firstMatch) firstMatch = o;
    });
    var cur = account.options[account.selectedIndex];
    if ((!cur || !cur.value || cur.disabled) && firstMatch) account.value = firstMatch.value;
  }
  var methodSel = form.querySelector('[data-qr-method]');
  if (methodSel) methodSel.addEventListener('change', syncAccounts);

  function syncUnits() {
    if (!propSel || !unitSel) return;
    var pid = propSel.value;
    Array.prototype.forEach.call(unitSel.options, function (o) {
      if (!o.value) return;
      var ok = !pid || o.dataset.property === pid;
      o.hidden = !ok;
      if (!ok && unitSel.value === o.value) unitSel.value = '';
    });
  }
  if (propSel) propSel.addEventListener('change', syncUnits);

  function bindBoxes() {
    var boxes = form.querySelectorAll('input[name="invoice_ids[]"]');
    boxes.forEach(function (b) { b.addEventListener('change', recompute); });
    return boxes;
  }
  function recompute() {
    if (!amount) return;
    var boxes = form.querySelectorAll('input[name="invoice_ids[]"]');
    var sum = 0, any = false;
    boxes.forEach(function (b) { if (b.checked) { any = true; sum += parseFloat(b.dataset.balance || '0'); } });
    var extra = issueBox && issueBox.checked && !issueBox.disabled ? parseFloat(issueBox.dataset.extra || '0') : 0;
    var cap = any ? sum : (parseFloat(amount.dataset.total || '0') + extra);
    amount.max = cap > 0 ? cap.toFixed(3) : '999999999999.999';
  }
  if (issueBox) issueBox.addEventListener('change', recompute);

  function loadDues() {
    var cid = contactSel ? contactSel.value : '';
    if (!cid) {
      if (duesWrap) duesWrap.hidden = true;
      amount.dataset.total = '0';
      return;
    }
    var url = @json(route('quick-receipt.open-dues')) + '?contact_id=' + encodeURIComponent(cid) + (leaseSel && leaseSel.value ? '&lease_id=' + encodeURIComponent(leaseSel.value) : '');
    fetch(url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
      if (!d) return;
      if (leaseSel) {
        var curL = leaseSel.value;
        leaseSel.innerHTML = '<option value="">كل عقود الدافع (أقدم استحقاق أولاً)</option>';
        (d.leases || []).forEach(function (l) {
          var o = document.createElement('option'); o.value = l.id; o.textContent = l.label;
          if (curL && String(curL) === String(l.id)) o.selected = true;
          leaseSel.appendChild(o);
        });
      }
      if (duesBody) {
        duesBody.innerHTML = '';
        (d.invoices || []).forEach(function (inv) {
          var tr = document.createElement('tr');
          if (inv.overdue) tr.className = 'is-overdue';
          var td1 = document.createElement('td');
          var cb = document.createElement('input'); cb.type = 'checkbox'; cb.name = 'invoice_ids[]'; cb.value = inv.id; cb.dataset.balance = inv.open_balance; cb.setAttribute('aria-label', 'اختيار استحقاق ' + inv.number);
          td1.appendChild(cb); tr.appendChild(td1);
          var td2 = document.createElement('td'); td2.textContent = inv.number; tr.appendChild(td2);
          var td3 = document.createElement('td'); td3.textContent = inv.label; tr.appendChild(td3);
          var td4 = document.createElement('td'); td4.dir = 'ltr'; td4.textContent = inv.due_on; tr.appendChild(td4);
          var td5 = document.createElement('td'); td5.textContent = moneyFmt.format(inv.amount); tr.appendChild(td5);
          var td6 = document.createElement('td'); var b = document.createElement('b'); b.textContent = moneyFmt.format(inv.open_balance); td6.appendChild(b); tr.appendChild(td6);
          duesBody.appendChild(tr);
        });
      }
      var hasInv = (d.invoices || []).length > 0;
      if (duesWrap) duesWrap.hidden = !hasInv;
      amount.dataset.total = String(d.outstanding || 0);
      if (!amount.value || parseFloat(amount.value) === 0) amount.value = hasInv ? Number(d.outstanding).toFixed(3) : '';
      if (issueWrap) {
        issueWrap.hidden = (d.issuable || []).length === 0;
        issueBox.dataset.extra = String(d.issuable_total || 0);
        if (!hasInv && (d.issuable || []).length) issueBox.checked = true;
      }
      if (oldestWrap) oldestWrap.style.display = (d.invoices || []).length > 1 ? '' : 'none';
      bindBoxes();
      recompute();
    }).catch(function () {});
  }

  if (contactSel) contactSel.addEventListener('change', function () {
    var opt = contactSel.options[contactSel.selectedIndex];
    if (opt && contactSel.value && partyName && !partyName.value) partyName.value = opt.textContent.split(' — ')[0].trim();
    loadDues();
    applyMode();
  });
  if (leaseSel) leaseSel.addEventListener('change', function () { loadDues(); });
  form.addEventListener('submit', function (ev) {
    if (form.dataset.submitting === '1') { ev.preventDefault(); return; }
    form.dataset.submitting = '1';
    applyMode();
    setTimeout(function () {
    setTimeout(function () {
      form.querySelectorAll('[data-qr-submit]').forEach(function (b) { b.disabled = true; });
    }, 0);
  });

  applyMode();
  syncAccounts();
  syncUnits();
})();
</script>
@endpush
