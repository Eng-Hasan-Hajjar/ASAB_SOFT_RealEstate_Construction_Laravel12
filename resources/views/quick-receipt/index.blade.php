@extends('layouts.app')
@section('title','سند قبض سريع')
@section('content')
@php
  $company = \App\Support\Workspace::company();
  $methods = \App\Models\QuickReceipt::methodLabels();
  $outstanding = round($invoices->sum('open_balance'), 3);
  $todayTotal = round($today->sum('amount'), 3);
  $issuableTotal = round($issuable->sum('amount'), 3);
@endphp
<div class="page-heading">
  <div>
    <span class="eyebrow">ASAB FINANCE / QUICK RECEIPT</span>
    <h1>سند قبض سريع</h1>
    <p>قبض الإيجار: ابحث عن المستأجر بالاسم أو الجوال أو رقم العقد أو رمز الوحدة، ثم سجّل المبلغ. يُوزَّع على المستحقات الإيجارية — ويُصدر المستحق من جدول العقد تلقائياً عند الحاجة — ويُقيَّد في الصندوق أو البنك في عملية واحدة.</p>
  </div>
  <div class="doc-actions"><a class="btn btn-outline" href="{{ route('vouchers.create','receipt') }}">قبض سعي / تأمين / غير إيجار</a><a class="btn btn-outline" href="{{ route('invoices.index') }}">المستحقات الإيجارية</a></div>
</div>

<div class="v11-qr-grid">
<section class="panel v11-qr-main">
  <form method="GET" action="{{ route('quick-receipt.index') }}" class="v11-qr-search" role="search" data-qr-search>
    <label class="field-label" for="qrTenant">المستأجر</label>
    <div class="v11-qr-search-row">
      <select id="qrTenant" name="contact" data-searchable data-remote="{{ route('quick-receipt.search') }}" data-autosubmit
              data-placeholder="ابحث بالاسم أو الجوال أو رقم العقد أو الوحدة…" aria-describedby="qrTenantHelp">
        <option value="">— اختر المستأجر —</option>
        @if($contact)<option value="{{ $contact->id }}" selected>{{ $contact->name }}{{ $contact->phone ? ' — '.$contact->phone : '' }}</option>@endif
      </select>
      <noscript><input type="search" name="q" value="{{ $term }}" maxlength="100" placeholder="الاسم أو الجوال أو رقم العقد أو الوحدة"></noscript>
      <button class="btn btn-primary" type="submit">عرض</button>
      @if($contact)<a class="btn btn-outline" href="{{ route('quick-receipt.index') }}">مسح / مستأجر آخر</a>@endif
    </div>
    <small id="qrTenantHelp" class="tiny-label">يعمل البحث بالعربية والإنجليزية، ويتجاهل الهمزات والتشكيل.</small>
  </form>

  @if($term !== '' && !$contact)
    <div class="simple-list v11-qr-results">
      @forelse($results as $row)
        <a class="company-row" href="{{ route('quick-receipt.index',['contact'=>$row->id]) }}"><span class="list-avatar">{{ mb_substr($row->name,0,1) }}</span><div><strong>{{ $row->name }}</strong><small dir="ltr">{{ $row->phone }}</small></div></a>
      @empty
        <div class="empty-small">لا توجد نتائج مطابقة لـ «{{ $term }}».</div>
      @endforelse
    </div>
  @endif

  @if($contact)
    <div class="v11-qr-tenant">
      <div class="v11-qr-tenant-head">
        <span class="list-avatar">{{ mb_substr($contact->name,0,1) }}</span>
        <div><strong>{{ $contact->name }}</strong><small dir="ltr">{{ $contact->phone ?: '—' }}</small></div>
        <div class="v11-qr-due"><span>المستحق</span><b>{{ $company->money($outstanding) }}</b></div>
      </div>
      @if($leases->isNotEmpty())
        <ul class="v11-qr-leases">
          @foreach($leases as $lease)
            <li class="{{ $lease->effective_status==='active'?'is-active':'' }}">
              <b>{{ $lease->contract_number }}</b>
              <span>{{ $lease->unit?->property?->name }} / {{ $lease->unit?->code }}</span>
              <span>{{ $lease->starts_on }} ← {{ $lease->ends_on }}</span>
              <span class="status-badge {{ $lease->effective_status==='active'?'badge-available':'badge-inactive' }}">{{ $lease->effective_status==='active'?'نشط':'غير نشط' }}</span>
            </li>
          @endforeach
        </ul>
      @else
        <p class="tiny-label">لا يوجد عقد مسجل لهذا العميل.</p>
      @endif
    </div>

    @if($leases->count() > 1)
    <form method="GET" action="{{ route('quick-receipt.index') }}" class="period-toolbar" style="margin:0 0 14px;padding:12px 14px">
      <input type="hidden" name="contact" value="{{ $contact->id }}">
      <div style="max-width:360px"><label class="field-label" for="qrLeaseFilter">قصر السداد والعرض على عقد</label>
        <select id="qrLeaseFilter" name="lease_id" data-lease-filter data-native>
          <option value="">كل عقود المستأجر</option>
          @foreach($leases as $lease)<option value="{{ $lease->id }}" @selected((int) $selectedLeaseId === (int) $lease->id)>{{ $lease->contract_number }} — {{ $lease->unit?->property?->name }} / {{ $lease->unit?->code }}</option>@endforeach
        </select></div>
      <button class="btn btn-outline" type="submit">تصفية حسب العقد</button>
    </form>
    @endif

    <form method="POST" action="{{ route('quick-receipt.store') }}" class="v11-qr-form" data-qr-form>
      @csrf
      <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">
      <input type="hidden" name="contact_id" value="{{ $contact->id }}">
      @if($selectedLeaseId)<input type="hidden" name="lease_id" value="{{ $selectedLeaseId }}">@endif

      <h3 class="v11-qr-h">المستحقات الإيجارية</h3>
      @if($invoices->isEmpty() && $issuable->isEmpty())
        <div class="empty-state"><strong>لا توجد مستحقات صادرة ولا أقساط حالّة في جدول العقد</strong><p>إن كان للعقد جدول دفعات فستظهر أقساطه هنا عند حلولها (خلال {{ $horizon }} يوماً). لقبض سعي أو تأمين أو مبلغ غير إيجاري استخدم <a href="{{ route('vouchers.create','receipt') }}">سند القبض المباشر</a>. الدفعات المقدمة لفترات لاحقة تتطلب سياسة معتمدة.</p></div>
      @else
        @if($issuable->isNotEmpty())
        <div class="soft-note v13-issuable">
          <label class="v11-switch"><input type="checkbox" name="issue_dues" value="1" data-qr-issue data-extra="{{ $issuableTotal }}" @checked(old('issue_dues', $invoices->isEmpty()))><span><b>إصدار المستحق من جدول العقد تلقائياً عند الحاجة</b><small>دون إنشاء فاتورة يدوياً: تُصدر الأقساط الحالّة بالترتيب حتى تغطي المبلغ، مرة واحدة فقط لكل قسط.</small></span></label>
          <ul class="tiny-label">@foreach($issuable as $inst)<li>{{ $inst->lease?->contract_number }} — قسط {{ $inst->sequence }} — يستحق {{ $inst->due_on->format('Y-m-d') }} — {{ $company->money($inst->amount) }}</li>@endforeach</ul>
        </div>
        @endif
        @if($invoices->count() > 1)
        <label class="v11-switch"><input type="checkbox" name="allocate_oldest" value="1" data-qr-oldest @checked(old('allocate_oldest'))><span><b>التوزيع على الأقدم استحقاقاً</b><small>للمستأجر أكثر من فاتورة: حدّد الفواتير بالأسفل، أو فعّل هذا الخيار صراحةً. لا يخمّن النظام التخصيص.</small></span></label>
        @endif
        @if($invoices->isNotEmpty())
        <div class="table-scroll"><table class="data-table v11-qr-invoices">
          <thead><tr><th scope="col"><span class="sr-only">اختيار</span></th><th>الفاتورة</th><th>العقد / الوحدة</th><th>الاستحقاق</th><th>القيمة</th><th>المتبقي</th></tr></thead>
          <tbody>
          @foreach($invoices as $inv)
            <tr class="{{ $inv->due_on < today()->toDateString() ? 'is-overdue' : '' }}">
              <td><input type="checkbox" name="invoice_ids[]" value="{{ $inv->id }}" data-balance="{{ $inv->open_balance }}" aria-label="اختيار الفاتورة {{ $inv->number }}" @checked(in_array($inv->id, array_map('intval', (array) old('invoice_ids', []))))></td>
              <td><a href="{{ route('invoices.show',$inv->id) }}">{{ $inv->number }}</a></td>
              <td>{{ $inv->lease?->contract_number ?? '—' }}{{ $inv->lease?->unit ? ' / '.$inv->lease->unit->code : '' }}</td>
              <td>{{ $inv->due_on }}@if($inv->due_on < today()->toDateString()) <span class="status-badge badge-occupied">متأخرة</span>@endif</td>
              <td>{{ $company->money($inv->amount) }}</td>
              <td><b>{{ $company->money($inv->open_balance) }}</b></td>
            </tr>
          @endforeach
          </tbody>
        </table></div>
        @endif

        <div class="v11-qr-fields">
          <div><label class="field-label" for="qrAmount">المبلغ المقبوض *</label>
            <input id="qrAmount" name="amount" type="number" inputmode="decimal" step="0.001" min="0.001" max="{{ $invoices->isEmpty() ? $issuableTotal : $outstanding }}" value="{{ old('amount', $invoices->isEmpty() ? ($issuable->first()?->amount ?? 0) : $outstanding) }}" required dir="ltr" data-qr-amount data-total="{{ $outstanding }}"></div>
          <div><label class="field-label" for="qrDate">تاريخ العملية *</label>
            <input id="qrDate" name="paid_on" type="date" value="{{ old('paid_on', today()->toDateString()) }}" required></div>
          <div><label class="field-label" for="qrMethod">طريقة الدفع *</label>
            <select id="qrMethod" name="method" required data-qr-method data-native>
              @foreach(\App\Support\PaymentMethods::active($company->id) as $m)<option value="{{ $m->code }}" data-account="{{ $m->account_type }}" @selected(old('method','cash')===$m->code)>{{ $m->name }}</option>@endforeach
            </select></div>
          <div><label class="field-label" for="qrAccount">الصندوق / البنك *</label>
            <select id="qrAccount" name="financial_account_id" required data-qr-account data-native>
              <option value="">— اختر الحساب —</option>
              @foreach($accounts as $acc)<option value="{{ $acc->id }}" data-type="{{ $acc->type }}" @selected((int) old('financial_account_id')===$acc->id)>{{ $acc->name }} · {{ $acc->type==='cash'?'صندوق':'بنك' }}</option>@endforeach
            </select>
            @if($accounts->isEmpty())<small class="tiny-label">لا توجد حسابات مالية نشطة — أضفها من <a href="{{ route('finance.index') }}">الصندوق والبنوك</a>.</small>@endif
          </div>
          <div><label class="field-label" for="qrRef">مرجع العملية / التحويل</label>
            <input id="qrRef" name="reference" maxlength="120" value="{{ old('reference') }}" placeholder="رقم التحويل أو الإيصال"></div>
          <div><label class="field-label" for="qrExternalRef">الرقم المرجعي الخارجي (اختياري)</label>
            <input id="qrExternalRef" name="external_ref" maxlength="120" value="{{ old('external_ref') }}" placeholder="رقم إيصال المستأجر أو مرجع ورقي"><small class="tiny-label">رقم السند الآلي يُولّد تلقائياً ولا يتغير.</small></div>
          <div class="v11-span-2"><label class="field-label" for="qrNotes">ملاحظات</label>
            <input id="qrNotes" name="notes" maxlength="1000" value="{{ old('notes') }}"></div>
        </div>
        <div class="v11-qr-submit">
          <button class="btn btn-primary" type="submit">تسجيل سند القبض</button>
          <span class="tiny-label">يُمنع تكرار التسجيل تلقائياً عند إعادة الإرسال.</span>
        </div>
      @endif
    </form>
  @endif
</section>

<aside class="panel v11-qr-today" aria-labelledby="qrTodayTitle">
  <div class="panel-head"><h3 id="qrTodayTitle">تحصيلات اليوم</h3><span class="tiny-label">{{ today()->format('Y-m-d') }}</span></div>
  <div class="v11-qr-today-total"><span>{{ $today->count() }} عملية</span><b>{{ $company->money($todayTotal) }}</b></div>
  <ul class="v11-qr-today-list">
    @forelse($today as $p)
      <li>
        <div><strong>{{ $p->invoice?->contact?->name ?? '—' }}</strong>@if($p->reverses_payment_id) <span class="v11-voided">عكس</span>@elseif($p->quickReceipt?->isVoided()) <span class="v11-voided">ملغى</span>@endif
          <small>{{ $p->invoice?->number }} · {{ $methods[$p->method] ?? $p->method }}{{ $p->ledgerEntry?->account ? ' · '.$p->ledgerEntry->account->name : '' }}</small></div>
        <div class="v11-qr-today-amt"><b>{{ $company->money($p->amount) }}</b>
          @if($p->quickReceipt)<a href="{{ route('quick-receipt.show',$p->quick_receipt_id) }}" target="_blank" rel="noopener">{{ $p->quickReceipt->number }}</a>
          @else<a href="{{ route('documents.receipt',$p->id) }}" target="_blank" rel="noopener">سند</a>@endif
        </div>
      </li>
    @empty
      <li class="empty-small">لم تُسجل تحصيلات اليوم بعد.</li>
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
  var boxes = form.querySelectorAll('input[name="invoice_ids[]"]');
  function recompute() {
    if (!amount) return;
    var sum = 0, any = false;
    boxes.forEach(function (b) { if (b.checked) { any = true; sum += parseFloat(b.dataset.balance || '0'); } });
    var issue = form.querySelector('[data-qr-issue]');
    var extra = issue && issue.checked ? parseFloat(issue.dataset.extra || '0') : 0;
    var cap = any ? sum : parseFloat(amount.dataset.total || '0') + extra;
    amount.max = cap > 0 ? cap.toFixed(3) : '999999999999.999';
    if (!any && extra > 0 && parseFloat(amount.dataset.total || '0') === 0) return; // keep the suggested first installment
    if (cap > 0) amount.value = cap.toFixed(3);
  }
  boxes.forEach(function (b) { b.addEventListener('change', recompute); });
  var issueBox = form.querySelector('[data-qr-issue]');
  if (issueBox) { issueBox.addEventListener('change', recompute); if (issueBox.checked) amount.max = (parseFloat(amount.dataset.total || '0') + parseFloat(issueBox.dataset.extra || '0')).toFixed(3); }
  var leaseFilter = document.querySelector('[data-lease-filter]');
  if (leaseFilter) leaseFilter.addEventListener('change', function () { if (typeof leaseFilter.form.requestSubmit === 'function') leaseFilter.form.requestSubmit(); else leaseFilter.form.submit(); });
  // Keep the account list consistent with the method: cash → صندوق, transfer/card → بنك (also enforced server-side).
  var method = form.querySelector('[data-qr-method]'), account = form.querySelector('[data-qr-account]');
  function syncAccounts() {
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
  if (method) method.addEventListener('change', syncAccounts);
  syncAccounts();
})();
</script>
@endpush
