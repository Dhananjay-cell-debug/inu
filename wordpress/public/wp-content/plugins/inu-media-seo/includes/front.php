<?php
/**
 * What visitors and crawlers receive.
 *
 * The INU pages are the build's own HTML, served by the inu-media-shell theme.
 * This file adds to each page's <head> what search and sharing need and the
 * build cannot know: the canonical address on whichever domain WordPress runs
 * at, robots directives, the share card (Open Graph + X), the JSON-LD graph,
 * search-engine verification and, with the visitor's consent, measurement.
 *
 * It also answers /robots.txt and /llms.txt, runs the redirects, and keeps
 * two server-side logs that need no consent because they record no person:
 * addresses that answered 404, and visits from search and AI crawlers.
 */

defined('ABSPATH') || exit;

/** The route a request is for, the way the theme spells it ("/about"). */
function inu_seo_request_path() {
    if (function_exists('ww_shell_request_path')) {
        return ww_shell_request_path();
    }
    $path = (string) wp_parse_url(isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/', PHP_URL_PATH);
    return strtolower('/' . trim(rawurldecode($path), '/'));
}

function inu_seo_is_canvas() {
    return function_exists('ww_studio_is_canvas_request') && ww_studio_is_canvas_request();
}

/* -------------------------------------------------------------------------
 * The head of every page
 * ---------------------------------------------------------------------- */

add_filter('ww_shell_app_html', function ($html, $file) {
    if (is_admin() || !is_string($html) || false === stripos($html, '</head>')) {
        return $html;
    }
    $status = (int) http_response_code();
    $path   = inu_seo_request_path();
    if (200 !== $status) {
        // A missing page is never a search result.
        return inu_seo_head_insert(inu_seo_strip_robots($html), '<meta name="robots" content="noindex, follow">');
    }
    return inu_seo_head($html, $path);
}, 50, 2);

function inu_seo_head($html, $path) {
    $route = '/contact' === $path ? '/lets-talk' : $path;
    $page  = inu_seo_page($route);

    // Pages outside the directory (each service page) take their title and
    // description from here; the theme does it for directory pages.
    if (!$page['page_id']) {
        if ('' !== $page['title']) {
            $t = esc_html($page['title']);
            $html = preg_replace_callback('#<title>.*?</title>#s', function () use ($t) { return '<title>' . $t . '</title>'; }, $html, 1);
            $html = inu_seo_set_meta($html, 'property="og:title"', $page['title']);
        }
        if ('' !== $page['description']) {
            $html = inu_seo_set_meta($html, 'name="description"', $page['description']);
            $html = inu_seo_set_meta($html, 'property="og:description"', $page['description']);
        }
    }

    $facts = inu_seo_read_page($html);
    // The theme writes the directory page's saved words after this filter.
    if ($page['page_id']) {
        if ('' !== $page['title'])       { $facts['title'] = $page['title']; }
        if ('' !== $page['description']) { $facts['description'] = $page['description']; }
    }

    $s       = inu_seo_settings();
    $b       = inu_seo_business();
    $share   = inu_seo_share_image($route);
    if ('' === $share['alt'] || 0 === strpos($share['url'], INU_SEO_URL)) {
        // The page's own card: describe it by what the page is.
        $share['alt'] = ($facts['h1'] ?: $facts['title']) . ' - ' . $b['name'];
    }
    $url     = inu_seo_abs($route);
    $robots  = $page['noindex'] ? 'noindex, follow' : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

    $tags = array();
    $tags[] = '<link rel="canonical" href="' . esc_url($url) . '">';
    $tags[] = '<meta name="robots" content="' . esc_attr($robots) . '">';
    $tags[] = '<meta property="og:url" content="' . esc_url($url) . '">';
    $tags[] = '<meta property="og:site_name" content="' . esc_attr($b['name']) . '">';
    $tags[] = '<meta property="og:locale" content="en_IN">';
    $tags[] = '<meta property="og:image" content="' . esc_url($share['url']) . '">';
    if (0 === strpos($share['url'], 'https://')) {
        $tags[] = '<meta property="og:image:secure_url" content="' . esc_url($share['url']) . '">';
    }
    $tags[] = '<meta property="og:image:width" content="' . (int) $share['width'] . '">';
    $tags[] = '<meta property="og:image:height" content="' . (int) $share['height'] . '">';
    if ($share['alt']) {
        $tags[] = '<meta property="og:image:alt" content="' . esc_attr($share['alt']) . '">';
    }
    $tags[] = '<meta name="twitter:card" content="summary_large_image">';
    $tags[] = '<meta name="twitter:title" content="' . esc_attr($facts['title']) . '">';
    if ($facts['description']) {
        $tags[] = '<meta name="twitter:description" content="' . esc_attr($facts['description']) . '">';
    }
    $tags[] = '<meta name="twitter:image" content="' . esc_url($share['url']) . '">';
    if ($share['alt']) {
        $tags[] = '<meta name="twitter:image:alt" content="' . esc_attr($share['alt']) . '">';
    }

    // Ownership proofs: Search Console, Bing Webmaster Tools, and friends.
    $verify = array('verify_google' => 'google-site-verification', 'verify_bing' => 'msvalidate.01',
                    'verify_yandex' => 'yandex-verification', 'verify_pinterest' => 'p:domain_verify',
                    'verify_facebook' => 'facebook-domain-verification');
    foreach ($verify as $key => $name) {
        if ('' !== $s[$key]) {
            $tags[] = '<meta name="' . esc_attr($name) . '" content="' . esc_attr($s[$key]) . '">';
        }
    }

    $graph  = inu_seo_graph($route, $facts);
    $tags[] = '<script type="application/ld+json" id="inu-seo-schema">'
            . str_replace('</', '<\/', wp_json_encode($graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            . '</script>';

    // Measurement: never inside the Site Editor, never for the team.
    if (!inu_seo_is_canvas() && !is_user_logged_in()) {
        $tags[] = inu_seo_measure_tag($route);
    }

    $html = inu_seo_strip_robots($html);
    // The build's own og:* lines stay; ours only add what is missing.
    foreach (array('og:url', 'og:site_name', 'og:locale', 'og:image') as $prop) {
        $html = preg_replace('#<meta property="' . preg_quote($prop, '#') . '(:[a-z_]+)?" content="[^"]*">#', '', $html);
    }
    $html = preg_replace('#<link rel="canonical"[^>]*>#i', '', $html);
    return inu_seo_head_insert($html, implode('', $tags));
}

/** Title, description, first heading and the FAQ the page itself shows. */
function inu_seo_read_page($html) {
    $out = array('title' => '', 'description' => '', 'h1' => '', 'faqs' => array());
    if (preg_match('#<title>(.*?)</title>#s', $html, $m)) {
        $out['title'] = html_entity_decode(trim($m[1]), ENT_QUOTES, 'UTF-8');
    }
    if (preg_match('#<meta name="description" content="([^"]*)"#', $html, $m)) {
        $out['description'] = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    if (preg_match('#<h1[^>]*>(.*?)</h1>#s', $html, $m)) {
        $out['h1'] = trim(preg_replace('/\s+/', ' ', html_entity_decode(wp_strip_all_tags($m[1]), ENT_QUOTES, 'UTF-8')));
    }
    // Questions answered on the page itself: every <details> whose summary is a question.
    if (preg_match_all('#<details[^>]*>\s*<summary[^>]*>(.*?)</summary>(.*?)</details>#s', $html, $all, PREG_SET_ORDER)) {
        foreach ($all as $d) {
            $q = preg_replace('#<(span|i|b|em|small)\b[^>]*(aria-hidden="true"|class="faq-number")[^>]*>.*?</\1>#s', '', $d[1]);
            $q = trim(preg_replace('/\s+/', ' ', html_entity_decode(wp_strip_all_tags($q), ENT_QUOTES, 'UTF-8')));
            $a = trim(preg_replace('/\s+/', ' ', html_entity_decode(wp_strip_all_tags($d[2]), ENT_QUOTES, 'UTF-8')));
            if ('?' === substr($q, -1) && '' !== $a) {
                $out['faqs'][] = array('question' => $q, 'answer' => $a);
            }
        }
    }
    if (!$out['faqs'] && preg_match('#<script type="application/json" id="page-content">(.*?)</script>#s', $html, $m)) {
        $data = json_decode($m[1], true);
        if (is_array($data) && !empty($data['faqs']) && is_array($data['faqs'])) {
            foreach ($data['faqs'] as $f) {
                if (!empty($f['question']) && !empty($f['answer'])) {
                    $out['faqs'][] = array('question' => wp_strip_all_tags($f['question']), 'answer' => wp_strip_all_tags($f['answer']));
                }
            }
        }
    }
    return $out;
}

function inu_seo_set_meta($html, $which, $value) {
    $v = esc_attr($value);
    return preg_replace_callback('#(<meta ' . preg_quote($which, '#') . ' content=")[^"]*(")#', function ($m) use ($v) {
        return $m[1] . $v . $m[2];
    }, $html, 1);
}

function inu_seo_strip_robots($html) {
    return preg_replace('#<meta name="robots"[^>]*>#i', '', $html);
}

function inu_seo_head_insert($html, $tags) {
    $at = stripos($html, '</head>');
    return false === $at ? $html : substr($html, 0, $at) . $tags . "\n" . substr($html, $at);
}

/**
 * The measuring script and what it may load. Nothing is measured, and no
 * Google tag is fetched, until the visitor allows analytics in the site's own
 * cookie panel - what the privacy page promises.
 */
function inu_seo_measure_tag($route) {
    $s = inu_seo_settings();
    $attrs = array(
        'id'       => 'inu-seo-measure',
        'src'      => INU_SEO_URL . 'assets/track.js?v=' . filemtime(INU_SEO_DIR . 'assets/track.js'),
        'defer'    => true,
        'data-api' => esc_url_raw(rest_url('inu-seo/v1/m')),
        'data-route' => $route,
    );
    if (!$s['measure']) {
        $attrs['data-off'] = '1';
    }
    if (preg_match('/^G-[A-Z0-9]{4,}$/', $s['ga4_id'])) {
        $attrs['data-ga4'] = $s['ga4_id'];
    }
    if (preg_match('/^GTM-[A-Z0-9]{4,}$/', $s['gtm_id'])) {
        $attrs['data-gtm'] = $s['gtm_id'];
    }
    if ($attrs['data-off'] ?? false) {
        if (empty($attrs['data-ga4']) && empty($attrs['data-gtm'])) {
            return '';
        }
    }
    $out = '<script';
    foreach ($attrs as $k => $v) {
        $out .= true === $v ? ' ' . $k : ' ' . $k . '="' . esc_attr($v) . '"';
    }
    return $out . '></script>';
}

/* -------------------------------------------------------------------------
 * Caching: let a browser keep the page for Back / Forward.
 *
 * The theme sends WordPress's nocache headers on every page so an edit shows
 * at once. "no-store" also bars the browser's back/forward cache, so every
 * Back press reloaded the whole cinematic page. For visitors (who all get
 * the same page) "no-cache" keeps edits instant - the browser still checks
 * with the server every time - and lets Back be instant too.
 * ---------------------------------------------------------------------- */

add_filter('nocache_headers', function ($headers) {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || is_user_logged_in()
        || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET', 'HEAD'), true) || inu_seo_is_canvas()) {
        return $headers;
    }
    return array('Cache-Control' => 'no-cache, max-age=0');
});

/* -------------------------------------------------------------------------
 * Requests answered before the theme: redirects, robots.txt, llms.txt
 * ---------------------------------------------------------------------- */

add_action('template_redirect', function () {
    if (is_admin()) {
        return;
    }
    $path = inu_seo_request_path();

    if ('/llms.txt' === $path) {
        if (!inu_seo_setting('llms')) {
            return;
        }
        status_header(200);
        header('Content-Type: text/plain; charset=UTF-8');
        header('X-Robots-Tag: noindex');
        echo inu_seo_llms_txt();
        exit;
    }

    inu_seo_run_redirect($path);
}, 0);

/** Redirects: exact addresses, or a prefix ending in * that carries the rest along. */
function inu_seo_run_redirect($path) {
    global $wpdb;
    $table = inu_seo_table('redirects');
    $raw   = (string) wp_parse_url(isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/', PHP_URL_PATH);
    $raw   = '/' . ltrim(rawurldecode($raw), '/');
    $cands = array_unique(array($path, rtrim($raw, '/') ?: '/', $raw));
    $hit   = null;
    foreach ($cands as $c) {
        $hit = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE source = %s", $c));
        if ($hit) {
            break;
        }
    }
    $tail = '';
    if (!$hit) {
        $rows = $wpdb->get_results("SELECT * FROM $table WHERE source LIKE '%*'");
        foreach ((array) $rows as $r) {
            $prefix = rtrim(substr($r->source, 0, -1), '/');
            if ('' !== $prefix && (0 === strpos($path, $prefix . '/') || $path === $prefix)) {
                $hit  = $r;
                $tail = substr($path, strlen($prefix));
                break;
            }
        }
    }
    if (!$hit) {
        return;
    }
    $wpdb->query($wpdb->prepare("UPDATE $table SET hits = hits + 1, last_hit = %s WHERE id = %d", current_time('mysql'), $hit->id));
    $code = (int) $hit->code;
    if (410 === $code) {
        status_header(410);
        nocache_headers();
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex');
        echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Gone - INU Media</title>'
           . '<p style="font:16px/1.6 system-ui;margin:20vh auto;max-width:40ch;text-align:center">This page has been removed. '
           . '<a href="' . esc_url(home_url('/')) . '">INU Media</a></p>';
        exit;
    }
    $target = $hit->target;
    if ('' !== $tail && '/*' === substr($target, -2)) {
        $target = substr($target, 0, -2) . $tail;
    }
    if (0 === strpos($target, '/')) {
        $target = home_url($target);
    }
    // The query the visitor sent, from the address itself: a server rewrite can add its own
    // parameters to QUERY_STRING (nginx's "index.php?q=$uri"), which are not the visitor's.
    $qs = (string) wp_parse_url(isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '', PHP_URL_QUERY);
    if ($qs && false === strpos($target, '?')) {
        $target .= '?' . $qs;
    }
    header('X-Redirect-By: INU Media SEO');
    wp_redirect($target, in_array($code, array(301, 302, 307, 308), true) ? $code : 301);
    exit;
}

/**
 * robots.txt - what crawlers are asked to leave alone, the AI-crawler choice
 * from Settings, and where the sitemap is. WordPress's own "discourage search
 * engines" switch still wins: when it is on, WordPress's Disallow stands.
 */
add_filter('robots_txt', function ($output, $public) {
    if (!$public) {
        return $output;
    }
    return inu_seo_robots_txt();
}, 20, 2);

function inu_seo_ai_bots() {
    return array(
        // Collect pages to train models. Blocking them does not affect search.
        'training' => array('GPTBot' => 'OpenAI training', 'ClaudeBot' => 'Anthropic training', 'Google-Extended' => 'Gemini training',
                            'Applebot-Extended' => 'Apple Intelligence training', 'CCBot' => 'Common Crawl', 'meta-externalagent' => 'Meta AI training',
                            'Bytespider' => 'ByteDance', 'Amazonbot' => 'Amazon'),
        // Fetch pages to answer a person's question, with a link back.
        'answers'  => array('OAI-SearchBot' => 'ChatGPT search', 'ChatGPT-User' => 'ChatGPT browsing', 'PerplexityBot' => 'Perplexity',
                            'Perplexity-User' => 'Perplexity browsing', 'Claude-SearchBot' => 'Claude search', 'Claude-User' => 'Claude browsing'),
    );
}

function inu_seo_robots_txt() {
    $s   = inu_seo_settings();
    $ai  = inu_seo_ai_bots();
    $out = "# robots.txt for " . inu_seo_base() . "\n# Written by WordPress > SEO > Settings.\n\n";
    $out .= "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\nDisallow: /wp-login.php\nDisallow: /wp-json/\nDisallow: /*?ww_studio=\n";
    $block = inu_seo_ai_blocked();
    if ($block) {
        $out .= "\n# AI crawlers refused (Settings > Crawlers & AI). The others may read the site.\n";
        foreach ($block as $bot) {
            $out .= 'User-agent: ' . $bot . "\n";
        }
        $out .= "Disallow: /\n";
    }
    $extra = trim((string) $s['robots_extra']);
    if ('' !== $extra) {
        $out .= "\n" . $extra . "\n";
    }
    $out .= "\nSitemap: " . (function_exists('get_sitemap_url') ? get_sitemap_url('index') : home_url('/wp-sitemap.xml')) . "\n";
    return $out;
}

/**
 * llms.txt - the site in plain Markdown, for AI assistants that read it
 * (llmstxt.org). Built from the pages' own titles and descriptions and the
 * services list, so it never says anything the site does not.
 */
function inu_seo_llms_txt() {
    $b     = inu_seo_business();
    $pages = inu_seo_pages_list();
    $facts = inu_seo_page_facts_cache();
    $out   = '# ' . $b['name'] . "\n\n> " . $b['description'] . "\n\n";
    $line  = array();
    if ($b['slogan'])  { $line[] = $b['slogan'] . '.'; }
    if ($b['street'])  { $line[] = 'Studio: ' . $b['street'] . ', ' . $b['locality'] . ' ' . $b['postcode'] . ', ' . $b['region'] . ', India.'; }
    if ($b['email'])   { $line[] = 'Email: ' . $b['email'] . '.'; }
    $phones = inu_seo_lines($b['phones']);
    if ($phones)       { $line[] = 'Phone: ' . implode(', ', $phones) . '.'; }
    $areas = inu_seo_lines($b['areas']);
    if ($areas)        { $line[] = 'Works with clients in ' . implode(', ', $areas) . '.'; }
    $out .= implode(' ', $line) . "\n\n## Pages\n\n";
    $services = '';
    foreach ($pages as $route => $p) {
        if ($p['noindex']) {
            continue;
        }
        $f    = $facts[$route] ?? array();
        $desc = $p['description'] ?: ($f['description'] ?? '');
        if (!$desc && 'service' === $p['kind'] && function_exists('inu_cat_services')) {
            foreach (inu_cat_services() as $svc) {
                if ('/services/' . sanitize_title($svc['id']) === $route) {
                    $desc = wp_strip_all_tags($svc['summary'] ?? ($svc['tagline'] ?? ''));
                }
            }
        }
        $name = 'service' === $p['kind'] ? wp_strip_all_tags($p['label']) : ($p['label'] ?: $route);
        $row  = '- [' . $name . '](' . inu_seo_abs($route) . ')' . ($desc ? ': ' . $desc : '') . "\n";
        if ('service' === $p['kind']) {
            $services .= $row;
        } else {
            $out .= $row;
        }
    }
    if ($services) {
        $out .= "\n## Services\n\n" . $services;
    }
    $out .= "\n## Optional\n\n- [Sitemap](" . (function_exists('get_sitemap_url') ? get_sitemap_url('index') : home_url('/wp-sitemap.xml')) . ")\n";
    return $out;
}

/** The description each page was built with, read once from its HTML file (no HTTP). */
function inu_seo_page_facts_cache() {
    $cached = get_transient('inu_seo_page_facts');
    if (is_array($cached)) {
        return $cached;
    }
    $out = array();
    if (function_exists('ww_shell_routes') && defined('WW_SHELL_APP_DIR')) {
        foreach (ww_shell_routes() as $route => $file) {
            $f = WW_SHELL_APP_DIR . '/' . $file;
            if (is_readable($f)) {
                $out[$route] = inu_seo_read_page((string) file_get_contents($f));
            }
        }
    }
    set_transient('inu_seo_page_facts', $out, HOUR_IN_SECONDS);
    return $out;
}

/* -------------------------------------------------------------------------
 * Sitemap: the workspace's list of pages, with dates and pictures.
 * ---------------------------------------------------------------------- */

add_filter('wp_sitemaps_add_provider', function ($provider, $name) {
    if ('site' !== $name || !class_exists('WP_Sitemaps_Provider')) {
        return $provider;
    }
    if (!class_exists('INU_SEO_Sitemap')) {
        class INU_SEO_Sitemap extends WP_Sitemaps_Provider {
            public function __construct() {
                $this->name        = 'site';
                $this->object_type = 'site';
            }
            public function get_url_list($page_num, $object_subtype = '') {
                $out = array();
                foreach (inu_seo_pages_list() as $route => $p) {
                    if ($p['noindex']) {
                        continue;
                    }
                    $row = array('loc' => inu_seo_abs($route));
                    if ($t = inu_seo_lastmod($route)) {
                        $row['lastmod'] = gmdate('c', $t);
                    }
                    $out[] = $row;
                }
                return $out;
            }
            public function get_max_num_pages($object_subtype = '') {
                return 1;
            }
        }
    }
    return new INU_SEO_Sitemap();
}, 20, 2);

/** When an address last changed: its built file, a published edit, or the catalog. */
function inu_seo_lastmod($route) {
    $times = array();
    if (function_exists('ww_shell_routes') && defined('WW_SHELL_APP_DIR')) {
        $routes = ww_shell_routes();
        $file   = isset($routes[$route]) ? WW_SHELL_APP_DIR . '/' . $routes[$route] : WW_SHELL_APP_DIR . '/services.html';
        if (is_readable($file)) {
            $times[] = filemtime($file);
        }
    }
    $last = (int) get_option('inu_seo_changed', 0);
    if ($last) {
        $times[] = $last;
    }
    return $times ? max($times) : 0;
}

// Anything that changes what a page says moves its date on.
foreach (array('ww_ws_seo', 'inu_seo_pages', 'inu_seo_business', 'inu_catalog_services', 'inu_catalog_projects', 'ww_studio_published') as $opt) {
    add_action('update_option_' . $opt, function () {
        update_option('inu_seo_changed', time(), false);
        delete_transient('inu_seo_page_facts');
    });
}

/* -------------------------------------------------------------------------
 * Server-side logs: 404s and crawlers. No person is recorded in either.
 * ---------------------------------------------------------------------- */

/** Known crawlers, by what their user agent says. Order matters (specific first). */
function inu_seo_bot_list() {
    return array(
        'Googlebot-Image'   => array('/Googlebot-Image/i', 'search', 'googlebot.com|google.com'),
        'Google Inspection' => array('/Google-InspectionTool/i', 'search', 'googlebot.com|google.com'),
        'Googlebot'         => array('/Googlebot/i', 'search', 'googlebot.com|google.com'),
        'Bingbot'           => array('/bingbot/i', 'search', 'search.msn.com'),
        'Applebot'          => array('/Applebot/i', 'search', 'applebot.apple.com'),
        'DuckDuckBot'       => array('/DuckDuckBot/i', 'search', ''),
        'YandexBot'         => array('/YandexBot/i', 'search', 'yandex.ru|yandex.net|yandex.com'),
        'Baiduspider'       => array('/Baiduspider/i', 'search', ''),
        'OAI-SearchBot'     => array('/OAI-SearchBot/i', 'ai', ''),
        'ChatGPT-User'      => array('/ChatGPT-User/i', 'ai', ''),
        'GPTBot'            => array('/GPTBot/i', 'ai', ''),
        'Claude-SearchBot'  => array('/Claude-SearchBot/i', 'ai', ''),
        'Claude-User'       => array('/Claude-User/i', 'ai', ''),
        'ClaudeBot'         => array('/ClaudeBot/i', 'ai', ''),
        'PerplexityBot'     => array('/Perplexity(Bot|-User)/i', 'ai', ''),
        'CCBot'             => array('/CCBot/i', 'ai', ''),
        'Bytespider'        => array('/Bytespider/i', 'ai', ''),
        'Meta AI'           => array('/meta-externalagent/i', 'ai', ''),
        'Amazonbot'         => array('/Amazonbot/i', 'ai', ''),
        'Facebook preview'  => array('/facebookexternalhit|facebookcatalog/i', 'preview', ''),
        'WhatsApp preview'  => array('/WhatsApp/i', 'preview', ''),
        'LinkedIn preview'  => array('/LinkedInBot/i', 'preview', ''),
        'X preview'         => array('/Twitterbot/i', 'preview', ''),
        'Slack preview'     => array('/Slackbot/i', 'preview', ''),
        'Telegram preview'  => array('/TelegramBot/i', 'preview', ''),
        'Discord preview'   => array('/Discordbot/i', 'preview', ''),
        'Ahrefs'            => array('/AhrefsBot/i', 'tool', ''),
        'Semrush'           => array('/SemrushBot/i', 'tool', ''),
        'Majestic'          => array('/MJ12bot/i', 'tool', ''),
    );
}

function inu_seo_which_bot($ua) {
    foreach (inu_seo_bot_list() as $name => $def) {
        if (preg_match($def[0], $ua)) {
            return $name;
        }
    }
    return '';
}

/** Generic automation that is not a named crawler - never counted as a person. */
function inu_seo_is_robotic($ua) {
    return '' === trim($ua) || (bool) preg_match('/bot|crawl|spider|slurp|fetch|preview|headless|lighthouse|pagespeed|curl|wget|python|httpclient|java\/|go-http|axios|node-fetch|monitor|uptime|scan/i', $ua);
}

add_action('template_redirect', function () {
    if (is_admin()) {
        return;
    }
    $ua  = isset($_SERVER['HTTP_USER_AGENT']) ? (string) wp_unslash($_SERVER['HTTP_USER_AGENT']) : '';
    $bot = inu_seo_which_bot($ua);
    if ('' === $bot) {
        return;
    }
    $path = inu_seo_request_path();
    if (is_robots()) {
        $path = '/robots.txt';
    } elseif (get_query_var('sitemap')) {
        $path = '/wp-sitemap.xml';
    }
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    // A crawler never reaches the site from this computer or a private network:
    // such a request is a test that borrowed a crawler's name.
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return;
    }
    add_action('shutdown', function () use ($bot, $path, $ip) {
        inu_seo_log_bot($bot, $path, $ip);
    }, 99);
}, -1);

function inu_seo_log_bot($bot, $path, $ip) {
    global $wpdb;
    // The answer goes to the crawler first; the bookkeeping happens after.
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    $def      = inu_seo_bot_list()[$bot] ?? null;
    $verified = 0;
    if ($def && '' !== $def[2] && filter_var($ip, FILTER_VALIDATE_IP)) {
        $verified = inu_seo_verify_crawler($ip, $def[2]) ? 1 : 0;
    }
    $path = substr($path, 0, 190);
    $now  = current_time('mysql');
    $wpdb->query($wpdb->prepare(
        'INSERT INTO ' . inu_seo_table('bots') . ' (day, bot, path, hits, verified, last_seen) VALUES (%s, %s, %s, 1, %d, %s)
         ON DUPLICATE KEY UPDATE hits = hits + 1, verified = GREATEST(verified, VALUES(verified)), last_seen = VALUES(last_seen)',
        wp_date('Y-m-d'), $bot, $path, $verified, $now
    ));
}

/**
 * Is this really Google (or Bing, or Apple)? A user agent is only a claim;
 * the reverse-and-forward DNS check is the method each of them documents.
 * Remembered for a day per address.
 */
function inu_seo_verify_crawler($ip, $domains) {
    $key = 'inu_seo_dns_' . md5($ip);
    $got = get_transient($key);
    if (false !== $got) {
        return '1' === $got;
    }
    $ok   = false;
    $host = @gethostbyaddr($ip);
    if ($host && $host !== $ip && preg_match('/\.(' . str_replace('.', '\.', $domains) . ')$/i', $host)) {
        $ok = in_array($ip, (array) @gethostbynamel($host), true);
    }
    set_transient($key, $ok ? '1' : '0', DAY_IN_SECONDS);
    return $ok;
}

/** Every address that answered 404 to someone - a broken link to fix, or an old URL to redirect. */
add_filter('status_header', function ($header, $code) {
    if (404 === (int) $code && !is_admin() && !wp_doing_ajax() && !(defined('REST_REQUEST') && REST_REQUEST)) {
        $raw = (string) wp_parse_url(isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/', PHP_URL_PATH);
        $ref = isset($_SERVER['HTTP_REFERER']) ? (string) wp_unslash($_SERVER['HTTP_REFERER']) : '';
        $ua  = isset($_SERVER['HTTP_USER_AGENT']) ? (string) wp_unslash($_SERVER['HTTP_USER_AGENT']) : '';
        // WordPress says 404 for /about before the theme serves it with 200;
        // only the status the response finally carries counts.
        static $queued = false;
        if (!$queued && false === strpos($ua, 'INU-SEO-Audit')) {
            $queued = true;
            add_action('shutdown', function () use ($raw, $ref, $ua) {
                if (404 === (int) http_response_code()) {
                    inu_seo_log_404($raw, $ref, $ua);
                }
            }, 99);
        }
    }
    return $header;
}, 10, 2);

function inu_seo_log_404($raw, $ref, $ua) {
    global $wpdb;
    $path = substr('/' . ltrim(rawurldecode($raw), '/'), 0, 190);
    if ('' === trim($path, '/') || preg_match('#^/(wp-admin|wp-login|wp-json)#', $path)) {
        return;
    }
    // Keep a referrer only when it is a page (ours or another site's), never a query string.
    $refp = '';
    if ($ref && ($h = wp_parse_url($ref, PHP_URL_HOST))) {
        $refp = substr($h . (string) wp_parse_url($ref, PHP_URL_PATH), 0, 190);
    }
    $table = inu_seo_table('notfound');
    $now   = current_time('mysql');
    $wpdb->query($wpdb->prepare(
        "INSERT INTO $table (path, hits, first_seen, last_seen, referrer) VALUES (%s, 1, %s, %s, %s)
         ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer = IF(VALUES(referrer) = '', referrer, VALUES(referrer))",
        $path, $now, $now, $refp
    ));
    // A scanner can invent endless addresses; keep the 2,000 most recent.
    if (1 === wp_rand(1, 50)) {
        $wpdb->query("DELETE FROM $table WHERE path NOT IN (SELECT path FROM (SELECT path FROM $table ORDER BY last_seen DESC LIMIT 2000) keep)");
    }
}

/** Addresses only an attack scanner asks for. Shown apart, so real broken links stand out. */
function inu_seo_is_probe($path) {
    return (bool) preg_match('#(\.(php\d?|asp|aspx|jsp|cgi|env|ini|sql|bak|old|log|yml|yaml|git|ds_store)$)|/\.|wp-config|xmlrpc|phpmyadmin|/vendor/|/cgi-bin|/admin\b|/\.well-known/(?!security\.txt)|/wp-(content|includes)/#i', $path);
}
