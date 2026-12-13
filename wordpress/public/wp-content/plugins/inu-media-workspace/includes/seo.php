<?php
/**
 * SEO - the third door.
 *
 * Two things live here, and nothing else until the brief for this screen is
 * settled: the title and description each page should carry, and an honest
 * readout of what is currently stopping the site being found at all.
 *
 * Every INU page is real HTML at its own address, so what is saved here is
 * written into the page on the server (inu-media-shell) and applied again in
 * the browser by the runtime - a search engine and a shared link both read it.
 *
 * SEO copy is kept in its own option rather than on the page record, so
 * rewriting a description does not fill the arrangement undo history with
 * entries that have nothing to do with arrangement.
 */

defined('ABSPATH') || exit;

const WW_WS_SEO_OPTION = 'ww_ws_seo';

function ww_ws_seo_all() {
    $stored = get_option(WW_WS_SEO_OPTION, array());
    return is_array($stored) ? $stored : array();
}

/**
 * What each address should carry, for the pages that have SEO copy - handed
 * to every page by the theme and applied by the runtime (and, where the site
 * is real HTML per page, written into the page on the server as well).
 */
function ww_ws_seo_by_route() {
    $out = array();
    foreach (ww_ws_pages() as $page) {
        $seo = ww_ws_seo_for($page['id']);
        $title = trim((string) $seo['title']);
        $desc  = trim((string) $seo['description']);
        if ('' !== $title || '' !== $desc) {
            $out[$page['route']] = array('title' => $title, 'description' => $desc);
        }
    }
    return $out;
}

function ww_ws_seo_for($page_id) {
    $all = ww_ws_seo_all();
    return wp_parse_args(
        isset($all[$page_id]) ? (array) $all[$page_id] : array(),
        array('title' => '', 'description' => '')
    );
}

function ww_ws_render_seo() {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('You are not allowed to view this.', 'inu-media'));
    }

    echo '<div class="wrap ww ww-seo">';
    echo '<h1 class="ww-title">SEO</h1>';
    echo '<p class="ww-lede">What each page says about itself when it is found, shared, or listed.</p>';

    if (isset($_GET['done']) && 'saved' === $_GET['done']) {
        echo '<p class="ww-flash">Saved.</p>';
    }

    ww_ws_render_seo_state();

    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="ww-form">';
    echo '<input type="hidden" name="action" value="ww_ws_save_seo">';
    wp_nonce_field('ww_ws_save_seo');

    foreach (ww_ws_pages() as $page) {
        $seo = ww_ws_seo_for($page['id']);

        echo '<section class="ww-panel ww-seo-page">';
        echo '<h2 class="ww-h2">' . esc_html($page['label']);
        if (!$page['visible']) {
            echo ' <span class="ww-tag">Hidden</span>';
        }
        echo '</h2>';
        echo '<p class="ww-note"><code>' . esc_html($page['route']) . '</code></p>';

        echo '<div class="ww-field ww-field-stack">';
        echo '<label for="ww-seo-title-' . esc_attr($page['id']) . '">Title</label>';
        echo '<div class="ww-field-control">';
        echo '<input type="text" id="ww-seo-title-' . esc_attr($page['id']) . '" '
           . 'name="seo[' . esc_attr($page['id']) . '][title]" maxlength="70" '
           . 'value="' . esc_attr($seo['title']) . '" '
           . 'placeholder="' . esc_attr($page['label'] . ' - INU Media') . '">';
        echo '<p class="ww-note">Around 60 characters is what a search result shows.</p>';
        echo '</div></div>';

        echo '<div class="ww-field ww-field-stack">';
        echo '<label for="ww-seo-desc-' . esc_attr($page['id']) . '">Description</label>';
        echo '<div class="ww-field-control">';
        echo '<textarea id="ww-seo-desc-' . esc_attr($page['id']) . '" '
           . 'name="seo[' . esc_attr($page['id']) . '][description]" rows="2" maxlength="180" '
           . 'placeholder="' . esc_attr($page['lede']) . '">' . esc_textarea($seo['description']) . '</textarea>';
        echo '<p class="ww-note">Around 155 characters. This is the sentence under the link.</p>';
        echo '</div></div>';

        echo '</section>';
    }

    echo '<p class="ww-form-actions"><button class="ww-btn ww-btn-primary" type="submit">Save</button></p>';
    echo '</form></div>';
}

/**
 * The honest part.
 *
 * Each line is a fact checked at the moment the screen is drawn, not a
 * generic checklist item.
 */
function ww_ws_render_seo_state() {
    $indexable = (int) get_option('blog_public', 1) === 1;
    $file      = ABSPATH . 'robots.txt';
    $file_bars = is_readable($file) && ww_ws_robots_bars_everyone((string) file_get_contents($file));
    $noindex   = ww_ws_home_says_noindex();

    echo '<div class="ww-panel ww-seo-state">';
    echo '<h2 class="ww-h2">Where the site stands</h2>';
    echo '<ul class="ww-checks">';

    echo '<li class="' . ($indexable ? 'is-ok' : 'is-bad') . '">'
       . '<strong>' . ($indexable ? 'WordPress allows search engines' : 'WordPress turns search engines away') . '</strong>'
       . '<span>' . ($indexable
            ? 'WordPress is not blocking indexing.'
            : 'Settings &rarr; Reading has "Discourage search engines" ticked. Nothing here can outrank that.')
       . '</span></li>';

    // Served before WordPress is asked, so the setting above cannot overrule it.
    if ($file_bars) {
        echo '<li class="is-bad"><strong>A robots.txt file turns every search engine away</strong>'
           . '<span>The file <code>robots.txt</code> in the site\'s folder says <code>Disallow: /</code> to every crawler. '
           . 'It is served before WordPress is asked, so the setting above cannot overrule it. Replace it at launch.</span></li>';
    }
    if (true === $noindex) {
        echo '<li class="is-bad"><strong>The pages themselves say "noindex"</strong>'
           . '<span>The home page carries a robots <code>noindex</code> mark (a <code>&lt;meta name="robots"&gt;</code> tag or an '
           . '<code>X-Robots-Tag</code> header from the site\'s build). A search engine that reaches it is told not to list it.</span></li>';
    } elseif (null === $noindex) {
        echo '<li class="is-open"><strong>The home page could not be checked</strong>'
           . '<span>WordPress could not load the home page just now to look for a <code>noindex</code> mark. Open this screen again to retry.</span></li>';
    }

    $routes = ww_ws_sitemap_routes();
    if (function_exists('wp_sitemaps_get_server') && wp_sitemaps_get_server()->sitemaps_enabled()) {
        echo '<li class="is-ok"><strong>The sitemap lists ' . count($routes) . ' ' . (1 === count($routes) ? 'page' : 'pages') . '</strong>'
           . '<span>Search engines find every visible page at <a href="' . esc_url(get_sitemap_url('index')) . '" target="_blank" rel="noopener">'
           . esc_html(wp_parse_url(get_sitemap_url('index'), PHP_URL_PATH)) . '</a>. A hidden page is left out.</span></li>';
    }

    // Not a check that can pass or fail today - a structural fact about the
    // front end that decides whether any of the fields above can ever work.
    echo '<li class="is-ok"><strong>Every page has its own address</strong>'
       . '<span>Each page is real HTML at its own URL (<code>/about</code>, <code>/services</code> &hellip;). A title or '
       . 'description saved here is written into that page itself - what a search engine and a shared link read. '
       . 'A page left blank keeps the words it was built with.</span></li>';

    echo '</ul></div>';
}

add_action('admin_post_ww_ws_save_seo', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_save_seo');

    $submitted = isset($_POST['seo']) ? (array) wp_unslash($_POST['seo']) : array();
    $known     = wp_list_pluck(ww_ws_pages(), 'id');
    $clean     = array();

    foreach ($submitted as $page_id => $values) {
        $page_id = sanitize_key($page_id);
        if (!in_array($page_id, $known, true)) {
            continue;
        }
        $clean[$page_id] = array(
            'title'       => sanitize_text_field($values['title'] ?? ''),
            'description' => sanitize_textarea_field($values['description'] ?? ''),
        );
    }

    update_option(WW_WS_SEO_OPTION, $clean, false);
    wp_safe_redirect(admin_url('admin.php?page=ww-seo&done=saved'));
    exit;
});

/**
 * Does this robots.txt bar every crawler from the whole site? Groups are
 * read the way crawlers read them: consecutive User-agent lines share the
 * rules that follow.
 */
function ww_ws_robots_bars_everyone($txt) {
    $agents = array();
    $in_rules = false;
    foreach (preg_split('/\r?\n/', $txt) as $line) {
        $line = trim(preg_replace('/#.*/', '', $line));
        if (!preg_match('/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $m)) {
            continue;
        }
        $key = strtolower($m[1]);
        if ('user-agent' === $key) {
            if ($in_rules) {
                $agents = array();
                $in_rules = false;
            }
            $agents[] = trim($m[2]);
            continue;
        }
        $in_rules = true;
        if ('disallow' === $key && '/' === trim($m[2]) && in_array('*', $agents, true)) {
            return true;
        }
    }
    return false;
}

/** true / false, or null when the home page could not be loaded to look. */
function ww_ws_home_says_noindex() {
    $res = wp_remote_get(home_url('/'), array('timeout' => 4, 'redirection' => 2));
    if (is_wp_error($res) || 200 !== (int) wp_remote_retrieve_response_code($res)) {
        return null;
    }
    $header = (string) wp_remote_retrieve_header($res, 'x-robots-tag');
    if (false !== stripos($header, 'noindex')) {
        return true;
    }
    $body = (string) wp_remote_retrieve_body($res);
    foreach (array('#<meta[^>]*name=["\']robots["\'][^>]*content=["\']([^"\']*)#i', '#<meta[^>]*content=["\']([^"\']*)["\'][^>]*name=["\']robots["\']#i') as $re) {
        if (preg_match($re, $body, $m) && false !== stripos($m[1], 'noindex')) {
            return true;
        }
    }
    return false;
}

/* -------------------------------------------------------------------------
 * The sitemap: this site's pages, not WordPress's posts
 * ---------------------------------------------------------------------- */

/**
 * The addresses to list: every visible page in the directory. The theme
 * knows what really answers at an address and can narrow this.
 */
function ww_ws_sitemap_routes() {
    $routes = array();
    foreach (ww_ws_pages() as $page) {
        if (!empty($page['visible'])) {
            $routes[] = $page['route'];
        }
    }
    return array_values(array_unique(array_filter((array) apply_filters('ww_ws_sitemap_routes', $routes), 'is_string')));
}

// WordPress's own lists are its posts, categories and authors - none of them
// pages of this site, and the theme answers none of their addresses.
add_filter('wp_sitemaps_add_provider', function ($provider, $name) {
    return in_array($name, array('posts', 'taxonomies', 'users'), true) ? false : $provider;
}, 10, 2);

add_action('init', function () {
    if (!function_exists('wp_register_sitemap_provider') || !class_exists('WP_Sitemaps_Provider')) {
        return;
    }
    if (!class_exists('WW_WS_Sitemap_Pages')) {
        class WW_WS_Sitemap_Pages extends WP_Sitemaps_Provider {
            public function __construct() {
                $this->name        = 'site';
                $this->object_type = 'site';
            }
            public function get_url_list($page_num, $object_subtype = '') {
                return array_map(function ($route) {
                    return array('loc' => home_url($route));
                }, ww_ws_sitemap_routes());
            }
            public function get_max_num_pages($object_subtype = '') {
                return 1;
            }
        }
    }
    wp_register_sitemap_provider('site', new WW_WS_Sitemap_Pages());
}, 5);
