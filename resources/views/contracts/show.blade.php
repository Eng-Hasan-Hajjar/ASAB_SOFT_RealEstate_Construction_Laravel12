@extends('layouts.app')
@section('title','قالب '.$t->name.' v'.$t->version)
@section('content')
<div class="page-heading"><div><span class="eyebrow">CLAUSE TEMPLATE · v{{ $t->version }}</span><h1>{{ $t->name }}</h1><p>{{ \App\Models\ContractTemplate::STATUS_LABELS[$t->status] }} · {{ \App\Models\ContractTemplate::APPLIES_TO[$t->applies_to] }} · مستخدم في {{ $usage }} عقد</p></div>
 <div class="doc-actions">@if($t->isEditable())<a class="btn btn-primary" href="{{ route('contracts.edit',$t->id) }}">تعديل المسودة</a>@else<form method="POST" action="{{ route('contracts.version',$t->id) }}">@csrf<button class="btn btn-outline">إنشاء نسخة جديدة</button></form>@endif<a class="btn btn-outline" href="{{ route('contracts.index') }}">القوالب</a></div></div>
<div class="content-grid">
<section class="panel"><div class="panel-head"><h3>البنود</h3></div>
 @foreach($t->clauses as $cl)<div style="margin-bottom:12px"><b>البند {{ $cl->sequence }}: {{ $cl->title }}</b>@if($cl->is_conditional)<small class="tiny-label"> (مشروط: {{ $cl->condition_note }})</small>@endif<p style="white-space:pre-line">{{ $cl->body }}</p></div>@endforeach
</section>
<section class="panel"><div class="panel-head"><h3>الحالة والاعتماد</h3></div>
 <dl class="details-list"><div><dt>مصدر النص</dt><dd>{{ $t->source_reference ?: '—' }}</dd></div><div><dt>المراجع القانوني</dt><dd>{{ $t->legal_reviewer ?: '—' }}</dd></div><div><dt>تاريخ المراجعة</dt><dd>{{ $t->legal_reviewed_on?->format('Y-m-d') ?: '—' }}</dd></div><div><dt>اعتمده في النظام</dt><dd>{{ $t->approver?->name ?? '—' }} {{ $t->approved_at?->format('Y-m-d') }}</dd></div></dl>
 @if($t->status==='draft')<form method="POST" action="{{ route('contracts.transition',$t->id) }}" style="margin-top:10px">@csrf<input type="hidden" name="to" value="pending_legal_approval"><button class="btn btn-primary">إرسال للمراجعة القانونية</button></form>@endif
 @if($t->status==='pending_legal_approval')
  <form method="POST" action="{{ route('contracts.transition',$t->id) }}" class="form-stack" style="margin-top:10px">@csrf<input type="hidden" name="to" value="approved">
   <label class="field-label">اسم المستشار/الجهة القانونية المراجِعة *</label><input name="legal_reviewer" required maxlength="160">
   <label class="field-label">تاريخ المراجعة *</label><input type="date" name="legal_reviewed_on" required max="{{ today()->toDateString() }}">
   <label class="field-label">مصدر النص المصرح به *</label><input name="source_reference" required maxlength="255" value="{{ $t->source_reference }}">
   <label class="checkbox-line"><input type="checkbox" name="confirm_licensed" value="1" required> أؤكد أن النص مراجَع قانونياً ومصرح باستخدامه، وأنه عقد داخلي لا يحل محل التوثيق في منصة إيجار.</label>
   <button class="btn btn-primary">اعتماد النسخة</button></form>
  <form method="POST" action="{{ route('contracts.transition',$t->id) }}" style="margin-top:6px">@csrf<input type="hidden" name="to" value="draft"><button class="btn btn-outline">إعادة للمسودة</button></form>
 @endif
 @if($t->status==='approved')<form method="POST" action="{{ route('contracts.transition',$t->id) }}" class="js-confirm" data-confirm="إيقاف هذا القالب للعقود الجديدة؟" style="margin-top:10px">@csrf<input type="hidden" name="to" value="retired"><button class="btn btn-outline">إيقاف (تقاعد)</button></form>@endif
 <h4 style="margin-top:14px">النسخ</h4><div class="simple-list">@foreach($versions as $v)<a class="simple-row" href="{{ route('contracts.show',$v->id) }}"><div><b>v{{ $v->version }}</b><small>{{ \App\Models\ContractTemplate::STATUS_LABELS[$v->status] }}</small></div></a>@endforeach</div>
</section></div>
@endsection
