<?php
/**
 * INU Media Shell.
 *
 * The site visitors see is the INU build from F:\INU media\inu-cinematic - the
 * same pages Vercel serves at inuxsynapsis.vercel.app. This theme's whole job
 * is to put those pages on screen and hand them whatever WordPress owns, so
 * that editing something in wp-admin changes the site.
 *
 * It deliberately renders none of WordPress's own front-end furniture. No
 * wp_head noise, no emoji script, no block library CSS, no admin bar. Anything
 * this theme printed into a page would be a difference between the local site
 * and the deployed one, and there is meant to be none.
 *
 * Where the files live
 * --------------------
 *   themes/inu-media-shell/app/*.html        the built pages, served below
 *   <web root>/home.css, talk.js, vendor/,   the build's static files, at the
 *   home-assets/, media/ ...                 same paths Vercel uses
 *
 * The pages load their files by relative path (`home.css`,
 * `home-assets/hero.webp`), which from any one-level address (`/about`)
 * resolves to the web root - exactly as on Vercel. nginx serves those files
 * directly because they exist on disk; WordPress never sees the requests.
 *
 * `inu-wordpress-sync.ps1` in F:\INU media\wordpress builds the site and puts
 * both halves in place. Run it after any change to the INU source.
 */

defined('ABSPATH') || exit;

define('WW_SHELL_DIR', get_template_directory());
define('WW_SHELL_APP_DIR', WW_SHELL_DIR . '/app');
// Home's page. Kept under this name because the workspace plugin asks for it.
define('WW_SHELL_APP', WW_SHELL_APP_DIR . '/index.html');

/* -------------------------------------------------------------------------
 * Keep WordPress out of the front end.
 * ---------------------------------------------------------------------- */

add_action('after_setup_theme', function () {
    // Each built page carries its own title and meta.
    remove_action('wp_head', '_wp_render_title_tag', 1);
    show_admin_bar(false);
});

add_action('init', function () {
    if (is_admin()) {
        return;
    }
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_action('wp_head', 'wp_generator');
    remove_action('wp_head', 'rsd_link');
    remove_action('wp_head', 'wlwmanifest_link');
    remove_action('wp_head', 'feed_links', 2);
    remove_action('wp_head', 'feed_links_extra', 3);
    remove_action('wp_head', 'rest_output_link_wp_head');
    remove_action('wp_head', 'wp_oembed_add_discovery_links');
    remove_action('wp_head', 'wp_shortlink_wp_head');
});

// WordPress would otherwise "helpfully" redirect /about to a similarly named post.
remove_action('template_redirect', 'redirect_canonical');

/* -------------------------------------------------------------------------
 * Routes
 * ---------------------------------------------------------------------- */

/**
 * Every address the build has, and the page that answers it. Vercel serves
 * these with `cleanUrls`, so `/about` is about.html; /contact is the same
 * page as /lets-talk.
 */
function ww_shell_routes() {
    return array(
        '/'          => 'index.html',
        '/about'     => 'about.html',
        '/services'  => 'services.html',
        '/portfolio' => 'portfolio.html',
        '/lets-talk' => 'lets-talk.html',
        '/contact'   => 'contact.html',
        '/privacy'   => 'privacy.html',
    );
}

/** The request's path, the way the routes above spell it. */
function ww_shell_request_path() {
    $uri  = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/';
    $path = (string) wp_parse_url($uri, PHP_URL_PATH);
    // A site installed in a sub-folder still routes from its own root.
    $home = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
    if ('' !== $home && 0 === strpos($path, $home)) {
        $path = substr($path, strlen($home));
    }
    return strtolower('/' . trim(rawurldecode($path), '/'));
}

/* -------------------------------------------------------------------------
 * Serving the build
 * ---------------------------------------------------------------------- */

add_action('template_redirect', function () {
    if (is_admin() || is_feed() || is_robots() || is_trackback()) {
        return;
    }
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return;
    }
    // The sitemap is WordPress's to serve (the workspace fills it).
    if (get_query_var('sitemap') || get_query_var('sitemap-stylesheet')) {
        return;
    }
    ww_shell_serve();
    exit;
}, 1);

function ww_shell_serve() {
    $path   = ww_shell_request_path();
    $routes = ww_shell_routes();

    // `/about.html` is how the file is named, not an address anyone should
    // keep. Vercel's cleanUrls redirects it; so do we.
    if (preg_match('#^/(index|about|services|portfolio|lets-talk|contact|privacy)\.html$#', $path, $m)) {
        $to = 'index' === $m[1] ? '/' : '/' . $m[1];
        $qs = isset($_SERVER['QUERY_STRING']) && '' !== $_SERVER['QUERY_STRING'] ? '?' . wp_unslash($_SERVER['QUERY_STRING']) : '';
        wp_safe_redirect(home_url($to) . $qs, 301);
        return;
    }

    $status = 200;
    // A page hidden in Site Settings is gone for visitors - its address too,
    // not only its line in the menu. The editor can still open it to work on.
    if (isset($routes[$path]) && ww_shell_is_hidden($path) && !(function_exists('ww_studio_is_canvas_request') && ww_studio_is_canvas_request())) {
        unset($routes[$path]);
        $file   = WW_SHELL_APP_DIR . '/privacy.html';
        $html   = is_readable($file) ? ww_shell_blank_page(file_get_contents($file)) : null;
        $status = 404;
    } elseif (isset($routes[$path])) {
        $file = WW_SHELL_APP_DIR . '/' . $routes[$path];
        $html = is_readable($file) ? file_get_contents($file) : null;
    } elseif (null !== ($drawn = apply_filters('ww_shell_route_html', null, $path))) {
        // A page a plugin draws itself: each /services/<slug> comes from the
        // Services & Portfolio plugin (inu-media-catalog), from the client's list.
        $file  = WW_SHELL_APP_DIR . '/service-detail';
        $html  = (string) $drawn;
        $drawn = true;
    } else {
        // Any other address is either a page made in the Site Editor or not a
        // page at all. Both are drawn on the same empty INU page - header,
        // footer, and a "not found" section that a made page's own content
        // replaces (see studio-runtime.js). Only a real page answers 200.
        $file   = WW_SHELL_APP_DIR . '/privacy.html';
        $html   = is_readable($file) ? ww_shell_blank_page(file_get_contents($file)) : null;
        $status = ww_shell_is_made_page($path) ? 200 : 404;
    }

    status_header($status);
    nocache_headers();
    header('Content-Type: text/html; charset=UTF-8');

    if (null === $html) {
        echo ww_shell_missing_build();
        return;
    }

    // A saved session can be opened as the site it was, including the pages
    // it was published with (see the plugin's includes/sessions.php).
    $html = apply_filters('ww_shell_app_html', $html, $file);
    if (!isset($routes[$path]) && true !== ($drawn ?? null)) {
        $html = ww_shell_blank_page($html);
    }

    if ('/lets-talk' === $path || '/contact' === $path) {
        $html = ww_shell_wire_form($html);
    }

    // SEO from WordPress, in the HTML itself - what a search engine reads.
    if (200 === $status) {
        $html = ww_shell_apply_seo($html, '/contact' === $path ? '/lets-talk' : $path);
    }

    /*
     * Hand the page what WordPress owns, inline and before the page's own
     * scripts run (they are all `defer`). Inline rather than fetched on
     * purpose: a fetch would paint the build's own copy first and then swap
     * it, and whoever just edited the page would watch it flicker.
     */
    $inject = '<script id="ww-bridge">window.__WW__=' . wp_json_encode(ww_shell_payload()) . ';</script>';

    // One stylesheet, after the build's own so it wins the cascade on anything
    // it touches, built only from a value the plugin already stripped of every
    // `<` and `>`.
    if (function_exists('ww_ws_custom_css')) {
        $css = ww_ws_custom_css();
        if ('' !== $css) {
            $inject .= '<style id="ww-custom-css">' . $css . '</style>';
        }
    }

    // The menu follows the page directory (menu.js explains how).
    $menu = WW_SHELL_DIR . '/menu.js';
    if (is_readable($menu)) {
        $inject .= '<script id="ww-menu">' . file_get_contents($menu) . '</script>';
    }

    // The Site Editor's runtime: applies published design edits for every
    // visitor, and drives the canvas inside the editor. It reads its document
    // from the bridge above, so it has to come after it.
    if (function_exists('ww_studio_head_markup')) {
        $inject .= ww_studio_head_markup();
    }

    $inject = apply_filters('ww_shell_inject', $inject);

    $at = stripos($html, '</head>');
    echo false === $at ? $inject . $html : substr($html, 0, $at) . $inject . "\n" . substr($html, $at);
}

/** Set one <meta>'s content, by the attribute that names it. */
function ww_shell_set_meta($html, $which, $value) {
    $v = esc_attr($value);
    return preg_replace_callback('#(<meta ' . preg_quote($which, '#') . ' content=")[^"]*(")#', function ($m) use ($v) {
        return $m[1] . $v . $m[2];
    }, $html, 1);
}

/** The SEO screen's title and description for this address, written into the head. */
function ww_shell_apply_seo($html, $route) {
    if (!function_exists('ww_ws_seo_by_route')) {
        return $html;
    }
    $all = ww_ws_seo_by_route();
    if (empty($all[$route])) {
        return $html;
    }
    $seo = $all[$route];
    if ('' !== $seo['title']) {
        $t = esc_html($seo['title']);
        // A callback, never a replacement string: "$10 off" must stay words.
        $html = preg_replace_callback('#<title>.*?</title>#s', function () use ($t) { return '<title>' . $t . '</title>'; }, $html, 1);
        $html = ww_shell_set_meta($html, 'property="og:title"', $seo['title']);
    }
    if ('' !== $seo['description']) {
        $html = ww_shell_set_meta($html, 'name="description"', $seo['description']);
        $html = ww_shell_set_meta($html, 'property="og:description"', $seo['description']);
    }
    return $html;
}

/** Is this one of the build's pages, hidden in Site Settings? Home never is. */
function ww_shell_is_hidden($path) {
    if ('/' === $path || !function_exists('ww_ws_pages')) {
        return false;
    }
    $route = '/contact' === $path ? '/lets-talk' : $path;
    foreach (ww_ws_pages() as $page) {
        if ($page['route'] === $route) {
            return !$page['visible'];
        }
    }
    return false;
}

/** Is this address a page someone made in the Site Editor? */
function ww_shell_is_made_page($path) {
    if (!function_exists('ww_ws_pages')) {
        return false;
    }
    foreach (ww_ws_pages() as $page) {
        if ($page['route'] === $path && $page['visible']) {
            return true;
        }
    }
    // The editor's own canvas can open a page that is not showing yet.
    return function_exists('ww_studio_is_canvas_request') && ww_studio_is_canvas_request()
        && in_array($path, wp_list_pluck(ww_ws_pages(), 'route'), true);
}

/**
 * The privacy page with its content taken out: the INU header, footer and
 * atmosphere, and an empty <main> holding only a "not found" section.
 */
function ww_shell_blank_page($html) {
    if (false !== strpos($html, 'class="ww-not-found"')) {
        return $html;
    }
    $missing = '<section class="ww-not-found" aria-labelledby="nf-title" style="min-height:78vh;display:grid;place-items:center;text-align:center;padding:180px var(--page,24px) 120px">'
        . '<div><p class="eyebrow" style="justify-content:center">404</p>'
        . '<h2 id="nf-title">Lost in the <em>edit</em></h2>'
        . '<p style="color:var(--muted);max-width:44ch;margin:22px auto 34px;line-height:1.7">This page does not exist, or it has moved. The work is still where it always was.</p>'
        . '<a class="pill" href="/">Back to home <span class="button-arrow" aria-hidden="true">↗</span></a></div></section>';
    $html = preg_replace('#<main id="main">.*?</main>#s', '<main id="main">' . $missing . '</main>', $html, 1);
    $html = preg_replace('#<title>.*?</title>#s', '<title>Not found — INU Media</title>', $html, 1);
    // Nothing on it is the privacy page any more.
    return str_replace(' aria-current="page"', '', $html);
}

/**
 * Let's talk. The build's form either drafts an email (what Vercel does, with
 * no mail service configured) or posts to an endpoint. Here it posts to
 * WordPress, so every brief lands in the Enquiries inbox.
 */
function ww_shell_wire_form($html) {
    return preg_replace_callback('#(<script type="application/json" id="page-content">)(.*?)(</script>)#s', function ($m) {
        $data = json_decode($m[2], true);
        if (!is_array($data)) {
            return $m[0];
        }
        $data['deliveryMode'] = 'api';
        $data['endpoint']     = esc_url_raw(rest_url('inu-media/v1/enquiry'));
        $json = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $m[1] . str_replace('<', '\u003c', $json) . $m[3];
    }, $html, 1);
}

/**
 * Everything the front end should take from WordPress instead of from its own
 * files. Read by the runtime and menu.js through `window.__WW__`.
 */
function ww_shell_payload() {
    $payload = array(
        'source'  => 'wordpress',
        'siteUrl' => untrailingslashit(home_url()),
        'api'     => untrailingslashit(rest_url('inu-media/v1')),
    );
    if (function_exists('ww_ws_public_navigation')) {
        $payload['navigation'] = ww_ws_public_navigation();
        $payload['routes']     = wp_list_pluck(
            array_values(array_filter(ww_ws_pages(), function ($page) { return $page['visible']; })),
            'route'
        );
    }
    if (function_exists('ww_studio_payload')) {
        $payload['studio'] = ww_studio_payload();
    }
    // The SEO screen's titles and descriptions, by address.
    if (function_exists('ww_ws_seo_by_route')) {
        $payload['seo'] = (object) ww_ws_seo_by_route();
    }
    return $payload;
}

/** Said plainly, because the fix is one command. */
function ww_shell_missing_build() {
    return '<!doctype html><meta charset="utf-8"><title>INU Media</title>'
         . '<style>body{font:15px/1.7 -apple-system,"Segoe UI",sans-serif;background:#070706;'
         . 'color:#f3f1eb;margin:0;display:grid;place-items:center;min-height:100vh}'
         . 'div{max-width:52ch;padding:32px}code{background:#1a1815;padding:2px 6px;border-radius:3px}'
         . 'h1{font-weight:500;font-size:22px;margin:0 0 12px}</style>'
         . '<div><h1>The site build is not here yet.</h1>'
         . '<p>This theme serves the INU Media build, and its pages are missing from '
         . '<code>themes/inu-media-shell/app/</code>.</p>'
         . '<p>Run <code>F:\INU media\wordpress\inu-wordpress-sync.ps1</code>. It builds the '
         . 'site and copies it into place.</p></div>';
}

/**
 * The sitemap lists only what answers 200 here: the build's pages, and a page
 * made in the Site Editor once it has something on it (until then its
 * address is a 404, see ww_shell_serve()).
 */
add_filter('ww_ws_sitemap_routes', function ($routes) {
    $built = ww_shell_routes();
    $routes = array_values(array_filter($routes, function ($route) use ($built) {
        return isset($built[$route]) || ww_shell_is_made_page($route);
    }));
    // Each service's own page (/services/<slug>, drawn by inu-media-catalog),
    // listed only when that page really draws.
    if (function_exists('inu_cat_services')) {
        foreach (inu_cat_services() as $service) {
            $route = '/services/' . (isset($service['id']) ? sanitize_title($service['id']) : '');
            if ('/services/' !== $route && null !== apply_filters('ww_shell_route_html', null, $route)) {
                $routes[] = $route;
            }
        }
    }
    return $routes;
});
