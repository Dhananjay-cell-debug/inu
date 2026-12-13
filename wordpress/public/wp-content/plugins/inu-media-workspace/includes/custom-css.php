<?php
/**
 * Scoped Custom CSS.
 *
 * The one place in this plugin that is deliberately not a full theme or file
 * editor. A raw PHP or template editor is a way to take the whole site down
 * with a single typo, and reading Alexandra Montessori's own build made the
 * cost of that concrete rather than theoretical. What this offers instead:
 * one plain textarea, sanitised, injected as the content of exactly one
 * `<style>` tag - nothing it holds can become a script, a second tag, or a
 * broken page.
 *
 * Like every other edit in this plugin it is a difference from the design,
 * not a replacement of it: empty by default, and the site renders exactly
 * its own stylesheet until somebody deliberately adds something here.
 */

defined('ABSPATH') || exit;

const WW_WS_CSS_OPTION  = 'ww_ws_custom_css';
const WW_WS_CSS_HISTORY = 'ww_ws_custom_css_history';

function ww_ws_custom_css() {
    $stored = get_option(WW_WS_CSS_OPTION, '');
    return is_string($stored) ? $stored : '';
}

/**
 * `<` and `>` are stripped outright rather than escaped. This textarea has no
 * legitimate reason to contain either - CSS does not use angle brackets - so
 * removing them is simpler than trying to allow some and reject others, and
 * it is what guarantees a stray `</style>` can never close the tag this is
 * injected into and start writing arbitrary markup after it.
 */
function ww_ws_sanitize_css($raw) {
    $css = (string) $raw;
    $css = str_replace(array("\0", '<', '>'), '', $css);
    $css = str_replace("\r\n", "\n", $css);
    if (strlen($css) > 20000) {
        $css = substr($css, 0, 20000);
    }
    return trim($css);
}

function ww_ws_save_custom_css($raw) {
    $clean = ww_ws_sanitize_css($raw);
    update_option(WW_WS_CSS_OPTION, $clean, false);

    $history = get_option(WW_WS_CSS_HISTORY, null);
    if (!is_array($history) || !isset($history['stack'])) {
        $history = array('stack' => array(''), 'index' => 0);
    }
    $stack = array_slice($history['stack'], 0, $history['index'] + 1);
    $stack[] = $clean;
    if (count($stack) > 20) {
        $stack = array_slice($stack, count($stack) - 20);
    }
    update_option(WW_WS_CSS_HISTORY, array(
        'stack' => array_values($stack),
        'index' => count($stack) - 1,
    ), false);

    return $clean;
}

function ww_ws_custom_css_history() {
    $history = get_option(WW_WS_CSS_HISTORY, null);
    if (!is_array($history) || !isset($history['stack'][0])) {
        $history = array('stack' => array(ww_ws_custom_css()), 'index' => 0);
    }
    $history['index'] = max(0, min((int) $history['index'], count($history['stack']) - 1));
    return $history;
}

function ww_ws_custom_css_can_undo() {
    return ww_ws_custom_css_history()['index'] > 0;
}

function ww_ws_custom_css_can_redo() {
    $history = ww_ws_custom_css_history();
    return $history['index'] < count($history['stack']) - 1;
}

function ww_ws_custom_css_step($direction) {
    $history = ww_ws_custom_css_history();
    $target  = $history['index'] + ($direction > 0 ? 1 : -1);
    if ($target < 0 || $target > count($history['stack']) - 1) {
        return false;
    }
    $history['index'] = $target;
    update_option(WW_WS_CSS_HISTORY, $history, false);
    update_option(WW_WS_CSS_OPTION, $history['stack'][$target], false);
    return true;
}

/* -------------------------------------------------------------------------
 * The tab
 * ---------------------------------------------------------------------- */

function ww_ws_css_history_link($direction, $label, $enabled) {
    if (!$enabled) {
        return '<span class="ww-quiet is-off">' . esc_html($label) . '</span>';
    }
    $url = wp_nonce_url(
        admin_url('admin-post.php?action=ww_ws_css_history&direction=' . $direction),
        'ww_ws_css_history'
    );
    return '<a class="ww-quiet" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
}

function ww_ws_render_appearance_tab() {
    echo '<p class="ww-lede">One stylesheet, added on top of the design. Anything typed here reaches '
       . 'the site immediately - there is no separate "publish" step.</p>';

    echo '<p class="ww-history">';
    echo ww_ws_css_history_link('undo', 'Undo', ww_ws_custom_css_can_undo());
    echo ww_ws_css_history_link('redo', 'Redo', ww_ws_custom_css_can_redo());
    echo '</p>';

    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="ww-form">';
    echo '<input type="hidden" name="action" value="ww_ws_save_css">';
    wp_nonce_field('ww_ws_save_css');
    echo '<div class="ww-field">';
    echo '<label for="ww-custom-css">Custom CSS</label>';
    echo '<div class="ww-field-control">';
    echo '<textarea id="ww-custom-css" name="css" rows="16" spellcheck="false" '
       . 'style="font-family:ui-monospace,Consolas,monospace;font-size:13px">'
       . esc_textarea(ww_ws_custom_css()) . '</textarea>';
    echo '<p class="ww-note">Plain CSS only - no <code>&lt;style&gt;</code> tag around it, and no '
       . '<code>&lt;script&gt;</code> of any kind can be added here even by accident.</p>';
    echo '</div></div>';
    echo '<p class="ww-form-actions"><button class="ww-btn ww-btn-primary" type="submit">Save</button></p>';
    echo '</form>';
}

add_action('admin_post_ww_ws_save_css', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_save_css');

    ww_ws_save_custom_css(isset($_POST['css']) ? wp_unslash($_POST['css']) : '');

    wp_safe_redirect(admin_url('admin.php?page=ww-settings&tab=appearance&done=saved'));
    exit;
});

add_action('admin_post_ww_ws_css_history', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_css_history');

    $direction = isset($_GET['direction']) && 'redo' === $_GET['direction'] ? 1 : -1;
    $moved = ww_ws_custom_css_step($direction);

    $done = !$moved ? 'nothing' : ($direction > 0 ? 'redo' : 'undo');
    wp_safe_redirect(admin_url('admin.php?page=ww-settings&tab=appearance&done=' . $done));
    exit;
});
