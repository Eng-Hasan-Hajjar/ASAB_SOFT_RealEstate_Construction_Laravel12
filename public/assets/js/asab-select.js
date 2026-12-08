/*!
 * ASAB SOFT V11 — Searchable Dropdown (القوائم المنسدلة الذكية)
 *
 * Progressive enhancement over a native <select>: the native element stays in the form and is
 * always the source of truth, so submitted values, old() re-population, server validation and
 * other scripts that read/write select.value keep working unchanged. Without JavaScript the
 * plain select is used.
 *
 * Enhanced automatically:
 *   - any <select data-searchable>
 *   - any single <select> with >= 8 options (unless it has data-native, multiple or size>1)
 * Options:
 *   data-remote="/url"     server search: GET url?q=… → {"results":[{"id","text","hint"}]}
 *   data-placeholder="…"   text shown when nothing is selected
 *   data-autosubmit        submit the parent form after a choice
 * Search ignores Arabic hamza/alef variants, taa marbuta, alef maqsura, diacritics, tatweel,
 * and Arabic-Indic digits; English is case-insensitive.
 * Keyboard: Enter/Space/↓ open · type to filter · ↑/↓/Home/End move · Enter choose · Esc/Tab close.
 */
(function () {
  'use strict';
  var THRESHOLD = 8;
  var uid = 0;
  var DIGITS = { '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4', '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9',
    '۰': '0', '۱': '1', '۲': '2', '۳': '3', '۴': '4', '۵': '5', '۶': '6', '۷': '7', '۸': '8', '۹': '9' };

  function normalize(s) {
    return String(s || '').toLowerCase()
      .replace(/[٠-٩۰-۹]/g, function (d) { return DIGITS[d]; })
      .replace(/[ً-ٰٟـ]/g, '')
      .replace(/[أإآٱ]/g, 'ا').replace(/ى/g, 'ي').replace(/ؤ/g, 'و').replace(/ئ/g, 'ي').replace(/ة/g, 'ه')
      .replace(/\s+/g, ' ').trim();
  }

  function shouldEnhance(sel) {
    if (sel.dataset.ssReady || sel.multiple || sel.size > 1 || sel.hasAttribute('data-native')) return false;
    if (sel.closest('template')) return false;
    return sel.hasAttribute('data-searchable') || sel.hasAttribute('data-remote') || sel.options.length >= THRESHOLD;
  }

  function Searchable(sel) {
    this.sel = sel;
    this.remote = sel.dataset.remote || '';
    this.id = 'ss' + (++uid);
    this.items = [];
    this.active = -1;
    this.timer = null;
    this.reqSeq = 0;
    this.build();
  }

  Searchable.prototype.build = function () {
    var sel = this.sel, self = this;
    sel.dataset.ssReady = '1';
    var wrap = document.createElement('div');
    wrap.className = 'ss';
    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);
    sel.classList.add('ss-native');
    sel.tabIndex = -1;
    sel.setAttribute('aria-hidden', 'true');

    var toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'ss-toggle';
    toggle.setAttribute('aria-haspopup', 'listbox');
    toggle.setAttribute('aria-expanded', 'false');
    toggle.setAttribute('aria-controls', this.id + '-list');
    var label = sel.id ? document.querySelector('label[for="' + sel.id + '"]') : null;
    if (label) {
      if (!label.id) label.id = this.id + '-label';
      toggle.setAttribute('aria-labelledby', label.id + ' ' + this.id + '-value');
      label.addEventListener('click', function (e) { e.preventDefault(); toggle.focus(); });
    } else if (sel.getAttribute('aria-label')) {
      toggle.setAttribute('aria-label', sel.getAttribute('aria-label'));
    }
    var value = document.createElement('span');
    value.className = 'ss-value';
    value.id = this.id + '-value';
    toggle.appendChild(value);
    var caret = document.createElement('span');
    caret.className = 'ss-caret';
    caret.setAttribute('aria-hidden', 'true');
    toggle.appendChild(caret);

    var panel = document.createElement('div');
    panel.className = 'ss-panel';
    panel.hidden = true;
    var search = document.createElement('input');
    search.type = 'search';
    search.className = 'ss-search';
    search.setAttribute('role', 'combobox');
    search.setAttribute('aria-autocomplete', 'list');
    search.setAttribute('aria-controls', this.id + '-list');
    search.setAttribute('aria-expanded', 'true');
    search.setAttribute('autocomplete', 'off');
    search.setAttribute('enterkeyhint', 'search');
    search.placeholder = this.remote ? 'اكتب للبحث…' : 'بحث…';
    search.setAttribute('aria-label', 'بحث داخل القائمة');
    var list = document.createElement('ul');
    list.className = 'ss-list';
    list.id = this.id + '-list';
    list.setAttribute('role', 'listbox');
    var status = document.createElement('div');
    status.className = 'ss-status';
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    panel.appendChild(search);
    panel.appendChild(list);
    panel.appendChild(status);
    wrap.appendChild(toggle);
    wrap.appendChild(panel);

    this.wrap = wrap; this.toggle = toggle; this.value = value; this.panel = panel;
    this.search = search; this.list = list; this.status = status;

    toggle.addEventListener('click', function () { self.isOpen() ? self.close(true) : self.open(); });
    toggle.addEventListener('keydown', function (e) { self.onToggleKey(e); });
    search.addEventListener('input', function () { self.filter(search.value); });
    search.addEventListener('keydown', function (e) { self.onSearchKey(e); });
    list.addEventListener('mousedown', function (e) { e.preventDefault(); });
    list.addEventListener('click', function (e) {
      var li = e.target.closest('[role="option"]');
      if (li && li.getAttribute('aria-disabled') !== 'true') self.choose(Number(li.dataset.index));
    });
    sel.addEventListener('change', function () { self.render(); });
    sel.addEventListener('invalid', function () { wrap.classList.add('ss-invalid'); });
    if (sel.form) sel.form.addEventListener('reset', function () { setTimeout(function () { self.render(); }, 0); });
    new MutationObserver(function () { self.render(); }).observe(sel, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] });
    this.render();
  };

  Searchable.prototype.isOpen = function () { return !this.panel.hidden; };

  Searchable.prototype.render = function () {
    var opt = this.sel.options[this.sel.selectedIndex];
    var placeholder = this.sel.dataset.placeholder || 'اختر…';
    var empty = !opt || opt.value === '';
    this.value.textContent = empty ? (opt && opt.textContent.trim() && !this.sel.dataset.placeholder ? opt.textContent.trim() : placeholder) : opt.textContent.trim();
    this.toggle.classList.toggle('is-placeholder', empty);
    this.toggle.disabled = this.sel.disabled;
    if (!empty) this.wrap.classList.remove('ss-invalid');
  };

  Searchable.prototype.localItems = function () {
    return Array.prototype.map.call(this.sel.options, function (o, i) {
      return { index: i, value: o.value, text: o.textContent.trim(), hint: o.dataset.hint || '',
        disabled: o.disabled || o.hidden, key: normalize(o.textContent + ' ' + (o.dataset.hint || '') + ' ' + o.value) };
    });
  };

  Searchable.prototype.open = function () {
    if (this.sel.disabled) return;
    if (this.isOpen()) { this.search.focus(); return; }
    document.querySelectorAll('.ss.is-open').forEach(function (w) { if (w._ss) w._ss.close(false); });
    this.wrap.classList.add('is-open');
    this.wrap._ss = this;
    this.panel.hidden = false;
    this.toggle.setAttribute('aria-expanded', 'true');
    this.search.value = '';
    this.filter('');
    var self = this;
    // Focus synchronously so keys typed right after opening land in the search box, not the toggle.
    this.search.focus();
    this.outside = function (e) { if (!self.wrap.contains(e.target)) self.close(false); };
    document.addEventListener('pointerdown', this.outside, true);
  };

  Searchable.prototype.close = function (focusToggle) {
    this.panel.hidden = true;
    this.wrap.classList.remove('is-open');
    this.toggle.setAttribute('aria-expanded', 'false');
    this.search.removeAttribute('aria-activedescendant');
    if (this.outside) document.removeEventListener('pointerdown', this.outside, true);
    if (focusToggle) this.toggle.focus();
  };

  Searchable.prototype.filter = function (q) {
    var self = this;
    if (this.remote) {
      clearTimeout(this.timer);
      if (!q.trim()) { this.items = this.localItems().filter(function (i) { return i.value !== ''; }); this.paint(this.items.length ? '' : 'اكتب حرفاً أو أكثر للبحث'); return; }
      this.status.textContent = 'جارٍ البحث…';
      this.timer = setTimeout(function () { self.fetchRemote(q); }, 220);
      return;
    }
    var n = normalize(q);
    var words = n ? n.split(' ') : [];
    this.items = this.localItems().filter(function (it) {
      return words.every(function (w) { return it.key.indexOf(w) !== -1; });
    });
    this.paint(this.items.length ? '' : 'لا توجد نتائج');
  };

  Searchable.prototype.fetchRemote = function (q) {
    var self = this, seq = ++this.reqSeq;
    var url = this.remote + (this.remote.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(q);
    fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (data) {
        if (seq !== self.reqSeq) return;
        self.items = (data.results || []).map(function (r, i) {
          return { index: -1, remoteIndex: i, value: String(r.id), text: String(r.text), hint: r.hint ? String(r.hint) : '', disabled: false };
        });
        self.paint(self.items.length ? '' : 'لا توجد نتائج');
      })
      .catch(function () { if (seq === self.reqSeq) { self.items = []; self.paint('تعذر البحث، حاول مرة أخرى'); } });
  };

  Searchable.prototype.paint = function (message) {
    var self = this, current = this.sel.value;
    this.list.textContent = '';
    this.active = -1;
    this.items.forEach(function (it, i) {
      var li = document.createElement('li');
      li.id = self.id + '-opt-' + i;
      li.setAttribute('role', 'option');
      li.dataset.index = String(i);
      li.className = 'ss-option';
      var t = document.createElement('span');
      t.className = 'ss-text';
      t.textContent = it.text || '—';
      li.appendChild(t);
      if (it.hint) { var h = document.createElement('small'); h.textContent = it.hint; li.appendChild(h); }
      if (it.disabled) li.setAttribute('aria-disabled', 'true');
      var selected = it.value === current && current !== '';
      li.setAttribute('aria-selected', selected ? 'true' : 'false');
      if (selected) self.active = i;
      self.list.appendChild(li);
    });
    if (this.active === -1 && this.items.length) this.active = this.firstEnabled(0, 1);
    this.highlight();
    this.status.textContent = message || (this.items.length + ' نتيجة');
  };

  Searchable.prototype.firstEnabled = function (from, step) {
    for (var i = from; i >= 0 && i < this.items.length; i += step) if (!this.items[i].disabled) return i;
    return -1;
  };

  Searchable.prototype.highlight = function () {
    var self = this;
    Array.prototype.forEach.call(this.list.children, function (li, i) { li.classList.toggle('is-active', i === self.active); });
    var el = this.list.children[this.active];
    if (el) { this.search.setAttribute('aria-activedescendant', el.id); el.scrollIntoView({ block: 'nearest' }); }
    else this.search.removeAttribute('aria-activedescendant');
  };

  Searchable.prototype.move = function (step) {
    if (!this.items.length) return;
    var next = this.firstEnabled(this.active + step, step);
    if (next !== -1) { this.active = next; this.highlight(); }
  };

  Searchable.prototype.choose = function (i) {
    var it = this.items[i];
    if (!it || it.disabled) return;
    var sel = this.sel;
    if (it.index === -1) {
      // Remote result: make sure the native select owns an <option> for it so the value submits.
      var existing = Array.prototype.find.call(sel.options, function (o) { return o.value === it.value; });
      if (!existing) {
        existing = new Option(it.text, it.value);
        if (it.hint) existing.dataset.hint = it.hint;
        sel.appendChild(existing);
      }
    }
    var changed = sel.value !== it.value;
    sel.value = it.value;
    this.render();
    this.close(true);
    if (changed) {
      sel.dispatchEvent(new Event('input', { bubbles: true }));
      sel.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (sel.hasAttribute('data-autosubmit') && sel.form && it.value !== '') {
      if (typeof sel.form.requestSubmit === 'function') sel.form.requestSubmit(); else sel.form.submit();
    }
  };

  Searchable.prototype.onToggleKey = function (e) {
    if (['ArrowDown', 'ArrowUp', 'Enter', ' ', 'Spacebar'].indexOf(e.key) !== -1) { e.preventDefault(); this.open(); return; }
    if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
      e.preventDefault();
      this.open();
      this.search.value += e.key;
      this.filter(this.search.value);
    }
  };

  Searchable.prototype.onSearchKey = function (e) {
    switch (e.key) {
      case 'ArrowDown': e.preventDefault(); this.move(1); break;
      case 'ArrowUp': e.preventDefault(); this.move(-1); break;
      case 'Home': if (!this.search.value) { e.preventDefault(); this.active = this.firstEnabled(0, 1); this.highlight(); } break;
      case 'End': if (!this.search.value) { e.preventDefault(); this.active = this.firstEnabled(this.items.length - 1, -1); this.highlight(); } break;
      case 'Enter': e.preventDefault(); if (this.active > -1) this.choose(this.active); break;
      case 'Escape': e.preventDefault(); this.close(true); break;
      case 'Tab': this.close(false); break;
    }
  };

  function enhanceAll(root) {
    (root || document).querySelectorAll('select').forEach(function (sel) {
      if (shouldEnhance(sel)) { try { new Searchable(sel); } catch (err) { /* never break the native form */ } }
    });
  }

  window.AsabSelect = { enhance: enhanceAll, normalize: normalize };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { enhanceAll(); });
  else enhanceAll();
  // Rows added later (e.g. dynamic form sections) are enhanced too.
  new MutationObserver(function (records) {
    records.forEach(function (r) {
      r.addedNodes.forEach(function (n) {
        if (n.nodeType !== 1 || (n.closest && n.closest('.ss'))) return;
        if (n.tagName === 'SELECT') { if (shouldEnhance(n)) new Searchable(n); }
        else if (n.querySelectorAll) enhanceAll(n);
      });
    });
  }).observe(document.documentElement, { childList: true, subtree: true });
})();
