{{-- V13 — separate commission / deposit balances, direct vouchers, frozen clauses and Ejar reference of a lease. --}}
@php
 $v13Role=\App\Support\Workspace::role();$v13Co=\App\Support\Workspace::company();
 $v13Fin=in_array($v13Role,['company_admin','manager','accountant'],true);$v13Mgr=in_array($v13Role,['company_admin','manager'],true);
 $v13Rent=(float)$record->invoices->where('status','!=','void')->sum('amount');
 $v13Paid=(float)$record->invoices->where('status','!=','void')->sum(fn($i)=>$i->payments->sum('amount'));
@endphp
@if($v13Fin)
<section class="panel" style="margin-top:18px" aria-labelledby="v13Bal"><div class="panel-head"><h3 id="v13Bal">الأرصدة المنفصلة للعقد</h3><span class="tiny-label">الإيجار والسعي والتأمين ثلاثة أرصدة مستقلة — لا تُجمع في مستحق واحد</span></div>
 <div class="finance-tiles">
  <a class="stat-card" href="{{ route('invoices.index',['lease_id'=>$record->id]) }}"><span>الإيجار: المستحق الصادر / المدفوع</span><strong>{{ $v13Co->money($v13Rent) }}</strong><small class="muted">مدفوع {{ $v13Co->money($v13Paid) }} · متبقٍ {{ $v13Co->money(max(0,$v13Rent-$v13Paid)) }}</small></a>
  <a class="stat-card" href="{{ route('commissions.index',['lease_id'=>$record->id]) }}"><span>السعي (العمولة)</span><strong>{{ $v13Co->money($record->commissions->where('status','!=','cancelled')->sum('amount')) }}</strong><small class="muted">مقبوض {{ $v13Co->money($record->commissions->sum(fn($c)=>$c->paidAmount())) }} — خارج إيراد الإيجار</small></a>
  <a class="stat-card" href="{{ route('deposits.index',['lease_id'=>$record->id]) }}"><span>التأمين (التزام قابل للرد)</span><strong>{{ $v13Co->money($record->securityDeposits->where('status','!=','cancelled')->sum('amount')) }}</strong><small class="muted">محفوظ لدى الشركة {{ $v13Co->money($record->securityDeposits->where('holder','company')->sum(fn($d)=>$d->heldBalance())) }}</small></a>
 </div>
 <div class="list-actions">
  <a class="btn btn-outline" href="{{ route('commissions.create',['lease_id'=>$record->id]) }}">+ استحقاق سعي</a>
  <a class="btn btn-outline" href="{{ route('vouchers.create',['type'=>'receipt','kind'=>'commission','lease_id'=>$record->id]) }}">قبض سعي</a>
  <a class="btn btn-outline" href="{{ route('deposits.create',['lease_id'=>$record->id]) }}">+ سجل تأمين</a>
  <a class="btn btn-outline" href="{{ route('vouchers.create',['type'=>'receipt','kind'=>'security_deposit','lease_id'=>$record->id]) }}">قبض تأمين</a>
 </div>
 @if($record->vouchers->isNotEmpty())<div class="simple-list" style="margin-top:10px">@foreach($record->vouchers as $v)<a class="simple-row" href="{{ route('vouchers.show',$v->id) }}" target="_blank"><div><b>{{ $v->number }} — {{ $v->kindLabel() }}</b><small>{{ $v->voucher_date?->format('Y-m-d') }} · {{ \App\Models\Voucher::STATUS_LABELS[$v->status] }}</small></div><span>{{ $v13Co->money($v->amount) }}</span></a>@endforeach</div>@endif
</section>
@endif
<div class="content-grid" style="margin-top:18px">
<section class="panel" aria-labelledby="v13Clauses"><div class="panel-head"><h3 id="v13Clauses">بنود العقد الداخلية</h3><span class="tiny-label">تُثبت مرة واحدة ولا تتغير بتغيير القالب</span></div>
 @if($record->contractSnapshot)
  <p>مثبتة من «{{ $record->contractSnapshot->template_name }}» v{{ $record->contractSnapshot->template_version }} بتاريخ {{ $record->contractSnapshot->frozen_at?->format('Y-m-d') }} — {{ \App\Models\ContractTemplate::STATUS_LABELS[$record->contractSnapshot->template_status] ?? '' }} ({{ count($record->contractSnapshot->clauses) + count($record->contractSnapshot->extra_clauses ?? []) }} بند).</p>
 @elseif($v13Mgr)
  @if($templates->isEmpty())<div class="empty-small">لا يوجد قالب معتمد أو بانتظار الاعتماد. <a href="{{ route('contracts.index') }}">إدارة القوالب</a></div>
  @else
  <form method="POST" action="{{ route('leases.clauses.freeze',$record->id) }}" class="form-stack">@csrf
   <select name="contract_template_id" data-native required>@foreach($templates as $t)<option value="{{ $t->id }}">{{ $t->name }} v{{ $t->version }} — {{ \App\Models\ContractTemplate::STATUS_LABELS[$t->status] }}</option>@endforeach</select>
   <textarea name="extra_clauses[]" rows="2" maxlength="3000" placeholder="بند إضافي داخلي (اختياري) — إضافة بنود قد تؤثر في الوضع النظامي؛ راجعها قانونياً"></textarea>
   <label class="checkbox-line"><input type="checkbox" name="accept_pending" value="1"> أوافق على تثبيت قالب «بانتظار الاعتماد القانوني» وسيُطبع بعلامة مسودة غير معتمدة</label>
   <button class="btn btn-primary js-confirm" data-confirm="تثبيت البنود نهائي لهذا العقد. متابعة؟">تثبيت البنود على العقد</button>
  </form>@endif
 @else<div class="empty-small">لم تُثبت بنود بعد.</div>@endif
</section>
<section class="panel" aria-labelledby="v13Ejar"><div class="panel-head"><h3 id="v13Ejar">مرجع منصة إيجار وصفة الأطراف</h3><span class="tiny-label">إدخال يدوي — لا يوجد تكامل آلي مع إيجار</span></div>
 <dl class="details-list"><div><dt>حالة التوثيق</dt><dd>{{ \App\Models\Lease::EJAR_STATUSES[$record->ejar_status ?? 'not_registered'] ?? '—' }}</dd></div><div><dt>رقم عقد إيجار</dt><dd>{{ $record->ejar_contract_number ?: '—' }}</dd></div><div><dt>تاريخ التوثيق</dt><dd>{{ $record->ejar_registered_on ?: '—' }}</dd></div><div><dt>صفة الشركة</dt><dd>{{ \App\Models\Lease::CAPACITIES[$record->company_capacity ?? ''] ?? 'غير محددة' }}</dd></div><div><dt>المالك</dt><dd>{{ $record->owner?->name ?? '—' }}</dd></div></dl>
 @if($v13Mgr)
 <form method="POST" action="{{ route('leases.ejar.save',$record->id) }}" enctype="multipart/form-data" class="form-stack" style="margin-top:10px">@csrf
  <select name="ejar_status" data-native>@foreach(\App\Models\Lease::EJAR_STATUSES as $k=>$l)<option value="{{ $k }}" @selected(($record->ejar_status ?? 'not_registered')===$k)>{{ $l }}</option>@endforeach</select>
  <input name="ejar_contract_number" maxlength="60" value="{{ $record->ejar_contract_number }}" placeholder="رقم العقد في منصة إيجار">
  <input type="date" name="ejar_registered_on" value="{{ $record->ejar_registered_on }}" max="{{ today()->toDateString() }}">
  <input name="ejar_note" maxlength="500" value="{{ $record->ejar_note }}" placeholder="ملاحظة">
  <label class="field-label">نسخة PDF الرسمية الموثقة (اختياري)</label><input type="file" name="ejar_document" accept=".pdf">
  <select name="company_capacity" data-native><option value="">صفة الشركة في العقد</option>@foreach(\App\Models\Lease::CAPACITIES as $k=>$l)<option value="{{ $k }}" @selected($record->company_capacity===$k)>{{ $l }}</option>@endforeach</select>
  <select name="owner_contact_id" data-searchable><option value="">المالك (جهة اتصال من نوع مالك)</option>@foreach($owners as $o)<option value="{{ $o->id }}" @selected((int)$record->owner_contact_id===$o->id)>{{ $o->name }}</option>@endforeach</select>
  <button class="btn btn-outline" type="submit">حفظ المرجع</button>
 </form>@endif
</section>
</div>
