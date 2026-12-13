<?php
/**
 * Site Settings.
 *
 * Four tabs, and the first one is the reason this screen exists: the site's
 * pages as a list you drag into the order you want. Drop a page and the site's
 * menu is in that order - here and on the live site, which reads the same list
 * over the navigation endpoint (intake.php).
 *
 * Two rules the screen is built around:
 *
 *   Nothing is ever deleted. "Hide" takes a page out of the menu and out of
 *   the site's route table in one click. The page, its address and its copy
 *   are untouched, and Restore puts it back exactly where it was.
 *
 *   Every change is undoable. Order, visibility, moves between groups, added
 *   pages, renames - all of it goes through one commit that pushes a snapshot,
 *   so Undo and Redo walk the whole history, not just the last drag.
 *
 * The visual brief was "extreme minimalness - no button or text should feel
 * overwhelming", so: one weight of type, one accent, actions written as quiet
 * words rather than as filled buttons, and no control shown that cannot
 * currently do anything.
 */

defined('ABSPATH') || exit;

function ww_ws_settings_tabs() {
    return array(
        'arrangement' => 'Arrangement',
        'email'       => 'Email',
        'whatsapp'    => 'WhatsApp',
        'appearance'  => 'Appearance',
        'site'        => 'Site',
    );
}

function ww_ws_render_settings() {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('You are not allowed to view this.', 'inu-media'));
    }

    $tabs    = ww_ws_settings_tabs();
    $current = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'arrangement';
    if (!isset($tabs[$current])) {
        $current = 'arrangement';
    }

    echo '<div class="wrap ww ww-settings">';
    echo '<p class="ww-crumb"><a href="' . esc_url(admin_url('admin.php?page=' . WW_WS_MENU)) . '">&larr; INU Media</a></p>';
    echo '<h1 class="ww-title">Site settings</h1>';

    echo '<nav class="ww-tabs">';
    foreach ($tabs as $key => $label) {
        $class = 'ww-tab' . ($key === $current ? ' is-current' : '');
        echo '<a class="' . esc_attr($class) . '" href="'
           . esc_url(admin_url('admin.php?page=ww-settings&tab=' . $key)) . '">' . esc_html($label) . '</a>';
    }
    echo '</nav>';

    ww_ws_settings_notice();

    if ('arrangement' === $current) {
        ww_ws_render_arrangement();
    } elseif ('appearance' === $current) {
        ww_ws_render_appearance_tab();
    } else {
        ww_ws_render_integration_tab($current);
    }

    echo '</div>';
}

function ww_ws_settings_notice() {
    $done = isset($_GET['done']) ? sanitize_key(wp_unslash($_GET['done'])) : '';
    if ('' === $done) {
        return;
    }
    $messages = array(
        'saved'    => 'Saved.',
        'hidden'   => 'Hidden from the site. Nothing was deleted.',
        'restored' => 'Back on the site.',
        'added'    => 'Page added.',
        'undo'     => 'Undone.',
        'redo'     => 'Redone.',
        'nothing'  => 'Nothing left to undo.',
        'tested'   => 'Test sent. The result is below.',
        'checked'  => 'Checked. The result is below.',
        'gmail'    => "Gmail's own settings filled in. All that is left is the App Password.",
    );
    if (!isset($messages[$done])) {
        return;
    }
    echo '<p class="ww-flash">' . esc_html($messages[$done]) . '</p>';
}

/* -------------------------------------------------------------------------
 * Arrangement
 * ---------------------------------------------------------------------- */

function ww_ws_render_arrangement() {
    $undo = ww_ws_can_undo();
    $redo = ww_ws_can_redo();

    echo '<div class="ww-arrange-head">';
    echo '<p class="ww-lede">Drag a page to move it. Hiding takes it off the site in one click and never deletes it.</p>';
    echo '<p class="ww-history">';
    echo ww_ws_history_link('undo', 'Undo', $undo);
    echo ww_ws_history_link('redo', 'Redo', $redo);
    echo '</p>';
    echo '</div>';

    echo '<div class="ww-arrange" data-ww-arrange>';

    ww_ws_render_arrange_group(
        'primary',
        'In the menu',
        'The order here is the order on the site.'
    );

    echo '<div id="other"></div>';
    ww_ws_render_arrange_group(
        'other',
        'Not in the menu',
        'Still reachable at its own address. Drag a page up to put it in the menu.'
    );

    echo '</div>';

    ww_ws_render_add_page();
}

function ww_ws_history_link($direction, $label, $enabled) {
    if (!$enabled) {
        return '<span class="ww-quiet is-off">' . esc_html($label) . '</span>';
    }
    $url = wp_nonce_url(
        admin_url('admin-post.php?action=ww_ws_history&direction=' . $direction),
        'ww_ws_history'
    );
    return '<a class="ww-quiet" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
}

function ww_ws_render_arrange_group($group, $heading, $note) {
    $pages = ww_ws_pages_in($group);

    echo '<section class="ww-group">';
    echo '<h2 class="ww-h2">' . esc_html($heading) . '</h2>';
    echo '<p class="ww-note">' . esc_html($note) . '</p>';
    echo '<ul class="ww-list" data-ww-group="' . esc_attr($group) . '">';

    foreach ($pages as $page) {
        ww_ws_render_arrange_row($page);
    }

    if (!$pages) {
        echo '<li class="ww-list-empty">Nothing here. Drag a page in.</li>';
    }

    echo '</ul></section>';
}

function ww_ws_render_arrange_row($page) {
    $classes = 'ww-item' . ($page['visible'] ? '' : ' is-hidden');
    $action  = $page['visible'] ? 'hide' : 'restore';
    $word    = $page['visible'] ? 'Hide' : 'Restore';
    $url     = wp_nonce_url(
        admin_url('admin-post.php?action=ww_ws_visibility&id=' . rawurlencode($page['id']) . '&do=' . $action),
        'ww_ws_visibility_' . $page['id']
    );

    echo '<li class="' . esc_attr($classes) . '" draggable="true" data-ww-id="' . esc_attr($page['id']) . '">';
    echo '<span class="ww-grip" aria-hidden="true"></span>';
    echo '<span class="ww-item-body">';
    echo '<span class="ww-item-name">' . esc_html($page['label']) . '</span>';
    echo '<span class="ww-item-route">' . esc_html($page['route']) . '</span>';
    echo '</span>';
    if (!$page['visible']) {
        echo '<span class="ww-tag">Hidden</span>';
    }
    echo '<a class="ww-quiet ww-item-act" href="' . esc_url($url) . '">' . esc_html($word) . '</a>';
    echo '</li>';
}

function ww_ws_render_add_page() {
    echo '<details class="ww-add">';
    echo '<summary>Add a page</summary>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="ww-add-form">';
    echo '<input type="hidden" name="action" value="ww_ws_add_page">';
    wp_nonce_field('ww_ws_add_page');
    echo '<label>Name<input type="text" name="label" required placeholder="Journal"></label>';
    echo '<label>Address<input type="text" name="route" required placeholder="/journal"></label>';
    echo '<label>Where<select name="group">'
       . '<option value="primary">In the menu</option>'
       . '<option value="other">Not in the menu</option>'
       . '</select></label>';
    echo '<label class="ww-add-wide">One line about it<input type="text" name="lede" placeholder="What this page is for."></label>';
    echo '<button class="ww-btn ww-btn-primary" type="submit">Add</button>';
    echo '</form>';
    echo '<p class="ww-note">Adding it here puts it in the menu and in the site\'s own list. The page itself is built on the site.</p>';
    echo '</details>';
}

/* -------------------------------------------------------------------------
 * Arrangement - handlers
 * ---------------------------------------------------------------------- */

/** Drag and drop lands here. One call carries the whole new arrangement. */
add_action('wp_ajax_ww_ws_arrange', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_send_json_error(array('message' => 'Not allowed.'), 403);
    }
    check_ajax_referer('ww_ws_arrange', 'nonce');

    $raw = isset($_POST['order']) ? wp_unslash($_POST['order']) : '';
    $order = json_decode($raw, true);
    if (!is_array($order)) {
        wp_send_json_error(array('message' => 'Could not read the new order.'), 400);
    }

    // The browser sends the two lists in the order they now appear. Group is
    // taken from which list a page ended up in, so a drag between lists is a
    // move, not a separate action the operator has to think about.
    $ids   = array();
    $pages = ww_ws_pages();
    $by_id = array();
    foreach ($pages as $page) {
        $by_id[$page['id']] = $page;
    }

    foreach ($order as $group => $group_ids) {
        $group = in_array($group, array('primary', 'other'), true) ? $group : 'other';
        foreach ((array) $group_ids as $id) {
            $id = sanitize_key($id);
            if (isset($by_id[$id])) {
                $by_id[$id]['group'] = $group;
                $ids[] = $id;
            }
        }
    }

    $next = array();
    foreach ($ids as $id) {
        $next[] = $by_id[$id];
        unset($by_id[$id]);
    }
    foreach ($by_id as $leftover) {
        $next[] = $leftover; // anything the browser did not mention keeps its record
    }

    ww_ws_commit_pages($next);

    wp_send_json_success(array(
        'canUndo' => ww_ws_can_undo(),
        'canRedo' => ww_ws_can_redo(),
    ));
});

add_action('admin_post_ww_ws_visibility', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    $id = isset($_GET['id']) ? sanitize_key(wp_unslash($_GET['id'])) : '';
    check_admin_referer('ww_ws_visibility_' . $id);

    $do = isset($_GET['do']) && 'restore' === $_GET['do'] ? 'restore' : 'hide';
    ww_ws_set_visibility($id, 'restore' === $do);

    wp_safe_redirect(admin_url('admin.php?page=ww-settings&tab=arrangement&done=' . ('restore' === $do ? 'restored' : 'hidden')));
    exit;
});

add_action('admin_post_ww_ws_history', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_history');

    $direction = isset($_GET['direction']) && 'redo' === $_GET['direction'] ? 1 : -1;
    $moved = ww_ws_step_history($direction);

    $done = !$moved ? 'nothing' : ($direction > 0 ? 'redo' : 'undo');
    wp_safe_redirect(admin_url('admin.php?page=ww-settings&tab=arrangement&done=' . $done));
    exit;
});

add_action('admin_post_ww_ws_add_page', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_add_page');

    ww_ws_add_page(
        isset($_POST['label']) ? wp_unslash($_POST['label']) : '',
        isset($_POST['route']) ? wp_unslash($_POST['route']) : '',
        isset($_POST['group']) ? sanitize_key(wp_unslash($_POST['group'])) : 'primary',
        isset($_POST['lede']) ? wp_unslash($_POST['lede']) : ''
    );

    wp_safe_redirect(admin_url('admin.php?page=ww-settings&tab=arrangement&done=added'));
    exit;
});

/* -------------------------------------------------------------------------
 * Email, WhatsApp and Site - plain forms over one option.
 * ---------------------------------------------------------------------- */

/**
 * The fields each tab owns.
 *
 * type: text | password | select | textarea | toggle
 * note: the one sentence a person needs to fill the field in. Nothing else is
 *       printed under a control - the brief was no overwhelming text.
 */
function ww_ws_settings_fields($tab) {
    $fields = array(
        'email' => array(
            'email_mode'   => array('Sending through', 'select', array(
                'wp'   => 'WordPress default',
                'smtp' => 'An SMTP server',
            ), 'WordPress default works on real hosting. Local does not send outside the machine.'),
            'from_name'    => array('From name', 'text', null, ''),
            'from_email'   => array('From address', 'text', null, ''),
            'studio_inbox' => array('Studio inbox', 'text', null, 'Where every new enquiry is emailed.'),
            'smtp_host'    => array('SMTP host', 'text', null, 'Gmail: smtp.gmail.com'),
            'smtp_port'    => array('Port', 'text', null, '587 for TLS, 465 for SSL.'),
            'smtp_secure'  => array('Security', 'select', array(
                'tls'  => 'TLS',
                'ssl'  => 'SSL',
                'none' => 'None',
            ), ''),
            'smtp_user'    => array('Username', 'text', null, 'Usually the full email address.'),
            'smtp_pass'    => array('Password', 'password', null, 'For Gmail this is a 16-character App Password, not the account password.'),
        ),
        'whatsapp' => array(
            'wa_enabled'        => array('WhatsApp', 'toggle', null, 'Off until the credentials below are filled in.'),
            'wa_driver'         => array('Connected through', 'select', array(
                'cloud'   => 'Meta WhatsApp Cloud API',
                'webhook' => 'A provider webhook',
            ), 'Meta direct, or a provider such as AiSensy, Wati, Interakt or n8n.'),
            'wa_studio_number'  => array('Studio number', 'text', null, 'Country code and number, digits only. Every new enquiry is sent here.'),
            'wa_phone_id'       => array('Phone number ID', 'text', null, 'Meta only. From the WhatsApp dashboard - the long number under your phone number, not the phone number itself.'),
            'wa_token'          => array('Access token', 'password', null, 'Meta only. Use a permanent System User token; the dashboard one expires in 24 hours.'),
            'wa_waba_id'        => array('Business account ID', 'text', null, 'Meta only. Sits beside the Phone Number ID. Lets this screen read your approved templates.'),
            'wa_api_version'    => array('API version', 'text', null, ''),
            'wa_template_ack'   => array('Acknowledgement template', 'template', null, 'Sent when an enquiry first arrives. Needs two variables: name, reference.'),
            'wa_template_reply' => array('Reply template', 'template', null, 'Used when the person has not messaged on WhatsApp in the last 24 hours. Needs two variables: name, message.'),
            'wa_template_lang'  => array('Template language', 'text', null, 'The language code the template was approved under, e.g. en or en_US.'),
            'wa_app_secret'     => array('App secret', 'password', null, 'Meta only. From the app\'s Basic Settings. Proves an incoming webhook really came from Meta.'),
            'wa_verify_token'   => array('Webhook verify token', 'text', null, 'Meta only. Any phrase you invent - you paste the same one into Meta once.'),
            'wa_webhook_url'    => array('Webhook URL', 'text', null, 'Provider only. This posts to it as JSON.'),
            'wa_webhook_header' => array('Auth header', 'text', null, 'Provider only. One line, as Name: value.'),
        ),
        'site' => array(
            'ww_ws_public_base' => array('Live site address', 'text', null, 'Where View live points. Change it the day a domain is bought.'),
            'reply_greeting'    => array('Reply greeting', 'text', null, 'Opens every reply. {name} and {reference} are filled in.'),
            'reply_signoff'     => array('Reply sign-off', 'textarea', null, 'Closes every reply, on both channels.'),
        ),
    );
    return isset($fields[$tab]) ? $fields[$tab] : array();
}

function ww_ws_render_integration_tab($tab) {
    $settings = ww_ws_settings();
    $fields   = ww_ws_settings_fields($tab);

    if ('email' === $tab) {
        echo '<p class="ww-lede">How the studio gets told, and how a reply leaves the building.</p>';
    } elseif ('whatsapp' === $tab) {
        echo '<p class="ww-lede">The same message, on the other channel. Off until it is filled in.</p>';
        ww_ws_render_whatsapp_state();
    } else {
        echo '<p class="ww-lede">The address of the live site, and the words every reply is wrapped in.</p>';
    }

    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="ww-form">';
    echo '<input type="hidden" name="action" value="ww_ws_save_settings">';
    echo '<input type="hidden" name="tab" value="' . esc_attr($tab) . '">';
    wp_nonce_field('ww_ws_save_settings');

    foreach ($fields as $key => $field) {
        list($label, $type, $choices, $note) = $field;

        // The public base is its own option, not part of the integrations blob.
        $value = 'ww_ws_public_base' === $key
            ? ww_ws_public_base()
            : (isset($settings[$key]) ? $settings[$key] : '');

        // Rows that belong to a mode the operator is not in stay in the DOM but
        // out of the way, so switching the dropdown does not reload the page.
        $only = '';
        if (in_array($key, array('smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass'), true)) {
            $only = 'email_mode:smtp';
        } elseif (in_array($key, array(
            'wa_phone_id', 'wa_token', 'wa_waba_id', 'wa_api_version',
            'wa_template_ack', 'wa_template_reply', 'wa_template_lang',
            'wa_app_secret', 'wa_verify_token',
        ), true)) {
            $only = 'wa_driver:cloud';
        } elseif (in_array($key, array('wa_webhook_url', 'wa_webhook_header'), true)) {
            $only = 'wa_driver:webhook';
        }

        echo '<div class="ww-field"' . ('' !== $only ? ' data-ww-only="' . esc_attr($only) . '"' : '') . '>';
        echo '<label for="ww-' . esc_attr($key) . '">' . esc_html($label) . '</label>';
        echo '<div class="ww-field-control">';

        if ('select' === $type) {
            echo '<select id="ww-' . esc_attr($key) . '" name="' . esc_attr($key) . '" data-ww-switch="' . esc_attr($key) . '">';
            foreach ((array) $choices as $option_value => $option_label) {
                echo '<option value="' . esc_attr($option_value) . '"' . selected($value, $option_value, false) . '>'
                   . esc_html($option_label) . '</option>';
            }
            echo '</select>';
        } elseif ('toggle' === $type) {
            echo '<label class="ww-toggle"><input type="checkbox" id="ww-' . esc_attr($key) . '" name="' . esc_attr($key) . '" value="1"'
               . checked('1', (string) $value, false) . '><span>On</span></label>';
        } elseif ('textarea' === $type) {
            echo '<textarea id="ww-' . esc_attr($key) . '" name="' . esc_attr($key) . '" rows="4">' . esc_textarea($value) . '</textarea>';
        } elseif ('template' === $type) {
            ww_ws_render_template_field($key, $value);
        } else {
            // A stored secret is never printed back into the page. An empty box
            // with a placeholder means "already set, leave alone to keep it".
            $is_secret = 'password' === $type;
            echo '<input type="' . ($is_secret ? 'password' : 'text') . '" id="ww-' . esc_attr($key) . '" '
               . 'name="' . esc_attr($key) . '" value="' . ($is_secret ? '' : esc_attr($value)) . '"'
               . ($is_secret && '' !== $value ? ' placeholder="Saved - type to replace"' : '') . '>';
        }

        if ('' !== $note) {
            echo '<p class="ww-note">' . esc_html($note) . '</p>';
        }
        echo '</div></div>';
    }

    echo '<p class="ww-form-actions"><button class="ww-btn ww-btn-primary" type="submit">Save</button>';

    if ('email' === $tab) {
        $test = wp_nonce_url(admin_url('admin-post.php?action=ww_ws_test_email'), 'ww_ws_test_email');
        echo '<a class="ww-quiet" href="' . esc_url($test) . '">Send a test to the studio inbox</a>';
        $preset = wp_nonce_url(admin_url('admin-post.php?action=ww_ws_gmail_preset'), 'ww_ws_gmail_preset');
        echo '<a class="ww-quiet" href="' . esc_url($preset) . '">Fill in Gmail\'s settings</a>';
    }

    if ('whatsapp' === $tab) {
        $check = wp_nonce_url(admin_url('admin-post.php?action=ww_ws_wa_check'), 'ww_ws_wa_check');
        echo '<a class="ww-quiet" href="' . esc_url($check) . '">Check the connection</a>';
        if (ww_ws_whatsapp_ready()) {
            $send = wp_nonce_url(admin_url('admin-post.php?action=ww_ws_wa_test'), 'ww_ws_wa_test');
            echo '<a class="ww-quiet" href="' . esc_url($send) . '">Send a test to the studio number</a>';
        }
    }

    echo '</p></form>';

    if ('email' === $tab) {
        ww_ws_render_last_result('ww_ws_last_test', 'Delivered', 'Failed');
    }
    if ('whatsapp' === $tab) {
        ww_ws_render_last_result('ww_ws_wa_last_test', 'Worked', 'Did not work');
        ww_ws_render_meta_webhook_help();
    }
}

/** The outcome of the last test on this tab, in one line. */
function ww_ws_render_last_result($option, $good, $bad) {
    $last = get_option($option, array());
    if (!is_array($last) || empty($last['time'])) {
        return;
    }
    echo '<p class="ww-note ww-result ' . (!empty($last['ok']) ? 'is-ok' : 'is-bad') . '">'
       . esc_html(sprintf(
            '%s, %s%s',
            !empty($last['ok']) ? $good : $bad,
            $last['time'],
            !empty($last['error']) ? ' - ' . $last['error'] : ''
         ))
       . '</p>';
}

/**
 * The two values Meta asks for when setting up the webhook.
 *
 * Shown rather than described, because the callback URL is the one thing on
 * this screen that cannot be looked up anywhere else, and getting it wrong is
 * the usual reason inbound WhatsApp never works.
 */
function ww_ws_render_meta_webhook_help() {
    if ('cloud' !== ww_ws_setting('wa_driver')) {
        return;
    }

    $url   = rest_url(WW_WS_REST_NS . '/whatsapp');
    $token = ww_ws_setting('wa_verify_token');
    $local = false !== strpos(home_url(), '.local');

    echo '<div class="ww-panel ww-webhook">';
    echo '<h2 class="ww-h2">Receiving replies</h2>';
    echo '<p class="ww-note">Meta needs these two in the app\'s WhatsApp &rarr; Configuration screen. '
       . 'Without them the studio never learns that a client replied on WhatsApp, and every reply '
       . 'has to go out as a paid template instead of as free text.</p>';

    echo '<dl class="ww-facts">';
    echo '<div><dt>Callback URL</dt><dd><code>' . esc_html($url) . '</code></dd></div>';
    echo '<div><dt>Verify token</dt><dd>' . ('' !== $token
        ? '<code>' . esc_html($token) . '</code>'
        : '<span class="ww-note" style="margin:0">Invent any phrase, save it above, then paste the same one into Meta.</span>')
       . '</dd></div>';
    echo '<div><dt>Subscribe to</dt><dd><code>messages</code></dd></div>';
    echo '</dl>';

    if ($local) {
        // Worth saying plainly - this is the one setup step that genuinely
        // cannot be finished until the site has a public address.
        echo '<p class="ww-note">This site is on a <code>.local</code> address, which Meta cannot reach. '
           . 'Everything else works now; come back to this step once the site is on real hosting, '
           . 'or point a tunnel at it to test early.</p>';
    }
    if ('' === ww_ws_setting('wa_app_secret')) {
        echo '<p class="ww-note">No app secret saved, so incoming webhooks are accepted without checking '
           . 'they came from Meta. Fine while testing; fill it in before the site is public.</p>';
    }
    echo '</div>';
}

/**
 * A template name, picked from the account rather than typed.
 *
 * Typing a template name from memory is the single easiest way to end up with
 * messages that fail at send time for no visible reason, so when the account
 * can be read the names become a list. When it cannot - no Business Account ID
 * yet, token not working - it stays a plain box and says why, because an empty
 * dropdown would look like "you have no templates" rather than "I could not ask".
 */
function ww_ws_render_template_field($key, $value) {
    $templates = function_exists('ww_ws_whatsapp_templates') ? ww_ws_whatsapp_templates() : new WP_Error('x', 'x');

    if (is_wp_error($templates) || !$templates) {
        echo '<input type="text" id="ww-' . esc_attr($key) . '" name="' . esc_attr($key) . '" '
           . 'value="' . esc_attr($value) . '" placeholder="template_name">';

        if (is_wp_error($templates) && '' !== ww_ws_setting('wa_waba_id')) {
            echo '<p class="ww-note">Could not read your templates: ' . esc_html($templates->get_error_message()) . '</p>';
        } elseif ('' === ww_ws_setting('wa_waba_id')) {
            echo '<p class="ww-note">Add the Business account ID above and save, and these become a list.</p>';
        } else {
            echo '<p class="ww-note">No approved templates on the account yet.</p>';
        }
        return;
    }

    echo '<select id="ww-' . esc_attr($key) . '" name="' . esc_attr($key) . '">';
    echo '<option value="">Not set</option>';
    $known = false;
    foreach ($templates as $template) {
        $known = $known || $template['name'] === $value;
        echo '<option value="' . esc_attr($template['name']) . '"' . selected($value, $template['name'], false) . '>'
           . esc_html($template['name'])
           . ' &middot; ' . esc_html(strtolower($template['category']))
           . ' &middot; ' . esc_html($template['language'])
           . ($template['variables'] ? ' &middot; ' . (int) $template['variables'] . ' variables' : '')
           . '</option>';
    }
    // A name saved before the template was deleted or renamed must not vanish
    // silently from the form and save itself away as empty.
    if ('' !== $value && !$known) {
        echo '<option value="' . esc_attr($value) . '" selected>' . esc_html($value) . ' (not approved any more)</option>';
    }
    echo '</select>';
}

/** One honest line about whether WhatsApp can actually send right now. */
function ww_ws_render_whatsapp_state() {
    if (ww_ws_whatsapp_ready()) {
        echo '<p class="ww-result is-ok">Configured. New enquiries and replies will be sent on WhatsApp.</p>';
        return;
    }
    if ('1' !== (string) ww_ws_setting('wa_enabled')) {
        echo '<p class="ww-result">Off. Nothing is being sent on WhatsApp.</p>';
        return;
    }
    echo '<p class="ww-result is-bad">On, but the credentials below are not filled in yet - nothing will send.</p>';
}

add_action('admin_post_ww_ws_save_settings', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_save_settings');

    $tab      = isset($_POST['tab']) ? sanitize_key(wp_unslash($_POST['tab'])) : 'site';
    $fields   = ww_ws_settings_fields($tab);
    $settings = ww_ws_settings();

    foreach ($fields as $key => $field) {
        $type = $field[1];

        if ('ww_ws_public_base' === $key) {
            $base = isset($_POST[$key]) ? esc_url_raw(trim(wp_unslash($_POST[$key]))) : '';
            update_option('ww_ws_public_base', $base, false);
            continue;
        }

        if ('toggle' === $type) {
            $settings[$key] = isset($_POST[$key]) ? '1' : '0';
            continue;
        }

        if (!isset($_POST[$key])) {
            continue;
        }
        $raw = wp_unslash($_POST[$key]);

        // A blank secret means "keep what is stored", not "erase it".
        if ('password' === $type && '' === trim($raw)) {
            continue;
        }

        $settings[$key] = 'textarea' === $type
            ? sanitize_textarea_field($raw)
            : sanitize_text_field($raw);
    }

    update_option(WW_WS_INTEGRATIONS, $settings, false);
    wp_safe_redirect(admin_url('admin.php?page=ww-settings&tab=' . $tab . '&done=saved'));
    exit;
});

/**
 * Fill in everything about Gmail that is the same for everybody.
 *
 * Host, port, security and the username are not choices - they are Gmail's,
 * and typing them is four chances to make a typo that produces a connection
 * error an hour later. This leaves exactly one field to fill: the App Password.
 */
add_action('admin_post_ww_ws_gmail_preset', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_gmail_preset');

    $settings = ww_ws_settings();
    $address  = $settings['from_email'];
    if (!is_email($address) || false === stripos($address, '@gmail.')) {
        $address = $settings['studio_inbox'];
    }

    $settings['email_mode']  = 'smtp';
    $settings['smtp_host']   = 'smtp.gmail.com';
    $settings['smtp_port']   = '587';
    $settings['smtp_secure'] = 'tls';
    if (is_email($address)) {
        $settings['smtp_user'] = $address;
    }

    update_option(WW_WS_INTEGRATIONS, $settings, false);
    wp_safe_redirect(admin_url('admin.php?page=ww-settings&tab=email&done=gmail'));
    exit;
});

add_action('admin_post_ww_ws_wa_check', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_wa_check');

    $result = ww_ws_whatsapp_verify();
    // A successful check probably means the template list can be read now too.
    if (!empty($result['ok'])) {
        delete_transient('ww_ws_wa_templates');
        ww_ws_whatsapp_templates(true);
    }

    update_option('ww_ws_wa_last_test', array(
        'time'  => date_i18n('j M Y, g:ia'),
        'ok'    => !empty($result['ok']),
        'error' => $result['message'],
    ), false);

    wp_safe_redirect(admin_url('admin.php?page=ww-settings&tab=whatsapp&done=checked'));
    exit;
});

add_action('admin_post_ww_ws_wa_test', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_wa_test');

    $result = ww_ws_whatsapp_test_send();
    update_option('ww_ws_wa_last_test', array(
        'time'  => date_i18n('j M Y, g:ia'),
        'ok'    => !empty($result['ok']),
        'error' => !empty($result['ok'])
            ? 'Sent to ' . ww_ws_setting('wa_studio_number') . ' - check the phone.'
            : $result['error'],
    ), false);

    wp_safe_redirect(admin_url('admin.php?page=ww-settings&tab=whatsapp&done=tested'));
    exit;
});

add_action('admin_post_ww_ws_test_email', function () {
    if (!current_user_can('ww_manage_site')) {
        wp_die(esc_html__('Not allowed.', 'inu-media'));
    }
    check_admin_referer('ww_ws_test_email');

    $result = ww_ws_send_email(
        ww_ws_setting('studio_inbox'),
        'INU Media - mail test',
        "This is a test from the INU Media admin.\n\nIf you are reading it, enquiries will reach this inbox.\n"
    );

    update_option('ww_ws_last_test', array(
        'time'  => date_i18n('j M Y, g:ia'),
        'ok'    => $result['ok'],
        'error' => $result['error'],
    ), false);

    wp_safe_redirect(admin_url('admin.php?page=ww-settings&tab=email&done=tested'));
    exit;
});
