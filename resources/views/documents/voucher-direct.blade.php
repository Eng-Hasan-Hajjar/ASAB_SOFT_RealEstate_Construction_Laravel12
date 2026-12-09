@extends('documents.layout')
@php($isReceipt = $voucher->voucher_type === 'receipt')
@php($methods = \App\Models\QuickReceipt::methodLabels())
@section('doc-title', $isReceipt ? 'سند قبض' : 'سند صرف')
@section('doc-number','رقم السند: '.$voucher->number)
@section('doc-body')
@if($voucher->status==='voided')
 <div style="border:2px solid #c00;color:#c00;border-radius:8px;padding:10px 14px;margin-bottom:12px;text-align:center"><b>سند ملغى</b> بتاريخ {{ $voucher->voided_at?->format('Y-m-d H:i') }}{{ $voucher->voider ? ' بواسطة '.$voucher->voider->name : '' }} — السبب: {{ $voucher->void_reason }}<br><small>أُلغي بقيد عكسي؛ السجل الأصلي محفوظ.</small></div>
@elseif($voucher->status==='pending_approval')
 <div style="border:2px solid #b7791f;color:#8a5a00;border-radius:8px;padding:10px 14px;margin-bottom:12px;text-align:center"><b>بانتظار الاعتماد</b> — لم يُرحّل ولم يؤثر في أي رصيد.</div>
@elseif($voucher->status==='rejected')
 <div style="border:2px solid #c00;color:#c00;border-radius:8px;padding:10px 14px;margin-bottom:12px;text-align:center"><b>سند مرفوض</b> — {{ $voucher->void_reason }}</div>
@endif
<table class="doc-kv">
 <tr><td class="k">{{ $isReceipt ? 'استلمنا من' : 'صُرف إلى' }}</td><td>{{ $voucher->party_name }}{{ $voucher->party_phone ? ' — '.$voucher->party_phone : '' }}</td><td class="k">التاريخ</td><td>{{ $voucher->voucher_date?->format('Y-m-d') }}</td></tr>
 <tr><td class="k">{{ $isReceipt ? 'نوع المقبوض' : 'تصنيف الصرف' }}</td><td>{{ $voucher->kindLabel() }}</td><td class="k">طريقة الدفع</td><td>{{ $methods[$voucher->method] ?? $voucher->method }}</td></tr>
 <tr><td class="k">الحساب</td><td>{{ $voucher->account?->name }}</td><td class="k">المكان</td><td>{{ $voucher->locationLabel() }}</td></tr>
 @if($voucher->lease)<tr><td class="k">العقد المرجعي</td><td>{{ $voucher->lease->contract_number }}</td><td class="k">المرجع</td><td>{{ $voucher->reference ?: '—' }}</td></tr>
 @elseif($voucher->reference)<tr><td class="k">المرجع</td><td colspan="3">{{ $voucher->reference }}</td></tr>@endif
 @if($voucher->commission)<tr><td class="k">سجل السعي</td><td colspan="3">{{ $voucher->commission->number }} — منفصل عن قيمة الإيجار</td></tr>@endif
 @if($voucher->deposit)<tr><td class="k">سجل التأمين</td><td colspan="3">{{ $voucher->deposit->number }} — {{ $isReceipt ? 'تأمين قابل للاسترداد (التزام وليس إيراداً)' : 'رد تأمين (تسوية التزام وليس مصروف تشغيل)' }}</td></tr>@endif
 @if($voucher->ticket)<tr><td class="k">طلب الصيانة</td><td colspan="3">{{ $voucher->ticket->reference ?: '#'.$voucher->ticket->id }} — {{ $voucher->ticket->title }}</td></tr>@endif
 @if($voucher->worker)<tr><td class="k">العامل</td><td colspan="3">{{ $voucher->worker->name }} — {{ $voucher->worker->roleLabel() }}</td></tr>@endif
 @if($voucher->kind==='owner_collection' || $voucher->kind==='owner_payout')<tr><td class="k">طبيعة المبلغ</td><td colspan="3">أمانة لحساب المالك {{ $voucher->contact?->name }} — ليست إيراداً للشركة</td></tr>@endif
</table>
<div class="amount-box">
 <div>{{ $isReceipt ? 'المبلغ المستلم' : 'المبلغ المصروف' }}</div>
 <div class="amount">{{ $company->money($voucher->amount) }}</div>
 <div class="words">{{ \App\Support\ArabicAmount::money($voucher->amount, $company->currency) }}</div>
</div>
<p><b>البيان:</b> {{ $voucher->description }}</p>
<p style="font-size:11px;color:#66798c">أنشأه: {{ $voucher->creator?->name ?? '—' }} · {{ $voucher->created_at?->format('Y-m-d H:i') }}@if($voucher->approver) · اعتمده: {{ $voucher->approver->name }} {{ $voucher->approved_at?->format('Y-m-d H:i') }}@endif</p>
<div class="sign-row">
 <div class="sign-cell">{{ $isReceipt ? 'المستلم' : 'المحاسب' }}<br>{{ $voucher->creator?->name ?? '.....................' }}</div>
 <div class="sign-cell">المعتمد<br>{{ $voucher->approver?->name ?? '.....................' }}</div>
 <div class="sign-cell">{{ $isReceipt ? 'توقيع الدافع' : 'توقيع المستلم' }}<br>.....................</div>
</div>
@unless($pdfMode ?? false)
<div class="no-print" style="margin-top:22px;padding-top:14px;border-top:1px dashed #c8d3de;font-family:Tahoma,Arial,sans-serif">
 <style>@media print{.no-print{display:none!important}}</style>
 <p><a href="{{ route('vouchers.index') }}">سجل السندات</a> · <a href="{{ route('vouchers.create',$voucher->voucher_type) }}">{{ $isReceipt ? 'سند قبض جديد' : 'سند صرف جديد' }}</a>@if($voucher->attachment_path) · <a href="{{ route('vouchers.attachment',$voucher->id) }}">📎 المرفق</a>@endif</p>
 @php($mgr = in_array(\App\Support\Workspace::role(),['company_admin','manager'],true))
 @if($voucher->status==='pending_approval' && $mgr)
  <form method="POST" action="{{ route('vouchers.approve',$voucher->id) }}" style="display:inline">@csrf<button type="submit" style="padding:8px 14px;border:1px solid #1F6FEB;color:#fff;background:#1F6FEB;border-radius:6px;cursor:pointer">اعتماد وترحيل</button></form>
  <form method="POST" action="{{ route('vouchers.reject',$voucher->id) }}" style="display:flex;gap:8px;margin-top:8px">@csrf<input name="reason" required minlength="5" maxlength="500" placeholder="سبب الرفض" style="flex:1;padding:8px;border:1px solid #c8d3de;border-radius:6px"><button type="submit" style="padding:8px 14px;border:1px solid #c00;color:#c00;background:#fff;border-radius:6px">رفض</button></form>
 @endif
 @if($voucher->status==='posted' && $mgr)
  <form method="POST" action="{{ route('vouchers.void',$voucher->id) }}" class="js-confirm" data-confirm="سيُلغى السند بقيد عكسي ولن يُحذف. متابعة؟" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">@csrf
   <label for="voidReason"><b>إلغاء السند</b></label>
   <input id="voidReason" name="reason" required minlength="5" maxlength="500" placeholder="سبب الإلغاء (إلزامي)" style="flex:1;min-width:220px;padding:8px;border:1px solid #c8d3de;border-radius:6px">
   <button type="submit" style="padding:8px 14px;border:1px solid #c00;color:#c00;background:#fff;border-radius:6px;cursor:pointer">إلغاء بقيد عكسي</button>
  </form>
 @endif
 @if(session('success'))<p style="color:#0a7a3a">{{ session('success') }}</p>@endif
 @if($errors->any())<p style="color:#c00">{{ $errors->first() }}</p>@endif
</div>
@endunless
@endsection
