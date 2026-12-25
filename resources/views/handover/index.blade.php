@extends('layouts.app')
@section('title','التسليم المالي اليومي للمحاسب')
@section('content')
<style>
 .ho-table{font-size:12.5px}.ho-table td,.ho-table th{padding:7px 8px}
 .ho-st{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#fef3c7;color:#92400e}
 .ho-conf{background:#dcfce7;color:#166534}
</style>
<div class="page-heading">
 <div><span class="eyebrow">DAILY ACCOUNTANT HANDOVER</span><h1>التسليم المالي اليومي للمحاسب</h1><p>يجمع السندات المرحّلة في دفعات مرقّمة للتسليم إلى المحاسب للترحيل في البرنامج المحاسبي الخارجي. <b>إقفال وثائقي تشغيلي فقط</b> — لا يُنشئ قيوداً ولا يقفل فترة محاسبية.</p></div>
</div>
@if(session('success'))<div class="soft-note" style="border-color:#16a34a;background:#f0fdf4">{{ session('success') }}</div>@endif
@if($errors->any())<div class="soft-note" style="border-color:#dc2626;background:#fef2f2;color:#991b1b">{{ $errors->first() }}</div>@endif

<div class="soft-note">تُعرض جميع السندات المرحّلة غير المُسلّمة بما فيها الأقدم بشكل افتراضي. فتح الطباعة أو ملف PDF <b>لا يُعد دليلاً على الطباعة أو التسليم</b>؛ التسليم لا يُسجّل إلا بضغط «تأكيد التسليم» داخل الدفعة.</div>

<form class="period-toolbar panel" method="GET" action="{{ route('handover.index') }}">
 <div><label class="field-label">نوع السند</label><select name="type"><option value="">الكل (قبض وصرف)</option><option value="receipt" @selected(($f['type']??'')==='receipt')>سندات قبض فقط</option><option value="disbursement" @selected(($f['type']??'')==='disbursement')>سندات صرف فقط</option></select></div>
 <div><label class="field-label">من تاريخ (اختياري)</label><input type="date" name="from" value="{{ empty($f['include_all'])?($f['from']??''):'' }}"></div>
 <div><label class="field-label">إلى تاريخ</label><input type="date" name="to" value="{{ $f['to']??$defaultDate }}"></div>
 <div><label class="field-label">الحساب</label><select name="account_id"><option value="">كل الصناديق والبنوك</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected((string)($f['account_id']??'')===(string)$a->id)>{{ $a->name }}</option>@endforeach</select></div>
 <div><label class="field-label">بحث بالرقم أو المرجع الخارجي أو البيان</label><input name="q" value="{{ $f['q']??'' }}"></div>
 <button class="btn btn-primary">تحديث</button><a class="btn btn-outline" href="{{ route('handover.index') }}">عرض كل غير المُسلّم</a>
</form>

@if($olderCount>0)
 <div class="soft-note" style="background:#fffbeb;border-color:#d97706;color:#92400e">تنبيه: يوجد <b>{{ $olderCount }}</b> سند غير مُسلّم أقدم من تاريخ «من» المحدد ومُخفى بهذا الفلتر اليدوي. <a href="{{ request()->fullUrlWithQuery(['from'=>null,'include_all'=>1]) }}"><b>اضغط هنا لتضمين كل السندات الأقدم الآن</b></a>.</div>
@endif

<div class="finance-tiles">
 <div class="stat-card"><span>سندات قبض غير مُسلّمة (النتائج)</span><strong>{{ $company->money($pendingTotals['receipt']) }}</strong><small class="muted">{{ $pendingTotals['receipt_n'] }} سند</small></div>
 <div class="stat-card"><span>سندات صرف غير مُسلّمة (النتائج)</span><strong>{{ $company->money($pendingTotals['disbursement']) }}</strong><small class="muted">{{ $pendingTotals['disbursement_n'] }} سند</small></div>
 <div class="stat-card"><span>الصافي النقدي للدفعة المرشحة</span><strong>{{ $company->money($pendingTotals['receipt']-$pendingTotals['disbursement']) }} </strong><small class="muted">العملة {{ $pendingTotals['currency'] }}</small></div>
</div>

<form method="POST" action="{{ route('handover.store') }}">@csrf
<section class="panel">
 <div class="panel-head"><div class="form-grid" style="align-items:end">
  <div class="form-field"><label class="field-label">تاريخ التسليم *</label><input type="date" name="handover_date" value="{{ old('handover_date',$defaultDate) }}" required></div>
  <div class="form-field wide"><label class="field-label">ملاحظة الدفعة (اختياري)</label><input name="notes" maxlength="1000" placeholder="مثال: تسليم سندات يوم {{ $defaultDate }} للمحاسب"></div>
  <div class="form-field"><button class="btn btn-primary" type="submit">إعداد دفعة محضّرة من المحدد</button></div>
 </div><span class="tiny-label">السندات غير المحددة تبقى في «غير مُسلّم» للدفعة التالية تلقائياً.</span></div>
 <div class="table-scroll"><table class="data-table ho-table">
  <thead><tr><th><input type="checkbox" id="hoCheckAll" title="تحديد الكل المعروض في الصفحة"></th><th>رقم السند</th><th>المرجع الخارجي</th><th>التاريخ</th><th>النوع</th><th>المبلغ</th><th>الحساب</th><th>الطرف والبيان</th></tr></thead>
  <tbody>
  @forelse($vouchers as $v)
   <tr>
    <td><input type="checkbox" name="voucher_ids[]" value="{{ $v->id }}" class="ho-chk"></td>
    <td><a href="{{ route('vouchers.show',$v) }}" target="_blank">{{ $v->number }}</a></td><td dir="ltr">{{ $v->external_ref ?: '—' }}</td>
    <td dir="ltr">{{ $v->voucher_date?->format('Y-m-d') }}</td>
    <td><span class="ho-st {{ $v->voucher_type==='receipt'?'ho-conf':'' }}">{{ $v->voucher_type==='receipt'?'قبض':'صرف' }}</span></td>
    <td><strong>{{ number_format((float)$v->amount,2) }}</strong></td><td>{{ $v->account?->name }}</td>
    <td><small>{{ $v->party_name }}</small> — {{ \Illuminate\Support\Str::limit($v->description,70) }}</td>
   </tr>
  @empty<tr><td colspan="8" class="empty-small">لا توجد سندات مرحّلة غير مُسلّمة ضمن الفلاتر الحالية. (الدفعات السابقة أدناه.)</td></tr>@endforelse
  </tbody>
 </table></div>
 {{ $vouchers->links() }}
</section>
</form>

<section class="panel" style="margin-top:18px">
 <div class="panel-head"><h3>دفعات التسليم السابقة (محضّرة ومؤكدة)</h3><span class="tiny-label">إعادة طباعة الدفعة لا تُنشئ تسليماً أو قيداً جديداً</span></div>
 <div class="table-scroll"><table class="data-table ho-table">
  <thead><tr><th>مرجع الدفعة</th><th>تاريخ التسليم</th><th>الحالة</th><th>عدد السندات</th><th>إجمالي القبض</th><th>إجمالي الصرف</th><th>الصافي / العملة</th><th>أُعدّت بواسطة</th><th>التأكيد بواسطة</th></tr></thead>
  <tbody>
  @forelse($batches as $b)
   @php($bt = $b->totals())
   <tr><td><a href="{{ route('handover.show',$b) }}"><b>{{ $b->reference }}</b></a></td><td dir="ltr">{{ $b->handover_date?->format('Y-m-d') }}</td>
    <td><span class="ho-st {{ $b->status==='confirmed'?'ho-conf':'' }}">{{ \App\Models\FinancialHandoverBatch::STATUS_LABELS[$b->status] ?? $b->status }}</span></td>
    <td>{{ $bt['count'] }}</td><td>{{ number_format($bt['receipt'],2) }}</td><td>{{ number_format($bt['disbursement'],2) }}</td><td>{{ number_format($bt['net'],2) }} {{ $b->currency }}</td>
    <td>{{ $b->creator?->name ?: '—' }}</td><td>{{ $b->status==='confirmed' ? ($b->confirmer?->name.' · '.$b->confirmed_at?->format('Y-m-d H:i')) : 'لم تُؤكد بعد' }}</td></tr>
  @empty<tr><td colspan="9" class="empty-small">لم تُنشأ دفعات تسليم بعد.</td></tr>@endforelse
  </tbody>
 </table></div>
</section>
@endsection
@push('scripts')<script>document.addEventListener('DOMContentLoaded',()=>{const all=document.getElementById('hoCheckAll');if(all)all.addEventListener('change',()=>document.querySelectorAll('.ho-chk').forEach(c=>c.checked=all.checked));});</script>@endpush
