(function () {
  'use strict';
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const header = document.getElementById('site-header');
  const onScroll = () => header && header.classList.toggle('is-scrolled', window.scrollY > 18);
  onScroll();
  window.addEventListener('scroll', onScroll, { passive: true });

  const intent = document.getElementById('hp-intent');
  document.querySelectorAll('.hp-search-tabs [data-intent]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.hp-search-tabs [data-intent]').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      if (intent) intent.value = btn.dataset.intent || '';
    });
  });

  const counters = document.querySelectorAll('[data-count]');
  const setFinal = (el) => { el.textContent = new Intl.NumberFormat(document.documentElement.lang === 'en' ? 'en-US' : 'ar-SA').format(Number(el.dataset.count || 0)); };
  if (reduced || !('IntersectionObserver' in window)) {
    counters.forEach(setFinal);
  } else {
    const io = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        const el = entry.target;
        const target = Number(el.dataset.count || 0);
        const start = performance.now();
        const duration = 900;
        const tick = (now) => {
          const p = Math.min(1, (now - start) / duration);
          const eased = 1 - Math.pow(1 - p, 3);
          el.textContent = new Intl.NumberFormat(document.documentElement.lang === 'en' ? 'en-US' : 'ar-SA').format(Math.round(target * eased));
          if (p < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
        io.unobserve(el);
      });
    }, { threshold: 0.45 });
    counters.forEach((el) => io.observe(el));
  }

  const flowDesc = document.getElementById('flow-desc');
  document.querySelectorAll('.hp-node').forEach((node) => {
    node.addEventListener('click', () => {
      document.querySelectorAll('.hp-node').forEach((n) => n.classList.remove('active'));
      node.classList.add('active');
      if (flowDesc) flowDesc.textContent = node.dataset.flow || flowDesc.textContent;
    });
  });

  const demo = document.getElementById('ai-demo');
  const form = document.getElementById('ai-form');
  const answerFor = (question) => {
    const q = question.toLowerCase();
    if (q.includes('rent') || q.includes('إيجار') || q.includes('ايجار')) return document.documentElement.lang === 'en' ? 'Use Browse properties, choose For rent, then filter by city, type, rooms and budget. Only published available units are shown.' : 'استخدم صفحة تصفح العقارات، اختر «للإيجار»، ثم رشّح النتائج حسب المدينة والنوع والغرف والميزانية. تظهر الوحدات المتاحة المنشورة فقط.';
    if (q.includes('خبر') || q.includes('khobar')) return document.documentElement.lang === 'en' ? 'Select Saudi Arabia, type Khobar in the city filter, then review the published results. This demo does not read live listings.' : 'اختر السعودية ثم اكتب الخبر في فلتر المدينة وراجع النتائج المنشورة. هذا العرض التوضيحي لا يقرأ البيانات الحية.';
    if (q.includes('غرفتين') || q.includes('two-bedroom') || q.includes('2')) return document.documentElement.lang === 'en' ? 'Set Min rooms to 2 inside Advanced filters, then submit the search. The catalogue keeps the same filters and permissions.' : 'ضع «غرف على الأقل» = 2 ضمن الفلاتر المتقدمة ثم نفّذ البحث. صفحة النتائج تحافظ على نفس الفلاتر والصلاحيات.';
    return document.documentElement.lang === 'en' ? 'Inside the authenticated platform, the local assistant answers from authorized company data only. On this public page, use the real search form above for live listings.' : 'داخل المنصة المصادق عليها، يجيب المساعد المحلي من بيانات الشركة المصرح بها فقط. في هذه الصفحة العامة استخدم نموذج البحث الحقيقي أعلاه للوصول إلى الإعلانات المنشورة.';
  };
  const pushMsg = (text, out) => {
    if (!demo) return;
    const div = document.createElement('div');
    div.className = 'msg ' + (out ? 'out' : 'in');
    div.textContent = text;
    demo.appendChild(div);
    demo.scrollTop = demo.scrollHeight;
  };
  const askDemo = (question) => {
    if (!question) return;
    pushMsg(question, true);
    window.setTimeout(() => pushMsg(answerFor(question), false), reduced ? 0 : 420);
  };
  if (form) {
    form.addEventListener('submit', (event) => {
      event.preventDefault();
      const input = form.querySelector('input[name="question"]');
      askDemo((input.value || '').trim());
      input.value = '';
      input.focus();
    });
  }
  document.querySelectorAll('[data-ai-question]').forEach((btn) => btn.addEventListener('click', () => askDemo(btn.dataset.aiQuestion)));

  const wa = document.getElementById('wa-demo');
  if (wa) {
    const en = document.documentElement.lang === 'en';
    const script = en ? [
      ['client', 'Do you have a furnished apartment in Khobar?'],
      ['bot', 'Welcome. Do you prefer monthly or yearly rent?'],
      ['client', 'Monthly, two bedrooms and a living room.'],
      ['bot', 'I can help you search options that match your needs.']
    ] : [
      ['client', 'هل تتوفر شقة مفروشة في الخبر؟'],
      ['bot', 'أهلًا بك، هل ترغب في إيجار شهري أم سنوي؟'],
      ['client', 'شهري، غرفتان وصالة.'],
      ['bot', 'يمكنني مساعدتك في البحث عن الخيارات المطابقة لاحتياجاتك.']
    ];
    let index = 0;
    const play = () => {
      wa.innerHTML = '';
      script.forEach(([who, text], i) => {
        const div = document.createElement('div');
        div.className = 'wa-msg ' + (who === 'client' ? 'client' : 'bot');
        div.textContent = text;
        wa.appendChild(div);
        window.setTimeout(() => div.classList.add('show'), reduced ? 0 : i * 650);
      });
    };
    play();
    if (!reduced) window.setInterval(play, 5200);
  }
})();
