<?php
/**
 * One enquiry, opened.
 *
 * What they sent on the left, where it stands on the right, and underneath it
 * the one box the studio actually works from: type a reply, tick the channels,
 * send. The same words go out by email and by WhatsApp, and both land in a
 * single thread on this record - so the history of a conversation is in one
 * place regardless of which channel carried it.
 *
 * There is deliberately no "Reply by email" button that hands the job to a
 * mail client. A reply typed anywhere else leaves no trace here, and the point
 * of this screen is that it does.
 */

defined('ABSPATH') || exit;

function ww_ws_render_submission_screen() {
    if (!current_user_can('ww_review_enquiries')) {
        wp_die(esc_html__('You are not allowed to view this.', 'inu-media'));
    }

    $post_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if (!$post_id || get_post_type($post_id) !== WW_WS_POST_TYPE) {
        wp_die(esc_html__('Unknown enquiry.', 'inu-media'));
    }

    $post    = get_post($post_id);
    $form_id = ww_ws_form_id($post_id);
    $form    = ww_ws_form($form_id);
    $who     = ww_ws_person($post_id);
    $payload = ww_ws_ordered_payload($form_id, ww_ws_payload($post_id));

    // Opening a new enquiry is what marks it read, so the sidebar badge counts
    // what has genuinely not been looked at.
    if ('new' === ww_ws_status($post_id) && current_user_can('ww_reply_enquiries')) {
        update_post_meta($post_id, '_ww_status', 'in_progress');
    }

    echo '<div class="wrap ww ww-enquiry">';
    echo '<p class="ww-crumb"><a href="' . esc_url(admin_url('admin.php?page=ww-enquiries')) . '">&larr; Enquiries</a></p>';

    $heading = $who['name'] !== '' ? $who['name'] : ($who['email'] !== '' ? $who['email'] : 'Enquiry');
    echo '<h1 class="ww-title">' . esc_html($heading) . '</h1>';
    echo '<p class="ww-lede">' . esc_html(ww_ws_reference($post_id))
       . ' &middot; ' . esc_html($form ? $form['label'] : $form_id)
       . ' &middot; ' . esc_html(get_the_date('j F Y, g:ia', $post)) . '</p>';

    ww_ws_submission_notice();

    echo '<div class="ww-enquiry-grid">';

    /* --- what they sent --- */
    echo '<div class="ww-panel ww-answers">';
    foreach ($payload as $key => $value) {
        echo '<div class="ww-answer">';
        echo '<span class="ww-answer-label">' . esc_html(ww_ws_field_label($form_id, $key)) . '</span>';
        echo '<span class="ww-answer-value">' . nl2br(esc_html((string) $value)) . '</span>';
        echo '</div>';
    }
    if (!$payload) {
        echo '<p class="ww-note">This record arrived with no answers on it.</p>';
    }
    echo '</div>';

    /* --- where it stands --- */
    ww_ws_render_status_panel($post_id);

    echo '</div>';

    ww_ws_render_communication($post_id, $who);
    ww_ws_render_thread($post_id);

    echo '</div>';
}

function ww_ws_submission_notice() {
    $done = isset($_GET['done']) ? sanitize_key(wp_unslash($_GET['done'])) : '';
    if ('saved' === $done) {
        echo '<p class="ww-flash">Saved.</p>';
    } elseif ('sent' === $done) {
        echo '<p class="ww-flash">Reply sent. The result is in the thread below.</p>';
    }
}

function ww_ws_render_status_panel($post_id) {
    $status   = ww_ws_status($post_id);
    $priority = ww_ws_priority($post_id);
    $note     = ww_ws_note($post_id);

    echo '<div class="ww-panel ww-side">';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="ww_ws_save_enquiry">';
    echo '<input type="hidden" name="id" value="' . (int) $post_id . '">';
    wp_nonce_field('ww_ws_save_enquiry_' . $post_id);

    echo '<div class="ww-field ww-field-stack">';
    echo '<label for="ww-status">Status</label>';
    echo '<div class="ww-field-control"><select id="ww-status" name="status">';
    foreach (ww_ws_statuses() as $key => $label) {
        echo '<option value="' . esc_attr($key) . '"' . selected($status, $key, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select></div></div>';

    echo '<div class="ww-field ww-field-stack">';
    echo '<label class="ww-toggle"><input type="checkbox" name="priority" value="high"'
       . checked($priority, 'high', false) . '><span>High priority</span></label>';
    echo '</div>';

    echo '<div class="ww-field ww-field-stack">';
    echo '<label for="ww-note">Private note</label>';
    echo '<div class="ww-field-control"><textarea id="ww-note" name="note" rows="5" '
       . 'placeholder="Only the studio sees this.">' . esc_textarea($note) . '</textarea></div></div>';

    echo '<p class="ww-form-actions"><button class="ww-btn ww-btn-primary" type="submit">Save</button></p>';
    echo '</form></div>';
}

/* -------------------------------------------------------------------------
 * The reply box
 * ---------------------------------------------------------------------- */

function ww_ws_render_communication($post_id, array $who) {
    $can_reply = current_user_can('ww_reply_enquiries');
    $wa_ready  = ww_ws_whatsapp_ready();
    $greeting  = ww_ws_render_greeting(ww_ws_setting('reply_greeting'), $post_id);

    echo '<div class="ww-panel ww-reply">';
    echo '<h2 class="ww-h2">Reply</h2>';
    echo '<p class="ww-note">The greeting and sign-off are added for you. The same message goes out on every channel you tick.</p>';

    if (!$can_reply) {
        echo '<p class="ww-note">You can read this enquiry but not answer it.</p></div>';
        return;
    }

    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="ww_ws_send_reply">';
    echo '<input type="hidden" name="id" value="' . (int) $post_id . '">';
    wp_nonce_field('ww_ws_send_reply_' . $post_id);

    echo '<p class="ww-reply-preview">' . esc_html($greeting) . '</p>';

    echo '<textarea name="message" rows="7" required placeholder="Write to them here."></textarea>';

    echo '<p class="ww-reply-preview is-signoff">' . nl2br(esc_html(ww_ws_setting('reply_signoff'))) . '</p>';

    echo '<div class="ww-channels">';

    // Email: offered only when there is somewhere to send it.
    if ('' !== $who['email']) {
        echo '<label class="ww-toggle"><input type="checkbox" name="channels[]" value="email" checked>'
           . '<span>Email <em>' . esc_html($who['email']) . '</em></span></label>';
    } else {
        echo '<span class="ww-note">No email address on this enquiry.</span>';
    }

    // WhatsApp: offered only when there is a number AND it can actually send.
    if ('' === $who['phone']) {
        echo '<span class="ww-note">No phone number on this enquiry.</span>';
    } elseif (!$wa_ready) {
        echo '<span class="ww-note">WhatsApp is not connected yet - '
           . '<a href="' . esc_url(admin_url('admin.php?page=ww-settings&tab=whatsapp')) . '">set it up</a>.</span>';
    } else {
        $open = ww_ws_whatsapp_window_open($post_id);
        echo '<label class="ww-toggle"><input type="checkbox" name="channels[]" value="whatsapp" checked>'
           . '<span>WhatsApp <em>' . esc_html($who['phone']) . '</em></span></label>';
        if (!$open) {
            // Being straight about this saves an hour of wondering why the
            // message went out with different words than were typed.
            echo '<p class="ww-note">They have not messaged on WhatsApp in the last 24 hours, so this goes as the approved reply template.</p>';
        }
    }

    echo '</div>';
    echo '<p class="ww-form-actions"><button class="ww-btn ww-btn-primary" type="submit">Send reply</button></p>';
    echo '</form></div>';
}

/* -------------------------------------------------------------------------
 * The thread
 * ---------------------------------------------------------------------- */

function ww_ws_render_thread($post_id) {
    $thread = ww_ws_thread($post_id);

    echo '<div class="ww-panel ww-thread">';
    echo '<h2 class="ww-h2">History</h2>';

    if (!$thread) {
        echo '<p class="ww-note">Nothing has been sent from this record yet.</p></div>';
        return;
    }

    echo '<ol class="ww-thread-list">';
    foreach (array_reverse($thread) as $entry) {
        $who   = 'internal' === $entry['direction'] ? 'To the studio' : 'To the client';
        $where = 'whatsapp' === $entry['channel'] ? 'WhatsApp' : 'Email';

        echo '<li class="ww-thread-item' . ($entry['ok'] ? '' : ' is-bad') . '">';
        echo '<p class="ww-thread-head">';
        echo '<strong>' . esc_html($where) . '</strong> &middot; ' . esc_html($who);
        if ('' !== $entry['to']) {
            echo ' &middot; ' . esc_html($entry['to']);
        }
        echo ' &middot; ' . esc_html(mysql2date('j M Y, g:ia', $entry['time']));
        echo '</p>';

        if ($entry['ok']) {
            echo '<p class="ww-thread-state is-ok">Sent</p>';
        } else {
            echo '<p class="ww-thread-state is-bad">Not sent &mdash; ' . esc_html($entry['error']) . '</p>';
        }

        if ('' !== trim((string) $entry['body'])) {
            echo '<div class="ww-thread-body">' . nl2br(esc_html($entry['body'])) . '</div>';
        }
        echo '</li>';
    }
    echo '</ol></div>';
}

/* -------------------------------------------------------------------------
 * Handlers
 * ---------------------------------------------------------------------- */

add_action('admin_post_ww_ws_save_enquiry', function () {
    $post_id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    if (!current_user_can('ww_reply_enquiries')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_save_enquiry_' . $post_id);
    if (get_post_type($post_id) !== WW_WS_POST_TYPE) {
        wp_die(esc_html__('Unknown enquiry.', 'inu-media'));
    }

    $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : 'new';
    if (!array_key_exists($status, ww_ws_statuses())) {
        $status = 'new';
    }
    update_post_meta($post_id, '_ww_status', $status);
    update_post_meta($post_id, '_ww_priority', (isset($_POST['priority']) && 'high' === $_POST['priority']) ? 'high' : 'normal');
    update_post_meta($post_id, '_ww_note', isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '');

    wp_safe_redirect(admin_url('admin.php?page=ww-enquiry&id=' . $post_id . '&done=saved'));
    exit;
});

add_action('admin_post_ww_ws_send_reply', function () {
    $post_id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    if (!current_user_can('ww_reply_enquiries')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_send_reply_' . $post_id);
    if (get_post_type($post_id) !== WW_WS_POST_TYPE) {
        wp_die(esc_html__('Unknown enquiry.', 'inu-media'));
    }

    $message  = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
    $channels = isset($_POST['channels']) ? array_map('sanitize_key', (array) wp_unslash($_POST['channels'])) : array();
    $channels = array_values(array_intersect($channels, array('email', 'whatsapp')));

    if ('' !== trim($message) && $channels) {
        ww_ws_send_reply($post_id, $message, $channels);
    }

    wp_safe_redirect(admin_url('admin.php?page=ww-enquiry&id=' . $post_id . '&done=sent'));
    exit;
});
