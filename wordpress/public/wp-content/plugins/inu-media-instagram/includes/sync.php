<?php
/**
 * Keeping up with Instagram.
 *
 * inu_ig_step() does a few seconds of work and returns. The first import runs
 * it again and again until every post is in; after that, every 30 minutes, it
 * reads the newest page and stops at the first page it already knows.
 * Stopping half way is safe: posts are keyed by shortcode, so nothing doubles.
 */

defined('ABSPATH') || exit;

const INU_IG_EVERY = 1800;

function inu_ig_state(array $change = null) {
    $state = get_option('inu_ig_state');
    $state = (is_array($state) ? $state : array()) + array('after' => '', 'full' => false, 'seen' => 0, 'reread' => 0, 'checked' => 0, 'added' => 0, 'error' => '');
    if (null !== $change) {
        $state = $change + $state;
        update_option('inu_ig_state', $state, false);
    }
    return $state;
}

/** Only one check at a time. add_option is atomic, a transient is not. */
function inu_ig_lock() {
    $held = (int) get_option('inu_ig_lock', 0);
    if ($held && time() - $held > 600) {
        delete_option('inu_ig_lock'); // the last run died
    }
    return add_option('inu_ig_lock', time(), '', false);
}

function inu_ig_step($seconds = 15) {
    if ('' === inu_ig_token()) {
        return inu_ig_state();
    }
    if (!inu_ig_lock()) {
        return inu_ig_state() + array('busy' => true);
    }
    ignore_user_abort(true);
    if (function_exists('set_time_limit')) {
        @set_time_limit(280);
    }
    try {
        return inu_ig_step_locked(microtime(true) + $seconds);
    } finally {
        delete_option('inu_ig_lock');
    }
}

function inu_ig_step_locked($until) {
    inu_ig_renew_token();
    $state = inu_ig_state();
    if ($state['full'] && time() - $state['reread'] > WEEK_IN_SECONDS) {
        // Once a week, read everything again: edited captions, and anything that failed to copy.
        $state = inu_ig_state(array('full' => false, 'after' => '', 'seen' => 0));
    }
    $filling = !$state['full'];
    $after   = $filling ? $state['after'] : '';
    $added = 0;
    $mute  = false;
    do {
        $page = inu_ig_page($after);
        if (is_wp_error($page)) {
            return inu_ig_state(array('error' => $page->get_error_message(), 'checked' => time()));
        }
        $new = 0;
        $captions = 0;
        foreach ((array) ($page['data'] ?? array()) as $m) {
            $captions += isset($m['caption']) ? 1 : 0;
            if (microtime(true) > $until) {
                return inu_ig_state(array('more' => true, 'error' => '', 'added' => $state['added'] + $added));
            }
            $did = inu_ig_take($m);
            $new += in_array($did, array('added', 'changed'), true) ? 1 : 0;
            $added += 'added' === $did ? 1 : 0;
        }
        $n     = count((array) ($page['data'] ?? array()));
        $after = $n ? (string) ($page['paging']['cursors']['after'] ?? '') : '';
        $last  = '' === $after;
        if ($filling) {
            $state = inu_ig_state(array('after' => $after, 'full' => $last, 'seen' => $state['seen'] + $n) + ($last ? array('reread' => time()) : array()));
        }
        $mute = $mute || ($n >= 10 && !$captions);
    } while (!$last && ($filling || $new > 0) && microtime(true) < $until);

    return inu_ig_state(array(
        'more' => !$state['full'], 'checked' => time(), 'added' => $state['added'] + $added,
        'error' => $mute ? 'Instagram is not sending the captions, so posts cannot be filed automatically. Make a new token and allow instagram_business_basic.' : '',
    ));
}

/** Bring in one post from the API. Returns known | changed | added | failed. */
function inu_ig_take(array $m) {
    $code = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($m['shortcode'] ?? ''));
    if ('' === $code && preg_match('#/(?:p|reel|tv)/([A-Za-z0-9_-]+)#', (string) ($m['permalink'] ?? ''), $x)) {
        $code = $x[1];
    }
    if ('' === $code) {
        return 'failed';
    }
    $caption = wp_strip_all_tags((string) ($m['caption'] ?? ''));
    $id      = inu_ig_find($code);
    $item    = $id ? inu_ig_get($id) : array('id' => 0, 'shortcode' => $code, 'caption' => $caption, 'time' => strtotime((string) ($m['timestamp'] ?? 'now')) ?: time(), 'status' => 'review') + inu_ig_blank();

    if ($id && !$item['partial']) {
        // A post that arrives with no caption at all is Instagram holding back, not INU deleting its words.
        if (!isset($m['caption']) || trim($item['caption']) === trim($caption)) {
            return 'known';
        }
        $item['caption'] = $caption; // they edited it on Instagram
        inu_ig_put(inu_ig_file($item));
        return 'changed';
    }

    $item['caption']   = $caption;
    $item['type']      = in_array($m['media_type'] ?? '', array('IMAGE', 'VIDEO', 'CAROUSEL_ALBUM'), true) ? $m['media_type'] : 'IMAGE';
    $item['permalink'] = 0 === strpos((string) ($m['permalink'] ?? ''), 'https://www.instagram.com/') ? esc_url_raw($m['permalink']) : 'https://www.instagram.com/p/' . $code . '/';
    $parts = 'CAROUSEL_ALBUM' === $item['type'] ? (array) ($m['children']['data'] ?? array()) : array($m);
    if (!$parts) {
        $parts = array($m);
    }

    $media = array();
    $item['partial'] = false;
    foreach (array_slice($parts, 0, 20) as $n => $part) {
        $video = 'VIDEO' === ($part['media_type'] ?? '');
        $image = inu_ig_fetch($video ? ($part['thumbnail_url'] ?? '') : ($part['media_url'] ?? ''), $code . '-' . ($n + 1), 'image');
        if (!$image) {
            $item['partial'] = true;
            continue;
        }
        $file = 0;
        if ($video) {
            // No media_url means licensed music: Instagram keeps the file, and its own player shows it.
            $file = empty($part['media_url']) ? 0 : inu_ig_fetch($part['media_url'], $code . '-' . ($n + 1), 'video');
        }
        $media[] = array('image' => $image, 'video' => $file, 'out' => $video && !$file);
    }
    if (!$media) {
        return 'failed'; // no picture, no card; the next check tries again
    }
    $old = $item['media'];
    $item['media'] = $media;
    $saved = inu_ig_put(inu_ig_file($item));
    if (is_wp_error($saved)) {
        return 'failed';
    }
    foreach ($old as $o) {
        foreach (array('image', 'video') as $k) {
            if (!empty($o[$k])) {
                wp_delete_attachment((int) $o[$k], true);
            }
        }
    }
    return $id ? 'changed' : 'added';
}

/** Copy one picture or video onto this site. Instagram's own links stop working after a while. */
function inu_ig_fetch($url, $name, $kind) {
    $url  = (string) $url;
    $host = (string) wp_parse_url($url, PHP_URL_HOST);
    $ours = preg_match('/(^|\.)(cdninstagram\.com|fbcdn\.net)$/', $host) && 'https' === wp_parse_url($url, PHP_URL_SCHEME);
    if (!$ours && !apply_filters('inu_ig_allow_media_url', false, $url)) {
        return 0;
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $tmp = wp_tempnam($name);
    $res = wp_remote_get($url, array('timeout' => 'video' === $kind ? 120 : 30, 'stream' => true, 'filename' => $tmp, 'limit_response_size' => 'video' === $kind ? 120 * MB_IN_BYTES : 15 * MB_IN_BYTES));
    if (is_wp_error($res) || 200 !== wp_remote_retrieve_response_code($res)) {
        wp_delete_file($tmp);
        return 0;
    }
    // Trust the file, not its name.
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $ext  = ('video' === $kind ? array('video/mp4' => 'mp4') : array('image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/png' => 'png'))[$mime] ?? '';
    $size = (int) wp_remote_retrieve_header($res, 'content-length');
    if ('' === $ext || ($size && $size !== filesize($tmp))) {
        wp_delete_file($tmp);
        return 0;
    }
    $allow = function ($types) { return $types + array('mp4' => 'video/mp4', 'webp' => 'image/webp'); };
    add_filter('upload_mimes', $allow);
    add_filter('upload_dir', 'inu_ig_upload_dir');
    $id = media_handle_sideload(array('name' => 'inu-ig-' . sanitize_file_name($name) . '.' . $ext, 'tmp_name' => $tmp), 0, 'Instagram ' . $name);
    remove_filter('upload_dir', 'inu_ig_upload_dir');
    remove_filter('upload_mimes', $allow);
    if (is_wp_error($id)) {
        wp_delete_file($tmp);
        return 0;
    }
    return (int) $id;
}

function inu_ig_upload_dir($dir) {
    $dir['subdir'] = '/instagram';
    $dir['path']   = $dir['basedir'] . '/instagram';
    $dir['url']    = $dir['baseurl'] . '/instagram';
    return $dir;
}

/* ---- on its own ---- */

add_filter('cron_schedules', function ($s) {
    return $s + array('inu_ig_half_hour' => array('interval' => INU_IG_EVERY, 'display' => 'Every 30 minutes'));
});

add_action('init', function () {
    if ('' !== inu_ig_token() && !wp_next_scheduled('inu_ig_sync')) {
        wp_schedule_event(time() + 60, 'inu_ig_half_hour', 'inu_ig_sync');
    }
});

add_action('inu_ig_sync', function () {
    $state = inu_ig_step(40);
    if (!empty($state['more'])) {
        wp_schedule_single_event(time() + 60, 'inu_ig_sync', array('again'));
    }
});
