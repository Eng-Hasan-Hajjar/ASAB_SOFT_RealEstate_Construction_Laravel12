@extends('layouts.app')
@section('title','مراقبة محادثات الوكيل')
@section('content')
<div class="page-heading">
  <div>
    <span class="eyebrow">AGENT MONITORING / PRIVATE</span>
    <h1>مراقبة محادثات الوكيل والإجراءات</h1>
    <p>سجل موحّد ومقيّد بشركتك لرسائل Telegram وWhatsApp والمساعد الويبي المسجّل ونتائج الإجراءات المتحقق منها. رموز التأكيد والتحقق وأسرار الربط تُحجب قبل الحفظ.</p>
  </div>
  <div class="doc-actions">
    @if((int)$company->id===2)<a class="btn btn-outline" href="{{ route('agent-operations.index') }}">ربط الحسابات والقنوات</a>@endif
    <a class="btn btn-outline" href="{{ route('activity-log.index') }}">سجل النشاطات</a>
    <a class="btn btn-outline" href="https://n8n.asabsoft.ai" target="_blank" rel="noopener noreferrer">تشغيلات n8n ↗</a>
  </div>
</div>

<section class="panel" style="margin-bottom:16px">
  <form method="GET" action="{{ route('agent-monitoring.index') }}" class="form-grid" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:12px">
    <div class="form-field"><label class="field-label" for="mChannel">القناة</label>
      <select id="mChannel" name="channel"><option value="">كل القنوات</option>@foreach(['telegram'=>'Telegram','whatsapp'=>'WhatsApp','web'=>'المساعد الويبي'] as $k=>$l)<option value="{{ $k }}" @selected(($f['channel']??'')===$k)>{{ $l }}</option>@endforeach</select></div>
    <div class="form-field"><label class="field-label" for="mStatus">حالة الإجراء</label>
      <select id="mStatus" name="status"><option value="">كل الحالات</option>@foreach(\App\Models\AgentInteraction::ACTION_STATES as $k=>$l)<option value="{{ $k }}" @selected(($f['status']??'')===$k)>{{ $l }}</option>@endforeach</select></div>
    <div class="form-field"><label class="field-label" for="mLinked">حالة ربط الحساب</label>
      <select id="mLinked" name="linked"><option value="">الكل</option>@foreach(\App\Models\AgentInteraction::LINKED_LABELS as $k=>$l)<option value="{{ $k }}" @selected(($f['linked']??'')===$k)>{{ $l }}</option>@endforeach</select></div>
    <div class="form-field"><label class="field-label" for="mConv">معرّف المحادثة</label>
      <input id="mConv" name="conversation" dir="ltr" maxlength="40" value="{{ $f['conversation']??'' }}" placeholder="c…"></div>
    <div class="form-field"><label class="field-label" for="mIntent">النية (intent)</label>
      <input id="mIntent" name="intent" dir="ltr" maxlength="60" value="{{ $f['intent']??'' }}"></div>
    <div class="form-field"><label class="field-label" for="mFrom">من تاريخ</label>
      <input id="mFrom" type="date" name="from" value="{{ $f['from']??'' }}"></div>
    <div class="form-field"><label class="field-label" for="mTo">إلى تاريخ</label>
      <input id="mTo" type="date" name="to" value="{{ $f['to']??'' }}"></div>
    <div class="form-field"><label class="field-label" for="mQ">بحث نصي</label>
      <input id="mQ" type="search" name="q" maxlength="120" value="{{ $f['q']??'' }}"></div>
    <div class="form-actions" style="grid-column:1/-1;margin:0;padding-top:10px">
      <button class="btn btn-primary" type="submit">تطبيق الفلاتر</button>
      <a class="btn btn-link" href="{{ route('agent-monitoring.index') }}">مسح الفلاتر</a>
      <span class="tiny-label">الاحتفاظ بالسجلات 90 يوماً كحد أقصى · النتائج: {{ $rows->total() }}</span>
    </div>
  </form>
</section>

<section class="panel table-panel">
  <div class="table-scroll">
    <table class="data-table" style="min-width:1080px">
      <thead><tr>
        <th>الوقت / القناة</th><th>المحادثة / الحساب</th><th>الرسالة الواردة</th><th>رد الوكيل</th><th>النية والإجراء</th><th>التحقق من قاعدة البيانات</th><th>الأداء والتتبّع</th>
      </tr></thead>
      <tbody>
      @forelse($rows as $r)
        <tr>
          <td style="white-space:nowrap"><span dir="ltr">{{ $r->created_at?->format('Y-m-d H:i:s') }}</span><br><span class="status-pill">{{ ['telegram'=>'Telegram','whatsapp'=>'WhatsApp','web'=>'Web'][$r->channel] ?? $r->channel }}</span></td>
          <td><b dir="ltr">{{ $r->conversation_id }}</b><br><small>{{ \App\Models\AgentInteraction::LINKED_LABELS[$r->linked_status] ?? $r->linked_status }}@if($r->principal_role) · {{ \App\Http\Controllers\AssistantController::ROLE_LABELS[$r->principal_role] ?? $r->principal_role }}@endif</small></td>
          <td style="max-width:260px;white-space:normal">{{ $r->message }}</td>
          <td style="max-width:320px;white-space:normal"><details><summary style="cursor:pointer">{{ mb_strimwidth($r->response, 0, 140, '…') }}</summary><div style="margin-top:8px;white-space:pre-wrap">{{ $r->response }}</div></details></td>
          <td><span dir="ltr">{{ $r->intent }}</span><br><span class="status-pill">{{ \App\Models\AgentInteraction::ACTION_STATES[$r->action_state] ?? $r->action_state }}</span>@if($r->action_status)<br><small>{{ $r->action_status }}</small>@endif</td>
          <td>@if($r->db_verified)<strong style="color:#0a7a3a">متحقق ✓</strong>@else<span class="muted">لا ينطبق / قراءة</span>@endif @if($r->record_ref)<br><small>{{ $r->record_ref }}</small>@endif</td>
          <td style="white-space:nowrap"><span dir="ltr">{{ $r->duration_ms }} ms</span><br><small dir="ltr">{{ $r->trace_id ?: '—' }}</small></td>
        </tr>
      @empty
        <tr><td colspan="7" class="empty-small">لا توجد محادثات مطابقة للفلاتر بعد.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  {{ $rows->links() }}
</section>
@endsection
