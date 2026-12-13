<?php
/**
 * Dashboard > Instagram: connect once, then approve, correct or hide posts.
 * Administrators only: it holds the key to INU's Instagram.
 */

defined('ABSPATH') || exit;

const INU_IG_PAGE = 'inu-instagram';
const INU_IG_PER  = 24;

add_action('admin_menu', function () {
    $waiting = inu_ig_counts()['review'];
    add_menu_page('Instagram', 'Instagram' . ($waiting ? ' <span class="awaiting-mod">' . (int) $waiting . '</span>' : ''), 'manage_options', INU_IG_PAGE, 'inu_ig_screen', 'dashicons-instagram', 2.3);
}, 9);

/** The copy on the studio's PC has no visitors and no background jobs. */
function inu_ig_local() {
    return defined('DISABLE_WP_CRON') && DISABLE_WP_CRON && (bool) preg_match('/(\.local|^localhost|^127\.0\.0\.1)$/', (string) wp_parse_url(home_url(), PHP_URL_HOST));
}

function inu_ig_url(array $args = array()) {
    return add_query_arg($args, admin_url('admin.php?page=' . INU_IG_PAGE));
}

add_action('admin_enqueue_scripts', function () {
    if (INU_IG_PAGE !== (isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '')) {
        return;
    }
    // The same look as Services and Portfolio.
    if (defined('WW_WS_URL') && defined('WW_WS_DIR') && is_readable(WW_WS_DIR . 'assets/admin.css')) {
        wp_enqueue_style('ww-ws-admin', WW_WS_URL . 'assets/admin.css', array(), filemtime(WW_WS_DIR . 'assets/admin.css'));
        if (function_exists('ww_ws_site_font_faces')) {
            wp_add_inline_style('ww-ws-admin', ww_ws_site_font_faces());
        }
    }
    if (defined('INU_CAT_URL')) {
        wp_enqueue_style('inu-cat-admin', INU_CAT_URL . 'assets/admin.css', array(), filemtime(INU_CAT_DIR . 'assets/admin.css'));
    }
    wp_enqueue_style('inu-ig-admin', INU_IG_URL . 'assets/admin.css', array(), filemtime(INU_IG_DIR . 'assets/admin.css'));
});

/** WP-Cron needs visitors. While someone is in the dashboard, an overdue check runs from here too. */
add_action('admin_footer', function () {
    if (!current_user_can('manage_options') || '' === inu_ig_token()) {
        return;
    }
    $state = inu_ig_state();
    $here  = isset($_GET['page']) && INU_IG_PAGE === $_GET['page'];
    $due   = !$state['full'] || time() - $state['checked'] > INU_IG_EVERY;
    if (!$due && !$here) {
        return;
    }
    ?>
    <script>(() => {
        const box = document.querySelector('[data-ig-status]'), button = document.querySelector('[data-ig-check]');
        const step = async () => {
            if (button) button.disabled = true;
            if (box) box.textContent = 'Checking Instagram…';
            let added = 0;
            for (let n = 0; n < 200; n++) {
                let r;
                try {
                    r = await (await fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ action: 'inu_ig_step', _wpnonce: <?php echo wp_json_encode(wp_create_nonce('inu_ig_step')); ?> }) })).json();
                } catch (e) { if (box) box.textContent = 'The check stopped. Reload the page to carry on.'; break; }
                const d = r.data || {};
                added += d.added || 0;
                if (box && d.line) box.textContent = d.line;
                if (d.busy) { await new Promise(x => setTimeout(x, 4000)); continue; }
                if (!d.more || d.error) { if (box && added) location.reload(); break; }
            }
            if (button) button.disabled = false;
        };
        button?.addEventListener('click', step);
        <?php echo $due ? 'step();' : ''; ?>
    })()</script>
    <?php
});

add_action('wp_ajax_inu_ig_step', function () {
    check_ajax_referer('inu_ig_step');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(null, 403);
    }
    $before = array_sum(inu_ig_counts());
    $state  = inu_ig_step(12);
    $have   = array_sum(inu_ig_counts());
    $acct   = get_option('inu_ig_account');
    $total  = (int) ($acct['media_count'] ?? 0);
    wp_send_json_success(array(
        'added' => $have - $before, 'more' => !empty($state['more']), 'busy' => !empty($state['busy']), 'error' => $state['error'],
        'line'  => $state['error'] ?: (!empty($state['more']) || !empty($state['busy']) ? 'Bringing posts in: ' . $have . ($total ? ' of about ' . $total : '') . '. Keep this page open.' : 'Checked just now. Up to date.'),
    ));
});

/* ---- saving ---- */

function inu_ig_guard($nonce) {
    if (!current_user_can('manage_options')) {
        wp_die('You are not allowed to change this.');
    }
    check_admin_referer($nonce);
}

function inu_ig_back(array $args) {
    wp_safe_redirect(inu_ig_url($args));
    exit;
}

add_action('admin_post_inu_ig_connect', function () {
    inu_ig_guard('inu_ig_connect');
    $token = preg_replace('/\s+/', '', (string) wp_unslash($_POST['token'] ?? ''));
    $done  = '' === $token ? new WP_Error('x', 'Paste the token first.') : inu_ig_connect($token);
    if (is_wp_error($done)) {
        set_transient('inu_ig_said_' . get_current_user_id(), $done->get_error_message(), 60);
        inu_ig_back(array('msg' => 'bad'));
    }
    inu_ig_back(array('msg' => 'connected'));
});

add_action('admin_post_inu_ig_disconnect', function () {
    inu_ig_guard('inu_ig_disconnect');
    delete_option('inu_ig_token');
    wp_clear_scheduled_hook('inu_ig_sync');
    wp_clear_scheduled_hook('inu_ig_sync', array('again'));
    inu_ig_back(array('msg' => 'disconnected'));
});

add_action('admin_post_inu_ig_save', function () {
    $id = absint($_POST['id'] ?? 0);
    inu_ig_guard('inu_ig_save_' . $id);
    $tab  = in_array($_POST['tab'] ?? '', array('review', 'live', 'hidden'), true) ? $_POST['tab'] : 'live';
    $item = inu_ig_get($id);
    $to   = in_array($_POST['to'] ?? '', array('live', 'hidden'), true) ? $_POST['to'] : '';
    if (!$item || '' === $to) {
        inu_ig_back(array('tab' => $tab));
    }
    $services = array_values(array_intersect(array_keys(inu_ig_services()), array_map('sanitize_title', (array) wp_unslash($_POST['services'] ?? array()))));
    if ('live' === $to && !$services) {
        inu_ig_back(array('tab' => $tab, 'msg' => 'noservice'));
    }
    $client = mb_substr(sanitize_text_field(wp_unslash($_POST['client'] ?? '')), 0, 60);
    // Keep the order the rules gave; new ticks follow.
    $services = array_merge(array_values(array_intersect($item['services'], $services)), array_values(array_diff($services, $item['services'])));
    inu_ig_put(array_merge($item, array('client' => $client, 'services' => $services, 'status' => $to, 'locked' => true, 'reason' => 'Set by hand.')));
    $moved = 'live' === $to && inu_ig_learn_client($client) ? inu_ig_refile_waiting() : 0;
    inu_ig_back(array('tab' => $tab, 'paged' => max(1, absint($_POST['paged'] ?? 1)), 'msg' => $to) + ($moved ? array('also' => $moved) : array()));
});

/* ---- the screen ---- */

function inu_ig_screen() {
    $on     = '' !== inu_ig_token();
    $acct   = (array) get_option('inu_ig_account', array());
    $state  = inu_ig_state();
    $counts = inu_ig_counts();
    $total  = array_sum($counts);
    $tab    = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
    $tab    = in_array($tab, array('review', 'live', 'hidden'), true) ? $tab : ($counts['review'] ? 'review' : 'live');
    $msg    = isset($_GET['msg']) ? sanitize_key(wp_unslash($_GET['msg'])) : '';
    $also   = absint($_GET['also'] ?? 0);
    $said   = array(
        'connected' => 'Connected. The posts are coming in now.', 'disconnected' => 'Disconnected. Posts already on the website stay there.',
        'live' => 'On the website now.' . ($also ? ' ' . $also . ' more waiting ' . (1 === $also ? 'post names' : 'posts name') . ' the same client, so ' . (1 === $also ? 'it is' : 'they are') . ' on too.' : ''),
        'hidden' => 'Left out of the website.', 'noservice' => 'Tick at least one service, so the post has a place on the Portfolio page.',
        'bad' => (string) get_transient('inu_ig_said_' . get_current_user_id()),
    );
    ?>
    <div class="wrap ww inu-cat inu-ig">
        <hr class="wp-header-end"><?php // WordPress puts its notices here, not inside the heading ?>
        <header class="inu-cat-head">
            <div>
                <h1 class="ww-title">Instagram</h1>
                <p class="ww-lede">Client work posted on Instagram goes onto the Portfolio page by itself, under the right service. Greetings, jokes and hiring posts are left out. Anything unclear waits here for you.</p>
            </div>
            <div class="inu-cat-head-actions"><a class="inu-cat-link" href="<?php echo esc_url(home_url('/portfolio#from-instagram')); ?>" target="_blank" rel="noopener">View on the website ↗</a></div>
        </header>
        <?php if (!empty($said[$msg])) : ?><div class="inu-cat-notice<?php echo in_array($msg, array('bad', 'noservice'), true) ? ' is-bad' : ''; ?>" role="status"><?php echo esc_html($said[$msg]); ?></div><?php endif; ?>

        <?php if ($on) : ?>
        <section class="inu-ig-bar<?php echo $state['error'] ? ' is-bad' : ''; ?>">
            <p><strong>@<?php echo esc_html($acct['username'] ?? ''); ?></strong> <span data-ig-status><?php echo esc_html($state['error'] ?: ($state['checked'] ? 'Checked ' . human_time_diff($state['checked']) . ' ago. ' . (inu_ig_local() ? 'On this PC, new posts are picked up while this dashboard is open.' : 'New posts are picked up every 30 minutes.') : 'Connected.')); ?></span></p>
            <div>
                <button type="button" class="inu-cat-btn" data-ig-check>Check now</button>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Disconnect Instagram? New posts will stop coming in.')">
                    <input type="hidden" name="action" value="inu_ig_disconnect"><?php wp_nonce_field('inu_ig_disconnect'); ?>
                    <button type="submit" class="inu-cat-link is-quiet">Disconnect</button>
                </form>
            </div>
        </section>
        <?php endif; ?>
        <?php if (!$on || false !== strpos($state['error'], 'token')) { inu_ig_connect_box($on); } ?>

        <?php if ($total) :
            $list = inu_ig_query($tab, INU_IG_PER, max(1, absint($_GET['paged'] ?? 1))); ?>
        <nav class="inu-ig-tabs" aria-label="Posts">
            <?php foreach (array('review' => 'Waiting for you', 'live' => 'On the website', 'hidden' => 'Left out') as $id => $label) : ?>
            <a href="<?php echo esc_url(inu_ig_url(array('tab' => $id))); ?>"<?php echo $id === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html($label); ?> <i><?php echo (int) $counts[$id]; ?></i></a>
            <?php endforeach; ?>
        </nav>
            <?php if (!$list['items']) : ?>
        <p class="inu-ig-none"><?php echo esc_html(array('review' => 'Nothing is waiting.', 'live' => 'No posts on the website yet.', 'hidden' => 'Nothing has been left out.')[$tab]); ?></p>
            <?php endif; ?>
        <div class="inu-ig-posts"><?php foreach ($list['items'] as $item) { inu_ig_row($item, $tab); } ?></div>
            <?php if ($list['pages'] > 1) : ?>
        <p class="inu-ig-pages"><?php echo wp_kses_post(paginate_links(array('base' => add_query_arg('paged', '%#%', inu_ig_url(array('tab' => $tab))), 'format' => '', 'current' => max(1, absint($_GET['paged'] ?? 1)), 'total' => $list['pages']))); ?></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
}

function inu_ig_connect_box($again) {
    ?>
    <section class="inu-ig-connect">
        <h2><?php echo $again ? 'Connect again' : 'Connect INU’s Instagram'; ?></h2>
        <p>Done once, by whoever can log in to INU’s Instagram. It only lets this website read INU’s posts.</p>
        <ol>
            <li>Open <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">Meta for Developers ↗</a>, log in and create an app of the type <strong>Business</strong>.</li>
            <li>In the app, open <strong>Instagram</strong>, then <strong>API setup with Instagram business login</strong>.</li>
            <li>Add INU’s account, press <strong>Generate token</strong> and log in to Instagram when it asks.</li>
            <li>Copy the token and paste it here.</li>
        </ol>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="inu_ig_connect"><?php wp_nonce_field('inu_ig_connect'); ?>
            <label class="inu-cat-field"><span>Access token</span><input type="password" name="token" required autocomplete="off" spellcheck="false"></label>
            <button type="submit" class="inu-cat-btn is-primary">Connect</button>
        </form>
        <p class="inu-cat-help">The token is like a password: paste it only here. It is stored encrypted and renews itself.</p>
    </section>
    <?php
}

function inu_ig_row(array $item, $tab) {
    $first  = $item['media'][0]['image'] ?? 0;
    $img    = $first ? wp_get_attachment_image_url($first, 'medium') : '';
    $titles = inu_ig_service_titles();
    $f      = 'inu-ig-' . $item['id'];
    ?>
    <form class="inu-ig-post" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" aria-label="<?php echo esc_attr(inu_ig_card_title($item)); ?>">
        <input type="hidden" name="action" value="inu_ig_save"><input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>">
        <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>"><input type="hidden" name="paged" value="<?php echo max(1, absint($_GET['paged'] ?? 1)); ?>">
        <?php wp_nonce_field('inu_ig_save_' . $item['id'], '_wpnonce', false); ?>
        <a class="inu-ig-pic" href="<?php echo esc_url($item['permalink']); ?>" target="_blank" rel="noopener" aria-label="Open on Instagram"><img src="<?php echo esc_url($img); ?>" alt="" loading="lazy"></a>
        <div class="inu-ig-body">
            <p class="inu-ig-why"><?php echo esc_html($item['reason']); ?> <span><?php echo esc_html(wp_date('j M Y', $item['time'])); ?></span></p>
            <p class="inu-ig-caption"><?php echo esc_html($item['caption'] ?: 'No caption'); ?></p>
            <label class="inu-cat-field" for="<?php echo esc_attr($f); ?>"><span>Client</span><input type="text" id="<?php echo esc_attr($f); ?>" name="client" value="<?php echo esc_attr($item['client']); ?>" maxlength="60" list="inu-ig-clients" placeholder="Whose work is it?"></label>
            <fieldset class="inu-ig-services"><legend>Services</legend>
                <?php foreach ($titles as $id => $title) : ?>
                <label><input type="checkbox" name="services[]" value="<?php echo esc_attr($id); ?>" <?php checked(in_array($id, $item['services'], true)); ?>><span><?php echo esc_html($title); ?></span></label>
                <?php endforeach; ?>
            </fieldset>
            <div class="inu-ig-do">
                <button class="inu-cat-btn<?php echo 'live' === $item['status'] ? '' : ' is-primary'; ?>" name="to" value="live"><?php echo 'live' === $item['status'] ? 'Save changes' : 'Put on the website'; ?></button>
                <?php if ('hidden' !== $item['status']) : ?><button class="inu-cat-link is-quiet" name="to" value="hidden"><?php echo 'live' === $item['status'] ? 'Take off the website' : 'Leave out'; ?></button><?php endif; ?>
            </div>
        </div>
    </form>
    <?php
    static $once = false;
    if (!$once) {
        $once = true;
        echo '<datalist id="inu-ig-clients">';
        foreach (array_keys(inu_ig_clients()) as $c) {
            echo '<option value="' . esc_attr($c) . '"></option>';
        }
        echo '</datalist>';
    }
}

/** Seen from anywhere in the dashboard, because a lost connection stops the updates quietly. */
add_action('admin_notices', function () {
    if (!current_user_can('manage_options') || (isset($_GET['page']) && INU_IG_PAGE === $_GET['page'])) {
        return;
    }
    if (false !== strpos(inu_ig_state()['error'], 'token') && get_option('inu_ig_token')) {
        echo '<div class="notice notice-error"><p>Instagram is disconnected, so new posts are not reaching the Portfolio. <a href="' . esc_url(inu_ig_url()) . '">Connect again</a></p></div>';
    }
});
