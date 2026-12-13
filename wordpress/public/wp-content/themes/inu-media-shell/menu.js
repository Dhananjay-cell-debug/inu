/**
 * The header menu, the mobile menu and the header's pill button are written
 * into every built page. This rewrites them from WordPress's page directory
 * (`window.__WW__.navigation`): the build's own links are kept - their
 * classes and markup - and only shown, hidden, reordered or relabelled; a
 * page made in the Site Editor gets a copy of a sibling link.
 *
 * /lets-talk is the pill button on desktop and the last line of the mobile
 * menu, exactly as the build draws it.
 *
 * Inlined by functions.php, after the bridge and before the page's own
 * (deferred) scripts, so the menu is right before anything draws it.
 */
(function () {
  'use strict';
  var W = window.__WW__ || {};
  var nav = W.navigation;
  if (!Array.isArray(nav)) return;
  var TALK = '/lets-talk';

  function here() { return window.location.pathname.replace(/\/+$/, '') || '/'; }

  function routeOf(href) {
    var url;
    try { url = new URL(href, window.location.href); } catch (e) { return null; }
    if (url.origin !== window.location.origin) return null;
    var path = url.pathname.replace(/\/+$/, '') || '/';
    // Home links to itself as "#home" on the home page.
    if (url.hash && path === here() && /^#(home|top)$/.test(url.hash)) return '/';
    return path === '/contact' ? TALK : path;
  }

  /** Change a link's words without touching the arrow span beside them. */
  function relabel(a, text) {
    for (var n = a.firstChild; n; n = n.nextSibling) {
      if (n.nodeType === 3 && n.nodeValue.trim()) {
        n.nodeValue = n.nodeValue.replace(/\S[\s\S]*\S|\S/, text);
        return;
      }
    }
  }

  function sync(box, withTalk) {
    if (!box) return;
    var links = [].slice.call(box.children).filter(function (el) { return el.tagName === 'A'; });
    if (!links.length) return;
    var byRoute = {};
    links.forEach(function (a) {
      var r = routeOf(a.getAttribute('href'));
      if (r && !byRoute[r]) byRoute[r] = a;
    });
    var used = [];
    nav.forEach(function (page) {
      if (!withTalk && page.route === TALK) return;
      var a = byRoute[page.route];
      if (!a) {
        a = links[0].cloneNode(true);
        a.setAttribute('href', page.route);
        a.setAttribute('data-ww-made', '');
        if (here() === page.route) a.setAttribute('aria-current', 'page');
        else a.removeAttribute('aria-current');
      }
      relabel(a, page.label);
      a.hidden = false;
      box.appendChild(a);
      used.push(a);
    });
    links.forEach(function (a) { if (used.indexOf(a) < 0) a.hidden = true; });
  }

  function run() {
    sync(document.querySelector('.desktop-nav'), false);
    sync(document.getElementById('mobile-nav'), true);
    var talk = nav.some(function (p) { return p.route === TALK; });
    [].forEach.call(document.querySelectorAll('.header-cta'), function (a) { a.hidden = !talk; });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
  else run();
})();
