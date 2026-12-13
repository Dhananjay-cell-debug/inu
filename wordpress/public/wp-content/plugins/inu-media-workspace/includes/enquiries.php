<?php
/**
 * Enquiries - everything the site has collected, in one list.
 *
 * There is one form today, so the form filter has one entry in it. It is a
 * filter rather than a heading because the second form should cost nothing:
 * add it to forms.php and it appears here, filterable, with its own reference
 * prefix, and nothing else changes.
 *
 * The year and month filters exist so that two years from now the studio can
 * reach a particular week in one move instead of scrolling. They are pushed
 * into the query as a date_query, not filtered afterwards in PHP.
 */

defined('ABSPATH') || exit;

function ww_ws_render_enquiries() {
    if (!current_user_can('ww_review_enquiries')) {
        wp_die(esc_html__('You are not allowed to view this.', 'inu-media'));
    }

    $form   = isset($_GET['form']) ? sanitize_key(wp_unslash($_GET['form'])) : '';
    $status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
    $year   = isset($_GET['year']) ? (int) $_GET['year'] : 0;
    $month  = isset($_GET['month']) ? (int) $_GET['month'] : 0;
    $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';

    $rows = ww_ws_query(compact('form', 'status', 'year', 'month', 'search'));

    echo '<div class="wrap ww ww-enquiries">';
    echo '<h1 class="ww-title">Enquiries</h1>';
    echo '<p class="ww-lede">Everything sent in through the site, newest first.</p>';

    ww_ws_render_enquiry_filters($form, $status, $year, $month, $search);

    if (!$rows) {
        $filtered = ($form || $status || $year || $month || '' !== $search);
        echo '<p class="ww-empty">' . esc_html($filtered
            ? 'Nothing matches that. Clear the filters to see everything.'
            : 'Nothing here yet. The first enquiry from the site will appear on this screen.') . '</p>';
        echo '</div>';
        return;
    }

    echo '<p class="ww-count">' . esc_html(sprintf(
        _n('%d enquiry', '%d enquiries', count($rows), 'inu-media'),
        count($rows)
    )) . '</p>';

    echo '<div class="ww-inbox">';
    foreach ($rows as $post) {
        ww_ws_render_enquiry_row($post);
    }
    echo '</div></div>';
}

function ww_ws_render_enquiry_filters($form, $status, $year, $month, $search) {
    $years  = ww_ws_years();
    $active = ($form || $status || $year || $month || '' !== $search);

    echo '<form class="ww-filters" method="get">';
    echo '<input type="hidden" name="page" value="ww-enquiries">';

    echo '<input type="search" name="s" value="' . esc_attr($search) . '" placeholder="Search name, email, phone, city">';

    echo '<select name="form" onchange="this.form.submit()"><option value="">Every form</option>';
    foreach (ww_ws_form_options() as $key => $label) {
        echo '<option value="' . esc_attr($key) . '"' . selected($form, $key, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select>';

    echo '<select name="status" onchange="this.form.submit()"><option value="">All statuses</option>';
    foreach (ww_ws_statuses() as $key => $label) {
        echo '<option value="' . esc_attr($key) . '"' . selected($status, $key, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select>';

    // Only the years that actually have records - the filter never offers an
    // empty year, and never needs extending.
    echo '<select name="year" onchange="this.form.submit()"><option value="">Any year</option>';
    foreach ($years as $value) {
        echo '<option value="' . (int) $value . '"' . selected($year, $value, false) . '>' . (int) $value . '</option>';
    }
    echo '</select>';

    echo '<select name="month" onchange="this.form.submit()"><option value="">Any month</option>';
    foreach (ww_ws_months() as $number => $label) {
        echo '<option value="' . (int) $number . '"' . selected($month, $number, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select>';

    echo '<button class="ww-btn" type="submit">Filter</button>';
    if ($active) {
        echo '<a class="ww-quiet" href="' . esc_url(admin_url('admin.php?page=ww-enquiries')) . '">Clear</a>';
    }
    echo '</form>';
}

function ww_ws_render_enquiry_row($post) {
    $form_id = ww_ws_form_id($post->ID);
    $form    = ww_ws_form($form_id);
    $who     = ww_ws_person($post->ID);
    $status  = ww_ws_status($post->ID);
    $url     = admin_url('admin.php?page=ww-enquiry&id=' . $post->ID);

    echo '<a class="ww-inbox-row' . ('new' === $status ? ' is-new' : '') . '" href="' . esc_url($url) . '">';

    echo '<span class="ww-ref">' . esc_html(ww_ws_reference($post->ID))
       . '<small>' . esc_html($form ? $form['label'] : $form_id) . '</small></span>';

    echo '<span class="ww-who">' . esc_html($who['name'] !== '' ? $who['name'] : ($who['email'] !== '' ? $who['email'] : 'Someone'))
       . '<small>' . esc_html($who['email']) . '</small></span>';

    echo '<span class="ww-when">' . esc_html(get_the_date('j M Y, g:ia', $post)) . '</span>';

    echo '<span class="ww-status ww-status--' . esc_attr($status) . '">'
       . esc_html(ww_ws_statuses()[$status]) . '</span>';

    if ('high' === ww_ws_priority($post->ID)) {
        echo '<span class="ww-flag">High</span>';
    }

    echo '</a>';
}
