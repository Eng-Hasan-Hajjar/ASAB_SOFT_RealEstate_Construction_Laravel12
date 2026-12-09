@extends('layouts.app')
@section('title','الموظفون والعمال والحراس')
@section('content')
@php($canWrite=in_array(\App\Support\Workspace::role(),['company_admin','manager'],true))
<div class="page-heading"><div><span class="eyebrow">STAFF · WORKERS · GUARDS</span><h1>الموظفون والعمال والحراس</h1><p>سجل إداري للعاملين — قد لا يملك العامل حساب دخول. أرقام واتساب محفوظة للتواصل اليدوي/التكامل المستقبلي فقط؛ لا إرسال آلي.</p></div>
 <div class="doc-actions">@if($canWrite)<a class="btn btn-primary" href="{{ route('workers.create') }}">+ عامل / حارس</a>@endif<a class="btn btn-outline" href="{{ route('workers.tasks',['status'=>'open']) }}">المهام</a>@if($canWrite)<a class="btn btn-outline" href="{{ route('staff.index') }}">حسابات الدخول والصلاحيات</a>@endif</div></div>
<nav class="v11-chips">
 <a class="v11-chip {{ empty($f['f']) && empty($f['login']) ?'is-on':'' }}" href="{{ route('workers.index') }}">الكل</a>
 @foreach(['guard','maintenance_worker','electrician','plumber','cleaner','maintenance_supervisor'] as $r)<a class="v11-chip {{ ($f['f']['job_role']??'')===$r?'is-on':'' }}" href="{{ route('workers.index',['f'=>['job_role'=>$r]]) }}">{{ \App\Models\Worker::ROLES[$r] }}</a>@endforeach
 <a class="v11-chip {{ ($f['login']??'')==='without'?'is-on':'' }}" href="{{ route('workers.index',['login'=>'without']) }}">بدون حساب دخول</a>
</nav>
<form class="v12-filterbar" method="GET" action="{{ route('workers.index') }}">
 <label>بحث<input name="q" value="{{ $f['q']??'' }}" placeholder="الاسم أو الجوال أو واتساب"></label>
 <label>العقار<select name="property_id" data-native><option value="">الكل</option>@foreach($properties as $p)<option value="{{ $p->id }}" @selected((int)($f['property_id']??0)===$p->id)>{{ $p->name }}</option>@endforeach</select></label>
 <label>الحالة<select name="f[status]" data-native><option value="">الكل</option>@foreach(\App\Models\Worker::STATUS_LABELS as $k=>$l)<option value="{{ $k }}" @selected(($f['f']['status']??'')===$k)>{{ $l }}</option>@endforeach</select></label>
 <button class="btn btn-primary">تطبيق</button>
</form>
<section class="panel table-panel"><div class="table-scroll"><table class="data-table"><thead><tr><th>الاسم</th><th>الوظيفة</th><th>الجوال</th><th>واتساب</th><th>العقارات المكلف بها</th><th>حساب دخول</th><th>الحالة</th><th></th></tr></thead><tbody>
@forelse($workers as $w)<tr><td>{{ $w->name }}</td><td>{{ $w->roleLabel() }}</td><td dir="ltr">{{ $w->phone ?: '—' }}</td><td dir="ltr">@if($w->whatsapp)<a href="{{ $w->whatsappLink() }}" target="_blank" rel="noopener">{{ $w->whatsapp }}</a>@else — @endif</td><td>{{ $w->activeAssignments->map(fn($a)=>$a->property?->name.' ('.(\App\Models\WorkerAssignment::ROLES[$a->role]??$a->role).')')->implode('، ') ?: '—' }}</td><td>{{ $w->user ? 'نعم' : 'لا' }}</td><td><span class="status-pill">{{ \App\Models\Worker::STATUS_LABELS[$w->status] ?? $w->status }}</span></td><td><a class="table-action" href="{{ route('workers.show',$w->id) }}">الملف</a></td></tr>
@empty<tr><td colspan="8" class="empty-small">لا يوجد عاملون مطابقون.</td></tr>@endforelse
</tbody></table></div>{{ $workers->links() }}</section>
@endsection
