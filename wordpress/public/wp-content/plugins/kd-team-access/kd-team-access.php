<?php
/**
 * Plugin Name: Team access (Kril Digital)
 * Description: Add people to the dashboard as Administrator, Editor or Viewer, and choose exactly which sections each one works in - and, for Editors, which pages they may design in the Site Editor. Enforced on the server, not only in the menu.
 * Version: 1.0.0
 * Author: Kril Digital
 *
 * The same file runs on INU Media and on Welcome Woods (source:
 * studio-qa/access/kd-team-access.php); kd_ta_config() below adapts it to the
 * screens each site has. Modelled on the Alexandra Montessori allocation, fitted
 * to these sites: the Site Editor replaces the visual builder, and every entry
 * point is mapped - a screen, form or request that is not on the map is refused
 * to Editors and Viewers ("fail closed"). Administrators are never limited.
 *
 *   Administrator  everything, and the only one who adds people or changes access.
 *   Editor         changes the ticked sections only; in the Site Editor, only the
 *                  ticked pages. Site-wide decisions (the page list, restoring an
 *                  old version, custom code) stay with administrators.
 *   Viewer         opens the ticked sections and cannot change anything.
 */

defined('ABSPATH') || exit;

const KD_TA_EDITOR   = 'kd_editor';
const KD_TA_VIEWER   = 'kd_viewer';
const KD_TA_SECTIONS = '_kd_ta_sections';
const KD_TA_PAGES    = '_kd_ta_pages';
const KD_TA_SCHEMA   = 1;

/* =========================================================================
 * Configuration: the screens of this site, section by section.
 * ====================================================================== */

function kd_ta_config() {
    static $cfg = null;
    if (null !== $cfg) {
        return $cfg;
    }
    $menu   = defined('WW_WS_MENU') ? WW_WS_MENU : 'ww';
    $is_inu = 'inu-media' === $menu;
    $cat    = $is_inu ? 'inu_cat_' : 'ww_cat_';
    $cfg = array(
        'site'     => $is_inu ? 'INU Media' : 'Welcome Woods',
        'accent'   => $is_inu ? '#C25400' : '#6F4A2E',
        'sections' => array(
            'services'    => array('label' => 'Services', 'hint' => 'The services list and each service page'),
            'portfolio'   => array('label' => 'Portfolio', 'hint' => 'Projects, their pictures and videos'),
            'site_editor' => array('label' => 'Site Editor', 'hint' => 'Design the pages ticked below'),
            'sessions'    => array('label' => 'Saved sessions', 'hint' => 'Earlier versions of the site'),
            'enquiries'   => array('label' => 'Enquiries', 'hint' => 'Messages sent through the site'),
            'seo'         => array('label' => 'SEO', 'hint' => 'Pages, audit, traffic, business details and redirects'),
            'settings'    => array('label' => 'Site Settings', 'hint' => 'Email, WhatsApp and site details'),
            'media'       => array('label' => 'Media Library', 'hint' => 'Pictures and files'),
        ),
        // admin.php?page=... => section
        'pages' => array(
            ($is_inu ? 'inu-services' : 'ww-services')   => 'services',
            ($is_inu ? 'inu-portfolio' : 'ww-portfolio') => 'portfolio',
            'ww-studio'    => 'site_editor',
            'ww-canvas'    => 'site_editor',
            'ww-page'      => 'site_editor',
            'ww-sessions'  => 'sessions',
            'ww-enquiries' => 'enquiries',
            'ww-enquiry'   => 'enquiries',
            'ww-seo'       => 'seo',
            'ww-settings'  => 'settings',
            $menu          => 'settings',
        ),
        // Where each section opens (for the menu, the landing page and the dashboard).
        'urls' => array(
            'services'    => 'admin.php?page=' . ($is_inu ? 'inu-services' : 'ww-services'),
            'portfolio'   => 'admin.php?page=' . ($is_inu ? 'inu-portfolio' : 'ww-portfolio'),
            'site_editor' => 'admin.php?page=ww-studio',
            'sessions'    => 'admin.php?page=ww-sessions',
            'enquiries'   => 'admin.php?page=ww-enquiries',
            'seo'         => 'admin.php?page=ww-seo',
            'settings'    => 'admin.php?page=ww-settings',
            'media'       => 'upload.php',
        ),
        // Top-level menu slugs per section (what stays in an Editor's sidebar).
        'menus' => array(
            'services'    => array($is_inu ? 'inu-services' : 'ww-services'),
            'portfolio'   => array($is_inu ? 'inu-portfolio' : 'ww-portfolio'),
            'site_editor' => array('ww-studio'),
            'sessions'    => array($menu),
            'enquiries'   => array('ww-enquiries'),
            'seo'         => array('ww-seo'),
            'settings'    => array($menu),
            'media'       => array('upload.php'),
        ),
        // admin-post.php actions: section, and whether it changes anything.
        // 'admin' = administrators only, whatever is ticked.
        'posts' => array(
            $cat . 'save_item'        => array('catalog', true),
            $cat . 'save_list'        => array('catalog', true),
            $cat . 'delete'           => array('catalog', true),
            $cat . 'reset'            => array('catalog', true),
            'ww_ws_save_enquiry'      => array('enquiries', true),
            'ww_ws_send_reply'        => array('enquiries', true),
            'ww_ws_save_seo'          => array('seo', true),
            // INU Media SEO (inu-media-seo): pages, business and redirects are the
            // SEO section's; connections hold keys, so they are administrators'.
            'inu_seo_save_page'       => array('seo', true),
            'inu_seo_save_business'   => array('seo', true),
            'inu_seo_redirect'        => array('seo', true),
            'inu_seo_404'             => array('seo', true),
            'inu_seo_save_settings'   => array('admin', true),
            'inu_seo_gsc_disconnect'  => array('admin', true),
            // Welcome Woods SEO (welcome-woods-seo): the same split.
            'wwseo_save_page'         => array('seo', true),
            'wwseo_save_business'     => array('seo', true),
            'wwseo_redirect'          => array('seo', true),
            'wwseo_404'               => array('seo', true),
            'wwseo_save_settings'     => array('admin', true),
            'wwseo_gsc_disconnect'    => array('admin', true),
            'ww_ws_save_settings'     => array('settings', true),
            'ww_ws_test_email'        => array('settings', true),
            'ww_ws_gmail_preset'      => array('settings', true),
            'ww_ws_wa_check'          => array('settings', true),
            'ww_ws_wa_test'           => array('settings', true),
            'ww_ws_content_history'   => array('site_editor', true),
            'ww_ws_visibility'        => array('admin', true),
            'ww_ws_add_page'          => array('admin', true),
            'ww_ws_history'           => array('admin', true),
            'ww_ws_save_css'          => array('admin', true),
            'ww_ws_css_history'       => array('admin', true),
            'ww_ws_2fa_enable'        => array('self', true),
            'ww_ws_2fa_disable'       => array('self', true),
            'ww_ws_2fa_recovery'      => array('self', true),
            'ww_ws_2fa_disable_other' => array('admin', true),
        ),
        // admin-ajax.php actions.
        'ajax' => array(
            'ww_studio_save'       => array('site_editor', true),
            'ww_studio_publish'    => array('site_editor', true),
            'ww_studio_discard'    => array('site_editor', true),
            'ww_studio_nonce'      => array('site_editor', false),
            'rest_nonce'           => array('site_editor', false),
            'ww_studio_restore'    => array('admin', true),
            'ww_studio_page_add'   => array('admin', true),
            'ww_studio_page_update' => array('admin', true),
            'ww_studio_page_delete' => array('admin', true),
            'ww_session_save'      => array('sessions', true),
            'ww_session_rename'    => array('sessions', true),
            'ww_session_delete'    => array('admin', true),
            'ww_session_restore'   => array('admin', true),
            'ww_ws_arrange'        => array('admin', true),
            'ww_ws_save_content'   => array('site_editor', true),
            'inu_seo_audit'        => array('seo', true),
            'inu_seo_psi'          => array('seo', true),
            'wwseo_audit'          => array('seo', true),
            'wwseo_psi'            => array('seo', true),
            // WordPress's own, as the media library and the dashboard use them.
            'heartbeat'            => array('any', false),
            'logged-in'            => array('any', false),
            'generate-password'    => array('any', false),
            'dismiss-wp-pointer'   => array('any', false),
            'closed-postboxes'     => array('any', false),
            'meta-box-order'       => array('any', false),
            'wp-compression-test'  => array('any', false),
            'query-attachments'    => array('media_or_editor', false),
            'get-attachment'       => array('media_or_editor', false),
            'save-attachment'      => array('media_or_editor', true),
            'save-attachment-compat' => array('media_or_editor', true),
            'send-attachment-to-editor' => array('media_or_editor', false),
            'image-editor'         => array('media_or_editor', true),
            'imgedit-preview'      => array('media_or_editor', false),
            'crop-image'           => array('media_or_editor', true),
            'upload-attachment'    => array('media_or_editor', true),
            'delete-post'          => array('media', true),
            'trash-post'           => array('media', true),
        ),
        // Core admin screens (file names) allowed besides admin.php?page=.
        'core' => array(
            'index.php'        => 'any',
            'profile.php'      => 'any',
            'upload.php'       => 'media_or_editor',
            'media-new.php'    => 'media_or_editor_write',
            'async-upload.php' => 'media_or_editor_write',
            'post.php'         => 'media_attachment',
            'admin-post.php'   => 'mapped',
            'admin-ajax.php'   => 'mapped',
            'admin.php'        => 'mapped',
        ),
        // Site Editor keys "w:<id>" name their page by the id's first word.
        'w_routes' => $is_inu
            ? array('home' => '/', 'about' => '/about', 'services' => '/services', 'portfolio' => '/portfolio', 'talk' => '/lets-talk', 'contact' => '/lets-talk', 'privacy' => '/privacy')
            : array('home' => '/', 'about' => '/about', 'services' => '/services', 'projects' => '/projects', 'contact' => '/contact', 'privacy' => '/privacy'),
        'aliases' => $is_inu ? array('/contact' => '/lets-talk') : array(),
    );
    return $cfg;
}

/* =========================================================================
 * Roles
 * ====================================================================== */

add_action('init', function () {
    if ((int) get_option('kd_ta_schema', 0) >= KD_TA_SCHEMA) {
        return;
    }
    // Enough to open the dashboard and the workspace screens; everything else
    // (what they may actually do there) is decided per request below.
    $base = array('read' => true, 'ww_manage_site' => true, 'ww_review_enquiries' => true, 'upload_files' => true);
    remove_role(KD_TA_EDITOR);
    remove_role(KD_TA_VIEWER);
    add_role(KD_TA_EDITOR, 'Editor', $base + array('ww_reply_enquiries' => true));
    add_role(KD_TA_VIEWER, 'Viewer', $base);
    update_option('kd_ta_schema', KD_TA_SCHEMA, false);
}, 1);

/** Only these three are offered wherever a role is chosen. WordPress prints the
    list in reverse, so this order shows Viewer first. */
add_filter('editable_roles', function ($roles) {
    $out = array();
    foreach (array('administrator', KD_TA_EDITOR, KD_TA_VIEWER) as $r) {
        if (isset($roles[$r])) {
            $out[$r] = $roles[$r];
        }
    }
    return $out ?: $roles;
});

// A new person starts with the least access: Add User opens on Viewer.
add_filter('pre_option_default_role', function () {
    return KD_TA_VIEWER;
});

/* =========================================================================
 * Who may do what
 * ====================================================================== */

function kd_ta_user($user = null) {
    if ($user instanceof WP_User) {
        return $user;
    }
    return is_numeric($user) ? get_userdata((int) $user) : wp_get_current_user();
}

/** Editors and Viewers. Administrators (and anyone with manage_options) are never limited. */
function kd_ta_is_limited($user = null) {
    $user = kd_ta_user($user);
    if (!$user || !$user->exists()) {
        return false;
    }
    $roles = (array) $user->roles;
    if (in_array('administrator', $roles, true) || user_can($user, 'manage_options')) {
        return false;
    }
    return in_array(KD_TA_EDITOR, $roles, true) || in_array(KD_TA_VIEWER, $roles, true);
}

function kd_ta_is_viewer($user = null) {
    $user = kd_ta_user($user);
    return $user && in_array(KD_TA_VIEWER, (array) $user->roles, true) && kd_ta_is_limited($user);
}

/** Sections ticked for this person. Nothing saved = nothing (access is always given on purpose). */
function kd_ta_sections($user = null) {
    $user = kd_ta_user($user);
    if (!$user || !$user->exists()) {
        return array();
    }
    if (!kd_ta_is_limited($user)) {
        return array_keys(kd_ta_config()['sections']);
    }
    $saved = get_user_meta($user->ID, KD_TA_SECTIONS, true);
    $saved = is_array($saved) ? $saved : array();
    $valid = array_keys(kd_ta_config()['sections']);
    if (kd_ta_is_viewer($user)) {
        $valid = array_diff($valid, array('site_editor')); // the Site Editor only writes
    }
    return array_values(array_intersect($valid, $saved));
}

function kd_ta_can($section, $user = null) {
    return in_array($section, kd_ta_sections($user), true);
}

/** Every page the Site Editor knows, route => label. */
function kd_ta_site_pages() {
    $out = array();
    if (function_exists('ww_ws_pages')) {
        foreach (ww_ws_pages() as $p) {
            $out[(string) $p['route']] = (string) $p['label'];
        }
    }
    return $out;
}

/** Pages an Editor may design. Administrators: all. */
function kd_ta_pages($user = null) {
    $user = kd_ta_user($user);
    if (!kd_ta_is_limited($user)) {
        return array_keys(kd_ta_site_pages());
    }
    if (!kd_ta_can('site_editor', $user)) {
        return array();
    }
    $saved = get_user_meta($user->ID, KD_TA_PAGES, true);
    return array_values(array_intersect(array_keys(kd_ta_site_pages()), is_array($saved) ? $saved : array()));
}

function kd_ta_all_pages($user = null) {
    return !array_diff(array_keys(kd_ta_site_pages()), kd_ta_pages($user));
}

function kd_ta_normal_route($route) {
    $route = '/' . trim((string) $route, '/');
    $aliases = kd_ta_config()['aliases'];
    return $aliases[$route] ?? $route;
}

/** May this person change this route? '/projects/x' is part of '/projects'. '*' = site-wide. */
function kd_ta_can_route($route, $user = null) {
    if ('*' === $route) {
        return kd_ta_all_pages($user);
    }
    $route = kd_ta_normal_route($route);
    foreach (kd_ta_pages($user) as $allowed) {
        $allowed = kd_ta_normal_route($allowed);
        if ($route === $allowed || ('/' !== $allowed && 0 === strpos($route, $allowed . '/'))) {
            return true;
        }
    }
    return false;
}

/** Can the rule from the config map be met by this person, for this kind of request? */
function kd_ta_rule_ok($rule, $writes, $user = null) {
    if (!kd_ta_is_limited($user)) {
        return true;
    }
    if ($writes && kd_ta_is_viewer($user) && 'self' !== $rule) {
        return false;
    }
    switch ($rule) {
        case 'any':
        case 'self':
            return true;
        case 'admin':
            return false;
        case 'catalog':
            $which = isset($_REQUEST['which']) ? sanitize_key(wp_unslash($_REQUEST['which'])) : '';
            return kd_ta_can('services' === $which ? 'services' : 'portfolio', $user);
        case 'media_or_editor':
            return kd_ta_can('media', $user) || kd_ta_can('site_editor', $user);
        case 'media_or_editor_write':
            return !kd_ta_is_viewer($user) && (kd_ta_can('media', $user) || kd_ta_can('site_editor', $user));
        default:
            return kd_ta_can($rule, $user);
    }
}

function kd_ta_refuse($message) {
    if (wp_doing_ajax()) {
        wp_send_json_error(array('message' => $message), 403);
    }
    wp_die(esc_html($message), esc_html__('Not part of your access'), array('response' => 403, 'back_link' => true));
}

/* =========================================================================
 * Enforcement - the real gate. Runs before any screen or handler.
 * ====================================================================== */

add_action('admin_init', 'kd_ta_guard_admin', 0);
function kd_ta_guard_admin() {
    if (!kd_ta_is_limited()) {
        return;
    }
    global $pagenow;
    $cfg  = kd_ta_config();
    $file = basename((string) $pagenow);

    if (!isset($cfg['core'][$file])) {
        kd_ta_refuse(__('This part of the dashboard is not part of your access.'));
    }
    $rule = $cfg['core'][$file];

    if ('admin.php' === $file) {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        $sec  = $cfg['pages'][$page] ?? null;
        if (!$sec || !kd_ta_can($sec)) {
            kd_ta_refuse(__('This section has not been given to your account. Ask an administrator.'));
        }
        return;
    }
    if ('admin-post.php' === $file || 'admin-ajax.php' === $file) {
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
        $map    = 'admin-post.php' === $file ? $cfg['posts'] : $cfg['ajax'];
        if (!isset($map[$action])) {
            kd_ta_refuse(__('That action is not part of your access.'));
        }
        list($rule, $writes) = $map[$action];
        if (!kd_ta_rule_ok($rule, $writes)) {
            kd_ta_refuse(kd_ta_is_viewer() && $writes
                ? __('Your account can view this section but not change it.')
                : __('That is not part of your access. Ask an administrator.'));
        }
        return;
    }
    if ('media_attachment' === $rule) {
        $post = isset($_REQUEST['post']) ? get_post((int) $_REQUEST['post']) : null;
        if (!$post || 'attachment' !== $post->post_type || !kd_ta_rule_ok('media', 'POST' === $_SERVER['REQUEST_METHOD'])) {
            kd_ta_refuse(__('This part of the dashboard is not part of your access.'));
        }
        return;
    }
    if ('index.php' === $file) {
        wp_safe_redirect(kd_ta_landing());
        exit;
    }
    if (!kd_ta_rule_ok($rule, 'POST' === $_SERVER['REQUEST_METHOD'] && 'profile.php' !== $file)) {
        kd_ta_refuse(__('This part of the dashboard is not part of your access.'));
    }
}

// Uploads, however they arrive.
add_filter('wp_handle_upload_prefilter', function ($file) {
    if (kd_ta_is_limited() && !kd_ta_rule_ok('media_or_editor_write', true)) {
        $file['error'] = __('Your account cannot add files.');
    }
    return $file;
}, 5);

// REST: reading is fine; changing anything is limited to the media library.
add_filter('rest_pre_dispatch', function ($result, $server, $request) {
    if (is_wp_error($result) || !kd_ta_is_limited()) {
        return $result;
    }
    if (in_array($request->get_method(), array('GET', 'HEAD', 'OPTIONS'), true)) {
        return $result;
    }
    $route = (string) $request->get_route();
    if (defined('WW_WS_REST_NS') && 0 === strpos($route, '/' . WW_WS_REST_NS . '/')) {
        return $result; // the site's own public form routes
    }
    if (preg_match('#^/wp/v2/media(/|$)#', $route) && kd_ta_rule_ok('media_or_editor_write', true)) {
        return $result;
    }
    return new WP_Error('kd_ta_denied', __('That is not part of your access.'), array('status' => 403));
}, 5, 3);

// Options, whatever screen they are posted from.
add_action('load-options.php', function () {
    if (kd_ta_is_limited()) {
        kd_ta_refuse(__('This part of the dashboard is not part of your access.'));
    }
});

/* -------------------------------------------------------------------------
 * The Site Editor, page by page
 * ---------------------------------------------------------------------- */

/** The page a Site Editor address belongs to, or '*' for the whole site (header, footer). */
function kd_ta_key_route($key, array $doc) {
    $key = (string) $key;
    if (preg_match('#^[me]:([^>]+)#', $key, $m)) {
        return $m[1];
    }
    if (preg_match('#^w:([A-Za-z0-9_-]+)#', $key, $m)) {
        $map = kd_ta_config()['w_routes'];
        return $map[strtolower($m[1])] ?? '*';
    }
    if (preg_match('#^n:([a-z0-9]{4,16})#', $key, $m)) {
        $block = $doc['blocks'][$m[1]] ?? null;
        return $block && !empty($block['at']) && 0 !== strpos((string) $block['at'], 'n:' . $m[1])
            ? kd_ta_key_route($block['at'], $doc) : '*';
    }
    return '*';
}

/** Routes whose output differs between two documents. */
function kd_ta_changed_routes(array $old, array $new) {
    $routes = array();
    foreach (array('nodes', 'blocks') as $part) {
        $a = isset($old[$part]) && is_array($old[$part]) ? $old[$part] : array();
        $b = isset($new[$part]) && is_array($new[$part]) ? $new[$part] : array();
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
            if (wp_json_encode($a[$k] ?? null) === wp_json_encode($b[$k] ?? null)) {
                continue;
            }
            $key = 'blocks' === $part ? 'n:' . $k : $k;
            $routes[kd_ta_key_route($key, isset($b[$k]) ? $new : $old)] = true;
        }
    }
    return array_keys($routes);
}

function kd_ta_refuse_routes(array $routes) {
    $labels = kd_ta_site_pages();
    $names  = array();
    foreach ($routes as $r) {
        $names[] = '*' === $r ? __('the header and footer (shared by every page)') : ($labels[$r] ?? $r);
    }
    wp_send_json_error(array('message' => sprintf(
        __('Not saved: your account may change only %1$s. This touched %2$s.'),
        implode(', ', array_map(function ($r) { return kd_ta_site_pages()[$r] ?? $r; }, kd_ta_pages())) ?: __('no pages'),
        implode(', ', $names)
    )), 403);
}

function kd_ta_check_doc_change($before, $after) {
    if (!kd_ta_is_limited() || !function_exists('ww_studio_clean_doc')) {
        return;
    }
    $bad = array();
    foreach (kd_ta_changed_routes((array) $before, (array) $after) as $r) {
        if (!kd_ta_can_route($r)) {
            $bad[] = $r;
        }
    }
    if ($bad) {
        kd_ta_refuse_routes($bad);
    }
}

function kd_ta_posted_doc() {
    $raw = isset($_POST['doc']) ? json_decode((string) wp_unslash($_POST['doc']), true) : null;
    return is_array($raw) ? ww_studio_clean_doc($raw) : null;
}

// Before the workspace's own handlers (priority 10).
add_action('wp_ajax_ww_studio_save', function () {
    if (!kd_ta_is_limited() || !function_exists('ww_studio_draft')) {
        return;
    }
    $doc = kd_ta_posted_doc();
    if (null !== $doc) {
        kd_ta_check_doc_change(ww_studio_draft(), $doc);
    }
}, 1);

add_action('wp_ajax_ww_studio_publish', function () {
    if (!kd_ta_is_limited() || !function_exists('ww_studio_live')) {
        return;
    }
    $doc = kd_ta_posted_doc();
    // Publishing makes the whole draft live - it must hold nothing outside their pages.
    kd_ta_check_doc_change(ww_studio_live(), null !== $doc ? $doc : ww_studio_draft());
}, 1);

add_action('wp_ajax_ww_studio_discard', function () {
    if (kd_ta_is_limited() && function_exists('ww_studio_live')) {
        kd_ta_check_doc_change(ww_studio_draft(), ww_studio_live());
    }
}, 1);

// Page content fields ("home.hero.title") belong to a page by their first word.
add_action('wp_ajax_ww_ws_save_content', function () {
    if (!kd_ta_is_limited()) {
        return;
    }
    $field = isset($_POST['field']) ? sanitize_text_field(wp_unslash($_POST['field'])) : '';
    $route = kd_ta_key_route('w:' . $field, array());
    if (!kd_ta_can_route($route)) {
        kd_ta_refuse_routes(array($route));
    }
}, 1);

// The Site Editor shows an Editor only their pages, and opens on the first one.
add_action('admin_footer', function () {
    if (!kd_ta_is_limited() || 'ww-studio' !== (isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '')) {
        return;
    }
    $allowed = kd_ta_pages();
    $js = 'window.wwStudio&&(function(c){var ok=' . wp_json_encode(array_values($allowed)) . ';'
        . 'c.pages=(c.pages||[]).filter(function(p){return ok.some(function(r){return p.route===r||(r!=="/"&&p.route.indexOf(r+"/")===0);});});'
        . 'if(ok.indexOf(c.start)<0&&c.pages[0])c.start=c.pages[0].route;c.kdLimited=true;})(window.wwStudio);';
    wp_add_inline_script('ww-studio', $js, 'before');
    // Adding, renaming and deleting pages is an administrator decision.
    echo '<style>.wws-panel-actions,.wws-row-tools{display:none!important}</style>';
}, 1);

/* =========================================================================
 * What an Editor or Viewer sees
 * ====================================================================== */

function kd_ta_landing($user = null) {
    $cfg = kd_ta_config();
    foreach (kd_ta_sections($user) as $s) {
        if (isset($cfg['urls'][$s])) {
            return admin_url($cfg['urls'][$s]);
        }
    }
    return admin_url('profile.php');
}

add_filter('login_redirect', function ($to, $requested, $user) {
    if ($user instanceof WP_User && kd_ta_is_limited($user)) {
        $req = (string) $requested;
        if ('' === $req || false !== strpos($req, 'wp-admin/index.php') || preg_match('#/wp-admin/?$#', $req)) {
            return kd_ta_landing($user);
        }
    }
    return $to;
}, 20, 3);

// Their sidebar: their sections and their profile. Nothing else.
add_action('admin_menu', function () {
    if (!kd_ta_is_limited()) {
        return;
    }
    global $menu, $submenu;
    $cfg  = kd_ta_config();
    $keep = array('profile.php');
    foreach (kd_ta_sections() as $s) {
        $keep = array_merge($keep, $cfg['menus'][$s] ?? array());
    }
    foreach ((array) $menu as $item) {
        $slug = $item[2] ?? '';
        if ('' !== $slug && 0 !== strpos($slug, 'separator') && !in_array($slug, $keep, true)) {
            remove_menu_page($slug);
        }
    }
    // Inside the site's own menu (Site Settings, Saved sessions ...), only what they have.
    $parent = defined('WW_WS_MENU') ? WW_WS_MENU : '';
    if ($parent && isset($submenu[$parent])) {
        foreach ($submenu[$parent] as $sub) {
            $slug = (string) ($sub[2] ?? '');
            $page = 0 === strpos($slug, 'admin.php?page=') ? substr($slug, 15) : $slug;
            $sec  = $cfg['pages'][$page] ?? ('upload.php' === $slug ? 'media' : null);
            if (!$sec || !kd_ta_can($sec)) {
                remove_submenu_page($parent, $slug);
            }
        }
    }
}, 10000);

add_action('admin_bar_menu', function ($bar) {
    if (!kd_ta_is_limited()) {
        return;
    }
    foreach (array('new-content', 'comments', 'updates', 'site-editor', 'customize') as $node) {
        $bar->remove_node($node);
    }
}, 999);

add_action('admin_notices', function () {
    if (!kd_ta_is_limited()) {
        return;
    }
    $cfg    = kd_ta_config();
    $labels = array_map(function ($s) use ($cfg) { return $cfg['sections'][$s]['label']; }, kd_ta_sections());
    $pages  = kd_ta_can('site_editor') ? array_map(function ($r) { return kd_ta_site_pages()[$r] ?? $r; }, kd_ta_pages()) : array();
    echo '<div class="notice notice-info kd-ta-notice"><p><strong>' . esc_html(kd_ta_is_viewer() ? __('Viewer') : __('Editor')) . '</strong> &middot; '
        . esc_html($labels ? implode(', ', $labels) : __('No sections yet - ask an administrator'))
        . ($pages ? ' &middot; ' . esc_html__('Site Editor pages:') . ' ' . esc_html(implode(', ', $pages)) : '')
        . (kd_ta_is_viewer() ? ' &middot; ' . esc_html__('you can look, not change') : '') . '</p></div>';
});

/* =========================================================================
 * The Add User / Edit User screens
 * ====================================================================== */

add_action('user_new_form', 'kd_ta_user_fields');
add_action('edit_user_profile', 'kd_ta_user_fields');

function kd_ta_user_fields($user = null) {
    if (!current_user_can('promote_users')) {
        return;
    }
    $cfg = kd_ta_config();
    if ($user instanceof WP_User) {
        $sections = (array) get_user_meta($user->ID, KD_TA_SECTIONS, true);
        $pages    = (array) get_user_meta($user->ID, KD_TA_PAGES, true);
    } else {
        $sections = isset($_POST['kd_ta_sections']) ? array_map('sanitize_key', (array) wp_unslash($_POST['kd_ta_sections'])) : array();
        $pages    = isset($_POST['kd_ta_pages']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['kd_ta_pages'])) : array();
    }
    wp_nonce_field('kd_ta_save', 'kd_ta_nonce');
    ?>
    <div id="kd-ta" style="--kd:<?php echo esc_attr($cfg['accent']); ?>">
        <h2><?php esc_html_e('Access'); ?></h2>
        <table class="form-table" role="presentation"><tbody>
        <tr class="kd-ta-sections-row" style="--kd:<?php echo esc_attr($cfg['accent']); ?>"><th scope="row"><?php esc_html_e('Sections'); ?></th><td>
            <p class="kd-ta-lede" data-kd-ta-lede></p>
            <div class="kd-ta-grid">
                <?php foreach ($cfg['sections'] as $key => $s) : $on = in_array($key, $sections, true); ?>
                <label class="kd-ta-choice<?php echo $on ? ' is-on' : ''; ?>" data-kd-ta-section="<?php echo esc_attr($key); ?>">
                    <input type="checkbox" name="kd_ta_sections[]" value="<?php echo esc_attr($key); ?>" <?php checked($on); ?>>
                    <span><b><?php echo esc_html($s['label']); ?></b><small><?php echo esc_html($s['hint']); ?></small></span>
                </label>
                <?php endforeach; ?>
            </div>
            <div class="kd-ta-bar"><span data-kd-ta-count></span><span><button type="button" class="button" data-kd-ta-all>Select all</button> <button type="button" class="button" data-kd-ta-none>Clear</button></span></div>
            <p class="description"><?php esc_html_e('Leaving every section clear keeps the account but gives it nothing to open.'); ?></p>
        </td></tr>
        <tr class="kd-ta-pages-row" style="--kd:<?php echo esc_attr($cfg['accent']); ?>"><th scope="row"><?php esc_html_e('Site Editor pages'); ?></th><td>
            <p class="kd-ta-lede"><?php esc_html_e('The pages this Editor may design. The header and footer are shared by every page, so only someone with all pages can change them.'); ?></p>
            <div class="kd-ta-grid is-pages">
                <?php foreach (kd_ta_site_pages() as $route => $label) : $on = in_array($route, $pages, true); ?>
                <label class="kd-ta-choice<?php echo $on ? ' is-on' : ''; ?>">
                    <input type="checkbox" name="kd_ta_pages[]" value="<?php echo esc_attr($route); ?>" <?php checked($on); ?>>
                    <span><b><?php echo esc_html($label); ?></b><small><?php echo esc_html($route); ?></small></span>
                </label>
                <?php endforeach; ?>
            </div>
        </td></tr>
        </tbody></table>
    </div>
    <style>
        body .kd-ta-lede{margin:0 0 10px;color:#50575e}
        body .kd-ta-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:8px;max-width:980px}
        body .kd-ta-grid.is-pages{grid-template-columns:repeat(auto-fill,minmax(150px,1fr))}
        body .kd-ta-choice{display:flex;align-items:flex-start;gap:10px;padding:10px 12px;border:1px solid #c3c4c7;border-radius:4px;background:#fff;cursor:pointer;transition:border-color .12s,box-shadow .12s}
        body .kd-ta-choice:hover{border-color:var(--kd)}
        body .kd-ta-choice.is-on{border-color:var(--kd);box-shadow:inset 3px 0 0 var(--kd)}
        body .kd-ta-choice input{margin:2px 0 0!important}
        body .kd-ta-choice b{display:block;font-weight:600;line-height:1.3}
        body .kd-ta-choice small{display:block;color:#646970;font-size:12px;line-height:1.35;margin-top:2px}
        body .kd-ta-choice.is-disabled{opacity:.45;cursor:not-allowed}
        body .kd-ta-choice span{display:block;min-width:0}
        body .kd-ta-bar{display:flex;justify-content:space-between;align-items:center;max-width:980px;margin-top:10px;color:#50575e;font-size:12px}
        body.kd-ta-admin .kd-ta-grid,body.kd-ta-admin .kd-ta-bar,body.kd-ta-admin .kd-ta-sections-row .description,body.kd-ta-admin tr.kd-ta-pages-row{display:none}
    </style>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var box = document.getElementById('kd-ta'); if (!box) return;
        var role = document.querySelector('select[name="role"]');
        var lede = box.querySelector('[data-kd-ta-lede]'), count = box.querySelector('[data-kd-ta-count]');
        var secBoxes = [].slice.call(box.querySelectorAll('input[name="kd_ta_sections[]"]'));
        var pagesRow = box.querySelector('.kd-ta-pages-row');
        var editorChoice = box.querySelector('[data-kd-ta-section="site_editor"]');
        var isAdminNow = <?php echo ($user instanceof WP_User && !kd_ta_is_limited($user) && $user->exists()) ? 'true' : 'false'; ?>;
        function sync() {
            var r = role ? role.value : (isAdminNow ? 'administrator' : '');
            var admin = r === 'administrator' || (!role && isAdminNow), viewer = r === '<?php echo esc_js(KD_TA_VIEWER); ?>';
            document.body.classList.toggle('kd-ta-admin', admin);
            lede.textContent = admin ? 'Administrators have every section and every page, and are the only ones who add people.'
                : viewer ? 'A Viewer can open the ticked sections and cannot change anything. (The Site Editor only changes things, so it is not offered to Viewers.)'
                : 'An Editor can change only the ticked sections.';
            var edInput = editorChoice.querySelector('input');
            editorChoice.classList.toggle('is-disabled', viewer); edInput.disabled = viewer;
            var n = 0; secBoxes.forEach(function (b) { b.closest('.kd-ta-choice').classList.toggle('is-on', b.checked); if (b.checked && !b.disabled) n++; });
            box.querySelectorAll('input[name="kd_ta_pages[]"]').forEach(function (b) { b.closest('.kd-ta-choice').classList.toggle('is-on', b.checked); });
            count.textContent = n === 1 ? '1 section' : n + ' sections';
            pagesRow.style.display = (!admin && !viewer && edInput.checked) ? '' : 'none';
        }
        // The rows are moved under the Role field below, out of this box - listen on the page.
        document.addEventListener('change', function (e) { if (e.target.closest && e.target.closest('.kd-ta-sections-row, .kd-ta-pages-row')) sync(); });
        if (role) role.addEventListener('change', sync);
        box.querySelector('[data-kd-ta-all]').addEventListener('click', function () { secBoxes.forEach(function (b) { if (!b.disabled) b.checked = true; }); sync(); });
        box.querySelector('[data-kd-ta-none]').addEventListener('click', function () { secBoxes.forEach(function (b) { b.checked = false; }); sync(); });
        // Sit right under the Role choice so both decisions are made in one place.
        var roleRow = role ? role.closest('tr') : null;
        if (roleRow) {
            var rows = box.querySelectorAll('tbody > tr');
            for (var i = rows.length - 1; i >= 0; i--) roleRow.parentNode.insertBefore(rows[i], roleRow.nextSibling);
            box.querySelector('h2').remove();
        }
        // The website field on Add User has no use here.
        var url = document.getElementById('url'); if (url && url.closest('tr')) url.closest('tr').style.display = 'none';
        sync();
    });
    </script>
    <?php
}

function kd_ta_save_user($user_id) {
    if (!current_user_can('promote_users') || !isset($_POST['kd_ta_nonce'])
        || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['kd_ta_nonce'])), 'kd_ta_save')) {
        return;
    }
    $cfg      = kd_ta_config();
    $sections = array_values(array_intersect(array_keys($cfg['sections']), array_map('sanitize_key', (array) wp_unslash($_POST['kd_ta_sections'] ?? array()))));
    $pages    = array_values(array_intersect(array_keys(kd_ta_site_pages()), array_map('sanitize_text_field', (array) wp_unslash($_POST['kd_ta_pages'] ?? array()))));
    update_user_meta($user_id, KD_TA_SECTIONS, $sections);
    update_user_meta($user_id, KD_TA_PAGES, $pages);
}
add_action('user_register', 'kd_ta_save_user');
add_action('profile_update', 'kd_ta_save_user');

// An Editor or Viewer can never promote themselves: they have no user caps, and
// a profile save that tries to send a role is ignored by WordPress for them.

/* Users list: what each person can open. */
add_filter('manage_users_columns', function ($cols) {
    $cols['kd_ta'] = __('Access');
    return $cols;
});
add_filter('manage_users_custom_column', function ($value, $col, $user_id) {
    if ('kd_ta' !== $col) {
        return $value;
    }
    $user = get_userdata($user_id);
    if (!kd_ta_is_limited($user)) {
        return esc_html__('Everything');
    }
    $cfg    = kd_ta_config();
    $labels = array_map(function ($s) use ($cfg) { return $cfg['sections'][$s]['label']; }, kd_ta_sections($user));
    $two    = '1' === get_user_meta($user_id, 'ww_2fa_enabled', true) ? '' : ' <em style="color:#b32d2e">' . esc_html__('two-step sign-in not set up yet') . '</em>';
    return esc_html($labels ? implode(', ', $labels) : __('Nothing yet')) . $two;
}, 10, 3);

/* =========================================================================
 * A calm dashboard for everyone: the site's own sections, not WordPress's news.
 * ====================================================================== */

add_action('wp_dashboard_setup', function () {
    remove_action('welcome_panel', 'wp_welcome_panel');
    foreach (array('dashboard_quick_press', 'dashboard_primary', 'dashboard_activity', 'dashboard_right_now', 'dashboard_site_health', 'dashboard_php_nag', 'dashboard_browser_nag') as $w) {
        remove_meta_box($w, 'dashboard', 'normal');
        remove_meta_box($w, 'dashboard', 'side');
    }
    wp_add_dashboard_widget('kd_ta_home', kd_ta_config()['site'], 'kd_ta_dashboard_widget');
}, 99);
add_filter('get_user_option_show_welcome_panel', '__return_zero');

function kd_ta_dashboard_widget() {
    $cfg = kd_ta_config();
    echo '<div class="kd-ta-home" style="--kd:' . esc_attr($cfg['accent']) . '">';
    echo '<p style="margin:0 0 12px;color:#50575e">' . esc_html__('Where would you like to go?') . '</p><div class="kd-ta-tiles">';
    foreach (kd_ta_sections() as $s) {
        if (!isset($cfg['urls'][$s])) {
            continue;
        }
        echo '<a href="' . esc_url(admin_url($cfg['urls'][$s])) . '"><b>' . esc_html($cfg['sections'][$s]['label']) . '</b><span>' . esc_html($cfg['sections'][$s]['hint']) . '</span></a>';
    }
    echo '</div>';
    if (kd_ta_can('enquiries') && post_type_exists('ww_enquiry')) {
        $count = wp_count_posts('ww_enquiry');
        $total = 0;
        foreach ((array) $count as $n) {
            $total += (int) $n;
        }
        echo '<p style="margin:14px 0 0">' . esc_html(sprintf(_n('%d enquiry so far.', '%d enquiries so far.', $total), $total)) . ' <a href="' . esc_url(admin_url($cfg['urls']['enquiries'])) . '">' . esc_html__('Open the inbox') . '</a></p>';
    }
    echo '<p style="margin:14px 0 0"><a href="' . esc_url(home_url('/')) . '" target="_blank" rel="noopener">' . esc_html__('View the website') . ' &#8599;</a></p>';
    echo '</div><style>.kd-ta-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:8px}.kd-ta-tiles a{display:block;padding:12px 14px;border:1px solid #dcdcde;border-radius:4px;text-decoration:none;color:#1d2327}.kd-ta-tiles a:hover{border-color:var(--kd);box-shadow:inset 3px 0 0 var(--kd)}.kd-ta-tiles b{display:block}.kd-ta-tiles span{display:block;color:#646970;font-size:12px;margin-top:2px}#kd_ta_home{grid-column:1/-1}</style>';
}

/* WordPress posts, pages and comments are not part of these sites; and the
   Media Library is in the sidebar once, not also inside the site's own menu. */
add_action('admin_menu', function () {
    remove_menu_page('edit.php');
    remove_menu_page('edit.php?post_type=page');
    remove_menu_page('edit-comments.php');
    if (defined('WW_WS_MENU')) {
        remove_submenu_page(WW_WS_MENU, 'upload.php');
    }
}, 999);
add_action('admin_bar_menu', function ($bar) {
    foreach (array('new-post', 'new-page', 'comments', 'wp-logo') as $n) {
        $bar->remove_node($n);
    }
}, 999);
