/* Every piece of markup that shows a service or a project. Filled by lib/catalog.js,
   and by the WordPress plugin, which reads the same templates from catalog.json. */
const art=(sizes,extra='')=>`<img src="{{src}}" srcset="{{srcset}}" sizes="${sizes}" width="{{width}}" height="{{height}}" alt="{{alt}}" loading="lazy" decoding="async"${extra}>`;
module.exports={
 videoBadge:`<span class="play-mark" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14" focusable="false"><path d="M8 5.5v13l11-6.5z" fill="currentColor"/></svg></span>`,

 /* Who presents a service: a line beside the text, a quote on its own page */
 guideLine:`<p class="guide-line">You are guided by <b>{{name}}</b></p>`,
 guideBlock:`<section class="band guide" aria-label="Your guide"><blockquote class="reveal"><p>“{{line}}”</p><footer><b>{{name}}</b><span>{{role}}</span><small>{{traits}}</small></footer></blockquote></section>`,
 stages:`<section class="band steps steps--stages" aria-label="From script to final cut"><ol>{{items}}</ol></section>`,
 stage:`<li class="reveal" style="--stagger:{{stagger}}"><b aria-hidden="true">{{number}}</b><span>{{name}}</span><p>{{line}}</p></li>`,
 detailFocus:`<p>{{focus}}</p>`,

 /* Home: six service tiles with a looping host */
 homeService:`<a class="tile tile--{{shape}} reveal" href="{{href}}" style="--stagger:{{stagger}}"><span class="tile__art"{{clipAttrs}}>${art('(max-width:700px) 92vw, 40vw')}</span><strong>{{title}}</strong><span class="tile__line">{{tagline}}</span></a>`,

 /* Services: one large block per service */
 servicesCard:`<article class="offer offer--{{shape}} reveal" id="{{id}}" aria-labelledby="service-{{id}}"><a class="offer__art" href="{{href}}" tabindex="-1" aria-hidden="true"{{clipAttrs}}>${art('(max-width:900px) 92vw, 55vw')}</a><div class="offer__copy">{{guideLine}}<h2 id="service-{{id}}"><a href="{{href}}">{{title}}</a></h2><p>{{tagline}}</p><p class="offer__more">{{summary}}</p><ul>{{offerings}}</ul><a class="link" href="{{href}}">Explore {{title}}<i aria-hidden="true">→</i></a></div></article>`,
 servicesOffering:`<li>{{name}}</li>`,

 /* One piece of work, at its own proportions */
 folioCard:`<a class="folio-card" href="{{href}}"{{linkAttrs}} data-group="{{group}}"{{clipAttrs}}{{videoAttrs}} style="--ratio:{{ratio}}"><span class="folio-card-art">${art('(max-width:700px) 70vw, 34vw','{{thumbAttr}}')}{{videoBadge}}</span><span class="folio-card-copy"><strong>{{title}}</strong><span>{{category}}</span></span></a>`,
 folioChapter:`<section class="chapter" id="chapter-{{id}}" aria-labelledby="chapter-title-{{id}}"><div class="chapter__head reveal"><h2 id="chapter-title-{{id}}">{{title}}</h2><p>{{description}}</p><a class="link" href="/services/{{id}}">About this service<i aria-hidden="true">→</i></a></div><div class="rail" data-rail><div class="rail__track" tabindex="0" role="group" aria-label="{{label}} work">{{cards}}</div><div class="rail__nav"><button type="button" data-rail-step="-1" aria-label="Previous {{label}} work">←</button><button type="button" data-rail-step="1" aria-label="More {{label}} work">→</button></div></div></section>`,
 folioLedgerItem:`<li><a href="#chapter-{{id}}">{{label}}</a></li>`,

 /* One service's page */
 detailMain:`<section class="sd-hero sd-hero--{{shape}}" data-hero aria-labelledby="sd-title"><div class="sd-hero__copy"><nav class="crumbs" aria-label="Breadcrumb"><a href="/services">Services</a></nav><h1 id="sd-title">{{titleAccent}}</h1><p class="lead">{{tagline}}</p><p class="sd-summary">{{summary}}</p>{{guideLine}}<div class="actions"><a class="button" href="/lets-talk?service={{id}}">Start Your Project</a>{{workLink}}</div></div><div class="sd-hero__art"{{clipAttrs}}><img src="{{src}}" srcset="{{srcset}}" sizes="(max-width:900px) 92vw, 52vw" width="{{width}}" height="{{height}}" alt="" fetchpriority="high" decoding="async"></div></section>{{guideBlock}}<section class="band sd-list" aria-labelledby="sd-list-title"><div class="reveal"><h2 id="sd-list-title">What We <em>Do</em></h2>{{focus}}</div><ul>{{offerings}}</ul></section>{{stages}}{{work}}{{why}}<nav class="sd-all band" aria-label="All services"><a class="sd-next" href="{{nextHref}}"><span>Next service</span><strong>{{nextTitle}}</strong><i aria-hidden="true">→</i></a><p>{{allServices}}</p></nav>{{closing}}`,
 detailOffering:`<li class="reveal" style="--stagger:{{stagger}}"><strong>{{name}}</strong>{{line}}</li>`,
 detailOfferingLine:`<span>{{line}}</span>`,
 detailWork:`<section class="band sd-work" aria-labelledby="sd-work-title"><div class="band__head reveal"><h2 id="sd-work-title">The <em>Work</em></h2><a class="link" href="{{href}}">See it in the portfolio<i aria-hidden="true">→</i></a></div><div class="rail rail--wide" data-rail><div class="rail__track" tabindex="0" role="group" aria-label="{{title}} work">{{cards}}</div><div class="rail__nav"><button type="button" data-rail-step="-1" aria-label="Previous work">←</button><button type="button" data-rail-step="1" aria-label="More work">→</button></div></div></section>`,
 detailWorkLink:`<a class="button button--ghost" href="{{href}}">See the work</a>`,
 detailAllLink:`<a href="{{href}}"{{current}}>{{title}}</a>`
};
