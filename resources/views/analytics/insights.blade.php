@extends('layouts.app')
@section('title','التحليل الذكي')
@section('content')
<div class="page-heading"><div><span class="eyebrow">EXPLAINABLE INTERNAL ANALYSIS</span><h1>التحليل الذكي</h1><p>قواعد إحصائية قابلة للتفسير من بيانات شركتك فقط؛ بلا اتصال خارجي، وبلا تنفيذ آلي لأي إجراء مالي أو تشغيلي.</p></div></div>
@include('analytics._tabs')
@include('analytics._filters')
<section class="v12-executive panel">
  <span class="eyebrow">الملخص التنفيذي</span>
  <h2>{{ count($result['insights']) ? count($result['insights']).' نتائج تستحق المراجعة' : 'لا توجد نتيجة موثوقة ضمن النطاق الحالي' }}</h2>
  <p>{{ $result['empty_message'] }}</p>
  <small>الفترة {{ $scope->label() }} · آخر احتساب {{ $result['generated_at']->format('Y-m-d H:i') }} · القراءة الناقصة لا تُعامل كصفر.</small>
</section>
@if(!$result['has_data'])
<section class="panel v12-empty-analysis"><h2>ما الذي ينقص؟</h2><ul><li>سجلات وحدات أو مستحقات إيجارية أو قيود مالية ضمن الصلاحية.</li><li>قراءتان متتابعتان على الأقل لكل عداد، وأربعة أشهر كاملة لتحليل الشذوذ الشهري.</li><li>فترتان متساويتان عند مقارنة التحصيل أو المصروف.</li></ul></section>
@endif
<div class="v12-insight-list">
@forelse($result['insights'] as $insight)
  <article class="v12-insight is-{{ $insight['severity'] }}">
    <div class="v12-insight-head"><span>{{ ['critical'=>'مهم','warning'=>'تحذير','info'=>'معلوماتي'][$insight['severity']] }}</span><h2>{{ $insight['title'] }}</h2></div>
    <dl>
      <div><dt>النتيجة والرقم</dt><dd>{{ $insight['result'] }}</dd></div>
      <div><dt>المقارنة المرجعية والفترة</dt><dd>{{ $insight['comparison'] }}</dd></div>
      <div><dt>درجة الثقة / كفاية العينة</dt><dd>{{ $insight['confidence'] }}</dd></div>
      <div><dt>الإجراء المقترح</dt><dd>{{ $insight['action'] }}</dd></div>
    </dl>
    <a class="btn btn-outline" href="{{ $insight['url'] }}">فتح الدليل والسجلات</a>
  </article>
@empty
  @if($result['has_data'])<section class="panel v12-empty-analysis"><h2>التحليل مكتمل ضمن القواعد الحالية</h2><p>يمكن تعديل الفترة أو العقار، أو مراجعة عتبات التنبيه في إعدادات الشركة. عدم وجود نتيجة لا يعني عدم وجود بيانات.</p></section>@endif
@endforelse
</div>
@endsection
