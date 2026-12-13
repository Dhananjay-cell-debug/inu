<?php
/**
 * The two doors the public site uses.
 *
 *   POST /wp-json/inu-media/v1/enquiry
 *        The Let's talk form posts here. On the WordPress site the theme
 *        switches the form from "draft an email" (what Vercel does) to this
 *        endpoint, so every brief is recorded in the Enquiries inbox.
 *
 *   GET  /wp-json/inu-media/v1/navigation
 *        The ordered, visible menu. The theme also hands the same list to
 *        every page inline, where the runtime rewrites the header and mobile
 *        menus from it - so hiding a page in WordPress takes it off the site.
 *
 * Both are open endpoints, so both are rate limited and the enquiry endpoint
 * carries a honeypot. Neither exposes anything already-collected: the intake
 * only writes, and navigation only returns what is already public.
 */

defined('ABSPATH') || exit;

const WW_WS_REST_NS = 'inu-media/v1';

add_action('rest_api_init', function () {
    register_rest_route(WW_WS_REST_NS, '/enquiry', array(
        'methods'             => 'POST',
        'callback'            => 'ww_ws_rest_enquiry',
        'permission_callback' => '__return_true',
    ));

    register_rest_route(WW_WS_REST_NS, '/navigation', array(
        'methods'             => 'GET',
        'callback'            => 'ww_ws_rest_navigation',
        'permission_callback' => '__return_true',
    ));
});

function ww_ws_rest_navigation() {
    // The menu carries each page's SEO copy with it, so the site has the title
    // and description to render in one request rather than two.
    $pages = array_map(function ($page) {
        $seo = ww_ws_seo_for($page['id']);
        return $page + array(
            'title'       => $seo['title'],
            'description' => $seo['description'],
        );
    }, ww_ws_public_navigation());

    return rest_ensure_response(array(
        'pages'   => $pages,
        // A page that is hidden must also stop being routable, or a stale link
        // still reaches it. The site should treat anything not in `routes` as
        // not found.
        'routes'  => wp_list_pluck(
            array_values(array_filter(ww_ws_pages(), function ($p) { return $p['visible']; })),
            'route'
        ),
        'updated' => (int) get_option('ww_ws_nav_touched', 0),
    ));
}

// Any commit to the arrangement moves this, so a caching layer in front of the
// site has something cheap to compare against.
add_action('update_option_' . WW_WS_PAGES_OPTION, function () {
    update_option('ww_ws_nav_touched', time(), false);
});

/**
 * Take one submission from the site.
 *
 * Everything that can be rejected is rejected before a record is written, so
 * the inbox never fills with junk that then has to be cleared out by hand.
 */
function ww_ws_rest_enquiry(WP_REST_Request $request) {
    $body = $request->get_json_params();
    if (!is_array($body)) {
        $body = $request->get_params();
    }

    $form_id = isset($body['form']) ? sanitize_key($body['form']) : 'lets-talk';
    $form    = ww_ws_form($form_id);
    if (!$form) {
        return new WP_Error('ww_unknown_form', 'Unknown form.', array('status' => 400));
    }

    // 1. A bot that fills every field it finds fills this one too. A human
    //    never sees it, so anything in it is not a human. The INU form's own
    //    hidden field is `company`; `website` is the workspace default.
    $trap = isset($form['honeypot']) ? $form['honeypot'] : 'website';
    if ('' !== trim((string) ($body[$trap] ?? '')) || '' !== trim((string) ($body['website'] ?? ''))) {
        // Answer 200 so the bot believes it worked and does not retry.
        return rest_ensure_response(array('ok' => true, 'reference' => 'INU-ENQ-0000'));
    }

    // 2. One address should not be able to write a thousand records.
    $limited = ww_ws_rate_limited();
    if (is_wp_error($limited)) {
        return $limited;
    }

    $payload = isset($body['fields']) && is_array($body['fields']) ? $body['fields'] : $body;
    unset($payload['form'], $payload['website'], $payload['consent'], $payload[$trap]);

    // The site sends the country code from its own picker; the inbox, the
    // email reply and WhatsApp all want one number.
    if (isset($payload['dialCode'])) {
        $number = trim((string) ($payload['phone'] ?? ''));
        if ('' !== $number) {
            $payload['phone'] = trim((string) $payload['dialCode']) . ' ' . $number;
        }
        unset($payload['dialCode']);
    }

    // 3. A record with no way to answer it is not an enquiry.
    $email = isset($payload[$form['email_field']]) ? sanitize_email($payload[$form['email_field']]) : '';
    $phone = isset($payload[$form['phone_field']]) ? (string) $payload[$form['phone_field']] : '';
    if (!is_email($email) && '' === ww_ws_normalise_number($phone)) {
        return new WP_Error(
            'ww_no_contact',
            'Please leave an email address or a phone number so we can reply.',
            array('status' => 422)
        );
    }

    $post_id = ww_ws_record_submission($form_id, $payload);
    if (is_wp_error($post_id)) {
        return new WP_Error('ww_not_recorded', 'We could not record that. Please try again.', array('status' => 500));
    }

    return rest_ensure_response(array(
        'ok'        => true,
        'reference' => ww_ws_reference($post_id),
        'message'   => 'Thanks — your message is on its way. We’ll be in touch.',
    ));
}

/**
 * Five submissions from one address in fifteen minutes is already generous for
 * a studio that receives a handful a week.
 */
function ww_ws_rate_limited() {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    if ('' === $ip) {
        return true;
    }
    $key   = 'ww_ws_rate_' . md5($ip);
    $count = (int) get_transient($key);

    if ($count >= 5) {
        return new WP_Error(
            'ww_too_many',
            'That is a few too many in a short time. Please try again shortly, or write to us directly.',
            array('status' => 429)
        );
    }

    set_transient($key, $count + 1, 15 * MINUTE_IN_SECONDS);
    return true;
}

/**
 * The site is on Vercel and WordPress is elsewhere, so the browser will ask
 * permission before it posts. Answer for our own two routes only - the rest of
 * the REST API keeps WordPress's own policy.
 */
add_action('rest_api_init', function () {
    remove_filter('rest_pre_serve_request', 'rest_send_cors_headers');
    add_filter('rest_pre_serve_request', function ($value) {
        $route = isset($GLOBALS['wp']->query_vars['rest_route']) ? $GLOBALS['wp']->query_vars['rest_route'] : '';
        if (false === strpos((string) $route, WW_WS_REST_NS)) {
            return rest_send_cors_headers($value);
        }

        $origin = get_http_origin();
        if ($origin && ww_ws_origin_allowed($origin)) {
            header('Access-Control-Allow-Origin: ' . esc_url_raw($origin));
            header('Vary: Origin');
            header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type');
        }
        return $value;
    });
}, 15);

/** The live site, plus whatever preview URL Vercel is serving today. */
function ww_ws_origin_allowed($origin) {
    $host = wp_parse_url($origin, PHP_URL_HOST);
    if (!$host) {
        return false;
    }
    if ($origin === untrailingslashit(ww_ws_public_base())) {
        return true;
    }
    if ($host === wp_parse_url(home_url(), PHP_URL_HOST)) {
        return true;
    }
    // Vercel preview deployments are <project>-<hash>-<scope>.vercel.app.
    return (bool) preg_match('/(^|\.)inu[-a-z0-9]*\.vercel\.app$/i', $host);
}
