<?php
/**
 * Plugin Name: INU Media Workspace
 * Description: The project-owned administration experience for the INU Media site - the Framer-style Site Editor, saved sessions, the enquiry inbox and SEO.
 * Version: 1.0.0
 * Author: Kril Digital
 * Requires PHP: 8.0
 *
 * Where this came from
 * --------------------
 * This is the Welcome Woods workspace (welcome-woods.local), carried over to
 * INU Media on 26 September 2026. The code keeps the shared `ww_` prefix on
 * purpose - read it as "web workspace" - so the two plugins stay diffable:
 * a fix made in one can be carried to the other, and a diff between them
 * shows only what is genuinely INU-specific (brand, fonts, routes, the form,
 * the Assets library). The two sites run on separate WordPress installs, so
 * the shared names never meet.
 *
 * Architecture note
 * -----------------
 * Mentorr Maven splits this work between generic `kit-*` plugins and a thin
 * client workspace. That split depends on `kit-contract-model`, which is
 * generated from a contract we do not have a generator for — its shipped JSON
 * describes Mentorr Maven's content model and nothing else. So this plugin is
 * self-contained: it owns its own storage, capabilities and screens. It keeps
 * the Mentorr Maven *information architecture* (three menus, a page directory,
 * one enquiry inbox, a submission detail screen) and drops the dependency.
 */

defined('ABSPATH') || exit;

define('WW_WS_VERSION', '1.0.0');
define('WW_WS_DIR', plugin_dir_path(__FILE__));
define('WW_WS_URL', plugin_dir_url(__FILE__));
define('WW_WS_MENU', 'inu-media');

require_once WW_WS_DIR . 'includes/brand.php';
require_once WW_WS_DIR . 'includes/pages.php';
require_once WW_WS_DIR . 'includes/forms.php';
require_once WW_WS_DIR . 'includes/submissions.php';
require_once WW_WS_DIR . 'includes/delivery.php';
require_once WW_WS_DIR . 'includes/whatsapp.php';
require_once WW_WS_DIR . 'includes/content.php';
require_once WW_WS_DIR . 'includes/content-screen.php';
require_once WW_WS_DIR . 'includes/studio.php';
require_once WW_WS_DIR . 'includes/sessions.php';
require_once WW_WS_DIR . 'includes/custom-css.php';
require_once WW_WS_DIR . 'includes/two-factor.php';
require_once WW_WS_DIR . 'includes/overview.php';
require_once WW_WS_DIR . 'includes/site-settings.php';
require_once WW_WS_DIR . 'includes/enquiries.php';
require_once WW_WS_DIR . 'includes/submission-screen.php';
require_once WW_WS_DIR . 'includes/intake.php';
require_once WW_WS_DIR . 'includes/seo.php';

/* -------------------------------------------------------------------------
 * Activation — seed the page map once, then never touch it again. After this
 * point the arrangement belongs to the operator, not to the code.
 * ---------------------------------------------------------------------- */

register_activation_hook(__FILE__, function () {
    ww_ws_register_enquiry_post_type();
    ww_ws_seed_pages();
    ww_ws_grant_capabilities();
    flush_rewrite_rules();
});

register_deactivation_hook(__FILE__, function () {
    flush_rewrite_rules();
});

/** Everything the workspace gates on. Administrator gets all of it. */
function ww_ws_capabilities() {
    return array(
        'ww_manage_site',       // rearrange the site, change settings
        'ww_review_enquiries',  // read the inbox
        'ww_reply_enquiries',   // send email / WhatsApp back out
    );
}

function ww_ws_grant_capabilities() {
    $admin = get_role('administrator');
    if (!$admin) {
        return;
    }
    foreach (ww_ws_capabilities() as $cap) {
        $admin->add_cap($cap);
    }
}

// A site that was already active when a capability was added still needs it.
add_action('admin_init', function () {
    if (get_option('ww_ws_caps_version') === WW_WS_VERSION) {
        return;
    }
    ww_ws_grant_capabilities();
    ww_ws_run_migrations();
    update_option('ww_ws_caps_version', WW_WS_VERSION);
});

/**
 * One-time corrections to data already seeded on a running site.
 *
 * The page seed only runs on first activation, so removing an entry from
 * `ww_ws_default_pages()` does not remove it from a site that already stored
 * it. Each migration is keyed so it runs once and never again.
 */
function ww_ws_run_migrations() {
    $done = (array) get_option('ww_ws_migrations', array());

    // Keyed one-time corrections go here, e.g.
    //   if (!in_array('some-fix', $done, true)) { ...; $done[] = 'some-fix'; }

    update_option('ww_ws_migrations', array_values(array_unique($done)), false);
}

/* -------------------------------------------------------------------------
 * The three menus. Nothing else of ours appears in the sidebar.
 * ---------------------------------------------------------------------- */

add_action('admin_menu', function () {
    add_menu_page(
        'INU Media',
        'INU Media',
        'ww_manage_site',
        WW_WS_MENU,
        'ww_ws_render_overview',
        ww_ws_menu_icon(),
        3
    );
    add_submenu_page(WW_WS_MENU, 'The site', 'The site', 'ww_manage_site', WW_WS_MENU, 'ww_ws_render_overview');
    add_submenu_page(WW_WS_MENU, 'Site Editor', 'Site Editor', 'ww_manage_site', 'admin.php?page=ww-studio');
    add_submenu_page(WW_WS_MENU, 'Site Settings', 'Site Settings', 'ww_manage_site', 'ww-settings', 'ww_ws_render_settings');
    add_submenu_page(WW_WS_MENU, 'Media', 'Media', 'upload_files', 'upload.php');

    // Reached from the directory, not from the sidebar.
    add_submenu_page(null, 'Page', 'Page', 'ww_manage_site', 'ww-page', 'ww_ws_render_page_screen');

    $unread = ww_ws_unread_count();
    $title  = 'Enquiries';
    if ($unread > 0) {
        // Fractional position 3.1 sits directly beneath INU Media without
        // colliding with core's reserved integer slots (4 is a separator).
        $title .= ' <span class="update-plugins count-' . (int) $unread . '">'
                . '<span class="plugin-count">' . (int) $unread . '</span></span>';
    }
    add_menu_page('Enquiries', $title, 'ww_review_enquiries', 'ww-enquiries', 'ww_ws_render_enquiries', 'dashicons-email-alt2', 3.1);
    add_submenu_page(null, 'Enquiry', 'Enquiry', 'ww_review_enquiries', 'ww-enquiry', 'ww_ws_render_submission_screen');

    add_menu_page('SEO', 'SEO', 'ww_manage_site', 'ww-seo', 'ww_ws_render_seo', 'dashicons-search', 3.2);
}, 9);

/** Keep INU Media highlighted while inside one of its hidden screens. */
add_filter('parent_file', function ($parent_file) {
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if (in_array($page, array('ww-page', 'ww-settings'), true)) {
        return WW_WS_MENU;
    }
    return $parent_file;
});

add_filter('submenu_file', function ($submenu_file) {
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if ('ww-page' === $page) {
        return WW_WS_MENU;
    }
    return $submenu_file;
});

/* -------------------------------------------------------------------------
 * Assets — only on our own screens. The dashboard belongs to WordPress.
 * ---------------------------------------------------------------------- */

function ww_ws_is_own_screen() {
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    // The Site Editor brings its own chrome (includes/studio.php).
    if ('ww-studio' === $page || 'ww-sessions' === $page) {
        return false;
    }
    return $page === WW_WS_MENU || str_starts_with($page, 'ww-');
}

add_action('admin_enqueue_scripts', function () {
    if (!ww_ws_is_own_screen()) {
        return;
    }
    // Archivo and INU Display are the site's own faces, self-hosted by the
    // build; the admin reads as the same brand rather than as a generic
    // WordPress screen.
    wp_enqueue_style('ww-ws-admin', WW_WS_URL . 'assets/admin.css', array(), filemtime(WW_WS_DIR . 'assets/admin.css'));
    wp_add_inline_style('ww-ws-admin', ww_ws_site_font_faces());
    wp_enqueue_script('ww-ws-admin', WW_WS_URL . 'assets/admin.js', array(), WW_WS_VERSION, true);

    // The page editor is the only screen that needs the media library and
    // the crop stage, so it is the only one that loads them.
    $screen = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if ('ww-page' === $screen) {
        wp_enqueue_style('ww-ws-editor', WW_WS_URL . 'assets/editor.css', array('ww-ws-admin'), WW_WS_VERSION);
        wp_enqueue_media();
        wp_enqueue_script('ww-ws-editor', WW_WS_URL . 'assets/editor.js', array('media-views'), WW_WS_VERSION, true);
    }


    wp_localize_script('ww-ws-admin', 'wwWorkspace', array(
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('ww_ws_arrange'),
    ));
});
