@extends('layouts.app')
@section('title','السعي والعمولات')
@section('content')
@php($company=\App\Support\Workspace::company())
<div class="page-heading"><div><span class="eyebrow">COMMISSIONS</span><h1>السعي / عمولات الوساطة</h1><p>استحقاق العمولة منفصل عن قبضها، ولا يدخل في قيمة الإيجار أو إيرادات الإيجار.</p></div>
 <div class="doc-actions"><a class="btn btn-primary" href="{{ route('commissions.create') }}">+ استحقاق سعي</a><a class="btn btn-outline" href="{{ route('vouchers.create',['type'=>'receipt','kind'=>'commission']) }}">قبض سعي مباشر</a></div></div>
<nav class="v11-chips">@foreach([''=>'الكل','open'=>'غير مسددة','overdue'=>'متأخرة','paid'=>'مدفوعة','cancelled'=>'ملغاة'] as $k=>$l)<a class="v11-chip {{ ($f['status']??'')===$k?'is-on':'' }}" href="{{ route('commissions.index',$k?['status'=>$k]:[]) }}">{{ $l }}</a>@endforeach</nav>
@if($unlinked>0)<p class="soft-note">قُبض {{ $company->money($unlinked) }} سعياً بسندات دون سجل استحقاق مسبق — تظهر في <a href="{{ route('vouchers.index',['kind'=>'commission','status'=>'posted']) }}">سجل السندات</a>.</p>@endif
<section class="panel table-panel"><div class="table-scroll"><table class="data-table"><thead><tr><th>الرقم</th><th>الطرف</th><th>العقار / الوحدة</th><th>العقد</th><th>المبلغ</th><th>المقبوض</th><th>المتبقي</th><th>الاستحقاق</th><th>الحالة</th><th></th></tr></thead><tbody>
@forelse($rows as $r)<tr><td>{{ $r->number }}</td><td>{{ $r->payer_name }}<br><small class="tiny-label">{{ \App\Models\BrokerageCommission::PAYER_ROLES[$r->payer_role]??'' }}</small></td><td>{{ $r->property?->name ?? '—' }}{{ $r->unit?' / '.$r->unit->code:'' }}</td><td>{{ $r->lease?->contract_number ?? '—' }}</td><td>{{ $company->money($r->amount) }}</td><td>{{ $company->money($r->paid_sum??0) }}</td><td>{{ $company->money(max(0,(float)$r->amount-(float)($r->paid_sum??0))) }}</td><td>{{ $r->due_on?->format('Y-m-d') ?? '—' }}</td><td><span class="status-pill">{{ \App\Models\BrokerageCommission::STATUS_LABELS[$r->status]??$r->status }}</span></td><td><a class="table-action" href="{{ route('commissions.show',$r->id) }}">التفاصيل</a></td></tr>
@empty<tr><td colspan="10" class="empty-small">لا توجد عمولات.</td></tr>@endforelse
</tbody></table></div>{{ $rows->links() }}</section>
@endsection
