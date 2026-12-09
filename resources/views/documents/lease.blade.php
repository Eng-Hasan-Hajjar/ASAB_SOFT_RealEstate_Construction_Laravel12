@extends('documents.layout')
@section('doc-title','نسخة داخلية لعقد إيجار')
@section('doc-number','رقم العقد الداخلي: '.$number)
@section('doc-body')
@php($snap=$lease->contractSnapshot)
{{-- V13: the internal print never claims to be the Ejar unified/registered contract. --}}
<div style="border:1px solid #0B2439;border-radius:8px;padding:8px 12px;margin-bottom:12px;font-size:12px;background:#f4f7fa">
 <b>نسخة داخلية صادرة من نظام الشركة</b> — ليست «عقد الإيجار الموحد» ولا تحمل صفة التوثيق في منصة إيجار ولا صفة السند التنفيذي.
 @if($lease->ejar_status==='registered' && $lease->ejar_contract_number)
  مرجع عقد إيجار المُدخل من الشركة: <b>{{ $lease->ejar_contract_number }}</b> بتاريخ {{ $lease->ejar_registered_on }} (مُدخل يدوياً — يُعتمد ما في منصة إيجار).
 @else
  لا يوجد مرجع توثيق في منصة إيجار مسجّل لهذا العقد.
 @endif
</div>
@if($snap && $snap->template_status!=='approved')
 <div style="border:2px solid #b7791f;color:#8a5a00;border-radius:8px;padding:8px 12px;margin-bottom:12px;text-align:center"><b>مسودة بنود غير معتمدة قانونياً</b> — ثُبتت من القالب «{{ $snap->template_name }}» v{{ $snap->template_version }} وهو بحالة {{ \App\Models\ContractTemplate::STATUS_LABELS[$snap->template_status] ?? $snap->template_status }}.</div>
@endif
<table class="doc-kv">
 <tr><td class="k">المؤجر / المُدار من</td><td>{{ $company->name }}{{ $lease->company_capacity ? ' — '.(\App\Models\Lease::CAPACITIES[$lease->company_capacity] ?? '') : '' }}</td><td class="k">المستأجر</td><td>{{ $contact?->name ?? '—' }}</td></tr>
 @if($lease->owner)<tr><td class="k">المالك</td><td colspan="3">{{ $lease->owner->name }}</td></tr>@endif
 <tr><td class="k">العقار / الوحدة</td><td>{{ $property?->name ?? '—' }} {{ $unit? ' / '.$unit->code : '' }}</td><td class="k">حالة العقد</td><td>{{ ['draft'=>'مسودة','active'=>'ساري','ended'=>'منتهي','cancelled'=>'ملغي'][$lease->status] ?? $lease->status }}</td></tr>
 <tr><td class="k">بداية العقد</td><td>{{ $lease->starts_on }}</td><td class="k">نهاية العقد</td><td>{{ $lease->ends_on }}</td></tr>
 <tr><td class="k">دورية السداد</td><td>{{ \App\Services\LeaseSchedule::CYCLE_LABELS[$lease->billing_cycle] ?? $lease->billing_cycle }}</td><td class="k">قيمة العقد الإجمالية</td><td>{{ $lease->contract_value!==null ? $company->money($lease->contract_value) : '—' }}</td></tr>
</table>
<div class="amount-box">
 <div>قيمة الدفعة الإيجارية الواحدة</div>
 <div class="amount">{{ $company->money($lease->rent_amount) }}</div>
 <div class="words">لا تشمل السعي ولا التأمين — يردان منفصلين أدناه.</div>
</div>
<table class="doc-table"><thead><tr><th>البند المالي المنفصل</th><th>المبلغ</th><th>الطبيعة</th></tr></thead><tbody>
 <tr><td>التأمين / الضمان</td><td>{{ $company->money($lease->securityDeposits->where('status','!=','cancelled')->sum('amount') ?: $lease->deposit) }}</td><td>قابل للاسترداد — {{ $lease->securityDeposits->first() ? (\App\Models\SecurityDeposit::HOLDERS[$lease->securityDeposits->first()->holder] ?? '') : 'جهة الحفظ حسب الاتفاق' }}</td></tr>
 @foreach($lease->commissions->where('status','!=','cancelled') as $cm)<tr><td>السعي / عمولة الوساطة ({{ \App\Models\BrokerageCommission::PAYER_ROLES[$cm->payer_role] ?? '' }})</td><td>{{ $company->money($cm->amount) }}</td><td>منفصلة عن الإيجار</td></tr>@endforeach
</tbody></table>
@if($lease->installments->whereIn('status',['scheduled','invoiced'])->isNotEmpty())
<table class="doc-table"><thead><tr><th>#</th><th>الاستحقاق</th><th>الفترة</th><th>المبلغ</th></tr></thead><tbody>
 @foreach($lease->installments->whereIn('status',['scheduled','invoiced']) as $i)<tr><td>{{ $i->sequence }}</td><td>{{ $i->due_on?->format('Y-m-d') }}</td><td>{{ $i->period_start?->format('Y-m-d') }} ← {{ $i->period_end?->format('Y-m-d') }}</td><td>{{ $company->money($i->amount) }}</td></tr>@endforeach
</tbody></table>
@endif
@if($snap)
 <h3 style="color:#0B2439;margin-top:16px">البنود والشروط (نسخة مثبتة بتاريخ {{ $snap->frozen_at?->format('Y-m-d') }} — {{ $snap->template_name }} v{{ $snap->template_version }})</h3>
 @foreach($snap->clauses as $cl)
  <div style="page-break-inside:avoid;margin-bottom:8px"><b>البند {{ $loop->iteration }}: {{ $cl['title'] }}</b>@if(!empty($cl['conditional']))<small> (بند مشروط: {{ $cl['condition_note'] }})</small>@endif<div style="white-space:pre-line">{{ $cl['body'] }}</div></div>
 @endforeach
 @foreach($snap->extra_clauses ?? [] as $extra)
  <div style="page-break-inside:avoid;margin-bottom:8px"><b>البند {{ count($snap->clauses) + $loop->iteration }} (إضافي داخلي):</b><div style="white-space:pre-line">{{ $extra }}</div></div>
 @endforeach
 @if($snap->legal_reviewer)<p style="font-size:11px;color:#66798c">مراجعة قانونية للقالب: {{ $snap->legal_reviewer }} بتاريخ {{ $snap->legal_reviewed_on?->format('Y-m-d') }}.</p>@endif
@else
 @if($lease->notes)<p><b>ملاحظات العقد:</b> {{ $lease->notes }}</p>@endif
 <p style="font-size:12px;color:#8a5a00">لم تُثبّت بنود معتمدة لهذا العقد بعد.</p>
@endif
<div class="sign-row">
 <div class="sign-cell">المؤجر / المفوض<br>.....................</div>
 <div class="sign-cell">المستأجر<br>.....................</div>
 <div class="sign-cell">الوسيط (إن وجد)<br>.....................</div>
</div>
@endsection
