@extends('layouts.app')
@section('title','المساعد الذكي V23')
@section('content')
<style>
.v23w-head{display:flex;flex-wrap:wrap;gap:14px;align-items:flex-start;justify-content:space-between;margin-bottom:14px}
.v23w-id{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}
.v23w-pill{font-size:12px;padding:4px 10px;border-radius:999px;background:rgba(30,110,90,.1);color:#17634e;font-weight:600}
.v23w-pill.neutral{background:rgba(100,116,139,.12);color:var(--text,#334155)}
.v23w-pill.warn{background:rgba(217,119,6,.14);color:#92400e}
.v23w-grid{display:grid;grid-template-columns:minmax(0,1fr) 310px;gap:18px}
.v23w-chat{display:flex;flex-direction:column;min-height:560px}
.v23w-feed{flex:1;max-height:62vh;min-height:380px;overflow-y:auto;display:flex;flex-direction:column;gap:12px;padding:16px;background:var(--panel-soft,#f8fafc);border:1px solid var(--border,#e2e8f0);border-radius:14px}
.v23w-b{max-width:88%;padding:11px 14px;border-radius:14px;line-height:1.75;font-size:14px;overflow-wrap:anywhere}
.v23w-b.user{align-self:flex-start;background:#1e6e5a;color:#fff;border-bottom-left-radius:4px}
.v23w-b.bot{align-self:flex-end;background:var(--panel,#fff);color:var(--text,#0f172a);border:1px solid var(--border,#e2e8f0);border-bottom-right-radius:4px}
.v23w-b .v23w-ans{white-space:pre-wrap}
.v23w-badge{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;padding:3px 9px;border-radius:999px;margin-bottom:7px}
.v23w-badge.read_only{background:rgba(59,130,246,.12);color:#1d4ed8}
.v23w-badge.proposed{background:rgba(217,119,6,.16);color:#b45309}
.v23w-badge.completed{background:rgba(22,163,74,.14);color:#15803d}
.v23w-badge.cancelled{background:rgba(100,116,139,.16);color:#475569}
.v23w-card{margin-top:10px;border:1px solid rgba(217,119,6,.45);background:rgba(217,119,6,.07);border-radius:11px;padding:11px}
.v23w-card code{font-size:16px;letter-spacing:1px;font-weight:800}
.v23w-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
.v23w-btn{border:0;border-radius:9px;padding:7px 13px;font-size:12px;font-weight:700;cursor:pointer}
.v23w-btn.ok{background:#15803d;color:#fff}.v23w-btn.mut{background:transparent;border:1px solid var(--border,#cbd5e1);color:var(--text,#334155)}
.v23w-btn:disabled{opacity:.55;cursor:not-allowed}
.v23w-links{display:flex;flex-wrap:wrap;gap:8px;margin-top:9px}
.v23w-links a{font-size:12px;padding:5px 10px;border:1px solid rgba(30,110,90,.35);border-radius:8px;text-decoration:none;color:#17634e}
.v23w-tbl{overflow-x:auto;margin-top:10px;max-width:100%}
.v23w-tbl table{border-collapse:collapse;width:100%;font-size:12px}
.v23w-tbl th,.v23w-tbl td{border:1px solid var(--border,#e2e8f0);padding:5px 8px;text-align:right;white-space:nowrap}
.v23w-tbl th{background:var(--panel-soft,#f1f5f9)}
.v23w-compose{display:flex;gap:8px;margin-top:12px}
.v23w-compose input{flex:1;border:1px solid var(--border,#cbd5e1);border-radius:11px;padding:11px 14px;font-size:14px;background:var(--panel,#fff);color:var(--text,#0f172a)}
.v23w-compose button{border:0;border-radius:11px;padding:0 20px;background:#1e6e5a;color:#fff;font-weight:700;cursor:pointer}
.v23w-compose button:disabled{opacity:.55}
.v23w-quick{display:flex;flex-direction:column;gap:7px;margin-top:8px}
.v23w-q{text-align:right;border:1px solid var(--border,#e2e8f0);background:var(--panel,#fff);color:var(--text,#1e293b);border-radius:9px;padding:8px 10px;font-size:12px;cursor:pointer;line-height:1.5}
.v23w-q:hover{border-color:#1e6e5a}
.v23w-typing span{display:inline-block;width:6px;height:6px;border-radius:50%;background:#64748b;margin:0 2px;animation:v23blink 1s infinite}
.v23w-typing span:nth-child(2){animation-delay:.2s}.v23w-typing span:nth-child(3){animation-delay:.4s}
@keyframes v23blink{0%,80%,100%{opacity:.3}40%{opacity:1}}
.v23w-err{font-size:12px;color:#b91c1c;margin-top:6px}
.v23w-att{display:block;width:100%;text-align:right;margin:0 0 10px;padding:10px 12px;border-radius:11px;border:1px solid rgba(217,119,6,.4);background:rgba(217,119,6,.08);cursor:pointer;color:var(--text,#78350f)}
@media(max-width:960px){.v23w-grid{grid-template-columns:1fr}.v23w-b{max-width:95%}.v23w-feed{max-height:55vh}}
</style>
<div class="page-heading v23w-head">
 <div>
  <span class="eyebrow">ASAB V23 OPERATIONS ASSISTANT</span>
  <h1>المساعد الذكي للعمليات <span class="v23w-pill">V23</span></h1>
  <p>هوية جلستك تُقرأ تلقائياً من حسابك المسجّل — دون ربط تيليجرام أو رمز تحقق. القراءة حسب صلاحياتك، وأي تعديل يتم عبر مسودة وتأكيد صريح ثم تحقق من قاعدة البيانات.</p>
  <div class="v23w-id">
   <span class="v23w-pill neutral">المستخدم: {{ auth()->user()->name }}</span>
   <span class="v23w-pill neutral">الدور: {{ $roleLabel }}</span>
   <span class="v23w-pill neutral">الشركة: {{ $companyName }}</span>
   <span class="v23w-pill neutral">النطاق: {{ $propertyScopeLabel }}</span>
   <span class="v23w-pill {{ $role==='field_worker' ? 'warn' : '' }}">{{ $role==='field_worker' ? 'مهام ميدانية ذاتية فقط' : ($canPropose ? 'V23: قراءة + مسودات وتأكيد' : 'V23: قراءة ضمن الصلاحيات') }}</span>
  </div>
 </div>
 <div class="v23w-actions" style="margin-top:0">
  <button type="button" class="btn btn-link" id="langToggle" aria-label="تبديل لغة الواجهة">English</button>
 </div>
</div>
<div class="v23w-grid">
 <div class="assistant-main panel v23w-chat">
  <div class="chat-head">
   <div class="chat-avatar"><x-ops-icon name="spark" /></div>
   <div><strong data-ar="المساعد التشغيلي — V23 + بيانات الشركة" data-en="Operations Assistant — V23 + Company Data">المساعد التشغيلي — V23 + بيانات الشركة</strong><br><small data-ar="كل إجابة من بيانات شركتك الحية حسب دورك وعقاراتك المخولة. لا يتم حفظ أي تغيير إلا بعد تأكيدك الصريح." data-en="Every answer uses live company data within your permissions. Changes are saved only after your explicit confirmation.">كل إجابة من بيانات شركتك الحية حسب دورك وعقاراتك المخولة. لا يتم حفظ أي تغيير إلا بعد تأكيدك الصريح.</small></div>
   <button type="button" class="btn btn-link v13ai-reset" id="resetContext" data-ar="محادثة جديدة" data-en="New chat">محادثة جديدة</button>
  </div>
  @if($attention>0)
   <button type="button" class="v23w-att" data-question="شو عندي يحتاج متابعة هذا الأسبوع؟"><b>{{ $attention }}</b> مسألة نشطة تحتاج متابعتك — اعرض الملخص</button>
  @endif
  <div class="v23w-feed" id="chatMessages" aria-live="polite" aria-busy="false">
   <div class="v23w-b bot"><span class="v23w-badge read_only">قراءة فقط</span><div class="v23w-ans" dir="auto">{{ $role==='field_worker' ? 'أهلاً بك. أستطيع عرض مهامك وبلاغاتك المسندة إليك فقط، وتجهيز مسودة لتحديث حالة مهمتك لا تُحفظ إلا بتأكيدك.' : 'أهلاً بك يا '.auth()->user()->name.'. اسألني عن العقارات والوحدات والتحصيل والسندات والصيانة أو التسليم المالي حسب صلاحيتك. وإذا كنت من المديرين المخولين يمكنك طلب إنشاء مسودة بلاغ أو مهمة أو إسناد ثم تأكيد تنفيذها بزر واضح.' }}</div></div>
   @foreach($messages as $msg)
    @php($meta = is_array($msg->meta) ? $msg->meta : [])
    @php($stVal = is_string($meta['action_state'] ?? null) ? $meta['action_state'] : 'read_only')
    @php($st = in_array($stVal, ['read_only','proposed','completed','cancelled'], true) ? $stVal : 'read_only')
    @php($stLabel = ['read_only'=>'قراءة فقط','proposed'=>'مسودة سابقة (غير محفوظة)','completed'=>'إجراء منفّذ سابقاً (مُتحقق منه)','cancelled'=>'ملغى'][$st])
    <div class="v23w-b user"><div class="v23w-ans" dir="auto">{{ $msg->question }}</div></div>
    <div class="v23w-b bot">
     <span class="v23w-badge {{ $st }}">{{ $stLabel }}</span>
     <div class="v23w-ans" dir="auto">{{ $msg->answer }}</div>
     @if(!empty($meta['sources']) && is_array($meta['sources']))
      <div class="v23w-links">@foreach($meta['sources'] as $src)@if(is_array($src) && !empty($src['url']) && is_string($src['url']) && str_starts_with($src['url'],'/') && !str_starts_with($src['url'],'//'))<a href="{{ $src['url'] }}">{{ $src['label'] ?? 'فتح' }}</a>@endif @endforeach</div>
     @endif
     @if($st==='proposed')<div style="font-size:11px;margin-top:6px;opacity:.75">أعد إرسال طلبك لإنشاء مسودة جديدة وتفعيل زر التأكيد.</div>@endif
     <small style="display:block;margin-top:6px;opacity:.65">{{ $msg->created_at?->format('Y-m-d H:i') }}</small>
    </div>
   @endforeach
  </div>
  <form id="assistantForm" class="v23w-compose" autocomplete="off">
   <input name="question" id="chatQuestion" dir="auto" placeholder="اكتب سؤالك أو طلبك هنا… (مثال: ما نسبة الإشغال؟ أو: أنشئ بلاغ صيانة…)" maxlength="500" aria-label="رسالتك إلى المساعد" required>
   <button type="submit" id="sendButton" data-ar="إرسال" data-en="Send">إرسال</button>
  </form>
  <div class="chat-disclaimer">المساعد لا يعرض أرقاماً مالية لغير الأدوار المالية ولا يخمن أرقاماً غير موجودة. «مسودة مقترحة» تعني أنه لم يُحفظ أي تغيير؛ «تم التنفيذ» تعني أنه تحققنا من السجل فعلياً في قاعدة البيانات.</div>
 </div>
 <aside class="assistant-suggestions panel">
  <span class="eyebrow">صلاحيات دورك</span>
  <h3>إجراءات سريعة وأسئلة مقترحة</h3>
  <div class="v23w-quick">
   @foreach($suggestions as $s)
    <button class="v23w-q" type="button" data-question="{{ $s['ask'] }}" title="{{ $s['ask'] }}">{{ $s['label'] }}</button>
   @endforeach
  </div>
  @if($canPropose)
   <h3 style="margin-top:16px">مسودات جاهزة للتخصيص <small style="font-weight:400">(تُملأ في الحقل قبل الإرسال)</small></h3>
   <div class="v23w-quick">
    <button class="v23w-q" type="button" data-prefill="أنشئ بلاغ صيانة في عقار [اكتب اسم العقار] بعنوان [وصف العطل]">إنشاء بلاغ صيانة (مسودة)</button>
    <button class="v23w-q" type="button" data-prefill="أسند البلاغ #1 إلى [اسم الفني]">إسناد بلاغ إلى فني (مسودة)</button>
    <button class="v23w-q" type="button" data-prefill="حدّث البلاغ #1 إلى قيد التنفيذ">تحديث حالة بلاغ (مسودة)</button>
    <button class="v23w-q" type="button" data-prefill="أنشئ مهمة للفني [اسم الفني] في عقار [اسم العقار] بعنوان [وصف المهمة]">إنشاء مهمة لفني (مسودة)</button>
    <button class="v23w-q" type="button" data-prefill="حدّث المهمة #1 إلى منجزة">إنجاز مهمة (مسودة)</button>
   </div>
  @endif
  @if($role==='field_worker')
   <div class="v23w-quick" style="margin-top:14px">
    <button class="v23w-q" type="button" data-prefill="حدّث المهمة # [اكتب رقمها] إلى قيد التنفيذ">تجهيز تحديث مهمة لي</button>
   </div>
  @endif
  <div class="assistant-note" style="margin-top:14px"><b>كيف يحمي النظام بياناتك؟</b><p>يُحدد هويتك وشركتك ودورك من جلسة تسجيل الدخول في الخادم، ولا تُقبل أرقام مستخدم أو شركة من المتصفح. للعمليات الحساسة نطلب تأكيداً برمز يُتحقق منه داخل معاملة قاعدة بيانات واحدة مع منع التكرار.</p></div>
 </aside>
</div>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const form=document.getElementById('assistantForm'),input=document.getElementById('chatQuestion'),feed=document.getElementById('chatMessages'),btn=document.getElementById('sendButton');
 const csrf=document.querySelector('meta[name="csrf-token"]').content;
 const routes={ask:@json(route('assistant.ask')),confirm:@json(route('assistant.actions.confirm')),cancel:@json(route('assistant.actions.cancel'))};
 const stateLabels={read_only:'قراءة فقط — بدون تغيير في السجلات',proposed:'إجراء مقترح (مسودة) — لم يُحفظ أي تغيير',completed:'تم التنفيذ — تم التحقق من السجل في قاعدة البيانات',cancelled:'أُلغي — بدون أي تغيير'};
 let resetNext=false,busy=false,lastQuestion='';
 function el(tag,cls,text){const e=document.createElement(tag);if(cls)e.className=cls;if(text!==undefined&&text!==null)e.textContent=String(text);return e;}
 function safeInternal(u){return typeof u==='string'&&u.startsWith('/')&&!u.startsWith('//');}
 function scroll(){feed.scrollTop=feed.scrollHeight;}
 function addBubble(role,text){const b=el('div','v23w-b '+role),t=el('div','v23w-ans',text);t.setAttribute('dir','auto');b.append(t);feed.append(b);scroll();return b;}
 function badge(st){return el('span','v23w-badge '+st,stateLabels[st]||stateLabels.read_only);}
 function addLinks(box,data){
  const links=el('div','v23w-links');
  if(data.details_url&&safeInternal(data.details_url)){const a=el('a',null,'فتح التفاصيل في المنصة');a.href=data.details_url;links.append(a);}
  (Array.isArray(data.sources)?data.sources:[]).forEach(s=>{if(s&&safeInternal(s.url)){const a=el('a',null,s.label||'المصدر');a.href=s.url;links.append(a);}});
  if(links.childNodes.length)box.append(links);
 }
 function retireOldDrafts(){
  document.querySelectorAll('[data-active-draft="1"]').forEach(c=>{
   c.removeAttribute('data-active-draft');
   c.querySelectorAll('button').forEach(b=>{b.disabled=true;});
   const n=c.querySelector('[data-draft-note]');if(n)n.textContent='أُحلّت هذه المسودة بمسودة أحدث — راجع أحدث بطاقة مقترحة.';
  });
 }
 function renderInto(box,data){
  box.textContent='';
  const st=['read_only','proposed','completed','cancelled'].includes(data.action_state)?data.action_state:'read_only';
  box.append(badge(st));
  const ans=el('div','v23w-ans',data.answer||data.summary||'');ans.setAttribute('dir','auto');box.append(ans);
  if(data.table&&Array.isArray(data.table.columns)&&Array.isArray(data.table.rows)&&data.table.rows.length){
   const wrap=el('div','v23w-tbl'),tb=el('table'),tr=el('tr');
   data.table.columns.forEach(c=>tr.append(el('th',null,c)));
   const th=el('thead');th.append(tr);tb.append(th);const body=el('tbody');
   data.table.rows.forEach(r=>{if(!Array.isArray(r))return;const row=el('tr');r.forEach(c=>row.append(el('td',null,c===null?'—':c)));body.append(row);});
   tb.append(body);wrap.append(tb);box.append(wrap);
  }
  addLinks(box,data);
  if(st==='proposed'&&data.draft&&/^\d{6}$/.test(String(data.draft.code))){retireOldDrafts();attachDraftActions(box,String(data.draft.code));}
  if(Array.isArray(data.suggestions)&&data.suggestions.length){
   const s=el('div','v23w-links');data.suggestions.slice(0,5).forEach(q=>{if(typeof q!=='string')return;const b=el('button','v23w-q',q);b.type='button';b.addEventListener('click',()=>ask(q));s.append(b);});box.append(s);
  }
  scroll();
 }
 function attachDraftActions(box,code){
  const card=el('div','v23w-card'),note=el('div',null,'بانتظار تأكيدك الصريح — رمز المسودة: ');
  card.setAttribute('data-active-draft','1');
  note.setAttribute('data-draft-note','1');
  const c=el('code',null,code);note.append(c);
  const acts=el('div','v23w-actions'),ok=el('button','v23w-btn ok','تأكيد التنفيذ'),cancel=el('button','v23w-btn mut','إلغاء المسودة');
  ok.type='button';cancel.type='button';
  let finished=false;
  ok.addEventListener('click',async()=>{
   if(finished||busy)return;busy=true;ok.disabled=true;cancel.disabled=true;ok.textContent='جاري التحقق والتنفيذ…';
   const res=await postJson(routes.confirm,{code});
   busy=false;
   if(res.ok){finished=true;ok.remove();cancel.remove();note.remove();renderInto(box,res.data);}
   else{ok.disabled=false;cancel.disabled=false;ok.textContent='إعادة التأكيد بنفس الرمز';const e=el('div','v23w-err',res.message);card.append(e);}
  });
  cancel.addEventListener('click',async()=>{
   if(finished||busy)return;busy=true;ok.disabled=true;cancel.disabled=true;
   const res=await postJson(routes.cancel,{});
   busy=false;
   if(res.ok){finished=true;renderInto(box,res.data);}else{cancel.disabled=false;ok.disabled=false;box.append(el('div','v23w-err',res.message));}
  });
  acts.append(ok,cancel);card.append(note,acts);box.append(card);scroll();
 }
 async function postJson(url,body){
  try{
   const r=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(body),credentials:'same-origin'});
   let j={};try{j=await r.json();}catch(_){}
   if(r.status===419)return {ok:false,message:'انتهت الجلسة. حدّث الصفحة وسجّل الدخول مجدداً.'};
   if(r.status===429)return {ok:false,message:'طلبات كثيرة خلال دقيقة — انتظر قليلاً ثم أعد المحاولة.'};
   if(r.status===403)return {ok:false,message:'لا تملك صلاحية لهذا الإجراء (أو تم رفضه من الخادم).'+(j.message?' '+j.message:'')};
   if(r.status===422)return {ok:false,message:'تحقق من صيغة البيانات المرسلة (رمز التأكيد يتكون من 6 أرقام).'+(j.message?' '+j.message:'')};
   if(!r.ok||!j||typeof j.answer!=='string')return {ok:false,message:j.answer||j.message||'تعذر الاتصال بالخادم — أعد المحاولة بنفس الرمز فلن يتكرر الحفظ.'};
   return {ok:true,data:j};
  }catch(_){return {ok:false,message:'انقطع الاتصال بالخادم — أعد المحاولة بنفس رمز التأكيد فلن يتكرر الحفظ.'};}
 }
 async function ask(question){
  question=String(question||'').trim();if(!question||busy)return;
  lastQuestion=question;addBubble('user',question);input.value='';busy=true;btn.disabled=true;btn.textContent='…';feed.setAttribute('aria-busy','true');
  const wait=el('div','v23w-b bot');const typ=el('div','v23w-typing');typ.append(el('span'),el('span'),el('span'));wait.append(typ);feed.append(wait);scroll();
  const res=await postJson(routes.ask,{question,reset_context:resetNext});resetNext=false;
  busy=false;btn.disabled=false;btn.textContent=document.documentElement.lang==='en'?'Send':'إرسال';feed.setAttribute('aria-busy','false');
  if(res.ok)renderInto(wait,res.data);else{wait.textContent='';wait.append(badge('read_only'),el('div','v23w-ans',res.message));}
  input.focus();scroll();
 }
 form.addEventListener('submit',e=>{e.preventDefault();ask(input.value);});
 input.addEventListener('input',()=>{input.setAttribute('dir',/^[A-Za-z]/.test(input.value.trim())?'ltr':'rtl');});
 document.querySelectorAll('[data-question]').forEach(b=>b.addEventListener('click',()=>ask(b.dataset.question)));
 document.querySelectorAll('[data-prefill]').forEach(b=>b.addEventListener('click',()=>{input.value=b.dataset.prefill;input.setAttribute('dir','rtl');input.focus();}));
 document.getElementById('resetContext').addEventListener('click',()=>{if(busy)return;resetNext=true;addBubble('bot','بدأت محادثة جديدة — سياق الأسئلة والمسودات غير المؤكدة السابقة لن يُستخدم.');});
 document.getElementById('langToggle').addEventListener('click',function(){
  const toEn=document.documentElement.lang!=='en';
  document.documentElement.lang=toEn?'en':'ar';
  this.textContent=toEn?'عربي':'English';
  document.querySelectorAll('[data-ar][data-en]').forEach(n=>n.textContent=toEn?n.dataset.en:n.dataset.ar);
  input.placeholder=toEn?'Ask about properties, collections, vouchers, maintenance, or request an action draft…':'اكتب سؤالك أو طلبك هنا… (مثال: ما نسبة الإشغال؟ أو: أنشئ بلاغ صيانة…)';
  btn.textContent=toEn?'Send':'إرسال';
 });
 feed.scrollTop=feed.scrollHeight;
});
</script>
@endpush
