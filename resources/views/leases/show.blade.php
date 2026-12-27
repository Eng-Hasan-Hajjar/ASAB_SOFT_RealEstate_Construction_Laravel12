@extends('layouts.app')
@section('title','تفاصيل عقد الإيجار')
@section('content')
<div class="page-heading"><div><span class="eyebrow">LEASE DETAILS</span><h1>{{ $record->contract_number }}</h1><p>تفاصيل العقد ومستحقاته الإيجارية؛ السعي والتأمين يظهران منفصلين.</p></div><div class="doc-actions">@if(in_array(\App\Support\Workspace::role(),['company_admin','manager','accountant'],true)){{-- V10-F03 --}}<a class="btn btn-outline" target="_blank" href="{{ route('documents.lease',$record) }}"><x-ops-icon name="printer" /> طباعة نسخة داخلية</a>@if($record->ejar_document_path)<a class="btn btn-outline" target="_blank" href="{{ route('leases.ejar.document',$record->id) }}">نسخة إيجار الرسمية المحفوظة</a>@endif<a class="btn btn-outline" target="_blank" href="{{ route('documents.lease',['lease'=>$record,'pdf'=>1]) }}"><x-ops-icon name="download" /> PDF</a>@endif<a href="{{ route('leases.index') }}" class="btn btn-outline">العودة للعقود</a></div></div>
<div class="content-grid"><section class="panel detail-panel"><h3>بيانات العقد</h3><dl class="details-list"><div><dt>المستأجر</dt><dd>{{ $record->contact?->name }}</dd></div><div><dt>العقار / الوحدة</dt><dd>{{ $record->unit?->property?->name }} / {{ $record->unit?->code }}</dd></div><div><dt>بداية العقد</dt><dd>{{ $record->starts_on }}</dd></div><div><dt>انتهاء العقد</dt><dd>{{ $record->ends_on }}</dd></div><div><dt>قيمة الدفعة الواحدة</dt><dd>{{ \App\Support\Workspace::company()->money($record->rent_amount) }}</dd></div><div><dt>التأمين</dt><dd>{{ \App\Support\Workspace::company()->money($record->deposit) }}</dd></div><div><dt>دورية السداد</dt><dd>{{ \App\Services\LeaseSchedule::CYCLE_LABELS[$record->billing_cycle]??$record->billing_cycle }}</dd></div><div><dt>قيمة العقد الإجمالية</dt><dd>{{ $record->contract_value!==null ? \App\Support\Workspace::company()->money($record->contract_value) : 'تُثبَّت عند توليد الجدول' }}</dd></div>@if($record->renewedFrom)<div><dt>تجديد للعقد</dt><dd><a href="{{ route('leases.show',$record->renewedFrom) }}">{{ $record->renewedFrom->contract_number }}</a></dd></div>@endif<div><dt>الحالة</dt><dd><span class="status-pill">{{ ['draft'=>'مسودة','active'=>'نشط','upcoming'=>'مجدول','ended'=>'منتهي','cancelled'=>'ملغي'][$record->effective_status] ?? $record->effective_status }}</span></dd></div></dl>
@if(in_array(\App\Support\Workspace::role(),['company_admin','manager','agent'],true)&&in_array($record->status,['active','draft'],true))<form method="POST" action="{{ route('leases.close',$record) }}" class="js-confirm" data-confirm="هل تريد إغلاق العقد؟" style="margin-top:20px">@csrf @method('PATCH')<button class="btn btn-outline" type="submit">إنهاء / إغلاق العقد</button></form>@endif</section>
<section class="panel detail-panel">
@if(in_array(\App\Support\Workspace::role(),['company_admin','manager','agent'],true)&&$record->status==='draft'&&$record->billing_cycle!=='custom')
<form method="POST" action="{{ route('leases.activate',$record) }}">@csrf @method('PATCH')<button class="btn btn-primary">اعتماد العقد والتأكد من عدم التعارض</button></form>
@endif
<h3>المستحقات الإيجارية</h3><div class="simple-list">@forelse($record->invoices as $i)<a href="{{ route('invoices.show',$i) }}" class="simple-row"><span class="list-avatar">＄</span><div><b>{{ $i->number }}</b><small>{{ $i->due_on }} · {{ $i->status }}</small></div><span>{{ \App\Support\Workspace::company()->money($i->amount) }}</span></a>@empty<div class="empty-small">لا توجد مستحقات صادرة بعد. يمكن قبض الإيجار من «سند قبض سريع» وسيُصدر المستحق من جدول العقد تلقائياً.</div>@endforelse</div>
@if(in_array(\App\Support\Workspace::role(),['company_admin','manager','accountant'],true))<p style="margin-top:10px"><a class="btn btn-primary" href="{{ route('quick-receipt.index',['contact'=>$record->contact_id]) }}">سند قبض إيجار لهذا العقد</a></p>@endif
</section></div>
@include('leases.v13-panels')

@php
  $role=\App\Support\Workspace::role();$company=\App\Support\Workspace::company();
  $canPlan=in_array($role,['company_admin','manager'],true);$canIssue=in_array($role,['company_admin','manager','accountant'],true);
  $alert=$record->alertState($alertDays);
@endphp
@if($alert==='expired_open')<div class="flash danger" role="status" style="margin-top:18px">⚠ انتهت مدة هذا العقد في {{ $record->ends_on }} ولم يُغلق. <b>استمرار الدفع لا يمدد العقد تلقائياً.</b> جدّد العقد صراحةً أو أغلقه.</div>
@elseif($alert==='expiring')<div class="flash" role="status" style="margin-top:18px">⏳ ينتهي العقد خلال {{ today()->diffInDays(\Illuminate\Support\Carbon::parse($record->ends_on)) }} يوماً ({{ $record->ends_on }}).</div>@endif

<section class="panel" style="margin-top:18px" aria-labelledby="schedTitle">
 <div class="panel-head"><h3 id="schedTitle">جدول الدفعات</h3><span class="tiny-label">تخطيط فقط — لا يُنشئ تحصيلاً. استحقاق الإيجار يُصدر من الجدول والدفع يتم عبر سند قبض.</span></div>
 @if($record->installments->isEmpty())
  <div class="empty-small">لا يوجد جدول دفعات لهذا العقد بعد.</div>
  @if($canPlan && in_array($record->status,['draft','active','ended'],true) && isset(\App\Services\LeaseSchedule::CYCLE_MONTHS[$record->billing_cycle]))
   <form method="POST" action="{{ route('leases.schedule.generate',$record) }}" style="margin-top:10px">@csrf<button class="btn btn-primary" type="submit">توليد الجدول حسب الدورية</button></form>
  @endif
 @else
  <div class="table-scroll"><table class="data-table">
   <thead><tr><th>#</th><th>الاستحقاق</th><th>الفترة</th><th>المبلغ</th><th>الحالة</th><th>المستحق المرتبط</th></tr></thead>
   <tbody>
   @foreach($record->installments as $i)
    <tr class="{{ $i->status==='scheduled' && $i->due_on->toDateString() < today()->toDateString() ? 'is-overdue':'' }}">
     <td>{{ $i->sequence }}</td><td>{{ $i->due_on->format('Y-m-d') }}</td>
     <td>{{ $i->period_start?->format('Y-m-d') }}{{ $i->period_end ? ' ← '.$i->period_end->format('Y-m-d') : '' }}@if($i->note)<br><small class="tiny-label">{{ $i->note }}</small>@endif</td>
     <td>{{ $company->money($i->amount) }}</td>
     <td><span class="status-badge {{ ['scheduled'=>'badge-inactive','invoiced'=>'badge-available','cancelled'=>'badge-occupied'][$i->status] ?? '' }}">{{ \App\Models\LeaseInstallment::statusLabels()[$i->status] ?? $i->status }}</span></td>
     <td>
      @if($i->invoice)<a href="{{ route('invoices.show',$i->invoice) }}">{{ $i->invoice->number }}</a>
      @elseif($i->status==='scheduled' && $canIssue && in_array($record->status,['active','ended'],true))
       <form method="POST" action="{{ route('leases.installments.invoice',[$record,$i]) }}" class="inline-form">@csrf<button class="table-action" type="submit">إصدار المستحق</button></form>
      @else — @endif
     </td>
    </tr>
   @endforeach
   </tbody>
   <tfoot><tr><th colspan="3">الإجمالي</th><th>{{ $company->money($record->installments->whereIn('status',['scheduled','invoiced'])->sum('amount')) }}</th><th colspan="2"></th></tr></tfoot>
  </table></div>
  @if($canPlan && in_array($record->status,['draft','active'],true) && $record->installments->where('status','scheduled')->isNotEmpty())
  <details class="v11-more">
   <summary>تخصيص الأقساط غير المفوترة (دفعات متفق عليها)</summary>
   <form method="POST" action="{{ route('leases.schedule.update',$record) }}" data-schedule-form>
    @csrf @method('PUT')
    <p class="tiny-label">غيّر التواريخ أو قسّم/ادمج الأقساط. يجب أن يبقى المجموع مساوياً لقيمة العقد ({{ $company->money($record->contract_value) }})؛ الأقساط المفوترة ثابتة.</p>
    <div data-rows>
     @foreach($record->installments->where('status','scheduled')->values() as $n=>$i)
      <div class="v11-sched-row"><input type="date" name="rows[{{ $n }}][due_on]" value="{{ $i->due_on->format('Y-m-d') }}" required aria-label="تاريخ الاستحقاق"><input type="number" step="0.001" min="0.001" name="rows[{{ $n }}][amount]" value="{{ $i->amount }}" required aria-label="المبلغ" data-amt><input name="rows[{{ $n }}][note]" value="{{ $i->note }}" maxlength="255" placeholder="ملاحظة" aria-label="ملاحظة"><button type="button" class="table-action danger-text" data-del>حذف</button></div>
     @endforeach
    </div>
    <p><button type="button" class="btn btn-outline" data-add>+ إضافة قسط</button> <span class="tiny-label">مجموع الأقساط المعدلة: <b data-sum></b></span></p>
    <button class="btn btn-primary" type="submit">حفظ الجدول المخصص</button>
   </form>
  </details>
  @endif
 @endif
</section>

@if(in_array($role,['company_admin','manager','agent'],true) && in_array($record->status,['active','ended'],true))
<section class="panel" style="margin-top:18px" aria-labelledby="renewTitle">
 <div class="panel-head"><h3 id="renewTitle">تجديد العقد</h3><span class="tiny-label">التجديد ينشئ عقداً جديداً صريحاً ويُمنع إن تعارض مع حجز مؤكد أو عقد لاحق.</span></div>
 @if($renewals->isNotEmpty())<p>جُدد سابقاً بالعقد: @foreach($renewals as $r)<a href="{{ route('leases.show',$r) }}">{{ $r->contract_number }}</a> @endforeach</p>@endif
 @if($nextReservations->isNotEmpty())<p class="tiny-label">حجوزات قادمة على الوحدة: @foreach($nextReservations as $res){{ $res->check_in->format('Y-m-d') }}←{{ $res->check_out->format('Y-m-d') }} ({{ $res->status==='confirmed'?'مؤكد':'مبدئي' }}) @endforeach</p>@endif
 @php($ns=\Illuminate\Support\Carbon::parse($record->ends_on)->addDay())
 <form method="POST" action="{{ route('leases.renew',$record) }}" class="v11-qr-fields">@csrf
  <div><label class="field-label" for="rnNum">رقم العقد الجديد *</label><input id="rnNum" name="contract_number" required maxlength="90" value="{{ old('contract_number',$record->contract_number.'-R') }}"></div>
  <div><label class="field-label" for="rnStart">البداية *</label><input id="rnStart" type="date" name="starts_on" required value="{{ old('starts_on',$ns->toDateString()) }}"></div>
  <div><label class="field-label" for="rnEnd">النهاية *</label><input id="rnEnd" type="date" name="ends_on" required value="{{ old('ends_on',$ns->copy()->addYear()->subDay()->toDateString()) }}"></div>
  <div><label class="field-label" for="rnRent">قيمة الدفعة *</label><input id="rnRent" type="number" step="0.001" min="0.001" name="rent_amount" required value="{{ old('rent_amount',$record->rent_amount) }}"></div>
  <div><label class="field-label" for="rnCycle">دورية السداد *</label><select id="rnCycle" name="billing_cycle" data-native>@foreach(['monthly','quarterly','semiannual','yearly'] as $cy)<option value="{{ $cy }}" @selected($record->billing_cycle===$cy)>{{ \App\Services\LeaseSchedule::CYCLE_LABELS[$cy] }}</option>@endforeach</select></div>
  <div><label class="field-label" for="rnStatus">الحالة *</label><select id="rnStatus" name="status" data-native><option value="draft">مسودة للمراجعة</option><option value="active">معتمد</option></select></div>
  <div class="v11-span-2"><button class="btn btn-primary" type="submit">إنشاء عقد التجديد</button></div>
 </form>
</section>
@endif
@push('scripts')
<script>
(function(){'use strict';var f=document.querySelector('[data-schedule-form]');if(!f)return;var box=f.querySelector('[data-rows]'),sum=f.querySelector('[data-sum]');
function total(){var t=0;box.querySelectorAll('[data-amt]').forEach(function(i){t+=parseFloat(i.value||'0');});sum.textContent=t.toFixed(3);}
function reindex(){box.querySelectorAll('.v11-sched-row').forEach(function(r,n){r.querySelectorAll('input').forEach(function(i){i.name=i.name.replace(/rows\[\d+\]/,'rows['+n+']');});});}
box.addEventListener('input',total);box.addEventListener('click',function(e){if(e.target.matches('[data-del]')&&box.children.length>1){e.target.closest('.v11-sched-row').remove();reindex();total();}});
f.querySelector('[data-add]').addEventListener('click',function(){var r=box.lastElementChild.cloneNode(true);r.querySelectorAll('input').forEach(function(i){i.value='';});box.appendChild(r);reindex();total();});total();})();
</script>
@endpush
@endsection
