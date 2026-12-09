/*
 * ASAB SOFT V13 — small progressive enhancements (no dependencies):
 *  1. Dependent unit pickers: <select data-units-of="propertySelectId"> whose <option data-property="ID">
 *     keeps only the units of the chosen property (fixes "property → its units only" everywhere).
 *  2. Kind-dependent sections: elements with data-kinds="a,b" (and optional data-kind-source="#id") are shown
 *     only for those kinds; hidden inputs inside are disabled so they are not submitted.
 *  3. Sidebar group open-state memory (details[data-nav-key]) — optional, stored per browser.
 * Server-side validation remains authoritative; this only improves the UI.
 */
(function () {
  'use strict';
  function ready(fn) { if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn); }

  function bindUnits(unitSel) {
    var prop = document.getElementById(unitSel.getAttribute('data-units-of'));
    if (!prop) return;
    var all = Array.prototype.slice.call(unitSel.options).map(function (o) { return o.cloneNode(true); });
    function apply() {
      var pid = prop.value, current = unitSel.value, keep = false;
      while (unitSel.options.length) unitSel.remove(0);
      all.forEach(function (o) {
        var owner = o.getAttribute('data-property');
        if (!o.value || !owner || !pid || owner === pid) {
          if (!pid && owner) return; // no property chosen: list stays empty except placeholder
          var c = o.cloneNode(true); unitSel.appendChild(c); if (c.value === current) keep = true;
        }
      });
      unitSel.value = keep ? current : '';
      unitSel.disabled = !pid && unitSel.hasAttribute('data-require-property');
      unitSel.dispatchEvent(new Event('change', { bubbles: true }));
    }
    prop.addEventListener('change', apply);
    apply();
  }

  function bindKinds(root) {
    var source = root.querySelector('[data-kind-source]');
    if (!source) return;
    function apply() {
      root.querySelectorAll('[data-kinds]').forEach(function (el) {
        var on = el.getAttribute('data-kinds').split(',').indexOf(source.value) !== -1;
        el.hidden = !on;
        el.querySelectorAll('input,select,textarea').forEach(function (i) { if (!i.hasAttribute('data-keep')) i.disabled = !on; });
      });
      root.querySelectorAll('[data-hint-for]').forEach(function (el) { el.hidden = el.getAttribute('data-hint-for') !== source.value; });
    }
    source.addEventListener('change', apply);
    apply();
  }

  function rememberNav() {
    try {
      var saved = JSON.parse(localStorage.getItem('asab-nav-open') || '{}');
      document.querySelectorAll('details[data-nav-key]').forEach(function (d) {
        var key = d.getAttribute('data-nav-key');
        if (!d.open && saved[key] === 1) d.open = true;
        d.addEventListener('toggle', function () { saved[key] = d.open ? 1 : 0; localStorage.setItem('asab-nav-open', JSON.stringify(saved)); });
      });
    } catch (_) {}
  }

  ready(function () {
    document.querySelectorAll('select[data-units-of]').forEach(bindUnits);
    document.querySelectorAll('[data-kind-form]').forEach(bindKinds);
    rememberNav();
  });
})();
