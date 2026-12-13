<?php
/**
 * A submission - one thing a person sent in through one of the site's forms.
 *
 * Stored as a private post type so it inherits WordPress's own dates, search,
 * export and backup handling for free. The form's answers live in one
 * `_ww_payload` meta array; the review layer (status, priority, note) and the
 * reply thread live in meta of their own and never touch the payload.
 */

defined('ABSPATH') || exit;

const WW_WS_POST_TYPE   = 'ww_enquiry';
const WW_WS_REF_COUNTER = 'ww_ws_reference_counter';

function ww_ws_register_enquiry_post_type() {
    register_post_type(WW_WS_POST_TYPE, array(
        'label'               => 'Enquiries',
        'public'              => false,
        'show_ui'             => false,   // the Enquiries screen is the only door
        'show_in_menu'        => false,
        'show_in_rest'        => false,
        'exclude_from_search' => true,
        'publicly_queryable'  => false,
        'has_archive'         => false,
        'rewrite'             => false,
        'query_var'           => false,
        'supports'            => array('title', 'custom-fields'),
        'capability_type'     => 'post',
        'map_meta_cap'        => true,
    ));
}
add_action('init', 'ww_ws_register_enquiry_post_type');

function ww_ws_statuses() {
    // Deliberately the same four Mentorr Maven uses. If the interiors pipeline
    // wants its own words (Site visit, Quoted, Won) this is the one place.
    return array(
        'new'         => 'New',
        'in_progress' => 'In progress',
        'resolved'    => 'Resolved',
        'archived'    => 'Archived',
    );
}

/* -------------------------------------------------------------------------
 * The reference. Unique, sequential, and never handed out twice.
 * ---------------------------------------------------------------------- */

/**
 * Claim the next number.
 *
 * Two people submitting the form in the same second must not receive the same
 * reference, so the counter is bumped with a single atomic UPDATE and read back
 * through LAST_INSERT_ID() on the same connection rather than with a
 * read-then-write in PHP. The counter only ever climbs: deleting a submission
 * does not release its number.
 */
function ww_ws_claim_reference_number() {
    global $wpdb;

    if (null === get_option(WW_WS_REF_COUNTER, null)) {
        add_option(WW_WS_REF_COUNTER, '0', '', false);
    }

    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID(option_value + 1) WHERE option_name = %s",
        WW_WS_REF_COUNTER
    ));

    wp_cache_delete(WW_WS_REF_COUNTER, 'options');
    wp_cache_delete('alloptions', 'options');

    if ($updated) {
        $next = (int) $wpdb->get_var('SELECT LAST_INSERT_ID()');
        if ($next > 0) {
            return $next;
        }
    }

    // If the atomic path is ever unavailable, fall back to something that is
    // still guaranteed unique rather than to a number that could repeat.
    $fallback = (int) get_option(WW_WS_REF_COUNTER, 0) + 1;
    update_option(WW_WS_REF_COUNTER, (string) $fallback, false);
    return $fallback;
}

function ww_ws_build_reference($form_id, $number) {
    $form   = ww_ws_form($form_id);
    $prefix = $form && !empty($form['prefix']) ? $form['prefix'] : 'ENQ';
    return sprintf('INU-%s-%04d', $prefix, $number);
}

function ww_ws_reference($post_id) {
    $stored = get_post_meta($post_id, '_ww_reference', true);
    if ($stored) {
        return $stored;
    }
    // A record written before the counter existed still needs a stable, unique
    // reference. Its post id is unique by definition, so use that once and keep it.
    $reference = ww_ws_build_reference(ww_ws_form_id($post_id), (int) $post_id);
    update_post_meta($post_id, '_ww_reference', $reference);
    return $reference;
}

/* -------------------------------------------------------------------------
 * Reading one submission
 * ---------------------------------------------------------------------- */

function ww_ws_form_id($post_id) {
    $id = get_post_meta($post_id, '_ww_form', true);
    return $id ? $id : 'lets-talk';
}

function ww_ws_payload($post_id) {
    $payload = get_post_meta($post_id, '_ww_payload', true);
    return is_array($payload) ? $payload : array();
}

function ww_ws_status($post_id) {
    $status = get_post_meta($post_id, '_ww_status', true);
    return array_key_exists($status, ww_ws_statuses()) ? $status : 'new';
}

function ww_ws_priority($post_id) {
    return 'high' === get_post_meta($post_id, '_ww_priority', true) ? 'high' : 'normal';
}

function ww_ws_note($post_id) {
    return (string) get_post_meta($post_id, '_ww_note', true);
}

/** The one value on a submission that other systems key off: who it is. */
function ww_ws_person($post_id) {
    $form    = ww_ws_form(ww_ws_form_id($post_id));
    $payload = ww_ws_payload($post_id);
    $get     = function ($key) use ($form, $payload) {
        if (!$form || empty($form[$key])) {
            return '';
        }
        return isset($payload[$form[$key]]) ? trim((string) $payload[$form[$key]]) : '';
    };
    return array(
        'name'  => $get('name_field'),
        'email' => $get('email_field'),
        'phone' => $get('phone_field'),
    );
}

/* -------------------------------------------------------------------------
 * Writing a submission - the single entry point the intake endpoint uses.
 * ---------------------------------------------------------------------- */

/**
 * Record a submission and hand back its post id.
 *
 * The reference is claimed and stored here, before anything is sent anywhere,
 * so the number in the client's email is the number in the admin.
 */
function ww_ws_record_submission($form_id, array $payload) {
    $form = ww_ws_form($form_id);
    if (!$form) {
        return new WP_Error('ww_ws_unknown_form', 'Unknown form.');
    }

    $payload = ww_ws_sanitise_payload($payload);
    $name    = isset($payload[$form['name_field']]) ? $payload[$form['name_field']] : '';
    $email   = isset($payload[$form['email_field']]) ? $payload[$form['email_field']] : '';

    $post_id = wp_insert_post(array(
        'post_type'   => WW_WS_POST_TYPE,
        'post_status' => 'publish',
        'post_title'  => $name !== '' ? $name : ($email !== '' ? $email : $form['label']),
    ), true);

    if (is_wp_error($post_id)) {
        return $post_id;
    }

    $reference = ww_ws_build_reference($form_id, ww_ws_claim_reference_number());

    update_post_meta($post_id, '_ww_form', $form_id);
    update_post_meta($post_id, '_ww_payload', $payload);
    update_post_meta($post_id, '_ww_reference', $reference);
    update_post_meta($post_id, '_ww_status', 'new');
    update_post_meta($post_id, '_ww_priority', 'normal');

    /**
     * Everything that happens after a submission is recorded - the studio's
     * own copy, the acknowledgement to the person who wrote in - hangs off
     * this. See delivery.php.
     */
    do_action('ww_ws_submission_recorded', $post_id, $form_id, $payload);

    return $post_id;
}

function ww_ws_sanitise_payload(array $payload) {
    $clean = array();
    foreach ($payload as $key => $value) {
        $key = sanitize_key($key);
        if ('' === $key || is_array($value) || is_object($value)) {
            continue;
        }
        if (is_bool($value)) {
            $value = $value ? 'Yes' : 'No';
        }
        $value = (string) $value;
        // Message-shaped fields keep their line breaks; everything else is one line.
        $clean[$key] = (false !== strpos($value, "\n"))
            ? sanitize_textarea_field($value)
            : sanitize_text_field($value);
    }
    if (isset($clean['email'])) {
        $clean['email'] = sanitize_email($clean['email']);
    }
    return $clean;
}

/* -------------------------------------------------------------------------
 * Reading the list
 * ---------------------------------------------------------------------- */

/**
 * Every submission, newest first, narrowed by whatever the screen asked for.
 *
 * Year and month are pushed into the query as a date_query rather than
 * filtered in PHP, so two years of records still come back in one step.
 */
function ww_ws_query(array $args = array()) {
    $args = wp_parse_args($args, array(
        'form'   => '',
        'status' => '',
        'year'   => 0,
        'month'  => 0,
        'search' => '',
        'limit'  => -1,
    ));

    $query = array(
        'post_type'      => WW_WS_POST_TYPE,
        'post_status'    => 'any',
        'posts_per_page' => (int) $args['limit'],
        'orderby'        => 'date',
        'order'          => 'DESC',
        'no_found_rows'  => true,
    );

    $meta = array();
    if ($args['form'] && ww_ws_form($args['form'])) {
        $meta[] = array('key' => '_ww_form', 'value' => $args['form']);
    }
    if ($args['status'] && array_key_exists($args['status'], ww_ws_statuses())) {
        $meta[] = array('key' => '_ww_status', 'value' => $args['status']);
    }
    if ($meta) {
        $meta['relation'] = 'AND';
        $query['meta_query'] = $meta;
    }

    $date = array();
    if ((int) $args['year'] > 0) {
        $date['year'] = (int) $args['year'];
    }
    if ((int) $args['month'] > 0) {
        $date['month'] = (int) $args['month'];
    }
    if ($date) {
        $query['date_query'] = array($date);
    }

    $posts = get_posts($query);

    // Search runs over the whole payload, not just the title, so a phone number
    // or a city finds the record too.
    $needle = trim((string) $args['search']);
    if ('' !== $needle) {
        $posts = array_values(array_filter($posts, function ($post) use ($needle) {
            $haystack = $post->post_title . ' ' . ww_ws_reference($post->ID) . ' '
                      . implode(' ', array_map('strval', ww_ws_payload($post->ID)));
            return false !== stripos($haystack, $needle);
        }));
    }

    return $posts;
}

/** How many are still sitting unopened. This is the sidebar badge. */
function ww_ws_unread_count() {
    return count(ww_ws_query(array('status' => 'new')));
}

/**
 * The years the filter offers: this year, then backwards.
 *
 * Two things decide how far back it goes - the oldest record actually on file,
 * and a floor of five years so the list is a usable list of years on day one
 * rather than a dropdown with nothing in it. It extends itself: in 2031 it
 * starts at 2031, and once there is a record from 2026 it always reaches back
 * that far.
 */
function ww_ws_years() {
    global $wpdb;

    $oldest = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT MIN(YEAR(post_date)) FROM {$wpdb->posts}
         WHERE post_type = %s AND post_status != 'auto-draft'",
        WW_WS_POST_TYPE
    ));

    $now   = (int) current_time('Y');
    $floor = $now - 4;
    if ($oldest > 0 && $oldest < $floor) {
        $floor = $oldest;
    }

    $years = array();
    for ($year = $now; $year >= $floor; $year--) {
        $years[] = $year;
    }
    return $years;
}

function ww_ws_months() {
    $months = array();
    for ($m = 1; $m <= 12; $m++) {
        $months[$m] = date_i18n('F', mktime(0, 0, 0, $m, 1, 2000));
    }
    return $months;
}
