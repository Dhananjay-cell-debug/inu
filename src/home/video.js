/* YouTube inside a card: a silent preview on hover, the player on click.
   Rebuilt from the compressed file in WordPress, so names are short. */
!(function () {
  'use strict';
  var e = '[data-video]',
    t = matchMedia('(hover:hover) and (pointer:fine)'),
    n = matchMedia('(prefers-reduced-motion:reduce)'),
    a = null,
    r = 0;
  function i(e, t) {
    return (
      'https://www.youtube-nocookie.com/embed/' +
      e +
      '?' +
      (t
        ? 'autoplay=1&mute=1&controls=0&disablekb=1&fs=0&loop=1&playlist=' +
          e +
          '&modestbranding=1&playsinline=1&rel=0&iv_load_policy=3&cc_load_policy=0&enablejsapi=1&origin=' +
          encodeURIComponent(location.origin)
        : 'autoplay=1&rel=0&modestbranding=1&playsinline=1')
    );
  }
  function o(e) {
    var t = e.getAttribute('data-yt');
    function n() {
      e.dataset.ytFixed ||
        ((e.dataset.ytFixed = '1'),
        e.removeAttribute('srcset'),
        (e.src = 'https://i.ytimg.com/vi/' + t + '/hqdefault.jpg'));
    }
    t &&
      !e.dataset.ytSeen &&
      ((e.dataset.ytSeen = '1'),
      e.addEventListener('error', n, { once: !0 }),
      e.addEventListener('load', function () {
        e.naturalWidth && e.naturalWidth <= 120 && n();
      }),
      e.complete && e.naturalWidth && e.naturalWidth <= 120 && n());
  }
  function c() {
    document.querySelectorAll('img[data-yt]').forEach(o);
  }
  function s() {
    if ((clearTimeout(r), a)) {
      var e = a.frame;
      (a.card.classList.remove('is-previewing'),
        (a = null),
        e.classList.remove('is-live'),
        setTimeout(function () {
          e.remove();
        }, 250));
    }
  }
  function l(e) {
    if (!(n.matches || !t.matches || (a && a.card === e))) {
      s();
      var r = e.querySelector('.folio-card-art,.work-image');
      if (r) {
        var o = document.createElement('iframe');
        ((o.className = 'yt-preview'),
          (o.tabIndex = -1),
          o.setAttribute('aria-hidden', 'true'),
          o.setAttribute('allow', 'autoplay;encrypted-media'),
          o.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin'),
          o.setAttribute('title', ''),
          (o.src = i(e.getAttribute('data-video'), !0)),
          o.addEventListener('load', function () {
            try {
              o.contentWindow.postMessage(JSON.stringify({ event: 'listening', id: 1, channel: 'widget' }), '*');
            } catch (e) {}
          }),
          r.appendChild(o),
          (a = { card: e, frame: o }));
      }
    }
  }
  (window.addEventListener('message', function (e) {
    if (
      a &&
      /(^|\.)youtube(-nocookie)?\.com$/.test(e.origin.replace(/^https?:\/\//, '')) &&
      e.source === a.frame.contentWindow
    ) {
      var t = e.data;
      if ('string' == typeof t)
        try {
          t = JSON.parse(t);
        } catch (e) {
          return;
        }
      t &&
        (('onStateChange' === t.event && 1 === t.info) ||
          ('infoDelivery' === t.event && t.info && 1 === t.info.playerState)) &&
        (a.frame.classList.add('is-live'), a.card.classList.add('is-previewing'));
    }
  }),
    document.addEventListener('pointerover', function (t) {
      var n = t.target.closest && t.target.closest(e);
      !n ||
        'touch' === t.pointerType ||
        (a && a.card === n) ||
        (clearTimeout(r),
        (r = setTimeout(function () {
          l(n);
        }, 320)));
    }),
    document.addEventListener('pointerout', function (t) {
      var n = t.target.closest && t.target.closest(e);
      !n || (t.relatedTarget && n.contains(t.relatedTarget)) || s();
    }),
    document.addEventListener('focusin', function (t) {
      var n = t.target.closest && t.target.closest(e);
      n && t.target.matches(':focus-visible') && l(n);
    }),
    document.addEventListener('focusout', function (t) {
      t.target.closest && t.target.closest(e) && s();
    }),
    document.addEventListener('visibilitychange', function () {
      document.hidden && s();
    }));
  var d,
    u,
    p = null,
    y = !1,
    m = null;
  function v() {
    (p.open && p.close(), f());
  }
  function f() {
    if (document.documentElement.classList.contains('yt-open')) {
      ((p.querySelector('.yt-player__stage').innerHTML = ''), document.documentElement.classList.remove('yt-open'));
      var e = document.getElementById('soundtrack');
      if (y && e) {
        var t = e.play();
        t && t.catch && t.catch(function () {});
      }
      if (((y = !1), m && m.focus))
        try {
          m.focus({ preventScroll: !0 });
        } catch (e) {}
    }
  }
  function g(e, t, n) {
    (p ||
      (((p = document.createElement('dialog')).className = 'yt-player'),
      p.setAttribute('aria-label', 'Video'),
      p.setAttribute('data-lenis-prevent', ''),
      (p.innerHTML =
        '<div class="yt-player__bar"><p class="yt-player__title"></p><a class="yt-player__watch" target="_blank" rel="noopener">Watch on YouTube <span aria-hidden="true">↗</span></a><button type="button" class="yt-player__close" aria-label="Close video"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linecap="round"/></svg></button></div><div class="yt-player__stage"></div>'),
      (d = p.querySelector('.yt-player__title')),
      (u = p.querySelector('.yt-player__watch')),
      p.querySelector('.yt-player__close').addEventListener('click', v),
      p.addEventListener('click', function (e) {
        e.target === p && v();
      }),
      p.addEventListener('keydown', function (e) {
        'Escape' === e.key && (e.preventDefault(), v());
      }),
      p.addEventListener('close', f),
      document.body.appendChild(p)),
      s(),
      (m = n || null),
      (d.textContent = t || ''),
      (u.href = 'https://www.youtube.com/watch?v=' + e));
    var a = document.createElement('iframe');
    ((a.src = i(e, !1)),
      (a.title = t ? t + ' — video' : 'Video'),
      a.setAttribute('allow', 'autoplay;encrypted-media;picture-in-picture;fullscreen'),
      a.setAttribute('allowfullscreen', ''),
      a.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin'));
    var r = p.querySelector('.yt-player__stage');
    ((r.innerHTML = ''), r.appendChild(a));
    var o = document.getElementById('soundtrack');
    ((y = !(!o || o.paused)) && o.pause(), document.documentElement.classList.add('yt-open'), p.open || p.showModal());
  }
  (document.addEventListener(
    'click',
    function (t) {
      var n = t.target.closest && t.target.closest(e);
      n &&
        (0 !== t.button ||
          t.metaKey ||
          t.ctrlKey ||
          t.shiftKey ||
          t.altKey ||
          (t.preventDefault(),
          t.stopImmediatePropagation(),
          g(n.getAttribute('data-video'), n.getAttribute('data-video-title'), n)));
    },
    !0,
  ),
    c(),
    new MutationObserver(function (e) {
      for (var t = 0; t < e.length; t++)
        if (e[t].addedNodes.length) {
          c();
          break;
        }
    }).observe(document.documentElement, { childList: !0, subtree: !0 }));
})();
