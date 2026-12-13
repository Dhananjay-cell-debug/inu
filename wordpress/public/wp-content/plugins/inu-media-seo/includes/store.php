<?php
/**
 * What the SEO suite keeps, and where.
 *
 *   inu_seo_settings   connections, verification codes, crawler policy, switches
 *   inu_seo_business   the facts about INU Media that structured data publishes
 *   inu_seo_pages      per address: focus keyphrase, noindex, share image - and,
 *                      for pages outside the directory (each /services/<slug>),
 *                      the title and description too
 *   ww_ws_seo          (the workspace's) titles and descriptions of directory pages
 *
 * Four small tables hold what happens on the live site: visits, crawler visits,
 * addresses that answered 404, and redirects.
 */

defined('ABSPATH') || exit;

/* -------------------------------------------------------------------------
 * Settings
 * ---------------------------------------------------------------------- */

function inu_seo_settings_defaults() {
    return array(
        'launch_url'       => '',          // the client's domain, once known
        'measure'          => 1,           // first-party visits + vitals, consent-gated
        'ga4_id'           => '',
        'gtm_id'           => '',
        'verify_google'    => '',
        'verify_bing'      => '',
        'verify_yandex'    => '',
        'verify_pinterest' => '',
        'verify_facebook'  => '',
        'ai_policy'        => 'search',    // all | search | none - the starting point
        'ai_block'         => null,        // the AI crawlers refused, by name; null = as ai_policy says
        'robots_extra'     => '',
        'llms'             => 1,
        'psi_key'          => '',
        'gsc_key'          => '',          // service-account JSON (never shown again)
        'gsc_property'     => '',
    );
}

function inu_seo_settings() {
    $stored = get_option('inu_seo_settings', array());
    return wp_parse_args(is_array($stored) ? $stored : array(), inu_seo_settings_defaults());
}

/** The AI crawlers robots.txt refuses: chosen bot by bot, or as the policy preset says. */
function inu_seo_ai_blocked() {
    $s = inu_seo_settings();
    if (is_array($s['ai_block'])) {
        return array_values(array_intersect($s['ai_block'], inu_seo_ai_bot_names()));
    }
    $ai = inu_seo_ai_bots();
    if ('none' === $s['ai_policy']) {
        return array_merge(array_keys($ai['training']), array_keys($ai['answers']));
    }
    return 'search' === $s['ai_policy'] ? array_keys($ai['training']) : array();
}

function inu_seo_ai_bot_names() {
    $ai = inu_seo_ai_bots();
    return array_merge(array_keys($ai['answers']), array_keys($ai['training']));
}

function inu_seo_setting($key) {
    $s = inu_seo_settings();
    return $s[$key] ?? '';
}

function inu_seo_update_settings(array $changes) {
    $s = array_merge(inu_seo_settings(), $changes);
    update_option('inu_seo_settings', $s, false);
    return $s;
}

/* -------------------------------------------------------------------------
 * The business, as search engines should know it.
 *
 * Every default below is a fact already published on the site itself - the
 * Let's talk page (address, phones, map pin, Instagram, the founder's
 * LinkedIn), About (the founder) and the FAQ (India, the UAE and the USA).
 * Nothing is invented: what the site does not say (opening hours, founding
 * year, price range) starts empty and is simply left out until filled in.
 * ---------------------------------------------------------------------- */

function inu_seo_business_defaults() {
    return array(
        'name'          => 'INU Media',
        'legal_name'    => '',
        'alt_name'      => 'INU',
        'type'          => 'ProfessionalService',
        'gbp_category'  => 'Advertising agency',
        'slogan'        => 'Ideas into Impact',
        'description'   => 'INU Media is a creative and media studio in Andheri West, Mumbai, where strategy, film, design, performance marketing and PR share one floor.',
        'email'         => 'hello@inumedia.com',
        'phones'        => "+91 91291 20707\n+91 88501 05379",
        'street'        => '311 Kuber Complex, Andheri West',
        'locality'      => 'Mumbai',
        'region'        => 'Maharashtra',
        'postcode'      => '400053',
        'country'       => 'IN',
        'lat'           => '19.1367',
        'lng'           => '72.8296',
        'maps_url'      => 'https://www.google.com/maps/search/?api=1&query=311+Kuber+Complex%2C+Andheri+West%2C+Mumbai+400053',
        'areas'         => "India\nUnited Arab Emirates\nUnited States",
        'hours'         => '',             // e.g. "Mo-Fr 10:00-19:00"
        'founded'       => '',
        'price_range'   => '',
        'founder'       => 'Sahil Kohli',
        'founder_role'  => 'Founder & Director',
        'founder_url'   => 'https://www.linkedin.com/in/sahil-kohli-0276a636/',
        'profiles'      => "https://www.instagram.com/inumedia.agency/",
        'logo_id'       => 0,
        'share_id'      => 0,
    );
}

function inu_seo_business() {
    $stored = get_option('inu_seo_business', array());
    return wp_parse_args(is_array($stored) ? $stored : array(), inu_seo_business_defaults());
}

/** One per line, trimmed, empties dropped. */
function inu_seo_lines($text) {
    return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $text)), 'strlen'));
}

/* -------------------------------------------------------------------------
 * The site's pages - every address the sitemap lists, with what each says.
 * ---------------------------------------------------------------------- */

/** Every public address: the directory's visible pages and each service page. */
function inu_seo_routes() {
    if (function_exists('ww_ws_sitemap_routes')) {
        $routes = ww_ws_sitemap_routes();
    } else {
        $routes = array('/');
    }
    return array_values(array_unique($routes));
}

/** What the SEO suite knows about each address, in sitemap order. */
function inu_seo_pages_list() {
    $dir = array();
    if (function_exists('ww_ws_pages')) {
        foreach (ww_ws_pages() as $p) {
            $dir[$p['route']] = $p;
        }
    }
    $services = array();
    if (function_exists('inu_cat_services')) {
        foreach (inu_cat_services() as $s) {
            $services['/services/' . sanitize_title($s['id'] ?? '')] = $s;
        }
    }
    $out = array();
    foreach (inu_seo_routes() as $route) {
        $out[$route] = inu_seo_page($route, $dir[$route] ?? null, $services[$route] ?? null);
    }
    return $out;
}

function inu_seo_page($route, $dir_page = null, $service = null) {
    $all   = get_option('inu_seo_pages', array());
    $own   = is_array($all) && isset($all[$route]) ? (array) $all[$route] : array();
    $page  = array(
        'route'     => $route,
        'label'     => $route,
        'kind'      => 'page',
        'page_id'   => '',
        'title'     => (string) ($own['title'] ?? ''),
        'description' => (string) ($own['description'] ?? ''),
        'keyphrase' => (string) ($own['keyphrase'] ?? ''),
        'noindex'   => !empty($own['noindex']),
        'image_id'  => (int) ($own['image_id'] ?? 0),
    );
    if ($dir_page) {
        $page['label']   = $dir_page['label'];
        $page['page_id'] = $dir_page['id'];
        $page['kind']    = in_array($dir_page['id'], array('home', 'about', 'services', 'portfolio', 'lets-talk', 'privacy'), true) ? 'page' : 'made';
        if (function_exists('ww_ws_seo_for')) {
            $ws = ww_ws_seo_for($dir_page['id']);
            $page['title']       = (string) $ws['title'];
            $page['description'] = (string) $ws['description'];
        }
    } elseif ($service) {
        $page['label'] = (string) ($service['title'] ?? $route);
        $page['kind']  = 'service';
    }
    return $page;
}

/** Save one address. Directory pages keep title/description where the workspace reads them. */
function inu_seo_page_save($route, array $data) {
    $list = inu_seo_pages_list();
    if (!isset($list[$route])) {
        return false;
    }
    $page  = $list[$route];
    $title = sanitize_text_field($data['title'] ?? '');
    $desc  = sanitize_textarea_field($data['description'] ?? '');
    $desc  = trim(preg_replace('/\s+/', ' ', $desc));

    $all = get_option('inu_seo_pages', array());
    $all = is_array($all) ? $all : array();
    $own = array(
        'keyphrase' => sanitize_text_field($data['keyphrase'] ?? ''),
        'noindex'   => !empty($data['noindex']) ? 1 : 0,
        'image_id'  => absint($data['image_id'] ?? 0),
    );
    if ($page['page_id'] && defined('WW_WS_SEO_OPTION')) {
        $ws = get_option(WW_WS_SEO_OPTION, array());
        $ws = is_array($ws) ? $ws : array();
        $ws[$page['page_id']] = array('title' => $title, 'description' => $desc);
        update_option(WW_WS_SEO_OPTION, $ws, false);
    } else {
        $own['title']       = $title;
        $own['description'] = $desc;
    }
    $all[$route] = $own;
    update_option('inu_seo_pages', $all, false);
    return true;
}

/* -------------------------------------------------------------------------
 * Addresses
 * ---------------------------------------------------------------------- */

function inu_seo_base() {
    return untrailingslashit(home_url());
}

function inu_seo_abs($route) {
    return inu_seo_base() . ('/' === $route ? '/' : $route);
}

/** Is WordPress running at an address only this computer can reach? */
function inu_seo_is_local() {
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    return (bool) preg_match('/(^localhost$|\.local$|\.test$|\.localhost$|^127\.|^10\.|^192\.168\.)/i', $host);
}

/* -------------------------------------------------------------------------
 * Tables
 * ---------------------------------------------------------------------- */

function inu_seo_table($name) {
    global $wpdb;
    return $wpdb->prefix . 'inu_seo_' . $name;
}

function inu_seo_install() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $c = $wpdb->get_charset_collate();

    dbDelta('CREATE TABLE ' . inu_seo_table('hits') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  day date NOT NULL,
  ts datetime NOT NULL,
  pv char(16) NOT NULL DEFAULT '',
  visitor char(16) NOT NULL DEFAULT '',
  path varchar(190) NOT NULL DEFAULT '',
  entry tinyint(1) NOT NULL DEFAULT 0,
  channel varchar(12) NOT NULL DEFAULT '',
  source varchar(40) NOT NULL DEFAULT '',
  ref_host varchar(120) NOT NULL DEFAULT '',
  utm_source varchar(60) NOT NULL DEFAULT '',
  utm_medium varchar(60) NOT NULL DEFAULT '',
  utm_campaign varchar(60) NOT NULL DEFAULT '',
  device varchar(8) NOT NULL DEFAULT '',
  engaged int(10) unsigned DEFAULT NULL,
  enquiry tinyint(1) NOT NULL DEFAULT 0,
  contact varchar(10) NOT NULL DEFAULT '',
  lcp int(10) unsigned DEFAULT NULL,
  inp int(10) unsigned DEFAULT NULL,
  cls int(10) unsigned DEFAULT NULL,
  fcp int(10) unsigned DEFAULT NULL,
  ttfb int(10) unsigned DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY day (day),
  KEY pv (pv)
) $c;");

    dbDelta('CREATE TABLE ' . inu_seo_table('bots') . " (
  day date NOT NULL,
  bot varchar(32) NOT NULL,
  path varchar(190) NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  verified tinyint(1) NOT NULL DEFAULT 0,
  last_seen datetime NOT NULL,
  PRIMARY KEY  (day,bot,path)
) $c;");

    dbDelta('CREATE TABLE ' . inu_seo_table('notfound') . " (
  path varchar(190) NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  first_seen datetime NOT NULL,
  last_seen datetime NOT NULL,
  referrer varchar(190) NOT NULL DEFAULT '',
  ignored tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (path)
) $c;");

    dbDelta('CREATE TABLE ' . inu_seo_table('redirects') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source varchar(190) NOT NULL,
  target varchar(500) NOT NULL,
  code smallint(5) unsigned NOT NULL DEFAULT 301,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  last_hit datetime DEFAULT NULL,
  created datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source (source)
) $c;");

    update_option('inu_seo_db', INU_SEO_DB, false);

    if (!wp_next_scheduled('inu_seo_daily')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'inu_seo_daily');
    }
    if (!wp_next_scheduled('inu_seo_weekly_audit')) {
        wp_schedule_event(time() + DAY_IN_SECONDS, 'weekly', 'inu_seo_weekly_audit');
    }
}

/**
 * Daily housekeeping: the visitor salt of past days is thrown away (so a
 * visitor id can never be recomputed), and records older than 13 months go.
 */
add_action('inu_seo_daily', function () {
    global $wpdb;
    $salts = (array) get_option('inu_seo_salt', array());
    $today = wp_date('Y-m-d');
    update_option('inu_seo_salt', isset($salts[$today]) ? array($today => $salts[$today]) : array(), false);
    $cut = wp_date('Y-m-d', time() - 400 * DAY_IN_SECONDS);
    $wpdb->query($wpdb->prepare('DELETE FROM ' . inu_seo_table('hits') . ' WHERE day < %s', $cut));
    $wpdb->query($wpdb->prepare('DELETE FROM ' . inu_seo_table('bots') . ' WHERE day < %s', $cut));
});

/* -------------------------------------------------------------------------
 * Listings - where the business appears off the site.
 *
 * Off-page SEO for a local studio is mostly this: being listed, identically,
 * where clients and search engines look. Each entry says why it matters, so
 * the list reads as a plan rather than a form. Social profiles also feed the
 * "sameAs" of the structured data, tying them to one entity.
 * ---------------------------------------------------------------------- */

function inu_seo_listing_defs() {
    return array(
        'google'    => array('Google Business Profile', 'map', 'Decides the map pack ("agency near me", "agency in Andheri") and the knowledge panel. The most important listing a local business has.', false),
        'bing'      => array('Bing Places', 'map', 'Feeds Bing, Microsoft Copilot and the local answers in ChatGPT search. Can be imported from the Google profile in minutes.', false),
        'apple'     => array('Apple Business Connect', 'map', 'Apple Maps, Siri and Spotlight on every iPhone.', false),
        'justdial'  => array('Justdial', 'directory', 'India\'s largest local directory; ranks on page one for most "agency in Andheri" searches.', false),
        'sulekha'   => array('Sulekha', 'directory', 'Service-business directory that sends enquiries for marketing and video work in Mumbai.', false),
        'clutch'    => array('Clutch', 'directory', 'Verified client reviews for agencies; its "top agencies in Mumbai" lists rank in Google and are quoted by AI assistants.', false),
        'designrush'=> array('DesignRush', 'directory', 'Agency directory whose category rankings appear for "best creative agency" searches.', false),
        'instagram' => array('Instagram', 'social', 'Where the work is seen first. Linked as the same entity in structured data.', true),
        'linkedin'  => array('LinkedIn company page', 'social', 'What B2B clients check. A company page is separate from the founder\'s profile.', true),
        'youtube'   => array('YouTube channel', 'social', 'The portfolio\'s films live here; the second-largest search engine.', true),
        'behance'   => array('Behance', 'social', 'Design portfolio network; project pages rank in Google Images.', true),
        'facebook'  => array('Facebook page', 'social', 'Still used for reviews and by Meta\'s link previews.', true),
    );
}

function inu_seo_listings() {
    $stored = get_option('inu_seo_listings', null);
    if (!is_array($stored)) {
        // What is already public about the studio, found on 1 Oct 2026.
        $stored = array(
            'instagram' => array('url' => 'https://www.instagram.com/inumedia.agency/', 'as' => ''),
            'justdial'  => array('url' => 'https://www.justdial.com/Mumbai/Inu-Media-Agency-Near-Opposite-Sab-Tv-Road-Andheri-Andheri-West/022PXX22-XX22-240625180415-Q2S4_BZDET',
                                 'as' => 'Inu Media Agency, Kuber 311, Laxmi Industrial Estate, Near Opposite Sab Tv Road, Andheri West, Mumbai 400053'),
        );
    }
    $out = array();
    foreach (inu_seo_listing_defs() as $key => $def) {
        $out[$key] = array('url' => (string) ($stored[$key]['url'] ?? ''), 'as' => (string) ($stored[$key]['as'] ?? ''));
    }
    return $out;
}

/** Every profile that is the same entity: the Business tab's list plus social listings. */
function inu_seo_same_as() {
    $same = inu_seo_lines(inu_seo_business()['profiles']);
    foreach (inu_seo_listings() as $key => $l) {
        if ($l['url'] && !empty(inu_seo_listing_defs()[$key][3])) {
            $same[] = $l['url'];
        }
    }
    return array_values(array_unique($same));
}
