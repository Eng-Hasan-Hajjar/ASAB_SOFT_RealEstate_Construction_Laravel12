@extends('layouts.app')
@section('title','دفعة التسليم '.$batch->reference)
@section('content')
<style>
 .ho-steps{display:flex;gap:10px;flex-wrap:wrap;margin:10px 0}
 .ho-steps span{padding:5px 12px;border-radius:999px;background:#f1f5f9;color:#475569;font-size:12px}
 .ho-steps .on{background:#0d2b40;color:#fff;font-weight:700}
 .ho-table{font-size:12px}.ho-table td,.ho-table th{padding:6px 8px}
 .ho-badge{padding:3px 10px;border-radius:999px;font-weight:700;font-size:12px;display:inline-block;background:#fef3c7;color:#92400e}
 .ho-conf{background:#dcfce7;color:#166534}
 @media print{.sidebar,.topbar,.no-print,nav,footer{display:none!important}.panel{box-shadow:none;border:none}body{background:#fff}}
</style>
<div class="page-heading">
 <div><span class="eyebrow">HANDOVER BATCH</span><h1>دفعة تسليم {{ $batch->reference }}</h1><p>الشركة: {{ $company->name }} · العملة: {{ $batch->currency }} · تاريخ التسليم المسجل: {{ $batch->handover_date?->format('Y-m-d') }}</p></div>
 <div class="doc-actions no-print">
  <a class="btn btn-outline" href="{{ route('handover.index') }}">← رجوع لقائمة التسليم</a>
  <button class="btn btn-outline" onclick="window.print()">🖨 طباعة ملخص الدفعة</button>
  <a class="btn btn-primary" href="{{ route('handover.pdf',$batch) }}">تنزيل PDF مجمّع</a>
  <a class="btn btn-dark" href="{{ route('handover.export',$batch) }}">تصدير CSV / Excel</a>
 </div>
</div>

@if(session('success'))<div class="soft-note no-print" style="background:#f0fdf4;border-color:#16a34a">{{ session('success') }}</div>@endif

<div class="ho-steps">
 <span class="{{ !in_array($batch->status,['prepared','confirmed'],true)?'on':'' }}">1. غير مُسلّم</span>
 <span class="{{ $batch->status==='prepared'?'on':'' }}">2. {{ $batch->status==='prepared'?'دفعة محضّرة (الحالة الحالية)':'دفعة محضّرة' }}</span>
 <span class="{{ $batch->status==='confirmed'?'on':'' }}">3. {{ $batch->status==='confirmed'?'تسليم مؤكد (الحالة الحالية)':'تسليم مؤكد' }}</span>
</div>

<section class="panel" style="margin-bottom:12px">
 <div class="table-scroll"><table class="data-table ho-table"><tbody>
  <tr><th style="width:180px">حالة الدفعة</th><td><span class="ho-badge {{ $batch->status==='confirmed'?'ho-conf':'' }}">{{ \App\Models\FinancialHandoverBatch::STATUS_LABELS[$batch->status] ?? $batch->status }}</span></td><th>أُعدّت بواسطة</th><td>{{ $batch->creator?->name }} — {{ $batch->created_at?->format('Y-m-d H:i') }}</td></tr>
  <tr><th>تاريخ التأكيد</th><td>{{ $batch->confirmed_at?->format('Y-m-d H:i') ?: 'لم يُؤكد بعد' }}</td><th>المستخدم المؤكِّد</th><td>{{ $batch->confirmer?->name ?: '—' }}</td></tr>
  @if($batch->notes)<tr><th>ملاحظات</th><td colspan="3">{{ $batch->notes }}</td></tr>@endif
 </tbody></table></div>
</section>

@if($batch->status==='prepared')
 <div class="soft-note no-print" style="background:#fffbeb;border-color:#d97706">
  <b>خطوة إلزامية للتأكيد:</b> فتح هذه الصفحة أو تنزيل PDF لا يُعد دليلاً على الطباعة أو التسليم الفعلي. بعد تسليم السندات فعلياً للمحاسب، اضغط الزر أدناه لتسجيل التسليم باسمك وتاريخه (لن ينشئ ذلك أي قيد محاسبي إضافي).
  <form method="POST" action="{{ route('handover.confirm',$batch) }}" class="js-confirm" data-confirm="تأكيد تسليم هذه الدفعة فعلياً للمحاسب؟ لن يُغيّر تأكيد التسليم القيود المحاسبية." style="margin-top:8px">@csrf<button class="btn btn-primary" type="submit">✓ تأكيد التسليم للمحاسب</button></form>
 </div>
@else
 <div class="soft-note" style="background:#f0fdf4;border-color:#16a34a">تم تأكيد تسليم هذه الدفعة بتاريخ {{ $batch->confirmed_at?->format('Y-m-d H:i') }} بواسطة {{ $batch->confirmer?->name }}. إعادة الطباعة أو تصدير PDF أدناه للأرشيف ولا تُنشئ تسليماً جديداً.</div>
@endif

<div class="finance-tiles">
 <div class="stat-card"><span>إجمالي سندات القبض</span><strong>{{ number_format($totals['receipt'],2) }} {{ $batch->currency }}</strong></div>
 <div class="stat-card"><span>إجمالي سندات الصرف</span><strong>{{ number_format($totals['disbursement'],2) }} {{ $batch->currency }}</strong></div>
 <div class="stat-card"><span>الصافي بالعملة {{ $batch->currency }}</span><strong>{{ number_format($totals['net'],2) }} {{ $batch->currency }}</strong><small class="muted">{{ $totals['count'] }} سند في الدفعة</small></div>
</div>

<section class="panel"><div class="panel-head"><h3>ملخص سندات الدفعة</h3><span class="tiny-label">مجموع كل نوع وعملة {{ $batch->currency }}</span></div>
 <div class="table-scroll"><table class="data-table ho-table">
  <thead><tr><th>#</th><th>رقم السند</th><th>المرجع الخارجي</th><th>التاريخ</th><th>النوع</th><th>الشركة</th><th>الطرف / البيان</th><th>المبلغ</th><th>الحالة الحالية</th><th class="no-print">سند PDF منفرد</th></tr></thead>
  <tbody>
  @foreach($batch->items as $item)
   <tr>
    <td>{{ $loop->iteration }}</td><td><a href="{{ route('vouchers.show',$item->voucher_id) }}" target="_blank">{{ $item->number }}</a></td><td dir="ltr">{{ $item->external_ref ?: '—' }}</td>
    <td dir="ltr">{{ $item->voucher_date?->format('Y-m-d') }}</td><td>{{ \App\Models\Voucher::TYPE_LABELS[$item->voucher_type] ?? $item->voucher_type }}</td>
    <td>{{ $company->name }}</td><td>{{ $item->party_name }}<br><small class="muted">{{ $item->description }}</small></td><td><strong>{{ number_format((float)$item->amount,2) }}</strong></td>
    <td>@if($item->voucher && $item->voucher->status!=='posted')<span style="color:#b91c1c;font-weight:700">تنبيه: {{ \App\Models\Voucher::STATUS_LABELS[$item->voucher->status] ?? $item->voucher->status }} لاحقاً (المبلغ أعلاه لقطة وقت التسليم)</span>@else<span class="muted">مرحّل</span>@endif</td>
    <td class="no-print"><a class="table-action" href="{{ route('vouchers.show',['voucher'=>$item->voucher_id,'pdf'=>1]) }}" target="_blank">PDF منفرد</a></td>
   </tr>
  @endforeach
  </tbody>
  <tfoot><tr><th colspan="7">الإجمالي</th><th>{{ number_format($totals['net'],2) }} {{ $batch->currency }}</th><th colspan="2">قبض {{ number_format($totals['receipt'],2) }} / صرف {{ number_format($totals['disbursement'],2) }}</th></tr></tfoot>
 </table></div></section>

<div style="margin-top:22px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:30px">
 <div>سُلّمت بواسطة: <b>{{ $batch->confirmer?->name ?: '................................' }}</b><br><span class="muted">التاريخ: {{ $batch->confirmed_at?->format('Y-m-d') ?: '................' }}</span></div>
 <div>استلمها المحاسب (توقيع وختم): ........................................</div>
</div>
<p class="muted" style="margin-top:14px">{{ $company->documentFooterText() }} · إقفال وثائقي تشغيلي وليس إقفال فترة محاسبية رسمية.</p>
@endsection
