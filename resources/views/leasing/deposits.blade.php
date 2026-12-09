@extends('layouts.app')
@section('title','التأمينات')
@section('content')
@php($company=\App\Support\Workspace::company())
<div class="page-heading"><div><span class="eyebrow">SECURITY DEPOSITS</span><h1>التأمينات والضمانات</h1><p>التزامات قابلة للاسترداد. المقبوض والمردود من السندات المرحّلة فقط؛ الخصم يحتاج قراراً موثقاً.</p></div>
 <div class="doc-actions"><a class="btn btn-primary" href="{{ route('deposits.create') }}">+ تأمين</a><a class="btn btn-outline" href="{{ route('vouchers.create',['type'=>'receipt','kind'=>'security_deposit']) }}">قبض تأمين</a></div></div>
<nav class="v11-chips">@foreach([''=>'الكل','open'=>'قائمة لدى الشركة','needs_settlement'=>'تحتاج تسوية','pending'=>'لم تُقبض','external'=>'لدى جهة أخرى','refunded'=>'مردودة','settled'=>'مسوّاة'] as $k=>$l)<a class="v11-chip {{ ($f['status']??'')===$k?'is-on':'' }}" href="{{ route('deposits.index',$k?['status'=>$k]:[]) }}">{{ $l }}</a>@endforeach</nav>
<section class="panel table-panel"><div class="table-scroll"><table class="data-table"><thead><tr><th>الرقم</th><th>الطرف</th><th>العقار / الوحدة</th><th>العقد</th><th>المتفق</th><th>جهة الحفظ</th><th>الرصيد المحفوظ</th><th>الحالة</th><th></th></tr></thead><tbody>
@forelse($rows as $r)<tr><td>{{ $r->number }}</td><td>{{ $r->payer_name }}</td><td>{{ $r->property?->name ?? '—' }}{{ $r->unit?' / '.$r->unit->code:'' }}</td><td>{{ $r->lease?->contract_number ?? '—' }}</td><td>{{ $company->money($r->amount) }}</td><td>{{ \App\Models\SecurityDeposit::HOLDERS[$r->holder]??$r->holder }}</td><td>{{ $r->holder==='company' ? $company->money($r->heldBalance()) : '—' }}</td><td><span class="status-pill">{{ \App\Models\SecurityDeposit::STATUS_LABELS[$r->status]??$r->status }}</span></td><td><a class="table-action" href="{{ route('deposits.show',$r->id) }}">التفاصيل</a></td></tr>
@empty<tr><td colspan="9" class="empty-small">لا توجد تأمينات.</td></tr>@endforelse
</tbody></table></div>{{ $rows->links() }}</section>
@endsection
