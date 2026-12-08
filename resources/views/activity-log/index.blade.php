@extends('layouts.app')
@section('title','سجل النشاطات')
@section('content')
<div class="page-heading">
  <div>
    <span class="eyebrow">ASAB OPERATIONS / AUDIT TRAIL</span>
    <h1>سجل النشاطات</h1>
    <p>توثيق تلقائي للإضافة والتعديل والحذف والاسترجاع والعمليات الحساسة — للعرض فقط ولا يمكن تعديله.</p>
  </div>
</div>

<section class="panel">
  <form method="GET" action="{{ route('activity-log.index') }}" class="filters-bar">
    <div class="field"><label>بحث</label><input type="search" name="q" value="{{ $data['q'] ?? '' }}" maxlength="150" placeholder="في الوصف..."></div>
    <div class="field"><label>نوع العملية</label>
      <select name="action"><option value="">الكل</option>
        @foreach($actions as $action)<option value="{{ $action }}" @selected(($data['action'] ?? '') === $action)>{{ $action }}</option>@endforeach
      </select>
    </div>
    <div class="field"><label>القسم</label>
      <select name="entity_type"><option value="">الكل</option>
        @foreach($entities as $entity)<option value="{{ $entity }}" @selected(($data['entity_type'] ?? '') === $entity)>{{ $entity }}</option>@endforeach
      </select>
    </div>
    <div class="field"><label>المستخدم</label>
      <select name="user_id" data-searchable><option value="">الكل</option>
        @foreach($users as $user)<option value="{{ $user->id }}" @selected((string)($data['user_id'] ?? '') === (string)$user->id)>{{ $user->name }}</option>@endforeach
      </select>
    </div>
    <div class="field"><label>من</label><input type="date" name="from" value="{{ $data['from'] ?? '' }}"></div>
    <div class="field"><label>إلى</label><input type="date" name="to" value="{{ $data['to'] ?? '' }}"></div>
    <button class="btn btn-primary" type="submit">تصفية</button>
    <a class="btn btn-outline" href="{{ route('activity-log.index') }}">إعادة ضبط</a>
  </form>

  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>الوقت</th><th>المستخدم</th><th>العملية</th><th>القسم</th><th>الوصف</th><th>التفاصيل</th></tr></thead>
    <tbody>
    @forelse($logs as $log)
      <tr>
        <td style="white-space:nowrap">{{ $log->created_at?->format('Y-m-d H:i') }}</td>
        <td>{{ $log->user?->name ?? 'النظام' }}</td>
        <td><span class="status-badge {{ in_array($log->action,['deleted','purged'],true) ? 'badge-inactive' : 'badge-available' }}">{{ $log->action }}</span></td>
        <td>{{ $log->entity_type }}@if($log->entity_id) #{{ $log->entity_id }}@endif</td>
        <td>{{ $log->summary }}</td>
        <td>
          @if($log->old_values || $log->new_values)
            <details>
              <summary class="table-action" style="cursor:pointer">القيم قبل / بعد</summary>
              <div class="audit-diff">
                <pre class="diff-old">{{ $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '—' }}</pre>
                <pre class="diff-new">{{ $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '—' }}</pre>
              </div>
            </details>
          @else
            <span style="color:#8296a8">—</span>
          @endif
        </td>
      </tr>
    @empty
      <tr><td colspan="6"><div class="empty-state"><strong>لا توجد نشاطات مطابقة</strong><p>جرّب توسيع الفلاتر أو نطاق التاريخ.</p></div></td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $logs->links() }}
</section>
@endsection
