/* V10.0 — PWA + safe data entry UX (confirm modals, review-before-save, double-submit guard). */
(function () {
  'use strict';

  /* ------------------------------------------------------------------ *
   * V10-F01 — Service worker registration (static assets only, see sw.js)
   * ------------------------------------------------------------------ */
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('/sw.js').catch(function () { /* offline support is best-effort */ });
    });
  }

  /* ------------------------------------------------------------------ *
   * V10-F01 — «تثبيت تطبيق عصب سوفت» install button
   * ------------------------------------------------------------------ */
  var installBtn = document.getElementById('pwaInstallBtn');
  var deferredPrompt = null;

  function isInstalled() {
    return window.matchMedia('(display-mode: standalone)').matches
      || window.matchMedia('(display-mode: window-controls-overlay)').matches
      || navigator.standalone === true;
  }
  function hideInstallBtn() { if (installBtn) installBtn.hidden = true; }

  if (installBtn) {
    if (isInstalled()) {
      hideInstallBtn(); // already installed — never show the button
    } else {
      window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        deferredPrompt = event;
        installBtn.hidden = false; // browser confirmed installability
      });
      window.addEventListener('appinstalled', function () {
        deferredPrompt = null;
        hideInstallBtn();
      });
      // iOS / browsers without beforeinstallprompt: keep hidden (no fake prompts).
      installBtn.addEventListener('click', function () {
        if (!deferredPrompt) { hideInstallBtn(); return; }
        deferredPrompt.prompt();
        deferredPrompt.userChoice.finally(function () {
          deferredPrompt = null;
          installBtn.hidden = true;
        });
      });
    }
  }

  /* ------------------------------------------------------------------ *
   * V10-F04/F05 — Professional modal builder (RTL, accessible, no deps)
   * ------------------------------------------------------------------ */
  function asabModal(options) {
    var overlay = document.createElement('div');
    overlay.className = 'asab-modal-overlay';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');

    var modal = document.createElement('div');
    modal.className = 'asab-modal' + (options.danger ? ' asab-modal-danger' : '');

    var head = document.createElement('div');
    head.className = 'asab-modal-head';
    var icon = document.createElement('span');
    icon.className = 'asab-modal-icon';
    icon.textContent = options.danger ? '⚠' : 'ⓘ';
    var title = document.createElement('h3');
    title.textContent = options.title || 'تأكيد';
    head.appendChild(icon);
    head.appendChild(title);

    var body = document.createElement('div');
    body.className = 'asab-modal-body';
    if (typeof options.body === 'string') body.innerHTML = options.body;
    else if (options.body) body.appendChild(options.body);

    var actions = document.createElement('div');
    actions.className = 'asab-modal-actions';

    var cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'btn ghost';
    cancel.textContent = options.cancelLabel || 'إلغاء';

    var ok = document.createElement('button');
    ok.type = 'button';
    ok.className = options.danger ? 'btn danger' : 'btn primary';
    ok.textContent = options.okLabel || 'تأكيد';

    actions.appendChild(cancel);
    actions.appendChild(ok);
    modal.appendChild(head);
    modal.appendChild(body);
    modal.appendChild(actions);
    overlay.appendChild(modal);
    document.body.appendChild(overlay);

    function close(result) {
      overlay.remove();
      document.removeEventListener('keydown', onKey);
      if (options.onClose) options.onClose(result);
    }
    function onKey(e) { if (e.key === 'Escape') close(false); }
    document.addEventListener('keydown', onKey);
    overlay.addEventListener('click', function (e) { if (e.target === overlay) close(false); });
    cancel.addEventListener('click', function () { close(false); });
    ok.addEventListener('click', function () {
      if (options.onConfirm) { options.onConfirm(close); } else { close(true); }
    });
    (options.focus || ok).focus();
    return { close: close, ok: ok };
  }

  function escapeHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /* ------------------------------------------------------------------ *
   * V10-F04 — .js-confirm: professional confirmation before dangerous forms
   * data-name (record name), data-title, data-confirm (message), data-ok,
   * data-danger=1 styles the modal as destructive.
   * ------------------------------------------------------------------ */
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement)) return;

    if (form.classList.contains('js-confirm') && !form.dataset.confirmed) {
      event.preventDefault();
      var name = form.dataset.name || '';
      asabModal({
        danger: form.dataset.danger === '1',
        title: form.dataset.title || 'تأكيد العملية',
        body: '<p>' + escapeHtml(form.dataset.confirm || 'هل أنت متأكد من تنفيذ هذه العملية؟') + '</p>'
          + (name ? '<p class="asab-modal-record">السجل: <b>' + escapeHtml(name) + '</b></p>' : ''),
        okLabel: form.dataset.ok || 'تأكيد',
        onConfirm: function (close) {
          form.dataset.confirmed = '1';
          close(true);
          if (form.requestSubmit) form.requestSubmit(); else form.submit();
        }
      });
      return;
    }

    if (form.classList.contains('js-purge') && !form.dataset.confirmed) {
      event.preventDefault();
      var expected = form.dataset.name || '';
      var input = document.createElement('input');
      input.type = 'text';
      input.className = 'asab-purge-input';
      input.setAttribute('dir', 'auto');
      input.setAttribute('placeholder', expected);
      input.setAttribute('autocomplete', 'off');
      var wrap = document.createElement('div');
      wrap.innerHTML = '<p>هذه العملية <b>نهائية ولا يمكن التراجع عنها</b>. سيبقى أثرها في سجل النشاطات.</p>'
        + '<p class="asab-modal-record">للتأكيد اكتب اسم السجل تماماً: <b>' + escapeHtml(expected) + '</b></p>';
      wrap.appendChild(input);
      var modal = asabModal({
        danger: true,
        title: 'حذف نهائي من سلة المحذوفات',
        body: wrap,
        okLabel: 'حذف نهائي',
        focus: input,
        onConfirm: function (close) {
          if (input.value.trim() !== expected) {
            input.classList.add('is-invalid');
            input.focus();
            return; // keep modal open — typed confirmation must match exactly
          }
          var hidden = form.querySelector('input[name="confirm_name"]');
          if (!hidden) {
            hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'confirm_name';
            form.appendChild(hidden);
          }
          hidden.value = input.value.trim();
          form.dataset.confirmed = '1';
          close(true);
          if (form.requestSubmit) form.requestSubmit(); else form.submit();
        }
      });
      modal.ok.disabled = false;
      return;
    }

    /* V10-F05 — .js-review-form: summary + confirmation before saving. */
    if (form.classList.contains('js-review-form') && !form.dataset.confirmed) {
      event.preventDefault();
      var rows = [];
      var sensitive = ['status', 'monthly_rent', 'property_id', 'budget', 'contract_value', 'amount', 'contact_id'];
      form.querySelectorAll('[data-review-field]').forEach(function (field) {
        var label = field.dataset.label || field.name;
        var value = '';
        if (field.tagName === 'SELECT') {
          var opt = field.options[field.selectedIndex];
          value = opt ? opt.textContent.trim() : '';
        } else {
          value = (field.value || '').trim();
        }
        if (value === '') value = '—';
        var changed = field.dataset.original !== undefined && field.dataset.original !== (field.value || '');
        var warn = sensitive.indexOf(field.name) !== -1 && changed;
        rows.push('<div class="asab-review-row' + (changed ? ' changed' : '') + (warn ? ' sensitive' : '') + '">'
          + '<span>' + escapeHtml(label) + '</span><b>' + escapeHtml(value) + (warn ? ' ⚠' : '') + '</b></div>');
      });
      var bodyEl = document.createElement('div');
      bodyEl.innerHTML = '<p>راجع البيانات التالية قبل الحفظ. الحقول المميزة تغيّرت أو حساسة — تأكد من صحتها.</p>'
        + '<div class="asab-review-list">' + rows.join('') + '</div>';
      asabModal({
        title: form.dataset.mode === 'edit' ? 'مراجعة التعديلات قبل الحفظ' : 'مراجعة البيانات قبل الحفظ',
        body: bodyEl,
        okLabel: 'حفظ نهائي',
        cancelLabel: 'عودة للتعديل',
        onConfirm: function (close) {
          form.dataset.confirmed = '1';
          close(true);
          if (form.requestSubmit) form.requestSubmit(); else form.submit();
        }
      });
      return;
    }
  }, true); // capture phase: we intercept before any other submit handler

  /* ------------------------------------------------------------------ *
   * V10-F05 — double-submit prevention (server constraints stay the real
   * guarantee; this stops accidental double clicks / impatient re-submits).
   * Runs after the interception above: if a modal cancelled the submit
   * (defaultPrevented), the form stays fully enabled.
   * ------------------------------------------------------------------ */
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    window.setTimeout(function () {
      if (event.defaultPrevented) return;
      form.classList.add('is-loading');
      form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (btn) {
        btn.disabled = true;
        btn.setAttribute('aria-busy', 'true');
      });
    }, 0);
  });
})();
