<?php
/**
 * The "From Instagram" part of the Portfolio page.
 *
 * Goes in as the last child of the existing projects section, after the
 * service rows, so the Site Editor's saved positions for that page still match.
 * Nothing is loaded from Instagram until a visitor opens a post that needs it.
 */

defined('ABSPATH') || exit;

const INU_IG_FIRST = 12; // cards before "Show more"

/** First sentence of a caption, for a card that has no client name. */
function inu_ig_headline($caption) {
    $t = trim(preg_replace('/\s+/u', ' ', preg_replace('/[#@][\p{L}\p{N}_.]+|[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', (string) $caption)));
    $t = trim(preg_split('/(?<=[.!?])\s/u', $t)[0] ?? '', " .!-–—");
    if (mb_strlen($t) > 46) {
        $t = preg_replace('/\s+\S*$/u', '', mb_substr($t, 0, 46)) . '…';
    }
    return '' === $t ? 'INU Media' : $t;
}

function inu_ig_card_title(array $item) {
    return '' !== $item['client'] ? $item['client'] : inu_ig_headline($item['caption']);
}

/** What the player needs: every picture or video of the post, in order. */
function inu_ig_slides(array $item) {
    $out = array();
    foreach ($item['media'] as $m) {
        $video = $m['video'] ? wp_get_attachment_url($m['video']) : '';
        $full  = wp_get_attachment_image_src($m['image'], 'large');
        if ($video || $full) {
            $out[] = array_filter(array('x' => empty($m['out']) ? 0 : 1, 'v' => $video, 'i' => $full ? $full[0] : '', 'w' => $full ? (int) $full[1] : 0, 'h' => $full ? (int) $full[2] : 0));
        }
    }
    return $out;
}

function inu_ig_card(array $item, array $titles, $n) {
    $first = $item['media'][0]['image'] ?? 0;
    $img   = $first ? wp_get_attachment_image_src($first, 'medium_large') : false;
    if (!$img) {
        return '';
    }
    $names  = array_values(array_intersect_key(array_replace(array_flip($item['services']), $titles), array_flip($item['services'])));
    $count  = count($item['media']);
    $badge  = 'VIDEO' === $item['type'] ? '<svg viewBox="0 0 24 24" width="13" height="13"><path d="M8 5.5v13l11-6.5z" fill="currentColor"/></svg>Reel' : ($count > 1 ? $count . ' frames' : '');
    $title  = inu_ig_card_title($item);
    $data   = array('t' => $title, 's' => $names, 'c' => $item['caption'], 'u' => $item['permalink'], 'd' => wp_date('j M Y', $item['time']), 'm' => inu_ig_slides($item));
    $srcset = wp_get_attachment_image_srcset($first, 'medium_large');
    ob_start(); ?>
<li class="ig-card"<?php echo $n >= INU_IG_FIRST ? ' hidden' : ''; ?> data-services="<?php echo esc_attr(implode(' ', $item['services'])); ?>">
<a href="<?php echo esc_url($item['permalink']); ?>" target="_blank" rel="noopener" data-ig="<?php echo esc_attr(wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" aria-label="<?php echo esc_attr($title . ': ' . implode(', ', $names)); ?>">
<span class="ig-card__art"><img src="<?php echo esc_url($img[0]); ?>"<?php echo $srcset ? ' srcset="' . esc_attr($srcset) . '" sizes="(max-width:700px) 46vw, (max-width:1100px) 31vw, 23vw"' : ''; ?> width="<?php echo (int) $img[1]; ?>" height="<?php echo (int) $img[2]; ?>" alt="" loading="lazy" decoding="async"><?php if ($badge) : ?><span class="ig-card__badge" aria-hidden="true"><?php echo $badge; // fixed markup above ?></span><?php endif; ?></span>
<strong><?php echo esc_html($title); ?></strong><span class="ig-card__line"><?php echo esc_html(implode(' · ', array_slice($names, 0, 2))); ?></span></a></li>
    <?php
    return trim(ob_get_clean());
}

function inu_ig_section() {
    $titles = inu_ig_service_titles();
    $cards  = '';
    $n      = 0;
    $per    = array_fill_keys(array_keys($titles), 0);
    foreach (inu_ig_live() as $item) {
        $card = inu_ig_card($item, $titles, $n);
        if ('' === $card) {
            continue;
        }
        $cards .= $card;
        $n++;
        foreach ($item['services'] as $s) {
            if (isset($per[$s])) {
                $per[$s]++;
            }
        }
    }
    if (!$n) {
        return '';
    }
    $account = get_option('inu_ig_account');
    $user    = preg_replace('/[^A-Za-z0-9._]/', '', is_array($account) && !empty($account['username']) ? $account['username'] : 'inumedia.agency');
    ob_start(); ?>
<div class="ig-work" id="from-instagram">
<header class="ig-work__head reveal"><div><span class="ig-work__eyebrow">From Instagram</span><h3>Fresh off <em>the feed</em></h3></div>
<p>Client work as it goes out, filed by service. <a href="https://www.instagram.com/<?php echo esc_attr($user); ?>/" target="_blank" rel="noopener">@<?php echo esc_html($user); ?> <span aria-hidden="true">↗</span></a></p></header>
    <?php if (count(array_filter($per)) > 1) : ?>
<div class="ig-work__filters" role="group" aria-label="Filter by service"><button type="button" aria-pressed="true" data-ig-filter="">All <i><?php echo (int) $n; ?></i></button><?php
    foreach (array_filter($per) as $id => $count) {
        echo '<button type="button" aria-pressed="false" data-ig-filter="' . esc_attr($id) . '">' . esc_html($titles[$id]) . ' <i>' . (int) $count . '</i></button>';
    } ?></div>
    <?php endif; ?>
<ul class="ig-work__grid" data-ig-first="<?php echo (int) INU_IG_FIRST; ?>"><?php echo $cards; // escaped in inu_ig_card() ?></ul>
<p class="ig-work__more"<?php echo $n > INU_IG_FIRST ? '' : ' hidden'; ?>><button type="button" data-ig-more>Show more work</button></p>
<p class="ig-work__said" role="status" aria-live="polite"></p>
</div>
    <?php
    return trim(ob_get_clean());
}

add_filter('ww_shell_app_html', function ($html) {
    $mark = '<!--/catalog:folio-chapters-->';
    if (false === strpos($html, $mark)) {
        return $html;
    }
    $section = inu_ig_section();
    if ('' === $section) {
        return $html;
    }
    $v    = function ($f) { return esc_url(INU_IG_URL . 'assets/' . $f . '?v=' . filemtime(INU_IG_DIR . 'assets/' . $f)); };
    $head = '<link rel="stylesheet" href="' . $v('front.css') . '"><script src="' . $v('front.js') . '" defer></script></head>';
    $html = preg_replace_callback('#</head>#', function () use ($head) { return $head; }, $html, 1);
    return str_replace($mark, $mark . $section, $html);
}, 30);
