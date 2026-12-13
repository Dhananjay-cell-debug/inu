<?php
/**
 * Drawing the lists into the served pages.
 *
 * Each function here mirrors one in inu-cinematic/build/catalog.js and fills
 * the same template from catalog.json. The build marks every list with
 * <!--catalog:name--> ... <!--/catalog:name-->; the served page gets the
 * client's list between those markers.
 */

defined('ABSPATH') || exit;

function inu_cat_esc($v) {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function inu_cat_pad($n) {
    return str_pad((string) $n, 2, '0', STR_PAD_LEFT);
}

function inu_cat_fill($name, array $vars) {
    $b   = inu_cat_build();
    $tpl = (string) ($b['templates'][$name] ?? '');
    return preg_replace_callback('/\{\{(\w+)\}\}/', function ($m) use ($vars) {
        return array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : '';
    }, $tpl);
}

/** src / srcset / width / height / alt for a template, already escaped. */
function inu_cat_img_vars(array $pic, $alt = '') {
    return array(
        'src'    => inu_cat_esc($pic['src']),
        'srcset' => inu_cat_esc($pic['srcset']),
        'width'  => (string) (int) $pic['width'],
        'height' => (string) (int) $pic['height'],
        'alt'    => inu_cat_esc($alt),
    );
}

// "Web & tech solutions" -> "Web<br>&amp; tech solutions"
function inu_cat_title_lines($t) {
    $e = inu_cat_esc($t);
    $at = strpos($e, ' &amp; ');
    return false === $at ? $e : substr($e, 0, $at) . '<br>&amp; ' . substr($e, $at + 7);
}

// Last word in the brush: "Web &amp; tech <em>solutions</em>"
function inu_cat_title_accent($t) {
    $w = preg_split('/\s+/', trim((string) $t));
    if (count($w) < 2) {
        return inu_cat_esc($t);
    }
    $last = array_pop($w);
    return inu_cat_esc(implode(' ', $w)) . ' <em>' . inu_cat_esc($last) . '</em>';
}

function inu_cat_first_part($c) {
    return explode(' · ', (string) $c)[0];
}

function inu_cat_count_word($n) {
    $w = array('Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve');
    return $w[$n] ?? (string) $n;
}

function inu_cat_in_chapter(array $p, array $c) {
    return (bool) array_intersect(inu_cat_project_tags($p), (array) $c['tags']);
}

/**
 * What a card needs to play its video: attributes, the small "Watch" mark and
 * the thumbnail hook. All empty when the project has no video.
 * Mirrors videoVars() in build/catalog.js.
 */
function inu_cat_video_vars(array $p, $link = false) {
    $id = inu_cat_youtube_id($p['video'] ?? '');
    if ('' === $id) {
        return array('videoAttrs' => '', 'videoBadge' => '', 'thumbAttr' => '', 'viewLabel' => 'View project ↗');
    }
    $e = inu_cat_esc($id);
    return array(
        'videoAttrs' => ' data-video="' . $e . '" data-video-title="' . inu_cat_esc($p['title']) . '"' . ($link ? ' target="_blank" rel="noopener"' : ''),
        'videoBadge' => inu_cat_fill('videoBadge', array()),
        'thumbAttr'  => ' data-yt="' . $e . '"',
        'viewLabel'  => 'Watch film ↗',
    );
}

/* ---- the lists ---- */

function inu_cat_home_services(array $services) {
    $html = '';
    $i = 0;
    foreach ($services as $s) {
        if (empty($s['home'])) {
            continue;
        }
        $html .= inu_cat_fill('homeService', inu_cat_img_vars(inu_cat_picture($s, 'home_image')) + array(
            'href'    => '/services/' . inu_cat_esc($s['id']),
            'stagger' => (string) ($i % 3),
            'number'  => inu_cat_pad($i + 1),
            'title'   => inu_cat_title_lines($s['title']),
            'tagline' => inu_cat_esc($s['tagline']),
        ));
        $i++;
    }
    return $html;
}

function inu_cat_home_work_items(array $projects) {
    return array_values(array_filter($projects, function ($p) { return !empty($p['home']); }));
}

function inu_cat_home_work(array $projects) {
    $html = '';
    foreach (inu_cat_home_work_items($projects) as $i => $p) {
        $html .= inu_cat_fill('homeWork', inu_cat_img_vars(inu_cat_picture($p, 'home_image'), $p['title']) + inu_cat_video_vars($p) + array(
            'index'    => (string) $i,
            'title'    => inu_cat_esc($p['title']),
            'category' => inu_cat_esc(inu_cat_first_part($p['category'])),
        ));
    }
    return $html;
}

function inu_cat_services_cards(array $services) {
    $html = '';
    foreach (array_values($services) as $i => $s) {
        $offerings = '';
        foreach ((array) $s['offerings'] as $o) {
            $offerings .= inu_cat_fill('servicesOffering', array('name' => inu_cat_esc($o['name'])));
        }
        $html .= inu_cat_fill('servicesCard', inu_cat_img_vars(inu_cat_picture($s)) + array(
            'id'        => inu_cat_esc($s['id']),
            'stagger'   => (string) ($i % 4),
            'index'     => (string) $i,
            'number'    => inu_cat_pad($i + 1),
            'title'     => inu_cat_esc($s['title']),
            'tagline'   => inu_cat_esc($s['tagline']),
            'href'      => '/services/' . inu_cat_esc($s['id']),
            'offerings' => $offerings,
        ));
    }
    return $html;
}

/** Portfolio: chapters with their rails, the ledger, the three figures. */
function inu_cat_folio(array $projects, $talk_href = '/lets-talk') {
    $projects = array_values($projects);
    $chapters = inu_cat_chapters(inu_cat_services(), $projects);
    $chapter_html = '';
    $ledger = '';
    foreach ($chapters as $i => $c) {
        $members = array_values(array_filter($projects, function ($p) use ($c) { return inu_cat_in_chapter($p, $c); }));
        $cards = '';
        foreach ($members as $n => $p) {
            $yt = inu_cat_youtube_id($p['video'] ?? '');
            $cards .= inu_cat_fill('folioCard', inu_cat_img_vars(inu_cat_picture($p)) + inu_cat_video_vars($p, true) + array(
                'href'     => '' !== $yt ? inu_cat_esc('https://www.youtube.com/watch?v=' . $yt) : inu_cat_esc($talk_href),
                'index'    => (string) array_search($p, $projects, true),
                'tags'     => inu_cat_esc(implode(' ', inu_cat_project_tags($p))),
                'stagger'  => (string) ($n % 3),
                'position' => inu_cat_esc($p['position'] ?: '50% 50%'),
                'title'    => inu_cat_esc($p['title']),
                'subtitle' => '' !== (string) $p['subtitle'] ? inu_cat_fill('folioSubtitle', array('subtitle' => inu_cat_esc($p['subtitle']))) : '',
                'category' => inu_cat_esc($p['category']),
            ));
        }
        $count = count($members);
        $chapter_html .= inu_cat_fill('folioChapter', array(
            'id'          => inu_cat_esc($c['id']),
            'number'      => inu_cat_pad($i + 1),
            'title'       => implode('<br>', array_map('inu_cat_esc', (array) $c['title'])),
            'description' => inu_cat_esc($c['description']),
            'meta'        => inu_cat_esc($c['meta']),
            'count'       => $count . ' ' . (1 === $count ? 'project' : 'projects'),
            'speed'       => (string) (44 + $i * 4),
            'label'       => inu_cat_esc($c['label']),
            'cards'       => $cards,
        ));
        $ledger .= inu_cat_fill('folioLedgerItem', array(
            'id'     => inu_cat_esc($c['id']),
            'number' => inu_cat_pad($i + 1),
            'label'  => inu_cat_esc($c['short'] ?: $c['label']),
            'count'  => (string) $count,
        ));
    }
    $b = inu_cat_build();
    $figures = '';
    foreach (array(array((string) count($projects), 'projects'), array((string) count($chapters), 'disciplines'), array((string) ($b['brands'] ?? ''), 'brands')) as $f) {
        $figures .= inu_cat_fill('folioFigure', array('value' => inu_cat_esc($f[0]), 'label' => inu_cat_esc($f[1])));
    }
    return array('chapters' => $chapter_html, 'ledger' => $ledger, 'figures' => $figures);
}

function inu_cat_work_for(array $s, array $projects) {
    return array_values(array_filter($projects, function ($p) use ($s) {
        $tags = inu_cat_project_tags($p);
        return in_array($s['id'], $tags, true) || (bool) array_intersect($tags, (array) ($s['work'] ?? array()));
    }));
}

/** The whole <main> of /services/<slug>. */
/**
 * A service page's search content (src/services/guide.json, shipped in
 * catalog.json as `guides`): the keyword line in the H1, the lede, how the
 * work runs, who it is for, the questions clients ask and related services.
 * Mirrors detailGuide() in build/catalog.js. A service the client added
 * without a guide simply has none.
 */
function inu_cat_guide_vars(array $s, array $list) {
    $b = inu_cat_build();
    $g = $b['guides'][$s['id']] ?? null;
    if (!is_array($g)) {
        return array('kicker' => '', 'lede' => '', 'guide' => '');
    }
    $by = array();
    foreach ($list as $x) {
        $by[$x['id']] = $x;
    }
    $steps = '';
    foreach (array_values((array) ($g['steps'] ?? array())) as $n => $st) {
        $steps .= inu_cat_fill('detailStep', array('number' => inu_cat_pad($n + 1), 'name' => inu_cat_esc($st[0]), 'line' => inu_cat_esc($st[1])));
    }
    $for = '';
    foreach ((array) ($g['for'] ?? array()) as $t) {
        $for .= inu_cat_fill('detailFor', array('text' => inu_cat_esc($t)));
    }
    $faqs = '';
    foreach ((array) ($g['faqs'] ?? array()) as $q) {
        $faqs .= inu_cat_fill('detailFaq', array('question' => inu_cat_esc($q[0]), 'answer' => inu_cat_esc($q[1])));
    }
    $links = '';
    foreach ((array) ($g['related'] ?? array()) as $id) {
        if (isset($by[$id]) && $id !== $s['id']) {
            $links .= inu_cat_fill('detailRelatedLink', array('href' => '/services/' . inu_cat_esc($id), 'title' => inu_cat_esc($by[$id]['title'])));
        }
    }
    return array(
        'kicker' => empty($g['kicker']) ? '' : inu_cat_fill('detailKicker', array('kicker' => inu_cat_esc($g['kicker']))),
        'lede'   => empty($g['lede']) ? '' : inu_cat_fill('detailLede', array('lede' => inu_cat_esc($g['lede']))),
        'guide'  => inu_cat_fill('detailGuide', array(
            'titleA' => inu_cat_esc($g['title'][0] ?? ''), 'titleB' => inu_cat_esc($g['title'][1] ?? ''),
            'steps' => $steps, 'audience' => $for, 'faqs' => $faqs,
            'related' => $links ? inu_cat_fill('detailRelated', array('links' => $links)) : '',
        )),
    );
}

function inu_cat_detail_main(array $s, array $list) {
    $list = array_values($list);
    $i    = inu_cat_find($list, $s['id']);
    $next = $list[($i + 1) % count($list)];
    $projects_all = inu_cat_projects();
    $work    = inu_cat_work_for($s, $projects_all);
    $chapter = null;
    $chapters = inu_cat_chapters($list, $projects_all);
    foreach ($chapters as $c) {
        if (in_array($s['id'], (array) $c['tags'], true)) {
            $chapter = $c;
            break;
        }
    }
    if (!$chapter) {
        foreach ($chapters as $c) {
            foreach ($work as $p) {
                if (inu_cat_in_chapter($p, $c)) {
                    $chapter = $c;
                    break 2;
                }
            }
        }
    }
    $work_href = $chapter ? '/portfolio#chapter-' . inu_cat_esc($chapter['id']) : '/portfolio';
    $work_html = '';
    if ($work) {
        $cards = '';
        foreach (array_slice($work, 0, 4) as $n => $p) {
            $cards .= inu_cat_fill('detailWorkCard', inu_cat_img_vars(inu_cat_picture($p)) + array(
                'thumbAttr' => inu_cat_video_vars($p)['thumbAttr'],
                'href'     => $work_href,
                'stagger'  => (string) $n,
                'title'    => inu_cat_esc($p['title']),
                'category' => inu_cat_esc($p['category']),
            ));
        }
        $work_html = inu_cat_fill('detailWork', array('href' => $work_href, 'cards' => $cards));
    }
    $offerings = '';
    foreach (array_values((array) $s['offerings']) as $n => $o) {
        $offerings .= inu_cat_fill('detailOffering', array(
            'stagger' => (string) $n,
            'number'  => inu_cat_pad($n + 1),
            'name'    => inu_cat_esc($o['name']),
            'line'    => inu_cat_esc($o['line'] ?? ''),
        ));
    }
    $all = '';
    foreach ($list as $x) {
        $all .= inu_cat_fill('detailAllLink', array(
            'href'    => '/services/' . inu_cat_esc($x['id']),
            'current' => $x['id'] === $s['id'] ? ' aria-current="page"' : '',
            'title'   => inu_cat_esc($x['title']),
        ));
    }
    $nx = inu_cat_img_vars(inu_cat_picture($next));
    $b  = inu_cat_build();
    return inu_cat_fill('detailMain', inu_cat_img_vars(inu_cat_picture($s)) + inu_cat_guide_vars($s, $list) + array(
        'number'        => inu_cat_pad($i + 1),
        'total'         => inu_cat_pad(count($list)),
        'titleAccent'   => inu_cat_title_accent($s['title']),
        'tagline'       => inu_cat_esc($s['tagline']),
        'summary'       => inu_cat_esc($s['summary']),
        'offeringCount' => inu_cat_pad(count((array) $s['offerings'])),
        'workCount'     => inu_cat_pad(count($work)),
        'offeringWord'  => inu_cat_count_word(count((array) $s['offerings'])),
        'offerings'     => $offerings,
        'work'          => $work_html,
        'nextHref'      => '/services/' . inu_cat_esc($next['id']),
        'nextNumber'    => inu_cat_pad(($i + 1) % count($list) + 1),
        'nextTitle'     => inu_cat_esc($next['title']),
        'nextSrc'       => $nx['src'],
        'nextSrcset'    => $nx['srcset'],
        'nextWidth'     => $nx['width'],
        'nextHeight'    => $nx['height'],
        'allServices'   => $all,
        'closing'       => (string) ($b['closing'] ?? ''),
    ));
}

/* ---- putting it into the pages ---- */

function inu_cat_region($html, $name, $inner) {
    return preg_replace_callback('#<!--catalog:' . preg_quote($name, '#') . '-->.*?<!--/catalog:' . preg_quote($name, '#') . '-->#s', function () use ($name, $inner) {
        return '<!--catalog:' . $name . '-->' . $inner . '<!--/catalog:' . $name . '-->';
    }, $html, 1);
}

/** Rewrite the page's own JSON (#site-content) - its scripts read the lists from it. */
function inu_cat_site_content($html, callable $change) {
    return preg_replace_callback('#(<script type="application/json" id="site-content">)(.*?)(</script>)#s', function ($m) use ($change) {
        $data = json_decode($m[2], true);
        if (!is_array($data)) {
            return $m[0];
        }
        $data = $change($data);
        $json = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $m[1] . str_replace('<', '<', $json) . $m[3];
    }, $html, 1);
}

function inu_cat_services_json(array $services) {
    return array_values(array_map(function ($s) {
        return array(
            'id'        => $s['id'],
            'title'     => $s['title'],
            'tagline'   => $s['tagline'],
            'offerings' => array_map(function ($o) { return $o['name']; }, (array) $s['offerings']),
            'href'      => '/services/' . $s['id'],
        );
    }, $services));
}

/**
 * Every served page passes through here (the theme's ww_shell_app_html). Only
 * pages that carry catalog markers change; the others come back untouched.
 */
function inu_cat_apply($html) {
    if (false === strpos($html, '<!--catalog:') || !inu_cat_build()) {
        return $html;
    }
    $services = inu_cat_services();
    $projects = inu_cat_projects();

    if (false !== strpos($html, '<!--catalog:home-services-->')) {
        $html = inu_cat_region($html, 'home-services', inu_cat_home_services($services));
        $html = inu_cat_region($html, 'home-work', inu_cat_home_work($projects));
        $html = inu_cat_site_content($html, function ($data) use ($services, $projects) {
            $data['services']['items'] = inu_cat_services_json(array_filter($services, function ($s) { return !empty($s['home']); }));
            $data['portfolio']['items'] = array_map(function ($p) {
                return array('title' => $p['title'], 'category' => inu_cat_first_part($p['category']), 'art' => inu_cat_picture($p, 'home_image')['full']);
            }, inu_cat_home_work_items($projects));
            return $data;
        });
    }
    if (false !== strpos($html, '<!--catalog:services-cards-->')) {
        $html = inu_cat_region($html, 'services-cards', inu_cat_services_cards($services));
        $html = inu_cat_site_content($html, function ($data) use ($services) {
            $data['services']['items'] = inu_cat_services_json($services);
            return $data;
        });
    }
    if (false !== strpos($html, '<!--catalog:folio-chapters-->')) {
        $folio = inu_cat_folio($projects);
        $html = inu_cat_region($html, 'folio-chapters', $folio['chapters']);
        $html = inu_cat_region($html, 'folio-ledger', $folio['ledger']);
        $html = inu_cat_region($html, 'folio-figures', $folio['figures']);
        $html = inu_cat_site_content($html, function ($data) use ($projects) {
            $data['portfolio']['items'] = array_values(array_map(function ($p) {
                return array(
                    'id' => $p['id'], 'title' => $p['title'], 'subtitle' => $p['subtitle'], 'category' => $p['category'],
                    'tags' => inu_cat_project_tags($p), 'position' => $p['position'], 'art' => inu_cat_picture($p)['full'],
                );
            }, $projects));
            return $data;
        });
    }
    return $html;
}

add_filter('ww_shell_app_html', 'inu_cat_apply', 20);

/**
 * /services/<slug>: the theme asks (ww_shell_route_html) before it treats an
 * address as unknown. Answer with the page, or null to let it 404.
 */
add_filter('ww_shell_route_html', function ($html, $path) {
    if (null !== $html || !preg_match('#^/services/([a-z0-9-]+)$#', (string) $path, $m)) {
        return $html;
    }
    $b = inu_cat_build();
    if (empty($b['detailShell'])) {
        return null;
    }
    $services = inu_cat_services();
    $i = inu_cat_find($services, $m[1]);
    if ($i < 0) {
        return null;
    }
    $s = $services[$i];
    $vars = array(
        'main'            => inu_cat_detail_main($s, $services),
        'pageTitle'       => inu_cat_esc($s['title'] . ' — Services | INU Media'),
        'pageDescription' => inu_cat_esc($s['summary']),
    );
    $page = preg_replace_callback('/\{\{(\w+)\}\}/', function ($mm) use ($vars) {
        return array_key_exists($mm[1], $vars) ? $vars[$mm[1]] : $mm[0];
    }, $b['detailShell']);
    return inu_cat_site_content($page, function ($data) use ($services) {
        $data['services']['items'] = inu_cat_services_json($services);
        return $data;
    });
}, 10, 2);
