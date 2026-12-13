<?php
/**
 * Reading a post: is it client work, whose, and which services does it show?
 *
 * Plain rules, no outside service: the same caption always gives the same
 * answer, and the reason is stored so the Instagram screen can show it.
 *
 * inu_ig_classify() returns
 *   status   live | review | hidden
 *   client   the name shown on the card ('' when unknown)
 *   services service ids, strongest first
 *   reason   one plain line
 */

defined('ABSPATH') || exit;

/** Words that point at a service. 3 = says so outright, 2 = strong hint, 1 = weak hint. */
function inu_ig_service_words() {
    return array(
        'digital-marketing' => array(
            3 => array('digital marketing', 'seo', 'search engine optimi[sz]ation', 'online reputation', 'orm', 'google my business'),
            2 => array('digital presence', 'online presence', 'digital impact', 'digital strategy', 'digital campaign', 'digital growth', 'digital promotion'),
        ),
        'design-creative' => array(
            3 => array('graphic design\w*', 'logo\w*', 'brand identity', 'visual identity', 'packaging', 'brochures?', 'print design', 'posters?', 'hoardings?', 'a\+ content', 'rebrand\w*', 'menu design', 'label design', 'stationery'),
            2 => array('design', 'designs', 'designed', 'creatives', 'illustration\w*', 'typography', 'artwork', 'mockups?', 'catalogues?'),
        ),
        'video-production' => array(
            3 => array('vfx', 'cgi', 'brand film\w*', 'ad film\w*', 'tvc', 'music video\w*', 'video production', 'videograph\w*', 'post production', '(?:3d|2d) animation', 'corporate film', 'fashion production', 'shot and edited', 'teaser', 'trailer', 'fashion coverage', 'event coverage', 'celebrity coverage', 'aftermovie'),
            2 => array('captur(?:ed|ing|e)', 'shoots?', 'shooting', 'filmed', 'cinematic', 'footage', 'videos?', 'reels?', 'films?', 'edited', 'editing', 'drone shots?', 'behind the scenes', 'bts', 'cinematograph\w*', 'motion graphics', 'animation'),
        ),
        'performance-marketing' => array(
            3 => array('performance marketing', 'lead generation', 'lead gen', 'paid ads?', 'meta ads?', 'google ads?', 'facebook ads?', 'ad campaigns?', 'roas', 'ppc'),
            2 => array('leads', 'conversions?', 'cost per', 'sales growth', 'roi'),
        ),
        'social-media' => array(
            3 => array('social media management', 'social media handling', 'social media strategy', 'community management', 'content calendar', 'instagram management', 'page management'),
            2 => array('social media', 'content creation', 'instagram page', 'followers', 'organic reach', 'engagement'),
        ),
        'pr-branding' => array(
            3 => array('public relations', 'pr', 'epr', 'press (?:coverage|release|conference|meet)', 'media coverage', 'media outreach', 'celebrity coverage', 'celebrity management', 'influencers?', 'influencer marketing', 'event promotion', 'fashion week', 'red carpet', 'brand ambassador'),
            2 => array('celebrit(?:y|ies)', 'showstopper', 'featured in', 'interviews?', 'premiere', 'music launch', 'trailer launch', 'press'),
        ),
        'web-tech' => array(
            3 => array('websites?', 'web design\w*', 'web development', 'landing pages?', 'ui ?/? ?ux', 'shopify', 'e-?commerce (?:store|website|site)', 'wordpress', 'web app', 'mobile app'),
            2 => array('app design', 'online store', 'user experience', 'microsite'),
        ),
        'strategy-consulting' => array(
            3 => array('brand strategy', 'market research', 'marketing strategy', 'content strategy', 'go to market', 'consulting', 'consultancy'),
            2 => array('brand positioning', 'campaign planning'),
        ),
    );
}

/** Posts that are INU talking, not INU's work for a client. Label => patterns. */
function inu_ig_not_work_words() {
    return array(
        'a greeting' => array(
            'happy (?:\w+ ){0,3}(?:diwali|deepawali|dhanteras|holi|navratri|dussehra|eid|christmas|new year|independence day|republic day|rakhi|raksha bandhan|janmashtami|ganesh chaturthi|lohri|pongal|onam|makar sankranti|gudi padwa|ugadi|baisakhi|easter|thanksgiving|mothers? ?day|fathers? ?day|womens? ?day|childrens? ?day|teachers? ?day|friendship day|valentines? ?day|bhai dooj|karwa chauth|karva chauth|birthday|anniversary)',
            'wish(?:ing|es)? (?:you|everyone|all)\b', 'warm wishes', 'festive wishes', 'season.?s greetings', 'eid mubarak', 'merry christmas', 'shubh \w+', 'ganpati bappa', 'jai hind', 'rest in peace', 'happydiwali',
        ),
        'a joke or repost' => array('memes?', '\w*memes', 'repost', 'relatable', 'pov', 'agency ?life', 'office humou?r', 'corporate (?:life|humou?r)', 'funny', 'tag (?:a|your|that) (?:friend|colleague|boss|client|designer)'),
        'a hiring post'    => array('we.?re hiring', 'we are hiring', 'now hiring', 'hiring (?:alert|now)', 'job openings?', 'vacanc(?:y|ies)', 'join our team', 'internships?', 'send (?:us )?your (?:cv|resume)', 'apply now'),
        'a tips post'      => array('did you know', '(?:\d+|five|three|ten) (?:tips|ways|reasons|mistakes|things|signs)', 'save this (?:post|for later)', 'swipe (?:to learn|for tips)', 'marketing tips', 'pro tip'),
        'about the team'   => array('team outing', 'office party', 'team lunch', 'team dinner', 'work anniversary', 'our office', 'welcome to the team', 'meet the team', 'farewell'),
        'INU’s own advert' => array('our services', 'services we offer', 'why choose (?:us|inu)', 'book (?:a|your) (?:free )?(?:call|consultation)', 'limited (?:period|time) offer', 'youtube moneti[sz]ation'),
    );
}

/** Phrases that say outright "we made this". */
function inu_ig_work_phrases() {
    return array(
        'our (?:latest|recent|newest) (?:work|project|campaign|film|shoot)', 'we (?:designed|created|crafted|built|shot|produced|delivered|developed|handled|managed|executed)',
        '(?:designed|created|crafted|built|shot|produced|captured|edited|executed|developed|managed) by (?:team )?@?inu', 'case study', 'proud to have worked', 'honou?r\b.{0,40} to work with', 'project delivered', 'inu media supported', 'client (?:work|project)',
    );
}

/** Lower case, plain quotes, #CamelCase and #joined tags opened up. */
function inu_ig_plain($caption) {
    $t = str_replace(array('’', '‘', '“', '”', '&amp;', '_'), array("'", "'", '"', '"', '&', ' '), (string) $caption);
    $t = preg_replace_callback('/#([\p{L}\p{N}]+)/u', function ($m) {
        $open = preg_replace(array('/(\p{Ll}|\p{N})(\p{Lu})/u', '/(\p{Lu})(\p{Lu}\p{Ll})/u'), '$1 $2', $m[1]);
        return ' ' . $open . ' ';
    }, $t);
    return trim(preg_replace('/\s+/u', ' ', mb_strtolower($t)));
}

/** The caption without its hashtags: a sentence counts for more than a tag. */
function inu_ig_sentence($caption) {
    return inu_ig_plain(preg_replace('/#[\p{L}\p{N}_]+/u', ' ', (string) $caption));
}

/** "#digitalmarketing" style tags, squeezed, for comparing with squeezed names. */
function inu_ig_tags_squeezed($caption) {
    preg_match_all('/[#@]([\p{L}\p{N}_.]+)/u', (string) $caption, $m);
    return array_map('inu_ig_squeeze', $m[1]);
}

function inu_ig_squeeze($s) {
    return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $s));
}

function inu_ig_has($pattern, $text) {
    return (bool) preg_match('~(?<![\p{L}\p{N}])(?:' . $pattern . ')(?![\p{L}\p{N}])~u', $text);
}

/**
 * Whose work is it? First the names INU already has (longest first), then a
 * name the caption introduces: "our client, X", "worked with X", "INU x X".
 */
function inu_ig_find_client($caption, array $clients) {
    $sentence = ' ' . inu_ig_sentence($caption) . ' ';
    $tags     = inu_ig_tags_squeezed($caption);
    usort($clients, function ($a, $b) { return mb_strlen($b) - mb_strlen($a); });
    foreach ($clients as $name) {
        $plain = inu_ig_plain($name);
        $tight = inu_ig_squeeze($name);
        if (mb_strlen($tight) < 3 || 0 === strpos($tight, 'inumedia')) {
            continue;
        }
        if (in_array($tight, $tags, true) || inu_ig_has(preg_quote($plain, '~'), $sentence)) {
            return array($name, true);
        }
    }

    $word = "(?:\\p{Lu}(?:[\\p{L}\\p{N}&'-]|\\.(?=\\p{L}))*|\\d+\\/\\d+)";
    $lead = "(?:[Oo]ur (?:valued |esteemed |amazing )?clients?|[Aa]ssociation with|[Ww]orked with|[Ww]orking with|[Tt]o work with|[Ww]orking alongside|[Cc]ollaborat\\p{L}+ with|[Pp]artner\\p{L}* with|[Cc]ampaign for|[Cc]reated for|[Dd]esigned for|[Ss]hot for|INU(?: (?:Media|MEDIA))?\\s*[xX×])";
    $text = str_replace(array('’', '‘'), "'", preg_replace('/#[\p{L}\p{N}_]+/u', ' ', (string) $caption));
    if (preg_match('~' . $lead . '[\s,:\-–—]*(?:the )?@?(' . $word . '(?:\s+(?:&\s+)?' . $word . '){0,3})~u', $text, $m)) {
        $name = trim(preg_replace("/'s$/u", '', rtrim($m[1], " .-'&")));
        $first = mb_strtolower(strtok($name, ' '));
        if (mb_strlen($name) >= 3 && !in_array($first, array('the', 'us', 'our', 'inu', 'team', 'a', 'an', 'this', 'it', 'we', 'you', 'your', 'brands', 'clients', 'happy'), true)) {
            return array(mb_substr($name, 0, 60), false);
        }
    }
    return array('', false);
}

/** @param array $services service id => list of its own words (title and offerings) */
function inu_ig_score_services($caption, $type, array $services) {
    $sentence = inu_ig_sentence($caption);
    $all      = inu_ig_plain($caption);
    $tags     = inu_ig_tags_squeezed($caption);
    $score    = array_fill_keys(array_keys($services), 0);
    $words    = inu_ig_service_words();
    foreach ($services as $id => $own) {
        $lists = $words[$id] ?? array();
        foreach ((array) $own as $o) { // a service the client added still files itself by its own name
            $lists[3][] = preg_quote(inu_ig_plain($o), '~');
        }
        foreach ($lists as $weight => $patterns) {
            foreach (array_unique($patterns) as $p) {
                if (inu_ig_has($p, $sentence)) {
                    $score[$id] += $weight;
                } elseif (inu_ig_has($p, $all) || in_array(inu_ig_squeeze($p), $tags, true)) {
                    // Tags like #DigitalMarketing go on everything, so a tag alone is half a hint.
                    $score[$id] += $weight / 2;
                }
            }
        }
    }
    if ('VIDEO' === $type && isset($score['video-production'])) {
        $score['video-production'] += 2;
    }
    // "Digital marketing" covers everything, so it gives way when a caption is more exact.
    if (isset($score['digital-marketing']) && max(array_diff_key($score, array('digital-marketing' => 1)) ?: array(0)) >= 2) {
        $score['digital-marketing'] -= 1;
    }
    arsort($score);
    return $score;
}

/**
 * @param array $post     caption, type (IMAGE | VIDEO | CAROUSEL_ALBUM)
 * @param array $clients  name => service ids already known for that client
 * @param array $services service id => its own words
 */
function inu_ig_classify(array $post, array $clients, array $services) {
    $caption  = (string) ($post['caption'] ?? '');
    $type     = (string) ($post['type'] ?? 'IMAGE');
    $plain    = inu_ig_plain($caption);
    $sentence = inu_ig_sentence($caption);

    list($client, $known) = inu_ig_find_client($caption, array_map('strval', array_keys($clients)));

    $score  = inu_ig_score_services($caption, $type, $services);
    $top    = $score ? max($score) : 0;
    $picked = array();
    foreach ($score as $id => $n) {
        if ($n >= 2 && $n >= $top * 0.4 && count($picked) < 3) {
            $picked[] = $id;
        }
    }
    $from_caption = (bool) $picked;
    if (!$picked && '' !== $client && !empty($clients[$client])) {
        $picked = array_slice(array_values(array_intersect((array) $clients[$client], array_keys($services))), 0, 3);
    }
    if (!$picked) {
        $guess = 'VIDEO' === $type ? 'video-production' : 'design-creative';
        $picked = isset($services[$guess]) ? array($guess) : array_slice(array_keys($services), 0, 1);
    }

    $not = '';
    foreach (inu_ig_not_work_words() as $label => $patterns) {
        foreach ($patterns as $p) {
            if (inu_ig_has($p, $plain)) {
                $not = $label;
                break 2;
            }
        }
    }
    $says_work = false;
    foreach (inu_ig_work_phrases() as $p) {
        if (inu_ig_has($p, $sentence)) {
            $says_work = true;
            break;
        }
    }

    $out = array('client' => $client, 'services' => $picked);
    if ('' !== $not) {
        // "Happy Diwali from INU" is not work. A Diwali post that names a client might be: ask.
        return $out + ('' === $client
            ? array('status' => 'hidden', 'reason' => 'Looks like ' . $not . ', not client work.')
            : array('status' => 'review', 'reason' => 'Names ' . $client . ', but reads like ' . $not . '.'));
    }
    if ('' !== $client && $known) {
        return $out + array('status' => 'live', 'reason' => 'Work for ' . $client . ', one of INU’s clients.');
    }
    if ('' !== $client) {
        return $out + array('status' => 'live', 'reason' => 'The caption says it was made for ' . $client . '.');
    }
    if ($says_work && $from_caption) {
        return $out + array('status' => 'live', 'reason' => 'The caption says INU made it.');
    }
    return $out + array('status' => 'review', 'reason' => '' === trim($plain) ? 'No caption to read.' : 'No client named in the caption.');
}
