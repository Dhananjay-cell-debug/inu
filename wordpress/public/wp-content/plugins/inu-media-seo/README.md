# INU Media SEO — reference implementation

A WordPress SEO workspace built for inumedia (inu-media.local, moving to the
client's domain). Written so the *approach* can be lifted into other client
projects: what a professional business site needs from SEO, how to measure it
honestly, and how to show it so an owner understands it at a glance.

It replaces the old two-box "SEO" page on the same address
(`wp-admin/admin.php?page=ww-seo`), so the menu entry and the team-access
section ("SEO" in kd-team-access) are unchanged.

---

## Principles (keep these when you port it)

1. **Every number is measured, never estimated or invented.** Each figure says
   where it came from: the crawl of the live HTML, the server log, consented
   visitors, Search Console, or Lighthouse (local or PageSpeed). A block with
   no data is not drawn at all; where a whole tab has none, one line says what
   it waits for. Never zeros dressed as results.
2. **The site itself is the SEO.** The dashboard is only the instrument. Titles,
   descriptions, keyword-led H1s, depth on money pages, FAQ, structured data and
   internal links were written into the site (`inu-cinematic/src/services/guide.json`).
3. **Privacy as promised by the site's own policy.** First-party measurement
   runs only after the visitor allows Analytics; no cookies, no IPs stored, a
   daily-rotating salt, 13-month retention. Google tags load only after consent
   (Consent Mode v2).
4. **Visual first, words last.** Labels and numbers; explanations live in
   tooltips. Each kind of data gets its own chart form (see *Charts*).
5. **One fetch per step.** Long jobs (the crawl) run as many short AJAX steps,
   each making at most one request to the site — see *Known limits*.

---

## The seven tabs

| Tab | What it answers | Source |
|---|---|---|
| **Overview** | Health dial; whole-site speed (Lighthouse medians, phone and desktop, slowest page, audits failing on many pages); every page against 12 on-page checks as one grid (the audit's own verdicts); KPIs, Core Web Vitals and fix-first only once they have data | everything below |
| **Pages** | Every URL as a film frame (its real share card), SEO + readability rings, keyphrase; editor with live Google result (desktop/phone, px-accurate), WhatsApp link preview, grouped analysis (Keyphrase / Title & description / Content & links / Readability), Google index status | crawl text + `seo.js` analyser + URL Inspection |
| **Audit** | Ahrefs-style health score (share of pages without errors), 10 categories as filter tiles, issues with fix + affected pages, every page's response time and weight by type. Setup steps (Search Console, Bing, Business Profile, HTTPS on a local copy) are not faults and live in Settings > Setup | crawl (`includes/audit.php`) |
| **Speed** | PageSpeed Insights, whole site first: category medians, page × category matrix with LCP/TBT/CLS, "fix once, every page gains", LCP per page, mobile vs desktop. Each page: real-user CrUX when Google has it, five scores (Agentic browsing as a fraction), screenshot, metrics with weights and expand view, filmstrip, insights and diagnostics filterable by FCP/LCP/TBT/CLS with their evidence tables, passed / manual / not-applicable per category, test environment | `includes/lighthouse.php` (PSI API with key, or `tools/lighthouse-run.mjs`) |
| **Traffic** | Search Console (clicks, impressions, CTR, position, top queries, queries within reach, countries, devices, position histogram, rich results); first-party visitors by channel/source/page/device, weekday×hour heatmap, enquiries by source, campaigns; real-user Core Web Vitals; crawlers (Google/Bing/AI, DNS-verified) | GSC API, `inu_seo_hits`, `inu_seo_bots` |
| **Business** | Entity facts (NAP, category, areas, founder for E-E-A-T, profiles) with a live Google business-panel preview; 12 listings with consistency warnings; the JSON-LD graph | options + listings |
| **Settings** | Setup board (done / waits for the client's domain / to do), connections (Search Console, PageSpeed key, Bing, Google verification), indexing per page (noindex + out of the sitemap), measurement (first-party, GA4, GTM), redirects 301/302/410 with hit counts, 404 log only when there is one. `?tab=redirects` lands here | `inu_seo_settings`, `inu_seo_pages`, `inu_seo_redirects`, `inu_seo_notfound` |

---

## Coverage

### Basic SEO (every professional site needs all of it)
- Unique title (≤ ~600 px) and meta description (120–158 chars) per page
- One H1, ordered H2/H3, `lang`, mobile viewport, favicon
- Canonical URL, robots meta (index/noindex per page), `robots.txt`, XML sitemap with `lastmod`
- Open Graph + X cards with a 1200×630 image per page (captured from the real page)
- Structured data: Organization/ProfessionalService, WebSite, WebPage types, BreadcrumbList, Service, FAQPage, ItemList
- Image alt text, image dimensions (CLS), weight and format
- Internal links (orphans, in-links), broken links, redirect chains, 404 log, redirects
- HTTPS, HSTS, mixed content, compression, cache headers (bfcache-friendly `no-cache` for visitors)
- Search Console + Bing verification, analytics

### Advanced
- Keyword-to-page map from real search demand (Google autocomplete, gl=in), cannibalisation check
- Content depth and readability (Yoast/Rank Math thresholds adapted per page type)
- Money-page content: keyword kicker in H1, keyword-led lede, process, audience, client FAQ, related-service cluster links
- E-E-A-T: named founder as a Person node with profile
- Local SEO: NAP consistency across site and listings, listings plan, Google category
- AI search (GEO): answer-engine vs training crawler policy, `llms.txt`, entity graph, FAQ passages; Lighthouse *Agentic browsing*
- Enquiry attribution by channel/source (form success + tel/mailto/WhatsApp/map taps)
- Real-user Core Web Vitals at p75 by device and page
- Crawler log with reverse-DNS verification of Googlebot/Bingbot/Applebot
- Search Console views: queries within reach (positions 4–20), pages in Google, countries, devices, position histogram, rich results
- Index status per page (URL Inspection API: verdict, coverage, last crawl, Google's chosen canonical)

---

## Porting it to another site

Generic (copy as is): `includes/store.php` (tables, settings), `collect.php`,
`audit.php`, `google.php`, `ui.php`, `screens/*`, `assets/*`, `tools/*`.

Site-specific (adapt):
- **Page list** — `inu_seo_routes()` / `inu_seo_pages_list()` read the INU
  workspace (`ww_ws_pages`, `ww_ws_sitemap_routes`) and the services catalog
  (`inu_cat_services`). For a normal WordPress site, list published pages/posts.
- **Head output** — `front.php` hooks the INU theme's `ww_shell_app_html`
  filter because INU pages are static HTML. On a classic theme use `wp_head`
  and `pre_get_document_title`.
- **Business defaults** — `inu_seo_business_defaults()`, `inu_seo_listings()`.
- **Share cards** — `assets/share/*.jpg` were captured from the pages
  (`studio-qa/make-share-cards.js`).
- **Consent** — `assets/track.js` reads `localStorage['inu-consent']` and the
  `inu:consent` event. Wire it to the target site's consent manager.
- **Access** — new admin-post/AJAX actions must be added to kd-team-access's map.

---

## Charts (pick the form by the job)
| Data | Form |
|---|---|
| A score out of 100 | ring (Lighthouse bands 90/50) or the VU dial for site health |
| A trend over days | line with wash (one axis; two series max) |
| Counts per category (positions, days) | vertical columns, rounded data ends |
| Share of a whole (channels, devices, countries) | donut, ≤ 6 slices, "Other" folds the rest |
| Ranked sources | bars with the source's logo |
| Two values per item (phone vs desktop) | dumbbell on a shared 0–100 scale |
| Time-of-week pattern | heatmap, one hue |
| A metric against thresholds | dial or a three-zone bar with a marker |

Categorical colours were validated for the dark surface with the dataviz
validator (`#E0600F #6086E0 #2A9E6C #9A66D8 #BF8A22`, all checks PASS).

---

## Tools
- `tools/lighthouse-run.mjs` — Lighthouse with PageSpeed's settings on any
  URL (local too). Writes one full report per page and device
  (`<slug>.<mobile|desktop>.json`); `inu_seo_lh_import_dir($dir)` reads them
  through the same reducer as a PageSpeed API answer. `RUNS=3` keeps the median.
  Reports live in `uploads/inu-seo/lighthouse/`; option `inu_seo_lighthouse`
  is the lean index (scores, metrics, failing audit ids).
- With a PageSpeed key saved, the Speed tab's "Test whole site" runs every page
  on both devices from Google's servers, one at a time.
- QA (outside the plugin, `studio-qa/`): `qa-seo-suite.js` (user flows),
  `shot-admin.js` (screenshots of every tab), `make-share-cards.js`.

## Known limits
- Search Console and PageSpeed API paths are written to Google's documented
  APIs but need the client's credentials to be exercised end to end.
- LocalWP (Windows) round-robins two single-process PHP backends: a request
  from PHP back to the site can land on the busy one. The crawl therefore does
  one fetch per step, with a 5 s first try and one retry. Normal hosting
  (a PHP-FPM pool) is not affected.
- Lighthouse scores vary run to run; use the median of 3+ runs. Performance
  measured on a busy laptop runs far lower than Google's servers (TBT in
  seconds instead of milliseconds); Accessibility, Best practices, SEO and
  Agentic browsing match. Use the PageSpeed key for Performance you report.
- Do not run Yoast or Rank Math beside this plugin: both print their own
  title, description, canonical, robots, Open Graph, JSON-LD and sitemap,
  so every page would carry two of each.
