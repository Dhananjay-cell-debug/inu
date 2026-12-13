<?php
/**
 * Instagram's official API ("Instagram API with Instagram Login").
 *
 * INU makes an access token for its own account in Meta's developer dashboard
 * and pastes it once. Tokens last 60 days; this renews its own every week, so
 * it keeps working as long as the site runs at least once in 60 days.
 * The token is stored encrypted with this site's own keys and never shown again.
 */

defined('ABSPATH') || exit;

defined('INU_IG_API') || define('INU_IG_API', 'https://graph.instagram.com');
const INU_IG_VERSION = 'v27.0';

function inu_ig_token_key() {
    return hash('sha256', wp_salt('auth') . 'inu-ig', true);
}

function inu_ig_save_token($token, $expires_in) {
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    update_option('inu_ig_token', array(
        'box' => base64_encode($nonce . sodium_crypto_secretbox($token, $nonce, inu_ig_token_key())),
        'saved' => time(), 'expires' => time() + max(DAY_IN_SECONDS, (int) $expires_in),
    ), false);
}

function inu_ig_token() {
    $saved = get_option('inu_ig_token');
    $raw   = is_array($saved) ? base64_decode((string) ($saved['box'] ?? ''), true) : '';
    if (!$raw || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
        return '';
    }
    $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
    $token = sodium_crypto_secretbox_open(substr($raw, $n), substr($raw, 0, $n), inu_ig_token_key());
    return false === $token ? '' : $token;
}

/** GET from the API. Errors come back as WP_Error with a line a person can act on. */
function inu_ig_api($path, array $args = array(), $token = null) {
    $token = null === $token ? inu_ig_token() : $token;
    if ('' === $token) {
        return new WP_Error('inu_ig_auth', 'Instagram is not connected.');
    }
    $url = INU_IG_API . $path . '?' . http_build_query($args + array('access_token' => $token));
    $res = wp_remote_get($url, array('timeout' => 25));
    if (is_wp_error($res)) {
        return new WP_Error('inu_ig_net', 'Instagram could not be reached. It will be tried again.');
    }
    $body = json_decode(wp_remote_retrieve_body($res), true);
    if (200 === wp_remote_retrieve_response_code($res) && is_array($body) && !isset($body['error'])) {
        return $body;
    }
    $code = (int) ($body['error']['code'] ?? 0);
    if (190 === $code || 102 === $code) {
        return new WP_Error('inu_ig_auth', 'Instagram no longer accepts the access token. Make a new one and connect again.');
    }
    if (in_array($code, array(4, 17, 32, 613), true)) {
        return new WP_Error('inu_ig_slow', 'Instagram asked us to slow down. It will be tried again later.');
    }
    // Never echo the request: it holds the token.
    $said = str_replace($token, '…', sanitize_text_field((string) ($body['error']['message'] ?? '')));
    return new WP_Error('inu_ig_api', 'Instagram answered with an error' . ('' === $said ? '.' : ': ' . mb_substr($said, 0, 200)));
}

/** Check a pasted token, then keep it. */
function inu_ig_connect($token) {
    $me = inu_ig_api('/' . INU_IG_VERSION . '/me', array('fields' => 'user_id,username,account_type,media_count'), $token);
    if (is_wp_error($me)) {
        return 'inu_ig_auth' === $me->get_error_code() ? new WP_Error('inu_ig_auth', 'Instagram did not accept that token. Copy it again, all of it.') : $me;
    }
    $was = get_option('inu_ig_account');
    inu_ig_save_token($token, 60 * DAY_IN_SECONDS);
    $now = array('username' => sanitize_text_field((string) ($me['username'] ?? '')), 'media_count' => (int) ($me['media_count'] ?? 0));
    update_option('inu_ig_account', $now, false);
    $same = is_array($was) && ($was['username'] ?? '') === $now['username'];
    inu_ig_state($same ? array('error' => '') : array('error' => '', 'after' => '', 'full' => false, 'seen' => 0));
    return $now;
}

/** Weekly. Meta only renews a token that is at least a day old and still valid. */
function inu_ig_renew_token() {
    $saved = get_option('inu_ig_token');
    if (!is_array($saved) || time() - (int) $saved['saved'] < WEEK_IN_SECONDS) {
        return;
    }
    $new = inu_ig_api('/refresh_access_token', array('grant_type' => 'ig_refresh_token'));
    if (!is_wp_error($new) && !empty($new['access_token'])) {
        inu_ig_save_token((string) $new['access_token'], (int) ($new['expires_in'] ?? 0));
    }
}

/** One page of the account's own posts, newest first. */
function inu_ig_page($after = '') {
    $args = array('limit' => 25, 'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,shortcode,timestamp,children{id,media_type,media_url,thumbnail_url}');
    if ('' !== $after) {
        $args['after'] = $after;
    }
    return inu_ig_api('/' . INU_IG_VERSION . '/me/media', $args);
}
