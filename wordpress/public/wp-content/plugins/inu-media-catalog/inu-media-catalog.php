<?php
/**
 * Plugin Name: INU Media — Services & Portfolio
 * Description: Lets the client add, edit, reorder and remove the Services and the Portfolio projects. Home, /services, every /services/&lt;slug&gt; page and /portfolio follow what is saved here.
 * Version: 1.0.0
 * Author: Kril Digital
 * Requires PHP: 8.0
 *
 * How it works
 * ------------
 * The INU build (F:\INU media\inu-cinematic) writes `catalog.json` next to its
 * pages: the default services and projects, and the exact markup templates
 * the build itself uses to draw them (build/catalog.js). This plugin keeps the
 * client's own lists in two options and, as each page is served, swaps the
 * build's lists for the client's using those same templates - so a card drawn
 * by WordPress is identical to one drawn by the build.
 *
 * It is its own plugin, apart from inu-media-workspace, on purpose: that
 * plugin's Site Editor is being worked on elsewhere, and nothing here needs to
 * touch it.
 */

defined('ABSPATH') || exit;

define('INU_CAT_DIR', plugin_dir_path(__FILE__));
define('INU_CAT_URL', plugin_dir_url(__FILE__));
define('INU_CAT_VERSION', '1.0.0');

require_once INU_CAT_DIR . 'includes/data.php';
require_once INU_CAT_DIR . 'includes/render.php';
require_once INU_CAT_DIR . 'includes/admin.php';
