@extends('layouts.app')
@section('title','المساعد العقاري المحلي')
@section('content')
<div class="page-heading"><div><span class="eyebrow">ASAB LOCAL INTELLIGENCE</span><h1>المساعد العقاري <x-ops-icon name="spark" /></h1><p>اسأل بلغتك عن عقاراتك ووحداتك وعقودك وتحصيلك ومصروفاتك وصيانتك. كل إجابة من بيانات شركتك وحسب صلاحياتك، مع الفترة وطريقة الحساب وروابط السجلات.</p></div><span class="local-pill"><span class="live-dot"></span> يعمل محليًا — قراءة فقط</span></div>
<div class="assistant-layout v13ai">
 <div class="assistant-main panel">
  <div class="chat-head"><div class="chat-avatar"><x-ops-icon name="spark" /></div><div><strong>المساعد التشغيلي</strong><small>بيانات الشركة المصرح بها + قاعدة المعرفة المنشورة. لا إنترنت ولا مفاتيح خارجية.</small></div>
   <button type="button" class="btn btn-link v13ai-reset" id="resetContext" title="بدء محادثة جديدة دون سياق السؤال السابق">محادثة جديدة</button></div>
  @if($attention>0)
   <button type="button" class="v13ai-attention" data-question="شو عندي يحتاج متابعة؟"><b>{{ $attention }}</b> مسألة نشطة تحتاج متابعتك — اعرض الملخص</button>
  @endif
  <div class="chat-messages" id="chatMessages" aria-live="polite" aria-busy="false">
   <div class="chat-bubble bot">أهلاً بك. اسألني مثلاً «كم شقة عندي فاضية؟» أو «كم صرفنا على صيانة عمارة النور الشهر الماضي؟» ثم تابع بـ«طيب الكهرباء فقط؟». لا أنفذ أي تعديل أو دفعة.</div>
   @foreach($messages as $msg)
    <div class="chat-bubble user">{{ $msg->question }}</div>
    <div class="chat-bubble bot v13ai-answer"><div class="v13ai-text">{{ $msg->answer }}</div>
     @if(!empty($msg->meta['sources']))<div class="v13ai-sources">@foreach($msg->meta['sources'] as $src)@if(is_array($src) && !empty($src['url']) && str_starts_with($src['url'], url('/')))<a href="{{ $src['url'] }}">{{ $src['label'] ?? 'المصدر' }}</a>@endif @endforeach</div>@endif
     <small class="v13ai-time">{{ $msg->created_at?->format('Y-m-d H:i') }} — إجابة سابقة؛ أعد السؤال للحصول على أرقام محدثة.</small></div>
   @endforeach
  </div>
  <form id="assistantForm" class="chat-compose"><input name="question" id="chatQuestion" placeholder="مثلاً: مين ما دفع إيجاره؟" maxlength="500" autocomplete="off" aria-label="سؤالك إلى المساعد" required><button type="submit" id="sendButton">إرسال ←</button></form>
  <div class="chat-disclaimer">المساعد يفهم مفردات وصيغاً محددة بالعربية الفصحى واللهجات السعودية والشامية والإنجليزية، وليس نموذجاً لغوياً عاماً. إذا لم يفهم يقول ذلك ولا يخمّن. راجع السجلات المرتبطة قبل أي قرار مالي.</div>
 </div>
 <aside class="assistant-suggestions panel"><span class="eyebrow">جرّب سؤالًا</span><h3>أسئلة مقترحة لدورك</h3>
  <div class="quick-list">@foreach($suggestions as $q)<button class="quick-question" type="button" data-question="{{ $q }}"><x-ops-icon name="spark" /> <span class="ops-question-text">{{ $q }}</span> <x-ops-icon name="arrow" /></button>@endforeach</div>
  <div class="assistant-note"><b>كيف تُحسب الإجابات؟</b><p>من جداول شركتك مباشرة عند السؤال (لا أرقام محفوظة مسبقاً)، مع استبعاد السندات الملغاة والتحويلات الداخلية، وفصل التأمين وأموال الملاك والسعي عن الإيجار. {{ $finance ? '' : 'المبالغ المالية تظهر للمحاسب والإدارة فقط.' }}</p></div>
 </aside>
</div>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const form=document.getElementById('assistantForm'),input=document.getElementById('chatQuestion'),feed=document.getElementById('chatMessages'),btn=document.getElementById('sendButton');
 const origin=location.origin;let resetNext=false;
 const safeUrl=u=>typeof u==='string'&&(u.startsWith(origin+'/')||u===origin)?u:null;
 function el(tag,cls,text){const e=document.createElement(tag);if(cls)e.className=cls;if(text!==undefined&&text!==null)e.textContent=String(text);return e;}
 function bubble(cls){const b=el('div','chat-bubble '+cls);feed.append(b);feed.scrollTop=feed.scrollHeight;return b;}
 function render(box,data){
  box.textContent='';box.classList.add('v13ai-answer');
  if(data.title)box.append(el('strong','v13ai-title',data.title));
  box.append(el('div','v13ai-text',data.summary||data.answer||'لا توجد إجابة'));
  const meta=data.meta||{};const chips=el('div','v13ai-chips');
  if(meta.period)chips.append(el('span','v13ai-chip','الفترة: '+meta.period));
  (meta.filters||[]).forEach(f=>chips.append(el('span','v13ai-chip',f.label+': '+f.value)));
  if(meta.generated_at)chips.append(el('span','v13ai-chip muted','استُخرجت: '+meta.generated_at));
  if(chips.childNodes.length)box.append(chips);
  const t=data.table;
  if(t&&t.columns&&t.rows&&t.rows.length){const wrap=el('div','v13ai-table');const tb=el('table');const tr=el('tr');t.columns.forEach(c=>tr.append(el('th','',c)));const th=el('thead');th.append(tr);tb.append(th);const body=el('tbody');t.rows.forEach(r=>{const row=el('tr');r.forEach(c=>row.append(el('td','',c===null?'—':c)));body.append(row);});tb.append(body);wrap.append(tb);
   if(t.total>t.rows.length)wrap.append(el('small','v13ai-more','يُعرض '+t.rows.length+' من '+t.total+' — افتح التفاصيل للقائمة الكاملة.'));box.append(wrap);}
  if(meta.method)box.append(el('p','v13ai-method','طريقة الحساب: '+meta.method));
  (meta.caveats||[]).forEach(c=>box.append(el('p','v13ai-caveat','ملاحظة: '+c)));
  const actions=el('div','v13ai-actions');
  (data.sources||[]).forEach(s=>{const u=safeUrl(s.url);if(!u)return;const a=el('a','v13ai-source',s.label);a.href=u;actions.append(a);});
  const d=safeUrl(data.details_url);if(d){const a=el('a','btn btn-primary v13ai-details','فتح التفاصيل');a.href=d;actions.prepend(a);}
  const copy=el('button','btn btn-link v13ai-copy','نسخ الإجابة');copy.type='button';copy.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(data.answer||'');copy.textContent='نُسخت ✓';}catch(_){copy.textContent='تعذر النسخ';}setTimeout(()=>copy.textContent='نسخ الإجابة',1800);});actions.append(copy);
  box.append(actions);
  if((data.suggestions||[]).length){const s=el('div','v13ai-followups');data.suggestions.forEach(q=>{const b=el('button','v13ai-chip v13ai-follow',q);b.type='button';b.addEventListener('click',()=>ask(q));s.append(b);});box.append(s);}
 }
 async function ask(question){
  if(!question||btn.disabled)return;bubble('user').textContent=question;input.value='';btn.disabled=true;feed.setAttribute('aria-busy','true');
  const wait=bubble('bot');wait.classList.add('is-loading');wait.textContent='جاري قراءة بيانات الشركة…';
  try{const res=await fetch(@json(route('assistant.ask')),{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify({question,reset_context:resetNext}),credentials:'same-origin'});
   resetNext=false;wait.classList.remove('is-loading');
   if(res.status===429){wait.textContent='أرسلت أسئلة كثيرة خلال دقيقة. انتظر قليلاً ثم أعد المحاولة.';}
   else if(res.status===403){wait.textContent='لا تملك صلاحية لهذا الطلب.';}
   else if(res.status===419){wait.textContent='انتهت الجلسة. حدّث الصفحة وسجّل الدخول مجدداً.';}
   else{const data=await res.json();if(res.ok)render(wait,data);else wait.textContent=data.message||'تعذر إتمام الطلب.';}
  }catch(err){wait.classList.remove('is-loading');wait.textContent='تعذر الاتصال بالخادم. تحقق من اتصالك بخادم Laravel.';}
  finally{btn.disabled=false;feed.setAttribute('aria-busy','false');input.focus();feed.scrollTop=feed.scrollHeight;}
 }
 form.addEventListener('submit',e=>{e.preventDefault();ask(input.value.trim());});
 document.querySelectorAll('[data-question]').forEach(b=>b.addEventListener('click',()=>ask(b.dataset.question)));
 document.getElementById('resetContext').addEventListener('click',()=>{resetNext=true;bubble('bot').textContent='بدأت محادثة جديدة؛ لن يُربط سؤالك التالي بالسؤال السابق.';});
 feed.scrollTop=feed.scrollHeight;
});
</script>
@endpush
