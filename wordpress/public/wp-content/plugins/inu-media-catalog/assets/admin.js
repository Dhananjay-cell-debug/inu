/* Services & Portfolio screens: dragging, the image picker, adding lines and
   confirming removals. Saving never depends on this file. */
(function ($) {
  'use strict';

  // Drag rows to reorder; the hidden order[] inputs travel with them.
  // (The Portfolio has one list per service; each is sorted on its own.)
  var list = $('[data-inu-sortable]');
  if (list.length && $.fn.sortable) {
    list.sortable({
      handle: '.inu-cat-grip, .inu-cat-thumb, .inu-cat-num',
      placeholder: 'inu-cat-placeholder',
      axis: 'y',
      update: function (e, ui) {
        $(ui.item).parent().children().each(function (i) {
          $(this).find('.inu-cat-num').text(String(i + 1).padStart(2, '0'));
        });
      }
    });
  }

  // "Other…" reveals the box for a service name of the client's own.
  $('[data-inu-other-toggle]').on('change', function () {
    var box = $('[data-inu-other-name]');
    box.prop('hidden', !this.checked);
    if (this.checked) box.find('input').trigger('focus');
  });

  // A pasted YouTube link shows its thumbnail as the project's picture (unless an image was chosen).
  function youtubeId(v) {
    v = $.trim(v || '');
    if (/^[\w-]{11}$/.test(v)) return v;
    var m = v.match(/(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:watch\?(?:[^#]*&)?v=|embed\/|shorts\/|live\/|v\/))([\w-]{11})/i);
    return m ? m[1] : '';
  }
  $('[data-inu-video]').on('input change', function () {
    $(this).toggleClass('is-bad', !!$.trim(this.value) && !youtubeId(this.value));
    $('[data-inu-image]').trigger('inu:refresh');
  });

  var offers = $('[data-inu-offerings]');
  if (offers.length && $.fn.sortable) {
    offers.sortable({ handle: '.inu-cat-grip', axis: 'y', placeholder: 'inu-cat-placeholder' });
  }
  $('[data-inu-add-offering]').on('click', function () {
    var row = offers.children().first().clone();
    row.find("input, textarea").val("");
    if (!row.length) {
      row = $('<li class="inu-cat-offering"><span class="inu-cat-grip" aria-hidden="true">⋮⋮</span><input type="text" name="offer_name[]" maxlength="60" aria-label="Name" placeholder="e.g. Landing pages"><textarea name="offer_line[]" rows="2" maxlength="160" aria-label="Line" placeholder="One line on what it means for the client"></textarea><button type="button" class="inu-cat-remove" data-inu-remove aria-label="Remove">×</button></li>');
    }
    offers.append(row);
    row.find('input').first().trigger('focus');
  });
  offers.on('click', '[data-inu-remove]', function () {
    var row = $(this).closest('li');
    if (offers.children().length > 1) row.remove();
    else row.find("input, textarea").val("");
  });

  // The thumbnail: a chosen image wins; otherwise the YouTube thumbnail (when a link is set); otherwise the original picture.
  $('[data-inu-image]').each(function () {
    var box = $(this), idField = box.find('[data-inu-image-id]'), preview = box.find('[data-inu-image-preview]'),
      reset = box.find('[data-inu-image-original]'), choose = box.find('[data-inu-image-choose]'), state = box.find('[data-inu-image-state]'), frame;
    var art = box.data('art') || '', isProject = box.data('kind') === 'projects';
    function videoId() { return isProject ? youtubeId($('[data-inu-video]').val()) : ''; }
    function show(url) {
      box.toggleClass('is-empty', !url);
      if (url) preview.attr('src', url).prop('hidden', false); else preview.prop('hidden', true).removeAttr('src');
    }
    function refresh() {
      var own = parseInt(idField.val(), 10) > 0, id = videoId();
      if (!own) show(id ? 'https://i.ytimg.com/vi/' + id + '/hqdefault.jpg' : art);
      if (isProject) {
        choose.text(id ? 'Custom thumbnail' : 'Choose image');
        reset.text(id ? 'Use YouTube thumbnail' : 'Use the original');
      }
      reset.prop('hidden', !own);
      state.text(own ? 'Your own image' : id ? 'YouTube thumbnail — automatic' : art ? 'Original picture' : '');
    }
    box.on('inu:refresh', refresh);
    choose.on('click', function () {
      if (!window.wp || !wp.media) return;
      if (!frame) {
        frame = wp.media({ title: 'Choose an image', button: { text: 'Use this image' }, library: { type: 'image' }, multiple: false });
        frame.on('select', function () {
          var a = frame.state().get('selection').first().toJSON();
          var size = (a.sizes && (a.sizes.large || a.sizes.medium_large || a.sizes.full)) || a;
          idField.val(a.id);
          show(size.url);
          refresh();
        });
      }
      frame.open();
    });
    reset.on('click', function () {
      idField.val('0');
      refresh();
    });
    refresh();
  });

  $('form[data-inu-confirm]').on('submit', function (e) {
    if (!window.confirm($(this).data('inu-confirm'))) e.preventDefault();
  });
})(jQuery);
