<?php
/**
 * The two screens the client uses: Services and Portfolio.
 *
 * Each is a list (drag to reorder, tick what shows on Home) and an edit form.
 * Everything posts to admin-post.php with a nonce, then comes back here with
 * a notice. No JavaScript is needed to save; the script only adds dragging,
 * the image picker and the "add a line" buttons.
 */

defined('ABSPATH') || exit;

const INU_CAT_CAP = 'ww_manage_site';

function inu_cat_cap() {
    return current_user_can(INU_CAT_CAP) ? INU_CAT_CAP : 'manage_options';
}

/* -------------------------------------------------------------------------
 * The sidebar: Services and Portfolio at the top, then the Site Editor, then
 * INU Media (Site Settings, Saved sessions). The unused overview and
 * WordPress Posts / Pages / Comments stay out of the client's menu.
 * ---------------------------------------------------------------------- */

add_action('admin_menu', function () {
    $cap = inu_cat_cap();
    add_menu_page('Services', 'Services', $cap, 'inu-services', 'inu_cat_screen_services', 'dashicons-screenoptions', 2.1);
    add_menu_page('Portfolio', 'Portfolio', $cap, 'inu-portfolio', 'inu_cat_screen_portfolio', 'dashicons-portfolio', 2.2);
}, 9);

add_action('admin_menu', function () {
    // The Site Editor keeps its own top-level entry ("Site Editor", ww-studio).
    // Batch 8 hid it; Batch 9 puts it back, so it is not repeated under INU Media.
    if (defined('WW_WS_MENU')) {
        remove_submenu_page(WW_WS_MENU, WW_WS_MENU);
        remove_submenu_page(WW_WS_MENU, 'admin.php?page=ww-studio');
        remove_submenu_page(WW_WS_MENU, 'upload.php');
    }
    remove_menu_page('edit.php');
    remove_menu_page('edit.php?post_type=page');
    remove_menu_page('edit-comments.php');
}, 999);

// The toolbar's "+ New" and comments bubble point at the same unused screens.
add_action('admin_bar_menu', function ($bar) {
    $bar->remove_node('new-post');
    $bar->remove_node('new-page');
    $bar->remove_node('comments');
}, 999);

/* -------------------------------------------------------------------------
 * Assets
 * ---------------------------------------------------------------------- */

add_action('admin_enqueue_scripts', function () {
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if (!in_array($page, array('inu-services', 'inu-portfolio'), true)) {
        return;
    }
    // The workspace's own admin look (INU fonts, cream and orange) when present.
    if (defined('WW_WS_URL') && defined('WW_WS_DIR') && is_readable(WW_WS_DIR . 'assets/admin.css')) {
        wp_enqueue_style('ww-ws-admin', WW_WS_URL . 'assets/admin.css', array(), filemtime(WW_WS_DIR . 'assets/admin.css'));
        if (function_exists('ww_ws_site_font_faces')) {
            wp_add_inline_style('ww-ws-admin', ww_ws_site_font_faces());
        }
    }
    wp_enqueue_style('inu-cat-admin', INU_CAT_URL . 'assets/admin.css', array(), filemtime(INU_CAT_DIR . 'assets/admin.css'));
    wp_enqueue_media();
    wp_enqueue_script('inu-cat-admin', INU_CAT_URL . 'assets/admin.js', array('jquery', 'jquery-ui-sortable', 'media-views'), filemtime(INU_CAT_DIR . 'assets/admin.js'), true);
});

/* -------------------------------------------------------------------------
 * Shared bits
 * ---------------------------------------------------------------------- */

function inu_cat_kind($which) {
    return 'services' === $which
        ? array('page' => 'inu-services', 'one' => 'service', 'One' => 'Service', 'many' => 'Services', 'home' => 'On Home')
        : array('page' => 'inu-portfolio', 'one' => 'project', 'One' => 'Project', 'many' => 'Portfolio', 'home' => 'Featured on Home');
}

function inu_cat_url($which, array $args = array()) {
    return add_query_arg($args, admin_url('admin.php?page=' . inu_cat_kind($which)['page']));
}

function inu_cat_notice() {
    $msg = isset($_GET['inu_msg']) ? sanitize_key(wp_unslash($_GET['inu_msg'])) : '';
    $text = array(
        'saved'    => 'Saved. The website shows it now.',
        'order'    => 'Order and Home picks saved.',
        'deleted'  => 'Removed from the website.',
        'reset'    => 'Back to the website’s original list.',
        'invalid'  => 'Please give it a title.',
        'nochapter'=> 'Pick at least one service (or write your own under “Other”), so the project has a place on the Portfolio page.',
        'badvideo' => 'That does not look like a YouTube link. Paste the video’s address, e.g. https://www.youtube.com/watch?v=…',
    );
    if (!isset($text[$msg])) {
        return;
    }
    $bad = in_array($msg, array('invalid', 'nochapter', 'badvideo'), true);
    echo '<div class="inu-cat-notice' . ($bad ? ' is-bad' : '') . '" role="status">' . esc_html($text[$msg]) . '</div>';
}

function inu_cat_image_field(array $item, $which) {
    $id       = (int) ($item['image_id'] ?? 0);
    $video    = 'projects' === $which ? inu_cat_youtube_id($item['video'] ?? '') : '';
    $has_art  = is_array($item['image'] ?? null) && !empty($item['image']['src']);
    // What the picture would be without a chosen image: the YouTube thumbnail, else the build's own art.
    $original = '' !== $video ? inu_cat_youtube_picture($video)['src'] : ($has_art ? inu_cat_picture(array('image_id' => 0) + $item, 'image')['src'] : '');
    $shown    = $id > 0 ? inu_cat_thumb($item) : $original;
    ?>
    <div class="inu-cat-image<?php echo '' === $shown ? ' is-empty' : ''; ?>" data-inu-image data-kind="<?php echo esc_attr($which); ?>" data-art="<?php echo $has_art ? esc_url(inu_cat_picture(array('image_id' => 0, 'video' => '') + $item, 'image')['src']) : ''; ?>">
        <div class="inu-cat-image-preview">
            <img src="<?php echo esc_url($shown); ?>" alt="" data-inu-image-preview <?php echo '' === $shown ? 'hidden' : ''; ?>>
            <span class="inu-cat-image-none">No thumbnail yet</span>
        </div>
        <p class="inu-cat-image-state" data-inu-image-state></p>
        <input type="hidden" name="image_id" value="<?php echo (int) $id; ?>" data-inu-image-id>
        <div class="inu-cat-image-actions">
            <button type="button" class="inu-cat-btn" data-inu-image-choose>Choose image</button>
            <button type="button" class="inu-cat-link" data-inu-image-original hidden>Use the original</button>
        </div>
        <p class="inu-cat-help"><?php echo 'services' === $which
            ? 'A wide picture works best (about 16:9). It opens the service’s own page and sits on its card.'
            : 'A wide picture works best (16:9). With a YouTube link the video’s own thumbnail is used automatically — choose an image only if you want a different thumbnail.'; ?></p>
    </div>
    <?php
}

/* -------------------------------------------------------------------------
 * List screens
 * ---------------------------------------------------------------------- */

function inu_cat_screen_services() {
    isset($_GET['edit']) || isset($_GET['new']) ? inu_cat_edit_screen('services') : inu_cat_list_screen('services');
}

function inu_cat_screen_portfolio() {
    isset($_GET['edit']) || isset($_GET['new']) ? inu_cat_edit_screen('projects') : inu_cat_list_screen('projects');
}

/** One row of a list: grip, number, picture, name, Home tick, links. */
function inu_cat_row($which, array $item, $n, array $service_titles = array()) {
    $k = inu_cat_kind($which);
    $sub = 'services' === $which ? $item['tagline'] : trim($item['subtitle'] . ' — ' . $item['category'], ' —');
    if ('services' !== $which) {
        $also = array();
        foreach (array_slice(array_values((array) $item['tags']), 1) as $t) {
            if (isset($service_titles[$t])) {
                $also[] = $service_titles[$t];
            }
        }
        if ($also) {
            $sub .= ' · also in ' . implode(', ', $also);
        }
    }
    ?>
    <li class="inu-cat-row">
        <input type="hidden" name="order[]" value="<?php echo esc_attr($item['id']); ?>">
        <span class="inu-cat-grip" aria-hidden="true" title="Drag to reorder">⋮⋮</span>
        <span class="inu-cat-num"><?php echo esc_html(inu_cat_pad($n)); ?></span>
        <img class="inu-cat-thumb" src="<?php echo esc_url(inu_cat_thumb($item)); ?>" alt="" loading="lazy">
        <a class="inu-cat-name" href="<?php echo esc_url(inu_cat_url($which, array('edit' => $item['id']))); ?>">
            <strong><?php echo esc_html($item['title']); ?><?php if (!empty($item['video'])) : ?> <i class="inu-cat-yt" title="Has a YouTube video">▶ video</i><?php endif; ?></strong>
            <span><?php echo esc_html($sub); ?></span>
        </a>
        <label class="inu-cat-home">
            <input type="checkbox" name="home[]" value="<?php echo esc_attr($item['id']); ?>" <?php checked(!empty($item['home'])); ?>>
            <span><?php echo esc_html($k['home']); ?></span>
        </label>
        <span class="inu-cat-actions">
            <a href="<?php echo esc_url(inu_cat_url($which, array('edit' => $item['id']))); ?>">Edit</a>
            <?php if ('services' === $which) : ?>
                <a href="<?php echo esc_url(home_url('/services/' . $item['id'])); ?>" target="_blank" rel="noopener">View ↗</a>
            <?php endif; ?>
        </span>
    </li>
    <?php
}

/**
 * The Portfolio, grouped the way the website groups it: one section per
 * service (all of them, even empty ones), then one per custom "Other" name.
 * Each project is listed once, under the first service it is filed under.
 */
function inu_cat_project_groups(array $services, array $projects) {
    $groups = array();
    $titles = array();
    foreach ($services as $s) {
        $groups[$s['id']] = array('label' => $s['title'], 'add' => array('service' => $s['id']), 'items' => array());
        $titles[$s['id']] = $s['title'];
    }
    $others = array();
    foreach ($projects as $p) {
        $home = null;
        foreach ((array) $p['tags'] as $t) {
            if (isset($groups[$t])) {
                $home = $t;
                break;
            }
        }
        if (null === $home) {
            $name = trim((string) ($p['other'] ?? ''));
            $home = 'other-' . inu_cat_slug('' === $name ? 'More work' : $name);
            if (!isset($others[$home])) {
                $others[$home] = array('label' => '' === $name ? 'More work' : $name, 'add' => array('other' => 1), 'items' => array());
            }
            $others[$home]['items'][] = $p;
            continue;
        }
        $groups[$home]['items'][] = $p;
    }
    return array($groups, $others, $titles);
}

function inu_cat_portfolio_list_screen() {
    $which    = 'projects';
    $k        = inu_cat_kind($which);
    $services = inu_cat_services();
    $items    = inu_cat_projects();
    list($groups, $others, $titles) = inu_cat_project_groups($services, $items);
    $home = count(array_filter($items, function ($i) { return !empty($i['home']); }));
    ?>
    <div class="wrap ww inu-cat">
        <header class="inu-cat-head">
            <div>
                <h1 class="ww-title">Portfolio</h1>
                <p class="ww-lede">The work, filed under INU’s services. The Portfolio page shows one row for every service that has work, so add a project under the service it belongs to. Featured ones also run across Home.</p>
            </div>
            <div class="inu-cat-head-actions">
                <a class="inu-cat-link" href="<?php echo esc_url(home_url('/portfolio')); ?>" target="_blank" rel="noopener">View on the website ↗</a>
                <a class="inu-cat-btn is-primary" href="<?php echo esc_url(inu_cat_url($which, array('new' => 1))); ?>">Add a project</a>
            </div>
        </header>
        <?php inu_cat_notice(); ?>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="inu-cat-listform">
            <input type="hidden" name="action" value="inu_cat_save_list">
            <input type="hidden" name="which" value="<?php echo esc_attr($which); ?>">
            <?php wp_nonce_field('inu_cat_list_' . $which); ?>
            <div class="inu-cat-listhead">
                <span><?php echo count($items); ?> projects · drag to change the order inside a service</span>
                <span><?php echo (int) $home; ?> featured on Home</span>
            </div>

            <?php
            $number = 0;
            foreach (array_merge($groups, $others) as $gid => $g) :
                $count = count($g['items']);
                ?>
            <section class="inu-cat-group<?php echo $count ? '' : ' is-empty'; ?>" id="group-<?php echo esc_attr($gid); ?>">
                <header class="inu-cat-grouphead">
                    <h2><?php echo esc_html($g['label']); ?> <em><?php echo (int) $count; ?> <?php echo 1 === $count ? 'project' : 'projects'; ?></em></h2>
                    <a class="inu-cat-link" href="<?php echo esc_url(inu_cat_url($which, array('new' => 1) + $g['add'])); ?>">+ Add a project here</a>
                </header>
                <?php if ($count) : ?>
                <ol class="inu-cat-list" data-inu-sortable>
                    <?php foreach ($g['items'] as $n => $item) { inu_cat_row($which, $item, $n + 1, $titles); } ?>
                </ol>
                <?php else : ?>
                <p class="inu-cat-none">Nothing filed here yet — it will appear on the Portfolio page as soon as there is a project.</p>
                <?php endif; ?>
            </section>
            <?php endforeach; ?>

            <section class="inu-cat-group is-empty" id="group-other">
                <header class="inu-cat-grouphead">
                    <h2>Other <em>your own name</em></h2>
                    <a class="inu-cat-link" href="<?php echo esc_url(inu_cat_url($which, array('new' => 1, 'other' => 1))); ?>">+ Add a project under another name</a>
                </header>
                <p class="inu-cat-none">Work that is not one of the services above? Add it, tick “Other” and write the name — the website then gets a row with that name.</p>
            </section>

            <div class="inu-cat-savebar">
                <button type="submit" class="inu-cat-btn is-primary">Save order &amp; Home picks</button>
            </div>
        </form>

        <?php if (inu_cat_is_customised($which)) : ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="inu-cat-reset" data-inu-confirm="Put back the website’s original portfolio list? Your changes to this list will be lost.">
            <input type="hidden" name="action" value="inu_cat_reset">
            <input type="hidden" name="which" value="<?php echo esc_attr($which); ?>">
            <?php wp_nonce_field('inu_cat_reset_' . $which); ?>
            <button type="submit" class="inu-cat-link is-quiet">Start over from the website’s original list</button>
        </form>
        <?php endif; ?>
    </div>
    <?php
}

function inu_cat_list_screen($which) {
    if ('services' !== $which) {
        inu_cat_portfolio_list_screen();
        return;
    }
    $k     = inu_cat_kind($which);
    $items = 'services' === $which ? inu_cat_services() : inu_cat_projects();
    $home  = count(array_filter($items, function ($i) { return !empty($i['home']); }));
    $live  = 'services' === $which ? home_url('/services') : home_url('/portfolio');
    ?>
    <div class="wrap ww inu-cat">
        <header class="inu-cat-head">
            <div>
                <h1 class="ww-title"><?php echo esc_html($k['many']); ?></h1>
                <p class="ww-lede"><?php echo 'services' === $which
                    ? 'Everything INU offers. The website’s Services page, each service’s own page and the “What we do” cards on Home all follow this list.'
                    : 'The work. The Portfolio page groups these by the kind of work, and the ones featured here run across Home.'; ?></p>
            </div>
            <div class="inu-cat-head-actions">
                <a class="inu-cat-link" href="<?php echo esc_url($live); ?>" target="_blank" rel="noopener">View on the website ↗</a>
                <a class="inu-cat-btn is-primary" href="<?php echo esc_url(inu_cat_url($which, array('new' => 1))); ?>">Add a <?php echo esc_html($k['one']); ?></a>
            </div>
        </header>
        <?php inu_cat_notice(); ?>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="inu-cat-listform">
            <input type="hidden" name="action" value="inu_cat_save_list">
            <input type="hidden" name="which" value="<?php echo esc_attr($which); ?>">
            <?php wp_nonce_field('inu_cat_list_' . $which); ?>
            <div class="inu-cat-listhead">
                <span><?php echo count($items); ?> <?php echo esc_html(1 === count($items) ? $k['one'] : ('services' === $which ? 'services' : 'projects')); ?> · drag to change the order</span>
                <span><?php echo (int) $home; ?> <?php echo 'services' === $which ? 'on Home (six fill one row)' : 'featured on Home'; ?></span>
            </div>
            <ol class="inu-cat-list" data-inu-sortable>
                <?php foreach ($items as $n => $item) : ?>
                <li class="inu-cat-row">
                    <input type="hidden" name="order[]" value="<?php echo esc_attr($item['id']); ?>">
                    <span class="inu-cat-grip" aria-hidden="true" title="Drag to reorder">⋮⋮</span>
                    <span class="inu-cat-num"><?php echo esc_html(inu_cat_pad($n + 1)); ?></span>
                    <img class="inu-cat-thumb" src="<?php echo esc_url(inu_cat_thumb($item)); ?>" alt="" loading="lazy">
                    <a class="inu-cat-name" href="<?php echo esc_url(inu_cat_url($which, array('edit' => $item['id']))); ?>">
                        <strong><?php echo esc_html($item['title']); ?></strong>
                        <span><?php echo esc_html('services' === $which ? $item['tagline'] : trim($item['subtitle'] . ' — ' . $item['category'], ' —')); ?></span>
                    </a>
                    <label class="inu-cat-home">
                        <input type="checkbox" name="home[]" value="<?php echo esc_attr($item['id']); ?>" <?php checked(!empty($item['home'])); ?>>
                        <span><?php echo esc_html($k['home']); ?></span>
                    </label>
                    <span class="inu-cat-actions">
                        <a href="<?php echo esc_url(inu_cat_url($which, array('edit' => $item['id']))); ?>">Edit</a>
                        <?php if ('services' === $which) : ?>
                            <a href="<?php echo esc_url(home_url('/services/' . $item['id'])); ?>" target="_blank" rel="noopener">View ↗</a>
                        <?php endif; ?>
                    </span>
                </li>
                <?php endforeach; ?>
            </ol>
            <div class="inu-cat-savebar">
                <button type="submit" class="inu-cat-btn is-primary">Save order &amp; Home picks</button>
            </div>
        </form>

        <?php if (inu_cat_is_customised($which)) : ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="inu-cat-reset" data-inu-confirm="Put back the website’s original <?php echo esc_attr(strtolower($k['many'])); ?> list? Your changes to this list will be lost.">
            <input type="hidden" name="action" value="inu_cat_reset">
            <input type="hidden" name="which" value="<?php echo esc_attr($which); ?>">
            <?php wp_nonce_field('inu_cat_reset_' . $which); ?>
            <button type="submit" class="inu-cat-link is-quiet">Start over from the website’s original list</button>
        </form>
        <?php endif; ?>
    </div>
    <?php
}

/* -------------------------------------------------------------------------
 * Edit screen
 * ---------------------------------------------------------------------- */

function inu_cat_edit_screen($which) {
    $k     = inu_cat_kind($which);
    $items = 'services' === $which ? inu_cat_services() : inu_cat_projects();
    $id    = isset($_GET['edit']) ? sanitize_title(wp_unslash($_GET['edit'])) : '';
    $at    = '' === $id ? -1 : inu_cat_find($items, $id);
    if ('' !== $id && $at < 0) {
        echo '<div class="wrap ww inu-cat"><p>That ' . esc_html($k['one']) . ' is not in the list any more. <a href="' . esc_url(inu_cat_url($which)) . '">Back to ' . esc_html($k['many']) . '</a></p></div>';
        return;
    }
    $item = $at >= 0 ? $items[$at] : ('services' === $which
        ? array('id' => '', 'title' => '', 'tagline' => '', 'summary' => '', 'offerings' => array(array('name' => '', 'line' => '')), 'work' => array(), 'home' => false, 'image_id' => 0, 'image' => null, 'home_image' => null)
        : array('id' => '', 'title' => '', 'subtitle' => '', 'category' => '', 'tags' => isset($_GET['service']) ? array(sanitize_title(wp_unslash($_GET['service']))) : array(), 'other' => isset($_GET['other']) ? ' ' : '', 'video' => '', 'home' => false, 'position' => '', 'image_id' => 0, 'image' => null, 'home_image' => null));
    $item['other'] = (string) ($item['other'] ?? '');
    $item['video'] = (string) ($item['video'] ?? '');
    $all_services  = inu_cat_services();
    ?>
    <div class="wrap ww inu-cat">
        <a class="inu-cat-back" href="<?php echo esc_url(inu_cat_url($which)); ?>">← <?php echo esc_html($k['many']); ?></a>
        <header class="inu-cat-head">
            <h1 class="ww-title"><?php echo $at >= 0 ? esc_html($item['title']) : 'New ' . esc_html($k['one']); ?></h1>
            <?php if ($at >= 0 && 'services' === $which) : ?>
                <a class="inu-cat-link" href="<?php echo esc_url(home_url('/services/' . $item['id'])); ?>" target="_blank" rel="noopener">View its page ↗</a>
            <?php endif; ?>
        </header>
        <?php inu_cat_notice(); ?>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="inu-cat-form">
            <input type="hidden" name="action" value="inu_cat_save_item">
            <input type="hidden" name="which" value="<?php echo esc_attr($which); ?>">
            <input type="hidden" name="id" value="<?php echo esc_attr($item['id']); ?>">
            <?php wp_nonce_field('inu_cat_item_' . $which); ?>

            <div class="inu-cat-grid">
                <div class="inu-cat-main">
                    <label class="inu-cat-field">
                        <span>Title</span>
                        <input type="text" name="title" value="<?php echo esc_attr($item['title']); ?>" required maxlength="80" placeholder="<?php echo 'services' === $which ? 'e.g. Web & tech solutions' : 'e.g. Zouq'; ?>">
                        <?php if ('services' === $which) : ?><em>The last word is painted in orange on the service’s page.</em><?php endif; ?>
                    </label>

                    <?php if ('services' === $which) : ?>
                        <label class="inu-cat-field">
                            <span>One line</span>
                            <input type="text" name="tagline" value="<?php echo esc_attr($item['tagline']); ?>" maxlength="90" placeholder="Digital experiences that convert.">
                            <em>On the cards and under the title. Keep it short.</em>
                        </label>
                        <label class="inu-cat-field">
                            <span>Introduction</span>
                            <textarea name="summary" rows="4" maxlength="600" placeholder="Two or three sentences on what this service is and how INU does it."><?php echo esc_textarea($item['summary']); ?></textarea>
                        </label>

                        <fieldset class="inu-cat-field">
                            <span>What’s included</span>
                            <em>Each one is a numbered line on the service’s page; the names also list on its card.</em>
                            <ol class="inu-cat-offerings" data-inu-offerings>
                                <?php foreach ((array) $item['offerings'] as $o) : ?>
                                <li class="inu-cat-offering">
                                    <span class="inu-cat-grip" aria-hidden="true">⋮⋮</span>
                                    <input type="text" name="offer_name[]" value="<?php echo esc_attr($o['name']); ?>" placeholder="e.g. Landing pages" maxlength="60" aria-label="Name">
                                    <textarea name="offer_line[]" rows="2" placeholder="One line on what it means for the client" maxlength="160" aria-label="Line"><?php echo esc_textarea($o['line'] ?? ''); ?></textarea>
                                    <button type="button" class="inu-cat-remove" data-inu-remove aria-label="Remove">×</button>
                                </li>
                                <?php endforeach; ?>
                            </ol>
                            <button type="button" class="inu-cat-link" data-inu-add-offering>+ Add one</button>
                        </fieldset>

                        <fieldset class="inu-cat-field">
                            <span>Also show work from</span>
                            <em>The projects filed under this service always appear under “Selected work” on its page. Tick other services to bring their projects in too.</em>
                            <div class="inu-cat-checks">
                                <?php foreach ($all_services as $c) : if ($c['id'] === $item['id']) { continue; } ?>
                                <label><input type="checkbox" name="work[]" value="<?php echo esc_attr($c['id']); ?>" <?php checked(in_array($c['id'], (array) ($item['work'] ?? array()), true)); ?>> <?php echo esc_html($c['title']); ?></label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php else : ?>
                        <label class="inu-cat-field">
                            <span>Client or project line</span>
                            <input type="text" name="subtitle" value="<?php echo esc_attr($item['subtitle']); ?>" maxlength="80" placeholder="e.g. Masala brand">
                        </label>
                        <fieldset class="inu-cat-field">
                            <span>Which service is this work for?</span>
                            <em>Where it sits on the Portfolio page. Pick one or more — the first is its main home in this list.</em>
                            <div class="inu-cat-checks">
                                <?php foreach ($all_services as $c) : ?>
                                <label><input type="checkbox" name="tags[]" value="<?php echo esc_attr($c['id']); ?>" <?php checked(in_array($c['id'], (array) $item['tags'], true)); ?>> <?php echo esc_html($c['title']); ?></label>
                                <?php endforeach; ?>
                                <label class="inu-cat-other"><input type="checkbox" name="other_on" value="1" data-inu-other-toggle <?php checked('' !== $item['other']); ?>> Other…</label>
                            </div>
                            <div class="inu-cat-other-name" data-inu-other-name <?php echo '' !== $item['other'] ? '' : 'hidden'; ?>>
                                <input type="text" name="other" value="<?php echo esc_attr(trim($item['other'])); ?>" maxlength="60" placeholder="Write the service or kind of work, e.g. Podcasts" aria-label="Your own name">
                                <em>The Portfolio page gets its own row with this name.</em>
                            </div>
                        </fieldset>
                        <label class="inu-cat-field">
                            <span>What we did</span>
                            <input type="text" name="category" value="<?php echo esc_attr($item['category']); ?>" maxlength="120" placeholder="e.g. Brand identity · Packaging · Content">
                            <em>Separate with “ · ”. Home shows only the first part.</em>
                        </label>
                        <label class="inu-cat-field">
                            <span>YouTube link</span>
                            <input type="text" name="video" value="<?php echo esc_attr('' !== $item['video'] ? 'https://www.youtube.com/watch?v=' . $item['video'] : ''); ?>" maxlength="200" placeholder="https://www.youtube.com/watch?v=…" data-inu-video inputmode="url" autocomplete="off">
                            <em>Optional. Its thumbnail becomes the project’s picture. On the website the card plays a quiet preview when someone hovers it, and opens the video when they click.</em>
                        </label>
                    <?php endif; ?>
                </div>

                <aside class="inu-cat-side">
                    <div class="inu-cat-field">
                        <span>Image</span>
                        <?php inu_cat_image_field($item, $which); ?>
                    </div>
                    <label class="inu-cat-toggle">
                        <input type="checkbox" name="home" value="1" <?php checked(!empty($item['home'])); ?>>
                        <span><?php echo esc_html($k['home']); ?></span>
                    </label>
                </aside>
            </div>

            <div class="inu-cat-savebar">
                <button type="submit" class="inu-cat-btn is-primary"><?php echo $at >= 0 ? 'Save' : 'Add to the website'; ?></button>
                <a class="inu-cat-link" href="<?php echo esc_url(inu_cat_url($which)); ?>">Cancel</a>
            </div>
        </form>

        <?php if ($at >= 0) : ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="inu-cat-reset" data-inu-confirm="Remove “<?php echo esc_attr($item['title']); ?>” from the website?">
            <input type="hidden" name="action" value="inu_cat_delete">
            <input type="hidden" name="which" value="<?php echo esc_attr($which); ?>">
            <input type="hidden" name="id" value="<?php echo esc_attr($item['id']); ?>">
            <?php wp_nonce_field('inu_cat_delete_' . $which); ?>
            <button type="submit" class="inu-cat-link is-danger">Remove this <?php echo esc_html($k['one']); ?></button>
        </form>
        <?php endif; ?>
    </div>
    <?php
}

/* -------------------------------------------------------------------------
 * Saving
 * ---------------------------------------------------------------------- */

function inu_cat_request_which() {
    $which = isset($_POST['which']) ? sanitize_key(wp_unslash($_POST['which'])) : '';
    if (!in_array($which, array('services', 'projects'), true)) {
        wp_die('Unknown list.');
    }
    if (!current_user_can(inu_cat_cap())) {
        wp_die('You are not allowed to change this.');
    }
    return $which;
}

function inu_cat_back($which, array $args) {
    wp_safe_redirect(inu_cat_url($which, $args));
    exit;
}

function inu_cat_text($key, $max) {
    $v = isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
    return mb_substr($v, 0, $max);
}

add_action('admin_post_inu_cat_save_item', function () {
    $which = inu_cat_request_which();
    check_admin_referer('inu_cat_item_' . $which);
    $items = 'services' === $which ? inu_cat_services() : inu_cat_projects();
    $id    = isset($_POST['id']) ? sanitize_title(wp_unslash($_POST['id'])) : '';
    $at    = '' === $id ? -1 : inu_cat_find($items, $id);
    $title = inu_cat_text('title', 80);
    if ('' === $title) {
        inu_cat_back($which, $at >= 0 ? array('edit' => $id, 'inu_msg' => 'invalid') : array('new' => 1, 'inu_msg' => 'invalid'));
    }
    $item = $at >= 0 ? $items[$at] : array('id' => inu_cat_unique_id($items, $title), 'image' => null, 'home_image' => null, 'position' => '', 'folio' => array());
    $item['title']    = $title;
    $item['home']     = !empty($_POST['home']);
    $image_id         = isset($_POST['image_id']) ? absint($_POST['image_id']) : 0;
    $item['image_id'] = $image_id && wp_attachment_is_image($image_id) ? $image_id : 0;

    if ('services' === $which) {
        $item['tagline'] = inu_cat_text('tagline', 90);
        $item['summary'] = isset($_POST['summary']) ? mb_substr(sanitize_textarea_field(wp_unslash($_POST['summary'])), 0, 600) : '';
        $names = isset($_POST['offer_name']) ? (array) wp_unslash($_POST['offer_name']) : array();
        $lines = isset($_POST['offer_line']) ? (array) wp_unslash($_POST['offer_line']) : array();
        $offerings = array();
        foreach ($names as $n => $name) {
            $name = mb_substr(sanitize_text_field($name), 0, 60);
            if ('' === $name) {
                continue;
            }
            $offerings[] = array('name' => $name, 'line' => mb_substr(sanitize_text_field($lines[$n] ?? ''), 0, 160));
        }
        $item['offerings'] = $offerings;
        $valid = array_diff(array_map(function ($x) { return $x['id']; }, $items), array($item['id']));
        $item['work'] = array_values(array_intersect($valid, array_map('sanitize_title', isset($_POST['work']) ? (array) wp_unslash($_POST['work']) : array())));
    } else {
        $item['subtitle'] = inu_cat_text('subtitle', 80);
        $item['category'] = inu_cat_text('category', 120);
        $valid = array_map(function ($s) { return $s['id']; }, inu_cat_services());
        $picked = array_map('sanitize_title', isset($_POST['tags']) ? (array) wp_unslash($_POST['tags']) : array());
        // Keep the order of the services list, so the first tick is the main home.
        $item['tags']  = array_values(array_intersect($valid, $picked));
        $item['other'] = !empty($_POST['other_on']) ? inu_cat_text('other', 60) : '';
        $raw_video     = isset($_POST['video']) ? trim(wp_unslash($_POST['video'])) : '';
        $item['video'] = inu_cat_youtube_id($raw_video);
        $back = $at >= 0 ? array('edit' => $id) : array('new' => 1);
        if ('' !== $raw_video && '' === $item['video']) {
            inu_cat_back($which, $back + array('inu_msg' => 'badvideo'));
        }
        if (!$item['tags'] && '' === $item['other']) {
            inu_cat_back($which, $back + array('inu_msg' => 'nochapter'));
        }
    }

    if ($at >= 0) {
        $items[$at] = $item;
    } else {
        $items[] = $item;
    }
    inu_cat_save($which, $items);
    inu_cat_back($which, array('edit' => $item['id'], 'inu_msg' => 'saved'));
});

add_action('admin_post_inu_cat_save_list', function () {
    $which = inu_cat_request_which();
    check_admin_referer('inu_cat_list_' . $which);
    $items = 'services' === $which ? inu_cat_services() : inu_cat_projects();
    $order = isset($_POST['order']) ? array_map('sanitize_title', (array) wp_unslash($_POST['order'])) : array();
    $home  = isset($_POST['home']) ? array_map('sanitize_title', (array) wp_unslash($_POST['home'])) : array();
    $sorted = array();
    foreach ($order as $id) {
        $at = inu_cat_find($items, $id);
        if ($at >= 0) {
            $sorted[] = $items[$at];
            unset($items[$at]);
        }
    }
    // Anything the form did not mention (added in another tab meanwhile) keeps its place at the end.
    $sorted = array_merge($sorted, array_values($items));
    foreach ($sorted as &$item) {
        $item['home'] = in_array($item['id'], $home, true);
    }
    unset($item);
    inu_cat_save($which, $sorted);
    inu_cat_back($which, array('inu_msg' => 'order'));
});

add_action('admin_post_inu_cat_delete', function () {
    $which = inu_cat_request_which();
    check_admin_referer('inu_cat_delete_' . $which);
    $items = 'services' === $which ? inu_cat_services() : inu_cat_projects();
    $at = inu_cat_find($items, isset($_POST['id']) ? sanitize_title(wp_unslash($_POST['id'])) : '');
    if ($at >= 0) {
        $gone = $items[$at];
        array_splice($items, $at, 1);
        if ('services' === $which) {
            // Its projects must not vanish from the Portfolio: any that lose their last service
            // stay filed under the removed service's name; other services stop pulling its work in.
            $projects = inu_cat_projects();
            foreach ($projects as &$p) {
                if (in_array($gone['id'], (array) $p['tags'], true)) {
                    $p['tags'] = array_values(array_diff((array) $p['tags'], array($gone['id'])));
                    if (!$p['tags'] && '' === trim((string) $p['other'])) {
                        $p['other'] = $gone['title'];
                    }
                }
            }
            unset($p);
            inu_cat_save('projects', $projects);
            foreach ($items as &$x) {
                $x['work'] = array_values(array_diff((array) ($x['work'] ?? array()), array($gone['id'])));
            }
            unset($x);
        }
        inu_cat_save($which, $items);
    }
    inu_cat_back($which, array('inu_msg' => 'deleted'));
});

add_action('admin_post_inu_cat_reset', function () {
    $which = inu_cat_request_which();
    check_admin_referer('inu_cat_reset_' . $which);
    delete_option('inu_catalog_' . $which);
    inu_cat_back($which, array('inu_msg' => 'reset'));
});
