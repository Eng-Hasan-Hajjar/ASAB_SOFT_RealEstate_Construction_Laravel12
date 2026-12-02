@extends('documents.layout')
@section('doc-title','سند صرف')
@section('doc-number','رقم السند: '.$number)
@section('doc-body')
<table class="doc-kv">
 <tr><td class="k">صُرف إلى</td><td>{{ $contact?->name ?? ($entry->description ?: '—') }}</td><td class="k">تاريخ القيد</td><td>{{ $entry->posted_on?->toDateString() }}</td></tr>
 <tr><td class="k">الحساب المالي</td><td>{{ $account?->name ?? '—' }} ({{ $account?->type==='cash'?'صندوق':'بنك' }})</td><td class="k">التصنيف</td><td>{{ $entry->category }}</td></tr>
 @if($property || $unit)<tr><td class="k">العقار / الوحدة</td><td colspan="3">{{ $property?->name ?? '—' }} {{ $unit? ' / '.$unit->code : '' }}</td></tr>@endif
 @if($entry->bank_reference)<tr><td class="k">مرجع بنكي</td><td colspan="3">{{ $entry->bank_reference }}</td></tr>@endif
</table>
<div class="amount-box">
 <div>المبلغ المصروف</div>
 <div class="amount">{{ $company->money($entry->amount) }}</div>
</div>
@if($entry->description)<p><b>البيان:</b> {{ $entry->description }}</p>@endif
<div class="sign-row">
 <div class="sign-cell">أمين الصندوق<br>.....................</div>
 <div class="sign-cell">المحاسب<br>.....................</div>
 <div class="sign-cell">الاعتماد<br>.....................</div>
</div>
@endsection
