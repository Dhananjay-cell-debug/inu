/**
 * The page editor.
 *
 * One panel, moved to whichever row is being edited. It holds the words, the
 * typeface, the colour, and for a picture the crop stage — drag to choose what
 * stays in frame, the two buttons to zoom.
 *
 * The crop stores a focal point in per cent and a zoom multiplier, which is
 * exactly what `object-position` and `scale()` take on the site. Dragging here
 * and the result there are the same two numbers, so they cannot drift.
 */

(function () {
  'use strict';

  var editor = document.querySelector('[data-ww-editor]');
  if (!editor || !window.wwWorkspace) return;

  var openRow = null;
  var state = {};
  var frame = { x: 50, y: 50, zoom: 1 };

  /* ------------------------------------------------------------- helpers */

  function q(sel, root) { return (root || editor).querySelector(sel); }
  function all(sel, root) {
    return Array.prototype.slice.call((root || editor).querySelectorAll(sel));
  }
  function input(name) { return q('[data-ww-input="' + name + '"]'); }

  function setChips(name, value) {
    var group = input(name);
    if (!group) return;
    all('.ww-chip', group).forEach(function (chip) {
      chip.classList.toggle('is-on', chip.dataset.value === (value || ''));
    });
  }

  function chosenChip(name) {
    var group = input(name);
    if (!group) return '';
    var on = q('.ww-chip.is-on', group);
    return on ? on.dataset.value : '';
  }

  function note(message, bad) {
    var el = q('[data-ww-editor-note]');
    if (!el) return;
    el.textContent = message || '';
    el.classList.toggle('is-bad', !!bad);
  }

  /* ------------------------------------------------------------- opening */

  function open(row) {
    close();
    openRow = row;

    var kind = row.dataset.wwKind;
    var simple = row.dataset.wwSimple === '1';
    try {
      state = JSON.parse(row.dataset.wwState || '{}') || {};
    } catch (e) {
      state = {};
    }

    var label = q('.ww-edit-label', row);
    q('[data-ww-editor-title]').textContent = label ? label.textContent : 'Edit';

    // Only the parts that apply to this kind of thing are in the panel at all.
    all('[data-ww-part]').forEach(function (part) {
      var wants = part.dataset.wwPart;
      part.hidden = kind === 'image' ? wants !== 'image' : wants !== 'text';
    });

    if (kind === 'image') {
      loadImage(state.src || '');
      frame.x = typeof state.x === 'number' ? state.x : 50;
      frame.y = typeof state.y === 'number' ? state.y : 50;
      frame.zoom = simple ? 1 : (typeof state.zoom === 'number' ? state.zoom : 1);
      paintFrame();
      setChips('ratio', state.ratio || '');
      input('alt').value = state.alt || '';

      // A "simple" picture belongs to a moving scene the animation already
      // owns the box and transform of - only the picture and its focal point
      // are this field's to change here, so the shape and zoom controls (and
      // the ordinary crop hint, which is about exactly the shape control this
      // field does not have) step aside for the one line explaining why.
      var shapeGroup = q('[data-ww-shape-group]');
      var zoomGroup = q('[data-ww-zoom-group]');
      var simpleHint = q('[data-ww-simple-hint]');
      if (shapeGroup) shapeGroup.hidden = simple;
      if (zoomGroup) zoomGroup.hidden = simple;
      if (simpleHint) simpleHint.hidden = !simple;
    } else {
      input('text').value = state.text || row.dataset.wwDefault || '';
      setChips('font', state.font || '');
      input('color').value = state.color || '';
      paintColour();
    }

    q('[data-ww-remove]').textContent = state.hidden
      ? 'Put back on the page'
      : 'Remove from the page';

    note('');
    row.insertAdjacentElement('afterend', editor);
    editor.hidden = false;

    var first = kind === 'image' ? q('[data-ww-choose]') : input('text');
    if (first) first.focus();
  }

  function close() {
    editor.hidden = true;
    openRow = null;
  }

  /* -------------------------------------------------------------- colour */

  function paintColour() {
    var value = (input('color').value || '').trim();
    var dot = q('[data-ww-colour-dot]');
    var valid = /^#[0-9a-f]{3}([0-9a-f]{3})?$/i.test(value);
    dot.style.background = valid ? value : 'transparent';
    dot.classList.toggle('is-empty', !valid);
  }

  /* --------------------------------------------------------------- image */

  function loadImage(src) {
    var img = q('[data-ww-crop-img]');
    var empty = q('[data-ww-crop-empty]');
    if (src) {
      img.src = src;
      img.hidden = false;
      empty.hidden = true;
    } else {
      img.removeAttribute('src');
      img.hidden = true;
      empty.hidden = false;
    }
    q('[data-ww-crop-hint]').hidden = !src;
  }

  function paintFrame() {
    var img = q('[data-ww-crop-img]');
    if (!img) return;
    img.style.objectPosition = frame.x + '% ' + frame.y + '%';
    img.style.transform = 'scale(' + frame.zoom + ')';
    img.style.transformOrigin = frame.x + '% ' + frame.y + '%';
  }

  /**
   * Dragging.
   *
   * Moving the pointer right should bring what is to the right into frame,
   * which means the focal point moves left — hence the subtraction. The divisor
   * scales the gesture to the stage so a small stage is not hypersensitive.
   */
  function startDrag(event) {
    var img = q('[data-ww-crop-img]');
    if (!img || img.hidden) return;

    var stage = q('[data-ww-crop-stage]');
    var box = stage.getBoundingClientRect();
    var from = { x: event.clientX, y: event.clientY, fx: frame.x, fy: frame.y };

    stage.classList.add('is-dragging');
    event.preventDefault();

    function move(e) {
      var dx = ((e.clientX - from.x) / box.width) * 100;
      var dy = ((e.clientY - from.y) / box.height) * 100;
      frame.x = Math.max(0, Math.min(100, from.fx - dx));
      frame.y = Math.max(0, Math.min(100, from.fy - dy));
      paintFrame();
    }

    function stop() {
      stage.classList.remove('is-dragging');
      window.removeEventListener('pointermove', move);
      window.removeEventListener('pointerup', stop);
    }

    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', stop);
  }

  function chooseImage() {
    if (!window.wp || !window.wp.media) {
      note('The media library did not load. Reload the page and try again.', true);
      return;
    }
    var picker = window.wp.media({
      title: 'Choose a picture',
      library: { type: 'image' },
      button: { text: 'Use this picture' },
      multiple: false,
    });
    picker.on('select', function () {
      var chosen = picker.state().get('selection').first().toJSON();
      state.attachment = chosen.id;
      state.src = chosen.url;
      if (!input('alt').value && chosen.alt) input('alt').value = chosen.alt;
      // A new picture starts centred; keeping the old crop would frame the
      // wrong part of a different photograph.
      frame = { x: 50, y: 50, zoom: 1 };
      loadImage(chosen.url);
      paintFrame();
      note('Picture chosen. Save to put it on the site.');
    });
    picker.open();
  }

  /* -------------------------------------------------------------- saving */

  function save(options) {
    if (!openRow) return;
    var row = openRow;
    var kind = row.dataset.wwKind;
    var simple = row.dataset.wwSimple === '1';
    var body = new URLSearchParams();

    body.set('action', 'ww_ws_save_content');
    body.set('nonce', window.wwWorkspace.nonce);
    body.set('field', row.dataset.wwField);

    if (options && options.reset) {
      body.set('reset', '1');
    } else {
      var hidden = options && options.toggleHidden ? !state.hidden : !!state.hidden;
      if (hidden) body.set('hidden', '1');

      if (kind === 'image') {
        if (state.attachment) body.set('attachment', String(state.attachment));
        body.set('alt', input('alt').value);
        body.set('x', String(Math.round(frame.x)));
        body.set('y', String(Math.round(frame.y)));
        if (!simple) {
          body.set('ratio', chosenChip('ratio'));
          body.set('zoom', String(frame.zoom));
        }
      } else {
        body.set('text', input('text').value);
        body.set('font', chosenChip('font'));
        body.set('color', (input('color').value || '').trim());
      }
    }

    note('Saving…');

    fetch(window.wwWorkspace.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString(),
    })
      .then(function (r) { return r.json(); })
      .then(function (result) {
        if (!result || !result.success) {
          note((result && result.data && result.data.message) || 'That did not save.', true);
          return;
        }
        // Reload so the row, its badges and Undo all reflect what was stored,
        // rather than this script guessing at the server's answer.
        window.location.reload();
      })
      .catch(function () {
        note('That did not reach the server. Nothing was changed.', true);
      });
  }

  /* -------------------------------------------------------------- wiring */

  document.addEventListener('click', function (event) {
    var pen = event.target.closest && event.target.closest('[data-ww-edit]');
    if (pen) {
      var row = pen.closest('.ww-edit-row');
      if (row === openRow) { close(); return; }
      open(row);
      return;
    }

    // A click outside closes, so there is never more than one thing open.
    if (openRow && event.target.closest && !event.target.closest('[data-ww-editor]')) {
      if (!event.target.closest('.media-modal')) close();
    }
  });

  editor.addEventListener('click', function (event) {
    var t = event.target;

    if (t.closest('[data-ww-editor-close]')) { close(); return; }
    if (t.closest('[data-ww-choose]')) { chooseImage(); return; }
    if (t.closest('[data-ww-save]')) { save(); return; }
    if (t.closest('[data-ww-reset]')) { save({ reset: true }); return; }
    if (t.closest('[data-ww-remove]')) { save({ toggleHidden: true }); return; }

    var zoom = t.closest('[data-ww-zoom]');
    if (zoom) {
      frame.zoom = Math.max(1, Math.min(4,
        frame.zoom + (zoom.dataset.wwZoom === '+' ? 0.15 : -0.15)));
      frame.zoom = Math.round(frame.zoom * 100) / 100;
      paintFrame();
      return;
    }

    var chip = t.closest('.ww-chip');
    if (chip) {
      var group = chip.closest('[data-ww-input]');
      var already = chip.classList.contains('is-on');
      all('.ww-chip', group).forEach(function (c) { c.classList.remove('is-on'); });
      // Clicking the chosen one again clears it, so "leave as designed" never
      // needs its own separate control.
      if (!already) chip.classList.add('is-on');
      return;
    }

    var swatch = t.closest('.ww-swatch');
    if (swatch) {
      input('color').value = swatch.dataset.value;
      paintColour();
      return;
    }
  });

  editor.addEventListener('input', function (event) {
    if (event.target === input('color')) paintColour();
  });

  editor.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') { close(); return; }
    // Enter saves from a single-line box; a textarea keeps Enter for new lines.
    if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) save();
  });

  var stage = q('[data-ww-crop-stage]');
  if (stage) stage.addEventListener('pointerdown', startDrag);
})();
