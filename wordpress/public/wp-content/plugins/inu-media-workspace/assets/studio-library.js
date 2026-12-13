/**
 * Site Editor - the Assets library, in INU Media's own vocabulary.
 *
 * Templates are whole sections; elements are single pieces (a heading, a
 * button, a shape). Both are written here as small trees in the site's own
 * language - the night ground, the orange accent, INU Display headings with a
 * brush-script accent word, eyebrows with their short orange rule, the thin
 * pill buttons with a ↗ - and each node carries its own Desktop / Tablet /
 * Phone styles.
 *
 * The owner's rules for INU apply here too: no fat rounded boxes, no chunky
 * padding for its own sake, hairlines instead of cards. And no invented
 * content - every line, number and quote below comes from the INU site itself
 * (the content.json files in inu-cinematic/src) and every picture is one the
 * build already ships.
 *
 * Inserting one gives every node a fresh id and moves its styles into the
 * design document, so what arrives on the page is edited exactly like
 * anything else: select it, and the right-hand panel owns it.
 *
 * Node shape:  { tag, s: styles, text?, src?, alt?, href?, name?, kids? }
 * Styles:      { 'font-size': '64px' }                  - Desktop only
 *              { d: {...}, t: {...}, p: {...} }         - per breakpoint
 */
(function () {
  'use strict';

  // The build's own :root values (src/home/cinematic.css).
  var C = {
    night: '#070706', raised: '#0E0D0B', deep: '#15130F', line: '#282521',
    ink: '#F3F1EB', muted: '#B9B9B1', orange: '#FF790A', ember: '#B05B1E', black: '#0B0A09', white: '#FFFFFF',
  };

  /* ------------------------------------------------------------ helpers */

  function n(tag, s, kids, extra) {
    var node = { tag: tag, s: s || {} };
    if (typeof kids === 'string') node.text = kids;
    else if (kids && kids.length) node.kids = kids;
    if (extra) Object.keys(extra).forEach(function (k) { node[k] = extra[k]; });
    return node;
  }

  function R(d, t, p) {
    var out = { d: d || {} };
    if (t) out.t = t;
    if (p) out.p = p;
    return out;
  }

  function merge() {
    var out = {};
    Array.prototype.forEach.call(arguments, function (o) {
      if (!o) return;
      Object.keys(o).forEach(function (k) { out[k] = o[k]; });
    });
    return out;
  }

  /** Merge breakpoint styles: base {d,t,p} plus overrides for each. */
  function mix(base, extra) {
    var b = base.d ? base : { d: base };
    var e = extra ? (extra.d || extra.t || extra.p ? extra : { d: extra }) : {};
    return R(merge(b.d, e.d), (b.t || e.t) ? merge(b.t, e.t) : null, (b.p || e.p) ? merge(b.p, e.p) : null);
  }

  /* ------------------------------------------------------------ type */

  var T = {
    label: { 'font-family': 'sans', 'font-size': '11px', 'letter-spacing': '3.5px', 'line-height': '1.5', 'text-transform': 'uppercase', color: C.ink, 'font-weight': '400' },
    display: R(
      { 'font-family': 'display', 'font-size': '112px', 'line-height': '0.96', 'font-weight': '600', color: C.ink, 'text-transform': 'uppercase', 'letter-spacing': '1px' },
      { 'font-size': '76px' },
      { 'font-size': '50px' }
    ),
    h2: R(
      { 'font-family': 'display', 'font-size': '66px', 'line-height': '1.02', 'font-weight': '600', color: C.ink, 'text-transform': 'uppercase', 'letter-spacing': '1px' },
      { 'font-size': '52px' },
      { 'font-size': '40px' }
    ),
    h3: R(
      { 'font-family': 'display', 'font-size': '30px', 'line-height': '1.08', 'font-weight': '600', color: C.ink, 'text-transform': 'uppercase', 'letter-spacing': '0.5px' },
      null,
      { 'font-size': '26px' }
    ),
    // The brush-script word every INU heading carries: orange, slightly
    // larger, never uppercase.
    accent: { 'font-family': 'mark', 'font-weight': '400', color: C.orange, 'text-transform': 'none', 'letter-spacing': '-0.5px', 'font-size': '1.12em', display: 'inline-block' },
    body: R(
      { 'font-family': 'sans', 'font-size': '16px', 'line-height': '1.7', 'font-weight': '400', color: C.muted },
      null,
      { 'font-size': '15px' }
    ),
    small: { 'font-family': 'sans', 'font-size': '13px', 'line-height': '1.6', 'font-weight': '400', color: C.muted },
    number: R(
      { 'font-family': 'display', 'font-size': '76px', 'line-height': '1', color: C.ink, 'font-weight': '600' },
      { 'font-size': '60px' },
      { 'font-size': '48px' }
    ),
  };

  /** Eyebrow: the short orange rule, then the label - as every INU section opens. */
  function eyebrow(text, extra) {
    return n('div', mix({ display: 'flex', 'align-items': 'center', gap: '13px', 'margin-bottom': '19px' }, extra), [
      n('span', { width: '21px', height: '1px', 'background-color': C.orange, display: 'block', flex: '0 0 auto' }),
      n('p', T.label, text),
    ], { name: 'Eyebrow' });
  }

  /**
   * A heading in INU's two voices: display lines, then the brush word.
   * `lines` are the display lines; `accent` is the orange script word.
   */
  function heading(tag, style, lines, accent, extra) {
    var kids = lines.map(function (l) { return n('span', { display: 'block' }, l); });
    if (accent) kids.push(n('span', T.accent, accent));
    return n(tag, mix(style, extra), kids);
  }
  function h2(lines, accent, extra) { return heading('h2', T.h2, lines, accent, extra); }
  function h3(text, extra) { return n('h3', mix(T.h3, extra), text); }
  function body(text, extra) { return n('p', mix(T.body, extra), text); }

  /** The pill: thin ember border, uppercase label, orange ↗. */
  function pill(text, href, filled) {
    var look = filled
      ? { 'background-color': C.orange, color: C.black, 'border-color': C.orange }
      : { 'background-color': 'rgba(5,5,4,0.2)', color: C.ink, 'border-color': C.ember };
    return n('a', merge({
      display: 'inline-flex', 'align-items': 'center', 'justify-content': 'space-between', gap: '30px',
      'min-height': '43px', 'padding-top': '11px', 'padding-bottom': '11px', 'padding-left': '22px', 'padding-right': '22px',
      'border-width': '1px', 'border-style': 'solid', 'border-radius': '30px',
      'font-family': 'sans', 'font-size': '11px', 'letter-spacing': '1.3px', 'text-transform': 'uppercase', 'line-height': '1',
    }, look), [
      n('span', {}, text),
      n('span', { 'font-size': '21px', 'line-height': '0.8', color: filled ? C.black : C.orange }, '↗'),
    ], { href: href || '/lets-talk', name: 'Button · ' + text });
  }

  function textLink(text, href) {
    return n('a', { 'font-family': 'sans', 'font-size': '11px', 'letter-spacing': '3px', 'text-transform': 'uppercase', color: C.ink, 'border-width': '0px', 'border-bottom-width': '1px', 'border-style': 'solid', 'border-color': C.orange, 'padding-bottom': '6px', display: 'inline-block' },
      text + '  ↗', { href: href || '/portfolio' });
  }

  function img(src, alt, s) {
    return n('img', mix({ width: '100%', display: 'block', 'object-fit': 'cover' }, s), null, { src: src, alt: alt || '' });
  }

  function rule(color) {
    return n('div', { width: '100%', height: '1px', 'background-color': color || C.line });
  }

  /* ------------------------------------------------------------ layout */

  var PAD = R(
    { 'padding-top': '120px', 'padding-bottom': '120px', 'padding-left': '96px', 'padding-right': '96px' },
    { 'padding-top': '96px', 'padding-bottom': '96px', 'padding-left': '44px', 'padding-right': '44px' },
    { 'padding-top': '72px', 'padding-bottom': '72px', 'padding-left': '22px', 'padding-right': '22px' }
  );

  function section(name, bg, kids, extra) {
    return n('section', mix(mix(PAD, { 'background-color': bg || C.night, position: 'relative', color: C.ink }), extra), [
      n('div', { 'max-width': '1320px', 'margin-left': 'auto', 'margin-right': 'auto', width: '100%' }, kids),
    ], { name: name });
  }

  function grid(cols, kids, gap, extra) {
    var c = cols.length ? cols : [cols, Math.min(cols, 2), 1];
    function tpl(x) { return typeof x === 'string' ? x : 'repeat(' + x + ', minmax(0, 1fr))'; }
    return n('div', mix(R(
      { display: 'grid', 'grid-template-columns': tpl(c[0]), gap: gap || '48px' },
      { 'grid-template-columns': tpl(c[1]) },
      { 'grid-template-columns': tpl(c[2]), gap: '32px' }
    ), extra), kids);
  }

  function stack(kids, gap, extra) {
    return n('div', mix({ display: 'flex', 'flex-direction': 'column', gap: gap || '20px' }, extra), kids);
  }

  function row(kids, gap, extra) {
    return n('div', mix(R({ display: 'flex', 'flex-direction': 'row', gap: gap || '16px', 'align-items': 'center', 'flex-wrap': 'wrap' }), extra), kids);
  }

  /** A full-bleed shade over a picture, dark where the words sit. */
  function shade(dir) {
    return n('div', { position: 'absolute', top: '0', left: '0', width: '100%', height: '100%',
      'background-image': dir === 'left'
        ? 'linear-gradient(90deg, rgba(7,7,6,0.92) 0%, rgba(7,7,6,0.55) 45%, rgba(7,7,6,0.05) 100%)'
        : 'linear-gradient(180deg, rgba(7,7,6,0.1) 25%, rgba(7,7,6,0.88) 100%)' });
  }

  /* ------------------------------------------------------------ pictures */

  // Pictures the INU build ships, at the widths the site itself uses.
  var P = {
    filmScene: '/home-assets/film-scene-1600.1d0c951329.webp',
    sunset: '/home-assets/sunset-room-1600.e46877e77c.webp',
    set: '/about-assets/photo-1500.a129f8904d.webp',
    founder: '/about-assets/filmframe-1500.1bfa12b9a4.webp',
    workstation: '/portfolio-assets/workstation-1500.e2791f00d5.webp',
    endHome: '/contact-assets/end-home-1100.60f8464ea1.webp',
    endContact: '/contact-assets/end-contact-1100.dfaa4136a3.webp',
    endServices: '/contact-assets/end-services-1100.58313ba698.webp',
    endPortfolio: '/contact-assets/end-portfolio-1100.63827a20f8.webp',
    endAbout: '/contact-assets/end-about-1100.9cd14844d5.webp',
    rooftop: '/contact-assets/creative-rooftop-1100.a9a6f95f2f.webp',
    headphones: '/services-assets/creative-headphones-1100.2a1d5f956b.webp',
    portrait: '/services-assets/creative-portrait-1100.8e5482af6c.webp',
    rabbit: '/services-assets/creative-rabbit-1100.3b4fe7cffb.webp',
    tvs: '/services-assets/creative-televisions-1100.fe413def33.webp',
    martin: '/portfolio-assets/project-martin-1200.63b96ac12b.webp',
    lodha: '/portfolio-assets/project-lodha-1200.0adb40b4b5.webp',
    vrindavan: '/portfolio-assets/project-vrindavan-1200.3327fef107.webp',
    aerobott: '/portfolio-assets/project-aerobott-1200.597d35c191.webp',
    khoonta: '/portfolio-assets/project-khoonta-1200.527c19ebad.webp',
    zouq: '/portfolio-assets/project-zouq-1200.31fbeedcf7.webp',
    onyx: '/portfolio-assets/project-onyx-1200.588b0344cb.webp',
    logos: {
      lodha: '/home-assets/logo-lodha.webp', aerobott: '/home-assets/logo-aerobott.webp', hdfc: '/home-assets/logo-hdfc.webp',
      bombay: '/home-assets/logo-bombay.webp', dlf: '/home-assets/logo-dlf.webp', martin: '/home-assets/logo-martin.webp',
    },
  };

  /* =====================================================================
   * Templates
   * ================================================================== */

  var templates = [];
  function tpl(id, cat, name, build) { templates.push({ id: id, cat: cat, name: name, build: build }); }

  /* ---- Hero ---- */

  tpl('hero-scene', 'Hero', 'Cinematic scene', function () {
    return n('section', R(
      { position: 'relative', 'min-height': '820px', display: 'flex', 'align-items': 'flex-end', overflow: 'hidden', 'background-color': C.night },
      { 'min-height': '680px' }, { 'min-height': '600px' }
    ), [
      img(P.sunset, 'A dark room over a city at sunset', { position: 'absolute', top: '0', left: '0', height: '100%' }),
      shade(),
      n('div', R(
        { position: 'relative', 'z-index': '1', width: '100%', 'max-width': '1320px', 'margin-left': 'auto', 'margin-right': 'auto', 'padding-left': '96px', 'padding-right': '96px', 'padding-bottom': '96px' },
        { 'padding-left': '44px', 'padding-right': '44px', 'padding-bottom': '72px' },
        { 'padding-left': '22px', 'padding-right': '22px', 'padding-bottom': '56px' }
      ), [
        eyebrow('Ideas · People · Stories · Beyond'),
        heading('h1', T.display, ['Ideas into'], 'Impact', { 'max-width': '980px' }),
        body('Full-service creative media for bolder brands. Strategy, content, design, digital, PR and technology.', { 'max-width': '520px', 'margin-top': '28px' }),
        row([pill('Let’s talk', '/lets-talk'), textLink('Explore our work', '/portfolio')], '28px', { 'margin-top': '40px' }),
      ]),
    ], { name: 'Hero · Cinematic scene' });
  });

  tpl('hero-split', 'Hero', 'Split with picture', function () {
    return section('Hero · Split', C.night, [
      grid(['minmax(0, 1fr) minmax(0, 1fr)', 1, 1], [
        stack([
          eyebrow('Our belief'),
          heading('h1', T.display, ['We believe', 'in'], 'design'),
          body('Ideas that go beyond ordinary. Restless minds redefining the beauty of digital experiences. Courage to create so brands live.', { 'max-width': '460px' }),
          row([pill('Explore all services', '/services'), textLink('About us', '/about')], '24px', { 'margin-top': '16px' }),
        ], '24px', { 'justify-content': 'center' }),
        img(P.set, 'A quiet night on an INU Media set', R({ height: '660px' }, { height: '500px' }, { height: '360px' })),
      ], '72px', { 'align-items': 'center' }),
    ], R({ 'padding-top': '170px' }, { 'padding-top': '140px' }, { 'padding-top': '110px' }));
  });

  tpl('hero-type', 'Hero', 'Type only', function () {
    return section('Hero · Type only', C.night, [
      n('div', { display: 'flex', 'justify-content': 'center' }, [eyebrow('INU Media')]),
      heading('h1', T.display, ['Beauty', 'is'], 'Inside', R({ 'text-align': 'center', 'font-size': '150px' }, { 'font-size': '96px' }, { 'font-size': '58px' })),
      body('Brands, people, stories, beyond. A creative studio for a more human tomorrow.', { 'text-align': 'center', 'max-width': '520px', 'margin-left': 'auto', 'margin-right': 'auto', 'margin-top': '32px' }),
      n('div', { display: 'flex', 'justify-content': 'center', 'margin-top': '40px' }, [pill('Let’s talk', '/lets-talk')]),
    ], R({ 'padding-top': '200px', 'padding-bottom': '160px' }, { 'padding-top': '160px' }, { 'padding-top': '120px', 'padding-bottom': '96px' }));
  });

  tpl('hero-film', 'Hero', 'Film strip banner', function () {
    return n('section', { position: 'relative', overflow: 'hidden', 'background-color': C.night }, [
      img(P.filmScene, 'A film strip curling through orange light', R({ height: '720px', opacity: '0.85' }, { height: '560px' }, { height: '420px' })),
      shade('left'),
      n('div', R(
        { position: 'absolute', top: '0', left: '0', height: '100%', width: '100%', display: 'flex', 'flex-direction': 'column', 'justify-content': 'center', 'padding-left': '96px', 'padding-right': '96px' },
        { 'padding-left': '44px', 'padding-right': '44px' }, { 'padding-left': '22px', 'padding-right': '22px' }
      ), [
        eyebrow('Film, music & VFX'),
        heading('h1', T.display, ['Stories', 'that'], 'move', { 'max-width': '760px' }),
        body('Movie and song promotions, production and post - including VFX and CGI finished in house.', { 'max-width': '440px', 'margin-top': '22px' }),
      ]),
    ], { name: 'Hero · Film strip' });
  });

  tpl('hero-numbers', 'Hero', 'With numbers', function () {
    function stat(num, label) { return stack([n('p', T.number, num), n('p', mix(T.label, { color: C.muted }), label)], '12px'); }
    return section('Hero · With numbers', C.night, [
      eyebrow('Same humans, bigger stories'),
      heading('h1', T.display, ['Full-service'], 'creative media', { 'max-width': '1100px', 'margin-bottom': '48px' }),
      rule(),
      grid([4, 2, 2], [stat('15+', 'Years of combined experience'), stat('50+', 'Brands & clients'), stat('1000+', 'Pieces of content created'), stat('360°', 'Full service approach')], '32px', { 'margin-top': '56px' }),
    ], R({ 'padding-top': '180px' }, null, { 'padding-top': '120px' }));
  });

  /* ---- Page header ---- */

  tpl('page-header', 'Page header', 'Title and line', function () {
    return section('Page header', C.night, [
      eyebrow('0 / New page'),
      grid(['minmax(0, 1.4fr) minmax(0, 1fr)', 1, 1], [
        n('h1', T.display, 'A page title'),
        body('A sentence or two that tells a visitor what this page is for, and why it is worth their time.', { 'align-self': 'end', 'max-width': '380px' }),
      ], '48px', { 'align-items': 'end', 'margin-bottom': '56px' }),
      rule(),
    ], R({ 'padding-top': '190px', 'padding-bottom': '72px' }, { 'padding-top': '160px' }, { 'padding-top': '130px', 'padding-bottom': '48px' }));
  });

  tpl('page-header-image', 'Page header', 'Title and picture', function () {
    return section('Page header · Picture', C.night, [
      eyebrow('0 / New page'),
      n('h1', mix(T.display, { 'margin-bottom': '56px' }), 'A page title'),
      img(P.workstation, 'An edit suite with a wall of monitors', R({ height: '560px' }, { height: '420px' }, { height: '260px' })),
    ], R({ 'padding-top': '190px', 'padding-bottom': '80px' }, { 'padding-top': '160px' }, { 'padding-top': '130px', 'padding-bottom': '56px' }));
  });

  /* ---- Intro & text ---- */

  tpl('statement', 'Intro & text', 'Statement', function () {
    return section('Statement', C.night, [
      n('div', { display: 'flex', 'justify-content': 'center' }, [eyebrow('The INU philosophy')]),
      heading('p', T.h2, ['Good work should make you'], 'feel something.', R({ 'text-align': 'center', 'max-width': '1060px', 'margin-left': 'auto', 'margin-right': 'auto' })),
    ]);
  });

  tpl('intro-two', 'Intro & text', 'Heading and text', function () {
    return section('Intro · Two columns', C.night, [
      grid([2, 1, 1], [
        stack([eyebrow('About INU Media'), h2(['Not an agency.', 'Not a production house.'], 'Somewhere in between.')], '0px'),
        stack([
          body('INU Media is a creative studio in Andheri West, Mumbai. Writers, directors, designers, editors and media buyers, all on one floor, arguing about the same idea until it is either good or gone.'),
          body('Most of what a brand needs is scattered across five vendors who never meet. We kept all of it in one room, so an idea does not lose its voice every time it changes hands.'),
          textLink('More about us', '/about'),
        ], '20px'),
      ], '96px', { 'align-items': 'start' }),
    ]);
  });

  tpl('creed', 'Intro & text', 'Three beliefs', function () {
    function c(title, line) { return stack([rule(C.orange), h3(title, { 'font-size': '24px', 'margin-top': '10px' }), body(line, { 'font-size': '15px' })], '14px'); }
    return section('Beliefs · Three', C.raised, [
      eyebrow('What we hold to'),
      h2(['Good work should', 'make you'], 'feel something.', { 'margin-bottom': '64px' }),
      grid([3, 1, 1], [
        c('We don’t pitch what we can’t make.', 'Everything in the deck is something this room can actually shoot, build or run on Monday morning.'),
        c('Brief us on the problem, not the deliverable.', 'Tell us what has to change. Deciding whether that is a film, a site or six months of posts is our job.'),
        c('The work should outlive the campaign.', 'If it stops working the day the media plan ends, we have not finished it.'),
      ], '48px'),
    ]);
  });

  /* ---- Services ---- */

  function numbered(num, title, text) {
    return stack([n('p', mix(T.label, { color: C.orange }), num), h3(title), body(text, { 'font-size': '15px' })], '14px', { 'padding-top': '26px', 'border-width': '0px', 'border-top-width': '1px', 'border-style': 'solid', 'border-color': C.line });
  }

  tpl('services-three', 'Services', 'Three numbered', function () {
    return section('Services · Three', C.night, [
      eyebrow('What we do'),
      h2(['Full-service'], 'creative media', { 'margin-bottom': '72px' }),
      grid([3, 1, 1], [
        numbered('01', 'Strategy & consulting', 'Ideas with direction. Brand strategy and positioning, audience insights, campaign and content planning.'),
        numbered('02', 'Content & production', 'Stories that move. Branded films, photography, editing, VFX and CGI, short-form and social content.'),
        numbered('03', 'Design & branding', 'Visuals that speak. Brand identity, graphic and motion design, campaign creative.'),
      ], '56px'),
    ]);
  });

  tpl('services-rows', 'Services', 'List rows', function () {
    function r(num, t, d) {
      return n('a', R({ display: 'grid', 'grid-template-columns': '80px minmax(0, 1fr) minmax(0, 1fr) 40px', gap: '32px', 'align-items': 'center', 'padding-top': '30px', 'padding-bottom': '30px' },
        { 'grid-template-columns': '60px minmax(0, 1fr) 30px' }, { 'grid-template-columns': '40px minmax(0, 1fr)', gap: '16px' }), [
        n('span', mix(T.label, { color: C.orange }), num),
        h3(t),
        body(d, R({}, { display: 'none' }, { display: 'none' })),
        n('span', R({ 'font-size': '26px', color: C.orange }, null, { display: 'none' }), '↗'),
      ], { href: '/services' });
    }
    return section('Services · List', C.night, [
      eyebrow('What we offer'),
      stack([
        rule(),
        r('01', 'Digital marketing', 'Strategy-driven marketing to grow your brand online.'), rule(),
        r('02', 'Design & creative', 'Designs that don’t just look good, but make an impact.'), rule(),
        r('03', 'Video production & VFX', 'From ideas to scroll-stopping visuals.'), rule(),
        r('04', 'PR & branding', 'Building credibility and long-term value.'), rule(),
        r('05', 'Web & tech solutions', 'Digital experiences that convert.'), rule(),
      ], '0px'),
    ]);
  });

  tpl('services-cards', 'Services', 'Picture cards', function () {
    function card(src, t, d) {
      return stack([img(src, t, R({ height: '300px' }, { height: '260px' }, { height: '220px' })), h3(t, { 'margin-top': '6px' }), body(d, { 'font-size': '15px' })], '12px');
    }
    return section('Services · Cards', C.night, [
      eyebrow('Our expertise'),
      h2(['A full suite', 'of'], 'services', { 'margin-bottom': '64px' }),
      grid([3, 2, 1], [
        card(P.headphones, 'Performance marketing', 'Data-backed campaigns for real business results.'),
        card(P.portrait, 'Social media management', 'Complete handling of your brand’s social presence.'),
        card(P.tvs, 'Video production & VFX', 'From ideas to scroll-stopping visuals.'),
      ], '28px'),
    ]);
  });

  tpl('services-offerings', 'Services', 'Service with offerings', function () {
    function li(t) { return n('li', mix(T.body, { display: 'block',  'padding-top': '12px', 'padding-bottom': '12px', 'border-width': '0px', 'border-bottom-width': '1px', 'border-style': 'solid', 'border-color': C.line, color: C.ink }), t); }
    return section('Service · Offerings', C.night, [
      grid([2, 1, 1], [
        img(P.rabbit, 'An INU Media creative - good stories travel far', R({ height: '560px' }, { height: '420px' }, { height: '280px' })),
        stack([
          eyebrow('Web & tech solutions'),
          h2(['Digital experiences'], 'that convert.'),
          body('From a single landing page to a complex multi-page build - designed to look sharp and built to convert.'),
          n('ul', { display: 'flex', 'flex-direction': 'column', 'padding-left': '0', 'margin-bottom': '0', 'margin-top': '8px' }, [li('Website design & development'), li('Landing pages'), li('UI/UX design'), li('Web maintenance')]),
        ], '20px', { 'justify-content': 'center' }),
      ], '80px', { 'align-items': 'center' }),
    ]);
  });

  /* ---- Work ---- */

  function work(src, title, category, h) {
    return n('a', { display: 'flex', 'flex-direction': 'column', gap: '14px' }, [
      img(src, title, R({ height: h || '360px' }, { height: '300px' }, { height: '240px' })),
      row([n('p', mix(T.h3, { 'font-size': '24px' }), title), n('p', mix(T.label, { color: C.muted, 'font-size': '10px' }), category)], '12px', { 'justify-content': 'space-between' }),
    ], { href: '/portfolio', name: 'Work · ' + title });
  }

  tpl('work-grid', 'Work', 'Project grid', function () {
    return section('Work · Grid', C.night, [
      grid([2, 1, 1], [
        stack([eyebrow('Featured work'), h2(['Real brands'], 'Real results')], '0px'),
        stack([body('A glimpse of the stories we’ve helped bring to life across industries, platforms and audiences.'), n('div', {}, [pill('Explore our work', '/portfolio')])], '20px', { 'align-self': 'end' }),
      ], '64px', { 'margin-bottom': '64px', 'align-items': 'end' }),
      grid([3, 2, 1], [
        work(P.martin, 'Martin', 'Movie marketing'),
        work(P.vrindavan, 'Vrindavan Anthem', 'Music campaign'),
        work(P.lodha, 'Lodha', 'Brand campaign'),
      ], '28px'),
    ]);
  });

  tpl('work-feature', 'Work', 'One big project', function () {
    return section('Work · Feature', C.night, [
      grid(['minmax(0, 1.5fr) minmax(0, 1fr)', 1, 1], [
        img(P.khoonta, 'Khoonta', R({ height: '620px' }, { height: '460px' }, { height: '300px' })),
        stack([
          eyebrow('Film · PR'),
          h2(['Khoonta'], 'the movie'),
          body('Movie PR and digital promotion - the campaign that carried a film to its audience across press, creators and social.'),
          n('p', mix(T.label, { color: C.muted }), 'Promotions · Media outreach · Creators'),
          n('div', { 'margin-top': '12px' }, [pill('See the work', '/portfolio')]),
        ], '20px', { 'justify-content': 'center' }),
      ], '72px', { 'align-items': 'center' }),
    ]);
  });

  tpl('work-rail', 'Work', 'Row of four', function () {
    return section('Work · Row of four', C.raised, [
      eyebrow('Different brands, same obsession'),
      grid([4, 2, 1], [
        work(P.aerobott, 'Aerobott', 'Tech branding', '300px'),
        work(P.zouq, 'Zouq', 'Brand identity', '300px'),
        work(P.onyx, 'Onyx Solar', 'CGI', '300px'),
        work(P.martin, 'Martin', 'Trailer campaign', '300px'),
      ], '22px'),
    ]);
  });

  tpl('work-chapter', 'Work', 'Chapter heading', function () {
    return section('Work · Chapter', C.night, [
      grid(['80px minmax(0, 1fr) minmax(0, 1fr)', '60px minmax(0, 1fr)', 1], [
        n('p', mix(T.number, { color: C.orange, 'font-size': '40px' }), '03'),
        h2(['Film, music'], '& VFX'),
        stack([body('Movie and song promotions, production and post - including VFX and CGI finished in house.'), n('p', mix(T.label, { color: C.muted }), 'Promotions · Production · VFX · CGI')], '16px', { 'align-self': 'end' }),
      ], '40px', { 'align-items': 'start', 'padding-bottom': '40px', 'border-width': '0px', 'border-bottom-width': '1px', 'border-style': 'solid', 'border-color': C.line }),
    ]);
  });

  /* ---- Image & text ---- */

  function imageText(name, flip) {
    var pic = img(flip ? P.tvs : P.headphones, 'An INU Media creative', R({ height: '560px' }, { height: '440px' }, { height: '300px' }));
    var copy = stack([
      eyebrow('Our approach'),
      h2(['More than services,', 'a'], 'partnership.'),
      body('We don’t just deliver services, we become an extension of your team - working together to turn ideas into measurable impact.'),
      textLink('How we work', '/services'),
    ], '20px', { 'justify-content': 'center' });
    return section(name, C.night, [grid([2, 2, 1], flip ? [copy, pic] : [pic, copy], '80px', { 'align-items': 'center' })]);
  }
  tpl('image-left', 'Image & text', 'Picture left', function () { return imageText('Picture left', false); });
  tpl('image-right', 'Image & text', 'Picture right', function () { return imageText('Picture right', true); });

  tpl('image-overlap', 'Image & text', 'Picture with note', function () {
    return section('Picture with note', C.night, [
      n('div', { position: 'relative' }, [
        img(P.endContact, 'Turning ideas into movement', R({ width: '78%', height: '600px' }, { width: '100%', height: '460px' }, { height: '300px' })),
        n('div', R(
          { position: 'absolute', right: '0', bottom: '-56px', width: '440px', 'background-color': C.night, 'padding-top': '44px', 'padding-bottom': '44px', 'padding-left': '40px', 'padding-right': '40px', display: 'flex', 'flex-direction': 'column', gap: '16px', 'border-width': '1px', 'border-style': 'solid', 'border-color': C.line },
          { position: 'relative', right: 'auto', bottom: 'auto', width: '100%', 'margin-top': '-60px' },
          { 'padding-left': '24px', 'padding-right': '24px', 'padding-top': '32px', 'padding-bottom': '32px', 'margin-top': '0' }
        ), [
          eyebrow('Real emotion', { 'margin-bottom': '2px' }),
          h3('The only brief that has never changed.'),
          body('If it does not land somewhere in the chest, it goes back.', { 'font-size': '15px' }),
        ]),
      ]),
    ], R({ 'padding-bottom': '190px' }, { 'padding-bottom': '100px' }, { 'padding-bottom': '72px' }));
  });

  /* ---- Gallery ---- */

  tpl('gallery-three', 'Gallery', 'Three creatives', function () {
    function g(src, cap) { return stack([img(src, cap, { 'aspect-ratio': '16 / 10' }), n('p', mix(T.label, { color: C.muted }), cap)], '12px'); }
    return section('Gallery · Three', C.night, [
      eyebrow('Different perspectives'),
      h2(['Good people.'], 'Wild ideas.', { 'margin-bottom': '56px' }),
      grid([3, 3, 1], [g(P.portrait, 'Good content'), g(P.rabbit, 'Good stories travel far'), g(P.headphones, 'A brighter feed')], '20px'),
    ]);
  });

  tpl('gallery-mosaic', 'Gallery', 'Mosaic', function () {
    return section('Gallery · Mosaic', C.night, [
      grid(['minmax(0, 1.4fr) minmax(0, 1fr)', 'minmax(0, 1.4fr) minmax(0, 1fr)', 1], [
        img(P.endServices, 'Same scroll, different stories', R({ height: '640px' }, { height: '480px' }, { height: '300px' })),
        stack([
          img(P.endPortfolio, 'Not just content, culture', R({ height: '310px' }, { height: '230px' }, { height: '220px' })),
          img(P.endAbout, 'Good people, crazier ideas', R({ height: '310px' }, { height: '230px' }, { height: '220px' })),
        ], '20px'),
      ], '20px'),
    ]);
  });

  tpl('gallery-full', 'Gallery', 'Full width with caption', function () {
    return n('section', { position: 'relative', 'background-color': C.night }, [
      img(P.rooftop, 'Better stories, brighter people', R({ height: '760px' }, { height: '560px' }, { height: '420px' })),
      shade(),
      n('div', R({ position: 'absolute', left: '96px', bottom: '56px', display: 'flex', 'flex-direction': 'column', gap: '8px' }, { left: '44px' }, { left: '22px', bottom: '32px' }), [
        eyebrow('Same city, bigger stories', { 'margin-bottom': '4px' }),
        heading('p', T.h3, ['A little more human,'], 'always.', { 'font-size': '36px' }),
      ]),
    ], { name: 'Gallery · Full width' });
  });

  /* ---- Clients ---- */

  tpl('clients', 'Clients', 'Logo wall', function () {
    function logo(src, name) { return n('img', { height: '44px', width: 'auto', 'object-fit': 'contain', opacity: '0.85' }, null, { src: src, alt: name }); }
    return section('Clients · Logo wall', C.night, [
      grid(['220px minmax(0, 1fr)', 1, 1], [
        stack([n('p', T.label, 'Trusted by'), n('p', mix(T.label, { color: C.muted }), 'Brands & creators')], '4px'),
        row([logo(P.logos.lodha, 'Lodha'), logo(P.logos.hdfc, 'HDFC Sky'), logo(P.logos.dlf, 'DLF'), logo(P.logos.martin, 'Martin'), logo(P.logos.bombay, 'Bombay Music Co.'), logo(P.logos.aerobott, 'Aerobott')], '48px', { 'justify-content': 'space-between' }),
      ], '40px', { 'align-items': 'center' }),
    ], R({ 'padding-top': '56px', 'padding-bottom': '56px', 'border-width': '0px', 'border-top-width': '1px', 'border-bottom-width': '1px', 'border-style': 'solid', 'border-color': C.line }));
  });

  /* ---- Numbers ---- */

  tpl('stats-four', 'Numbers', 'Four numbers', function () {
    function s(num, label) { return stack([n('p', mix(T.number, { color: C.orange }), num), n('p', mix(T.label, { color: C.muted }), label)], '12px', { 'padding-left': '24px', 'border-width': '0px', 'border-left-width': '1px', 'border-style': 'solid', 'border-color': C.line }); }
    return section('Numbers · Four', C.night, [
      grid([4, 2, 2], [s('15+', 'Years of combined experience'), s('50+', 'Brands & clients'), s('1000+', 'Pieces of content created'), s('360°', 'Full service approach')], '32px'),
    ], R({ 'padding-top': '96px', 'padding-bottom': '96px' }, null, { 'padding-top': '64px', 'padding-bottom': '64px' }));
  });

  tpl('stats-split', 'Numbers', 'Numbers and text', function () {
    function s(num, label) { return stack([n('p', T.number, num), rule(), n('p', T.small, label)], '14px'); }
    return section('Numbers · Split', C.raised, [
      grid([2, 1, 1], [
        stack([eyebrow('INU Media in numbers'), h2(['Same humans,'], 'bigger stories.'), body('One studio, one floor - strategy, film, design, performance and PR in the same room.')], '20px'),
        grid([2, 2, 2], [s('15+', 'Years of combined experience'), s('50+', 'Brands & clients'), s('1000+', 'Pieces of content created'), s('360°', 'Full service approach')], '40px'),
      ], '96px', { 'align-items': 'center' }),
    ]);
  });

  /* ---- Process ---- */

  tpl('process-five', 'Process', 'Five steps', function () {
    function st(num, t, d) { return stack([n('p', mix(T.number, { color: C.orange, 'font-size': '44px' }), num), h3(t, { 'font-size': '24px' }), body(d, { 'font-size': '15px' })], '12px'); }
    return section('Process · Five steps', C.night, [
      eyebrow('Our process'),
      h2(['Simple.', 'Collaborative.'], 'Effective.', { 'margin-bottom': '72px' }),
      grid([5, 3, 1], [
        st('01', 'Discover', 'Understand your brand & goals'),
        st('02', 'Strategize', 'Build a tailored plan'),
        st('03', 'Create', 'Bring ideas to life'),
        st('04', 'Execute', 'Launch with precision'),
        st('05', 'Grow', 'Measure, optimize & scale'),
      ], '32px'),
    ]);
  });

  tpl('process-moves', 'Process', 'Five moves', function () {
    function st(name, line) {
      return n('div', R({ display: 'grid', 'grid-template-columns': '240px minmax(0, 1fr)', gap: '40px', 'padding-top': '28px', 'padding-bottom': '28px' }, null, { 'grid-template-columns': '1fr', gap: '10px' }), [
        h3(name), body(line),
      ]);
    }
    return section('Process · Five moves', C.night, [
      n('div', { 'max-width': '980px', 'margin-left': 'auto', 'margin-right': 'auto' }, [
        eyebrow('How it gets made'),
        h2(['Five moves.'], 'No handovers.', { 'margin-bottom': '40px' }),
        rule(), st('Ideas', 'We argue about it before anyone opens a design file. If it cannot survive this room, it will not survive an audience.'),
        rule(), st('People', 'Casting, crew, client. The work is only ever as honest as the people standing on both sides of the camera.'),
        rule(), st('Camera', 'Small units, real locations, and as few pretend things in the frame as we can get away with.'),
        rule(), st('Edit', 'Where most of the film actually gets written. Cut, grade, sound and VFX, all under the same roof.'),
        rule(), st('Real emotion', 'The only brief that has never changed. If it does not land somewhere in the chest, it goes back.'),
        rule(),
      ]),
    ]);
  });

  /* ---- People ---- */

  tpl('founder', 'People', 'Founder', function () {
    return section('Founder', C.night, [
      grid([2, 1, 1], [
        img(P.founder, 'Sahil Kohli, founder of INU Media, with his film camera', R({ height: '640px', 'object-fit': 'contain' }, { height: '520px' }, { height: '380px' })),
        stack([
          eyebrow('Founder'),
          h2(['Sahil'], 'Kohli'),
          n('p', mix(T.label, { color: C.muted }), 'Founder / Director / Professional overthinker'),
          n('blockquote', mix(T.body, { 'margin-left': '0', 'margin-right': '0',  'font-size': '22px', 'line-height': '1.5', color: C.ink, 'padding-left': '22px', 'border-width': '0px', 'border-left-width': '1px', 'border-style': 'solid', 'border-color': C.orange, 'margin-top': '12px' }),
            '“The idea was never to build another agency. It was to build a place where strange ideas could survive.”'),
        ], '18px', { 'justify-content': 'center' }),
      ], '72px', { 'align-items': 'center' }),
    ]);
  });

  tpl('quote-single', 'People', 'Quote', function () {
    return section('Quote', C.night, [
      n('div', { 'max-width': '980px', 'margin-left': 'auto', 'margin-right': 'auto', 'text-align': 'center' }, [
        n('p', R({ 'font-family': 'mark', 'font-size': '120px', 'line-height': '0.6', color: C.orange }, null, { 'font-size': '80px' }), '“'),
        n('blockquote', mix(T.h2, R({ 'margin-left': '0', 'margin-right': '0', 'font-size': '52px', 'line-height': '1.1', 'margin-top': '18px' }, { 'font-size': '40px' }, { 'font-size': '30px' })),
          'Design adds value faster than it adds cost.'),
        n('p', mix(T.label, { 'margin-top': '36px', color: C.muted }), 'Our belief'),
      ]),
    ]);
  });

  /* ---- Call to action ---- */

  tpl('cta-dark', 'Call to action', 'Banner', function () {
    return section('Call to action · Banner', C.raised, [
      grid([2, 1, 1], [
        stack([eyebrow('Ready to turn your'), h2(['Ideas into'], 'impact?')], '0px'),
        stack([
          body('Let’s create, collaborate and build what’s next - together.'),
          row([pill('Let’s talk', '/lets-talk', true), textLink('Explore our work', '/portfolio')], '28px', { 'margin-top': '12px' }),
        ], '20px', { 'justify-content': 'center' }),
      ], '72px', { 'align-items': 'center' }),
    ], R({ 'border-width': '0px', 'border-top-width': '1px', 'border-style': 'solid', 'border-color': C.line }));
  });

  tpl('cta-image', 'Call to action', 'With picture', function () {
    return n('section', R({ display: 'grid', 'grid-template-columns': 'repeat(2, minmax(0, 1fr))', 'background-color': C.night }, null, { 'grid-template-columns': '1fr' }), [
      img(P.endHome, 'An INU Media creative - stories worth falling for', R({ height: '100%', 'min-height': '540px' }, { 'min-height': '420px' }, { 'min-height': '280px' })),
      n('div', R({ display: 'flex', 'flex-direction': 'column', 'justify-content': 'center', gap: '22px', 'padding-top': '96px', 'padding-bottom': '96px', 'padding-left': '80px', 'padding-right': '80px' },
        { 'padding-left': '44px', 'padding-right': '44px' }, { 'padding-left': '22px', 'padding-right': '22px', 'padding-top': '56px', 'padding-bottom': '64px' }), [
        eyebrow('Ready to build something great?', { 'margin-bottom': '0' }),
        h2(['Let’s create'], 'Together.'),
        body('A new brand, a bold campaign or just a crazy idea - we’re always excited to hear what’s next.'),
        n('div', { 'margin-top': '12px' }, [pill('Get in touch', '/lets-talk')]),
      ]),
    ], { name: 'Call to action · Picture' });
  });

  tpl('cta-minimal', 'Call to action', 'Minimal', function () {
    return section('Call to action · Minimal', C.night, [
      n('div', { 'text-align': 'center' }, [
        n('div', { display: 'flex', 'justify-content': 'center' }, [eyebrow('Get in touch')]),
        h2(['Anyways, let’s make'], 'something.', R({ 'font-size': '76px' }, { 'font-size': '56px' }, { 'font-size': '40px' })),
        row([pill('Let’s talk', '/lets-talk', true), pill('Call the studio', 'tel:+919129120707')], '14px', { 'justify-content': 'center', 'margin-top': '44px' }),
      ]),
    ]);
  });

  /* ---- FAQ ---- */

  tpl('faq', 'FAQ', 'Questions and answers', function () {
    function qa(q, a) { return stack([h3(q, { 'font-size': '22px' }), body(a, { 'font-size': '15px' })], '10px', { 'padding-top': '28px', 'padding-bottom': '28px' }); }
    return section('FAQ', C.night, [
      grid(['minmax(0, 1fr) minmax(0, 1.6fr)', 1, 1], [
        stack([eyebrow('Questions'), h2(['Before you'], 'get in touch.')], '0px'),
        stack([
          rule(), qa('What kind of brands do you work with?', 'Both B2B and B2C - from real estate, finance and retail to fashion, hospitality, technology and entertainment.'),
          rule(), qa('Do you handle end-to-end production?', 'We bring strategy, creative direction, production and post-production together, including VFX and CGI.'),
          rule(), qa('Can you help with just a single service?', 'Absolutely - a single identity, website, film, social campaign or PR brief. We build the right scope for the work.'),
          rule(), qa('Do you work with international clients?', 'Yes. Our experience includes projects for businesses in India, the UAE and the USA.'),
          rule(),
        ], '0px'),
      ], '96px', { 'align-items': 'start' }),
    ]);
  });

  /* ---- Contact ---- */

  tpl('contact-details', 'Contact', 'Details', function () {
    function col(label, lines) {
      return stack([n('p', mix(T.label, { color: C.muted }), label)].concat(lines.map(function (l) {
        var s = mix(T.body, { 'font-size': '20px', color: C.ink, 'font-weight': '500' });
        return l.href ? n('a', s, l.text, { href: l.href }) : n('p', s, l.text);
      })), '10px', { 'padding-top': '22px', 'border-width': '0px', 'border-top-width': '1px', 'border-style': 'solid', 'border-color': C.line });
    }
    return section('Contact details', C.night, [
      h2(['Tell us what'], 'you’re building.', { 'margin-bottom': '64px' }),
      grid([3, 1, 1], [
        col('Email', [{ text: 'hello@inumedia.com', href: 'mailto:hello@inumedia.com' }]),
        col('Call', [{ text: '+91 91291 20707', href: 'tel:+919129120707' }, { text: '+91 88501 05379', href: 'tel:+918850105379' }]),
        col('Studio', [{ text: '311 Kuber Complex, Andheri West\nMumbai 400053' }]),
      ], '40px'),
    ]);
  });

  /* =====================================================================
   * Elements
   * ================================================================== */

  var elements = [
    { id: 'h1', cat: 'Text', name: 'Heading 1', icon: 'H1', build: function () { return n('h1', T.display, 'A large heading', { name: 'Heading 1' }); } },
    { id: 'h2', cat: 'Text', name: 'Heading 2', icon: 'H2', build: function () { return n('h2', T.h2, 'A section heading', { name: 'Heading 2' }); } },
    { id: 'h2-accent', cat: 'Text', name: 'Heading + brush word', icon: 'Hb', build: function () { var h = h2(['A section'], 'heading'); h.name = 'Heading + brush word'; return h; } },
    { id: 'h3', cat: 'Text', name: 'Heading 3', icon: 'H3', build: function () { return n('h3', T.h3, 'A smaller heading', { name: 'Heading 3' }); } },
    { id: 'brush', cat: 'Text', name: 'Brush word', icon: 'Br', build: function () { return n('p', merge(T.accent, { 'font-size': '64px', 'line-height': '1', display: 'block' }), 'Impact', { name: 'Brush word' }); } },
    { id: 'p', cat: 'Text', name: 'Paragraph', icon: '¶', build: function () { return n('p', mix(T.body, { 'max-width': '560px' }), 'A paragraph of text. Double-click to write your own.', { name: 'Paragraph' }); } },
    { id: 'eyebrow', cat: 'Text', name: 'Eyebrow', icon: 'Aa', build: function () { return eyebrow('A small label'); } },
    { id: 'quote', cat: 'Text', name: 'Quote', icon: '“', build: function () { return n('blockquote', mix(T.body, { 'margin-left': '0', 'margin-right': '0',  color: C.ink, 'font-size': '20px', 'padding-left': '22px', 'border-width': '0px', 'border-left-width': '1px', 'border-style': 'solid', 'border-color': C.orange, 'max-width': '560px' }), '“A line worth remembering.”', { name: 'Quote' }); } },
    { id: 'list', cat: 'Text', name: 'List', icon: '≡', build: function () {
      function li(t) { return n('li', mix(T.body, { display: 'block',  color: C.ink, 'padding-top': '12px', 'padding-bottom': '12px', 'border-width': '0px', 'border-bottom-width': '1px', 'border-style': 'solid', 'border-color': C.line }), t); }
      return n('ul', { display: 'flex', 'flex-direction': 'column', 'padding-left': '0', 'margin-top': '0', 'margin-bottom': '0', 'max-width': '480px' }, [li('First point'), li('Second point'), li('Third point')], { name: 'List' });
    } },
    { id: 'btn', cat: 'Actions', name: 'Pill button', icon: '▭', build: function () { var b = pill('Let’s talk', '/lets-talk'); b.name = 'Pill button'; return b; } },
    { id: 'btn-filled', cat: 'Actions', name: 'Orange button', icon: '▬', build: function () { var b = pill('Get in touch', '/lets-talk', true); b.name = 'Orange button'; return b; } },
    { id: 'link', cat: 'Actions', name: 'Text link', icon: '↗', build: function () { var l = textLink('Explore our work'); l.name = 'Text link'; return l; } },
    { id: 'image', cat: 'Media', name: 'Image', icon: '▣', build: function () { var i = img(P.portrait, 'An INU Media creative', { height: '420px' }); i.name = 'Image'; return i; } },
    { id: 'video', cat: 'Media', name: 'Video', icon: '▶', needsUrl: 'video', build: function (url) {
      return n('iframe', { width: '100%', 'aspect-ratio': '16 / 9', display: 'block', 'border-width': '0' }, null, { src: url, name: 'Video' });
    } },
    { id: 'map', cat: 'Media', name: 'Map', icon: '⌖', needsUrl: 'map', build: function (url) {
      return n('iframe', { width: '100%', height: '420px', display: 'block', 'border-width': '0' }, null, { src: url, name: 'Map' });
    } },
    { id: 'divider', cat: 'Shapes', name: 'Hairline', icon: '—', build: function () { var r = rule(); r.name = 'Hairline'; return r; } },
    { id: 'orange-rule', cat: 'Shapes', name: 'Orange rule', icon: '–', build: function () { return n('div', { width: '64px', height: '2px', 'background-color': C.orange }, null, { name: 'Orange rule' }); } },
    { id: 'vline', cat: 'Shapes', name: 'Vertical line', icon: '|', build: function () { return n('div', { width: '1px', height: '120px', 'background-color': C.line }, null, { name: 'Vertical line' }); } },
    { id: 'rect', cat: 'Shapes', name: 'Rectangle', icon: '■', build: function () { return n('div', { width: '320px', height: '200px', 'background-color': C.deep }, null, { name: 'Rectangle' }); } },
    { id: 'glow', cat: 'Shapes', name: 'Orange glow', icon: '◍', build: function () { return n('div', { width: '360px', height: '360px', 'border-radius': '50%', 'background-image': 'radial-gradient(circle, rgba(255,121,10,0.35) 0%, rgba(255,121,10,0) 70%)' }, null, { name: 'Orange glow' }); } },
    { id: 'ring', cat: 'Shapes', name: 'Ring', icon: '○', build: function () { return n('div', { width: '160px', height: '160px', 'border-radius': '50%', 'border-width': '1px', 'border-style': 'solid', 'border-color': C.orange }, null, { name: 'Ring' }); } },
    { id: 'pill', cat: 'Shapes', name: 'Tag', icon: '⬭', build: function () { return n('span', merge(T.label, { 'font-size': '10px', display: 'inline-block', 'padding-top': '7px', 'padding-bottom': '7px', 'padding-left': '14px', 'padding-right': '14px', 'border-radius': '999px', 'border-width': '1px', 'border-style': 'solid', 'border-color': C.line }), 'Film & VFX', { name: 'Tag' }); } },
    { id: 'spacer', cat: 'Layout', name: 'Spacer', icon: '↕', build: function () { return n('div', R({ width: '100%', height: '96px' }, null, { height: '56px' }), null, { name: 'Spacer' }); } },
    { id: 'stack', cat: 'Layout', name: 'Stack', icon: '☰', build: function () { return n('div', { display: 'flex', 'flex-direction': 'column', gap: '20px', 'min-height': '80px', 'padding-top': '24px', 'padding-bottom': '24px' }, null, { name: 'Stack' }); } },
    { id: 'row', cat: 'Layout', name: 'Row', icon: '⋯', build: function () { return n('div', R({ display: 'flex', 'flex-direction': 'row', gap: '24px', 'align-items': 'center', 'flex-wrap': 'wrap', 'min-height': '80px' }), null, { name: 'Row' }); } },
    { id: 'grid', cat: 'Layout', name: 'Grid', icon: '▦', build: function () { var g = grid([3, 2, 1], null, '28px', { 'min-height': '120px' }); g.name = 'Grid'; return g; } },
    { id: 'section', cat: 'Layout', name: 'Empty section', icon: '▭', build: function () { return section('Section', C.night, [], R({ 'min-height': '360px' })); } },
    { id: 'card', cat: 'Layout', name: 'Work card', icon: '▤', build: function () { var w = work(P.lodha, 'Lodha', 'Brand campaign'); w.s = mix(w.s, { 'max-width': '420px' }); return w; } },
    { id: 'stat', cat: 'Layout', name: 'Number', icon: '#', build: function () { return stack([n('p', mix(T.number, { color: C.orange }), '50+'), n('p', mix(T.label, { color: C.muted }), 'Brands & clients')], '12px'); } },
  ];
  // Dropped into a column on its own, a button or tag should keep its own
  // width rather than stretch across the column.
  var HUG = { btn: 1, 'btn-filled': 1, link: 1, pill: 1, eyebrow: 1 };
  elements.forEach(function (e) {
    var inner = e.build;
    e.build = function (url) {
      var node = inner(url);
      if (!node.name) node.name = e.name;
      if (HUG[e.id]) node.s = mix(node.s, { 'align-self': 'flex-start' });
      return node;
    };
  });

  /* ------------------------------------------------------------ export */

  /**
   * Turn a library node into what the design document stores: a tree of ids,
   * and the styles for each id under `n:<id>`.
   */
  function instantiate(node) {
    var styles = {};
    function newId() { return Math.random().toString(36).slice(2, 10).replace(/[^a-z0-9]/g, 'x').padEnd(8, 'x'); }
    function walk(src) {
      var out = { id: newId(), tag: src.tag };
      ['text', 'src', 'alt', 'href', 'name'].forEach(function (k) { if (src[k] !== undefined && src[k] !== null) out[k] = src[k]; });
      var s = src.s || {};
      var bps = s.d || s.t || s.p ? s : { d: s };
      var clean = {};
      ['d', 't', 'p'].forEach(function (b) { if (bps[b] && Object.keys(bps[b]).length) clean[b] = JSON.parse(JSON.stringify(bps[b])); });
      if (Object.keys(clean).length) styles['n:' + out.id] = { s: clean };
      if (src.kids) out.kids = src.kids.map(walk);
      return out;
    }
    var tree = walk(node);
    return { tree: tree, nodes: styles };
  }

  window.wwStudioLibrary = { templates: templates, elements: elements, instantiate: instantiate, fonts: {
    display: 'INUDisplay, Archivo, sans-serif', mark: 'INUBrush, cursive', sans: 'Archivo, Arial, sans-serif',
  } };
})();
