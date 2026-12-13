<?php
/**
 * The SEO screen (wp-admin > SEO), in seven tabs:
 *
 *   Overview     the few numbers that matter, what to fix first, launch readiness
 *   Pages        each page as Google and a shared link show it; keyphrase and
 *                readability analysis on the page's real text
 *   Audit        the crawl audit: errors, warnings, notices, per page; PageSpeed
 *   Performance  Search Console, visitors and enquiries by source, real-user
 *                Core Web Vitals, crawler visits
 *   Business     the facts structured data publishes; listings off the site
 *   Redirects    redirects, and every address that answered 404
 *   Settings     connections, crawler policy, robots.txt, llms.txt, measurement
 *
 * It replaces the workspace's two-box SEO page on the same address
 * (admin.php?page=ww-seo), so the menu entry and kd-team-access's "SEO"
 * section keep working unchanged.
 */

defined('ABSPATH') || exit;

require_once INU_SEO_DIR . 'includes/ui.php';
foreach (array('overview', 'pages', 'audit', 'speed', 'performance', 'business', 'settings') as $screen) {
    require_once INU_SEO_DIR . 'includes/screens/' . $screen . '.php';
}

function inu_seo_tabs() {
    return array('overview' => 'Overview', 'pages' => 'Pages', 'audit' => 'Audit', 'speed' => 'Speed', 'performance' => 'Traffic',
                 'business' => 'Business', 'settings' => 'Settings');
}

function inu_seo_tab() {
    $t = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'overview';
    // Redirects and the 404 log live in Settings now; old links still land there.
    $t = 'redirects' === $t ? 'settings' : $t;
    return isset(inu_seo_tabs()[$t]) ? $t : 'overview';
}

function inu_seo_url($tab = 'overview', array $args = array()) {
    $frag = isset($args['#']) ? '#' . $args['#'] : '';
    unset($args['#']);
    return add_query_arg(array_merge(array('page' => 'ww-seo', 'tab' => $tab), $args), admin_url('admin.php')) . $frag;
}

/** Read-only for a Viewer: kd-team-access refuses their writes on the server; the screen says so up front. */
function inu_seo_can_edit() {
    if (function_exists('kd_ta_rule_ok')) {
        return kd_ta_rule_ok('seo', true);
    }
    return current_user_can('ww_manage_site');
}

/* -------------------------------------------------------------------------
 * Taking over the workspace's SEO page
 * ---------------------------------------------------------------------- */

add_action('admin_menu', function () {
    $hook = get_plugin_page_hookname('ww-seo', '');
    if (has_action($hook, 'ww_ws_render_seo')) {
        remove_action($hook, 'ww_ws_render_seo');
    }
    add_action($hook, 'inu_seo_render');
}, 20);

add_action('admin_enqueue_scripts', function () {
    if ('ww-seo' !== (isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '')) {
        return;
    }
    wp_enqueue_style('inu-seo', INU_SEO_URL . 'assets/seo.css', array(), filemtime(INU_SEO_DIR . 'assets/seo.css'));
    wp_enqueue_script('inu-seo', INU_SEO_URL . 'assets/seo.js', array(), filemtime(INU_SEO_DIR . 'assets/seo.js'), true);
    if (in_array(inu_seo_tab(), array('pages', 'business'), true)) {
        wp_enqueue_media();
    }
    wp_localize_script('inu-seo', 'inuSeo', array(
        'ajax'  => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('inu_seo'),
        'site'  => inu_seo_base(),
        'host'  => (string) wp_parse_url(home_url(), PHP_URL_HOST),
    ));
}, 20);

function inu_seo_render() {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('You are not allowed to view this.', 'inu-media'));
    }
    $tab = inu_seo_tab();
    $audit = get_option('inu_seo_audit');
    $errs = 0;
    if (is_array($audit)) {
        $cat = inu_seo_issue_catalog();
        foreach ($audit['issues'] as $id => $rows) {
            $errs += in_array($cat[$id][0], array('error', 'warning'), true) ? 1 : 0;
        }
    }
    $icons = array('overview' => 'radar', 'pages' => 'layout-grid', 'audit' => 'scan-search', 'speed' => 'gauge', 'performance' => 'activity',
                   'business' => 'building-2', 'settings' => 'settings-2');
    echo '<div class="wrap inu-seo" data-tab="' . esc_attr($tab) . '">';
    echo '<header class="is-head"><h1 class="is-title">SEO<em>found.</em></h1>';
    echo '<p class="is-where"><i class="is-dotlive' . (inu_seo_is_local() ? '' : ' is-on') . '"></i>' . esc_html((string) wp_parse_url(home_url(), PHP_URL_HOST))
       . (inu_seo_is_local() ? ' &middot; local copy' : ' &middot; live') . '</p></header>';
    echo '<nav class="is-tabs" aria-label="SEO sections">';
    foreach (inu_seo_tabs() as $id => $label) {
        echo '<a href="' . esc_url(inu_seo_url($id)) . '"' . ($id === $tab ? ' aria-current="page"' : '') . '>' . inu_seo_icon($icons[$id]) . esc_html($label)
           . ('audit' === $id && $errs ? '<b>' . (int) $errs . '</b>' : '') . '</a>';
    }
    echo '</nav>';

    if (isset($_GET['done'])) {
        $msgs = array('saved' => 'Saved.', 'added' => 'Redirect added.', 'deleted' => 'Removed.', 'connected' => 'Search Console connected.',
                      'disconnected' => 'Search Console disconnected.', 'ignored' => 'Hidden from the list.', 'cleared' => 'List cleared.');
        $done = sanitize_key(wp_unslash($_GET['done']));
        if (isset($msgs[$done])) {
            echo '<p class="is-flash" role="status">' . inu_seo_icon('check') . esc_html($msgs[$done]) . '</p>';
        }
    }
    if (isset($_GET['error'])) {
        echo '<p class="is-flash is-flash-bad" role="alert">' . inu_seo_icon('alert-triangle') . esc_html(wp_unslash($_GET['error'])) . '</p>';
    }
    if (!inu_seo_can_edit()) {
        echo '<p class="is-flash">' . inu_seo_icon('eye') . 'View only</p>';
    }

    echo '<main class="is-body">';
    call_user_func('inu_seo_screen_' . $tab);
    echo '</main></div>';
}

/* -------------------------------------------------------------------------
 * Saving
 * ---------------------------------------------------------------------- */

function inu_seo_guard($action) {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'), '', array('response' => 403));
    }
    check_admin_referer($action);
}

function inu_seo_back($tab, array $args = array()) {
    wp_safe_redirect(inu_seo_url($tab, $args));
    exit;
}

add_action('admin_post_inu_seo_save_page', function () {
    inu_seo_guard('inu_seo_save_page');
    $route = isset($_POST['route']) ? sanitize_text_field(wp_unslash($_POST['route'])) : '';
    $data  = isset($_POST['seo']) ? (array) wp_unslash($_POST['seo']) : array();
    $ok    = inu_seo_page_save($route, $data);
    inu_seo_back('pages', $ok ? array('route' => $route, 'done' => 'saved') : array('error' => 'That page is not one of the site\'s pages.'));
});

add_action('admin_post_inu_seo_save_business', function () {
    inu_seo_guard('inu_seo_save_business');
    $in  = isset($_POST['b']) ? (array) wp_unslash($_POST['b']) : array();
    $out = array();
    foreach (inu_seo_business_defaults() as $k => $default) {
        $v = $in[$k] ?? '';
        if (is_int($default)) {
            $out[$k] = absint($v);
        } elseif (in_array($k, array('phones', 'areas', 'profiles', 'description', 'hours'), true)) {
            $out[$k] = sanitize_textarea_field($v);
        } elseif (in_array($k, array('founder_url', 'maps_url'), true)) {
            $out[$k] = esc_url_raw($v);
        } elseif ('email' === $k) {
            $out[$k] = sanitize_email($v);
        } else {
            $out[$k] = sanitize_text_field($v);
        }
    }
    if (!in_array($out['type'], array_keys(inu_seo_business_types()), true)) {
        $out['type'] = 'ProfessionalService';
    }
    $out['profiles'] = implode("\n", array_filter(array_map('esc_url_raw', inu_seo_lines($out['profiles']))));
    update_option('inu_seo_business', $out, false);

    $listings = array();
    foreach (inu_seo_listing_defs() as $key => $def) {
        $row = isset($_POST['l'][$key]) ? (array) wp_unslash($_POST['l'][$key]) : array();
        $listings[$key] = array('url' => esc_url_raw($row['url'] ?? ''), 'as' => sanitize_text_field($row['as'] ?? ''));
    }
    update_option('inu_seo_listings', $listings, false);
    inu_seo_back('business', array('done' => 'saved'));
});

add_action('admin_post_inu_seo_save_settings', function () {
    inu_seo_guard('inu_seo_save_settings');
    $in  = isset($_POST['s']) ? (array) wp_unslash($_POST['s']) : array();
    $s   = inu_seo_settings();
    // Only what the form shows is changed; anything set elsewhere (robots.txt
    // policy, llms.txt, older verifications) keeps its stored value.
    $out = array(
        'launch_url'       => esc_url_raw(trim((string) ($in['launch_url'] ?? ''))),
        'measure'          => empty($in['measure']) ? 0 : 1,
        'ga4_id'           => strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string) ($in['ga4_id'] ?? ''))),
        'gtm_id'           => strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string) ($in['gtm_id'] ?? ''))),
        'psi_key'          => '' !== trim((string) ($in['psi_key'] ?? '')) ? sanitize_text_field($in['psi_key']) : $s['psi_key'],
    );
    foreach (array('verify_google', 'verify_bing', 'verify_yandex', 'verify_pinterest', 'verify_facebook') as $k) {
        if (!isset($in[$k])) {
            continue;
        }
        $v = trim((string) $in[$k]);
        // People paste the whole <meta> tag; keep only its content.
        if (preg_match('/content=["\']([^"\']+)["\']/', $v, $m)) {
            $v = $m[1];
        }
        $out[$k] = preg_replace('/[^A-Za-z0-9_\-=.]/', '', $v);
    }
    if (!empty($in['psi_key_clear'])) {
        $out['psi_key'] = '';
    }
    // Which pages search engines may list (and the sitemap carries).
    if (isset($in['idx_present'])) {
        $pages = get_option('inu_seo_pages', array());
        $pages = is_array($pages) ? $pages : array();
        foreach (inu_seo_routes() as $route) {
            $pages[$route]['noindex'] = empty($in['idx'][$route]) ? 1 : 0;
        }
        update_option('inu_seo_pages', $pages, false);
    }
    if (preg_match('/^G-[A-Z0-9]{4,}$/', $out['ga4_id']) === 0) {
        $out['ga4_id'] = '';
    }
    if (preg_match('/^GTM-[A-Z0-9]{4,}$/', $out['gtm_id']) === 0) {
        $out['gtm_id'] = '';
    }
    // The Search Console key, when one is pasted.
    $json = trim((string) ($in['gsc_key'] ?? ''));
    if ('' !== $json) {
        $key = json_decode($json, true);
        if (!is_array($key) || empty($key['client_email']) || empty($key['private_key']) || 'service_account' !== ($key['type'] ?? '')) {
            inu_seo_back('settings', array('error' => 'That is not a service-account key. In Google Cloud: IAM > Service accounts > Keys > Add key > JSON.'));
        }
        $out['gsc_key'] = wp_json_encode(array_intersect_key($key, array_flip(array('type', 'project_id', 'private_key_id', 'private_key', 'client_email', 'client_id', 'token_uri'))));
        delete_transient('inu_seo_gsc_token');
    }
    if (isset($in['gsc_property'])) {
        $out['gsc_property'] = sanitize_text_field($in['gsc_property']);
    }
    inu_seo_update_settings($out);
    inu_seo_back('settings', array('done' => '' !== $json ? 'connected' : 'saved'));
});

add_action('admin_post_inu_seo_gsc_disconnect', function () {
    inu_seo_guard('inu_seo_gsc_disconnect');
    inu_seo_update_settings(array('gsc_key' => '', 'gsc_property' => ''));
    delete_transient('inu_seo_gsc_token');
    inu_seo_back('settings', array('done' => 'disconnected'));
});

add_action('admin_post_inu_seo_redirect', function () {
    global $wpdb;
    inu_seo_guard('inu_seo_redirect');
    $do = sanitize_key($_POST['do'] ?? 'add');
    $t  = inu_seo_table('redirects');
    if ('delete' === $do) {
        $wpdb->delete($t, array('id' => absint($_POST['id'] ?? 0)));
        inu_seo_back('settings', array('done' => 'deleted', '#' => 'redirects'));
    }
    $from = trim((string) wp_unslash($_POST['from'] ?? ''));
    $to   = trim((string) wp_unslash($_POST['to'] ?? ''));
    $code = (int) ($_POST['code'] ?? 301);
    // Accept a full old URL as well as a path.
    if (preg_match('#^https?://#i', $from)) {
        $from = (string) wp_parse_url($from, PHP_URL_PATH);
    }
    $from = '/' . trim(sanitize_text_field($from), '/');
    if ('/' !== $from && '*' !== substr($from, -1)) {
        $from = strtolower($from);
    }
    $err = '';
    if ('/' === $from) {
        $err = 'The home page cannot be redirected from here.';
    } elseif (in_array($from, inu_seo_routes(), true)) {
        $err = $from . ' is a live page. Redirecting it would hide it.';
    } elseif (410 !== $code && '' === $to) {
        $err = 'Where should it go?';
    } elseif (410 !== $code && untrailingslashit($to) === untrailingslashit($from)) {
        $err = 'A page cannot redirect to itself.';
    }
    if ($err) {
        inu_seo_back('settings', array('error' => $err, '#' => 'redirects'));
    }
    if (410 !== $code) {
        $to = 0 === strpos($to, '/') ? '/' . ltrim(sanitize_text_field($to), '/') : esc_url_raw($to);
    }
    $wpdb->replace($t, array('source' => substr($from, 0, 190), 'target' => 410 === $code ? '' : $to,
                             'code' => in_array($code, array(301, 302, 307, 308, 410), true) ? $code : 301, 'hits' => 0, 'created' => current_time('mysql')));
    // Once redirected, it is no longer a broken address.
    $wpdb->delete(inu_seo_table('notfound'), array('path' => $from));
    inu_seo_back('settings', array('done' => 'added', '#' => 'redirects'));
});

add_action('admin_post_inu_seo_404', function () {
    global $wpdb;
    inu_seo_guard('inu_seo_404');
    $t  = inu_seo_table('notfound');
    $do = sanitize_key($_POST['do'] ?? '');
    if ('ignore' === $do) {
        $wpdb->update($t, array('ignored' => 1), array('path' => sanitize_text_field(wp_unslash($_POST['path'] ?? ''))));
        inu_seo_back('settings', array('done' => 'ignored', '#' => 'notfound'));
    }
    if ('clear' === $do) {
        $wpdb->query("DELETE FROM $t");
        inu_seo_back('settings', array('done' => 'cleared', '#' => 'notfound'));
    }
    inu_seo_back('settings', array('#' => 'redirects'));
});

/* -------------------------------------------------------------------------
 * Background work the screen asks for
 * ---------------------------------------------------------------------- */

function inu_seo_ajax_guard() {
    if (!current_user_can('ww_manage_site') || !check_ajax_referer('inu_seo', 'nonce', false)) {
        wp_send_json_error(array('message' => 'Your session has expired. Reload the page.'), 403);
    }
}

add_action('wp_ajax_inu_seo_audit', function () {
    inu_seo_ajax_guard();
    @set_time_limit(120);
    $step = 'start' === ($_POST['step'] ?? '') ? null : true;
    if (!$step) {
        $run = inu_seo_audit_start();
        wp_send_json_success(array('done' => false, 'left' => count($run['queue']), 'total' => $run['total']));
    }
    wp_send_json_success(inu_seo_audit_step());
});

add_action('wp_ajax_inu_seo_psi', function () {
    inu_seo_ajax_guard();
    @set_time_limit(150);
    $strategy = 'desktop' === ($_POST['strategy'] ?? '') ? 'desktop' : 'mobile';
    $route = sanitize_text_field(wp_unslash($_POST['route'] ?? '/'));
    if (!in_array($route, inu_seo_routes(), true)) {
        $route = '/';
    }
    $r = inu_seo_psi($route, $strategy);
    if (is_wp_error($r)) {
        wp_send_json_error(array('message' => $r->get_error_message()));
    }
    wp_send_json_success($r);
});

/** The address the world reaches: the live site, or the launch address set in Settings while this is a local copy. */
function inu_seo_public_url() {
    $launch = (string) inu_seo_setting('launch_url');
    if (!inu_seo_is_local()) {
        return trailingslashit(home_url());
    }
    return $launch ? trailingslashit($launch) : 'https://inuxsynapsis.vercel.app/';
}
