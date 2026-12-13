<?php
/**
 * The two lists: where they come from and what an item looks like.
 *
 * Until the client saves, the lists are the build's own (catalog.json). The
 * first save stores a full copy in `inu_catalog_services` /
 * `inu_catalog_projects`; from then on those options are the lists.
 *
 * Service: id, title, tagline, summary, offerings [{name, line}], work [chapter
 *          tags], home (bool), image_id (attachment) or image (build picture),
 *          home_image (build picture for Home's card, used until a new image
 *          is chosen).
 * Project: id, title, subtitle, category, tags [service ids the work belongs
 *          to], other (a service name the client wrote themselves), video
 *          (YouTube id), home (bool), position, image_id or image, home_image.
 *
 * The Portfolio page is grouped by service: one chapter per service that has
 * work, then one per custom "Other" name (build/catalog.js does the same).
 */

defined('ABSPATH') || exit;

/** catalog.json from the build, read once per request. */
function inu_cat_build() {
    static $build = null;
    if (null !== $build) {
        return $build;
    }
    $file  = ABSPATH . 'catalog.json';
    $build = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
    if (!is_array($build) || empty($build['templates'])) {
        $build = array();
    }
    return $build;
}

/** Build pictures carry paths relative to the site root; make them root-relative. */
function inu_cat_root_path($url) {
    $url = (string) $url;
    if ('' === $url || preg_match('#^(/|[a-z][a-z0-9+.-]*:)#i', $url)) {
        return $url;
    }
    return '/' . $url;
}

function inu_cat_default_services() {
    $b = inu_cat_build();
    $out = array();
    foreach ((array) ($b['services'] ?? array()) as $s) {
        $out[] = array(
            'id'         => $s['id'],
            'title'      => $s['title'],
            'tagline'    => $s['tagline'],
            'summary'    => $s['summary'] ?? '',
            'folio'      => (array) ($s['folio'] ?? array()),
            'offerings'  => array_values(array_map(function ($o) {
                return array('name' => (string) $o['name'], 'line' => (string) ($o['line'] ?? ''));
            }, (array) $s['offerings'])),
            'work'       => array_values((array) ($s['work'] ?? array())),
            'home'       => !empty($s['home']),
            'image_id'   => 0,
            'image'      => $s['image'],
            'home_image' => $s['homeImage'] ?? $s['image'],
        );
    }
    return $out;
}

function inu_cat_default_projects() {
    $b = inu_cat_build();
    $out = array();
    foreach ((array) ($b['projects'] ?? array()) as $p) {
        $out[] = array(
            'id'         => $p['id'],
            'title'      => $p['title'],
            'subtitle'   => $p['subtitle'] ?? '',
            'category'   => $p['category'] ?? '',
            'tags'       => array_values((array) ($p['tags'] ?? array())),
            'other'      => (string) ($p['other'] ?? ''),
            'video'      => (string) ($p['video'] ?? ''),
            'home'       => !empty($p['home']),
            'position'   => $p['position'] ?? '',
            'image_id'   => 0,
            'image'      => $p['image'],
            'home_image' => $p['homeImage'] ?? $p['image'],
        );
    }
    return $out;
}

/** Has the client saved this list yet? */
function inu_cat_is_customised($which) {
    return is_array(get_option('inu_catalog_' . $which, null));
}

function inu_cat_services() {
    $saved = get_option('inu_catalog_services', null);
    return is_array($saved) ? inu_cat_migrate_services($saved) : inu_cat_default_services();
}

function inu_cat_projects() {
    $saved = get_option('inu_catalog_projects', null);
    return is_array($saved) ? inu_cat_migrate_projects($saved) : inu_cat_default_projects();
}

/**
 * Lists saved before Batch 9 filed work under six "chapters" (brand, web, film,
 * vfx, performance, social, pr). Work is now filed under the eight services.
 * Read old lists through this map; the next save writes the new form.
 */
function inu_cat_old_tag_map() {
    return array(
        'brand' => 'design-creative', 'web' => 'web-tech', 'film' => 'video-production', 'vfx' => 'video-production',
        'performance' => 'performance-marketing', 'social' => 'social-media', 'pr' => 'pr-branding',
    );
}

function inu_cat_migrate_projects(array $items) {
    $map = inu_cat_old_tag_map();
    foreach ($items as &$p) {
        $tags = array();
        foreach ((array) ($p['tags'] ?? array()) as $t) {
            $tags[] = $map[$t] ?? $t;
        }
        $p['tags']  = array_values(array_unique($tags));
        $p['other'] = (string) ($p['other'] ?? '');
        $p['video'] = (string) ($p['video'] ?? '');
    }
    unset($p);
    return $items;
}

function inu_cat_migrate_services(array $items) {
    $map = inu_cat_old_tag_map();
    foreach ($items as &$s) {
        $work = array();
        foreach ((array) ($s['work'] ?? array()) as $t) {
            $id = $map[$t] ?? $t;
            if ($id !== $s['id']) {
                $work[] = $id;
            }
        }
        $s['work'] = array_values(array_unique($work));
        if (!isset($s['folio']) || !is_array($s['folio'])) {
            $s['folio'] = array();
        }
    }
    unset($s);
    return $items;
}

function inu_cat_save($which, array $items) {
    update_option('inu_catalog_' . $which, array_values($items), false);
}

/* ---- YouTube ---- */

/** The 11-character id from any watch / youtu.be / shorts / embed / live link, or ''. */
function inu_cat_youtube_id($v) {
    $t = trim((string) $v);
    if (preg_match('/^[\w-]{11}$/', $t)) {
        return $t;
    }
    if (preg_match('#(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:[^\#]*&)?v=|embed/|shorts/|live/|v/))([\w-]{11})#i', $t, $m)) {
        return $m[1];
    }
    return '';
}

function inu_cat_youtube_picture($id) {
    $src = 'https://i.ytimg.com/vi/' . $id . '/maxresdefault.jpg';
    return array('src' => $src, 'full' => $src, 'srcset' => $src . ' 1280w', 'width' => 1280, 'height' => 720);
}

/* ---- portfolio categories: the services ---- */

/** A short slug for a name the client wrote under "Other". */
function inu_cat_slug($name) {
    $s = sanitize_title((string) $name);
    return '' === $s ? 'other' : $s;
}

function inu_cat_other_tag(array $p) {
    $o = trim((string) ($p['other'] ?? ''));
    return '' === $o ? '' : 'other-' . inu_cat_slug($o);
}

/** Service ids plus the "other-<name>" tag: everything a project is filed under. */
function inu_cat_project_tags(array $p) {
    $tags = array_values((array) ($p['tags'] ?? array()));
    $o = inu_cat_other_tag($p);
    if ('' !== $o) {
        $tags[] = $o;
    }
    return $tags;
}

/** "Web & tech" -> ["Web", "& tech"]; a long name is cut near the middle. */
function inu_cat_split_title($t) {
    $t = trim((string) $t);
    if (preg_match('/^(.+?) (&|and) (.+)$/i', $t, $m)) {
        return array($m[1], ('and' === strtolower($m[2]) ? 'and' : '&') . ' ' . $m[3]);
    }
    $w = preg_split('/\s+/', $t);
    if (count($w) < 3) {
        return array($t);
    }
    $h = (int) ceil(count($w) / 2);
    return array(implode(' ', array_slice($w, 0, $h)), implode(' ', array_slice($w, $h)));
}

/** One Portfolio chapter for one service. */
function inu_cat_chapter_of(array $s) {
    $f    = (array) ($s['folio'] ?? array());
    $meta = $f['meta'] ?? '';
    if ('' === $meta) {
        $meta = strtoupper(implode(' · ', array_map(function ($o) { return $o['name']; }, (array) ($s['offerings'] ?? array()))));
    }
    return array(
        'id'          => $s['id'],
        'label'       => $s['title'],
        'short'       => $f['short'] ?? $s['title'],
        'title'       => !empty($f['title']) ? (array) $f['title'] : inu_cat_split_title($s['title']),
        'tags'        => array($s['id']),
        'description' => $f['description'] ?? ($s['tagline'] ?? ''),
        'meta'        => $meta,
    );
}

/** The chapters that have work: services in their order, then each custom name. */
function inu_cat_chapters(array $services = null, array $projects = null) {
    $services = null === $services ? inu_cat_services() : $services;
    $projects = null === $projects ? inu_cat_projects() : $projects;
    $chapters = array();
    foreach ($services as $s) {
        $c = inu_cat_chapter_of($s);
        foreach ($projects as $p) {
            if (in_array($c['id'], inu_cat_project_tags($p), true)) {
                $chapters[] = $c;
                break;
            }
        }
    }
    $seen = array();
    foreach ($projects as $p) {
        $tag = inu_cat_other_tag($p);
        if ('' === $tag || isset($seen[$tag])) {
            continue;
        }
        $seen[$tag] = true;
        $name       = trim((string) $p['other']);
        $chapters[] = array(
            'id' => $tag, 'label' => $name, 'short' => $name, 'title' => inu_cat_split_title($name), 'tags' => array($tag),
            'description' => 'Selected ' . $name . ' work.', 'meta' => strtoupper($name),
        );
    }
    return $chapters;
}

function inu_cat_find(array $items, $id) {
    foreach ($items as $i => $item) {
        if ($item['id'] === $id) {
            return $i;
        }
    }
    return -1;
}

/** A slug that no other item in the list has. */
function inu_cat_unique_id(array $items, $title, $except = -1) {
    $base = sanitize_title($title);
    if ('' === $base) {
        $base = 'item';
    }
    $id = $base;
    $n  = 2;
    while (true) {
        $clash = false;
        foreach ($items as $i => $item) {
            if ($i !== $except && $item['id'] === $id) {
                $clash = true;
                break;
            }
        }
        if (!$clash) {
            return $id;
        }
        $id = $base . '-' . $n++;
    }
}

/**
 * A picture as the templates want it: src, full, srcset, width, height.
 * $which is 'image' or 'home_image'. A chosen media-library image wins over
 * both build pictures.
 */
function inu_cat_picture(array $item, $which = 'image') {
    $id = (int) ($item['image_id'] ?? 0);
    if ($id > 0) {
        $src = wp_get_attachment_image_src($id, 'large');
        if ($src) {
            $full   = wp_get_attachment_image_src($id, 'full');
            $srcset = wp_get_attachment_image_srcset($id, 'large');
            return array(
                'src'    => $src[0],
                'full'   => $full ? $full[0] : $src[0],
                'srcset' => $srcset ? $srcset : $src[0] . ' ' . (int) $src[1] . 'w',
                'width'  => (int) $src[1],
                'height' => (int) $src[2],
            );
        }
    }
    // A YouTube link supplies the thumbnail unless the client chose a picture.
    $yt = inu_cat_youtube_id($item['video'] ?? '');
    if ('' !== $yt) {
        return inu_cat_youtube_picture($yt);
    }
    $pic = $item[$which] ?? ($item['image'] ?? null);
    if (!is_array($pic) || empty($pic['src'])) {
        // Nothing to show. A transparent pixel keeps the layout.
        $blank = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
        return array('src' => $blank, 'full' => $blank, 'srcset' => $blank . ' 1w', 'width' => 16, 'height' => 9);
    }
    $srcset = implode(', ', array_map(function ($part) {
        $part = trim($part);
        return inu_cat_root_path($part);
    }, explode(',', (string) ($pic['srcset'] ?? ''))));
    return array(
        'src'    => inu_cat_root_path($pic['src']),
        'full'   => inu_cat_root_path($pic['full'] ?? $pic['src']),
        'srcset' => $srcset,
        'width'  => (int) ($pic['width'] ?? 16),
        'height' => (int) ($pic['height'] ?? 9),
    );
}

/** For the admin list: a small thumbnail URL. */
function inu_cat_thumb(array $item, $which = 'image') {
    $id = (int) ($item['image_id'] ?? 0);
    if ($id > 0) {
        $src = wp_get_attachment_image_url($id, 'medium');
        if ($src) {
            return $src;
        }
    }
    return inu_cat_picture($item, $which)['src'];
}
