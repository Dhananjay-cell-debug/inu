<?php
/**
 * Plugin Name: INU Media — Instagram Portfolio
 * Description: Brings INU's Instagram posts onto the Portfolio page, files each one under the right service, and keeps doing it as new posts go up.
 * Version: 1.0.0
 * Author: Synapsis Industries
 * Requires PHP: 8.0
 *
 * How it works
 * ------------
 * includes/instagram.php  talks to Instagram's official API with INU's own access
 * includes/classify.php   reads a caption: is it client work, whose, which services
 * includes/store.php      one private `inu_ig_post` per Instagram post, media kept on this site
 * includes/sync.php       first import, then a check every 30 minutes
 * includes/front.php      the "From Instagram" section inside the Portfolio page
 * includes/admin.php      the Instagram screen: connect, approve, correct, hide
 *
 * Anything a person sets by hand is locked: the automatic filing never changes it again.
 * Leans on inu-media-catalog for the list of services and clients; works without it.
 */

defined('ABSPATH') || exit;

define('INU_IG_DIR', plugin_dir_path(__FILE__));
define('INU_IG_URL', plugin_dir_url(__FILE__));

foreach (array('classify', 'store', 'instagram', 'sync', 'front', 'admin') as $inu_ig_part) {
    require_once INU_IG_DIR . 'includes/' . $inu_ig_part . '.php';
}

register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('inu_ig_sync');
});
