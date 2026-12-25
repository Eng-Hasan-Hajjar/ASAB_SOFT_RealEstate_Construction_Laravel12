@extends('layouts.app')
@section('title','سجل تكلفة الصيانة')
@section('content')
<style>
 .mc-table{font-size:12.5px}.mc-table td,.mc-table th{padding:7px 8px;vertical-align:top}
 .mc-badge{display:inline-block;padding:2px 7px;border-radius:6px;font-size:11px;background:#eef2f7;color:#334155}
 .mc-pay{font-size:11px;color:#475569}
 @media print{.sidebar,.topbar,.no-print,nav,footer{display:none!important}.panel{box-shadow:none;border:1px solid #ccc}body{background:#fff}}
</style>
<div class="page-heading">
 <div><span class="eyebrow">MAINTENANCE COST REGISTER</span><h1>سجل تكلفة الصيانة</h1><p>سجل تشغيلي شبيه بالجدول لكل مبنى ووحدة وأجزاء مشتركة. إدخال التكلفة أو إتمام العمل <b>لا ينشئ سند صرف أو قيداً مالياً</b>.</p></div>
 <div class="doc-actions no-print"><button class="btn btn-outline" onclick="window.print()">🖨 طباعة</button><a class="btn btn-dark" href="{{ request()->fullUrlWithQuery(['export'=>'csv']) }}">تصدير CSV / Excel</a><a class="btn btn-outline" href="{{ route('maintenance.index') }}">بلاغات الصيانة</a></div>
</div>

@if(session('success'))<div class="soft-note" style="border-color:#16a34a;background:#f0fdf4;margin-bottom:10px">{{ session('success') }}</div>@endif
@if($errors->any())<div class="soft-note" style="border-color:#dc2626;background:#fef2f2;margin-bottom:10px;color:#991b1b">{{ $errors->first() }}</div>@endif

<form class="period-toolbar panel no-print" method="GET" action="{{ route('maintenance-costs.index') }}">
 <div><label class="field-label">المبنى</label><select name="property_id"><option value="">كل المباني</option>@foreach($properties as $p)<option value="{{ $p->id }}" @selected((string)($f['property_id']??'')===(string)$p->id)>{{ $p->name }}</option>@endforeach</select></div>
 <div><label class="field-label">الوحدة</label><select name="unit_id"><option value="">كل الوحدات</option>@foreach($units as $u)<option value="{{ $u->id }}" @selected((string)($f['unit_id']??'')===(string)$u->id)>{{ $u->code }}</option>@endforeach</select></div>
 <div><label class="field-label">النطاق</label><select name="scope"><option value="">الكل</option><option value="common" @selected(($f['scope']??'')==='common')>أجزاء مشتركة فقط</option><option value="unit" @selected(($f['scope']??'')==='unit')>وحدات فقط</option></select></div>
 <div><label class="field-label">الفني / العامل</label><select name="worker_id"><option value="">الكل</option>@foreach($workers as $w)<option value="{{ $w->id }}" @selected((string)($f['worker_id']??'')===(string)$w->id)>{{ $w->name }}</option>@endforeach</select></div>
 <div><label class="field-label">حالة العمل</label><select name="status"><option value="">الكل</option>@foreach(\App\Models\MaintenanceTicket::statusLabels() as $k=>$l)<option value="{{ $k }}" @selected(($f['status']??'')===$k)>{{ $l }}</option>@endforeach</select></div>
 <div><label class="field-label">من تاريخ العمل</label><input type="date" name="from" value="{{ $f['from']??'' }}"></div>
 <div><label class="field-label">إلى تاريخ</label><input type="date" name="to" value="{{ $f['to']??'' }}"></div>
 <div><label class="field-label">بحث في البيان</label><input name="q" value="{{ $f['q']??'' }}" placeholder="تسرب، نجارة، إنارة…"></div>
 <button class="btn btn-primary" type="submit">تصفية</button><a class="btn btn-outline" href="{{ route('maintenance-costs.index') }}">إعادة ضبط</a>
</form>

<div class="finance-tiles">
 <div class="stat-card"><span>إجمالي تكلفة المواد</span><strong>{{ \App\Support\Workspace::company()->money($totals['material']) }}</strong></div>
 <div class="stat-card"><span>إجمالي تكلفة الأجور</span><strong>{{ \App\Support\Workspace::company()->money($totals['labor']) }}</strong></div>
 <div class="stat-card"><span>إجمالي سجل التكلفة (كامل النتائج)</span><strong>{{ \App\Support\Workspace::company()->money($totals['total']) }}</strong></div>
 <div class="stat-card"><span>سندات الصرف المرحّلة في النطاق (محاسبي)</span><strong>{{ \App\Support\Workspace::company()->money($postedDisbursements) }}</strong><small class="muted">تُعرض منفصلة ولا تُجمع مع السجل</small></div>
</div>

@if(in_array(\App\Support\Workspace::role(),['company_admin','manager','agent'],true))
<section class="panel no-print" style="margin-bottom:16px"><div class="panel-head"><h3>إضافة بند في سجل الصيانة</h3><span class="tiny-label">لا ينشئ حركة مالية ولا يغيّر حالة الدفع</span></div>
 <form method="POST" action="{{ route('maintenance-costs.store') }}" class="form-stack">@csrf
  <div class="form-grid">
   <div class="form-field wide"><label class="field-label">طلب الصيانة المرتبط *</label><select name="maintenance_ticket_id" required data-searchable>
    <option value="">— اختر طلب الصيانة من النظام —</option>
    @foreach($tickets as $t)<option value="{{ $t->id }}" @selected(old('maintenance_ticket_id')==$t->id)>{{ $t->property?->name }} / {{ $t->unit?->code ?: 'أجزاء مشتركة' }} — {{ $t->title }} ({{ $t->reference ?: '#'.$t->id }})</option>@endforeach
   </select><small class="tiny-label">إن لم يوجد طلب صيانة، أنشئه أولاً من <a href="{{ route('maintenance.index') }}">بلاغات الصيانة</a> أو وثّقه هناك ثم أضف تكلفته هنا.</small></div>
   <div class="form-field"><label class="field-label">تاريخ الصيانة / العمل *</label><input type="date" name="work_date" value="{{ old('work_date', now('Asia/Riyadh')->toDateString()) }}" required></div>
   <div class="form-field wide"><label class="field-label">العمل / البيان *</label><input name="description" list="mcDescList" maxlength="500" value="{{ old('description') }}" placeholder="مثال: تغيير شطاف" required>
    <datalist id="mcDescList">@foreach(\App\Models\MaintenanceCostLine::DESCRIPTION_SUGGESTIONS as $d)<option value="{{ $d }}">@endforeach</datalist></div>
   <div class="form-field"><label class="field-label">الفني / العامل المنفذ</label><select name="worker_id"><option value="">غير محدد</option>@foreach($workers as $w)<option value="{{ $w->id }}" @selected((string)old('worker_id')===(string)$w->id)>{{ $w->name }} — {{ $w->roleLabel() }}</option>@endforeach</select></div>
   <div class="form-field"><label class="field-label">وحدة مختلفة (اختياري)</label><select name="unit_id"><option value="">الوحدة من الطلب تلقائياً</option>@foreach($units as $u)<option value="{{ $u->id }}">{{ $u->code }}</option>@endforeach</select><label style="font-size:12px;margin-top:4px;display:block"><input type="checkbox" name="is_common" value="1"> أعمال أجزاء مشتركة / عامة</label></div>
   <div class="form-field"><label class="field-label">تكلفة المواد</label><input type="number" step="0.001" min="0" name="material_cost" value="{{ old('material_cost') }}" placeholder="0"></div>
   <div class="form-field"><label class="field-label">تكلفة الأجور / المصنعية</label><input type="number" step="0.001" min="0" name="labor_cost" value="{{ old('labor_cost') }}" placeholder="0"></div>
   <div class="form-field"><label class="field-label">الكمية (عند الاقتضاء)</label><input type="number" step="0.001" min="0" name="quantity" value="{{ old('quantity') }}"></div>
   <div class="form-field"><label class="field-label">سعر الوحدة (عند الاقتضاء)</label><input type="number" step="0.001" min="0" name="unit_price" value="{{ old('unit_price') }}"></div>
   <div class="form-field wide"><label class="field-label">مرجع سند صرف قائم (اختياري)</label><select name="voucher_id"><option value="">بدون ربط بسند صرف الآن</option>@foreach($expenseVouchers as $ev)<option value="{{ $ev->id }}">{{ $ev->number }}{{ $ev->external_ref ? ' — مرجع خارجي '.$ev->external_ref : '' }}</option>@endforeach</select></div>
  </div>
  <small class="muted">الإجمالي = المواد + الأجور. إذا تُركت المواد فارغة وصُفّرت وأُدخلت الكمية وسعر الوحدة، تُحتسب تكلفة المواد تلقائياً = الكمية × سعر الوحدة. حالة الدفع تُقرأ من سندات الصرف المرحّلة فقط وتُعرض منفصلة عن حالة إنجاز العمل.</small>
  <div class="form-actions" style="margin-top:10px"><button class="btn btn-primary" type="submit">حفظ بند الصيانة في السجل</button></div>
 </form>
</section>
@endif

<section class="panel"><div class="panel-head"><h3>كشف تكلفة الصيانة التفصيلي</h3><span class="tiny-label">{{ $lines->total() }} بند</span></div>
 <div class="table-scroll"><table class="data-table mc-table">
  <thead><tr><th>تاريخ الصيانة</th><th>المبنى</th><th>الوحدة</th><th>البيان / العمل</th><th>الفني / العامل</th><th>المواد</th><th>الأجور</th><th>كمية × سعر</th><th>الإجمالي</th><th>حالة العمل</th><th>حالة الدفع (محاسبياً)</th><th>سند الصرف والمرجع</th></tr></thead>
  <tbody>
  @forelse($lines as $line)
   @php($postedVouchers = $line->ticket ? $line->ticket->vouchers->where('status','posted') : collect())
   <tr>
    <td dir="ltr">{{ $line->work_date?->format('Y-m-d') }}</td><td>{{ $line->property?->name }}</td><td>{{ $line->unit?->code ?: 'أجزاء مشتركة' }}</td>
    <td><strong>{{ $line->description }}</strong>@if($line->ticket)<br><small class="muted">{{ $line->ticket->reference ?: '#'.$line->ticket->id }}</small>@endif</td>
    <td>{{ $line->worker?->name ?: '—' }}</td>
    <td>{{ number_format((float)$line->material_cost,2) }}</td><td>{{ number_format((float)$line->labor_cost,2) }}</td>
    <td dir="ltr">{{ $line->quantity && $line->unit_price ? rtrim(rtrim((string)(float)$line->quantity,'0'),'.').' × '.number_format((float)$line->unit_price,2) : '—' }}</td>
    <td><b>{{ number_format((float)$line->total_cost,2) }}</b></td>
    <td><span class="mc-badge">{{ \App\Models\MaintenanceTicket::statusLabels()[$line->ticket?->status] ?? '—' }}</span></td>
    <td class="mc-pay">{{ $line->getAttribute('payment_state_label') }}<br><small class="muted">المرحّل للطلب: {{ number_format((float)$line->getAttribute('posted_voucher_total'),2) }}</small></td>
    <td>
     @if($line->voucher)<div>مرجع بند: <a href="{{ route('vouchers.show',$line->voucher) }}">{{ $line->voucher->number }}</a>@if($line->voucher->external_ref) ({{ $line->voucher->external_ref }})@endif</div>@endif
     @foreach($postedVouchers->reject(fn($v) => $line->voucher && (int)$v->id === (int)$line->voucher->id) as $v)<div><a href="{{ route('vouchers.show',$v) }}">{{ $v->number }}</a>@if($v->external_ref) ({{ $v->external_ref }})@endif</div>@endforeach
     @if(!$line->voucher && $postedVouchers->isEmpty())<span class="muted">لم يُصرف سند بعد</span>@endif
    </td>
   </tr>
  @empty<tr><td colspan="12" class="empty-small">لا توجد بنود في سجل تكلفة الصيانة ضمن الفلاتر الحالية.</td></tr>@endforelse
  </tbody>
  <tfoot><tr><th colspan="5">مجموع النتائج المطابقة للفلاتر</th><th>{{ number_format($totals['material'],2) }}</th><th>{{ number_format($totals['labor'],2) }}</th><th></th><th>{{ number_format($totals['total'],2) }}</th><th colspan="3"></th></tr></tfoot>
 </table></div>{{ $lines->links() }}</section>
@endsection
