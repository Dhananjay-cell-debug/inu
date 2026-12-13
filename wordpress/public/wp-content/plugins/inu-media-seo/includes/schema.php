<?php
/**
 * Structured data - one JSON-LD graph per page.
 *
 * Search engines and AI assistants read this to know, without guessing, that
 * INU Media is a business at 311 Kuber Complex, who founded it, what it
 * offers, which page is which, and how the pages sit under one another. Every
 * node is built from what the site already says (the page itself, the
 * services list, the portfolio list, the Business tab), so the markup can
 * never claim something the page does not show - the rule Google enforces.
 *
 * Nodes reference each other by @id instead of repeating themselves, the way
 * Google's own documentation and the large SEO plugins publish a graph.
 */

defined('ABSPATH') || exit;

function inu_seo_id($frag) {
    return inu_seo_base() . '/#' . $frag;
}

/** The logo search engines show: chosen in the Business tab, or the INU mark shipped with the plugin. */
function inu_seo_logo() {
    $b = inu_seo_business();
    if ($b['logo_id'] && ($src = wp_get_attachment_image_src((int) $b['logo_id'], 'full'))) {
        return array('url' => $src[0], 'width' => (int) $src[1], 'height' => (int) $src[2]);
    }
    return array('url' => INU_SEO_URL . 'assets/brand/logo-square.png', 'width' => 600, 'height' => 600);
}

/** The share picture for an address: the page's own choice, then the business default, then the page's card. */
function inu_seo_share_image($route) {
    $page = inu_seo_page($route);
    $b    = inu_seo_business();
    foreach (array($page['image_id'], (int) $b['share_id']) as $id) {
        if ($id && ($src = wp_get_attachment_image_src($id, 'full'))) {
            return array('url' => $src[0], 'width' => (int) $src[1], 'height' => (int) $src[2],
                         'alt' => (string) get_post_meta($id, '_wp_attachment_image_alt', true));
        }
    }
    $slug = inu_seo_card_slug($route);
    return array('url' => INU_SEO_URL . 'assets/share/' . $slug . '.jpg', 'width' => 1200, 'height' => 630,
                 'alt' => 'INU Media - ' . ('home' === $slug ? 'Ideas into Impact' : ucwords(str_replace('-', ' ', $slug))));
}

/** Which ready-made 1200x630 card an address uses (captured from the page itself). */
function inu_seo_card_slug($route) {
    $cards = array('/' => 'home', '/about' => 'about', '/services' => 'services', '/portfolio' => 'portfolio',
                   '/lets-talk' => 'lets-talk', '/contact' => 'lets-talk', '/privacy' => 'home');
    if (isset($cards[$route])) {
        return $cards[$route];
    }
    if (0 === strpos($route, '/services/')) {
        $slug = sanitize_title(substr($route, 10));
        return file_exists(INU_SEO_DIR . 'assets/share/service-' . $slug . '.jpg') ? 'service-' . $slug : 'services';
    }
    return 'home';
}

function inu_seo_org_node() {
    $b    = inu_seo_business();
    $logo = inu_seo_logo();
    $node = array(
        '@type'       => array_values(array_unique(array('Organization', $b['type'] ?: 'ProfessionalService'))),
        '@id'         => inu_seo_id('organization'),
        'name'        => $b['name'],
        'url'         => inu_seo_base() . '/',
        'logo'        => array('@type' => 'ImageObject', '@id' => inu_seo_id('logo'), 'url' => $logo['url'],
                               'contentUrl' => $logo['url'], 'width' => $logo['width'], 'height' => $logo['height'], 'caption' => $b['name']),
        'image'       => array('@id' => inu_seo_id('logo')),
    );
    if ($b['legal_name'])  { $node['legalName'] = $b['legal_name']; }
    if ($b['alt_name'])    { $node['alternateName'] = $b['alt_name']; }
    if ($b['slogan'])      { $node['slogan'] = $b['slogan']; }
    if ($b['description']) { $node['description'] = $b['description']; }
    if ($b['email'])       { $node['email'] = $b['email']; }
    $phones = inu_seo_lines($b['phones']);
    if ($phones) {
        $node['telephone'] = preg_replace('/\s+/', '', $phones[0]);
        $node['contactPoint'] = array_map(function ($p) use ($b) {
            $cp = array('@type' => 'ContactPoint', 'telephone' => preg_replace('/\s+/', '', $p), 'contactType' => 'sales',
                        'availableLanguage' => array('English', 'Hindi'));
            if ($b['email']) { $cp['email'] = $b['email']; }
            return $cp;
        }, $phones);
    }
    if ($b['street'] || $b['locality']) {
        $node['address'] = array_filter(array(
            '@type' => 'PostalAddress', 'streetAddress' => $b['street'], 'addressLocality' => $b['locality'],
            'addressRegion' => $b['region'], 'postalCode' => $b['postcode'], 'addressCountry' => $b['country'],
        ));
    }
    if (is_numeric($b['lat']) && is_numeric($b['lng'])) {
        $node['geo'] = array('@type' => 'GeoCoordinates', 'latitude' => (float) $b['lat'], 'longitude' => (float) $b['lng']);
    }
    if ($b['maps_url']) { $node['hasMap'] = $b['maps_url']; }
    $areas = inu_seo_lines($b['areas']);
    if ($areas) {
        $node['areaServed'] = array_map(function ($a) { return array('@type' => 'Country', 'name' => $a); }, $areas);
    }
    if ($b['hours'])       { $node['openingHours'] = inu_seo_lines(str_replace(',', "\n", $b['hours'])); }
    if ($b['founded'])     { $node['foundingDate'] = $b['founded']; }
    if ($b['price_range']) { $node['priceRange'] = $b['price_range']; }
    if ($b['founder']) {
        $node['founder'] = array('@id' => inu_seo_id('founder'));
    }
    $same = inu_seo_same_as();
    if ($same) { $node['sameAs'] = $same; }

    // What the studio offers, straight from the services list.
    if (function_exists('inu_cat_services')) {
        $offers = array();
        $knows  = array();
        foreach (inu_cat_services() as $s) {
            $offers[] = array('@type' => 'Offer', 'itemOffered' => array('@id' => inu_seo_abs('/services/' . sanitize_title($s['id'])) . '#service'));
            $knows[]  = wp_strip_all_tags($s['title']);
            foreach ((array) ($s['offerings'] ?? array()) as $o) {
                $knows[] = wp_strip_all_tags($o['name'] ?? '');
            }
        }
        if ($offers) {
            $node['hasOfferCatalog'] = array('@type' => 'OfferCatalog', 'name' => 'Services', 'itemListElement' => $offers);
            $node['knowsAbout'] = array_values(array_unique(array_filter($knows)));
        }
    }
    return $node;
}

function inu_seo_founder_node() {
    $b = inu_seo_business();
    if (!$b['founder']) {
        return null;
    }
    $node = array('@type' => 'Person', '@id' => inu_seo_id('founder'), 'name' => $b['founder'],
                  'worksFor' => array('@id' => inu_seo_id('organization')));
    if ($b['founder_role']) { $node['jobTitle'] = $b['founder_role']; }
    if ($b['founder_url'])  { $node['sameAs'] = array($b['founder_url']); }
    return $node;
}

function inu_seo_website_node() {
    $b = inu_seo_business();
    return array('@type' => 'WebSite', '@id' => inu_seo_id('website'), 'url' => inu_seo_base() . '/',
                 'name' => $b['name'], 'alternateName' => $b['slogan'] ? $b['name'] . ' - ' . $b['slogan'] : null,
                 'inLanguage' => 'en-IN', 'publisher' => array('@id' => inu_seo_id('organization')));
}

/**
 * The whole graph for one address.
 *
 * @param string $route  the address
 * @param array  $page   what the served page says: title, description, h1, faqs
 */
function inu_seo_graph($route, array $page) {
    $url   = inu_seo_abs($route);
    $share = inu_seo_share_image($route);
    $types = array('/about' => 'AboutPage', '/lets-talk' => 'ContactPage', '/contact' => 'ContactPage',
                   '/services' => 'CollectionPage', '/portfolio' => 'CollectionPage');
    $graph = array(inu_seo_org_node(), inu_seo_website_node());
    if ($f = inu_seo_founder_node()) {
        $graph[] = $f;
    }

    $webpage = array(
        '@type'      => $types[$route] ?? 'WebPage',
        '@id'        => $url . '#webpage',
        'url'        => $url,
        'name'       => $page['title'],
        'isPartOf'   => array('@id' => inu_seo_id('website')),
        'about'      => array('@id' => inu_seo_id('organization')),
        'inLanguage' => 'en-IN',
        'primaryImageOfPage' => array('@type' => 'ImageObject', 'url' => $share['url'], 'width' => $share['width'], 'height' => $share['height']),
    );
    if ($page['description']) {
        $webpage['description'] = $page['description'];
    }

    // Breadcrumbs: Home > Services > Web & tech solutions.
    if ('/' !== $route) {
        $crumbs = array(array('Home', inu_seo_base() . '/'));
        if (0 === strpos($route, '/services/')) {
            $crumbs[] = array('Services', inu_seo_abs('/services'));
        }
        $crumbs[] = array($page['h1'] ?: $page['title'], $url);
        $webpage['breadcrumb'] = array('@id' => $url . '#breadcrumb');
        $graph[] = array('@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => array_map(function ($c, $i) {
            return array('@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1]);
        }, $crumbs, array_keys($crumbs)));
    }

    // A service page describes one Service the studio provides.
    if (0 === strpos($route, '/services/') && function_exists('inu_cat_services')) {
        $slug = substr($route, 10);
        foreach (inu_cat_services() as $s) {
            if (sanitize_title($s['id']) !== $slug) {
                continue;
            }
            $svc = array('@type' => 'Service', '@id' => $url . '#service', 'name' => wp_strip_all_tags($s['title']),
                         'serviceType' => wp_strip_all_tags($s['folio']['short'] ?? $s['title']),
                         'description' => wp_strip_all_tags($s['summary'] ?? ($s['tagline'] ?? '')),
                         'provider' => array('@id' => inu_seo_id('organization')), 'url' => $url,
                         'image' => $share['url']);
            $areas = inu_seo_lines(inu_seo_business()['areas']);
            if ($areas) {
                $svc['areaServed'] = $areas;
            }
            if (!empty($s['offerings'])) {
                $svc['hasOfferCatalog'] = array('@type' => 'OfferCatalog', 'name' => wp_strip_all_tags($s['title']),
                    'itemListElement' => array_map(function ($o) {
                        return array('@type' => 'Offer', 'itemOffered' => array('@type' => 'Service',
                            'name' => wp_strip_all_tags($o['name'] ?? ''), 'description' => wp_strip_all_tags($o['line'] ?? '')));
                    }, $s['offerings']));
            }
            $webpage['mainEntity'] = array('@id' => $url . '#service');
            $graph[] = $svc;
        }
    }

    // The services index lists every service page.
    if ('/services' === $route && function_exists('inu_cat_services')) {
        $webpage['mainEntity'] = array('@type' => 'ItemList', 'itemListElement' => array_map(function ($s, $i) {
            return array('@type' => 'ListItem', 'position' => $i + 1, 'name' => wp_strip_all_tags($s['title']),
                         'url' => inu_seo_abs('/services/' . sanitize_title($s['id'])));
        }, array_values(inu_cat_services()), array_keys(array_values(inu_cat_services()))));
    }

    // The portfolio: each project as a creative work by the studio.
    if ('/portfolio' === $route && function_exists('inu_cat_projects')) {
        $items = array();
        foreach (array_values(inu_cat_projects()) as $i => $p) {
            $work = array('@type' => 'CreativeWork', 'name' => wp_strip_all_tags($p['title'] ?? ''),
                          'creator' => array('@id' => inu_seo_id('organization')));
            if (!empty($p['category'])) { $work['genre'] = wp_strip_all_tags($p['category']); }
            if (!empty($p['subtitle'])) { $work['description'] = wp_strip_all_tags($p['subtitle']); }
            if (!empty($p['image']['full'])) { $work['image'] = inu_seo_base() . '/' . ltrim($p['image']['full'], '/'); }
            if (!empty($p['video'])) { $work['video'] = 'https://www.youtube.com/watch?v=' . rawurlencode($p['video']); }
            $items[] = array('@type' => 'ListItem', 'position' => $i + 1, 'item' => $work);
        }
        if ($items) {
            $webpage['mainEntity'] = array('@type' => 'ItemList', 'name' => 'Portfolio', 'itemListElement' => $items);
        }
    }

    // The questions answered on the page itself (Let's talk).
    if (!empty($page['faqs'])) {
        $graph[] = array('@type' => 'FAQPage', '@id' => $url . '#faq', 'isPartOf' => array('@id' => $url . '#webpage'),
            'mainEntity' => array_map(function ($f) {
                return array('@type' => 'Question', 'name' => $f['question'],
                             'acceptedAnswer' => array('@type' => 'Answer', 'text' => $f['answer']));
            }, $page['faqs']));
    }

    array_splice($graph, 2, 0, array($webpage));
    return array('@context' => 'https://schema.org', '@graph' => inu_seo_prune($graph));
}

/** Drop nulls and empty strings, so a field left blank is simply not claimed. */
function inu_seo_prune($v) {
    if (!is_array($v)) {
        return $v;
    }
    $is_list = $v && array_keys($v) === range(0, count($v) - 1);
    $out = array();
    foreach ($v as $k => $x) {
        $x = inu_seo_prune($x);
        if (null === $x || '' === $x || (is_array($x) && !$x)) {
            continue;
        }
        $out[$k] = $x;
    }
    return $is_list ? array_values($out) : $out;
}
