@extends('layouts.app')
@section('title','سلة المحذوفات')
@section('content')
<div class="page-heading">
  <div>
    <span class="eyebrow">ASAB OPERATIONS / RECYCLE BIN</span>
    <h1>سلة المحذوفات</h1>
    <p>العقارات والوحدات والعملاء المحذوفون — يمكن استرجاعهم ما لم يُنفَّذ حذف نهائي. عدد النتائج {{ $entries->count() }}</p>
  </div>
</div>

<section class="panel">
  <form method="GET" action="{{ route('trash.index') }}" class="filters-bar">
    <div class="field"><label>النوع</label>
      <select name="type">
        <option value="">الكل</option>
        @foreach($types as $key => $label)
          <option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $label }}</option>
        @endforeach
      </select>
    </div>
    <div class="field"><label>بحث بالاسم</label><input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="150" placeholder="اسم السجل..."></div>
    <div class="field"><label>حُذف من</label><input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></div>
    <div class="field"><label>إلى</label><input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></div>
    <button class="btn btn-primary" type="submit">تصفية</button>
    <a class="btn btn-outline" href="{{ route('trash.index') }}">إعادة ضبط</a>
  </form>

  <div class="table-wrap"><table class="data-table">
    <thead><tr><th>النوع</th><th>السجل</th><th>تاريخ الحذف</th><th>حُذف بواسطة</th><th>إجراءات</th></tr></thead>
    <tbody>
    @forelse($entries as $entry)
      <tr>
        <td><span class="status-badge badge-inactive">{{ $entry->type_label }}</span></td>
        <td><b>{{ $entry->name }}</b></td>
        <td>{{ $entry->deleted_at?->format('Y-m-d H:i') }}</td>
        <td>{{ $entry->deleted_by ?? '—' }}</td>
        <td class="actions-cell">
          <form method="POST" action="{{ route('trash.restore',[$entry->type,$entry->id]) }}" class="inline-form js-confirm"
            data-name="{{ $entry->name }}" data-title="استرجاع السجل"
            data-confirm="سيُعاد السجل «{{ $entry->name }}» إلى قوائم العمل النشطة." data-ok="استرجاع">
            @csrf
            <button type="submit" class="table-action">استرجاع</button>
          </form>
          @if($canPurge)
            <form method="POST" action="{{ route('trash.purge',[$entry->type,$entry->id]) }}" class="inline-form js-purge"
              data-name="{{ $entry->name }}">
              @csrf
              @method('DELETE')
              <button type="submit" class="table-action danger-text">حذف نهائي</button>
            </form>
          @endif
        </td>
      </tr>
    @empty
      <tr><td colspan="5"><div class="empty-state"><strong>سلة المحذوفات فارغة</strong><p>السجلات المحذوفة من العقارات والوحدات والعملاء تظهر هنا.</p></div></td></tr>
    @endforelse
    </tbody>
  </table></div>
  <p style="color:#8296a8;font-size:12px;margin-top:12px">الحذف النهائي متاح لمدير الشركة فقط، ويتطلب كتابة اسم السجل، ويُوثَّق في سجل النشاطات. السجلات المالية لا تُحذف نهائياً أبداً.</p>
</section>
@endsection
