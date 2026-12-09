@extends('layouts.app')
@section('title','قوالب بنود العقود')
@section('content')
<div class="page-heading"><div><span class="eyebrow">CONTRACT CLAUSE TEMPLATES</span><h1>قوالب بنود العقود الداخلية</h1><p>مكتبة بنود بإصدارات ثابتة. النسخة المعتمدة لا تُعدّل؛ أي تغيير ينشئ نسخة جديدة، والعقود السابقة تحتفظ بنصها كما ثُبّت.</p></div><a class="btn btn-primary" href="{{ route('contracts.create') }}">+ قالب جديد</a></div>
<div class="flash" role="status">⚖️ هذه قوالب لعقود <b>داخلية</b> لا تمثل «عقد الإيجار الموحد» الموثق في منصة إيجار. لا تُدخل نصاً رسمياً إلا من مصدر مصرح به وبعد مراجعة مستشار قانوني سعودي. مراجع للاطلاع: <a href="https://www.ejar.sa/ar/page/19420" target="_blank" rel="noopener">عقد إيجار السكني</a> · <a href="https://www.ejar.sa/ar/faq/368" target="_blank" rel="noopener">أسئلة تعديل العقد الموحد</a> · <a href="https://rega.gov.sa/" target="_blank" rel="noopener">الهيئة العامة للعقار</a>.</div>
<section class="panel table-panel"><div class="table-scroll"><table class="data-table"><thead><tr><th>القالب</th><th>النسخة</th><th>ينطبق على</th><th>البنود</th><th>الحالة</th><th>المراجعة القانونية</th><th></th></tr></thead><tbody>
@forelse($templates as $key=>$versions)@foreach($versions as $t)<tr><td>{{ $t->name }}</td><td>v{{ $t->version }}</td><td>{{ \App\Models\ContractTemplate::APPLIES_TO[$t->applies_to] ?? $t->applies_to }}</td><td>{{ $t->clauses_count }}</td><td><span class="status-pill">{{ \App\Models\ContractTemplate::STATUS_LABELS[$t->status] }}</span></td><td>{{ $t->legal_reviewer ? $t->legal_reviewer.' · '.$t->legal_reviewed_on?->format('Y-m-d') : '—' }}</td><td><a class="table-action" href="{{ route('contracts.show',$t->id) }}">عرض</a></td></tr>@endforeach
@empty<tr><td colspan="7" class="empty-small">لا توجد قوالب. أنشئ قالباً بالنص المصرح به لديكم؛ النظام لا يولّد صياغة قانونية.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
