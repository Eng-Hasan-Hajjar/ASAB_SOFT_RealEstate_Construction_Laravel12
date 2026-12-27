@extends('layouts.app')
@section('title','معرفة الوكيل العقاري')
@section('content')
@php
 $activeDoc=$publication['knowledge']??$baseline;
 $isSynced=$publication && ($status['revision']??null)===$publication['revision'] && ($status['state']??null)==='applied';
 $isConflict=$publication && ($status['revision']??null)===$publication['revision'] && ($status['state']??null)==='conflict';
@endphp
<div class="page-heading">
 <div><h1>معرفة الوكيل العقاري</h1><p>أسوار الخليج · المعلومات العامة المعتمدة للوكيل الذي يتواصل مع العملاء.</p></div>
 <a class="btn btn-primary" href="{{ route('agent-knowledge.download') }}">تنزيل ملف المعرفة JSON</a>
</div>
<div class="panel" style="padding:1.25rem;margin-bottom:1rem">
 <h2>حالة النشر</h2>
 <p><strong>{{ count($activeDoc['items']) }}</strong> معلومة في {{ $publication?'آخر نسخة معتمدة من اللوحة':'النسخة المرجعية وقت التثبيت' }}.</p>
 @if($isSynced)
 <p role="status">✓ تمت المزامنة إلى الوكيل. آخر تحديث: {{ date('Y-m-d H:i:s', $status['applied_at']) }}</p>
 @elseif($isConflict)
 <p role="alert">توجد نسخة مختلفة منشورة من السيرفر. راجعها مع مدير النظام قبل إعادة النشر.</p>
 @elseif($publication)
 <p role="status">تم الاعتماد؛ بانتظار المزامنة. حدّث الصفحة بعد دقيقة أو دقيقتين.</p>
 @else
 <p>لم ينشر المدير ملفاً عبر هذه الصفحة بعد. تبقى معرفة الوكيل السابقة فعالة.</p>
 @endif
</div>
<div class="panel" style="padding:1.25rem;margin-bottom:1rem">
 <h2>رفع ملف جديد</h2>
 <p>نزّل الملف الحالي وعدّله ثم ارفعه. النشر يستبدل كامل ملف المعرفة، ولا يغيّر بيانات العقارات المنشورة أو العقود.</p>
 <div role="note" style="padding:.8rem;border:1px solid currentColor;border-radius:.5rem;margin:.75rem 0">
  <strong>معلومات عامة فقط:</strong> لا ترفع أسماء العملاء أو العقود أو أرقام الهواتف الخاصة أو كلمات المرور أو مفاتيح API.
 </div>
 <form action="{{ route('agent-knowledge.preview') }}" method="POST" enctype="multipart/form-data">
  @csrf
  <label for="knowledge_file"><strong>ملف JSON (حتى 300 كيلوبايت، 200 معلومة)</strong></label>
  <input id="knowledge_file" name="knowledge_file" type="file" accept=".json,application/json" required style="display:block;width:100%;margin:.65rem 0">
  <button type="submit" class="btn btn-primary">تحقق ومعاينة</button>
 </form>
 <details style="margin-top:1rem"><summary>صيغة الملف المطلوبة</summary>
  <pre dir="ltr" style="white-space:pre-wrap;overflow-wrap:anywhere">{{ json_encode(['schema_version'=>1,'company'=>'aswar-alkhaleej','items'=>[['id'=>'faq-1','title'=>'عنوان الاستفسار','answer'=>'إجابة الشركة المعتمدة','approved_public'=>true]]],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre>
 </details>
</div>
@if($preview)
<div class="panel" style="padding:1.25rem;margin-bottom:1rem;border:2px solid currentColor">
 <h2>معاينة قبل النشر</h2>
 <p>ستحل هذه النسخة ({{ count($preview['doc']['items']) }} معلومة) محل المعرفة الحالية. راجع كل عنوان وإجابة.</p>
 @if(empty($preview['doc']['items']))<p role="alert"><strong>تنبيه:</strong> الملف فارغ، وبالتالي ستزيل جميع معلومات JSON السابقة إذا اعتمدته.</p>@endif
 @foreach($preview['doc']['items'] as $item)
 <article style="border-top:1px solid currentColor;padding:.75rem 0;overflow-wrap:anywhere">
  <strong>{{ $item['title'] }}</strong> <small dir="ltr">{{ $item['id'] }}</small>
  <p style="white-space:pre-wrap">{{ $item['answer'] }}</p>
 </article>
 @endforeach
 <form method="POST" action="{{ route('agent-knowledge.publish') }}">
  @csrf
  <input type="hidden" name="preview_nonce" value="{{ $preview['nonce'] }}">
  <label style="display:flex;align-items:flex-start;gap:.5rem;margin:1rem 0"><input type="checkbox" name="confirm_public" value="1" required> أقر بأن جميع البيانات مناسبة للنشر العام، وأوافق على استبدال ملف المعرفة السابق بهذه النسخة.</label>
  <button class="btn btn-primary" type="submit">اعتماد ونشر المعرفة</button>
 </form>
</div>
@endif
<div class="panel" style="padding:1.25rem">
 <h2>{{ $publication?'آخر نسخة معتمدة':'النسخة المرجعية' }}</h2>
 @forelse($activeDoc['items'] as $item)
 <article style="border-top:1px solid currentColor;padding:.75rem 0;overflow-wrap:anywhere">
  <strong>{{ $item['title'] }}</strong> <small dir="ltr">{{ $item['id'] }}</small>
  <p style="white-space:pre-wrap">{{ $item['answer'] }}</p>
 </article>
 @empty
 <p>لا توجد معلومات في هذه النسخة.</p>
 @endforelse
</div>
@endsection
