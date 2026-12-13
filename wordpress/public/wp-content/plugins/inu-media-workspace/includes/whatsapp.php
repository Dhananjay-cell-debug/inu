<?php
/**
 * WhatsApp - everything that talks to Meta, so that pasting two keys is the
 * whole setup.
 *
 * `delivery.php` knows how to send one message. This file is the rest of the
 * relationship with Meta:
 *
 *   - checking that a token and phone number actually work, and saying which
 *     one is wrong when they do not
 *   - reading the approved templates off the account, so template names are
 *     picked from a list instead of typed from memory and misspelled
 *   - receiving Meta's webhook, which is the only thing that can open the
 *     24-hour window in which replies are free-form and free
 *
 * Everything here degrades to "not configured yet" rather than to a fatal.
 */

defined('ABSPATH') || exit;

/** Meta's Graph API root for the configured version. */
function ww_ws_graph($path) {
    $version = ww_ws_setting('wa_api_version');
    if (!preg_match('/^v\d+\.\d+$/', (string) $version)) {
        $version = 'v25.0';
    }
    return 'https://graph.facebook.com/' . $version . '/' . ltrim($path, '/');
}

/** One authenticated GET against Graph, decoded. */
function ww_ws_graph_get($path, array $query = array()) {
    $token = ww_ws_setting('wa_token');
    if ('' === $token) {
        return new WP_Error('ww_wa_no_token', 'No access token saved yet.');
    }

    $url = add_query_arg($query, ww_ws_graph($path));
    $response = wp_remote_get($url, array(
        'timeout' => 20,
        'headers' => array('Authorization' => 'Bearer ' . $token),
    ));

    if (is_wp_error($response)) {
        return $response;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode(wp_remote_retrieve_body($response), true);

    if ($code < 200 || $code >= 300) {
        $message = isset($body['error']['message']) ? $body['error']['message'] : 'Graph returned HTTP ' . $code;
        // Meta's own subcode is the difference between "wrong token" and
        // "right token, wrong permission" - worth keeping.
        $sub = isset($body['error']['error_subcode']) ? (int) $body['error']['error_subcode'] : 0;
        return new WP_Error('ww_wa_graph', $message, array('status' => $code, 'subcode' => $sub));
    }

    return is_array($body) ? $body : array();
}

/* -------------------------------------------------------------------------
 * Does it work?
 * ---------------------------------------------------------------------- */

/**
 * Ask Meta who this phone number is.
 *
 * A success here proves three things at once: the token is valid, it has the
 * whatsapp_business_messaging permission, and the Phone Number ID belongs to
 * it. That is the entire "did I paste the right things" question.
 */
function ww_ws_whatsapp_verify() {
    if ('webhook' === ww_ws_setting('wa_driver')) {
        return ww_ws_whatsapp_verify_webhook();
    }

    $phone_id = ww_ws_setting('wa_phone_id');
    if ('' === $phone_id) {
        return array('ok' => false, 'message' => 'No Phone Number ID saved yet.');
    }

    $result = ww_ws_graph_get($phone_id, array(
        'fields' => 'display_phone_number,verified_name,quality_rating,code_verification_status',
    ));

    if (is_wp_error($result)) {
        return array('ok' => false, 'message' => ww_ws_whatsapp_explain($result));
    }

    $number = isset($result['display_phone_number']) ? $result['display_phone_number'] : '';
    $name   = isset($result['verified_name']) ? $result['verified_name'] : '';
    $rating = isset($result['quality_rating']) ? $result['quality_rating'] : '';

    return array(
        'ok'      => true,
        'message' => trim(sprintf('Connected to %s%s%s',
            $number,
            '' !== $name ? ' (' . $name . ')' : '',
            '' !== $rating ? ' - quality ' . strtolower($rating) : ''
        )),
    );
}

/** A provider webhook cannot be interrogated, so just check it is reachable. */
function ww_ws_whatsapp_verify_webhook() {
    $url = ww_ws_setting('wa_webhook_url');
    if ('' === $url) {
        return array('ok' => false, 'message' => 'No webhook URL saved yet.');
    }
    $response = wp_remote_head($url, array('timeout' => 12));
    if (is_wp_error($response)) {
        return array('ok' => false, 'message' => $response->get_error_message());
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    // Anything that answers is reachable; only the provider knows if it is right.
    return array(
        'ok'      => $code > 0 && $code < 500,
        'message' => sprintf('The webhook answered with HTTP %d. Send a test message to be sure it works.', $code),
    );
}

/** Meta's errors are terse. Translate the ones that actually come up. */
function ww_ws_whatsapp_explain(WP_Error $error) {
    $message = $error->get_error_message();
    $data    = $error->get_error_data();
    $status  = isset($data['status']) ? (int) $data['status'] : 0;

    if (401 === $status || false !== stripos($message, 'access token')) {
        return 'The access token is not valid. If it came from the dashboard it has expired - '
             . 'create a permanent System User token instead. (' . $message . ')';
    }
    if (403 === $status || false !== stripos($message, 'permission')) {
        return 'The token works but is missing the whatsapp_business_messaging permission. '
             . 'Add it to the System User and generate the token again. (' . $message . ')';
    }
    if (false !== stripos($message, 'Unsupported get request') || 404 === $status) {
        return 'That Phone Number ID does not exist on this account. Check it is the Phone '
             . 'Number ID from the WhatsApp dashboard, not the phone number itself. (' . $message . ')';
    }
    return $message;
}

/* -------------------------------------------------------------------------
 * Templates
 * ---------------------------------------------------------------------- */

/**
 * The approved templates on the account.
 *
 * Cached for an hour: the list changes when a template is approved, which is
 * a thing that happens a few times ever, not a few times a minute. The Refresh
 * link on the settings screen clears it.
 */
function ww_ws_whatsapp_templates($force = false) {
    $cached = get_transient('ww_ws_wa_templates');
    if (!$force && is_array($cached)) {
        return $cached;
    }

    $waba = ww_ws_setting('wa_waba_id');
    if ('' === $waba) {
        return new WP_Error('ww_wa_no_waba', 'No WhatsApp Business Account ID saved yet.');
    }

    $result = ww_ws_graph_get($waba . '/message_templates', array(
        'fields' => 'name,status,category,language,components',
        'limit'  => 100,
    ));

    if (is_wp_error($result)) {
        return $result;
    }

    $templates = array();
    foreach ((array) ($result['data'] ?? array()) as $template) {
        // Only an APPROVED template can actually be sent; the rest would fail
        // at send time with an error the client would see as "nothing happened".
        if ('APPROVED' !== ($template['status'] ?? '')) {
            continue;
        }
        $templates[] = array(
            'name'      => $template['name'] ?? '',
            'language'  => $template['language'] ?? '',
            'category'  => $template['category'] ?? '',
            'variables' => ww_ws_template_variable_count($template),
        );
    }

    set_transient('ww_ws_wa_templates', $templates, HOUR_IN_SECONDS);
    return $templates;
}

/** How many {{n}} placeholders the body carries - so the screen can warn. */
function ww_ws_template_variable_count(array $template) {
    foreach ((array) ($template['components'] ?? array()) as $component) {
        if ('BODY' !== ($component['type'] ?? '')) {
            continue;
        }
        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', (string) ($component['text'] ?? ''), $matches);
        return $matches[1] ? max(array_map('intval', $matches[1])) : 0;
    }
    return 0;
}

/* -------------------------------------------------------------------------
 * The inbound webhook
 * ---------------------------------------------------------------------- */

/**
 * Meta posts here when someone messages the studio on WhatsApp.
 *
 * This is what makes free-form replies possible at all: Meta only allows them
 * inside 24 hours of an inbound message, and without this endpoint nothing ever
 * tells WordPress that an inbound message happened. With it, a client who
 * replies on WhatsApp opens the window, and the studio's next reply goes out as
 * plain text - which is also free, where a template is not.
 *
 * URL to give Meta:  <site>/wp-json/inu-media/v1/whatsapp
 */
add_action('rest_api_init', function () {
    register_rest_route(WW_WS_REST_NS, '/whatsapp', array(
        array(
            'methods'             => 'GET',
            'callback'            => 'ww_ws_whatsapp_webhook_verify',
            'permission_callback' => '__return_true',
        ),
        array(
            'methods'             => 'POST',
            'callback'            => 'ww_ws_whatsapp_webhook_receive',
            'permission_callback' => '__return_true',
        ),
    ));
});

/** Meta's one-time handshake: echo hub.challenge if the verify token matches. */
function ww_ws_whatsapp_webhook_verify(WP_REST_Request $request) {
    $mode      = (string) $request->get_param('hub_mode');
    $token     = (string) $request->get_param('hub_verify_token');
    $challenge = (string) $request->get_param('hub_challenge');
    $expected  = (string) ww_ws_setting('wa_verify_token');

    if ('subscribe' === $mode && '' !== $expected && hash_equals($expected, $token)) {
        // Meta wants the raw challenge back, not JSON.
        header('Content-Type: text/plain');
        echo $challenge;
        exit;
    }

    return new WP_Error('ww_wa_verify_failed', 'Verify token did not match.', array('status' => 403));
}

/**
 * An inbound message, a delivery receipt, or a status change.
 *
 * Meta retries anything that is not answered quickly, so this answers 200 and
 * does the small amount of work inline - there is nothing heavy here.
 */
function ww_ws_whatsapp_webhook_receive(WP_REST_Request $request) {
    $body = $request->get_json_params();

    if (!ww_ws_whatsapp_signature_ok($request)) {
        return new WP_Error('ww_wa_bad_signature', 'Signature did not verify.', array('status' => 403));
    }

    foreach ((array) ($body['entry'] ?? array()) as $entry) {
        foreach ((array) ($entry['changes'] ?? array()) as $change) {
            $value = (array) ($change['value'] ?? array());

            foreach ((array) ($value['messages'] ?? array()) as $message) {
                ww_ws_record_inbound_whatsapp($message);
            }

            // A status of `failed` is the only way to learn that a message Meta
            // accepted never actually arrived.
            foreach ((array) ($value['statuses'] ?? array()) as $status) {
                ww_ws_record_whatsapp_status($status);
            }
        }
    }

    return rest_ensure_response(array('ok' => true));
}

/**
 * Meta signs every webhook with the app secret. Without checking it, anyone who
 * learns the URL can open a 24-hour window on any enquiry they like.
 */
function ww_ws_whatsapp_signature_ok(WP_REST_Request $request) {
    $secret = ww_ws_setting('wa_app_secret');
    if ('' === $secret) {
        // No secret saved: accept, but say so on the settings screen rather
        // than pretending the endpoint is secured.
        return true;
    }

    $header = $request->get_header('x_hub_signature_256');
    if (!$header || 0 !== strpos($header, 'sha256=')) {
        return false;
    }

    $expected = 'sha256=' . hash_hmac('sha256', $request->get_body(), $secret);
    return hash_equals($expected, $header);
}

/** Match an inbound message to the enquiry it belongs to, and open the window. */
function ww_ws_record_inbound_whatsapp(array $message) {
    $from = ww_ws_normalise_number($message['from'] ?? '');
    if ('' === $from) {
        return;
    }

    $text = '';
    if (isset($message['text']['body'])) {
        $text = (string) $message['text']['body'];
    } elseif (isset($message['type'])) {
        $text = '[' . $message['type'] . ']';
    }

    $post_id = ww_ws_find_enquiry_by_number($from);
    if (!$post_id) {
        return; // someone messaging out of the blue is not an enquiry
    }

    // This timestamp is the 24-hour window.
    update_post_meta($post_id, '_ww_wa_last_inbound', time());

    ww_ws_thread_add($post_id, array(
        'direction' => 'in',
        'channel'   => 'whatsapp',
        'to'        => $from,
        'subject'   => 'Reply on WhatsApp',
        'body'      => $text,
        'ok'        => true,
        'by'        => 0,
    ));
}

/** A send that Meta later reports as failed should stop looking successful. */
function ww_ws_record_whatsapp_status(array $status) {
    if ('failed' !== ($status['status'] ?? '')) {
        return;
    }
    $to = ww_ws_normalise_number($status['recipient_id'] ?? '');
    $post_id = $to ? ww_ws_find_enquiry_by_number($to) : 0;
    if (!$post_id) {
        return;
    }
    $reason = $status['errors'][0]['title'] ?? 'Meta reported the message as failed.';
    ww_ws_thread_add($post_id, array(
        'direction' => 'out',
        'channel'   => 'whatsapp',
        'to'        => $to,
        'subject'   => 'Delivery failed',
        'body'      => '',
        'ok'        => false,
        'error'     => $reason,
        'by'        => 0,
    ));
}

/**
 * The most recent enquiry from this number.
 *
 * Phone numbers are stored as the person typed them, so the comparison is done
 * on the normalised form rather than in SQL. The inbox is small enough that
 * walking the recent records is cheaper than keeping a second index in step.
 */
function ww_ws_find_enquiry_by_number($number) {
    $number = ww_ws_normalise_number($number);
    if ('' === $number) {
        return 0;
    }
    foreach (ww_ws_query(array('limit' => 300)) as $post) {
        $who = ww_ws_person($post->ID);
        if ('' !== $who['phone'] && ww_ws_normalise_number($who['phone']) === $number) {
            return (int) $post->ID;
        }
    }
    return 0;
}

/* -------------------------------------------------------------------------
 * Test send
 * ---------------------------------------------------------------------- */

/**
 * Send a real message to the studio's own number.
 *
 * The studio number has no open window either, so this goes as the
 * acknowledgement template - which also proves the template name and its
 * variable count are right, not just the credentials.
 */
function ww_ws_whatsapp_test_send() {
    $to = ww_ws_setting('wa_studio_number');
    if ('' === $to) {
        return array('ok' => false, 'error' => 'No studio number saved.');
    }
    $template = ww_ws_setting('wa_template_ack');
    return ww_ws_send_whatsapp(
        $to,
        'Test message from the INU Media website admin.',
        $template,
        array('INU Media', 'INU-TEST-0000')
    );
}
