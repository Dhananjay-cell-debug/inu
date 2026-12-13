<?php
/**
 * Getting messages out - by email and by WhatsApp.
 *
 * The whole flow, in one place so it can be read start to finish:
 *
 *   1. Somebody fills Let's Talk on the site and submits.
 *   2. The submission is recorded (submissions.php) and gets its reference.
 *   3. The studio is notified - email to the studio inbox, WhatsApp to the
 *      studio number. This carries every answer they gave.
 *   4. The person who wrote in gets an acknowledgement - email, and WhatsApp
 *      if they left a number.
 *   5. Later, from the Enquiry screen, the studio types one reply. It goes out
 *      as the greeting plus that message, on both channels at once, and is
 *      written into the thread on the record so there is one history.
 *
 * Steps 3 and 4 run on a scheduled tick a moment after the submission so the
 * visitor's browser is not waiting on two network calls. Step 5 runs inline,
 * because the person who pressed Send is standing there and needs the answer.
 *
 * -------------------------------------------------------------------------
 * WHAT THIS NEEDS FROM DHANANJAY  (Site Settings -> Email and WhatsApp)
 * -------------------------------------------------------------------------
 * EMAIL. Either leave it on "WordPress default" (fine on real hosting, does
 * not leave LocalWP) or fill in SMTP. For a Gmail address the values are
 * smtp.gmail.com / 587 / TLS / the full address / a 16-character Google App
 * Password (not the account password; needs 2-step verification on).
 *
 * WHATSAPP. Two ways, pick one:
 *
 *   A) Meta WhatsApp Cloud API - direct, no reseller.
 *      Needs: a Meta Business account, a WhatsApp Business Platform app, a
 *      phone number registered to it, the Phone Number ID, and a permanent
 *      access token (a System User token - the temporary one in the dashboard
 *      dies in 24 hours).
 *      Calls POST https://graph.facebook.com/v25.0/{PHONE_NUMBER_ID}/messages
 *
 *      The catch, and it decides the whole design: a business may only send
 *      free-form text inside the 24-hour customer service window, and that
 *      window opens when the person messages the business ON WHATSAPP. Filling
 *      a form on the website does not open it. So the first WhatsApp message
 *      to a new enquirer MUST be a pre-approved template. Once they reply on
 *      WhatsApp, the window is open and free text works for 24 hours.
 *      That is why this file sends a template when the window is shut and
 *      plain text when it is open, and why two template names are asked for.
 *      Note also: from 1 October 2026 Meta charges for utility templates and
 *      for service messages sent inside the window, which used to be free.
 *
 *   B) A provider webhook - AiSensy, Wati, Interakt, Twilio, n8n, anything.
 *      One URL, an optional auth header, and this posts a flat JSON body to it.
 *      Easier to get live on an Indian number; the provider handles templates.
 *
 * Nothing here sends anything until credentials are saved. With the settings
 * empty the plugin records the submission, shows it in the inbox, and marks
 * each channel "not configured" in the thread - it never fails silently.
 */

defined('ABSPATH') || exit;

const WW_WS_INTEGRATIONS = 'ww_ws_integrations';

function ww_ws_integration_defaults() {
    return array(
        // --- email ---
        'email_mode'        => 'wp',     // wp | smtp
        'smtp_host'         => '',
        'smtp_port'         => '587',
        'smtp_secure'       => 'tls',    // tls | ssl | none
        'smtp_user'         => '',
        'smtp_pass'         => '',
        'from_name'         => 'INU Media',
        'from_email'        => 'hello@inumedia.com',
        'studio_inbox'      => 'hello@inumedia.com',

        // --- whatsapp ---
        'wa_enabled'        => '0',
        'wa_driver'         => 'cloud',  // cloud | webhook
        'wa_studio_number'  => '919129120707',
        'wa_api_version'    => 'v25.0',
        'wa_phone_id'       => '',
        'wa_token'          => '',
        'wa_template_ack'   => '',
        'wa_template_reply' => '',
        'wa_template_lang'  => 'en',
        'wa_webhook_url'    => '',
        'wa_webhook_header' => '',
        'wa_waba_id'        => '',   // reads the approved template list
        'wa_app_secret'     => '',   // verifies Meta's webhook signature
        'wa_verify_token'   => '',   // the string Meta echoes back on setup

        // --- copy ---
        'reply_greeting'    => 'Dear {name},',
        'reply_signoff'     => "Warm regards,\nINU Media\nIdeas into Impact.",
    );
}

function ww_ws_settings() {
    $stored = get_option(WW_WS_INTEGRATIONS, array());
    return wp_parse_args(is_array($stored) ? $stored : array(), ww_ws_integration_defaults());
}

function ww_ws_setting($key) {
    $settings = ww_ws_settings();
    return isset($settings[$key]) ? $settings[$key] : '';
}

function ww_ws_email_ready() {
    if ('smtp' !== ww_ws_setting('email_mode')) {
        return true; // wp_mail is always available; whether it leaves the box is the host's business
    }
    // A host is the only part that cannot be inferred; credentials are optional
    // because an unauthenticated relay is a legitimate setup.
    return '' !== ww_ws_setting('smtp_host');
}

function ww_ws_whatsapp_ready() {
    if ('1' !== (string) ww_ws_setting('wa_enabled')) {
        return false;
    }
    if ('webhook' === ww_ws_setting('wa_driver')) {
        return '' !== ww_ws_setting('wa_webhook_url');
    }
    return '' !== ww_ws_setting('wa_phone_id') && '' !== ww_ws_setting('wa_token');
}

/* -------------------------------------------------------------------------
 * Email
 * ---------------------------------------------------------------------- */

/** Point PHPMailer at the configured SMTP server, only while we are sending. */
function ww_ws_apply_smtp($phpmailer) {
    if ('smtp' !== ww_ws_setting('email_mode')) {
        return;
    }
    $phpmailer->isSMTP();
    $phpmailer->Host = ww_ws_setting('smtp_host');
    $phpmailer->Port = (int) ww_ws_setting('smtp_port');

    // A relay that takes no credentials (a local catcher, an internal MTA) must
    // not be handed an AUTH it never asked for - it answers 503 and the send fails.
    $user = ww_ws_setting('smtp_user');
    $pass = ww_ws_setting('smtp_pass');
    if ('' !== $user && '' !== $pass) {
        $phpmailer->SMTPAuth = true;
        $phpmailer->Username = $user;
        $phpmailer->Password = $pass;
    } else {
        $phpmailer->SMTPAuth = false;
    }

    $secure = ww_ws_setting('smtp_secure');
    if ('none' === $secure) {
        $phpmailer->SMTPSecure  = '';
        $phpmailer->SMTPAutoTLS = false; // do not offer STARTTLS to a server without it
    } else {
        $phpmailer->SMTPSecure = $secure;
    }
    $phpmailer->From       = ww_ws_setting('from_email');
    $phpmailer->FromName   = ww_ws_setting('from_name');
}

/**
 * Send one email and say plainly what happened.
 *
 * The SMTP hook is added and removed around the single call rather than left
 * on the site, so this plugin never quietly takes over mail sent by anything else.
 */
function ww_ws_send_email($to, $subject, $body) {
    $to = sanitize_email($to);
    if (!is_email($to)) {
        return array('ok' => false, 'error' => 'No valid email address on this record.');
    }

    $from_name  = ww_ws_setting('from_name');
    $from_email = ww_ws_setting('from_email');
    $headers    = array(
        'Content-Type: text/plain; charset=UTF-8',
        sprintf('From: %s <%s>', $from_name, $from_email),
    );

    add_action('phpmailer_init', 'ww_ws_apply_smtp');
    $failure = '';
    $capture = function ($error) use (&$failure) {
        $failure = $error instanceof WP_Error ? $error->get_error_message() : 'Unknown mail error.';
    };
    add_action('wp_mail_failed', $capture);

    $sent = wp_mail($to, $subject, $body, $headers);

    remove_action('wp_mail_failed', $capture);
    remove_action('phpmailer_init', 'ww_ws_apply_smtp');

    if ($sent) {
        return array('ok' => true, 'error' => '');
    }
    return array('ok' => false, 'error' => $failure !== '' ? $failure : 'wp_mail() returned false.');
}

/* -------------------------------------------------------------------------
 * WhatsApp
 * ---------------------------------------------------------------------- */

/**
 * Digits only, with India assumed for a bare ten-digit number.
 *
 * The trunk prefix comes off before the length is measured, or 09960777033
 * reads as eleven digits, skips the country code and goes out unroutable.
 */
function ww_ws_normalise_number($number) {
    $digits = preg_replace('/\D+/', '', (string) $number);
    $digits = ltrim($digits, '0');
    if ('' === $digits) {
        return '';
    }
    if (10 === strlen($digits)) {
        $digits = '91' . $digits;
    }
    return $digits;
}

/**
 * Has this person messaged us on WhatsApp in the last 24 hours?
 *
 * Meta only allows free-form text inside that window. Until an inbound webhook
 * is wired up nothing ever sets this, so the answer is no and every message
 * goes out as a template - which is the safe direction to be wrong in.
 */
function ww_ws_whatsapp_window_open($post_id) {
    $last = (int) get_post_meta($post_id, '_ww_wa_last_inbound', true);
    return $last > 0 && (time() - $last) < DAY_IN_SECONDS;
}

/**
 * Send one WhatsApp message.
 *
 * $template is used when the 24-hour window is shut; $text when it is open.
 * A template carries its variables positionally in body_params, which is how
 * Meta's own {{1}} {{2}} placeholders work.
 */
function ww_ws_send_whatsapp($to, $text, $template = '', array $body_params = array()) {
    if (!ww_ws_whatsapp_ready()) {
        return array('ok' => false, 'error' => 'WhatsApp is not configured yet.');
    }

    $to = ww_ws_normalise_number($to);
    if ('' === $to) {
        return array('ok' => false, 'error' => 'No usable phone number on this record.');
    }

    if ('webhook' === ww_ws_setting('wa_driver')) {
        return ww_ws_send_whatsapp_webhook($to, $text, $template, $body_params);
    }
    return ww_ws_send_whatsapp_cloud($to, $text, $template, $body_params);
}

function ww_ws_send_whatsapp_cloud($to, $text, $template, array $body_params) {
    $version  = ww_ws_setting('wa_api_version');
    $phone_id = ww_ws_setting('wa_phone_id');
    $endpoint = sprintf('https://graph.facebook.com/%s/%s/messages', rawurlencode($version), rawurlencode($phone_id));

    if ('' !== $template) {
        $components = array();
        if ($body_params) {
            $components[] = array(
                'type'       => 'body',
                'parameters' => array_map(function ($value) {
                    // Meta rejects newlines and runs of spaces inside a parameter.
                    $value = preg_replace('/\s+/u', ' ', (string) $value);
                    return array('type' => 'text', 'text' => trim($value));
                }, $body_params),
            );
        }
        $payload = array(
            'messaging_product' => 'whatsapp',
            'to'                => $to,
            'type'              => 'template',
            'template'          => array(
                'name'       => $template,
                'language'   => array('code' => ww_ws_setting('wa_template_lang')),
                'components' => $components,
            ),
        );
    } else {
        $payload = array(
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $to,
            'type'              => 'text',
            'text'              => array('preview_url' => false, 'body' => $text),
        );
    }

    $response = wp_remote_post($endpoint, array(
        'timeout' => 20,
        'headers' => array(
            'Authorization' => 'Bearer ' . ww_ws_setting('wa_token'),
            'Content-Type'  => 'application/json',
        ),
        'body'    => wp_json_encode($payload),
    ));

    return ww_ws_read_http_result($response);
}

function ww_ws_send_whatsapp_webhook($to, $text, $template, array $body_params) {
    $headers = array('Content-Type' => 'application/json');
    $extra   = trim((string) ww_ws_setting('wa_webhook_header'));
    if ('' !== $extra && false !== strpos($extra, ':')) {
        list($name, $value) = explode(':', $extra, 2);
        $headers[trim($name)] = trim($value);
    }

    $response = wp_remote_post(ww_ws_setting('wa_webhook_url'), array(
        'timeout' => 20,
        'headers' => $headers,
        'body'    => wp_json_encode(array(
            'to'          => $to,
            'text'        => $text,
            'template'    => $template,
            'language'    => ww_ws_setting('wa_template_lang'),
            'params'      => array_values($body_params),
            'source'      => 'inu-media-workspace',
        )),
    ));

    return ww_ws_read_http_result($response);
}

/** One reading of an HTTP reply, so both drivers report failure the same way. */
function ww_ws_read_http_result($response) {
    if (is_wp_error($response)) {
        return array('ok' => false, 'error' => $response->get_error_message());
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    if ($code >= 200 && $code < 300) {
        return array('ok' => true, 'error' => '');
    }
    // Meta puts the useful sentence in error.message; anything else, show the body.
    $decoded = json_decode($body, true);
    $message = isset($decoded['error']['message']) ? $decoded['error']['message'] : wp_strip_all_tags((string) $body);
    return array('ok' => false, 'error' => sprintf('HTTP %d - %s', $code, mb_substr($message, 0, 300)));
}

/* -------------------------------------------------------------------------
 * The thread - one history per enquiry, whatever the channel.
 * ---------------------------------------------------------------------- */

function ww_ws_thread($post_id) {
    $thread = get_post_meta($post_id, '_ww_thread', true);
    return is_array($thread) ? $thread : array();
}

function ww_ws_thread_add($post_id, array $entry) {
    $thread   = ww_ws_thread($post_id);
    $thread[] = wp_parse_args($entry, array(
        'time'      => current_time('mysql'),
        'direction' => 'out',
        'channel'   => 'email',
        'to'        => '',
        'subject'   => '',
        'body'      => '',
        'ok'        => false,
        'error'     => '',
        'by'        => get_current_user_id(),
    ));
    update_post_meta($post_id, '_ww_thread', $thread);
}

/* -------------------------------------------------------------------------
 * Composing
 * ---------------------------------------------------------------------- */

/** The enquiry written out as plain lines - used for the studio's own copy. */
function ww_ws_format_submission($post_id) {
    $form_id = ww_ws_form_id($post_id);
    $payload = ww_ws_ordered_payload($form_id, ww_ws_payload($post_id));
    $lines   = array();
    foreach ($payload as $key => $value) {
        $lines[] = ww_ws_field_label($form_id, $key) . ': ' . $value;
    }
    return implode("\n", $lines);
}

function ww_ws_studio_notification($post_id) {
    $form = ww_ws_form(ww_ws_form_id($post_id));
    $ref  = ww_ws_reference($post_id);
    $who  = ww_ws_person($post_id);

    $subject = sprintf('%s - new enquiry from %s (%s)',
        $form ? $form['label'] : 'Enquiry',
        $who['name'] !== '' ? $who['name'] : 'the website',
        $ref
    );

    $body = "A new enquiry has come in through the website.\n\n"
          . $ref . "\n"
          . date_i18n('j F Y, g:ia', get_post_timestamp($post_id)) . "\n\n"
          . ww_ws_format_submission($post_id) . "\n\n"
          . "Open it here:\n"
          . admin_url('admin.php?page=ww-enquiry&id=' . $post_id) . "\n";

    return array($subject, $body);
}

function ww_ws_acknowledgement($post_id) {
    $who = ww_ws_person($post_id);
    $ref = ww_ws_reference($post_id);
    $name = $who['name'] !== '' ? $who['name'] : 'there';

    $subject = 'We have your enquiry - INU Media';
    $body = sprintf("Dear %s,\n\n", $name)
          . "Thank you for writing to INU Media. Your enquiry has reached us and someone from the team will be in touch shortly.\n\n"
          . "Your reference is " . $ref . ". Please keep it for any follow-up.\n\n"
          . "What you sent us:\n\n"
          . ww_ws_format_submission($post_id) . "\n\n"
          . ww_ws_setting('reply_signoff') . "\n";

    return array($subject, $body);
}

/* -------------------------------------------------------------------------
 * Step 3 and 4 - fired a moment after a submission lands.
 * ---------------------------------------------------------------------- */

add_action('ww_ws_submission_recorded', function ($post_id) {
    // A single scheduled tick keeps the visitor's request fast. If WP-Cron is
    // disabled on the host, the fallback below still runs it on the next admin load.
    if (!wp_next_scheduled('ww_ws_deliver_intake', array($post_id))) {
        wp_schedule_single_event(time() + 5, 'ww_ws_deliver_intake', array($post_id));
    }
}, 10, 1);

add_action('ww_ws_deliver_intake', 'ww_ws_deliver_intake', 10, 1);

function ww_ws_deliver_intake($post_id) {
    $post_id = (int) $post_id;
    if (get_post_type($post_id) !== WW_WS_POST_TYPE) {
        return;
    }
    if (get_post_meta($post_id, '_ww_intake_delivered', true)) {
        return; // a retried cron tick must not send everything twice
    }
    update_post_meta($post_id, '_ww_intake_delivered', time());

    $who = ww_ws_person($post_id);
    $ref = ww_ws_reference($post_id);

    /* --- the studio's own copy --- */
    list($subject, $body) = ww_ws_studio_notification($post_id);

    $result = ww_ws_send_email(ww_ws_setting('studio_inbox'), $subject, $body);
    ww_ws_thread_add($post_id, array(
        'direction' => 'internal', 'channel' => 'email',
        'to' => ww_ws_setting('studio_inbox'), 'subject' => $subject, 'body' => $body,
        'ok' => $result['ok'], 'error' => $result['error'], 'by' => 0,
    ));

    if (ww_ws_whatsapp_ready() && '' !== ww_ws_setting('wa_studio_number')) {
        $wa = ww_ws_send_whatsapp(
            ww_ws_setting('wa_studio_number'),
            $body,
            // The studio's own number has no 24-hour window either, so this
            // uses the same acknowledgement template when one is configured.
            ww_ws_setting('wa_template_ack'),
            array('INU Media', $ref)
        );
        ww_ws_thread_add($post_id, array(
            'direction' => 'internal', 'channel' => 'whatsapp',
            'to' => ww_ws_setting('wa_studio_number'), 'subject' => 'New enquiry ' . $ref,
            'body' => $body, 'ok' => $wa['ok'], 'error' => $wa['error'], 'by' => 0,
        ));
    }

    /* --- the acknowledgement to the person who wrote in --- */
    if ('' !== $who['email']) {
        list($ack_subject, $ack_body) = ww_ws_acknowledgement($post_id);
        $ack = ww_ws_send_email($who['email'], $ack_subject, $ack_body);
        ww_ws_thread_add($post_id, array(
            'direction' => 'out', 'channel' => 'email',
            'to' => $who['email'], 'subject' => $ack_subject, 'body' => $ack_body,
            'ok' => $ack['ok'], 'error' => $ack['error'], 'by' => 0,
        ));
    }

    if (ww_ws_whatsapp_ready() && '' !== $who['phone']) {
        $name = $who['name'] !== '' ? $who['name'] : 'there';
        $wa = ww_ws_send_whatsapp(
            $who['phone'],
            sprintf("Dear %s,\n\nThank you for writing to INU Media. Your enquiry (%s) has reached us and someone from the team will be in touch shortly.", $name, $ref),
            ww_ws_setting('wa_template_ack'),
            array($name, $ref)
        );
        ww_ws_thread_add($post_id, array(
            'direction' => 'out', 'channel' => 'whatsapp',
            'to' => $who['phone'], 'subject' => 'Acknowledgement', 'body' => 'Acknowledgement for ' . $ref,
            'ok' => $wa['ok'], 'error' => $wa['error'], 'by' => 0,
        ));
    }
}

/**
 * WP-Cron does not run on a site nobody visits, and LocalWP is exactly that.
 * On any admin load, push out anything still sitting undelivered.
 */
add_action('admin_init', function () {
    if (wp_doing_ajax()) {
        return;
    }
    $pending = get_posts(array(
        'post_type'      => WW_WS_POST_TYPE,
        'post_status'    => 'any',
        'posts_per_page' => 5,
        'no_found_rows'  => true,
        'meta_query'     => array(array('key' => '_ww_intake_delivered', 'compare' => 'NOT EXISTS')),
    ));
    foreach ($pending as $post) {
        ww_ws_deliver_intake($post->ID);
    }
});

/* -------------------------------------------------------------------------
 * Step 5 - the studio replies from the Enquiry screen.
 * ---------------------------------------------------------------------- */

/** Substitute the few things a greeting is allowed to know. */
function ww_ws_render_greeting($template, $post_id) {
    $who = ww_ws_person($post_id);
    return strtr((string) $template, array(
        '{name}'      => $who['name'] !== '' ? $who['name'] : 'there',
        '{reference}' => ww_ws_reference($post_id),
    ));
}

/**
 * Send one reply on the chosen channels and record it.
 *
 * Both channels carry the same words - greeting, message, sign-off - so a
 * client reading the email and the WhatsApp gets one message, not two versions.
 */
function ww_ws_send_reply($post_id, $message, array $channels) {
    $who      = ww_ws_person($post_id);
    $greeting = ww_ws_render_greeting(ww_ws_setting('reply_greeting'), $post_id);
    $signoff  = ww_ws_setting('reply_signoff');
    $full     = trim($greeting . "\n\n" . trim($message) . "\n\n" . $signoff);
    $subject  = sprintf('Re: your enquiry with INU Media (%s)', ww_ws_reference($post_id));
    $results  = array();

    if (in_array('email', $channels, true)) {
        $result = ww_ws_send_email($who['email'], $subject, $full);
        ww_ws_thread_add($post_id, array(
            'channel' => 'email', 'to' => $who['email'], 'subject' => $subject,
            'body' => $full, 'ok' => $result['ok'], 'error' => $result['error'],
        ));
        $results['email'] = $result;
    }

    if (in_array('whatsapp', $channels, true)) {
        $open = ww_ws_whatsapp_window_open($post_id);
        $result = ww_ws_send_whatsapp(
            $who['phone'],
            $full,
            // Free text only while their 24-hour window is open; a template otherwise.
            $open ? '' : ww_ws_setting('wa_template_reply'),
            array($who['name'] !== '' ? $who['name'] : 'there', trim($message))
        );
        ww_ws_thread_add($post_id, array(
            'channel' => 'whatsapp', 'to' => $who['phone'], 'subject' => $subject,
            'body' => $full, 'ok' => $result['ok'], 'error' => $result['error'],
        ));
        $results['whatsapp'] = $result;
    }

    return $results;
}
