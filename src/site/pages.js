/* What the pages do: silent looping clips, the sideways rows, the viewer for
   the podcast hosts, the gallery filters and the portfolio's sticky index. */
(() => {
  'use strict';
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const saveData = Boolean(navigator.connection?.saveData);
  const lock = on => dispatchEvent(new CustomEvent('inu:lock', { detail: on }));

  /* Every clip is a WebM with an .mp4 twin for browsers that cannot play it. */
  const webm = document.createElement('video').canPlayType('video/webm; codecs="vp9"');
  const clipSource = url => webm ? url : url.replace(/\.webm$/, '.mp4');

  /* ---- clips: fetched when they come near, playing only while in view ---- */
  const makeClip = host => {
    const art = host.classList.contains('folio-card') ? host.querySelector('.folio-card-art') : host;
    const video = document.createElement('video');
    video.muted = true; video.loop = true; video.playsInline = true; video.preload = 'auto';
    video.setAttribute('aria-hidden', 'true'); video.tabIndex = -1;
    video.addEventListener('playing', () => video.classList.add('is-on'));
    video.src = clipSource(innerWidth <= 700 && host.dataset.clipPhone || host.dataset.clip);
    art.querySelector('img').after(video);
    return video;
  };
  const clips = new Map();
  if (!reduce && !saveData) {
    const watch = new IntersectionObserver(entries => {
      for (const { target, isIntersecting } of entries) {
        if (isIntersecting) {
          if (!clips.has(target)) clips.set(target, makeClip(target));
          clips.get(target).play().catch(() => {});
        } else clips.get(target)?.pause();
      }
    }, { threshold: .35 });
    /* Fetched a screen ahead, so a clip is ready by the time it is reached. */
    const ahead = new IntersectionObserver(entries => {
      for (const { target, isIntersecting } of entries) {
        if (!isIntersecting) continue;
        ahead.unobserve(target);
        if (!clips.has(target)) clips.set(target, makeClip(target));
      }
    }, { rootMargin: '90% 0px' });
    document.querySelectorAll('[data-clip]').forEach(el => { watch.observe(el); ahead.observe(el); });
    document.addEventListener('visibilitychange', () => {
      for (const [host, video] of clips) {
        if (document.hidden) video.pause();
        else { const r = host.getBoundingClientRect(); if (r.bottom > 0 && r.top < innerHeight) video.play().catch(() => {}); }
      }
    });
  }

  /* ---- rows: the browser scrolls them; arrows and mouse-drag are extra ---- */
  document.querySelectorAll('[data-rail]').forEach(rail => {
    const track = rail.querySelector('.rail__track'), [back, next] = rail.querySelectorAll('[data-rail-step]');
    const paint = () => {
      const room = track.scrollWidth - track.clientWidth;
      rail.classList.toggle('is-still', room < 8);
      back.disabled = track.scrollLeft < 8; next.disabled = track.scrollLeft > room - 8;
    };
    rail.addEventListener('click', e => {
      const step = e.target.closest('[data-rail-step]');
      if (step) track.scrollBy({ left: Number(step.dataset.railStep) * track.clientWidth * .75, behavior: reduce ? 'auto' : 'smooth' });
    });
    track.addEventListener('scroll', paint, { passive: true });
    new ResizeObserver(paint).observe(track); paint();

    let from = null, start = 0, moved = false;
    track.addEventListener('pointerdown', e => { if (e.pointerType === 'mouse' && e.button === 0) { from = e.clientX; start = track.scrollLeft; moved = false; } });
    addEventListener('pointermove', e => {
      if (from === null) return;
      if (Math.abs(e.clientX - from) > 6) { moved = true; track.classList.add('is-dragging'); }
      if (moved) track.scrollLeft = start - (e.clientX - from);
    });
    addEventListener('pointerup', () => { if (from === null) return; from = null; setTimeout(() => track.classList.remove('is-dragging'), 0); });
    track.addEventListener('click', e => { if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; } }, true);
    track.addEventListener('dragstart', e => e.preventDefault());
  });

  /* ---- the viewer ---- */
  let viewer, cards = [], at = 0;
  const visibleCards = card => [...(card.closest('.rail__track,.wall__grid,.sites') || document).querySelectorAll('[data-view]')].filter(c => !c.hidden && !c.dataset.video);
  function show(i) {
    at = (i + cards.length) % cards.length;
    const card = cards[at], d = card.dataset, stage = viewer.querySelector('.viewer__stage');
    stage.replaceChildren();
    if (d.episode || d.clip) {
      const v = document.createElement('video');
      Object.assign(v, { src: clipSource(d.episode || d.clip), poster: d.full, loop: true, muted: true, playsInline: true, controls: true });
      v.setAttribute('controlslist', 'nodownload noremoteplayback'); v.disablePictureInPicture = true;
      stage.append(v); v.play().catch(() => {});
    } else {
      const img = new Image(); img.src = d.full; img.alt = `${d.title}, ${d.line}`; stage.append(img);
    }
    viewer.querySelector('strong').textContent = d.title;
    viewer.querySelector('.viewer__bar p').textContent = d.line;
    const link = viewer.querySelector('.viewer__bar .link'), href = card.getAttribute('href'), insta = /instagram\.com/.test(href), outside = /^https?:/.test(href);
    link.href = href; link.target = outside ? '_blank' : ''; link.rel = outside ? 'noopener' : '';
    link.firstChild.textContent = insta ? (d.clip ? 'Watch the full reel on Instagram' : 'See the post on Instagram') : outside ? 'Open the website' : href.startsWith('/services') ? 'About this service' : href === '/ai-podcast' ? 'See AI Podcast' : 'Start a project';
    viewer.querySelectorAll('.viewer__step').forEach(b => { b.hidden = cards.length < 2; });
  }
  function build() {
    viewer = document.createElement('dialog');
    viewer.className = 'viewer'; viewer.setAttribute('aria-label', 'Work viewer'); viewer.setAttribute('data-lenis-prevent', '');
    viewer.innerHTML = '<div class="viewer__stage"></div><div class="viewer__bar"><div><strong></strong><p></p></div><a class="link">Open<i aria-hidden="true">↗</i></a></div><button type="button" class="viewer__step viewer__step--prev" aria-label="Previous">←</button><button type="button" class="viewer__step viewer__step--next" aria-label="Next">→</button><button type="button" class="viewer__close" aria-label="Close">✕</button>';
    viewer.addEventListener('click', e => {
      if (e.target.closest('.viewer__close') || e.target.matches('.viewer__stage')) viewer.close();
      else if (e.target.closest('.viewer__step--prev')) show(at - 1);
      else if (e.target.closest('.viewer__step--next')) show(at + 1);
    });
    viewer.addEventListener('keydown', e => { if (cards.length > 1 && e.key === 'ArrowLeft') show(at - 1); else if (cards.length > 1 && e.key === 'ArrowRight') show(at + 1); });
    viewer.addEventListener('close', () => { viewer.querySelector('.viewer__stage').replaceChildren(); lock(false); cards[at]?.focus({ preventScroll: true }); });
    document.body.append(viewer);
  }
  document.addEventListener('click', e => {
    const card = e.target.closest?.('[data-view]');
    if (!card || card.dataset.video || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    if (!viewer) build();
    cards = visibleCards(card); lock(true); viewer.showModal(); show(cards.indexOf(card));
  });

  /* ---- picture walls: every row ends flush, however the shapes fall ---- */
  const fit = grid => {
    let all = [...grid.children].filter(c => !c.hidden); const width = grid.clientWidth, phone = innerWidth <= 700;
    const gap = phone ? 12 : Math.min(20, Math.max(12, innerWidth * .012)), target = phone ? width * .62 : Math.min(430, Math.max(270, width * .27));
    /* On a phone upright pieces go two by two, so none is left beside a hole. */
    if (phone) {
      const upright = c => parseFloat(c.style.getPropertyValue('--ratio')) < .9, left = [...all], out = [];
      while (left.length) {
        const card = left.shift(); out.push(card);
        if (upright(card)) { const mate = left.findIndex(upright); if (mate >= 0) out.push(left.splice(mate, 1)[0]); }
      }
      all = out;
    }
    all.forEach((c, i) => { c.style.order = phone ? i : ''; });
    const ratio = all.map(c => parseFloat(c.style.getPropertyValue('--ratio')) || 1), n = all.length;
    /* Cheapest way to break the list into rows, where a row costs its distance from the wanted height. */
    const best = [0], cut = [0];
    for (let end = 1; end <= n; end++) {
      best[end] = Infinity;
      for (let start = end - 1, sum = 0; start >= 0 && end - start <= (phone ? 2 : 7); start--) {
        sum += ratio[start];
        const h = (width - gap * (end - start - 1)) / sum, thin = Math.min(...ratio.slice(start, end)) * h < 120 ? 3 : 0, cost = best[start] + Math.log(h / target) ** 2 + thin;
        if (cost < best[end]) { best[end] = cost; cut[end] = start; }
      }
    }
    for (let end = n; end > 0; end = cut[end]) {
      const start = cut[end], sum = ratio.slice(start, end).reduce((a, b) => a + b, 0);
      /* A lone upright picture keeps a sensible size instead of filling the page. */
      const h = Math.min((width - gap * (end - start - 1) - 1) / sum, target * 1.9);
      for (let i = start; i < end; i++) all[i].style.setProperty('--w', (ratio[i] * h).toFixed(2) + 'px');
    }
    grid.style.setProperty('--fit-gap', gap + 'px');
    grid.classList.add('is-fitted');
  };
  document.querySelectorAll('.wall__grid').forEach(grid => { let was = 0; new ResizeObserver(() => { if (grid.clientWidth !== was) { was = grid.clientWidth; fit(grid); } }).observe(grid); });

  /* ---- gallery: filters, and a screenful at a time ---- */
  document.querySelectorAll('[data-wall]').forEach(wall => {
    const grid = wall.querySelector('.wall__grid'), more = wall.querySelector('[data-more]'), STEP = innerWidth <= 700 ? 14 : 24;
    let group = '', room = STEP;
    const draw = () => {
      let n = 0;
      for (const card of grid.children) { const fits = !group || card.dataset.group === group; card.hidden = !fits || n >= room; if (fits) n++; }
      more.hidden = n <= room;
      if (grid.clientWidth) fit(grid);
    };
    wall.addEventListener('click', e => {
      const button = e.target.closest('[data-filter]');
      if (button) {
        group = button.dataset.filter; room = STEP;
        wall.querySelectorAll('[data-filter]').forEach(b => b.setAttribute('aria-pressed', String(b === button)));
        draw();
      } else if (e.target.closest('[data-more]')) {
        const next = [...grid.children].find(c => c.hidden && (!group || c.dataset.group === group));
        room += STEP; draw(); next?.focus({ preventScroll: true });
      }
    });
    draw();
  });

  /* ---- services: wide blocks alternate sides ---- */
  document.querySelectorAll('.offer--wide').forEach((el, i) => el.classList.toggle('is-flipped', i % 2 === 1));

  /* ---- portfolio index follows the scroll ---- */
  const ledger = document.querySelector('.ledger ul');
  if (ledger) {
    const links = [...ledger.querySelectorAll('a')];
    const spy = new IntersectionObserver(entries => {
      for (const e of entries) if (e.isIntersecting || scrollY < innerHeight * .4) for (const a of links) {
        const on = e.isIntersecting ? a.hash === '#' + e.target.id : a === links[0];
        if (on) { a.setAttribute('aria-current', 'true'); ledger.scrollTo({ left: a.offsetLeft - links[0].offsetLeft, behavior: 'smooth' }); } else a.removeAttribute('aria-current');
      }
    }, { rootMargin: '-35% 0px -60% 0px' });
    document.querySelectorAll('.chapter').forEach(c => spy.observe(c));
  }

  /* ---- numbers count up once ---- */
  if (!reduce) {
    const run = new IntersectionObserver(entries => {
      for (const { target, isIntersecting } of entries) {
        if (!isIntersecting) continue;
        run.unobserve(target);
        const end = parseInt(target.textContent, 10), rest = target.textContent.replace(/^\d+/, ''), began = performance.now();
        const tick = now => { const t = Math.min(1, (now - began) / 900); target.textContent = Math.ceil(end * (1 - (1 - t) ** 3)) + rest; if (t < 1) requestAnimationFrame(tick); };
        requestAnimationFrame(tick);
      }
    }, { threshold: .6 });
    document.querySelectorAll('[data-count]').forEach(el => run.observe(el));
  }

  /* ---- /lets-talk?service=… arrives with that service chosen ---- */
  const wanted = new URLSearchParams(location.search).get('service');
  if (wanted) document.querySelectorAll('#field-project option').forEach(o => { if (o.dataset.id === wanted) o.selected = true; });
})();
