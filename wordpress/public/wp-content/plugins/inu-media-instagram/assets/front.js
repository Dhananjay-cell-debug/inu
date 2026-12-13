/* Filters, "Show more" and the player for the Instagram work on the Portfolio page. */
(() => {
  'use strict';
  const root = document.querySelector('.ig-work');
  if (!root) return;
  const grid = root.querySelector('.ig-work__grid');
  const cards = [...grid.children];
  const step = Number(grid.dataset.igFirst) || 12;
  const more = root.querySelector('[data-ig-more]');
  const said = root.querySelector('.ig-work__said');
  let filter = '', shown = step;

  const matching = () => cards.filter(c => !filter || c.dataset.services.split(' ').includes(filter));
  const draw = (from) => {
    const list = matching();
    cards.forEach(c => { c.hidden = true; });
    list.slice(0, shown).forEach((c, n) => {
      c.hidden = false;
      c.classList.remove('is-in');
      if (n >= from) { void c.offsetWidth; c.style.setProperty('--i', n - from); c.classList.add('is-in'); }
    });
    more.parentElement.hidden = list.length <= shown;
    said.textContent = Math.min(shown, list.length) + ' of ' + list.length + ' posts shown';
    dispatchEvent(new Event('resize')); // the page measures its own sections
  };

  root.addEventListener('click', e => {
    const f = e.target.closest('[data-ig-filter]');
    if (f) {
      filter = f.dataset.igFilter; shown = step;
      root.querySelectorAll('[data-ig-filter]').forEach(b => b.setAttribute('aria-pressed', String(b === f)));
      f.scrollIntoView({ block: 'nearest', inline: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
      draw(0);
      return;
    }
    if (e.target.closest('[data-ig-more]')) {
      const from = shown;
      shown += step;
      draw(from);
      matching()[from]?.querySelector('a').focus({ preventScroll: true });
      return;
    }
    const a = e.target.closest('[data-ig]');
    if (a && !(e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) && window.HTMLDialogElement) {
      e.preventDefault();
      open(a);
    }
  });

  let view, stage, post, at = 0, from = null, music = null;
  const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };

  function build() {
    view = el('dialog', 'ig-view');
    view.setAttribute('data-lenis-prevent', '');
    view.setAttribute('aria-labelledby', 'ig-view-title');
    view.innerHTML = '<button type="button" class="ig-view__close" aria-label="Close"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linecap="round"/></svg></button><div class="ig-view__stage"></div><div class="ig-view__text"><h4 id="ig-view-title"></h4><p class="ig-view__services"></p><p class="ig-view__caption" tabindex="0"></p><p class="ig-view__foot"><span></span><a target="_blank" rel="noopener">Open on Instagram ↗</a></p></div>';
    stage = view.querySelector('.ig-view__stage');
    view.addEventListener('click', e => {
      if (e.target === view || e.target.closest('.ig-view__close')) view.close();
      const go = e.target.closest('[data-go]');
      if (go) show(at + Number(go.dataset.go));
    });
    view.addEventListener('keydown', e => {
      if (e.target.tagName === 'VIDEO') return;
      if (e.key === 'ArrowRight') show(at + 1);
      if (e.key === 'ArrowLeft') show(at - 1);
    });
    let x = null;
    stage.addEventListener('pointerdown', e => { x = e.pointerType === 'touch' ? e.clientX : null; });
    stage.addEventListener('pointerup', e => { if (x !== null && Math.abs(e.clientX - x) > 45) show(at + (e.clientX < x ? 1 : -1)); x = null; });
    view.addEventListener('close', () => {
      stage.textContent = '';
      document.documentElement.classList.remove('ig-open');
      if (music) { music.play()?.catch(() => {}); music = null; }
      from?.focus({ preventScroll: true });
    });
    document.body.append(view);
  }

  function show(n) {
    const all = post.m;
    if (n < 0 || n >= all.length) return;
    const moved = document.activeElement?.dataset?.go;
    at = n;
    const s = all[n];
    stage.textContent = '';
    if (s.x) {
      // Licensed music: only Instagram's own player may show it.
      const f = el('iframe');
      f.src = post.u.replace(/\/?$/, '/') + 'embed/';
      f.title = post.t + ' on Instagram';
      f.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
      f.referrerPolicy = 'strict-origin-when-cross-origin';
      stage.append(f);
    } else if (s.v) {
      const v = el('video');
      Object.assign(v, { src: s.v, poster: s.i || '', controls: true, playsInline: true, loop: true });
      stage.append(v);
      v.play().catch(() => {});
    } else {
      const i = el('img');
      Object.assign(i, { src: s.i, alt: post.t + (all.length > 1 ? ', ' + (n + 1) + ' of ' + all.length : '') });
      stage.append(i);
    }
    if (all.length > 1) {
      [[-1, '←', 'Previous'], [1, '→', 'Next']].forEach(([d, arrow, label]) => {
        if (n + d < 0 || n + d >= all.length) return;
        const b = el('button', 'ig-view__nav', arrow);
        b.type = 'button'; b.dataset.go = d; b.setAttribute('aria-label', label);
        stage.append(b);
      });
      stage.append(el('span', 'ig-view__at', (n + 1) + ' / ' + all.length));
      if (moved) (stage.querySelector('[data-go="' + moved + '"]') || stage.querySelector('[data-go]')).focus();
    }
  }

  function open(a) {
    if (!view) build();
    post = JSON.parse(a.dataset.ig);
    from = a;
    view.querySelector('h4').textContent = post.t;
    view.querySelector('.ig-view__services').textContent = post.s.join(' · ');
    const c = view.querySelector('.ig-view__caption');
    c.textContent = post.c; c.scrollTop = 0;
    view.querySelector('.ig-view__foot span').textContent = post.d;
    view.querySelector('.ig-view__foot a').href = post.u;
    const s = document.getElementById('soundtrack');
    if (s && !s.paused) { s.pause(); music = s; }
    document.documentElement.classList.add('ig-open');
    view.showModal();
    show(0);
  }
})();
