<?php
/**
 * Plugin Name: INU Media SEO
 * Description: Search for the INU Media site, end to end: what every page says to Google and to a shared link, the business facts search engines and AI assistants read, a crawl audit of the real pages, first-party traffic and Core Web Vitals from real visitors (with their consent), crawler visits, Search Console, redirects and the launch checklist.
 * Version: 1.0.0
 * Author: Kril Digital
 * Requires PHP: 8.0
 *
 * Why a plugin of its own
 * -----------------------
 * The SEO screen used to be a page of inu-media-workspace: seven title and
 * description boxes. Search is a much larger job than that, and the workspace
 * is shared with the Site Editor work (and diffed against Welcome Woods), so
 * the SEO suite lives here and takes over the same screen (admin.php?page=ww-seo)
 * - the same menu entry, the same access section in kd-team-access.
 *
 * What it keeps from the workspace
 * --------------------------------
 * Titles and descriptions of the directory pages are still stored where the
 * workspace keeps them (option `ww_ws_seo`, keyed by page id): the theme writes
 * them into each page, the Site Editor runtime applies them, and a saved
 * session carries them. Everything else this plugin stores is its own.
 *
 * Where each part lives
 * ---------------------
 *   includes/store.php     settings, business facts, per-page fields, tables
 *   includes/front.php     what visitors and crawlers get: head tags, JSON-LD,
 *                          robots.txt, llms.txt, redirects, 404 and crawler logs
 *   includes/schema.php    the structured-data graph
 *   includes/collect.php   first-party measurement (consent-gated) + reports
 *   includes/audit.php     the crawl audit of the real served pages
 *   includes/google.php    Search Console and PageSpeed Insights
 *   includes/admin.php     the SEO screen and its tabs
 */

defined('ABSPATH') || exit;

define('INU_SEO_VERSION', '1.0.0');
define('INU_SEO_DB', 1);
define('INU_SEO_DIR', plugin_dir_path(__FILE__));
define('INU_SEO_URL', plugin_dir_url(__FILE__));

require_once INU_SEO_DIR . 'includes/store.php';
require_once INU_SEO_DIR . 'includes/schema.php';
require_once INU_SEO_DIR . 'includes/front.php';
require_once INU_SEO_DIR . 'includes/collect.php';
require_once INU_SEO_DIR . 'includes/audit.php';
require_once INU_SEO_DIR . 'includes/google.php';
require_once INU_SEO_DIR . 'includes/lighthouse.php';
require_once INU_SEO_DIR . 'includes/admin.php';

register_activation_hook(__FILE__, 'inu_seo_install');

/*
 * The audit fetches the site's own pages. Each of those requests (and the
 * audit's own AJAX step) would otherwise spawn WP-Cron, which on a host with
 * few PHP workers takes the worker the next page fetch is waiting for.
 */
if (false !== strpos((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'INU-SEO-Audit')
    || (isset($_POST['action']) && 'inu_seo_audit' === $_POST['action'])) {
    add_action('init', function () {
        remove_action('init', 'wp_cron');
    }, 0);
}

// A site that already had the plugin when a table changed still needs it.
add_action('plugins_loaded', function () {
    if ((int) get_option('inu_seo_db', 0) < INU_SEO_DB) {
        inu_seo_install();
    }
});

register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('inu_seo_weekly_audit');
    wp_clear_scheduled_hook('inu_seo_daily');
});
