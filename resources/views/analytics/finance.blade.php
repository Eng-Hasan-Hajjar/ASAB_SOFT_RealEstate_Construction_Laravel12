@extends('layouts.app')
@section('title','الرقابة المالية')
@section('content')
@php
 $money=fn($v)=>\App\Support\Workspace::company()->money($v);
@endphp
<div class="page-heading"><div><span class="eyebrow">FINANCIAL CONTROL / POSTED ENTRIES</span><h1>الرقابة المالية</h1><p>قراءة رقابية للقيود المرحلة فقط: التحويل الداخلي مستبعد، وتقدير العدادات ليس مصروفاً، والمستورد غير المرحل لا يدخل المجاميع.</p></div><a class="btn btn-outline" href="{{ route('analytics.collections',$scope->queryParameters()) }}">سجل التحصيلات</a></div>
@include('analytics._tabs')
@include('analytics._filters')
<div class="v12-finance-hero">
  <a href="{{ route('finance.index',$scope->queryParameters(['direction'=>'in'])) }}"><span>الإيراد / الوارد</span><strong>{{ $money($summary['income']) }}</strong><small>الفترة السابقة: {{ $money($summary['previous_income']) }}</small></a>
  <a href="{{ route('finance.index',$scope->queryParameters(['direction'=>'out'])) }}"><span>المصروف المدفوع</span><strong>{{ $money($summary['expense']) }}</strong><small>الفترة السابقة: {{ $money($summary['previous_expense']) }}</small></a>
  <a href="{{ route('finance.index',$scope->queryParameters(['exclude_transfers'=>1])) }}"><span>صافي التدفق</span><strong>{{ $money($summary['net']) }}</strong><small>تدفق نقدي، وليس صافي ربح محاسبي</small></a>
  <a href="{{ route('invoices.index',['status'=>'overdue']+array_filter(['property_id'=>$scope->propertyId,'unit_id'=>$scope->unitId])) }}"><span>المتأخرات</span><strong>{{ $money($summary['overdue_balance']) }}</strong><small>{{ $summary['overdue_count'] }} فاتورة مفتوحة متأخرة</small></a>
</div>
<p class="v12-comparison-note">فترة المقارنة المتساوية: <b>{{ $summary['previous_from'] }} — {{ $summary['previous_to'] }}</b>. لا تُحسب نسبة تغير عندما يكون الأساس صفراً.</p>
@if($summary['unlinked_payments'])<div class="flash danger" role="status">توجد {{ $summary['unlinked_payments'] }} دفعة بلا قيد دفتر مرتبط. لا تضاف إلى دفتر الحركات تلقائياً؛ راجع التسوية قبل اعتماد التقارير النقدية. <a href="{{ route('analytics.collections',$scope->queryParameters()) }}">مراجعة التحصيلات</a></div>@endif
<div class="v12-two-columns">
<section class="panel"><div class="panel-head"><h2>المصروفات حسب التصنيف</h2><span class="tiny-label">قيود خارجة مرحلة</span></div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>التصنيف</th><th>القيود</th><th>المبلغ</th><th></th></tr></thead><tbody>
  @forelse($summary['categories'] as $row)<tr><td>{{ ['rent'=>'إيجار','maintenance'=>'صيانة','utilities'=>'مرافق','salary'=>'رواتب','supplies'=>'لوازم','commission'=>'عمولة','deposit'=>'تأمين','refund'=>'استرداد','general'=>'عام','other'=>'أخرى'][$row->category]??$row->category }}</td><td>{{ $row->entries_count }}</td><td>{{ $money($row->total) }}</td><td><a class="table-action" href="{{ route('finance.index',$scope->queryParameters(['direction'=>'out','category'=>$row->category])) }}">السجلات</a></td></tr>@empty<tr><td colspan="4" class="empty-small">لا توجد مصروفات مرحلة في الفترة.</td></tr>@endforelse
  </tbody></table></div>
</section>
<section class="panel"><div class="panel-head"><h2>كشف التدفق حسب العقار</h2><span class="tiny-label">غير المرتبط يظهر مستقلاً</span></div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>العقار</th><th>وارد</th><th>صادر</th><th>الصافي</th></tr></thead><tbody>
  @forelse($summary['properties'] as $row)<tr><td>{{ $row->property?->name??'غير مرتبط بعقار' }}</td><td>{{ $money($row->income) }}</td><td>{{ $money($row->expense) }}</td><td>{{ $money($row->income-$row->expense) }}</td></tr>@empty<tr><td colspan="4" class="empty-small">لا توجد حركات ضمن الفترة.</td></tr>@endforelse
  </tbody></table></div>
</section>
</div>
<section class="panel v12-accounting-notes"><h2>حدود القراءة المحاسبية</h2><div><p><b>المدفوع:</b> القيود النقدية والبنكية المرحلة.</p><p><b>مصروف المشاريع:</b> سجل تشغيلي مستقل ولا يضاف هنا مرة ثانية.</p><p><b>تكلفة الاستهلاك:</b> تقدير من القراءة × التعرفة، ولا تتحول إلى قيد تلقائياً.</p><p><b>التحويل الداخلي:</b> حركة بين الحسابات وليست إيراداً أو مصروفاً.</p></div></section>
@endsection
