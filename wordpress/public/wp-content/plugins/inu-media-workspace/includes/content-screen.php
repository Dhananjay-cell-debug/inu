<?php
/**
 * The page editor.
 *
 * Opening a page from the INU Media directory lists everything on it that
 * can be changed, in the order a visitor scrolls past it: the opening, then the
 * next section, then the next. Each row is one piece of the page and carries a
 * pencil. The pencil opens one small panel over the row - text, or picture -
 * and nothing else on the screen moves.
 *
 * The brief was extreme minimalism, so a row shows only what it says and the
 * pencil. Font, colour, ratio, crop and delete all live inside the panel,
 * because a row full of controls for a heading nobody is editing is exactly the
 * clutter this was meant to avoid.
 */

defined('ABSPATH') || exit;

function ww_ws_render_content_editor($page) {
    $sections = ww_ws_content_for_page($page['id']);

    if (!$sections) {
        // Honest rather than blank: the page exists, the annotations do not yet.
        echo '<div class="ww-panel">';
        echo '<h2 class="ww-h2">Content</h2>';
        echo '<p class="ww-panel-lede">This page has not been opened up for editing yet. '
           . 'Home is done; the rest follow the same pattern.</p>';
        echo '</div>';
        return;
    }

    $edited = ww_ws_content_edited_count($page['id']);

    echo '<div class="ww-content-head">';
    echo '<div>';
    echo '<h2 class="ww-h2">Content</h2>';
    echo '<p class="ww-note">In the order the page reads. Click a pencil to change something.</p>';
    echo '</div>';
    echo '<p class="ww-history">';
    echo ww_ws_content_history_link('undo', 'Undo', ww_ws_content_can_undo(), $page['id']);
    echo ww_ws_content_history_link('redo', 'Redo', ww_ws_content_can_redo(), $page['id']);
    echo '</p>';
    echo '</div>';

    if ($edited > 0) {
        echo '<p class="ww-note ww-content-count">'
           . esc_html(sprintf(
                _n('%d thing changed from the original design.',
                   '%d things changed from the original design.', $edited, 'inu-media'),
                $edited
             ))
           . '</p>';
    }

    $n = 0;
    foreach ($sections as $section) {
        $n++;
        echo '<section class="ww-edit-section">';
        echo '<h3 class="ww-edit-section-title"><span>' . esc_html(str_pad((string) $n, 2, '0', STR_PAD_LEFT)) . '</span>'
           . esc_html($section['label']) . '</h3>';
        echo '<ul class="ww-edit-list">';
        foreach ($section['fields'] as $field) {
            ww_ws_render_content_row($field);
        }
        echo '</ul>';
        echo '</section>';
    }

    ww_ws_render_editor_panel();
}

function ww_ws_content_history_link($direction, $label, $enabled, $page_id) {
    if (!$enabled) {
        return '<span class="ww-quiet is-off">' . esc_html($label) . '</span>';
    }
    $url = wp_nonce_url(
        admin_url('admin-post.php?action=ww_ws_content_history&direction=' . $direction . '&page_id=' . rawurlencode($page_id)),
        'ww_ws_content_history'
    );
    return '<a class="ww-quiet" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
}

/**
 * One editable thing.
 *
 * The row shows what the site currently says - the override when there is one,
 * the component's own copy when there is not - so the screen always reads like
 * the page it describes.
 */
function ww_ws_render_content_row($field) {
    $override = ww_ws_content_override($field['id']);
    $edited   = !empty($override);
    $hidden   = !empty($override['hidden']);
    $current  = ww_ws_content_current($field);

    $classes = 'ww-edit-row';
    if ($edited) { $classes .= ' is-edited'; }
    if ($hidden) { $classes .= ' is-off'; }

    echo '<li class="' . esc_attr($classes) . '" data-ww-field="' . esc_attr($field['id']) . '"'
       . ' data-ww-kind="' . esc_attr($field['kind']) . '"'
       . ' data-ww-default="' . esc_attr($field['default']) . '"'
       . (!empty($field['simple']) ? ' data-ww-simple="1"' : '')
       . ' data-ww-state="' . esc_attr(wp_json_encode($override)) . '">';

    echo '<span class="ww-edit-kind" aria-hidden="true">' . ww_ws_kind_icon($field['kind']) . '</span>';

    echo '<span class="ww-edit-body">';

    if ('image' === $field['kind']) {
        $src = !empty($override['src']) ? $override['src'] : '';
        echo '<span class="ww-edit-thumb">';
        if ($src) {
            echo '<img src="' . esc_url($src) . '" alt="">';
        } else {
            echo '<span class="ww-edit-thumb-empty">As designed</span>';
        }
        echo '</span>';
        echo '<span class="ww-edit-label">' . esc_html(ucfirst($field['name'])) . '</span>';
        if (!empty($override['ratio'])) {
            echo '<span class="ww-edit-meta">' . esc_html(ww_ws_ratios()[$override['ratio']]) . '</span>';
        }
    } else {
        echo '<span class="ww-edit-text">' . esc_html($current !== '' ? $current : '(empty)') . '</span>';
        echo '<span class="ww-edit-label">' . esc_html(ucfirst($field['name'])) . '</span>';
    }

    if ($hidden) {
        echo '<span class="ww-tag">Removed</span>';
    } elseif ($edited) {
        echo '<span class="ww-tag ww-tag-edited">Changed</span>';
    }

    echo '</span>';

    // The pencil. One control per row, and it is the only one.
    echo '<button type="button" class="ww-edit-pen" data-ww-edit'
       . ' aria-label="' . esc_attr('Edit ' . $field['name']) . '">'
       . ww_ws_pencil_icon() . '</button>';

    echo '</li>';
}

/** A quiet mark for what kind of thing the row is. Not a coloured badge. */
function ww_ws_kind_icon($kind) {
    if ('image' === $kind) {
        return '<svg viewBox="0 0 16 16" fill="none" width="14" height="14">'
             . '<rect x="1.5" y="3" width="13" height="10" rx="1.5" stroke="currentColor" stroke-width="1.1"/>'
             . '<circle cx="5.5" cy="6.5" r="1.1" fill="currentColor"/>'
             . '<path d="M2 11l3.2-3 2.4 2.2L11 7l3 3.4" stroke="currentColor" stroke-width="1.1" stroke-linejoin="round"/>'
             . '</svg>';
    }
    if ('link' === $kind) {
        return '<svg viewBox="0 0 16 16" fill="none" width="14" height="14">'
             . '<path d="M6.5 9.5l3-3M7 4.5l1.2-1.2a2.4 2.4 0 013.4 3.4L10.4 7.9M6 8.1L4.8 9.3a2.4 2.4 0 003.4 3.4L9.4 11.5" '
             . 'stroke="currentColor" stroke-width="1.1" stroke-linecap="round"/></svg>';
    }
    return '<svg viewBox="0 0 16 16" fill="none" width="14" height="14">'
         . '<path d="M3 4.2h10M3 8h10M3 11.8h6" stroke="currentColor" stroke-width="1.1" stroke-linecap="round"/></svg>';
}

function ww_ws_pencil_icon() {
    return '<svg viewBox="0 0 18 18" fill="none" width="15" height="15" aria-hidden="true">'
         . '<path d="M12.1 2.6a1.7 1.7 0 012.4 2.4l-8 8L3 14l1-3.5 8.1-7.9z" '
         . 'stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"/></svg>';
}

/* -------------------------------------------------------------------------
 * The panel
 * ---------------------------------------------------------------------- */

/**
 * One panel, reused for every row.
 *
 * Rendered once and moved to whichever row is being edited, rather than one
 * panel per field - forty hidden forms in the page would be forty sets of
 * inputs for the browser to keep, and forty chances for the wrong one to
 * submit.
 */
function ww_ws_render_editor_panel() {
    $fonts   = ww_ws_fonts();
    $ratios  = ww_ws_ratios();
    $palette = ww_ws_colour_swatches();

    echo '<div class="ww-editor" data-ww-editor hidden>';

    echo '<div class="ww-editor-head">';
    echo '<span class="ww-editor-title" data-ww-editor-title></span>';
    echo '<button type="button" class="ww-editor-close" data-ww-editor-close aria-label="Close">&times;</button>';
    echo '</div>';

    /* ---- words ---- */
    echo '<div class="ww-editor-part" data-ww-part="text">';
    echo '<label class="ww-editor-label" for="ww-editor-text">The words</label>';
    echo '<textarea id="ww-editor-text" data-ww-input="text" rows="3"></textarea>';
    echo '</div>';

    /* ---- typeface ---- */
    echo '<div class="ww-editor-part" data-ww-part="text">';
    echo '<span class="ww-editor-label">Typeface</span>';
    echo '<div class="ww-chips" data-ww-input="font">';
    foreach ($fonts as $key => $font) {
        list($label, $stack) = $font;
        echo '<button type="button" class="ww-chip" data-value="' . esc_attr($key) . '"'
           . ('' !== $stack ? ' style="font-family:' . esc_attr($stack) . '"' : '') . '>'
           . esc_html($label) . '</button>';
    }
    echo '</div></div>';

    /* ---- colour ---- */
    echo '<div class="ww-editor-part" data-ww-part="text">';
    echo '<span class="ww-editor-label">Colour</span>';
    echo '<div class="ww-colour">';
    echo '<span class="ww-colour-dot" data-ww-colour-dot></span>';
    echo '<input type="text" data-ww-input="color" placeholder="Leave as designed" maxlength="7" spellcheck="false">';
    echo '</div>';
    echo '<div class="ww-swatches" data-ww-swatches>';
    foreach ($palette as $hex => $name) {
        echo '<button type="button" class="ww-swatch" data-value="' . esc_attr($hex) . '"'
           . ' style="background:' . esc_attr($hex) . '" title="' . esc_attr($name . ' ' . $hex) . '"'
           . ' aria-label="' . esc_attr($name) . '"></button>';
    }
    echo '</div></div>';

    /* ---- picture ---- */
    echo '<div class="ww-editor-part" data-ww-part="image">';
    echo '<span class="ww-editor-label">Picture</span>';

    // The crop stage. Dragging moves the focal point, the buttons zoom - the
    // same two gestures the client already knows from every profile picture
    // they have ever set.
    echo '<div class="ww-crop" data-ww-crop>';
    echo '<div class="ww-crop-stage" data-ww-crop-stage>';
    echo '<img data-ww-crop-img alt="">';
    echo '<span class="ww-crop-empty" data-ww-crop-empty>No picture chosen yet</span>';
    echo '</div>';
    echo '<div class="ww-crop-zoom" data-ww-zoom-group>';
    echo '<button type="button" data-ww-zoom="-" aria-label="Zoom out">&minus;</button>';
    echo '<button type="button" data-ww-zoom="+" aria-label="Zoom in">+</button>';
    echo '</div>';
    echo '</div>';
    echo '<p class="ww-note ww-crop-hint" data-ww-crop-hint>Drag the picture to choose what stays in frame.</p>';
    echo '<p class="ww-note ww-crop-hint" data-ww-simple-hint hidden>'
       . 'This picture is part of a moving scene, so only the picture itself and where it '
       . 'is framed can change here - its shape and zoom are set by the animation.</p>';

    echo '<p class="ww-editor-row">';
    echo '<button type="button" class="ww-btn" data-ww-choose>Choose a picture</button>';
    echo '</p>';

    echo '<div data-ww-shape-group>';
    echo '<span class="ww-editor-label">Shape</span>';
    echo '<div class="ww-chips" data-ww-input="ratio">';
    foreach ($ratios as $value => $label) {
        echo '<button type="button" class="ww-chip" data-value="' . esc_attr($value) . '">'
           . esc_html($label) . '</button>';
    }
    echo '</div>';
    echo '</div>';

    echo '<label class="ww-editor-label" for="ww-editor-alt">Description for screen readers</label>';
    echo '<input type="text" id="ww-editor-alt" data-ww-input="alt" placeholder="What the picture shows">';
    echo '</div>';

    /* ---- the two irreversible-looking things, which are not ---- */
    echo '<div class="ww-editor-foot">';
    echo '<button type="button" class="ww-btn ww-btn-primary" data-ww-save>Save</button>';
    echo '<button type="button" class="ww-quiet" data-ww-reset>Put back as designed</button>';
    echo '<button type="button" class="ww-quiet ww-editor-remove" data-ww-remove>Remove from the page</button>';
    echo '</div>';
    echo '<p class="ww-note" data-ww-editor-note></p>';

    echo '</div>';
}

/* -------------------------------------------------------------------------
 * Saving
 * ---------------------------------------------------------------------- */

add_action('wp_ajax_ww_ws_save_content', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_send_json_error(array('message' => 'Not allowed.'), 403);
    }
    check_ajax_referer('ww_ws_arrange', 'nonce');

    $field_id = isset($_POST['field']) ? sanitize_text_field(wp_unslash($_POST['field'])) : '';
    $field    = ww_ws_content_field($field_id);
    if (!$field) {
        wp_send_json_error(array('message' => 'Unknown field.'), 400);
    }

    if (!empty($_POST['reset'])) {
        ww_ws_content_reset($field_id);
        wp_send_json_success(array(
            'state'   => new stdClass(),
            'current' => $field['default'],
            'canUndo' => ww_ws_content_can_undo(),
        ));
    }

    $values = array(
        'text'       => isset($_POST['text']) ? wp_unslash($_POST['text']) : '',
        'font'       => isset($_POST['font']) ? wp_unslash($_POST['font']) : '',
        'color'      => isset($_POST['color']) ? wp_unslash($_POST['color']) : '',
        'hidden'     => !empty($_POST['hidden']),
        'attachment' => isset($_POST['attachment']) ? (int) $_POST['attachment'] : 0,
        'alt'        => isset($_POST['alt']) ? wp_unslash($_POST['alt']) : '',
        'ratio'      => isset($_POST['ratio']) ? wp_unslash($_POST['ratio']) : '',
        'x'          => isset($_POST['x']) ? wp_unslash($_POST['x']) : '',
        'y'          => isset($_POST['y']) ? wp_unslash($_POST['y']) : '',
        'zoom'       => isset($_POST['zoom']) ? wp_unslash($_POST['zoom']) : '',
    );

    $saved = ww_ws_content_save($field_id, $values);
    if (is_wp_error($saved)) {
        wp_send_json_error(array('message' => $saved->get_error_message()), 400);
    }

    wp_send_json_success(array(
        'state'   => $saved ? $saved : new stdClass(),
        'current' => isset($saved['text']) ? $saved['text'] : $field['default'],
        'canUndo' => ww_ws_content_can_undo(),
    ));
});

add_action('admin_post_ww_ws_content_history', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_content_history');

    $direction = isset($_GET['direction']) && 'redo' === $_GET['direction'] ? 1 : -1;
    ww_ws_content_step($direction);

    $page_id = isset($_GET['page_id']) ? sanitize_key(wp_unslash($_GET['page_id'])) : 'home';
    wp_safe_redirect(admin_url('admin.php?page=ww-page&id=' . $page_id));
    exit;
});
