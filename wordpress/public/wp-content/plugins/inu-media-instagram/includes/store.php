<?php
/**
 * Where posts live: one private `inu_ig_post` per Instagram post.
 *
 * post_title  the Instagram shortcode (the key: one post, one row, always)
 * post_content the caption, post_date_gmt when it went up
 * meta        _inu_ig  everything else, in one array (see inu_ig_blank())
 *             _inu_ig_status  live | review | hidden, on its own so it can be queried
 */

defined('ABSPATH') || exit;

const INU_IG_TYPE = 'inu_ig_post';

add_action('init', function () {
    register_post_type(INU_IG_TYPE, array(
        'label' => 'Instagram posts', 'public' => false, 'show_ui' => false, 'show_in_rest' => false,
        'exclude_from_search' => true, 'rewrite' => false, 'query_var' => false, 'supports' => array('title', 'editor'),
    ));
});

function inu_ig_blank() {
    return array(
        'type'      => 'IMAGE',   // IMAGE | VIDEO | CAROUSEL_ALBUM
        'permalink' => '',
        'media'     => array(),   // [{image: attachment id, video: attachment id or 0, out: a video Instagram keeps (licensed music), played through its own player}]
        'client'    => '',
        'services'  => array(),
        'reason'    => '',
        'locked'    => false,     // a person has decided: the rules keep off
        'partial'   => false,     // some media is still missing: try again at the next check
    );
}

function inu_ig_find($shortcode) {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title = %s AND post_status <> 'trash' LIMIT 1", INU_IG_TYPE, $shortcode
    ));
}

function inu_ig_get($id) {
    $post = get_post($id);
    if (!$post || INU_IG_TYPE !== $post->post_type) {
        return null;
    }
    $data = get_post_meta($post->ID, '_inu_ig', true);
    return array(
        'id' => $post->ID, 'shortcode' => $post->post_title, 'caption' => $post->post_content, 'time' => strtotime($post->post_date_gmt . ' UTC'),
        'status' => (string) get_post_meta($post->ID, '_inu_ig_status', true),
    ) + (is_array($data) ? $data : array()) + inu_ig_blank();
}

/** Write an item back. Slashes matter: WordPress strips one layer from what it is given. */
function inu_ig_put(array $item) {
    $row = array(
        'ID' => (int) ($item['id'] ?? 0), 'post_type' => INU_IG_TYPE, 'post_status' => 'publish',
        'post_title' => $item['shortcode'], 'post_content' => $item['caption'],
        'post_date_gmt' => gmdate('Y-m-d H:i:s', $item['time']), 'post_date' => get_date_from_gmt(gmdate('Y-m-d H:i:s', $item['time'])),
        'edit_date' => true,
    );
    // Captions are plain text, cleaned here and escaped on the way out.
    $row['post_content'] = wp_strip_all_tags($row['post_content']);
    $id = $row['ID'] ? wp_update_post(wp_slash($row), true) : wp_insert_post(wp_slash($row), true);
    if (is_wp_error($id)) {
        return $id;
    }
    update_post_meta($id, '_inu_ig', wp_slash(array_intersect_key($item, inu_ig_blank())));
    update_post_meta($id, '_inu_ig_status', $item['status']);
    inu_ig_forget_live();
    return $id;
}

function inu_ig_query($status, $per_page = -1, $page = 1) {
    $q = new WP_Query(array(
        'post_type' => INU_IG_TYPE, 'post_status' => 'publish', 'posts_per_page' => $per_page, 'paged' => $page,
        'orderby' => array('date' => 'DESC', 'ID' => 'DESC'), 'meta_key' => '_inu_ig_status', 'meta_value' => $status, 'no_found_rows' => $per_page < 0,
    ));
    return array('items' => array_values(array_filter(array_map(function ($p) { return inu_ig_get($p->ID); }, $q->posts))), 'pages' => (int) $q->max_num_pages);
}

function inu_ig_counts() {
    global $wpdb;
    $out = array('live' => 0, 'review' => 0, 'hidden' => 0);
    foreach ($wpdb->get_results($wpdb->prepare(
        "SELECT m.meta_value AS s, COUNT(*) AS n FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = %s AND p.post_status = 'publish' AND m.meta_key = '_inu_ig_status' GROUP BY m.meta_value", INU_IG_TYPE
    )) as $r) {
        $out[$r->s] = (int) $r->n;
    }
    return $out;
}

/* ---- what the rules need to know ---- */

/** Service id => the words it goes by. The eight known services already have their own word lists. */
function inu_ig_services() {
    $out = array();
    if (function_exists('inu_cat_services')) {
        foreach (inu_cat_services() as $s) {
            $out[$s['id']] = array_merge(array($s['title']), array_map(function ($o) { return (string) $o['name']; }, (array) $s['offerings']));
        }
    }
    return $out ?: array_fill_keys(array_keys(inu_ig_service_words()), array());
}

function inu_ig_service_titles() {
    $out = array();
    foreach (inu_ig_services() as $id => $words) {
        $out[$id] = $words[0] ?? ucwords(str_replace('-', ' ', $id));
    }
    return $out;
}

/** Client name => services they are filed under. From the Portfolio, plus every client a person has typed on the Instagram screen. */
function inu_ig_clients() {
    $out = array();
    if (function_exists('inu_cat_projects')) {
        foreach (inu_cat_projects() as $p) {
            $out[(string) $p['title']] = (array) $p['tags'];
        }
    }
    foreach ((array) get_option('inu_ig_clients', array()) as $name) {
        $out += array((string) $name => array());
    }
    return $out;
}

/** A name typed by a person is a client from then on. */
function inu_ig_learn_client($name) {
    $name = trim((string) $name);
    if ('' === $name || isset(inu_ig_clients()[$name])) {
        return false;
    }
    $list   = (array) get_option('inu_ig_clients', array());
    $list[] = $name;
    update_option('inu_ig_clients', array_values(array_unique($list)), false);
    return true;
}

/** File (or re-file) an item by the rules, unless a person already has. */
function inu_ig_file(array $item) {
    if (!empty($item['locked'])) {
        return $item;
    }
    return array_merge($item, inu_ig_classify(array('caption' => $item['caption'], 'type' => $item['type']), inu_ig_clients(), inu_ig_services()));
}

/** After a new client is learnt, the posts still waiting may now be clear. */
function inu_ig_refile_waiting() {
    $moved = 0;
    foreach (inu_ig_query('review')['items'] as $item) {
        $new = inu_ig_file($item);
        if ($new !== $item) {
            inu_ig_put($new);
            $moved += 'live' === $new['status'] ? 1 : 0;
        }
    }
    return $moved;
}

/* ---- the live list, read on every Portfolio view ---- */

function inu_ig_forget_live() {
    delete_transient('inu_ig_live');
}

function inu_ig_live() {
    $list = get_transient('inu_ig_live');
    if (!is_array($list)) {
        $list = inu_ig_query('live')['items'];
        set_transient('inu_ig_live', $list, DAY_IN_SECONDS);
    }
    return $list;
}
