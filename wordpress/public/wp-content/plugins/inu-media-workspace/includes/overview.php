<?php
/**
 * The INU Media screen - the site presented as its own list of pages.
 *
 * The pages in the order the site's menu shows them, and one more row for
 * everything reachable but unlisted. Two buttons and nothing else at the top:
 * one opens the live site, one opens Site Settings.
 */

defined('ABSPATH') || exit;

function ww_ws_render_overview() {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('You are not allowed to view this.', 'inu-media'));
    }

    $primary = ww_ws_pages_in('primary');
    $other   = ww_ws_pages_in('other');
    $hidden  = count(array_filter($primary, function ($p) { return !$p['visible']; }));

    echo '<div class="wrap ww">';
    echo '<h1 class="ww-title">INU Media</h1>';
    echo '<p class="ww-lede">The sections the site is built from. Open one to work on it.</p>';

    echo '<p class="ww-actions">'
       . '<a class="ww-btn ww-btn-primary" href="' . esc_url(ww_ws_public_base()) . '" target="_blank" rel="noopener">Open the website</a>'
       . '<a class="ww-btn" href="' . esc_url(admin_url('admin.php?page=ww-settings')) . '">Site settings</a>'
       . '</p>';

    echo '<div class="ww-dir">';

    foreach ($primary as $page) {
        ww_ws_render_directory_row($page);
    }

    // The sixth row. It is a door, not a page - so it is drawn as one.
    $other_visible = count(array_filter($other, function ($p) { return $p['visible']; }));
    $url = admin_url('admin.php?page=ww-settings&tab=arrangement#other');
    echo '<div class="ww-row ww-row-other">';
    echo '<a class="ww-row-link" href="' . esc_url($url) . '">';
    echo '<span class="ww-row-name">Other pages</span>';
    echo '<p class="ww-row-lede">'
       . esc_html(sprintf(
            _n('%d page that lives at its own address, kept out of the menu.',
               '%d pages that live at their own address, kept out of the menu.',
               $other_visible, 'inu-media'),
            $other_visible
         ))
       . '</p>';
    echo '</a>';
    echo '<span class="ww-row-aside">Arrange</span>';
    echo '</div>';

    echo '</div>';

    if ($hidden > 0) {
        echo '<p class="ww-footnote">'
           . esc_html(sprintf(
                _n('%d section is hidden from the site. It has not been deleted - restore it in Site settings.',
                   '%d sections are hidden from the site. Nothing has been deleted - restore them in Site settings.',
                   $hidden, 'inu-media'),
                $hidden
             ))
           . '</p>';
    }

    echo '</div>';
}

function ww_ws_render_directory_row($page) {
    $admin_url = admin_url('admin.php?page=ww-page&id=' . $page['id']);
    $classes   = 'ww-row' . ($page['visible'] ? '' : ' is-hidden');

    echo '<div class="' . esc_attr($classes) . '">';
    echo '<a class="ww-row-link" href="' . esc_url($admin_url) . '">';
    echo '<span class="ww-row-name">' . esc_html($page['label']);
    if (!$page['visible']) {
        echo ' <span class="ww-tag">Hidden</span>';
    }
    echo '</span>';
    echo '<p class="ww-row-lede">' . esc_html($page['lede']) . '</p>';
    echo '</a>';
    echo '<a class="ww-row-aside" href="' . esc_url(ww_ws_public_url($page['route'])) . '" target="_blank" rel="noopener">View live</a>';
    echo '</div>';
}

/* -------------------------------------------------------------------------
 * One page
 * ---------------------------------------------------------------------- */

function ww_ws_render_page_screen() {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('You are not allowed to view this.', 'inu-media'));
    }

    $id   = isset($_GET['id']) ? sanitize_key(wp_unslash($_GET['id'])) : '';
    $page = ww_ws_page($id);
    if (!$page) {
        wp_die(esc_html__('Unknown page.', 'inu-media'));
    }

    echo '<div class="wrap ww">';
    echo '<p class="ww-crumb"><a href="' . esc_url(admin_url('admin.php?page=' . WW_WS_MENU)) . '">&larr; INU Media</a></p>';
    echo '<h1 class="ww-title">' . esc_html($page['label']) . '</h1>';
    echo '<p class="ww-lede">' . esc_html($page['lede']) . '</p>';

    echo '<p class="ww-actions">'
       . '<a class="ww-btn ww-btn-primary" href="' . esc_url(ww_ws_public_url($page['route'])) . '" target="_blank" rel="noopener">View this page</a>'
       . '<a class="ww-btn" href="' . esc_url(admin_url('admin.php?page=ww-settings&tab=arrangement')) . '">Arrange</a>'
       . '</p>';

    echo '<dl class="ww-facts">';
    echo '<div><dt>Address on the site</dt><dd><code>' . esc_html($page['route']) . '</code></dd></div>';
    echo '<div><dt>In the menu</dt><dd>' . ('primary' === $page['group'] ? 'Yes' : 'No, reachable at its own address') . '</dd></div>';
    echo '<div><dt>Showing to visitors</dt><dd>' . ($page['visible'] ? 'Yes' : 'No, hidden') . '</dd></div>';
    echo '</dl>';

    // Every word, picture and style on an INU page is edited on the page
    // itself, in the Site Editor - there is no separate field list here.
    echo '<div class="ww-panel">';
    echo '<h2 class="ww-h2">Edit this page</h2>';
    echo '<p class="ww-panel-lede">Opens the Site Editor on ' . esc_html($page['label']) . '. Click anything to select it, double-click text to type, and Publish when it is ready.</p>';
    echo '<p><a class="ww-btn ww-btn-primary" href="' . esc_url(admin_url('admin.php?page=ww-studio&route=' . rawurlencode($page['route']))) . '">Open in the Site Editor</a></p>';
    echo '</div>';

    // The one page that already has working machinery behind it.
    if ('/lets-talk' === $page['route']) {
        $count  = count(ww_ws_query());
        $unread = ww_ws_unread_count();
        echo '<div class="ww-panel">';
        echo '<h2 class="ww-h2">The form on this page</h2>';
        echo '<p class="ww-panel-lede">Let\'s Talk. Every submission is recorded, given its own reference, and answered from the Enquiries inbox.</p>';
        echo '<p class="ww-panel-stat"><strong>' . (int) $count . '</strong> received'
           . ($unread > 0 ? ' &middot; <strong>' . (int) $unread . '</strong> still new' : '')
           . '</p>';
        echo '<p><a class="ww-btn" href="' . esc_url(admin_url('admin.php?page=ww-enquiries')) . '">Open Enquiries</a></p>';
        echo '</div>';
    }

    echo '</div>';
}
