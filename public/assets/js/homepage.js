(function () {
  'use strict';

  const motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  const reduced = motionQuery.matches;
  const english = document.documentElement.lang === 'en';
  const numberFormat = new Intl.NumberFormat(english ? 'en-US' : 'ar-SA');
  const header = document.getElementById('site-header');

  const onScroll = () => {
    if (header) header.classList.toggle('is-scrolled', window.scrollY > 18);
  };
  onScroll();
  window.addEventListener('scroll', onScroll, { passive: true });

  // The buttons only choose the existing GET intent parameter; they are not ARIA tabs.
  const intent = document.getElementById('hp-intent');
  const intentButtons = Array.from(document.querySelectorAll('.hp-search-tabs [data-intent]'));
  intentButtons.forEach((button) => {
    button.addEventListener('click', () => {
      intentButtons.forEach((item) => {
        const selected = item === button;
        item.classList.toggle('active', selected);
        item.setAttribute('aria-pressed', String(selected));
      });
      if (intent) intent.value = button.dataset.intent || '';
    });
  });

  // Server-rendered values remain available without JavaScript. Motion is an enhancement only.
  const counters = document.querySelectorAll('[data-count]');
  const setFinal = (element) => {
    element.textContent = numberFormat.format(Number(element.dataset.count || 0));
  };
  if (reduced || !('IntersectionObserver' in window)) {
    counters.forEach(setFinal);
  } else {
    const counterObserver = new IntersectionObserver((entries, observer) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        const element = entry.target;
        const target = Number(element.dataset.count || 0);
        const start = performance.now();
        const duration = 750;
        const tick = (now) => {
          const progress = Math.min(1, (now - start) / duration);
          const eased = 1 - Math.pow(1 - progress, 3);
          element.textContent = numberFormat.format(Math.round(target * eased));
          if (progress < 1) window.requestAnimationFrame(tick);
        };
        window.requestAnimationFrame(tick);
        observer.unobserve(element);
      });
    }, { threshold: 0.35 });
    counters.forEach((counter) => counterObserver.observe(counter));
  }

  // Reveal styles are enabled only when IntersectionObserver is usable.
  const revealItems = Array.from(document.querySelectorAll('[data-reveal]'));
  if (!reduced && revealItems.length && 'IntersectionObserver' in window) {
    const revealObserver = new IntersectionObserver((entries, observer) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-visible');
        observer.unobserve(entry.target);
      });
    }, { rootMargin: '0px 0px -6% 0px', threshold: 0.06 });
    revealItems.forEach((item) => {
      if (item.getBoundingClientRect().top < window.innerHeight * 0.96) item.classList.add('is-visible');
      else revealObserver.observe(item);
    });
    document.documentElement.classList.add('home-motion-ready');
  } else {
    revealItems.forEach((item) => item.classList.add('is-visible'));
  }

  const flowDescription = document.getElementById('flow-desc');
  const flowNodes = Array.from(document.querySelectorAll('.hp-node'));
  flowNodes.forEach((node) => {
    node.addEventListener('click', () => {
      flowNodes.forEach((item) => {
        const selected = item === node;
        item.classList.toggle('active', selected);
        item.setAttribute('aria-pressed', String(selected));
      });
      if (flowDescription) flowDescription.textContent = node.dataset.flow || flowDescription.textContent;
    });
  });

  // Safe, deterministic, local presentation. No network request and no customer data.
  const demo = document.getElementById('ai-demo');
  const form = document.getElementById('ai-form');
  const answerFor = (question) => {
    const query = question.toLowerCase();
    if (query.includes('rent') || query.includes('إيجار') || query.includes('ايجار')) {
      return english
        ? 'Use Browse properties, choose For rent, then filter by city, type, rooms and budget. Only published available units are shown.'
        : 'استخدم صفحة تصفح العقارات، اختر «للإيجار»، ثم رشّح النتائج حسب المدينة والنوع والغرف والميزانية. تظهر الوحدات المتاحة المنشورة فقط.';
    }
    if (query.includes('خبر') || query.includes('khobar')) {
      return english
        ? 'Select Saudi Arabia, type Khobar in the city filter, then review the published results. This demo does not read live listings.'
        : 'اختر السعودية ثم اكتب الخبر في فلتر المدينة وراجع النتائج المنشورة. هذا العرض التوضيحي لا يقرأ البيانات الحية.';
    }
    if (query.includes('غرفتين') || query.includes('two-bedroom') || query.includes('2')) {
      return english
        ? 'Set Min rooms to 2 inside Advanced filters, then submit the search. The catalogue keeps the same filters and permissions.'
        : 'ضع «غرف على الأقل» = 2 ضمن الفلاتر المتقدمة ثم نفّذ البحث. صفحة النتائج تحافظ على نفس الفلاتر والصلاحيات.';
    }
    return english
      ? 'Inside the authenticated platform, the local assistant answers from authorized company data only. On this public page, use the real search form above for live listings.'
      : 'داخل المنصة المصادق عليها، يجيب المساعد المحلي من بيانات الشركة المصرح بها فقط. في هذه الصفحة العامة استخدم نموذج البحث الحقيقي أعلاه للوصول إلى الإعلانات المنشورة.';
  };
  const pushMessage = (text, outgoing) => {
    if (!demo) return;
    const message = document.createElement('div');
    message.className = 'msg ' + (outgoing ? 'out' : 'in');
    message.textContent = text;
    demo.appendChild(message);
    demo.scrollTop = demo.scrollHeight;
  };
  const askDemo = (question) => {
    if (!question) return;
    pushMessage(question, true);
    window.setTimeout(() => pushMessage(answerFor(question), false), reduced ? 0 : 350);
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
  document.querySelectorAll('[data-ai-question]').forEach((button) => {
    button.addEventListener('click', () => askDemo(button.dataset.aiQuestion || ''));
  });

  // WhatsApp content is rendered by Blade first. Animation pauses off-screen and in hidden tabs.
  const wa = document.getElementById('wa-demo');
  if (wa && !reduced) {
    const script = english ? [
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
    let inView = false;
    let intervalId = 0;
    const timers = new Set();

    const schedule = (callback, delay) => {
      const timer = window.setTimeout(() => {
        timers.delete(timer);
        callback();
      }, delay);
      timers.add(timer);
    };
    const showAll = () => wa.querySelectorAll('.is-entering').forEach((message) => message.classList.remove('is-entering'));
    const stop = () => {
      if (intervalId) window.clearInterval(intervalId);
      intervalId = 0;
      timers.forEach((timer) => window.clearTimeout(timer));
      timers.clear();
      showAll();
    };
    const play = () => {
      if (!inView || document.hidden) return;
      timers.forEach((timer) => window.clearTimeout(timer));
      timers.clear();
      wa.replaceChildren();
      script.forEach(([who, text], index) => {
        const message = document.createElement('div');
        message.className = 'wa-msg is-entering ' + (who === 'client' ? 'client' : 'bot');
        message.textContent = text;
        wa.appendChild(message);
        schedule(() => message.classList.remove('is-entering'), index * 520);
      });
    };
    const start = () => {
      if (!inView || document.hidden || intervalId) return;
      play();
      intervalId = window.setInterval(play, 6200);
    };

    if ('IntersectionObserver' in window) {
      const waObserver = new IntersectionObserver((entries) => {
        inView = entries[0]?.isIntersecting ?? false;
        if (inView) start();
        else stop();
      }, { threshold: 0.12 });
      waObserver.observe(wa);
    } else {
      inView = true;
      start();
    }
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) stop();
      else start();
    });
  }
})();
