<?php
/**
 * Plugin Name: Site security (Kril Digital)
 * Description: Hardening for this WordPress: no file editors, no XML-RPC, no user enumeration, login throttling, generic login errors, same-origin CORS, security headers, comments off, a protected last administrator, stronger passwords, and two-step sign-in enforced for every dashboard account. Must-use: it cannot be switched off from the dashboard.
 * Author: Kril Digital
 *
 * One file, the same on INU Media and Welcome Woods (the source is kept in
 * studio-qa/security/kd-security.php and copied into each site's mu-plugins).
 * Each section says what it stops and why. Every setting can be overridden in
 * wp-config.php - see KD_SEC_* below.
 *
 * Emergency exits, if a sign-in problem ever locks everyone out:
 *     define('KD_SEC_OFF', true);          // this whole file steps aside
 *     define('WW_WS_DISABLE_2FA', true);   // two-step sign-in steps aside
 */

defined('ABSPATH') || exit;

if (defined('KD_SEC_OFF') && KD_SEC_OFF) {
    return;
}

/* -------------------------------------------------------------------------
 * 1. No code editors in the dashboard.
 *    Appearance > Theme File Editor and Plugins > Plugin File Editor let
 *    anyone holding an admin session rewrite PHP on the server - the most
 *    common way a stolen login becomes a hacked site.
 * ---------------------------------------------------------------------- */
if (!defined('DISALLOW_FILE_EDIT')) {
    define('DISALLOW_FILE_EDIT', true);
}

/* -------------------------------------------------------------------------
 * 2. XML-RPC off, completely.
 *    Unused by these sites; its system.multicall lets one request try
 *    hundreds of passwords, and pingbacks are used for amplification.
 * ---------------------------------------------------------------------- */
add_filter('xmlrpc_enabled', '__return_false');
add_filter('xmlrpc_methods', function () { return array(); });
add_action('init', function () {
    if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) {
        status_header(403);
        exit('XML-RPC is disabled on this site.');
    }
}, 0);
add_filter('wp_headers', function ($headers) {
    unset($headers['X-Pingback']);
    return $headers;
});
remove_action('wp_head', 'rsd_link');
remove_action('wp_head', 'wlwmanifest_link');
remove_action('wp_head', 'wp_generator');
add_filter('the_generator', '__return_empty_string');

/* -------------------------------------------------------------------------
 * 3. Application passwords off.
 *    They sign in over the REST API and do not ask for the two-step code.
 *    Nothing on these sites uses them.
 * ---------------------------------------------------------------------- */
add_filter('wp_is_application_passwords_available', '__return_false');

/* -------------------------------------------------------------------------
 * 4. No user enumeration.
 *    /wp-json/wp/v2/users listed "dhananjay" to anyone; a known username is
 *    half a login. The list is kept for people who may list users anyway.
 * ---------------------------------------------------------------------- */
add_filter('rest_endpoints', function ($endpoints) {
    if (current_user_can('list_users')) {
        return $endpoints;
    }
    foreach (array_keys($endpoints) as $route) {
        if (0 === strpos($route, '/wp/v2/users')) {
            unset($endpoints[$route]);
        }
    }
    return $endpoints;
});
add_filter('oembed_response_data', function ($data) {
    unset($data['author_name'], $data['author_url']);
    return $data;
});
add_action('template_redirect', function () {
    if (!is_user_logged_in() && (isset($_GET['author']) || is_author())) {
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }
}, 0);
remove_action('template_redirect', 'rest_output_link_header', 11);
remove_action('wp_head', 'rest_output_link_wp_head');
remove_action('wp_head', 'wp_oembed_add_discovery_links');

/* -------------------------------------------------------------------------
 * 5. CORS: only this site may call its own API with the visitor's cookies.
 *    WordPress core answered any Origin with Allow-Credentials: true.
 *    (Removed inside rest_api_init: core only adds its filter there.)
 * ---------------------------------------------------------------------- */
add_action('rest_api_init', function () {
    remove_filter('rest_pre_serve_request', 'rest_send_cors_headers');
    add_filter('rest_pre_serve_request', function ($value) {
        $origin = get_http_origin();
        if ($origin) {
            $home = wp_parse_url(home_url());
            $self = ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? '') . (isset($home['port']) ? ':' . $home['port'] : '');
            if (strtolower(untrailingslashit($origin)) === strtolower($self)) {
                header('Access-Control-Allow-Origin: ' . esc_url_raw($origin));
                header('Access-Control-Allow-Credentials: true');
            }
            header('Vary: Origin', false);
        }
        return $value;
    }, 15);
    // Another filter (the workspace's enquiry intake) may call core's permissive
    // rest_send_cors_headers() itself. Last word: a foreign origin never gets
    // credentials; it keeps a plain Allow-Origin only on the site's own public
    // form routes, and only for origins the workspace allows (the Vercel site).
    add_filter('rest_pre_serve_request', function ($value) {
        $origin = get_http_origin();
        if (!$origin || headers_sent()) {
            return $value;
        }
        $home = wp_parse_url(home_url());
        $self = ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? '') . (isset($home['port']) ? ':' . $home['port'] : '');
        if (strtolower(untrailingslashit($origin)) === strtolower($self)) {
            return $value;
        }
        header_remove('Access-Control-Allow-Credentials');
        $route    = isset($GLOBALS['wp']->query_vars['rest_route']) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
        $own_form = defined('WW_WS_REST_NS') && false !== strpos($route, WW_WS_REST_NS)
            && function_exists('ww_ws_origin_allowed') && ww_ws_origin_allowed($origin);
        if (!$own_form) {
            header_remove('Access-Control-Allow-Origin');
            header_remove('Access-Control-Allow-Methods');
        }
        return $value;
    }, 999);
}, 20);

/* -------------------------------------------------------------------------
 * 6. Security headers, on the site, the dashboard and the sign-in page.
 *    SAMEORIGIN (not DENY) because the Site Editor shows the site in a frame.
 * ---------------------------------------------------------------------- */
function kd_sec_headers() {
    if (headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    if (is_ssl()) {
        // Both only mean something over HTTPS (browsers ignore, and warn about, COOP on http).
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}
add_action('send_headers', 'kd_sec_headers');
add_action('admin_init', 'kd_sec_headers', 0);
add_action('login_init', 'kd_sec_headers', 0);
add_action('rest_api_init', 'kd_sec_headers', 0);
// The theme serves the site from template_redirect and exits, before send_headers on some paths.
add_action('template_redirect', 'kd_sec_headers', 0);

/* -------------------------------------------------------------------------
 * 7. Comments and WordPress posts are not part of these sites.
 *    The default "Hello world!" post and its comment were public through the
 *    REST API and the feed, and wp-comments-post.php accepted new comments -
 *    an open door for spam and stored-XSS attempts. All of it is closed.
 * ---------------------------------------------------------------------- */
add_filter('comments_open', '__return_false', 20);
add_filter('pings_open', '__return_false', 20);
add_filter('rest_allow_anonymous_comments', '__return_false');
add_filter('comments_array', '__return_empty_array', 20);
add_action('init', function () {
    if (isset($GLOBALS['pagenow']) && 'wp-comments-post.php' === $GLOBALS['pagenow']) {
        wp_die(esc_html__('Comments are closed on this site.'), '', array('response' => 403));
    }
}, 0);
add_filter('rest_endpoints', function ($endpoints) {
    if (current_user_can('moderate_comments')) {
        return $endpoints;
    }
    foreach (array_keys($endpoints) as $route) {
        if (0 === strpos($route, '/wp/v2/comments') || 0 === strpos($route, '/wp/v2/posts')) {
            unset($endpoints[$route]);
        }
    }
    return $endpoints;
});
foreach (array('do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom', 'do_feed_rss2_comments', 'do_feed_atom_comments') as $feed) {
    add_action($feed, function () {
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }, 1);
}
remove_action('wp_head', 'feed_links', 2);
remove_action('wp_head', 'feed_links_extra', 3);
add_action('admin_menu', function () {
    remove_menu_page('edit-comments.php');
}, 999);
add_action('admin_bar_menu', function ($bar) {
    $bar->remove_node('comments');
}, 999);

/* -------------------------------------------------------------------------
 * 8. Sign-in: throttling, and errors that do not confirm a username.
 *    Counted by the real peer address (REMOTE_ADDR) only - a spoofed
 *    X-Forwarded-For cannot reset it. Two counters:
 *      - this address + this username: 5 failures in 15 minutes locks that
 *        pair for 15 minutes (an attacker elsewhere cannot lock you out);
 *      - this address, any username: 20 failures locks the address.
 * ---------------------------------------------------------------------- */
const KD_SEC_PAIR_MAX = 5;
const KD_SEC_IP_MAX   = 20;
const KD_SEC_WINDOW   = 900;

function kd_sec_ip() {
    return isset($_SERVER['REMOTE_ADDR']) ? preg_replace('/[^0-9a-f:.]/i', '', (string) $_SERVER['REMOTE_ADDR']) : 'unknown';
}

function kd_sec_keys($username) {
    $ip = kd_sec_ip();
    return array(
        'pair' => 'kd_sec_fail_' . md5($ip . '|' . strtolower(trim((string) $username))),
        'ip'   => 'kd_sec_fail_ip_' . md5($ip),
    );
}

function kd_sec_locked($username) {
    $k = kd_sec_keys($username);
    return (int) get_transient($k['pair']) >= KD_SEC_PAIR_MAX || (int) get_transient($k['ip']) >= KD_SEC_IP_MAX;
}

function kd_sec_count_failure($username) {
    foreach (kd_sec_keys($username) as $key) {
        set_transient($key, (int) get_transient($key) + 1, KD_SEC_WINDOW);
    }
}

// After WordPress's own password check (20), which would otherwise replace this
// error with "invalid username", and before the two-step prompt (40): a locked
// sign-in is refused even with the right password.
add_filter('authenticate', function ($user, $username, $password) {
    if (!empty($username) && kd_sec_locked($username)) {
        return new WP_Error('kd_locked', __('Too many failed attempts. For your safety, sign-in is paused for 15 minutes.'));
    }
    return $user;
}, 30, 3);

add_action('wp_login_failed', function ($username) {
    kd_sec_count_failure($username);
});

add_action('wp_login', function ($login) {
    $k = kd_sec_keys($login);
    delete_transient($k['pair']);
}, 10, 1);

// One message for "no such user" and "wrong password".
add_filter('login_errors', function ($error) {
    global $errors;
    if (!($errors instanceof WP_Error)) {
        return $error;
    }
    $codes = $errors->get_error_codes();
    if (array_intersect($codes, array('invalid_username', 'invalid_email', 'incorrect_password'))) {
        return '<strong>' . esc_html__('Error:') . '</strong> ' . esc_html__('The username or password is not right.');
    }
    return $error;
});

/* -------------------------------------------------------------------------
 * 9. Two-step sign-in (the workspace's TOTP), made harder to get around.
 * ---------------------------------------------------------------------- */

// 9a. Guessing the six digits: 5 wrong codes and the pending sign-in is thrown
//     away (start again with the password - which is itself throttled above).
add_filter('authenticate', function ($user, $username, $password) {
    if (empty($_POST['ww_2fa_token']) || !isset($_POST['ww_2fa_code']) || !defined('WW_WS_2FA_PENDING_PREFIX')) {
        return $user;
    }
    $token = sanitize_text_field(wp_unslash($_POST['ww_2fa_token']));
    $key   = 'kd_sec_2fa_' . md5($token);
    $tries = (int) get_transient($key);
    if ($tries >= 5) {
        delete_transient(WW_WS_2FA_PENDING_PREFIX . $token);
        return new WP_Error('kd_2fa_locked', __('Too many wrong codes. Please sign in again.'));
    }
    set_transient($key, $tries + 1, 10 * MINUTE_IN_SECONDS);
    return $user;
}, 0, 3);

// 9b. Turning it off needs a current code, so a stolen session cannot switch it off.
add_action('admin_post_ww_ws_2fa_disable', function () {
    if (!function_exists('ww_ws_totp_verify')) {
        return;
    }
    check_admin_referer('ww_ws_2fa_disable');
    $uid    = get_current_user_id();
    $secret = get_user_meta($uid, 'ww_2fa_secret', true);
    $code   = isset($_POST['kd_code']) ? preg_replace('/\D/', '', wp_unslash($_POST['kd_code'])) : '';
    if ($secret && '' !== $code && ww_ws_totp_verify($secret, $code)) {
        return; // confirmed: the workspace's own handler turns it off
    }
    $wrong = '' !== $code;
    $nonce = wp_create_nonce('ww_ws_2fa_disable');
    nocache_headers();
    ?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Confirm</title>
    <style>body{font:15px/1.6 -apple-system,"Segoe UI",sans-serif;background:#f0f0f1;display:grid;place-items:center;min-height:100vh;margin:0}.b{background:#fff;padding:30px;max-width:360px;border:1px solid #dcdcde}input{width:100%;box-sizing:border-box;font-size:20px;letter-spacing:.18em;text-align:center;padding:10px;margin:10px 0 14px}button{width:100%;padding:10px}.e{color:#b32d2e}</style></head>
    <body><form class="b" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <h1 style="font-size:20px;margin:0 0 6px">Turn off two-step sign-in?</h1>
    <p>To confirm it is you, type the six digits your authenticator app shows now.</p>
    <?php if ($wrong) : ?><p class="e">That code was not right.</p><?php endif; ?>
    <input type="hidden" name="action" value="ww_ws_2fa_disable"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>">
    <input name="kd_code" inputmode="numeric" maxlength="6" autofocus required>
    <button type="submit">Turn off</button>
    <p><a href="<?php echo esc_url(get_edit_profile_url($uid)); ?>">Keep it on</a></p></form></body></html><?php
    exit;
}, 1);

// 9c. Required for every dashboard account. People who have not set it up are
//     sent to their profile to do it (they are signed in; nobody is locked out).
//     Administrators get a grace period, with a banner, before it is required.
if (!defined('KD_SEC_2FA_ADMIN_GRACE_DAYS')) {
    define('KD_SEC_2FA_ADMIN_GRACE_DAYS', 7);
}

function kd_sec_2fa_on($user_id) {
    return '1' === get_user_meta($user_id, 'ww_2fa_enabled', true);
}

/** 0 = not required yet; otherwise the time it became required. */
function kd_sec_2fa_required_since($user) {
    if (!($user instanceof WP_User) || !$user->exists() || (defined('WW_WS_DISABLE_2FA') && WW_WS_DISABLE_2FA) || !function_exists('ww_ws_totp_verify')) {
        return 0;
    }
    if (!in_array('administrator', (array) $user->roles, true)) {
        return 1; // Editors and Viewers: from their first sign-in
    }
    $first = (int) get_user_meta($user->ID, 'kd_sec_2fa_first_seen', true);
    if (!$first) {
        $first = time();
        update_user_meta($user->ID, 'kd_sec_2fa_first_seen', $first);
    }
    $due = $first + KD_SEC_2FA_ADMIN_GRACE_DAYS * DAY_IN_SECONDS;
    return time() >= $due ? $due : 0;
}

add_action('admin_init', function () {
    $user = wp_get_current_user();
    if (!$user->exists() || kd_sec_2fa_on($user->ID) || !kd_sec_2fa_required_since($user)) {
        return;
    }
    if (wp_doing_ajax()) {
        return; // heartbeat, media, autosave: never broken mid-screen
    }
    global $pagenow;
    $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
    if ('profile.php' === $pagenow || ('admin-post.php' === $pagenow && 0 === strpos($action, 'ww_ws_2fa_'))) {
        return;
    }
    wp_safe_redirect(add_query_arg('kd_2fa', 'required', admin_url('profile.php')) . '#ww-2fa');
    exit;
}, 1);

add_action('admin_notices', function () {
    $user = wp_get_current_user();
    if (!$user->exists() || kd_sec_2fa_on($user->ID) || !function_exists('ww_ws_totp_verify') || (defined('WW_WS_DISABLE_2FA') && WW_WS_DISABLE_2FA)) {
        return;
    }
    $since = kd_sec_2fa_required_since($user);
    $link  = '<a href="' . esc_url(admin_url('profile.php')) . '#ww-2fa">' . esc_html__('Set it up now') . '</a>';
    if ($since) {
        echo '<div class="notice notice-error"><p><strong>' . esc_html__('Two-step sign-in is required for this account.') . '</strong> '
            . esc_html__('Scroll down to "Two-factor authentication", add the key to Google Authenticator, Authy or 1Password, and type the six digits to turn it on. The rest of the dashboard opens as soon as it is on.') . '</p></div>';
        return;
    }
    $first = (int) get_user_meta($user->ID, 'kd_sec_2fa_first_seen', true);
    $days  = max(1, (int) ceil(($first + KD_SEC_2FA_ADMIN_GRACE_DAYS * DAY_IN_SECONDS - time()) / DAY_IN_SECONDS));
    echo '<div class="notice notice-warning"><p><strong>' . esc_html__('Protect this administrator account with two-step sign-in.') . '</strong> '
        . esc_html(sprintf(_n('It becomes required in %d day.', 'It becomes required in %d days.', $days), $days)) . ' ' . $link . '</p></div>';
});

// A stable anchor for "Set it up now" (the workspace prints the section heading).
add_action('show_user_profile', function () {
    echo '<span id="ww-2fa"></span>';
}, 9);

/* -------------------------------------------------------------------------
 * 10. There is always an administrator.
 *     The last administrator cannot be deleted, removed or demoted - the way
 *     a site ends up with nobody able to manage it.
 * ---------------------------------------------------------------------- */
function kd_sec_admin_count() {
    $q = new WP_User_Query(array('role' => 'administrator', 'fields' => 'ID', 'number' => 2));
    return (int) $q->get_total();
}

add_filter('map_meta_cap', function ($caps, $cap, $user_id, $args) {
    if (!in_array($cap, array('delete_user', 'remove_user'), true) || empty($args[0])) {
        return $caps;
    }
    $target = get_userdata((int) $args[0]);
    if ($target && in_array('administrator', (array) $target->roles, true) && kd_sec_admin_count() <= 1) {
        return array('do_not_allow');
    }
    return $caps;
}, 10, 4);

add_action('user_profile_update_errors', function ($errors, $update, $user) {
    if (!$update || empty($user->ID) || !isset($_POST['role'])) {
        return;
    }
    $current = get_userdata($user->ID);
    $new     = sanitize_key(wp_unslash($_POST['role']));
    if ($current && in_array('administrator', (array) $current->roles, true) && 'administrator' !== $new && kd_sec_admin_count() <= 1) {
        $errors->add('kd_last_admin', __('This is the only administrator. Make someone else an administrator first.'));
    }
}, 10, 3);

/* -------------------------------------------------------------------------
 * 11. Passwords: at least 12 characters, with letters and numbers or symbols,
 *     whenever one is set in the dashboard or through a reset link.
 * ---------------------------------------------------------------------- */
function kd_sec_weak_password($pass) {
    $pass = (string) $pass;
    if (strlen($pass) < 12) {
        return true;
    }
    $classes = (int) (bool) preg_match('/[a-z]/', $pass) + (int) (bool) preg_match('/[A-Z]/', $pass)
             + (int) (bool) preg_match('/\d/', $pass) + (int) (bool) preg_match('/[^A-Za-z0-9]/', $pass);
    return $classes < 3;
}
add_action('user_profile_update_errors', function ($errors, $update, $user) {
    $pass = isset($_POST['pass1']) ? (string) wp_unslash($_POST['pass1']) : '';
    if ('' !== $pass && kd_sec_weak_password($pass)) {
        $errors->add('kd_weak_password', __('Use a password of at least 12 characters mixing three of: lower-case, upper-case, numbers, symbols. "Generate password" makes one.'));
    }
}, 9, 3);
add_action('validate_password_reset', function ($errors) {
    $pass = isset($_POST['pass1']) ? (string) wp_unslash($_POST['pass1']) : '';
    if ('' !== $pass && kd_sec_weak_password($pass)) {
        $errors->add('kd_weak_password', __('Use a password of at least 12 characters mixing three of: lower-case, upper-case, numbers, symbols.'));
    }
});
// The "Confirm use of weak password" box would let someone skip the rule above.
add_action('admin_head', function () {
    echo '<style>.pw-weak{display:none!important}</style>';
});
add_action('login_head', function () {
    echo '<style>.pw-weak{display:none!important}</style>';
});

/* -------------------------------------------------------------------------
 * 12. Sessions: signing in does not last forever.
 *     "Remember me" keeps someone signed in for 14 days rather than WordPress's
 *     default; an ordinary sign-in lasts 12 hours.
 * ---------------------------------------------------------------------- */
add_filter('auth_cookie_expiration', function ($length, $user_id, $remember) {
    return $remember ? 14 * DAY_IN_SECONDS : 12 * HOUR_IN_SECONDS;
}, 10, 3);

/* -------------------------------------------------------------------------
 * 13. The WhatsApp webhook refuses unsigned messages.
 *     Without an app secret saved, the workspace accepted any POST - anyone
 *     who found the address could put invented "customer replies" into an
 *     enquiry and open a 24-hour messaging window. Until the secret is saved
 *     (Site Settings > WhatsApp), incoming webhook posts are refused.
 * ---------------------------------------------------------------------- */
add_filter('rest_pre_dispatch', function ($result, $server, $request) {
    if (is_wp_error($result) || 'POST' !== $request->get_method() || !defined('WW_WS_REST_NS')) {
        return $result;
    }
    if ('/' . WW_WS_REST_NS . '/whatsapp' !== untrailingslashit((string) $request->get_route())) {
        return $result;
    }
    if (function_exists('ww_ws_setting') && '' === (string) ww_ws_setting('wa_app_secret')) {
        return new WP_Error('kd_wa_unsigned', 'WhatsApp webhook is not set up: add the app secret in Site Settings first.', array('status' => 403));
    }
    return $result;
}, 5, 3);

/* -------------------------------------------------------------------------
 * 14. The public enquiry form checks what it is given, before anything else.
 *     Found by attacking it: a list or object where text belongs crashed the
 *     endpoint (a 500 with the PHP error in the reply - and a crash anyone
 *     can repeat), and an email address carrying "

Bcc: ..." was stored.
 *     Now: text only, no line breaks in name / email / phone, a real email
 *     address when one is given, and sane sizes.
 * ---------------------------------------------------------------------- */
add_filter('rest_pre_dispatch', function ($result, $server, $request) {
    if (is_wp_error($result) || 'POST' !== $request->get_method() || !defined('WW_WS_REST_NS')) {
        return $result;
    }
    if ('/' . WW_WS_REST_NS . '/enquiry' !== untrailingslashit((string) $request->get_route())) {
        return $result;
    }
    $body = $request->get_json_params();
    if (!is_array($body)) {
        $body = $request->get_params();
    }
    $fields = isset($body['fields']) && is_array($body['fields']) ? $body['fields'] : $body;
    unset($body['fields']);
    $all = array_merge((array) $body, (array) $fields);
    $bad = function ($msg, $code = 400) {
        return new WP_Error('kd_bad_enquiry', $msg, array('status' => $code));
    };
    if (count($all) > 40) {
        return $bad('That form has too many fields.');
    }
    foreach ($all as $key => $value) {
        if (null === $value || is_bool($value)) {
            continue;
        }
        if (!is_scalar($value)) {
            return $bad('Please fill in the form again - one of the answers was not text.');
        }
        if (strlen((string) $value) > 5000) {
            return $bad('One of the answers is too long.');
        }
        if (in_array(strtolower((string) $key), array('name', 'email', 'phone', 'dialcode', 'brand', 'company', 'subject'), true)
            && preg_match('/[

]/', (string) $value)) {
            return $bad('Please keep that answer on one line.', 422);
        }
    }
    foreach (array('email', 'Email') as $k) {
        if (isset($all[$k]) && '' !== trim((string) $all[$k]) && !is_email(trim((string) $all[$k]))) {
            return $bad('That email address does not look right. Please check it.', 422);
        }
    }
    return $result;
}, 4, 3);

/* -------------------------------------------------------------------------
 * 15. A QR code for setting up two-step sign-in.
 *     The profile screen only showed a long setup key to type in. Most people
 *     scan. The code is drawn in the browser from the setup link already on
 *     the page (qrcode-generator, MIT, kept in mu-plugins/kd-security/ - no
 *     third-party script is loaded into the dashboard).
 * ---------------------------------------------------------------------- */
add_action('admin_enqueue_scripts', function ($hook) {
    if ('profile.php' !== $hook || !file_exists(WPMU_PLUGIN_DIR . '/kd-security/qrcode.js')) {
        return;
    }
    wp_enqueue_script('kd-sec-qr', WPMU_PLUGIN_URL . '/kd-security/qrcode.js', array(), '1.4.4', true);
    wp_add_inline_script('kd-sec-qr', <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
  var code = [].slice.call(document.querySelectorAll('code')).filter(function (c) { return /^otpauth:\/\/totp\//.test(c.textContent.trim()); })[0];
  if (!code || typeof qrcode !== 'function') return;
  var qr = qrcode(0, 'M'); qr.addData(code.textContent.trim()); qr.make();
  var box = document.createElement('div');
  box.style.cssText = 'display:flex;align-items:center;gap:18px;margin:6px 0 14px';
  box.innerHTML = '<div style="background:#fff;padding:8px;border:1px solid #dcdcde;line-height:0">' + qr.createSvgTag({ cellSize: 5, margin: 0, scalable: false }) + '</div>'
    + '<p class="description" style="max-width:320px;margin:0">Scan this with Google Authenticator, Authy or 1Password (Add account &rarr; Scan a QR code). Then type the six digits it shows below and press <strong>Turn on</strong>.</p>';
  var cell = code.closest('td');
  if (cell) cell.insertBefore(box, cell.firstChild);
});
JS
    );
    // The workspace prints its "Turn on" form inside WordPress's own profile
    // <form>. Browsers drop a form nested in a form, so the button (and Enter)
    // submitted the PROFILE instead - two-step sign-in could never be turned on.
    // Send the code, the section's own nonce and its action on their own.
    wp_add_inline_script('kd-sec-qr', <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
  var act = [].slice.call(document.querySelectorAll('input[name="action"]')).filter(function (i) { return i.value === 'ww_ws_2fa_enable'; })[0];
  if (!act) return;
  var cell = act.closest('td') || act.parentNode;
  var code = cell.querySelector('input[name="code"]');
  var nonce = cell.querySelector('input[name="_wpnonce"]');
  var button = [].slice.call(cell.querySelectorAll('button, input[type=submit]')).filter(function (b) { return /turn on/i.test(b.textContent || b.value); })[0];
  if (!code || !nonce || !button) return;
  function send(e) {
    if (e) e.preventDefault();
    var f = document.createElement('form');
    f.method = 'post';
    f.action = act.form ? act.form.getAttribute('action').replace(/profile\.php.*$/, 'admin-post.php') : 'admin-post.php';
    [['action', 'ww_ws_2fa_enable'], ['_wpnonce', nonce.value], ['code', code.value.replace(/\D/g, '')]].forEach(function (p) {
      var i = document.createElement('input'); i.type = 'hidden'; i.name = p[0]; i.value = p[1]; f.appendChild(i);
    });
    document.body.appendChild(f);
    f.submit();
  }
  button.type = 'button';
  button.addEventListener('click', send);
  code.addEventListener('keydown', function (e) { if (e.key === 'Enter') send(e); });
});
JS
    );
});
