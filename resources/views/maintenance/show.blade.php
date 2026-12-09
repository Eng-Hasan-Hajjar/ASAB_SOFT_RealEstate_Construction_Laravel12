@extends('layouts.app')
@section('title','طلب صيانة '.$record->reference)
@section('content')
@php($canWrite=\App\Support\ModuleRegistry::canWrite(\App\Support\Workspace::role(),'tickets'))
@php($company=\App\Support\Workspace::company())
<div class="page-heading">
  <div><span class="eyebrow">MAINTENANCE · {{ $record->reference }}</span><h1>{{ $record->title }}</h1>
  <p>{{ $record->property?->name }}{{ $record->unit ? ' / '.$record->unit->code : ' — الأجزاء المشتركة (بدون وحدة)' }}{{ $record->contact ? ' · '.$record->contact->name : '' }}</p></div>
  <div class="doc-actions">
   @if($finance)<a class="btn btn-primary" href="{{ route('vouchers.create',['type'=>'disbursement','maintenance_ticket_id'=>$record->id]) }}">سند صرف لهذا الطلب</a>@endif
   @if($canWrite)<a class="btn btn-outline" href="{{ route('modules.edit',['tickets',$record->id]) }}">تعديل البيانات</a>@endif
   <a class="btn btn-outline" href="{{ route('maintenance.index') }}">لوحة الصيانة</a>
  </div>
</div>
<div class="content-grid">
<section class="panel detail-panel">
  <h3>بيانات الطلب</h3>
  <dl class="details-list">
    <div><dt>الحالة</dt><dd><span class="status-pill">{{ $labels[$record->status] ?? $record->status }}</span></dd></div>
    <div><dt>الأولوية</dt><dd>{{ ['low'=>'منخفضة','medium'=>'متوسطة','high'=>'عالية','urgent'=>'عاجلة'][$record->priority] ?? $record->priority }}</dd></div>
    <div><dt>نوع المشكلة</dt><dd>{{ \App\Models\MaintenanceTicket::CATEGORIES[$record->category] ?? '—' }}</dd></div>
    <div><dt>مصدر البلاغ</dt><dd>{{ \App\Models\MaintenanceTicket::SOURCES[$record->reporter_source ?? ''] ?? ($record->source==='phone_portal' ? 'المستأجر عبر الجوال (متحقق منه)' : 'موظف') }}</dd></div>
    <div><dt>مقدم البلاغ</dt><dd>{{ $record->reporter_name ?: ($record->contact?->name ?? '—') }}{{ $record->reporter_phone ? ' · '.$record->reporter_phone : '' }}</dd></div>
    <div><dt>الموظف المسؤول</dt><dd>{{ $record->assignee?->name ?? '—' }}</dd></div>
    <div><dt>المسؤول الميداني / الحارس</dt><dd>{{ $record->responsibleWorker?->name ?? '—' }}{{ $record->responsibleWorker?->phone ? ' · '.$record->responsibleWorker->phone : '' }}</dd></div>
    <div><dt>الفني المنفذ</dt><dd>{{ $record->worker?->name ?? '—' }}{{ $record->worker ? ' · '.$record->worker->roleLabel() : '' }}@if($record->worker?->whatsappLink()) · <a href="{{ $record->worker->whatsappLink() }}" target="_blank" rel="noopener">واتساب (يدوي)</a>@endif</dd></div>
    <div><dt>العقد</dt><dd>{{ $record->lease?->contract_number ?? '—' }}</dd></div>
    <div><dt>موعد التنفيذ</dt><dd>{{ $record->scheduled_on?->format('Y-m-d') ?: '—' }}</dd></div>
    <div><dt>الاستحقاق</dt><dd>{{ $record->due_on ?: '—' }}</dd></div>
    <div><dt>الرسوم</dt><dd>{{ $record->is_billable ? 'قابلة للفوترة يدوياً' : 'صيانة اعتيادية مجانية — بلا رسوم' }}</dd></div>
    <div><dt>من يتحمل التكلفة</dt><dd>{{ \App\Models\MaintenanceTicket::COST_BEARERS[$record->cost_bearer ?? ''] ?? 'غير محدد (لا يُحمّل المستأجر تلقائياً)' }}{{ $record->cost_bearer_reference ? ' — '.$record->cost_bearer_reference : '' }}</dd></div>
    @if($finance)
    <div><dt>التكلفة المتوقعة</dt><dd>{{ $record->estimated_cost!==null ? $company->money($record->estimated_cost) : '—' }}</dd></div>
    <div><dt>التكلفة الفعلية</dt><dd>{{ $company->money($record->actualCost()) }} <small class="tiny-label">من سندات الصرف المرحّلة فقط</small></dd></div>
    @endif
  </dl>
  @if($record->description)<p style="margin-top:12px;white-space:pre-line">{{ $record->description }}</p>@endif
  @if($canWrite)
  <form method="POST" action="{{ route('maintenance.update',$record->id) }}" class="form-stack" style="margin-top:16px">
    @csrf @method('PATCH')
    <label class="field-label" for="mtStatus">الحالة</label>
    <select id="mtStatus" name="status" data-native>@foreach($labels as $k=>$l)<option value="{{ $k }}" @selected($record->status===$k)>{{ $l }}</option>@endforeach</select>
    <label class="field-label" for="mtAssignee">الموظف المسؤول عن المتابعة</label>
    <select id="mtAssignee" name="assigned_to" data-searchable><option value="">بدون مسؤول</option>@foreach($staff as $u)<option value="{{ $u->id }}" @selected((int)$record->assigned_to===$u->id)>{{ $u->name }}</option>@endforeach</select>
    <label class="field-label" for="mtWorker">الفني المنفذ</label>
    <select id="mtWorker" name="worker_id" data-searchable><option value="">بدون منفذ</option>@foreach($workers as $w)<option value="{{ $w->id }}" @selected((int)$record->worker_id===$w->id)>{{ $w->name }} — {{ $w->roleLabel() }}</option>@endforeach</select>
    <label class="field-label" for="mtResp">المسؤول الميداني / الحارس</label>
    <select id="mtResp" name="responsible_worker_id" data-searchable><option value="">بدون</option>@foreach($workers as $w)<option value="{{ $w->id }}" @selected((int)$record->responsible_worker_id===$w->id)>{{ $w->name }} — {{ $w->roleLabel() }}</option>@endforeach</select>
    <label class="field-label" for="mtSched">موعد التنفيذ</label><input id="mtSched" type="date" name="scheduled_on" value="{{ $record->scheduled_on?->format('Y-m-d') }}">
    @if($finance)<label class="field-label" for="mtEst">التكلفة المتوقعة</label><input id="mtEst" type="number" step="0.001" min="0" name="estimated_cost" value="{{ $record->estimated_cost }}">@endif
    <label class="field-label" for="mtBearer">من يتحمل التكلفة</label>
    <select id="mtBearer" name="cost_bearer" data-native><option value="">غير محدد</option>@foreach(\App\Models\MaintenanceTicket::COST_BEARERS as $k=>$l)<option value="{{ $k }}" @selected($record->cost_bearer===$k)>{{ $l }}</option>@endforeach</select>
    <input name="cost_bearer_reference" maxlength="255" value="{{ $record->cost_bearer_reference }}" placeholder="مرجع الاتفاق/المستند (إلزامي إذا كان المستأجر)">
    <label class="field-label" for="mtNote">ملاحظة للسجل</label>
    <input id="mtNote" name="event_note" maxlength="1000">
    <button class="btn btn-primary" type="submit">حفظ التحديث</button>
  </form>
  @endif
</section>
<section class="panel" aria-labelledby="mtLog">
  <div class="panel-head"><h3 id="mtLog">سجل النشاط</h3></div>
  <ol class="v11-timeline">
    @forelse($record->events as $e)
      <li><b>@switch($e->event)@case('created')إنشاء الطلب@break @case('status')تغيير الحالة: {{ $labels[$e->from_status] ?? $e->from_status }} ← {{ $labels[$e->to_status] ?? $e->to_status }}@break @case('assigned')تكليف@break @default ملاحظة @endswitch</b>
        @if($e->note)<span> — {{ $e->note }}</span>@endif
        <small>{{ $e->created_at?->format('Y-m-d H:i') }} · {{ $e->user?->name ?? ($record->source==='phone_portal' ? 'المستأجر' : 'النظام') }}</small></li>
    @empty
      <li class="empty-small">لا يوجد نشاط مسجل (طلب سابق للإصدار 11).</li>
    @endforelse
  </ol>
  <div class="panel-head" style="margin-top:16px"><h3>الصور والمستندات</h3></div>
  <div class="simple-list">@forelse($record->attachments as $a)<a class="simple-row" href="{{ route('maintenance.attachment',[$record->id,$a->id]) }}" target="_blank"><div><b>{{ $a->original_name }}</b><small>{{ number_format($a->size/1024,0) }} KB · {{ $a->created_at?->format('Y-m-d') }}</small></div></a>@empty<div class="empty-small">لا توجد مرفقات.</div>@endforelse</div>
  @if($canWrite || $finance)
  <form method="POST" action="{{ route('maintenance.upload',$record->id) }}" enctype="multipart/form-data" style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap">@csrf<input type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" required><button class="btn btn-outline" type="submit">رفع</button></form>
  @endif
</section>
</div>
<div class="content-grid" style="margin-top:18px">
@if($finance)
<section class="panel"><div class="panel-head"><h3>سندات الصرف المرتبطة</h3><span class="tiny-label">تظهر هنا وفي الحركات المالية وتفاصيل العقار/الوحدة مرة واحدة</span></div>
 <div class="simple-list">@forelse($vouchers as $v)<a class="simple-row" href="{{ route('vouchers.show',$v->id) }}" target="_blank"><div><b>{{ $v->number }} — {{ $v->kindLabel() }}</b><small>{{ $v->voucher_date?->format('Y-m-d') }} · {{ \App\Models\Voucher::STATUS_LABELS[$v->status] }} · {{ $v->party_name }}</small></div><span>{{ $company->money($v->amount) }}</span></a>@empty<div class="empty-small">لا توجد سندات صرف.</div>@endforelse</div></section>
@endif
<section class="panel"><div class="panel-head"><h3>الحراس والمسؤولون في العقار</h3></div>
 <div class="simple-list">@forelse($guards as $g)<div class="simple-row"><div><b>{{ $g->worker?->name }}</b><small>{{ \App\Models\WorkerAssignment::ROLES[$g->role] ?? $g->role }} · منذ {{ $g->starts_on?->format('Y-m-d') }}{{ $g->worker?->phone ? ' · '.$g->worker->phone : '' }}</small></div></div>@empty<div class="empty-small">لا يوجد حارس/مسؤول مكلّف بالعقار.</div>@endforelse</div>
 @if($record->tasks->isNotEmpty())<div class="panel-head" style="margin-top:12px"><h3>مهام مرتبطة</h3></div>
 <div class="simple-list">@foreach($record->tasks as $t)<div class="simple-row"><div><b>{{ $t->title }}</b><small>{{ $t->worker?->name ?? 'غير مسندة' }} · {{ \App\Models\WorkerTask::STATUS_LABELS[$t->status] }}{{ $t->due_on ? ' · '.$t->due_on->format('Y-m-d') : '' }}</small></div></div>@endforeach</div>@endif
</section>
</div>
@endsection
