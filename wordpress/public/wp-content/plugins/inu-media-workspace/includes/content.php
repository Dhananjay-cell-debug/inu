<?php
/**
 * The content the studio can edit.
 *
 * Every element in the React source that carries a `data-ww` attribute is one
 * editable field. `generated/content-model.json` is the list of them, produced
 * from the source by `wordpress-tests/extract-content-model.py` - so the admin
 * screen and the site cannot drift apart, and annotating a new element is the
 * only work needed to make it editable.
 *
 * What is stored here is only the *difference* from the site's own copy. A
 * field nobody has touched has no row at all, and the site renders what its
 * component says. That is what keeps the local site and the deployed one
 * identical until somebody deliberately changes something, and it is why
 * "Reset" is simply deleting a row rather than restoring a remembered value.
 *
 * Shape of one override:
 *
 *   "home.intro.title" => array(
 *       'text'   => 'Made quietly.',       // text and link fields
 *       'font'   => 'display',             // display | mark | sans
 *       'color'  => '#553620',
 *       'hidden' => true,                  // "delete" - reversible, always
 *       'src'    => 'http://.../pic.jpg',  // image fields
 *       'alt'    => 'A warm timber stair',
 *       'ratio'  => '16 / 9',
 *       'x'      => 50, 'y' => 32,         // focal point, per cent
 *       'zoom'   => 1.4,
 *   )
 */

defined('ABSPATH') || exit;

const WW_WS_CONTENT_OPTION = 'ww_ws_content';
const WW_WS_CONTENT_HISTORY = 'ww_ws_content_history';

/** The fonts the site is built from. Nothing else may be chosen. */
function ww_ws_fonts() {
    return array(
        ''        => array('Leave as designed', ''),
        'display' => array('INU Display', 'INUDisplay, Archivo, sans-serif'),
        'mark'    => array('INU Brush', 'INUBrush, cursive'),
        'sans'    => array('Archivo', 'Archivo, Arial, sans-serif'),
    );
}

/** The brand palette, offered as swatches beside the colour box. */
function ww_ws_colour_swatches() {
    $palette = ww_ws_palette();
    return array(
        $palette['espresso'] => 'Ink',
        $palette['muted']    => 'Muted',
        $palette['brown']    => 'Orange',
        $palette['gilt']     => 'Ember',
        $palette['cream']    => 'Night',
        $palette['beige']    => 'Line',
        '#FFFFFF'            => 'White',
    );
}

function ww_ws_ratios() {
    return array(
        ''       => 'As it is',
        '16 / 9' => '16:9',
        '4 / 3'  => '4:3',
        '1 / 1'  => '1:1',
        '3 / 4'  => '3:4',
        '9 / 16' => '9:16',
    );
}

/* -------------------------------------------------------------------------
 * The model
 * ---------------------------------------------------------------------- */

function ww_ws_content_model() {
    static $model = null;
    if (null !== $model) {
        return $model;
    }

    $path = WW_WS_DIR . 'generated/content-model.json';
    if (!is_readable($path)) {
        return $model = array('pages' => array(), 'count' => 0);
    }

    $decoded = json_decode(file_get_contents($path), true);
    return $model = is_array($decoded) ? $decoded : array('pages' => array(), 'count' => 0);
}

/** The sections and fields for one page, in the order a visitor scrolls them. */
function ww_ws_content_for_page($page_id) {
    foreach (ww_ws_content_model()['pages'] as $page) {
        if ($page['id'] === $page_id) {
            return $page['sections'];
        }
    }
    return array();
}

function ww_ws_content_field($field_id) {
    foreach (ww_ws_content_model()['pages'] as $page) {
        foreach ($page['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if ($field['id'] === $field_id) {
                    return $field;
                }
            }
        }
    }
    return null;
}

/** How many fields on this page have been changed from the design. */
function ww_ws_content_edited_count($page_id) {
    $overrides = ww_ws_content_overrides();
    $count = 0;
    foreach (ww_ws_content_for_page($page_id) as $section) {
        foreach ($section['fields'] as $field) {
            if (!empty($overrides[$field['id']])) {
                $count++;
            }
        }
    }
    return $count;
}

/* -------------------------------------------------------------------------
 * The overrides
 * ---------------------------------------------------------------------- */

/** Read by the theme and injected into the page as `window.__WW__.content`. */
function ww_ws_content_overrides() {
    $stored = get_option(WW_WS_CONTENT_OPTION, array());
    return is_array($stored) ? $stored : array();
}

function ww_ws_content_override($field_id) {
    $all = ww_ws_content_overrides();
    return isset($all[$field_id]) ? $all[$field_id] : array();
}

/**
 * What the site currently shows for a field - the override if there is one,
 * otherwise the copy that lives in the component.
 */
function ww_ws_content_current($field) {
    $override = ww_ws_content_override($field['id']);
    if (isset($override['text']) && '' !== $override['text']) {
        return $override['text'];
    }
    return $field['default'];
}

/**
 * Save one field.
 *
 * Keys that carry no change are dropped, and a field left with nothing at all
 * is removed outright rather than stored as an empty row - so "has this been
 * edited" stays a question the data can answer by itself.
 */
function ww_ws_content_save($field_id, array $values) {
    $field = ww_ws_content_field($field_id);
    if (!$field) {
        return new WP_Error('ww_unknown_field', 'Unknown field.');
    }

    $clean = array();

    if (isset($values['text'])) {
        $text = sanitize_textarea_field((string) $values['text']);
        // Typing the original copy back in is the same as never having edited it.
        if ('' !== $text && $text !== $field['default']) {
            $clean['text'] = $text;
        }
    }

    if (!empty($values['font']) && array_key_exists($values['font'], ww_ws_fonts())) {
        $clean['font'] = sanitize_key($values['font']);
    }

    if (!empty($values['color'])) {
        $colour = sanitize_hex_color((string) $values['color']);
        if ($colour) {
            $clean['color'] = $colour;
        }
    }

    if (!empty($values['hidden'])) {
        $clean['hidden'] = true;
    }

    if ('image' === $field['kind']) {
        if (!empty($values['attachment'])) {
            $id  = (int) $values['attachment'];
            $src = wp_get_attachment_url($id);
            if ($src) {
                $clean['attachment'] = $id;
                $clean['src']        = $src;
            }
        }
        if (!empty($values['alt'])) {
            $clean['alt'] = sanitize_text_field((string) $values['alt']);
        }
        // A "simple" image is one an animation owns the box or transform of
        // (Hero.jsx's three slides, driving their own GSAP scale) - only the
        // picture and its focal point are this field's to change, never the
        // box shape or a zoom that would collide with the animation's own
        // transform. ww_ws_content_model() is the same generated file the
        // extractor writes the flag into, so this can never drift from what
        // the editor screen shows.
        if (empty($field['simple'])) {
            if (!empty($values['ratio']) && array_key_exists($values['ratio'], ww_ws_ratios())) {
                $clean['ratio'] = $values['ratio'];
            }
            if (isset($values['zoom']) && (float) $values['zoom'] > 1) {
                $clean['zoom'] = min(4, round((float) $values['zoom'], 2));
            }
        }
        // The focal point is a percentage; anything outside 0-100 is a bug
        // upstream, not a value to store.
        foreach (array('x', 'y') as $axis) {
            if (isset($values[$axis]) && '' !== $values[$axis]) {
                $clean[$axis] = max(0, min(100, (float) $values[$axis]));
            }
        }
    }

    $all = ww_ws_content_overrides();
    if ($clean) {
        $all[$field_id] = $clean;
    } else {
        unset($all[$field_id]);
    }

    ww_ws_content_commit($all);
    return $clean;
}

/** Put a field back to the copy the site was designed with. */
function ww_ws_content_reset($field_id) {
    $all = ww_ws_content_overrides();
    unset($all[$field_id]);
    ww_ws_content_commit($all);
}

/**
 * Commit, with the same undo history the page arrangement has.
 *
 * Editing is the one place a client can destroy a page's copy in a couple of
 * clicks, so every save is a step that can be walked back.
 */
function ww_ws_content_commit(array $all) {
    update_option(WW_WS_CONTENT_OPTION, $all, false);

    $history = get_option(WW_WS_CONTENT_HISTORY, null);
    if (!is_array($history) || !isset($history['stack'])) {
        $history = array('stack' => array(array()), 'index' => 0);
    }
    $stack = array_slice($history['stack'], 0, $history['index'] + 1);
    $stack[] = $all;
    if (count($stack) > 40) {
        $stack = array_slice($stack, count($stack) - 40);
    }
    update_option(WW_WS_CONTENT_HISTORY, array(
        'stack' => array_values($stack),
        'index' => count($stack) - 1,
    ), false);
}

function ww_ws_content_history() {
    $history = get_option(WW_WS_CONTENT_HISTORY, null);
    if (!is_array($history) || !isset($history['stack'][0])) {
        $history = array('stack' => array(ww_ws_content_overrides()), 'index' => 0);
    }
    $history['index'] = max(0, min((int) $history['index'], count($history['stack']) - 1));
    return $history;
}

function ww_ws_content_can_undo() {
    return ww_ws_content_history()['index'] > 0;
}

function ww_ws_content_can_redo() {
    $history = ww_ws_content_history();
    return $history['index'] < count($history['stack']) - 1;
}

function ww_ws_content_step($direction) {
    $history = ww_ws_content_history();
    $target  = $history['index'] + ($direction > 0 ? 1 : -1);
    if ($target < 0 || $target > count($history['stack']) - 1) {
        return false;
    }
    $history['index'] = $target;
    update_option(WW_WS_CONTENT_HISTORY, $history, false);
    update_option(WW_WS_CONTENT_OPTION, $history['stack'][$target], false);
    return true;
}
