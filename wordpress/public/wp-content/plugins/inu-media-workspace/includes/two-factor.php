<?php
/**
 * Two-step sign-in by email.
 *
 * Password first, then a six-digit code sent to the account's own email
 * address. No authenticator app (that version was replaced on 13 Dec 2026 at
 * the owner's request; it is in backups/wordpress-2026-12-13).
 *
 * How it switches on
 * ------------------
 * A code that never arrives locks everybody out, so nothing is enforced until
 * email is PROVEN to work: an administrator opens Users > Sign-in codes, has a
 * code sent, and types it back. From that moment every account that signs in
 * on wp-login.php needs a code. Until then the password alone signs in, and
 * administrators see a reminder on every dashboard screen.
 *
 * After that it fails closed: if the mail server refuses, nobody gets in
 * without a recovery code. Those are shown once, when it is switched on.
 *
 * Names kept on purpose
 * ---------------------
 * mu-plugins/kd-security.php (shared with other sites) throws a sign-in away
 * after five wrong codes. It finds it by WW_WS_2FA_PENDING_PREFIX and the
 * fields ww_2fa_token / ww_2fa_code. Its authenticator-app rules look for
 * ww_ws_totp_verify() and step aside when it does not exist - do not define it.
 *
 * Locked out? Add this to wp-config.php, sign in, fix it, remove it:
 *
 *     define('WW_WS_DISABLE_2FA', true);
 */

defined('ABSPATH') || exit;

const WW_WS_2FA_ENABLED        = 'ww_2fa_enabled';   // read by kd-team-access's Users column
const WW_WS_2FA_RECOVERY       = 'ww_2fa_recovery';
const WW_WS_2FA_PENDING_PREFIX = 'ww_2fa_pending_';
const WW_WS_2FA_READY          = 'ww_ws_2fa_email_ready';
const WW_WS_2FA_LIFETIME       = 600; // ten minutes: long enough for slow mail
const WW_WS_2FA_RESEND_WAIT    = 60;
const WW_WS_2FA_MAX_SENDS      = 6;   // per account, per 15 minutes

function ww_ws_2fa_disabled() {
    return defined('WW_WS_DISABLE_2FA') && WW_WS_DISABLE_2FA;
}

/** Has an administrator proved that a code arrives? */
function ww_ws_2fa_ready() {
    return (bool) get_option(WW_WS_2FA_READY);
}

function ww_ws_2fa_is_login_page() {
    return isset($GLOBALS['pagenow']) && 'wp-login.php' === $GLOBALS['pagenow'];
}

/** An address mail can actually reach. LocalWP's dev-email@wpengine.local cannot be. */
function ww_ws_2fa_usable_email($email) {
    return is_email($email) && !preg_match('/\.(local|localhost|test|invalid|example)$/i', $email);
}

/** someone@example.com -> so*****@example.com */
function ww_ws_2fa_mask($email) {
    list($name, $host) = array_pad(explode('@', (string) $email, 2), 2, '');
    return substr($name, 0, 2) . str_repeat('*', max(3, strlen($name) - 2)) . '@' . $host;
}

/* -------------------------------------------------------------------------
 * Codes
 * ---------------------------------------------------------------------- */

/** Only a keyed hash is stored, tied to the one sign-in it was made for. */
function ww_ws_2fa_hash($code, $token) {
    return hash_hmac('sha256', $code . '|' . $token, wp_salt('auth'));
}

function ww_ws_2fa_send_code($user_id, $email, $token) {
    $counter = 'ww_2fa_sends_' . $user_id;
    $sends   = (int) get_transient($counter);
    if ($sends >= WW_WS_2FA_MAX_SENDS) {
        return array('ok' => false, 'error' => 'Too many codes were asked for. Wait 15 minutes and try again.');
    }
    set_transient($counter, $sends + 1, 15 * MINUTE_IN_SECONDS);

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $sent = ww_ws_send_email(
        $email,
        $code . ' is your INU Media sign-in code',
        "Your INU Media sign-in code is:\n\n    " . $code . "\n\n"
        . "It works once, for the next 10 minutes.\n\n"
        . "If you are not signing in right now, somebody else has your password. Change it, and do not share this code.\n"
    );
    if (!$sent['ok']) {
        return $sent;
    }
    return array('ok' => true, 'error' => '', 'hash' => ww_ws_2fa_hash($code, $token));
}

/* -------------------------------------------------------------------------
 * Recovery codes - for the day email is down. Stored hashed, each works once.
 * ---------------------------------------------------------------------- */

function ww_ws_2fa_generate_recovery_codes($user_id, $count = 8) {
    $plain  = array();
    $hashed = array();
    for ($i = 0; $i < $count; $i++) {
        $code     = strtoupper(bin2hex(random_bytes(4)));
        $code     = substr($code, 0, 4) . '-' . substr($code, 4, 4);
        $plain[]  = $code;
        $hashed[] = wp_hash_password($code);
    }
    update_user_meta($user_id, WW_WS_2FA_RECOVERY, $hashed);
    return $plain;
}

function ww_ws_2fa_consume_recovery_code($user_id, $code) {
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code));
    if (8 !== strlen($code)) {
        return false;
    }
    $code   = substr($code, 0, 4) . '-' . substr($code, 4, 4);
    $hashed = get_user_meta($user_id, WW_WS_2FA_RECOVERY, true);
    if (!is_array($hashed)) {
        return false;
    }
    foreach ($hashed as $i => $stored) {
        if (wp_check_password($code, $stored)) {
            unset($hashed[$i]);
            update_user_meta($user_id, WW_WS_2FA_RECOVERY, array_values($hashed));
            return true;
        }
    }
    return false;
}

/* -------------------------------------------------------------------------
 * Signing in
 * ---------------------------------------------------------------------- */

/** Runs first: a typed code finishes (or refuses) a sign-in already on hold. */
add_filter('authenticate', function ($user, $username, $password) {
    if (ww_ws_2fa_disabled() || !ww_ws_2fa_is_login_page() || empty($_POST['ww_2fa_token'])) {
        return $user;
    }
    if (is_wp_error($user)) {
        return $user; // kd-security: too many wrong codes
    }

    $expired = new WP_Error('ww_2fa_expired', __('That took too long. Please sign in again.', 'inu-media'));
    $token   = sanitize_text_field(wp_unslash($_POST['ww_2fa_token']));
    $pending = get_transient(WW_WS_2FA_PENDING_PREFIX . $token);
    if (!is_array($pending) || empty($pending['user']) || $pending['expires'] < time()) {
        return $expired;
    }
    $account = get_userdata($pending['user']);
    if (!$account) {
        return $expired;
    }

    if (isset($_POST['ww_2fa_resend'])) {
        $wait = $pending['sent'] + WW_WS_2FA_RESEND_WAIT - time();
        if ($wait > 0) {
            ww_ws_2fa_render_prompt($token, $account, sprintf('Please wait %d seconds before asking for another code.', $wait), true);
        }
        $result = ww_ws_2fa_send_code($account->ID, $account->user_email, $token);
        if ($result['ok']) {
            $pending = array('user' => $account->ID, 'hash' => $result['hash'], 'sent' => time(), 'expires' => time() + WW_WS_2FA_LIFETIME);
            set_transient(WW_WS_2FA_PENDING_PREFIX . $token, $pending, WW_WS_2FA_LIFETIME);
            ww_ws_2fa_render_prompt($token, $account, 'A new code is on its way. The old one no longer works.');
        }
        ww_ws_2fa_render_prompt($token, $account, $result['error'], true);
    }

    $typed  = isset($_POST['ww_2fa_code']) ? (string) wp_unslash($_POST['ww_2fa_code']) : '';
    $digits = preg_replace('/\D/', '', $typed);
    $ok     = $pending['hash'] && 6 === strlen($digits) && hash_equals($pending['hash'], ww_ws_2fa_hash($digits, $token));
    if (!$ok) {
        $ok = ww_ws_2fa_consume_recovery_code($account->ID, $typed);
    }
    if (!$ok) {
        ww_ws_2fa_render_prompt($token, $account, 'That code was not right. Check the newest email and try again.', true);
    }

    delete_transient(WW_WS_2FA_PENDING_PREFIX . $token);
    update_user_meta($account->ID, WW_WS_2FA_ENABLED, '1');
    return $account;
}, 1, 3);

/** Runs after WordPress's own password check: right password, now the code. */
add_filter('authenticate', function ($user, $username, $password) {
    if (ww_ws_2fa_disabled() || !ww_ws_2fa_is_login_page() || !empty($_POST['ww_2fa_token'])) {
        return $user;
    }
    if (!($user instanceof WP_User) || !ww_ws_2fa_ready()) {
        return $user;
    }

    $token  = wp_generate_password(32, false, false);
    $result = ww_ws_2fa_usable_email($user->user_email)
        ? ww_ws_2fa_send_code($user->ID, $user->user_email, $token)
        : array('ok' => false, 'error' => 'This account has no working email address. Ask an administrator to correct it, or use a recovery code.');

    // On hold even when the email failed, so a recovery code can still be used.
    set_transient(WW_WS_2FA_PENDING_PREFIX . $token, array(
        'user'    => $user->ID,
        'hash'    => $result['ok'] ? $result['hash'] : '',
        'sent'    => $result['ok'] ? time() : 0,
        'expires' => time() + WW_WS_2FA_LIFETIME,
    ), WW_WS_2FA_LIFETIME);

    if (!$result['ok']) {
        error_log('INU sign-in code was not sent: ' . $result['error']);
        $message = ww_ws_2fa_usable_email($user->user_email) && 0 !== strpos($result['error'], 'Too many')
            ? 'The code could not be emailed. Try "Send a new code", or use a recovery code.'
            : $result['error'];
        ww_ws_2fa_render_prompt($token, $user, $message, true);
    }
    ww_ws_2fa_render_prompt($token, $user);
}, 40, 3);

/** The one screen this adds. Ends the request. */
function ww_ws_2fa_render_prompt($token, $user, $message = '', $is_error = false) {
    // Carried through, or "Remember me" and the page they wanted would be lost.
    $redirect = isset($_REQUEST['redirect_to']) ? (string) wp_unslash($_REQUEST['redirect_to']) : '';
    $remember = !empty($_POST['rememberme']);
    $pending  = get_transient(WW_WS_2FA_PENDING_PREFIX . $token);
    $was_sent = is_array($pending) && '' !== $pending['hash'];
    nocache_headers();
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo $was_sent ? 'Check your email' : 'Sign-in code'; ?> &rsaquo; INU Media</title>
<style>
  *{box-sizing:border-box}
  body{background:#080807;color:#f4f1ea;font:15px/1.6 -apple-system,"Segoe UI",Roboto,sans-serif;margin:0;padding:24px;display:grid;place-items:center;min-height:100vh}
  .box{max-width:400px;width:100%;padding:36px 32px;background:#121210;border:1px solid #2b2a26;border-radius:10px}
  h1{font-weight:600;font-size:24px;line-height:1.25;margin:0 0 8px}
  p{color:#b9b4a8;margin:0 0 22px}
  p strong{color:#f4f1ea;font-weight:600;overflow-wrap:anywhere}
  .msg{padding:10px 12px;border-radius:6px;font-size:14px;margin:0 0 18px;background:#1d2a1f;color:#bfe5c6}
  .msg.bad{background:#341a14;color:#ffc9b5}
  label{display:block;font-size:13px;color:#b9b4a8;margin:0 0 6px}
  input[type=text]{width:100%;padding:13px 12px;font-size:24px;letter-spacing:.2em;text-align:center;color:#fff;background:#080807;border:1px solid #45423b;border-radius:6px;margin:0 0 16px}
  button{font:inherit;cursor:pointer;border-radius:6px}
  .go{width:100%;padding:13px;background:#ff7a0f;color:#140a00;border:0;font-weight:600}
  .go:hover{background:#ff9138}
  .alt{display:flex;justify-content:space-between;gap:12px;margin:18px 0 0;font-size:14px}
  .link,.alt a{background:none;border:0;padding:0;color:#ff9a4a;text-decoration:underline}
  :focus-visible{outline:2px solid #ff9a4a;outline-offset:2px}
  .small{font-size:13px;margin:20px 0 0}
</style>
</head>
<body>
  <main class="box">
    <?php if ($was_sent) : ?>
    <h1>Check your email</h1>
    <p>We sent a six-digit code to <strong><?php echo esc_html(ww_ws_2fa_mask($user->user_email)); ?></strong>. It works for 10 minutes.</p>
    <?php else : ?>
    <h1>No code was sent</h1>
    <?php endif; ?>
    <?php if ('' !== $message) : ?><div class="msg<?php echo $is_error ? ' bad' : ''; ?>" role="alert"><?php echo esc_html($message); ?></div><?php endif; ?>
    <form method="post" action="<?php echo esc_url(site_url('wp-login.php', 'login_post')); ?>">
      <input type="hidden" name="ww_2fa_token" value="<?php echo esc_attr($token); ?>">
      <?php if ('' !== $redirect) : ?><input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect); ?>"><?php endif; ?>
      <?php if ($remember) : ?><input type="hidden" name="rememberme" value="forever"><?php endif; ?>
      <label for="code">Sign-in code</label>
      <input type="text" id="code" name="ww_2fa_code" inputmode="numeric" autocomplete="one-time-code" maxlength="9" autofocus>
      <button class="go" type="submit">Sign in</button>
      <div class="alt">
        <button class="link" type="submit" name="ww_2fa_resend" value="1">Send a new code</button>
        <a href="<?php echo esc_url(wp_login_url()); ?>">Start over</a>
      </div>
    </form>
    <p class="small"><?php echo $was_sent ? 'Nothing after a minute? Look in Spam. ' : ''; ?>A recovery code also works here.</p>
  </main>
</body>
</html>
    <?php
    exit;
}

/* -------------------------------------------------------------------------
 * Setting it up: Users > Sign-in codes
 * ---------------------------------------------------------------------- */

function ww_ws_2fa_setup_url() {
    return admin_url('users.php?page=ww-signin-codes');
}

add_action('admin_menu', function () {
    $hook = add_users_page('Sign-in codes', 'Sign-in codes', 'manage_options', 'ww-signin-codes', 'ww_ws_2fa_setup_screen');
    add_action('load-' . $hook, 'ww_ws_2fa_setup_handle');
});

function ww_ws_2fa_setup_back($state) {
    wp_safe_redirect(add_query_arg('state', $state, ww_ws_2fa_setup_url()));
    exit;
}

function ww_ws_2fa_setup_handle() {
    if ('POST' !== $_SERVER['REQUEST_METHOD'] || empty($_POST['ww_step'])) {
        return;
    }
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_2fa_setup');
    $uid  = get_current_user_id();
    $key  = 'ww_2fa_setup_' . $uid;
    $step = sanitize_key(wp_unslash($_POST['ww_step']));

    if ('recovery' === $step && ww_ws_2fa_ready()) {
        set_transient('ww_2fa_new_codes_' . $uid, ww_ws_2fa_generate_recovery_codes($uid), 5 * MINUTE_IN_SECONDS);
        ww_ws_2fa_setup_back('codes');
    }

    if ('cancel' === $step) {
        delete_transient($key);
        ww_ws_2fa_setup_back('');
    }

    if ('send' === $step) {
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $gmail = isset($_POST['gmail']) ? sanitize_email(wp_unslash($_POST['gmail'])) : '';
        $pass  = isset($_POST['app_password']) ? preg_replace('/\s+/', '', (string) wp_unslash($_POST['app_password'])) : '';

        $fail = function ($error) use ($uid, $email, $gmail) {
            set_transient('ww_2fa_setup_error_' . $uid, array('error' => $error, 'email' => $email, 'gmail' => $gmail), 5 * MINUTE_IN_SECONDS);
            ww_ws_2fa_setup_back('failed');
        };

        if (!ww_ws_2fa_usable_email($email)) {
            $fail('Type the email address you want your codes sent to.');
        }
        $owner = email_exists($email);
        if ($owner && (int) $owner !== $uid) {
            $fail('Another account on this site already uses that email address.');
        }

        $settings = ww_ws_settings();
        if ('' !== $pass) {
            if (!is_email($gmail)) {
                $fail('Type the Gmail address the App Password belongs to.');
            }
            if (!preg_match('/^[a-z]{16}$/i', $pass)) {
                $fail('That does not look like a Google App Password. It is 16 letters, not your normal Gmail password.');
            }
            $settings = array_merge($settings, array(
                'email_mode'  => 'smtp',
                'smtp_host'   => 'smtp.gmail.com',
                'smtp_port'   => '587',
                'smtp_secure' => 'tls',
                'smtp_user'   => $gmail,
                'smtp_pass'   => $pass,
                'from_email'  => $gmail, // Gmail sends as the account it signed in with
            ));
            update_option(WW_WS_INTEGRATIONS, $settings, false);
        } elseif ('smtp' !== $settings['email_mode'] || '' === $settings['smtp_host']) {
            $fail('Add the Gmail address and its App Password, so the site can send email.');
        }

        $token  = wp_generate_password(32, false, false);
        $result = ww_ws_2fa_send_code($uid, $email, $token);
        if (!$result['ok']) {
            $hint = false !== stripos($result['error'], 'authenticate')
                ? ' Google did not accept the address and App Password together. Make a new App Password and paste it again.'
                : '';
            $fail('The code could not be sent.' . $hint . ' (' . $result['error'] . ')');
        }
        set_transient($key, array('email' => $email, 'token' => $token, 'hash' => $result['hash'], 'tries' => 0), WW_WS_2FA_LIFETIME);
        ww_ws_2fa_setup_back('sent');
    }

    if ('confirm' === $step) {
        $setup = get_transient($key);
        if (!is_array($setup)) {
            ww_ws_2fa_setup_back('expired');
        }
        $code = isset($_POST['code']) ? preg_replace('/\D/', '', (string) wp_unslash($_POST['code'])) : '';
        if (!hash_equals($setup['hash'], ww_ws_2fa_hash($code, $setup['token']))) {
            if (++$setup['tries'] >= 5) {
                delete_transient($key);
                ww_ws_2fa_setup_back('expired');
            }
            set_transient($key, $setup, WW_WS_2FA_LIFETIME);
            ww_ws_2fa_setup_back('wrong');
        }

        // Proven: this person reads that inbox, and this site can reach it.
        $user = wp_get_current_user();
        if (strtolower($user->user_email) !== strtolower($setup['email'])) {
            // Core writes to the OLD address about the change; skip it only when that address is not real.
            if (!ww_ws_2fa_usable_email($user->user_email)) {
                add_filter('send_email_change_email', '__return_false');
            }
            $saved = wp_update_user(array('ID' => $uid, 'user_email' => $setup['email']));
            if (is_wp_error($saved)) {
                set_transient('ww_2fa_setup_error_' . $uid, array('error' => $saved->get_error_message(), 'email' => $setup['email'], 'gmail' => ''), 5 * MINUTE_IN_SECONDS);
                ww_ws_2fa_setup_back('failed');
            }
        }
        delete_transient($key);
        delete_user_meta($uid, 'ww_2fa_secret'); // left over from the authenticator app
        update_user_meta($uid, WW_WS_2FA_ENABLED, '1');
        update_option(WW_WS_2FA_READY, array('time' => time(), 'by' => $uid), false);
        set_transient('ww_2fa_new_codes_' . $uid, ww_ws_2fa_generate_recovery_codes($uid), 5 * MINUTE_IN_SECONDS);
        ww_ws_2fa_setup_back('on');
    }
}

function ww_ws_2fa_setup_screen() {
    $user    = wp_get_current_user();
    $ready   = ww_ws_2fa_ready();
    $state   = isset($_GET['state']) ? sanitize_key(wp_unslash($_GET['state'])) : '';
    $setup   = get_transient('ww_2fa_setup_' . $user->ID);
    $failed  = 'failed' === $state ? get_transient('ww_2fa_setup_error_' . $user->ID) : false;
    $current = ww_ws_settings();
    $has_smtp = 'smtp' === $current['email_mode'] && '' !== $current['smtp_host'];

    echo '<div class="wrap"><h1>Sign-in codes</h1>';

    if ($failed) {
        echo '<div class="notice notice-error inline"><p>' . esc_html($failed['error']) . '</p></div>';
    } elseif ('wrong' === $state) {
        echo '<div class="notice notice-error inline"><p>That code was not right. Use the newest email.</p></div>';
    } elseif ('expired' === $state) {
        echo '<div class="notice notice-error inline"><p>That code has expired. Send a new one.</p></div>';
    }

    $codes = get_transient('ww_2fa_new_codes_' . $user->ID);
    if ($codes && in_array($state, array('on', 'codes'), true)) {
        delete_transient('ww_2fa_new_codes_' . $user->ID);
        echo '<div class="notice notice-success inline"><p><strong>' . ('on' === $state ? 'Email codes are on. ' : '') . 'Save these recovery codes now.</strong> '
            . 'Each one signs you in once if the email does not arrive. They are not shown again.</p><p><code style="font-size:15px;line-height:2;background:none">'
            . implode('</code> &nbsp; <code style="font-size:15px;line-height:2;background:none">', array_map('esc_html', $codes)) . '</code></p></div>';
    }

    echo '<form method="post" action="' . esc_url(ww_ws_2fa_setup_url()) . '" style="max-width:720px">';
    wp_nonce_field('ww_ws_2fa_setup');

    if (is_array($setup)) {
        echo '<h2>Type the code we just emailed</h2>';
        echo '<p>It went to <strong>' . esc_html($setup['email']) . '</strong>. Nothing after a minute? Look in Spam.</p>';
        echo '<p><label for="ww-code" class="screen-reader-text">Code</label><input type="text" id="ww-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus style="font-size:22px;letter-spacing:.2em;text-align:center;width:9em"></p>';
        echo '<p><button class="button button-primary" name="ww_step" value="confirm">Turn on email codes</button> ';
        echo '<button class="button" name="ww_step" value="cancel">Go back</button></p></form></div>';
        return;
    }

    if ($ready) {
        echo '<p><strong>On.</strong> Every sign-in needs the password and a code sent to that account\'s email. Yours go to <strong>' . esc_html($user->user_email) . '</strong>.</p>';
        echo '<p><button class="button" name="ww_step" value="recovery">Make new recovery codes</button></p>';
        echo '<h2>Change the email address</h2>';
    } else {
        echo '<p>After your password, WordPress emails you a six-digit code. No app needed. This turns on once you have received a code and typed it here.</p>';
    }

    $email = $failed ? $failed['email'] : (ww_ws_2fa_usable_email($user->user_email) ? $user->user_email : '');
    $gmail = $failed ? $failed['gmail'] : (false !== stripos($current['smtp_host'], 'gmail') ? $current['smtp_user'] : '');
    echo '<table class="form-table" role="presentation">';
    echo '<tr><th><label for="ww-email">Send my codes to</label></th><td><input type="email" class="regular-text" id="ww-email" name="email" value="' . esc_attr($email) . '" required></td></tr>';
    echo '<tr><th><label for="ww-gmail">Gmail that sends them</label></th><td><input type="email" class="regular-text" id="ww-gmail" name="gmail" value="' . esc_attr($gmail) . '"><p class="description">Can be the same address.</p></td></tr>';
    echo '<tr><th><label for="ww-pass">Its App Password</label></th><td><input type="password" class="regular-text" id="ww-pass" name="app_password" autocomplete="off"><p class="description">'
        . ($has_smtp ? 'Leave empty to keep the sender already saved. ' : '')
        . '16 letters from Google, not your Gmail password. <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">Get one from Google</a> (2-Step Verification must be on for that Gmail).</p></td></tr>';
    echo '</table><p><button class="button button-primary" name="ww_step" value="send">Send me a code</button></p></form></div>';
}

/* -------------------------------------------------------------------------
 * The profile screen, and the reminder
 * ---------------------------------------------------------------------- */

function ww_ws_2fa_profile_section($profile_user) {
    echo '<h2>Two-step sign-in</h2><table class="form-table" role="presentation"><tr><th>Email codes</th><td>';
    if (ww_ws_2fa_ready()) {
        echo 'On. Codes go to <strong>' . esc_html($profile_user->user_email) . '</strong>.';
        if (!ww_ws_2fa_usable_email($profile_user->user_email)) {
            echo ' <span style="color:#b32d2e">That address cannot receive email, so this account cannot sign in. Change it.</span>';
        }
    } else {
        echo 'Not set up yet.';
    }
    if (current_user_can('manage_options')) {
        echo ' <a href="' . esc_url(ww_ws_2fa_setup_url()) . '">' . (ww_ws_2fa_ready() ? 'Manage' : 'Set it up') . '</a>';
    }
    echo '</td></tr></table>';
}
add_action('show_user_profile', 'ww_ws_2fa_profile_section');
add_action('edit_user_profile', 'ww_ws_2fa_profile_section');

add_action('admin_notices', function () {
    if (ww_ws_2fa_ready() || ww_ws_2fa_disabled() || !current_user_can('manage_options')) {
        return;
    }
    $screen = get_current_screen();
    if ($screen && 'users_page_ww-signin-codes' === $screen->id) {
        return;
    }
    echo '<div class="notice notice-warning"><p><strong>Only a password protects this dashboard.</strong> <a href="' . esc_url(ww_ws_2fa_setup_url()) . '">Set up email sign-in codes</a> before this site goes online.</p></div>';
});
