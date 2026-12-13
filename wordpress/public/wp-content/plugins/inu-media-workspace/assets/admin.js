/**
 * INU Media workspace — two small behaviours, no library.
 *
 *   1. Drag a page into a new position, or into the other list. The whole
 *      arrangement is posted on drop, so one drag is one undoable step.
 *   2. Hide the settings rows that belong to a mode the operator is not in,
 *      so switching a dropdown does not reload the page and the screen never
 *      shows a field that cannot currently do anything.
 */

(function () {
  'use strict';

  /* ------------------------------------------------------------ dragging */

  function initArrange() {
    var root = document.querySelector('[data-ww-arrange]');
    if (!root) {
      return;
    }

    var lists = Array.prototype.slice.call(root.querySelectorAll('[data-ww-group]'));
    var dragging = null;

    function clearMarks() {
      root.querySelectorAll('.is-over').forEach(function (el) {
        el.classList.remove('is-over');
      });
    }

    /** The row the pointer is currently above the top half of. */
    function rowUnder(list, y) {
      var rows = Array.prototype.slice.call(list.querySelectorAll('.ww-item'));
      for (var i = 0; i < rows.length; i++) {
        if (rows[i] === dragging) {
          continue;
        }
        var box = rows[i].getBoundingClientRect();
        if (y < box.top + box.height / 2) {
          return rows[i];
        }
      }
      return null;
    }

    root.addEventListener('dragstart', function (event) {
      var item = event.target.closest ? event.target.closest('.ww-item') : null;
      if (!item) {
        return;
      }
      dragging = item;
      item.classList.add('is-dragging');
      event.dataTransfer.effectAllowed = 'move';
      // Firefox will not start a drag without something on the transfer.
      try {
        event.dataTransfer.setData('text/plain', item.dataset.wwId || '');
      } catch (e) {}
    });

    root.addEventListener('dragend', function () {
      if (dragging) {
        dragging.classList.remove('is-dragging');
      }
      dragging = null;
      clearMarks();
    });

    lists.forEach(function (list) {
      list.addEventListener('dragover', function (event) {
        if (!dragging) {
          return;
        }
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';

        clearMarks();
        var target = rowUnder(list, event.clientY);
        if (target) {
          target.classList.add('is-over');
          list.insertBefore(dragging, target);
        } else {
          list.appendChild(dragging);
        }

        // An empty list keeps its "drag a page in" line until something lands.
        var placeholder = list.querySelector('.ww-list-empty');
        if (placeholder) {
          placeholder.remove();
        }
      });

      list.addEventListener('drop', function (event) {
        if (!dragging) {
          return;
        }
        event.preventDefault();
        clearMarks();
        save(lists);
      });
    });
  }

  var saving = false;

  function save(lists) {
    if (saving || !window.wwWorkspace) {
      return;
    }
    saving = true;

    var order = {};
    lists.forEach(function (list) {
      order[list.dataset.wwGroup] = Array.prototype.map.call(
        list.querySelectorAll('.ww-item'),
        function (row) { return row.dataset.wwId; }
      );
    });

    var body = new URLSearchParams();
    body.set('action', 'ww_ws_arrange');
    body.set('nonce', window.wwWorkspace.nonce);
    body.set('order', JSON.stringify(order));

    fetch(window.wwWorkspace.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    })
      .then(function (response) { return response.json(); })
      .then(function (result) {
        saving = false;
        // Undo has just become possible, so the word has to stop being grey.
        if (result && result.success) {
          refreshHistoryLinks(result.data);
        }
      })
      .catch(function () {
        saving = false;
        // A drag that did not reach the server must not look like it did.
        window.location.reload();
      });
  }

  /**
   * Undo and Redo are rendered server-side as either a link or a dead word.
   * After a drag the answer has changed, and reloading the page to say so
   * would throw away the scroll position — so swap the two in place.
   */
  function refreshHistoryLinks(state) {
    var bar = document.querySelector('.ww-history');
    if (!bar || !state) {
      return;
    }
    var words = Array.prototype.slice.call(bar.children);
    words.forEach(function (node) {
      var isUndo = node.textContent.trim() === 'Undo';
      var enabled = isUndo ? state.canUndo : state.canRedo;

      if (enabled && node.tagName !== 'A') {
        // It cannot be turned into a link without a nonce, and asking for one
        // is a round trip. Reloading is the honest option, and only happens
        // on the first drag of a session.
        window.location.reload();
      } else if (!enabled) {
        node.classList.add('is-off');
      }
    });
  }

  /* -------------------------------------------------- conditional fields */

  function initConditionalFields() {
    var conditional = document.querySelectorAll('[data-ww-only]');
    if (!conditional.length) {
      return;
    }

    function apply() {
      conditional.forEach(function (field) {
        var parts = field.dataset.wwOnly.split(':');
        var control = document.querySelector('[data-ww-switch="' + parts[0] + '"]');
        field.hidden = !control || control.value !== parts[1];
      });
    }

    document.querySelectorAll('[data-ww-switch]').forEach(function (control) {
      control.addEventListener('change', apply);
    });

    apply();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      initArrange();
      initConditionalFields();
    });
  } else {
    initArrange();
    initConditionalFields();
  }
})();
