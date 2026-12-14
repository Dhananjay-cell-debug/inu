/* ==========================================================================
   Atmosphere behaviour, shared by every page.

   The scroll maths that drives the fluid field is paparazzientertainment.in's
   (app.js, updateScroll); the drag-to-scrub rail is paparazzi.krildigital.com's
   enableDragScroll (movies.js) unchanged; the consent model — four categories,
   one locked, a versioned record that lapses after a year — is
   welcome-woods.vercel.app's.
   ========================================================================== */
(() => {
  'use strict';
  const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const lowPowerDevice = matchMedia('(max-width: 900px), (pointer: coarse)').matches;

  /* --- Fluid field drift, their loop unchanged --------------------------- */
  const fields = [...document.querySelectorAll('.fluid-section')];
  if (fields.length && !reduceMotion && !lowPowerDevice) {
    let ticking = false;
    const updateFields = () => {
      ticking = false;
      fields.forEach((section, i) => {
        const rect = section.getBoundingClientRect();
        if (rect.bottom < 0 || rect.top > innerHeight) return;
        const local = (innerHeight - rect.top) / (innerHeight + rect.height);
        section.style.setProperty('--section-y', `${(local - .5) * 85}px`);
        section.style.setProperty('--section-x', `${(local - .5) * (i % 2 ? -45 : 45)}px`);
        section.style.setProperty('--section-grid', `${(local - .5) * 24}px`);
      });
    };
    const requestFields = () => { if (!ticking) { ticking = true; requestAnimationFrame(updateFields); } };
    addEventListener('scroll', requestFields, { passive: true });
    addEventListener('resize', requestFields, { passive: true });
    updateFields();
  }

  /* --- Consent ----------------------------------------------------------- */
  const STORE = 'inu-consent', VERSION = 1, DAYS = 365;
  const CATEGORIES = [
    { id: 'essential', locked: true },
    { id: 'functional', locked: false },
    { id: 'analytics', locked: false },
    { id: 'marketing', locked: false }
  ];
  const optional = CATEGORIES.filter(c => !c.locked).map(c => c.id);
  const noneChosen = () => ({ essential: true, ...Object.fromEntries(optional.map(id => [id, false])) });
  const allChosen = () => ({ essential: true, ...Object.fromEntries(optional.map(id => [id, true])) });

  function readRecord() {
    let raw = null;
    try { raw = localStorage.getItem(STORE); } catch { return null; }
    if (!raw) return null;
    let record = null;
    try { record = JSON.parse(raw); } catch { return null; }
    if (!record || record.version !== VERSION || !record.choices) return null;
    if (Date.now() - (record.at || 0) > DAYS * 24 * 60 * 60 * 1000) return null;
    return record;
  }
  const currentChoices = () => readRecord()?.choices || noneChosen();
  function store(choices) {
    const record = { version: VERSION, at: Date.now(), choices: { ...noneChosen(), ...choices, essential: true } };
    try { localStorage.setItem(STORE, JSON.stringify(record)); } catch { /* private mode: honour for this visit only */ }
    document.documentElement.dataset.consent = optional.filter(id => record.choices[id]).join(' ') || 'essential';
    dispatchEvent(new CustomEvent('inu:consent', { detail: record.choices }));
  }

  const bar = document.querySelector('.cookie-bar');
  const panel = document.querySelector('.cookie-panel');
  if (bar && panel) {
    const switches = [...panel.querySelectorAll('.cookie-switch')];
    let draft = currentChoices();
    let opener = null;

    const paintSwitches = () => switches.forEach(button => {
      const id = button.dataset.category, on = id === 'essential' || draft[id];
      button.classList.toggle('is-on', !!on);
      button.setAttribute('aria-checked', String(!!on));
    });

    const showBar = show => {
      bar.classList.toggle('is-visible', show);
      bar.inert = !show;
      if (show) bar.removeAttribute('aria-hidden'); else bar.setAttribute('aria-hidden', 'true');
      // Keep the sound toggle clear of the bar, the way their offset var does.
      document.documentElement.style.setProperty('--cookie-offset', show ? `${bar.offsetHeight}px` : '0px');
    };

    const settle = choices => { store(choices); showBar(false); closePanel(); };

    function openPanel() {
      opener = document.activeElement;
      draft = currentChoices();
      paintSwitches();
      document.body.style.overflow = 'hidden';
      panel.showModal();
    }
    function closePanel() {
      if (!panel.open) return;
      panel.close();
      document.body.style.overflow = '';
      opener?.focus?.({ preventScroll: true });
    }

    switches.forEach(button => button.addEventListener('click', () => {
      const id = button.dataset.category;
      if (id === 'essential') return;
      draft = { ...draft, [id]: !draft[id] };
      paintSwitches();
    }));

    panel.addEventListener('cancel', e => { e.preventDefault(); closePanel(); });
    panel.addEventListener('click', e => { if (e.target === panel) closePanel(); });
    panel.querySelector('.cookie-panel-close')?.addEventListener('click', closePanel);

    document.querySelectorAll('[data-consent-open]').forEach(el => el.addEventListener('click', e => { e.preventDefault(); openPanel(); }));
    document.querySelectorAll('[data-consent-choose]').forEach(el => el.addEventListener('click', openPanel));
    document.querySelectorAll('[data-consent-reject]').forEach(el => el.addEventListener('click', () => settle(noneChosen())));
    document.querySelectorAll('[data-consent-accept]').forEach(el => el.addEventListener('click', () => settle(allChosen())));
    document.querySelectorAll('[data-consent-save]').forEach(el => el.addEventListener('click', () => settle(draft)));

    const decided = readRecord() !== null;
    if (decided) {
      document.documentElement.dataset.consent = optional.filter(id => currentChoices()[id]).join(' ') || 'essential';
      showBar(false);
    } else {
      // Let the entry burn play out before asking anything.
      setTimeout(() => showBar(true), 1400);
    }
    if (typeof ResizeObserver !== 'undefined') {
      new ResizeObserver(([entry]) => {
        if (bar.classList.contains('is-visible')) document.documentElement.style.setProperty('--cookie-offset', `${Math.round(entry.contentRect.height + 2)}px`);
      }).observe(bar);
    }
  }
})();
