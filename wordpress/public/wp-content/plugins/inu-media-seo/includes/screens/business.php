<?php
/**
 * Business - who INU Media is, said once and published everywhere.
 *
 * Left: the facts. Right: how Google's business panel would show them,
 * redrawn as they are typed - a missing field shows as a gap in the panel.
 * Below: the listings off the site, each checked against these facts.
 * These facts become the structured data on every page and llms.txt.
 */

defined('ABSPATH') || exit;

function inu_seo_business_types() {
    return array('ProfessionalService' => 'Agency / studio', 'LocalBusiness' => 'Local business', 'Organization' => 'Organisation');
}

function inu_seo_gbp_categories() {
    return array('Advertising agency', 'Marketing agency', 'Internet marketing service', 'Video production service', 'Graphic designer',
                 'Public relations firm', 'Website designer', 'Social media agency', 'Branding agency', 'Film production company');
}

function inu_seo_screen_business() {
    $b    = inu_seo_business();
    $edit = inu_seo_can_edit();
    $ro   = $edit ? array() : array('readonly' => 'readonly');
    $in   = function ($k, $attrs = array()) use ($b, $ro) { return inu_seo_input('b[' . $k . ']', $b[$k], $attrs + $ro + array('id' => 'b-' . $k, 'data-b' => $k)); };
    $ta   = function ($k, $rows = 3) use ($b, $edit) { return '<textarea id="b-' . $k . '" data-b="' . $k . '" name="b[' . $k . ']" rows="' . $rows . '"' . ($edit ? '' : ' readonly') . '>' . esc_textarea($b[$k]) . '</textarea>'; };
    $listings = inu_seo_listings();
    $audit    = get_option('inu_seo_audit');
    $nap      = is_array($audit) ? ($audit['site']['nap'] ?? array()) : array();

    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="is-business">';
    echo '<input type="hidden" name="action" value="inu_seo_save_business">';
    wp_nonce_field('inu_seo_save_business');
    echo '<div class="is-biz"><div style="display:grid;gap:18px">';

    echo inu_seo_section('Identity', '', '', 'building-2');
    echo '<div class="is-field-row">' . inu_seo_field('Name', $in('name'), '', 'b-name') . inu_seo_field('Also known as', $in('alt_name'), '', 'b-alt_name') . '</div>';
    $sel = '<select id="b-type" name="b[type]"' . ($edit ? '' : ' disabled') . '>';
    foreach (inu_seo_business_types() as $k => $label) {
        $sel .= '<option value="' . esc_attr($k) . '"' . selected($b['type'], $k, false) . '>' . esc_html($label) . '</option>';
    }
    $sel .= '</select>';
    $cats = '<datalist id="is-gbp-cats">' . implode('', array_map(function ($c) { return '<option value="' . esc_attr($c) . '">'; }, inu_seo_gbp_categories())) . '</datalist>';
    echo '<div class="is-field-row">' . inu_seo_field('Google category', $in('gbp_category', array('list' => 'is-gbp-cats')) . $cats, '', 'b-gbp_category') . inu_seo_field('Schema type', $sel, '', 'b-type') . '</div>';
    echo '<div class="is-field-row">' . inu_seo_field('Slogan', $in('slogan'), '', 'b-slogan') . inu_seo_field('Registered name', $in('legal_name', array('placeholder' => 'INU Media Pvt. Ltd.')), '', 'b-legal_name') . '</div>';
    echo inu_seo_field('One-line description', $ta('description', 3), '', 'b-description');
    echo '<div class="is-field-row">';
    echo inu_seo_field('Logo', '<div class="is-thumbpick"><input type="hidden" name="b[logo_id]" value="' . (int) $b['logo_id'] . '" data-image-id>' . inu_seo_thumb(inu_seo_logo()['url'])
         . ($edit ? '<button type="button" class="is-btn" data-pick-image>' . inu_seo_icon('image') . 'Change</button>' : '') . '</div>');
    echo inu_seo_field('Default share image', '<div class="is-thumbpick"><input type="hidden" name="b[share_id]" value="' . (int) $b['share_id'] . '" data-image-id>'
         . inu_seo_thumb($b['share_id'] ? (string) wp_get_attachment_image_url($b['share_id'], 'medium') : INU_SEO_URL . 'assets/share/home.jpg')
         . ($edit ? '<button type="button" class="is-btn" data-pick-image>' . inu_seo_icon('image') . 'Change</button>' : '') . '</div>');
    echo '</div></section>';

    echo inu_seo_section('Contact &amp; place', '', '', 'map-pin');
    echo '<div class="is-field-row">' . inu_seo_field('Email', $in('email', array('type' => 'email')), '', 'b-email') . inu_seo_field('Phones', $ta('phones', 2), '', 'b-phones') . '</div>';
    echo inu_seo_field('Street', $in('street'), '', 'b-street');
    echo '<div class="is-field-row">' . inu_seo_field('City', $in('locality'), '', 'b-locality') . inu_seo_field('State', $in('region'), '', 'b-region') . inu_seo_field('PIN', $in('postcode'), '', 'b-postcode') . inu_seo_field('Country', $in('country', array('maxlength' => 2)), '', 'b-country') . '</div>';
    echo '<div class="is-field-row">' . inu_seo_field('Latitude', $in('lat'), '', 'b-lat') . inu_seo_field('Longitude', $in('lng'), '', 'b-lng') . inu_seo_field('Maps link', $in('maps_url'), '', 'b-maps_url') . '</div>';
    echo '<div class="is-field-row">' . inu_seo_field('Opening hours', $in('hours', array('placeholder' => 'Mo-Sa 10:00-19:00')), '', 'b-hours') . inu_seo_field('Founded', $in('founded', array('placeholder' => '2019')), '', 'b-founded') . inu_seo_field('Price range', $in('price_range', array('placeholder' => '₹₹₹')), '', 'b-price_range') . '</div>';
    echo inu_seo_field('Areas served', $ta('areas', 3), '', 'b-areas');
    echo '</section>';

    echo inu_seo_section('Founder', '<span>' . inu_seo_icon('star') . ' E-E-A-T</span>', '', 'users');
    echo '<div class="is-field-row">' . inu_seo_field('Name', $in('founder'), '', 'b-founder') . inu_seo_field('Role', $in('founder_role'), '', 'b-founder_role') . inu_seo_field('Profile', $in('founder_url'), '', 'b-founder_url') . '</div>';
    echo inu_seo_field('Other profiles of the business', $ta('profiles', 2), '', 'b-profiles');
    echo '</section></div>';

    // The panel.
    $phones = inu_seo_lines($b['phones']);
    $social = array();
    foreach (array('instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'facebook' => 'Facebook', 'behance' => 'Behance') as $k => $m) {
        if ($listings[$k]['url']) {
            $social[] = '<span title="' . esc_attr($m) . '">' . inu_seo_brand($m, 16) . '</span>';
        }
    }
    $pin = '<svg viewBox="0 0 30 40"><path d="M15 0C6.7 0 0 6.6 0 14.8 0 25.9 15 40 15 40s15-14.1 15-25.2C30 6.6 23.3 0 15 0z" fill="#EA4335"/><circle cx="15" cy="14.5" r="5.5" fill="#A50E0E"/></svg>';
    echo '<aside class="is-biz-side"><div class="is-kp"><div class="is-kp-map"><span class="is-kp-pin">' . $pin . '</span></div><div class="is-kp-body">'
       . '<div class="is-kp-head"><span class="is-kp-logo"><img src="' . esc_url(inu_seo_logo()['url']) . '" alt=""></span><div><div class="is-kp-name" data-kp="name">' . esc_html($b['name']) . '</div>'
       . '<div class="is-kp-type"><span data-kp="gbp_category">' . esc_html($b['gbp_category']) . '</span> in <span data-kp="locality">' . esc_html($b['locality']) . '</span></div></div></div>'
       . '<div class="is-kp-actions"><span>' . inu_seo_icon('globe') . 'Website</span><span>' . inu_seo_icon('map-pin') . 'Directions</span><span>' . inu_seo_icon('phone') . 'Call</span></div>'
       . '<div class="is-kp-row">' . inu_seo_icon('map-pin') . '<span><b data-kp="street">' . esc_html($b['street']) . '</b>, <span data-kp="locality">' . esc_html($b['locality']) . '</span> <span data-kp="postcode">' . esc_html($b['postcode']) . '</span></span></div>'
       . '<div class="is-kp-row' . ($b['hours'] ? '' : ' is-missing') . '" data-kp-row="hours">' . inu_seo_icon('clock') . '<span><b data-kp="hours" data-empty="Add opening hours">' . esc_html($b['hours'] ?: 'Add opening hours') . '</b></span></div>'
       . '<div class="is-kp-row">' . inu_seo_icon('phone') . '<span><b data-kp="phone">' . esc_html($phones[0] ?? '') . '</b></span></div>'
       . '<div class="is-kp-row">' . inu_seo_icon('globe') . '<span><b>' . esc_html((string) wp_parse_url(home_url(), PHP_URL_HOST)) . '</b></span></div>'
       . '<div class="is-kp-row">' . inu_seo_icon('users') . '<span>Founder: <b data-kp="founder">' . esc_html($b['founder']) . '</b></span></div>'
       . ($social ? '<div class="is-kp-social">' . implode('', $social) . '</div>' : '')
       . '</div></div><small>' . inu_seo_brand('Google', 12) . ' preview of the business panel</small>';
    if ($edit) {
        echo '<button type="submit" class="is-btn is-btn-primary" style="justify-content:center">' . inu_seo_icon('check') . 'Save business</button>';
    }
    echo '</aside></div>';

    // Listings.
    $marks = array('google' => 'Maps', 'bing' => 'Bing', 'apple' => 'Apple', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'behance' => 'Behance', 'facebook' => 'Facebook');
    $done = count(array_filter($listings, function ($l) { return '' !== $l['url']; }));
    echo '<div style="height:18px"></div>';
    echo inu_seo_section('Listings', '<span><b style="color:var(--text);font-size:15px">' . $done . '</b> / ' . count($listings) . ' live</span>', 'listings', 'map-pin');
    $tile = function ($key, $def) use ($listings, $nap, $marks, $ro) {
        $l = $listings[$key];
        $warn = array_values(array_filter($nap, function ($f) use ($def) { return '*' === $f['route'] && 0 === strpos($f['detail'], $def[0] . ' '); }));
        $o = '<div class="is-tile' . ($l['url'] ? ($warn ? ' is-warn' : ' is-on') : '') . '" title="' . esc_attr($def[2]) . '"><div class="is-tile-top">' . inu_seo_brand($marks[$key] ?? $def[0], 18) . esc_html($def[0]) . '<i class="is-tile-state"></i></div>'
           . inu_seo_input('l[' . $key . '][url]', $l['url'], $ro + array('placeholder' => 'https://', 'aria-label' => $def[0]))
           . ('social' !== $def[1] ? inu_seo_input('l[' . $key . '][as]', $l['as'], $ro + array('placeholder' => 'Name, address as listed', 'aria-label' => 'As listed on ' . $def[0])) : '');
        foreach ($warn as $f) {
            $o .= '<span class="is-warn-line">' . inu_seo_icon('alert-triangle') . esc_html(preg_replace('/^' . preg_quote($def[0], '/') . ' /', '', $f['detail'])) . '</span>';
        }
        return $o . '</div>';
    };
    $live = '';
    $empty = array('map' => '', 'directory' => '', 'social' => '');
    foreach (inu_seo_listing_defs() as $key => $def) {
        if ('' !== $listings[$key]['url']) {
            $live .= $tile($key, $def);
        } else {
            $empty[$def[1]] .= $tile($key, $def);
        }
    }
    if ($live) {
        echo '<div class="is-tiles">' . $live . '</div>';
    }
    if (array_filter($empty)) {
        echo '<details class="is-addmore"' . ($live ? '' : ' open') . '><summary>' . inu_seo_icon('map-pin') . 'Add a listing <b>' . (count($listings) - $done) . '</b></summary>';
        foreach (array('map' => 'Maps', 'directory' => 'Directories', 'social' => 'Profiles') as $g => $gtitle) {
            if ($empty[$g]) {
                echo '<h4 class="is-group-label">' . esc_html($gtitle) . '</h4><div class="is-tiles">' . $empty[$g] . '</div>';
            }
        }
        echo '</details>';
    }
    echo '</section>';
    if ($edit) {
        echo '<div class="is-form-actions" style="margin-top:18px;justify-content:flex-end"><button type="submit" class="is-btn is-btn-primary">' . inu_seo_icon('check') . 'Save</button></div>';
    }
    echo '</form>';

    // What search engines read.
    $graph = inu_seo_graph('/', array('title' => 'INU Media', 'description' => '', 'h1' => '', 'faqs' => array()));
    $types = array();
    foreach ($graph['@graph'] as $n) {
        $types[] = implode(' + ', (array) $n['@type']);
    }
    echo '<div style="height:18px"></div>';
    echo inu_seo_section('Structured data', '<a class="is-link" href="' . esc_url('https://search.google.com/test/rich-results?url=' . rawurlencode(inu_seo_public_url())) . '" target="_blank" rel="noopener">' . inu_seo_brand('Google', 13) . 'Rich Results Test ' . inu_seo_icon('arrow-up-right') . '</a>'
        . '<a class="is-link" href="https://validator.schema.org/#url=' . esc_attr(rawurlencode(inu_seo_public_url())) . '" target="_blank" rel="noopener">Schema.org validator ' . inu_seo_icon('arrow-up-right') . '</a>', '', 'code-xml');
    echo '<div class="is-schema-types">' . implode('', array_map(function ($t) { return '<span class="is-chip is-chip-kp">' . inu_seo_icon('code-xml') . esc_html($t) . '</span>'; }, $types))
       . '<span class="is-chip">+ Service &middot; FAQPage &middot; BreadcrumbList &middot; ItemList on their pages</span></div>';
    echo '<details class="is-outline"><summary>JSON-LD</summary><pre class="is-code">' . esc_html(wp_json_encode($graph, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '</pre></details></section>';
}

function inu_seo_thumb($url) {
    return $url ? '<img class="is-thumb" src="' . esc_url($url) . '" alt="">' : '';
}
