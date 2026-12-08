@extends('layouts.app')
@section('title','الدعم الفني والوصول')
@section('content')
<div class="page-heading">
  <div><span class="eyebrow">SUPPORT ACCESS</span><h1>الدعم الفني والوصول إلى بياناتكم</h1>
  <p>لا يستطيع مالك المنصة (عصب سوفت) فتح بيانات شركتكم إلا بموافقة مدير الشركة، لغرض ومدة وصلاحيات محددة. يمكنكم سحب الموافقة في أي وقت، وكل طلب أثناء الجلسة مسجل هنا.</p></div>
  <a class="btn btn-outline" href="{{ route('settings.index') }}">الإعدادات</a>
</div>
@forelse($grants as $g)
<section class="panel" style="margin-bottom:14px">
  <div class="panel-head"><h3>طلب #{{ $g->id }} — {{ \App\Models\SupportAccessGrant::statusLabels()[$g->status] ?? $g->status }}</h3>
    <span class="tiny-label">{{ $g->created_at?->format('Y-m-d H:i') }} · {{ $g->requester?->name ?? 'عصب سوفت' }}</span></div>
  <p><b>السبب:</b> {{ $g->reason }}</p>
  <p class="tiny-label">الصلاحية المطلوبة: {{ \App\Models\SupportAccessGrant::scopeLabels()[$g->scope] }} · المدة: {{ $g->duration_minutes }} دقيقة
   @if($g->expires_at) · حتى {{ $g->expires_at->format('Y-m-d H:i') }}@endif @if($g->decider) · القرار: {{ $g->decider->name }}@endif @if($g->decision_note) — {{ $g->decision_note }}@endif</p>
  @if($canDecide && $g->status==='pending')
   <form method="POST" action="{{ route('support-access.approve',$g->id) }}" class="v11-qr-fields">@csrf
    <div><label class="field-label">الصلاحية الممنوحة</label><select name="scope" data-native><option value="read_only">قراءة فقط</option>@if($g->scope==='full')<option value="full">قراءة وتعديل (كما طُلب)</option>@endif</select></div>
    <div><label class="field-label">المدة (دقيقة، حتى {{ $g->duration_minutes }})</label><input type="number" name="duration_minutes" min="15" max="{{ $g->duration_minutes }}" value="{{ $g->duration_minutes }}" required></div>
    <div><label class="field-label">ملاحظة</label><input name="decision_note" maxlength="500"></div>
    <div><button class="btn btn-primary" type="submit">موافقة</button></div>
   </form>
   <form method="POST" action="{{ route('support-access.deny',$g->id) }}" style="margin-top:8px">@csrf<button class="btn btn-outline" type="submit">رفض</button></form>
  @elseif($canDecide && $g->isUsable())
   <form method="POST" action="{{ route('support-access.revoke',$g->id) }}" class="js-confirm" data-confirm="سحب الموافقة وإنهاء جلسة الدعم فوراً؟">@csrf<button class="btn btn-primary" type="submit">سحب الموافقة الآن</button></form>
  @endif
  @php($lines=$logs->get($g->id, collect()))
  @if($lines->isNotEmpty())
   <details class="v11-more"><summary>سجل الجلسة ({{ $lines->count() }})</summary>
    <ol class="v11-timeline">@foreach($lines as $l)<li><b dir="ltr">{{ $l->summary }}</b><small>{{ $l->created_at?->format('Y-m-d H:i:s') }} · {{ $l->action }}</small></li>@endforeach</ol>
   </details>
  @endif
</section>
@empty
<div class="empty-state"><strong>لا توجد طلبات دعم فني</strong><p>عند حاجة عصب سوفت للوصول لبياناتكم لحل مشكلة، سيظهر الطلب هنا للموافقة أو الرفض.</p></div>
@endforelse
@endsection
