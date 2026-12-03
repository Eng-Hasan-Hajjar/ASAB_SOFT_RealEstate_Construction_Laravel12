(function () {
  'use strict';

  const nav = document.getElementById('pub-links');
  const toggle = document.getElementById('nav-toggle');
  if (nav && toggle) {
    const setMenu = (open, returnFocus) => {
      nav.classList.toggle('open', open);
      toggle.setAttribute('aria-expanded', String(open));
      const label = open ? toggle.dataset.labelClose : toggle.dataset.labelOpen;
      if (label) toggle.setAttribute('aria-label', label);
      if (!open && returnFocus) toggle.focus();
    };
    const isOpen = () => toggle.getAttribute('aria-expanded') === 'true';

    toggle.addEventListener('click', () => setMenu(!isOpen(), false));
    nav.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => setMenu(false, false)));
    document.addEventListener('click', (event) => {
      if (isOpen() && !nav.contains(event.target) && !toggle.contains(event.target)) setMenu(false, false);
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && isOpen()) setMenu(false, true);
    });
    window.addEventListener('resize', () => {
      if (window.getComputedStyle(toggle).display === 'none' && isOpen()) setMenu(false, false);
    }, { passive: true });
  }

  const unit = document.getElementById('request-unit');
  document.querySelectorAll('[data-unit-id]').forEach((link) => {
    link.addEventListener('click', () => {
      if (unit) unit.value = link.dataset.unitId;
    });
  });
})();
