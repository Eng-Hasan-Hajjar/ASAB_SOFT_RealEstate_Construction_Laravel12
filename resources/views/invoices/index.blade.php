@extends('layouts.app')
@section('title','المستحقات الإيجارية')
@section('content')
<div class="page-heading"><div><span class="eyebrow">FINANCE / BILLING</span><h1>المستحقات الإيجارية</h1><p>جدول المستحقات (الفواتير الداخلية) والمدفوع والمتبقي لكل مستحق. للتحصيل استخدم «سند قبض سريع»؛ هذه المستندات داخلية وليست فواتير ضريبية.</p></div>@if(in_array(\App\Support\Workspace::role(),['company_admin','manager','accountant'],true))<a href="{{ route('invoices.create') }}" class="btn btn-primary">+ مستحق يدوي (متقدم)</a> <a href="{{ route('quick-receipt.index') }}" class="btn btn-primary">سند قبض سريع</a>@endif</div>
<form class="v12-filterbar" method="GET" action="{{ route('invoices.index') }}">
 @if(!empty($filters['property_id']))<input type="hidden" name="property_id" value="{{ $filters['property_id'] }}">@endif
 @if(!empty($filters['unit_id']))<input type="hidden" name="unit_id" value="{{ $filters['unit_id'] }}">@endif
 <label>الحالة<select name="status"><option value="">كل الحالات</option>@foreach(['open'=>'مفتوحة','overdue'=>'متأخرة','due_soon'=>'مستحقة خلال 7 أيام','collectable'=>'مستحقة غير ملغاة','unpaid'=>'غير مسددة','partially_paid'=>'جزئية','paid'=>'مسددة','void'=>'ملغاة'] as $key=>$label)<option value="{{ $key }}" @selected(($filters['status']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
 <label>استحقاق من<input type="date" name="due_from" value="{{ $filters['due_from']??'' }}"></label><label>استحقاق إلى<input type="date" name="due_to" value="{{ $filters['due_to']??'' }}"></label>
 <button class="btn btn-primary" type="submit">تصفية</button><a class="btn btn-link" href="{{ route('invoices.index') }}">مسح الفلاتر</a>
</form>
<div class="panel table-panel"><div class="table-scroll"><table class="data-table"><thead><tr><th>رقم الفاتورة</th><th>العميل</th><th>الإصدار</th><th>الاستحقاق</th><th>المبلغ</th><th>الرصيد</th><th>الحالة</th><th></th></tr></thead><tbody>
@forelse($invoices as $i)<tr><td class="cell-strong">{{ $i->number }}</td><td>{{ $i->contact?->name }}</td><td>{{ $i->issued_on }}</td><td>{{ $i->due_on }}</td><td dir="ltr">{{ \App\Support\Workspace::company()->money($i->amount) }}</td><td dir="ltr">{{ \App\Support\Workspace::company()->money($i->balance) }}</td><td><span class="status-pill">{{ ['unpaid'=>'غير مسددة','partially_paid'=>'جزئية','paid'=>'مسددة','void'=>'ملغاة'][$i->status]??$i->status }}</span></td><td><a href="{{ route('invoices.show',$i) }}" class="table-action">تفاصيل ←</a></td></tr>@empty<tr><td colspan="8"><div class="empty-state">لا توجد فواتير بعد.</div></td></tr>@endforelse</tbody></table></div>{{ $invoices->links() }}</div>
@endsection
