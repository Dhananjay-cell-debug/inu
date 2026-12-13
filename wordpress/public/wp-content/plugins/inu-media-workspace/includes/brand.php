<?php
/**
 * The brand, as the admin needs it.
 *
 * These are the site's own values, read off `:root` in the INU build
 * (src/home/cinematic.css), not new choices made here. The keys are the
 * workspace's shared names for a palette's roles, so the rest of the plugin
 * reads the same way on every site it runs on.
 */

defined('ABSPATH') || exit;

function ww_ws_palette() {
    return array(
        'cream'       => '#070706', // the page ground (--bg)
        'cream_light' => '#11100E', // raised surfaces
        'cream_deep'  => '#1A1815',
        'beige'       => '#282521', // rules and hairlines (--line)
        'brown'       => '#FF790A', // the accent (--orange)
        'brown_light' => '#FF9A45',
        'brown_deep'  => '#B05B1E', // the pill button's border
        'espresso'    => '#F3F1EB', // headings (--ink)
        'muted'       => '#B9B9B1', // running copy (--muted)
        'gilt'        => '#B05B1E',
    );
}

/**
 * The sidebar mark: the letters INU in a plain monoline, at the weight
 * WordPress draws its own dashicons. It only occupies the icon slot; the
 * real logo is the photographic mark the build ships.
 */
function ww_ws_menu_icon() {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">'
         . '<path d="M4 6v12M8 18V6l6 12V6M17 6v8a3 3 0 0 0 6 0V6" transform="translate(-1.5 0)"/>'
         . '</svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

/** Where the public site lives. Overridable once a domain is bought. */
function ww_ws_public_base() {
    $stored = trim((string) get_option('ww_ws_public_base', ''));
    return $stored !== '' ? untrailingslashit($stored) : 'https://inuxsynapsis.vercel.app';
}

/** The public URL for a page route. INU uses clean addresses (`/about`). */
function ww_ws_public_url($route) {
    $route = '/' === $route ? '/' : '/' . ltrim((string) $route, '/');
    return ww_ws_public_base() . $route;
}

/**
 * The site's own @font-face rules, for admin screens that show INU type.
 *
 * Read from the build's home.css in the web root rather than written out
 * here: the build names its font files by content hash
 * (`display.bee1341400.woff2`), so the only correct list is the current one.
 */
function ww_ws_site_font_faces() {
    $css = trailingslashit(ABSPATH) . 'home.css';
    if (!is_readable($css) || !preg_match_all('#@font-face\{[^}]*\}#', file_get_contents($css), $m)) {
        return '';
    }
    $base = untrailingslashit(home_url('/')) . '/';
    // The optional quote must not be skipped by backtracking: url('/x') is already root-relative.
    return preg_replace("#url\((['\"]?)(?!['\"]|https?:|/)#", 'url($1' . $base, implode('', $m[0]));
}
