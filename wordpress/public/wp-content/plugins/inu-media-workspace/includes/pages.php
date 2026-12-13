<?php
/**
 * The site's pages, as an arrangement the operator owns.
 *
 * The seed below is the site that exists today - five sections in the menu,
 * plus the pages that are reachable but deliberately not in it. After the
 * first activation the code never writes to this list again: order, visibility
 * and any page added later all live in the `ww_ws_pages` option, so the
 * arrangement survives plugin updates.
 *
 * Nothing is ever destroyed. Hiding a page removes it from the public
 * navigation and from the site's own route table; the record and its copy stay
 * exactly where they were, and Restore puts it back.
 */

defined('ABSPATH') || exit;

const WW_WS_PAGES_OPTION   = 'ww_ws_pages';
const WW_WS_HISTORY_OPTION = 'ww_ws_pages_history';
const WW_WS_HISTORY_DEPTH  = 40;

/**
 * The site as it stands.
 *
 * group: primary - in the menu (Let's talk is the header's pill button)
 *        other   - reachable at its own URL, kept out of the menu
 */
function ww_ws_default_pages() {
    return array(
        array(
            'id'      => 'home',
            'label'   => 'Home',
            'route'   => '/',
            'group'   => 'primary',
            'visible' => true,
            'lede'    => 'The opening scene - Beauty is Inside, the belief, the clients, the services, featured work and the numbers.',
        ),
        array(
            'id'      => 'about',
            'label'   => 'About',
            'route'   => '/about',
            'group'   => 'primary',
            'visible' => true,
            'lede'    => 'Not an agency, not a production house - the story, the five moves, the founder and the INU philosophy.',
        ),
        array(
            'id'      => 'services',
            'label'   => 'Services',
            'route'   => '/services',
            'group'   => 'primary',
            'visible' => true,
            'lede'    => 'Ideas into Impact - the full suite of services, the approach and the five-step process.',
        ),
        array(
            'id'      => 'portfolio',
            'label'   => 'Portfolio',
            'route'   => '/portfolio',
            'group'   => 'primary',
            'visible' => true,
            'lede'    => 'Ideas that Deliver - the work, chapter by chapter, with the client wall and the studio.',
        ),
        array(
            'id'      => 'lets-talk',
            'label'   => 'Let’s talk',
            'route'   => '/lets-talk',
            'group'   => 'primary',
            'visible' => true,
            'lede'    => 'Where a brief begins. Every message sent from its form lands in the Enquiries inbox.',
        ),
        array(
            'id'      => 'privacy',
            'label'   => 'Privacy',
            'route'   => '/privacy',
            'group'   => 'other',
            'visible' => true,
            'lede'    => 'Privacy and cookies - the policy every visitor can reach from the footer.',
        ),
    );
}

function ww_ws_seed_pages() {
    if (false !== get_option(WW_WS_PAGES_OPTION, false)) {
        return;
    }
    $pages = ww_ws_default_pages();
    update_option(WW_WS_PAGES_OPTION, $pages, false);
    update_option(WW_WS_HISTORY_OPTION, array(
        'stack' => array($pages),
        'index' => 0,
    ), false);
}

/** Every page, in the operator's order, hidden ones included. */
function ww_ws_pages() {
    $pages = get_option(WW_WS_PAGES_OPTION, null);
    if (!is_array($pages) || !$pages) {
        ww_ws_seed_pages();
        $pages = get_option(WW_WS_PAGES_OPTION, ww_ws_default_pages());
    }
    return array_values(array_map('ww_ws_normalise_page', $pages));
}

function ww_ws_normalise_page($page) {
    $page  = (array) $page;
    $group = isset($page['group']) ? $page['group'] : 'other';
    return array(
        'id'      => sanitize_key(isset($page['id']) ? $page['id'] : ''),
        'label'   => sanitize_text_field(isset($page['label']) ? $page['label'] : ''),
        'route'   => '/' . ltrim(sanitize_text_field(isset($page['route']) ? $page['route'] : '/'), '/'),
        'group'   => in_array($group, array('primary', 'other'), true) ? $group : 'other',
        'visible' => !empty($page['visible']),
        'lede'    => sanitize_text_field(isset($page['lede']) ? $page['lede'] : ''),
    );
}

function ww_ws_page($id) {
    foreach (ww_ws_pages() as $page) {
        if ($page['id'] === $id) {
            return $page;
        }
    }
    return null;
}

/** The pages in a given group, in order. */
function ww_ws_pages_in($group, $visible_only = false) {
    return array_values(array_filter(ww_ws_pages(), function ($page) use ($group, $visible_only) {
        if ($page['group'] !== $group) {
            return false;
        }
        return !$visible_only || $page['visible'];
    }));
}

/** What the public site should render as its navigation, in order. */
function ww_ws_public_navigation() {
    $out = array();
    foreach (ww_ws_pages() as $page) {
        if (!$page['visible'] || 'primary' !== $page['group']) {
            continue;
        }
        $out[] = array(
            'id'    => $page['id'],
            'label' => $page['label'],
            'route' => $page['route'],
        );
    }
    return $out;
}

/* -------------------------------------------------------------------------
 * Writing - every change goes through here, so every change is undoable.
 * ---------------------------------------------------------------------- */

function ww_ws_history() {
    $history = get_option(WW_WS_HISTORY_OPTION, null);
    if (!is_array($history) || !isset($history['stack'][0])) {
        $history = array('stack' => array(ww_ws_pages()), 'index' => 0);
    }
    $history['index'] = max(0, min((int) $history['index'], count($history['stack']) - 1));
    return $history;
}

/**
 * Commit a new arrangement.
 *
 * Anything the operator had undone past is discarded first - the same way a
 * text editor drops the redo tail once you type. The stack is capped so a long
 * afternoon of rearranging cannot grow the options table without bound.
 */
function ww_ws_commit_pages(array $pages) {
    $pages = array_values(array_map('ww_ws_normalise_page', $pages));
    update_option(WW_WS_PAGES_OPTION, $pages, false);

    $history = ww_ws_history();
    $stack   = array_slice($history['stack'], 0, $history['index'] + 1);
    $stack[] = $pages;

    if (count($stack) > WW_WS_HISTORY_DEPTH) {
        $stack = array_slice($stack, count($stack) - WW_WS_HISTORY_DEPTH);
    }

    update_option(WW_WS_HISTORY_OPTION, array(
        'stack' => array_values($stack),
        'index' => count($stack) - 1,
    ), false);

    return $pages;
}

function ww_ws_can_undo() {
    $history = ww_ws_history();
    return $history['index'] > 0;
}

function ww_ws_can_redo() {
    $history = ww_ws_history();
    return $history['index'] < count($history['stack']) - 1;
}

function ww_ws_step_history($direction) {
    $history = ww_ws_history();
    $target  = $history['index'] + ($direction > 0 ? 1 : -1);
    if ($target < 0 || $target > count($history['stack']) - 1) {
        return false;
    }
    $history['index'] = $target;
    update_option(WW_WS_HISTORY_OPTION, $history, false);
    update_option(WW_WS_PAGES_OPTION, $history['stack'][$target], false);
    return true;
}

/* -------------------------------------------------------------------------
 * The operations the Site Settings screen offers.
 * ---------------------------------------------------------------------- */

/** Reorder to exactly the ids given; anything unnamed keeps its place at the end. */
function ww_ws_reorder(array $ordered_ids) {
    $pages = ww_ws_pages();
    $by_id = array();
    foreach ($pages as $page) {
        $by_id[$page['id']] = $page;
    }
    $next = array();
    foreach ($ordered_ids as $id) {
        $id = sanitize_key($id);
        if (isset($by_id[$id])) {
            $next[] = $by_id[$id];
            unset($by_id[$id]);
        }
    }
    foreach ($by_id as $leftover) {
        $next[] = $leftover;
    }
    return ww_ws_commit_pages($next);
}

/** Hide or restore. Never deletes - the record and its copy are untouched. */
function ww_ws_set_visibility($id, $visible) {
    $pages = ww_ws_pages();
    foreach ($pages as &$page) {
        if ($page['id'] === $id) {
            $page['visible'] = (bool) $visible;
        }
    }
    unset($page);
    return ww_ws_commit_pages($pages);
}

/** Move a page between the menu and the reachable-but-unlisted group. */
function ww_ws_set_group($id, $group) {
    $group = in_array($group, array('primary', 'other'), true) ? $group : 'other';
    $pages = ww_ws_pages();
    foreach ($pages as &$page) {
        if ($page['id'] === $id) {
            $page['group'] = $group;
        }
    }
    unset($page);
    return ww_ws_commit_pages($pages);
}

/** A page the client adds later. Lands at the end of its group, visible. */
function ww_ws_add_page($label, $route, $group = 'primary', $lede = '') {
    $label = sanitize_text_field($label);
    $route = '/' . ltrim(sanitize_text_field($route), '/');
    if ('' === $label) {
        return new WP_Error('ww_ws_no_label', 'A page needs a name.');
    }

    $pages = ww_ws_pages();
    $base  = sanitize_key(str_replace('/', '-', trim($route, '/')));
    if ('' === $base) {
        $base = sanitize_key($label);
    }
    $id    = $base;
    $n     = 2;
    $taken = wp_list_pluck($pages, 'id');
    while (in_array($id, $taken, true)) {
        $id = $base . '-' . $n;
        $n++;
    }

    $pages[] = array(
        'id'      => $id,
        'label'   => $label,
        'route'   => $route,
        'group'   => $group,
        'visible' => true,
        'lede'    => '' !== $lede ? sanitize_text_field($lede) : 'Added from Site Settings.',
    );
    ww_ws_commit_pages($pages);
    return $id;
}

function ww_ws_rename_page($id, $label, $route, $lede) {
    $pages = ww_ws_pages();
    foreach ($pages as &$page) {
        if ($page['id'] !== $id) {
            continue;
        }
        if ('' !== trim((string) $label)) {
            $page['label'] = sanitize_text_field($label);
        }
        if ('' !== trim((string) $route)) {
            $page['route'] = '/' . ltrim(sanitize_text_field($route), '/');
        }
        $page['lede'] = sanitize_text_field($lede);
    }
    unset($page);
    return ww_ws_commit_pages($pages);
}
