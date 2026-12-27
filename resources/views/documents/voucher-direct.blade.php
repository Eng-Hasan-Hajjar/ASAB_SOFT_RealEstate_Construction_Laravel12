@extends('documents.layout')
@php($isReceipt = $voucher->voucher_type === 'receipt')
@section('doc-title', $isReceipt ? 'سند قبض' : 'سند صرف')
@section('doc-number','رقم السند الآلي: '.$voucher->number)
@section('doc-body')
@if($voucher->status==='voided')
 <div class="doc-banner" style="border:2px solid #c00;color:#c00"><b>سند ملغى</b> بتاريخ {{ $voucher->voided_at?->format('Y-m-d H:i') }}{{ $voucher->voider ? ' بواسطة '.$voucher->voider->name : '' }} — السبب: {{ $voucher->void_reason }}<br><small>أُلغي بقيد عكسي؛ السجل الأصلي محفوظ.</small></div>
@elseif($voucher->status==='pending_approval')
 <div class="doc-banner" style="border:2px solid #b7791f;color:#8a5a00;background:#fffaf0"><b>بانتظار الاعتماد</b> — لم يُرحّل ولم يؤثر في أي رصيد.</div>
@elseif($voucher->status==='rejected')
 <div class="doc-banner" style="border:2px solid #c00;color:#c00"><b>سند مرفوض</b> — {{ $voucher->void_reason }}</div>
@endif
<table class="doc-kv">
 <tr><td class="k">{{ $isReceipt ? 'استلمنا من' : 'صُرف إلى' }}</td><td>{{ $voucher->party_name }}{{ $voucher->party_phone ? ' — '.$voucher->party_phone : '' }}</td><td class="k">التاريخ</td><td><span dir="ltr">{{ $voucher->voucher_date?->format('Y-m-d') }}</span></td></tr>
 <tr><td class="k">{{ $isReceipt ? 'نوع المقبوض' : 'تصنيف الصرف' }}</td><td>{{ $voucher->kindLabel() }}</td><td class="k">طريقة الدفع</td><td>{{ \App\Support\PaymentMethods::label($company->id, $voucher->method) }}</td></tr>
 <tr><td class="k">الحساب المالي</td><td>{{ $voucher->account?->name }}</td><td class="k">المكان</td><td>{{ $voucher->locationLabel() }}</td></tr>
 <tr><td class="k">الرقم المرجعي الخارجي</td><td>{{ $voucher->external_ref ?: '—' }}</td><td class="k">مرجع التحويل / الإيصال</td><td>{{ $voucher->reference ?: '—' }}</td></tr>
 @if($voucher->lease)<tr><td class="k">العقد المرجعي</td><td colspan="3">{{ $voucher->lease->contract_number }}</td></tr>@endif
 @if($voucher->commission)<tr><td class="k">سجل السعي</td><td colspan="3">{{ $voucher->commission->number }} — منفصل عن قيمة الإيجار</td></tr>@endif
 @if($voucher->deposit)<tr><td class="k">سجل التأمين</td><td colspan="3">{{ $voucher->deposit->number }} — {{ $isReceipt ? 'تأمين قابل للاسترداد (التزام وليس إيراداً)' : 'رد تأمين (تسوية التزام وليس مصروف تشغيل)' }}</td></tr>@endif
 @if($voucher->ticket)<tr><td class="k">طلب الصيانة</td><td colspan="3">{{ $voucher->ticket->reference ?: '#'.$voucher->ticket->id }} — {{ $voucher->ticket->title }}</td></tr>@endif
 @if($voucher->worker)<tr><td class="k">العامل</td><td colspan="3">{{ $voucher->worker->name }} — {{ $voucher->worker->roleLabel() }}</td></tr>@endif
 @if($voucher->kind==='owner_collection' || $voucher->kind==='owner_payout')<tr><td class="k">طبيعة المبلغ</td><td colspan="3">أمانة لحساب المالك {{ $voucher->contact?->name }} — ليست إيراداً للشركة</td></tr>@endif
@if($voucher->coverage_from || $voucher->coverage_to)
 <tr><td class="k">فترة تغطية الإيجار (اختياري)</td><td colspan="3"><span dir="ltr">{{ $voucher->coverage_from?->format('Y-m-d') ?? '—' }} → {{ $voucher->coverage_to?->format('Y-m-d') ?? '—' }}</span></td></tr>
@endif
</table>
<div class="amount-box">
 <div>{{ $isReceipt ? 'المبلغ المستلم' : 'المبلغ المصروف' }}</div>
 <div class="amount">{{ $company->money($voucher->amount) }}</div>
 <div class="words">{{ \App\Support\ArabicAmount::money($voucher->amount, $company->currency) }}</div>
</div>
<p style="margin:8px 0"><b>البيان:</b> {{ $voucher->description }}</p>
@if($isReceipt)<p style="font-size:10px;color:#52687c;margin:4px 0">سند قبض مباشر — وثيقة تحصيل مستقلة عن ذمم الإيجار، ومرجعها الخارجي (في النظام المحاسبي الخارجي عند وجوده) يُعرض أعلاه.</p>@endif
<p style="font-size:11px;color:#52687c;margin:6px 0 0">أنشأه: {{ $voucher->creator?->name ?? '—' }} · {{ $voucher->created_at?->format('Y-m-d H:i') }}@if($voucher->approver) · اعتمده: {{ $voucher->approver->name }} {{ $voucher->approved_at?->format('Y-m-d H:i') }}@endif</p>
<table class="doc-sign" role="presentation">
 <tr>
  <td><div class="line"><span class="lbl">{{ $isReceipt ? 'المستلم' : 'المحاسب' }}</span><span class="nm">{{ $voucher->creator?->name ?: '.........................' }}</span></div></td>
  <td style="width:22px"></td>
  <td><div class="line"><span class="lbl">المعتمد</span><span class="nm">{{ $voucher->approver?->name ?: '.........................' }}</span></div></td>
  <td style="width:22px"></td>
  <td><div class="line"><span class="lbl">{{ $isReceipt ? 'توقيع الدافع' : 'توقيع المستلم' }}</span><span class="nm">.........................<br>التوقيع والختم</span></div></td>
 </tr>
</table>
@unless($pdfMode ?? false)
<div class="no-print" style="margin:22px auto 0;max-width:820px;padding:14px 18px;border:1px dashed #c8d3de;border-radius:10px;background:#f8fafc;font-family:Tahoma,Arial,sans-serif">
 <p style="margin:0 0 10px"><a href="{{ route('vouchers.index') }}">سجل السندات</a> · <a href="{{ route('vouchers.create',$voucher->voucher_type) }}">{{ $isReceipt ? 'سند قبض جديد' : 'سند صرف جديد' }}</a>@if($voucher->attachment_path) · <a href="{{ route('vouchers.attachment',$voucher->id) }}">المرفق</a>@endif</p>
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
