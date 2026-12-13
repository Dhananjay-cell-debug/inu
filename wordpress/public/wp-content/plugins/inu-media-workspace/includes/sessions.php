<?php
/**
 * Saved sessions - the whole site, as it stood, at every publish.
 *
 * A handover is the moment a site stops being ours to keep tidy. If someone
 * later edits it into a mess, the studio needs one button that puts back the
 * site exactly as it was on a given day - not one page's text, all of it.
 *
 * A session is a snapshot of everything that shapes what a visitor sees:
 *
 *   ww_studio_live     the Site Editor's published design (styles, text,
 *                      inserted sections, new pages' content)
 *   ww_ws_content      text/picture edits made page by page
 *   ww_ws_pages        the page list, menu order, hidden pages
 *   ww_ws_custom_css   Site Settings > Appearance
 *   ww_ws_seo          titles and descriptions
 *   the build          the INU pages themselves (every page and its code),
 *                      stored once per distinct build, so an old session
 *                      shows the site as it was even after the code moved on
 *
 * Deliberately not in it: enquiries (they are records, not design), email and
 * WhatsApp credentials, two-factor secrets. Restoring an old design must never
 * lose a client's message or break delivery.
 *
 * Sessions are made on every Publish (named or not), on "Save current site",
 * automatically when a new build appears, and as an automatic backup right
 * before any restore - so a restore can itself always be undone.
 */

defined('ABSPATH') || exit;

const WW_SESSION_TYPE = 'ww_session';

function ww_sessions_options() {
    return array('ww_studio_live', 'ww_ws_content', 'ww_ws_pages', 'ww_ws_custom_css', 'ww_ws_seo');
}

/** What an option reads as when a session was taken before it existed. */
function ww_sessions_default($option) {
    if ('ww_studio_live' === $option) {
        return array('nodes' => array());
    }
    return 'ww_ws_custom_css' === $option ? '' : array();
}

add_action('init', function () {
    register_post_type(WW_SESSION_TYPE, array(
        'label'           => 'Saved sessions',
        'public'          => false,
        'show_ui'         => false,
        'show_in_rest'    => false,
        'supports'        => array('title', 'author'),
        'capability_type' => 'post',
    ));
});

/* -------------------------------------------------------------------------
 * The build
 * ---------------------------------------------------------------------- */

/*
 * The INU build is seven HTML pages (theme app/) plus the code files they
 * load from the web root (home.css, talk.js, vendor/lenis.min.js ...). A
 * session keeps a copy of exactly those. Pictures and media are not copied:
 * every export carries a content hash in its name and old exports stay on
 * disk, so an older page still finds the pictures it was built with.
 */

function ww_sessions_app_dir() {
    return trailingslashit(get_theme_root()) . 'inu-media-shell/app';
}

/** Kept for callers that ask for "the" app file: Home's page. */
function ww_sessions_app_file() {
    return ww_sessions_app_dir() . '/index.html';
}

function ww_sessions_build_dir($hash = '') {
    $up = wp_upload_dir(null, false);
    return trailingslashit($up['basedir']) . 'ww-sessions/builds' . ($hash ? '/' . $hash : '');
}

function ww_sessions_build_url($hash) {
    $up = wp_upload_dir(null, false);
    return trailingslashit($up['baseurl']) . 'ww-sessions/builds/' . $hash;
}

function ww_sessions_pages_of_build() {
    $files = (array) glob(ww_sessions_app_dir() . '/*.html');
    sort($files);
    return $files;
}

function ww_sessions_current_build_hash() {
    $sums = '';
    foreach (ww_sessions_pages_of_build() as $file) {
        $sums .= basename($file) . sha1_file($file);
    }
    return '' === $sums ? '' : substr(sha1($sums), 0, 16);
}

/** The web-root code files a page loads: `home.css?v=…`, `vendor/lenis.min.js`. */
function ww_sessions_code_files($html) {
    preg_match_all('#(?:href|src)="/?((?:vendor/)?[A-Za-z0-9._-]+\.(?:css|js))(?:\?[^"]*)?"#', $html, $m);
    return array_values(array_unique($m[1]));
}

/** Keep a copy of the build that is serving the site right now, once. */
function ww_sessions_store_build() {
    $hash = ww_sessions_current_build_hash();
    if (!$hash) {
        return '';
    }
    $dir = ww_sessions_build_dir($hash);
    if (is_readable($dir . '/index.html')) {
        return $hash;
    }
    wp_mkdir_p($dir . '/files/vendor');
    foreach (ww_sessions_pages_of_build() as $file) {
        $html = file_get_contents($file);
        foreach (ww_sessions_code_files($html) as $code) {
            $src = trailingslashit(ABSPATH) . $code;
            if (is_readable($src) && !is_readable($dir . '/files/' . $code)) {
                ww_sessions_copy_code($src, $dir . '/files/' . $code, $code);
            }
        }
    }
    // Pages last: a build counts as stored only once index.html is there.
    foreach (ww_sessions_pages_of_build() as $file) {
        if ('index.html' !== basename($file)) {
            copy($file, $dir . '/' . basename($file));
        }
    }
    copy(ww_sessions_app_file(), $dir . '/index.html');
    return $hash;
}

/**
 * Copy one code file into a stored build. A stylesheet's relative url()s
 * (`home-assets/display.woff2`) are made root-relative first: from the build
 * folder they would otherwise point inside it, and the fonts and pictures
 * live in the web root. Root-relative is also exactly right when a build is
 * put back, so the stored copy works in both places.
 */
function ww_sessions_copy_code($src, $dest, $code) {
    if ('.css' !== substr($code, -4)) {
        copy($src, $dest);
        return;
    }
    $dir = trim(dirname($code), './');
    $at  = '/' . ('' === $dir ? '' : $dir . '/');
    // Quoted data: URIs are passed over whole - the url()s inside them are
    // their own business.
    $css = preg_replace_callback('#(["\'])data:(?:(?!\1).)*\1|url\((["\']?)(?![\'"]|https?:|/|data:|\#)#s', function ($m) use ($at) {
        return isset($m[2]) ? 'url(' . $m[2] . $at : $m[0];
    }, file_get_contents($src));
    file_put_contents($dest, $css);
}

/** Put a stored build back in place - pages into the theme, code into the web root. */
function ww_sessions_put_back_build($dir) {
    foreach ((array) glob($dir . '/files/*.*') as $code) {
        copy($code, trailingslashit(ABSPATH) . basename($code));
    }
    foreach ((array) glob($dir . '/files/vendor/*') as $code) {
        wp_mkdir_p(trailingslashit(ABSPATH) . 'vendor');
        copy($code, trailingslashit(ABSPATH) . 'vendor/' . basename($code));
    }
    foreach ((array) glob($dir . '/*.html') as $page) {
        copy($page, ww_sessions_app_dir() . '/' . basename($page));
    }
}

/** Remove a stored build folder entirely. */
function ww_sessions_remove_build($dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

/** One page of a stored build, pointed at that build's own code files. */
function ww_sessions_build_page($dir, $hash, $page) {
    $file = $dir . '/' . $page;
    if (!is_readable($file)) {
        return null;
    }
    $html = file_get_contents($file);
    $url  = ww_sessions_build_url($hash) . '/files/';
    foreach (ww_sessions_code_files($html) as $code) {
        if (is_readable($dir . '/files/' . $code)) {
            $html = preg_replace('#((?:href|src)=")/?' . preg_quote($code, '#') . '(\?[^"]*)?"#', '${1}' . $url . $code . '"', $html);
        }
    }
    return $html;
}

/* -------------------------------------------------------------------------
 * Capturing and describing
 * ---------------------------------------------------------------------- */

function ww_sessions_capture() {
    $options = array();
    foreach (ww_sessions_options() as $option) {
        $options[$option] = get_option($option, null);
    }
    return array('options' => $options, 'build' => ww_sessions_store_build());
}

function ww_sessions_latest() {
    $posts = get_posts(array('post_type' => WW_SESSION_TYPE, 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'date ID', 'order' => 'DESC'));
    return $posts ? $posts[0] : null;
}

function ww_sessions_snapshot($post_id) {
    $snap = get_post_meta($post_id, '_ww_snapshot', true);
    return is_array($snap) ? $snap : null;
}

function ww_sessions_same($a, $b) {
    return wp_json_encode($a) === wp_json_encode($b);
}

/** Which page a design key belongs to, as a route (or '*' for everywhere). */
function ww_sessions_route_of($key, $doc, $pages_by_id) {
    for ($guard = 0; $guard < 20 && is_string($key); $guard++) {
        if (0 === strpos($key, 'm:')) {
            $route = substr($key, 2);
            $cut   = strpos($route, '>');
            return false === $cut ? $route : substr($route, 0, $cut);
        }
        if ('t' === $key || 0 === strpos($key, 't>')) {
            return '*';
        }
        if (0 === strpos($key, 'w:')) {
            $page = strtok(substr($key, 2), '.');
            return 'global' === $page ? '*' : (isset($pages_by_id[$page]) ? $pages_by_id[$page] : '*');
        }
        if (0 === strpos($key, 'n:')) {
            // Follow an inserted element back to whatever it was placed on.
            $id    = substr($key, 2);
            $found = null;
            foreach ((array) ($doc['blocks'] ?? array()) as $bid => $block) {
                $stack = array($block['tree'] ?? array());
                while ($stack) {
                    $node = array_pop($stack);
                    if (($node['id'] ?? '') === $id) {
                        $found = $block['at'] ?? null;
                        break 2;
                    }
                    foreach ((array) ($node['kids'] ?? array()) as $kid) {
                        $stack[] = $kid;
                    }
                }
            }
            $key = $found;
            continue;
        }
        return null;
    }
    return null;
}

/** A plain sentence about what changed between two snapshots, and where. */
function ww_sessions_describe($now, $before) {
    $parts  = array();
    $routes = array();

    $pages_now = (array) ($now['options']['ww_ws_pages'] ?? array());
    $pages_by_id = array();
    $labels = array();
    foreach ($pages_now as $page) {
        $pages_by_id[$page['id']] = $page['route'];
        $labels[$page['route']] = $page['label'];
    }

    // The Site Editor's design.
    $a = (array) ($now['options']['ww_studio_live'] ?? array());
    $b = (array) ($before['options']['ww_studio_live'] ?? array());
    $an = (array) ($a['nodes'] ?? array());
    $bn = (array) ($b['nodes'] ?? array());
    $changed = 0;
    foreach (array_unique(array_merge(array_keys($an), array_keys($bn))) as $key) {
        if (!ww_sessions_same($an[$key] ?? null, $bn[$key] ?? null)) {
            $changed++;
            $routes[] = ww_sessions_route_of($key, isset($an[$key]) ? $a : $b, $pages_by_id);
        }
    }
    $ab = (array) ($a['blocks'] ?? array());
    $bb = (array) ($b['blocks'] ?? array());
    $added   = array_diff(array_keys($ab), array_keys($bb));
    $removed = array_diff(array_keys($bb), array_keys($ab));
    $edited  = 0;
    foreach (array_intersect(array_keys($ab), array_keys($bb)) as $id) {
        if (!ww_sessions_same($ab[$id], $bb[$id])) {
            $edited++;
        }
    }
    foreach ($added as $id)   { $routes[] = ww_sessions_route_of('n:' . $id, $a, $pages_by_id); }
    foreach ($removed as $id) { $routes[] = ww_sessions_route_of('n:' . $id, $b, $pages_by_id); }
    if ($changed) { $parts[] = sprintf(_n('restyled or rewrote %d element', 'restyled or rewrote %d elements', $changed), $changed); }
    if ($added)   { $parts[] = sprintf(_n('added %d section', 'added %d sections', count($added)), count($added)); }
    if ($removed) { $parts[] = sprintf(_n('removed %d added section', 'removed %d added sections', count($removed)), count($removed)); }
    if ($edited)  { $parts[] = sprintf(_n('changed %d added section', 'changed %d added sections', $edited), $edited); }

    // Page-by-page text edits.
    $ac = (array) ($now['options']['ww_ws_content'] ?? array());
    $bc = (array) ($before['options']['ww_ws_content'] ?? array());
    $text = 0;
    foreach (array_unique(array_merge(array_keys($ac), array_keys($bc))) as $key) {
        if (!ww_sessions_same($ac[$key] ?? null, $bc[$key] ?? null)) {
            $text++;
            $routes[] = ww_sessions_route_of('w:' . $key, $a, $pages_by_id);
        }
    }
    if ($text) { $parts[] = sprintf(_n('edited %d text or picture', 'edited %d texts and pictures', $text), $text); }

    // Pages and the menu.
    $pb = array();
    foreach ((array) ($before['options']['ww_ws_pages'] ?? array()) as $page) {
        $pb[$page['id']] = $page;
    }
    $pa = array();
    foreach ($pages_now as $page) {
        $pa[$page['id']] = $page;
    }
    foreach (array_diff_key($pa, $pb) as $page) { $parts[] = 'new page “' . $page['label'] . '”'; $routes[] = $page['route']; }
    foreach (array_diff_key($pb, $pa) as $page) { $parts[] = 'deleted page “' . $page['label'] . '”'; }
    $menu = false;
    foreach (array_intersect_key($pa, $pb) as $id => $page) {
        if (!ww_sessions_same($page, $pb[$id])) {
            $menu = true;
            $routes[] = $page['route'];
        }
    }
    if ($menu || (array_keys($pa) !== array_keys($pb) && !array_diff_key($pa, $pb) && !array_diff_key($pb, $pa))) {
        $parts[] = 'changed pages or the menu';
    }

    if (!ww_sessions_same($now['options']['ww_ws_custom_css'] ?? '', $before['options']['ww_ws_custom_css'] ?? '')) { $parts[] = 'changed the custom CSS'; $routes[] = '*'; }
    if (!ww_sessions_same($now['options']['ww_ws_seo'] ?? array(), $before['options']['ww_ws_seo'] ?? array())) { $parts[] = 'changed SEO'; }
    if (($now['build'] ?? '') !== ($before['build'] ?? '')) { $parts[] = 'new site build'; $routes[] = '*'; }

    $summary = $parts ? ucfirst(implode(', ', $parts)) . '.' : 'No changes since the previous save.';

    $where = array();
    foreach (array_unique(array_filter($routes, 'is_string')) as $route) {
        $where[] = '*' === $route ? 'Every page' : (($labels[$route] ?? ltrim($route, '/')) . ' · ' . $route);
    }
    return array('summary' => $summary, 'pages' => array_slice($where, 0, 6));
}

/* -------------------------------------------------------------------------
 * Making, restoring, deleting
 * ---------------------------------------------------------------------- */

function ww_sessions_kinds() {
    return array(
        'publish' => 'Published',
        'manual'  => 'Named save',
        'build'   => 'New site build',
        'backup'  => 'Automatic backup',
        'restore' => 'Restored',
        'start'   => 'Starting point',
    );
}

function ww_sessions_create($title, $kind, $note = '') {
    $snap   = ww_sessions_capture();
    $prev   = ww_sessions_latest();
    $before = $prev ? ww_sessions_snapshot($prev->ID) : null;
    $desc   = $before ? ww_sessions_describe($snap, $before) : array('summary' => 'The site as it stood when saved sessions began.', 'pages' => array());
    if ('' !== $note) {
        $desc['summary'] = $note;
    }

    $id = wp_insert_post(array(
        'post_type'   => WW_SESSION_TYPE,
        'post_status' => 'publish',
        'post_title'  => '' !== trim($title) ? $title : ww_sessions_kinds()[$kind],
        'post_author' => get_current_user_id(),
    ), true);
    if (is_wp_error($id)) {
        return $id;
    }
    // Post meta is unslashed on the way in; slash it so CSS with a backslash
    // in it survives the round trip intact.
    update_post_meta($id, '_ww_snapshot', wp_slash($snap));
    update_post_meta($id, '_ww_kind', $kind);
    update_post_meta($id, '_ww_summary', wp_slash($desc['summary']));
    update_post_meta($id, '_ww_pages', wp_slash($desc['pages']));
    return $id;
}

/** Put the whole site back to a session. Always takes a backup first. */
function ww_sessions_restore($id) {
    $post = get_post($id);
    $snap = $post && WW_SESSION_TYPE === $post->post_type ? ww_sessions_snapshot($id) : null;
    if (!$snap) {
        return new WP_Error('ww_no_session', 'That saved session no longer exists.');
    }

    ww_sessions_create('Automatic backup before “' . $post->post_title . '”', 'backup', 'The site exactly as it was just before “' . $post->post_title . '” was restored.');

    foreach (ww_sessions_options() as $option) {
        $value = array_key_exists($option, $snap['options']) ? $snap['options'][$option] : null;
        if (null === $value) {
            delete_option($option);
        } else {
            update_option($option, $value, false);
        }
    }
    // The editor opens on the draft - it must open on what was restored.
    $live = $snap['options']['ww_studio_live'] ?? null;
    if (null === $live) {
        delete_option('ww_studio_draft');
    } else {
        update_option('ww_studio_draft', $live, false);
    }

    // The build that session was published with.
    $hash = $snap['build'] ?? '';
    $dir  = $hash ? ww_sessions_build_dir($hash) : '';
    if ($dir && is_readable($dir . '/index.html')) {
        ww_sessions_put_back_build($dir);
    }

    return ww_sessions_create('Restored — ' . $post->post_title, 'restore', 'Restored the whole site from the saved session “' . $post->post_title . '”.');
}

function ww_sessions_delete($id) {
    $post = get_post($id);
    if (!$post || WW_SESSION_TYPE !== $post->post_type) {
        return false;
    }
    wp_delete_post($id, true);

    // A stored build nothing refers to any more is just disk space.
    $used = array(ww_sessions_current_build_hash() => true);
    foreach (get_posts(array('post_type' => WW_SESSION_TYPE, 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids')) as $sid) {
        $snap = ww_sessions_snapshot($sid);
        if (!empty($snap['build'])) {
            $used[$snap['build']] = true;
        }
    }
    foreach ((array) glob(ww_sessions_build_dir() . '/*', GLOB_ONLYDIR) as $dir) {
        if (!isset($used[basename($dir)])) {
            ww_sessions_remove_build($dir);
        }
    }
    return true;
}

/**
 * The first visit makes a starting point; a build that changed since the last
 * session (a new `inu-wordpress-sync.ps1`) gets a session of its own, so code
 * changes are restorable too, not only edits made in WordPress.
 */
function ww_sessions_keep_up() {
    $latest = ww_sessions_latest();
    if (!$latest) {
        ww_sessions_create('Starting point', 'start');
        return;
    }
    $snap = ww_sessions_snapshot($latest->ID);
    $now  = ww_sessions_current_build_hash();
    if ($now && $snap && ($snap['build'] ?? '') !== $now) {
        ww_sessions_create('New site build', 'build');
    }
}

add_action('admin_init', function () {
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if (in_array($page, array('ww-studio', 'ww-sessions'), true) && current_user_can('ww_manage_site')) {
        ww_sessions_keep_up();
    }
});

add_action('ww_studio_published', function ($name) {
    ww_sessions_keep_up();
    ww_sessions_create($name, 'publish');
});

/* -------------------------------------------------------------------------
 * AJAX
 * ---------------------------------------------------------------------- */

function ww_sessions_guard() {
    check_ajax_referer('ww_sessions', 'nonce');
    if (!current_user_can('ww_manage_site')) {
        wp_send_json_error(array('message' => 'You are not allowed to do that.'), 403);
    }
}

add_action('wp_ajax_ww_session_restore', function () {
    ww_sessions_guard();
    $result = ww_sessions_restore(isset($_POST['id']) ? absint($_POST['id']) : 0);
    if (is_wp_error($result)) {
        wp_send_json_error(array('message' => $result->get_error_message()), 404);
    }
    wp_send_json_success(array('redirect' => admin_url('admin.php?page=ww-sessions&restored=1')));
});

add_action('wp_ajax_ww_session_delete', function () {
    ww_sessions_guard();
    ww_sessions_delete(isset($_POST['id']) ? absint($_POST['id']) : 0);
    wp_send_json_success();
});

add_action('wp_ajax_ww_session_save', function () {
    ww_sessions_guard();
    $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
    ww_sessions_keep_up();
    $id = ww_sessions_create($name, 'manual');
    is_wp_error($id) ? wp_send_json_error(array('message' => $id->get_error_message())) : wp_send_json_success();
});

add_action('wp_ajax_ww_session_rename', function () {
    ww_sessions_guard();
    $id   = isset($_POST['id']) ? absint($_POST['id']) : 0;
    $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
    $post = get_post($id);
    if ($post && WW_SESSION_TYPE === $post->post_type && '' !== $name) {
        wp_update_post(array('ID' => $id, 'post_title' => $name));
    }
    wp_send_json_success();
});

/* -------------------------------------------------------------------------
 * Opening a session as the real website
 * ---------------------------------------------------------------------- */

function ww_sessions_preview_id() {
    static $id = null;
    if (null !== $id) {
        return $id;
    }
    $id = 0;
    if (is_admin() || !isset($_GET['ww_session']) || !is_user_logged_in() || !current_user_can('ww_manage_site')) {
        return $id;
    }
    $post = get_post(absint($_GET['ww_session']));
    if ($post && WW_SESSION_TYPE === $post->post_type) {
        $id = $post->ID;
    }
    return $id;
}

add_action('init', function () {
    $id = ww_sessions_preview_id();
    if (!$id) {
        return;
    }
    $snap = ww_sessions_snapshot($id);
    if (!$snap) {
        return;
    }
    // For this one request every option the session holds reads as it was.
    foreach (ww_sessions_options() as $option) {
        $value = array_key_exists($option, $snap['options']) && null !== $snap['options'][$option]
            ? $snap['options'][$option]
            : ww_sessions_default($option);
        add_filter('pre_option_' . $option, function () use ($value) { return $value; }, 99);
    }

    $hash = $snap['build'] ?? '';
    $dir  = $hash ? ww_sessions_build_dir($hash) : '';
    if ($dir && is_readable($dir . '/index.html')) {
        // The theme passes the page it is about to serve; hand back that
        // same page as the stored build had it. A page the build did not
        // have yet (added later) falls through to today's.
        add_filter('ww_shell_app_html', function ($html, $file = '') use ($dir, $hash) {
            $then = ww_sessions_build_page($dir, $hash, basename((string) $file));
            return null === $then ? $html : $then;
        }, 10, 2);
    }

    add_filter('ww_shell_inject', function ($inject) use ($id) {
        $post = get_post($id);
        $data = array(
            'title'   => $post->post_title,
            'when'    => wp_date('j M Y, g:i a', get_post_timestamp($post)),
            'ajax'    => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('ww_sessions'),
            'id'      => $id,
            'back'    => admin_url('admin.php?page=ww-sessions'),
        );
        return $inject . '<meta name="robots" content="noindex"><script id="ww-session-preview">window.__WW_SESSION__=' . wp_json_encode($data) . ';'
            . file_get_contents(WW_WS_DIR . 'assets/session-preview.js') . '</script>';
    });
});

/* -------------------------------------------------------------------------
 * The screen
 * ---------------------------------------------------------------------- */

add_action('admin_menu', function () {
    add_submenu_page(WW_WS_MENU, 'Saved sessions', 'Saved sessions', 'ww_manage_site', 'ww-sessions', 'ww_sessions_render');
}, 11);

function ww_sessions_rows() {
    $rows  = array();
    $kinds = ww_sessions_kinds();
    $posts = get_posts(array('post_type' => WW_SESSION_TYPE, 'post_status' => 'publish', 'numberposts' => 500, 'orderby' => 'date ID', 'order' => 'DESC'));
    foreach ($posts as $i => $post) {
        $user  = get_userdata($post->post_author);
        $kind  = get_post_meta($post->ID, '_ww_kind', true);
        $pages = (array) get_post_meta($post->ID, '_ww_pages', true);
        $first = '/';
        foreach ($pages as $p) {
            if (preg_match('# · (/[A-Za-z0-9/_-]*)$#', $p, $m)) { $first = $m[1]; break; }
        }
        $rows[] = array(
            'id'      => $post->ID,
            'title'   => $post->post_title,
            'time'    => get_post_timestamp($post),
            'when'    => wp_date('j M Y, g:i a', get_post_timestamp($post)),
            'user'    => $user ? $user->display_name : '',
            'role'    => $user && $user->roles ? translate_user_role(ucfirst($user->roles[0])) : '',
            'kind'    => $kinds[$kind] ?? '',
            'pages'   => array_values(array_filter($pages)),
            'summary' => (string) get_post_meta($post->ID, '_ww_summary', true),
            'open'    => add_query_arg('ww_session', $post->ID, home_url('/')) . '#' . $first,
            'latest'  => 0 === $i,
        );
    }
    return $rows;
}

/* The Saved sessions screen is part of the Site Editor, so it wears the same
   dark chrome: no WordPress sidebar, the editor's top bar, the same buttons. */
add_filter('admin_body_class', function ($classes) {
    if (isset($_GET['page']) && 'ww-sessions' === $_GET['page']) {
        $classes .= ' ww-sessions-screen';
    }
    return $classes;
});

add_action('admin_enqueue_scripts', function () {
    if (!isset($_GET['page']) || 'ww-sessions' !== $_GET['page']) {
        return;
    }
    wp_enqueue_style('ww-sessions-fonts', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap', array(), null);
    wp_enqueue_style('ww-sessions', WW_WS_URL . 'assets/sessions.css', array('ww-sessions-fonts'), filemtime(WW_WS_DIR . 'assets/sessions.css'));
});

function ww_sessions_icon($name) {
    $paths = array(
        'back'    => '<path d="M10 3.5L5.5 8l4.5 4.5"/>',
        'history' => '<path d="M5 6.5H10a3 3 0 010 6H7"/><path d="M7 3.5l-3 3 3 3"/>',
        'plus'    => '<path d="M8 3v10M3 8h10"/>',
        'refresh' => '<path d="M13 8a5 5 0 11-1.5-3.5"/><path d="M13 2.5v3h-3"/>',
        'cal'     => '<rect x="2" y="3" width="12" height="11" rx="1.5"/><path d="M2 6.5h12M5 1.5v3M11 1.5v3"/>',
        'search'  => '<circle cx="7" cy="7" r="4.5"/><path d="M10.5 10.5L14 14"/>',
    );
    return '<svg viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round">' . ($paths[$name] ?? '') . '</svg>';
}

function ww_sessions_render() {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('You are not allowed to view this.', 'inu-media'));
    }
    $js     = WW_WS_DIR . 'assets/sessions.js';
    $editor = admin_url('admin.php?page=ww-studio');

    echo '<div class="wwss" id="wwss">';

    // The same top bar as the Site Editor, with this screen's pill lit.
    echo '<header class="wwss-top">';
    echo '<div class="wwss-top-l">';
    echo '<a class="wwss-icon-btn" href="' . esc_url(admin_url('admin.php?page=' . WW_WS_MENU)) . '" title="Back to WordPress">' . ww_sessions_icon('back') . '</a>';
    echo '<span class="wwss-brand">INU Media</span><span class="wwss-divider"></span>';
    echo '<a class="wwss-pill" href="' . esc_url($editor) . '" title="Back to the Site Editor">Site Editor</a>';
    echo '<span class="wwss-pill is-on">' . ww_sessions_icon('history') . '<span>All saved sessions</span></span>';
    echo '</div>';
    echo '<div class="wwss-top-r">';
    echo '<button type="button" class="wwss-icon-btn" title="Refresh" data-refresh>' . ww_sessions_icon('refresh') . '</button>';
    echo '<button type="button" class="wwss-btn" data-save>' . ww_sessions_icon('plus') . '<span>Save current site</span></button>';
    echo '<a class="wwss-primary" href="' . esc_url($editor) . '">Back to editor</a>';
    echo '</div>';
    echo '</header>';

    echo '<main class="wwss-body"><div class="wwss-inner">';
    if (isset($_GET['restored'])) {
        echo '<div class="wwss-notice">The site has been restored. A backup of how it was a moment ago is at the top of the list, in case you want it back.</div>';
    }
    echo '<p class="wwss-eyebrow">Version history</p>';
    echo '<h1 class="wwss-title">All saved sessions</h1>';
    echo '<p class="wwss-lede">Open any save as the real website, then restore it only when you are ready. Every Publish is saved here automatically.</p>';

    echo '<div class="wwss-filters">';
    echo '<label class="wwss-search-box">' . ww_sessions_icon('search') . '<input type="search" placeholder="Search title, page or changes" data-search></label>';
    echo '<label class="wwss-date-box" title="Nearest date">'
       . '<input type="text" placeholder="Nearest date · DD/MM/YYYY" inputmode="numeric" maxlength="10" data-date>'
       . '<button type="button" title="Pick a date" data-cal>' . ww_sessions_icon('cal') . '</button>'
       . '<input type="date" class="wwss-native-date" tabindex="-1" data-native></label>';
    echo '</div>';
    echo '<div class="wwss-meta"><span data-order>Newest changes first</span><span data-count></span></div>';
    echo '<div class="wwss-table" data-table></div>';
    echo '</div></main>';
    echo '</div>';

    echo '<script>window.wwSessions=' . wp_json_encode(array(
        'rows'  => ww_sessions_rows(),
        'ajax'  => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('ww_sessions'),
    )) . ';</script>';
    echo '<script src="' . esc_url(WW_WS_URL . 'assets/sessions.js?ver=' . filemtime($js)) . '"></script>';
}
