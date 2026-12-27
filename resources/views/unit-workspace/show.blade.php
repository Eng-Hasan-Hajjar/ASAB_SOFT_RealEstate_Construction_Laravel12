@extends('layouts.app')
@section('title','ملف الوحدة '.$unit->code)
@section('content')
<style>
 .uw-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:12px 0}
 .uw-tabs a{padding:7px 12px;border-radius:8px;background:#fff;border:1px solid #dbe4ee;text-decoration:none;color:#1e3a5f;font-weight:600;font-size:13px}
 .uw-tabs a.active{background:#0d2b40;color:#fff;border-color:#0d2b40}
 .uw-table{font-size:12.5px}.uw-table td,.uw-table th{padding:7px 8px;vertical-align:top}
 .uw-pill{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#eef2f7;color:#334155}
 .uw-ok{background:#e6f4ea;color:#17633a}.uw-bad{background:#fee2e2;color:#991b1b}.uw-warn{background:#fef3c7;color:#92400e}
 .uw-lease-head{background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 14px;margin:14px 0 6px;display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between}
 @media print{.sidebar,.topbar,.no-print,nav,footer{display:none!important}.panel{box-shadow:none;border:1px solid #ccc}.uw-table{font-size:10.5px}.uw-table td,.uw-table th{padding:4px}body{background:#fff}}
</style>
<div class="page-heading">
 <div><span class="eyebrow">UNIT ACCOUNT & OPERATIONS FILE</span><h1>وحدة {{ $unit->code }} — {{ $unit->property?->name }}</h1><p>ملف وحدة موحّد يجمع العقد والتحصيل والصيانة والمستندات دون تكرار البيانات في كل صف.</p></div>
 <div class="doc-actions no-print">
  <form method="GET" action="{{ route('property-units.index') }}" style="display:inline"><input type="hidden" name="property_id" value="{{ $unit->property_id }}"><button class="btn btn-outline" type="submit">جدول وحدات {{ $unit->property?->name }}</button></form>
  <select onchange="if(this.value)window.location.href=this.value" aria-label="الانتقال السريع لوحدة أخرى" style="max-width:180px">
   <option value="">انتقل لوحدة أخرى…</option>
   @foreach($unitNav as $nu)<option value="{{ route('unit-workspace.show',$nu) }}" @selected($nu->id===$unit->id)>وحدة {{ $nu->code }}</option>@endforeach
  </select>
 </div>
</div>

<div class="uw-tabs no-print" role="tablist">
 @foreach($tabs as $key=>$label)
  <a href="{{ route('unit-workspace.show',['unit'=>$unit->id,'tab'=>$key]) }}" class="{{ $tab===$key?'active':'' }}" role="tab">{{ $label }}</a>
 @endforeach
</div>

@if($tab==='overview')
 @php($stLbl = \App\Models\Unit::statusLabels()[$unit->occupancy_status] ?? $unit->occupancy_status)
 <div class="finance-tiles">
  <div class="stat-card"><span>حالة الإشغال</span><strong>{{ $stLbl }}</strong></div>
  <div class="stat-card"><span>عدد العقود التاريخية</span><strong>{{ $stats['leases'] }}</strong></div>
  <div class="stat-card"><span>بلاغات صيانة مفتوحة</span><strong>{{ $stats['open_tickets'] }}</strong></div>
 </div>
 <div class="content-grid">
  <section class="panel"><h3>بيانات الوحدة</h3>
   <div class="table-scroll"><table class="data-table"><tbody>
    <tr><th>المبنى / العقار</th><td>{{ $unit->property?->name }} — {{ $unit->property?->city }}</td></tr>
    <tr><th>الطابق / النوع</th><td>{{ $unit->floor_label }} · {{ $unit->type ?: '—' }}</td></tr>
    <tr><th>المساحة</th><td>{{ $unit->area ?: '—' }}</td></tr>
    <tr><th>الإيجار المعياري</th><td>{{ \App\Support\PropertyAccess::priceLabel(auth()->user(),$unit->property_id,'rent',$unit->monthly_rent,\App\Support\Workspace::company()) }} ({{ $unit->rent_period_label }})</td></tr>
   </tbody></table></div>
   <div class="doc-actions no-print" style="margin-top:10px"><a class="btn btn-outline" href="{{ route('operations.unit',$unit) }}">ملف العمليات التفصيلي</a><a class="btn btn-outline" href="{{ route('leases.create',['unit_id'=>$unit->id]) }}">عقد جديد للوحدة</a></div>
  </section>
  <section class="panel"><h3>العقد القائم حالياً</h3>
   @if($currentLease)
    <p><b>المستأجر:</b> {{ $currentLease->contact?->name }} · <b>العقد:</b> {{ $currentLease->contract_number }}</p>
    <p><b>المدة:</b> {{ $currentLease->starts_on }} إلى {{ $currentLease->ends_on }} · <b>القيمة الدورية:</b> {{ \App\Support\Workspace::company()->money($currentLease->rent_amount) }}</p>
    <p><b>الحالة في إيجار:</b> {{ \App\Models\Lease::EJAR_STATUSES[$currentLease->ejar_status] ?? 'غير موثق في إيجار' }}{{ $currentLease->ejar_contract_number ? ' — مرجع: '.$currentLease->ejar_contract_number : '' }}</p>
    <a class="btn btn-primary no-print" href="{{ route('unit-workspace.show',['unit'=>$unit->id,'tab'=>'statement']) }}">فتح كشف التحصيل</a>
   @else<p class="empty-small">لا يوجد عقد ساري حالياً على هذه الوحدة.</p>@endif
  </section>
 </div>
@elseif($tab==='lease')
 <section class="panel"><div class="panel-head"><h3>العقود الحالية والتاريخية (داخلي مقابل موثّق في إيجار)</h3><span class="tiny-label">لا يُعد العقد الداخلي مسجلاً في إيجار إلا بمرجع إيجار موثّق.</span></div>
 <div class="table-scroll"><table class="data-table uw-table"><thead><tr><th>النوع</th><th>رقم العقد الداخلي</th><th>المستأجر</th><th>المدة</th><th>الإيجار</th><th>الحالة</th><th>الشبكة/إيجار</th><th>لقطة البنود</th><th class="no-print">روابط</th></tr></thead><tbody>
 @forelse($leases as $l)
  <tr>
   <td>{{ in_array($l->id,$currentLeaseIds,true)?'قائم حالياً':'تاريخي' }}<br><small class="muted">داخلي</small></td>
   <td>{{ $l->contract_number }}</td><td>{{ $l->contact?->name }}</td><td dir="ltr">{{ $l->starts_on }} → {{ $l->ends_on }}</td>
   <td>{{ \App\Support\Workspace::company()->money($l->rent_amount) }}</td><td>{{ $l->status }}</td>
   <td>{{ \App\Models\Lease::EJAR_STATUSES[$l->ejar_status] ?? 'غير موثق في إيجار' }}{{ $l->ejar_contract_number ? ' ('.$l->ejar_contract_number.')' : '' }}</td>
   <td>@if($l->contractSnapshot)مجمّدة (نسخة {{ $l->contractSnapshot->template_version }}) بتاريخ {{ \Illuminate\Support\Carbon::parse($l->contractSnapshot->frozen_at)->format('Y-m-d') }}@else<span class="muted">لا توجد لقطة مجمّدة</span>@endif</td>
   <td class="no-print"><a class="table-action" href="{{ route('leases.show',$l) }}">العقد</a>@if(in_array(\App\Support\Workspace::role(),['company_admin','manager','accountant'],true)) <a class="table-action" href="{{ route('leases.ejar.document',$l) }}">نموذج إيجار</a>@endif</td>
  </tr>
 @empty<tr><td colspan="9" class="empty-small">لا توجد عقود لهذه الوحدة.</td></tr>@endforelse
 </tbody></table></div></section>
@elseif($tab==='statement')
 <div class="doc-actions no-print" style="margin-bottom:8px">
  <button class="btn btn-outline" onclick="window.print()">🖨 طباعة الكشف</button>
  <a class="btn btn-dark" href="{{ request()->fullUrlWithQuery(['export'=>'csv']) }}">تصدير CSV / Excel</a>
  <a class="btn btn-primary" href="{{ request()->fullUrlWithQuery(['export'=>'pdf']) }}">تنزيل PDF</a>
 </div>
 <form class="period-toolbar panel no-print" method="GET" action="{{ route('unit-workspace.show',$unit) }}">
  <input type="hidden" name="tab" value="statement">
  <div><label class="field-label">العقد / المستأجر</label><select name="lease_id"><option value="">كل عقود الوحدة (حالية وتاريخية)</option>@foreach($st['leases'] as $l)<option value="{{ $l->id }}" @selected((string)($f['lease_id']??'')===(string)$l->id)>{{ $l->contact?->name }} — {{ $l->contract_number }}</option>@endforeach</select></div>
  <div><label class="field-label">تغطية الفترة من</label><input type="date" name="from" value="{{ $f['from']??'' }}"></div>
  <div><label class="field-label">تغطية الفترة إلى</label><input type="date" name="to" value="{{ $f['to']??'' }}"></div>
  <div><label class="field-label">الحالة</label><select name="status"><option value="">الكل</option>@foreach(\App\Services\UnitRentStatement::STATUS_LABELS as $k=>$l)<option value="{{ $k }}" @selected(($f['status']??'')===$k)>{{ $l }}</option>@endforeach</select></div>
  <button class="btn btn-primary" type="submit">تحديث الكشف</button>
 </form>
 <div class="finance-tiles">
  <div class="stat-card"><span>إجمالي المستحق للفترة المعروضة</span><strong>{{ $st['company']->money($st['totals']['due']) }}</strong></div>
  <div class="stat-card"><span>المسدد المخصص على الدفعات</span><strong>{{ $st['company']->money($st['totals']['paid']) }}</strong></div>
  <div class="stat-card"><span>المتبقي على الدفعات</span><strong>{{ $st['company']->money($st['totals']['remaining']) }}</strong><small class="muted">متأخر: {{ $st['totals']['overdue_count'] }} قسط</small></div>
 </div>
 <p class="soft-note">الحساب بالتوقيت التجاري للشركة ({{ $st['timezone'] }}, تاريخ اليوم {{ $st['today'] }}). <b>الفترة من/إلى وتاريخ الاستحقاق</b> يخصّان فترة تغطية الإيجار من جدول العقد، وهما مستقلان تماماً عن <b>تاريخ إجراء الدفعة الفعلي</b> في عمود «تواريخ الدفع الفعلية». المسدد محسوب من الدفعات المرتبطة باستحقاق القسط صافي قيود العكس.</p>
 @if($st['cancelled_count']>0)<p class="tiny-label">تم استبعاد {{ $st['cancelled_count'] }} قسط ملغى من مجاميع الاستحقاق دون حذف سجلاته.</p>@endif

 @forelse($st['grouped'] as $grp)
  @php($leaseObj = $grp['lease'])
  <div class="uw-lease-head">
   <div><b>العقد:</b> {{ $leaseObj->contract_number }} · <b>المستأجر:</b> {{ $leaseObj->contact?->name }} <span class="uw-pill">{{ $leaseObj->status }}</span></div>
   <div><small>مدة العقد: {{ $leaseObj->starts_on }} إلى {{ $leaseObj->ends_on }}</small> · <a class="no-print" href="{{ route('leases.show',$leaseObj) }}">صفحة العقد</a></div>
  </div>
  <section class="panel" style="margin-bottom:12px"><div class="table-scroll"><table class="data-table uw-table">
   <thead><tr><th>الفترة من</th><th>الفترة إلى</th><th>تاريخ الاستحقاق</th><th>المستحق</th><th>المسدد</th><th>المتبقي</th><th>تاريخ الدفع الفعلي</th><th>رقم السند / المرجع الخارجي</th><th>الحالة</th></tr></thead>
   <tbody>
   @foreach($grp['rows'] as $r)
    <tr>
     <td dir="ltr">{{ $r['from'] ?: '—' }}</td><td dir="ltr">{{ $r['to'] ?: '—' }}</td><td dir="ltr">{{ $r['due_on'] ?: '—' }}</td>
     <td><strong>{{ number_format($r['due'],2) }}</strong></td><td>{{ number_format($r['paid'],2) }}</td><td>{{ number_format($r['remaining'],2) }}</td>
     <td dir="ltr">{{ $r['payment_dates'] ? implode('، ',$r['payment_dates']) : '—' }}</td>
     <td>
      @forelse($r['receipts'] as $rc)
       <div><span>{{ $rc['number'] }}{{ $rc['voided'] ? ' (ملغى بعكس)' : '' }}</span>@if($rc['external_ref']) <small dir="ltr">| {{ $rc['external_ref'] }}</small>@endif @if(in_array(\App\Support\Workspace::role(),['company_admin','manager','accountant'],true)) <a class="no-print" href="{{ route('documents.receipt',$rc['id']) }}" target="_blank" title="سند القبض">↗</a>@endif</div>
      @empty<span class="muted">—</span>@endforelse
     </td>
     <td><span class="uw-pill {{ $r['status']==='paid'?'uw-ok':($r['status']==='overdue'?'uw-bad':($r['status']==='partial'?'uw-warn':'')) }}">{{ \App\Services\UnitRentStatement::STATUS_LABELS[$r['status']] }}</span></td>
    </tr>
   @endforeach
   </tbody>
   <tfoot><tr><th colspan="3">مجموع الأقساط المعروضة لهذا العقد</th><th>{{ number_format(collect($grp['rows'])->sum('due'),2) }}</th><th>{{ number_format(collect($grp['rows'])->sum('paid'),2) }}</th><th>{{ number_format(collect($grp['rows'])->sum('remaining'),2) }}</th><th colspan="3"></th></tr></tfoot>
  </table></div></section>
 @empty<div class="panel empty-small">لا توجد أقساط مجدولة أو مستحقات إيجارية تطابق الفلاتر الحالية.</div>@endforelse

 <section class="panel" style="margin-top:16px">
  <div class="panel-head"><h3>دفعات / سندات قبض مباشرة غير مخصصة على دفعات الجدول</h3><span class="uw-pill uw-warn">تُعرض منفصلة ولا تُضاف إلى مبلغ المسدد أعلاه</span></div>
  <p class="tiny-label">تشمل سندات القبض المباشرة المرحّلة المرتبطة بالوحدة أو عقودها ولم تُطبّق عبر استحقاق دفعة؛ مجموعها المعروض للاطلاع فقط ({{ $st['company']->money($st['unallocated_total']) }}) لمنع الاحتساب المزدوج.</p>
  <div class="table-scroll"><table class="data-table uw-table"><thead><tr><th>رقم السند</th><th>المرجع الخارجي</th><th>تاريخ الدفع / السند</th><th>النوع</th><th>المبلغ</th><th>البيان</th></tr></thead><tbody>
  @forelse($st['unallocated'] as $v)
   <tr><td>@if(in_array(\App\Support\Workspace::role(),['company_admin','manager','accountant'],true))<a href="{{ route('vouchers.show',$v) }}">{{ $v->number }}</a>@else{{ $v->number }}@endif</td><td dir="ltr">{{ $v->external_ref ?: '—' }}</td><td dir="ltr">{{ $v->voucher_date?->format('Y-m-d') }}</td><td>{{ $v->kindLabel() }}</td><td>{{ number_format((float)$v->amount,2) }}</td><td>{{ $v->description }}</td></tr>
  @empty<tr><td colspan="6" class="empty-small">لا توجد دفعات مباشرة غير مخصصة لهذه الوحدة.</td></tr>@endforelse
  </tbody></table></div>
 </section>
@elseif($tab==='payments')
 <form class="period-toolbar panel no-print" method="GET" action="{{ route('unit-workspace.show',$unit) }}">
  <input type="hidden" name="tab" value="payments">
  <div><label class="field-label">تاريخ حركة الدفع من</label><input type="date" name="from" value="{{ $f['from']??'' }}"></div>
  <div><label class="field-label">إلى تاريخ دفع</label><input type="date" name="to" value="{{ $f['to']??'' }}"></div>
  <button class="btn btn-primary">عرض</button>
  <span class="soft-note">صافي المبالغ في الفترة (شامل قيود العكس السالبة): <b>{{ \App\Support\Workspace::company()->money($paymentsNet) }}</b></span>
 </form>
 <section class="panel"><div class="table-scroll"><table class="data-table uw-table"><thead><tr><th>تاريخ الدفع الفعلي</th><th>فترة تغطية الإيجار</th><th>المبلغ</th><th>السند</th><th>المرجع الخارجي</th><th>الحالة / البيان</th><th class="no-print">مستند</th></tr></thead><tbody>
 @forelse($payments as $p)
  <tr>
   <td dir="ltr"><b>{{ $p->paid_on }}</b></td>
   <td dir="ltr">{{ $p->invoice?->period_start ? \Illuminate\Support\Carbon::parse($p->invoice->period_start)->toDateString() : '—' }} → {{ $p->invoice?->period_end ? \Illuminate\Support\Carbon::parse($p->invoice->period_end)->toDateString() : '—' }}</td>
   <td style="{{ $p->amount<0?'color:#b91c1c;font-weight:700':'' }}">{{ number_format((float)$p->amount,2) }}</td>
   <td>{{ $p->quickReceipt?->number ?: ($p->ledgerEntry?->voucher_number ?: 'P-'.$p->id) }}</td>
   <td dir="ltr">{{ $p->quickReceipt?->external_ref ?: $p->reference ?: '—' }}</td>
   <td>{{ $p->reverses_payment_id ? 'قيد عكسي' : (($p->quickReceipt?->voided_at || $p->reversal) ? 'ملغى بقيد عكسي' : ($p->notes ?: 'سداد')) }}</td>
   <td class="no-print">@if(in_array(\App\Support\Workspace::role(),['company_admin','manager','accountant'],true))<a class="table-action" href="{{ route('documents.receipt',$p) }}">سند</a>@endif</td>
  </tr>
 @empty<tr><td colspan="7" class="empty-small">لا توجد مدفوعات مسجلة ضمن الفلاتر.</td></tr>@endforelse
 </tbody></table></div>{{ $payments->links() }}</section>
@elseif($tab==='maintenance')
 <div class="doc-actions no-print"><a class="btn btn-primary" href="{{ route('maintenance-costs.index',['property_id'=>$unit->property_id,'unit_id'=>$unit->id]) }}">فتح سجل تكلفة الصيانة لهذه الوحدة</a><a class="btn btn-outline" href="{{ route('maintenance.index') }}">بلاغات الصيانة</a></div>
 <section class="panel"><div class="table-scroll"><table class="data-table uw-table"><thead><tr><th>التاريخ / التخطيط</th><th>الطلب / العمل</th><th>الفني</th><th>حالة العمل</th><th>التكلفة التقديرية</th><th>سندات الصرف المرحّلة</th><th>مراجع سندات الصرف</th></tr></thead><tbody>
 @forelse($tickets as $t)
  <tr><td dir="ltr">{{ $t->scheduled_on ?: $t->created_at?->format('Y-m-d') }}</td><td><b>{{ $t->title }}</b><br><small>{{ $t->reference }}</small></td><td>{{ $t->worker?->name ?: '—' }}</td><td>{{ \App\Models\MaintenanceTicket::statusLabels()[$t->status] ?? $t->status }}</td><td>{{ number_format((float)$t->estimated_cost,2) }}</td><td><b>{{ number_format($t->getAttribute('posted_disbursement_total'),2) }}</b></td><td>@foreach($t->vouchers->where('status','posted') as $v)<div><a href="{{ route('vouchers.show',$v) }}">{{ $v->number }}</a>@if($v->external_ref) ({{ $v->external_ref }})@endif</div>@endforeach</td></tr>
 @empty<tr><td colspan="7" class="empty-small">لا توجد بلاغات صيانة مسجلة على الوحدة.</td></tr>@endforelse
 </tbody></table></div></section>
@elseif($tab==='documents')
 <section class="panel"><h3>مستندات الوحدة الجاهزة</h3>
  <div class="doc-actions no-print"><a class="btn btn-primary" href="{{ route('documents.unit',$unit) }}">مستند الوحدة</a><a class="btn btn-outline" href="{{ route('documents.property',$unit->property_id) }}">مستند العقار</a></div>
  <h4 style="margin-top:16px">المستحقات الإيجارية والمستندات المرتبطة</h4>
  <div class="table-scroll"><table class="data-table uw-table"><thead><tr><th>رقم المستحق</th><th>تاريخ الإصدار</th><th>الاستحقاق</th><th>المبلغ</th><th>الحالة</th><th class="no-print">مستندات</th></tr></thead><tbody>
  @forelse($invoices as $inv)<tr><td>{{ $inv->number }}</td><td dir="ltr">{{ $inv->issued_on }}</td><td dir="ltr">{{ $inv->due_on }}</td><td>{{ number_format((float)$inv->amount,2) }}</td><td>{{ $inv->status }}</td><td class="no-print">@if(in_array(\App\Support\Workspace::role(),['company_admin','manager','accountant'],true))<a class="table-action" href="{{ route('documents.invoice',$inv) }}">معاينة / PDF</a>@endif <a class="table-action" href="{{ route('invoices.show',$inv) }}">المستحق</a></td></tr>@empty<tr><td colspan="6" class="empty-small">لا توجد مستحقات إيجارية مسجلة.</td></tr>@endforelse
  </tbody></table></div>
  <h4 style="margin-top:16px">السندات المباشرة المرتبطة بالوحدة</h4>
  <div class="table-scroll"><table class="data-table uw-table"><thead><tr><th>الرقم</th><th>النوع</th><th>التاريخ</th><th>المبلغ</th><th>المرجع الخارجي</th><th class="no-print">مستند</th></tr></thead><tbody>
  @forelse($vouchers as $v)<tr><td>{{ $v->number }}</td><td>{{ $v->kindLabel() }}</td><td dir="ltr">{{ $v->voucher_date?->format('Y-m-d') }}</td><td>{{ number_format((float)$v->amount,2) }}</td><td dir="ltr">{{ $v->external_ref ?: '—' }}</td><td class="no-print">@if(in_array(\App\Support\Workspace::role(),['company_admin','manager','accountant'],true))<a class="table-action" href="{{ route('vouchers.show',$v) }}">عرض</a> <a class="table-action" href="{{ route('vouchers.show',['voucher'=>$v,'pdf'=>1]) }}">PDF</a>@endif</td></tr>@empty<tr><td colspan="6" class="empty-small">لا توجد سندات مباشرة.</td></tr>@endforelse
  </tbody></table></div>
 </section>
@endif
@endsection
