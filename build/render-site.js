/* Builds every page: the shell (header, footer, sound, cookies) comes from
   src/site/shell.html, the words from src/site/content.json, the services and
   the work from their two lists. Writes dist/ (Vercel) and site/ (preview). */
const fs=require('fs'),path=require('path'),crypto=require('crypto');
const {minify}=require('terser');
const root=path.join(__dirname,'..');
const catalog=require('./catalog'),{esc,use,used,shot,siteAssets,read}=catalog;
const text=f=>fs.readFileSync(path.join(root,f),'utf8');
const hash=s=>crypto.createHash('sha256').update(s).digest('hex').slice(0,10);
const C=read('src/site/content.json'),contact=read('src/talk/contact-content.json'),privacy=read('src/privacy/content.json');
const {services,projects,posts}=catalog.resolve();

/* ---- pieces ---- */
const packs={site:Object.fromEntries(Object.entries(siteAssets).map(([k,v])=>[k,v.image])),home:read('src/home/assets.json'),services:read('src/services/assets.json'),portfolio:read('src/portfolio/assets.json'),about:read('src/about/assets.json'),contact:read('src/contact-assets.json')};
const pic=(place,key)=>{if(!packs[place][key])throw Error(`No picture ${place}/${key}`);return shot(packs[place][key],place);};
const image=(p,{cls='',sizes='100vw',alt='',first=false}={})=>`<img${cls?` class="${cls}"`:''} src="${p.src}" srcset="${p.srcset}" sizes="${sizes}" width="${p.width}" height="${p.height}" alt="${esc(alt)}" ${first?'fetchpriority="high"':'loading="lazy"'} decoding="async">`;
const title=(t,br=true)=>`${esc(t[0])}${br?'<br>':' '}<em>${esc(t[1])}</em>`;
const button=(label,href,ghost)=>`<a class="button${ghost?' button--ghost':''}" href="${href}">${esc(label)}</a>`;
const link=(label,href)=>`<a class="link" href="${href}">${esc(label)}<i aria-hidden="true">→</i></a>`;
const stats=list=>`<dl class="stats">${list.map(([n,l])=>`<div class="reveal"><dt>${esc(l)}</dt><dd data-count>${esc(n)}</dd></div>`).join('')}</dl>`;
const host=k=>siteAssets[k];
const work=id=>{const p=projects.find(x=>x.id===id);if(!p)throw Error('No work called '+id);return p;};

const closing=(c=C.closing,href='/lets-talk')=>`<section class="closing" data-warm data-scene aria-labelledby="closing-title"><div class="closing__room parallax" data-depth="0.07">${image(pic('home','sunset-room'))}</div><div class="closing__person parallax" data-depth="-0.03">${image(pic('home','closing-person'),{sizes:'(max-width:700px) 60vw, 30vw'})}</div><div class="closing__copy reveal"><h2 id="closing-title">${title(c.title)}</h2><p>${esc(c.line)}</p>${button(c.button,href)}</div></section>`;
const why=`<section class="band why" aria-labelledby="why-title"><h2 id="why-title" class="reveal">${title(C.services.why.title)}</h2><dl>${C.whyUs.map(([a,b],i)=>`<div class="reveal" style="--stagger:${i}"><dt>${esc(a)}</dt><dd>${esc(b)}</dd></div>`).join('')}</dl></section>`;
const rail=(cards,label)=>`<div class="rail rail--wide" data-rail><div class="rail__track" tabindex="0" role="group" aria-label="${esc(label)}">${cards}</div><div class="rail__nav"><button type="button" data-rail-step="-1" aria-label="Previous">←</button><button type="button" data-rail-step="1" aria-label="More">→</button></div></div>`;
/* The masked five at their desk: a silent loop over its own first frame. */
const teamFilm=(o={})=>`<div class="film" data-clip="${catalog.clipUrl(host('masked-five').clip)}">${image(pic('site','masked-five'),o)}</div>`;

/* A page's opening: a lit room, a figure standing in it, and the words. */
const scene=({id,room,figure,copy,cls=''})=>`<section class="scene ${cls}" data-hero data-scene aria-labelledby="${id}"><div class="scene__room parallax" data-depth="0.1">${room}</div>${figure}<canvas class="embers" aria-hidden="true"></canvas><div class="scene__copy">${copy}</div></section>`;
const person=(place,key,sizes)=>`<div class="scene__person parallax" data-depth="0.03"><div class="character-reveal">${image(pic(place,key),{sizes,first:true})}</div></div>`;
/* Two furnished sets, every piece placed on one stage so they keep together at any size. */
const prop=(place,key,name,depth,sizes='50vw',inner='')=>`<div class="prop prop--${name}${depth?' parallax':''}"${depth?` data-depth="${depth}"`:''}>${image(pic(place,key),{sizes,first:name==='person'})}${inner}</div>`;
const office=`<div class="stage" aria-hidden="true">${prop('services','plant','plant',.035,'18vw')}${prop('services','chair','chair',0,'(max-width:700px) 60vw, 31vw')}${prop('services','hero-person','person',.02,'(max-width:700px) 60vw, 30vw')}${prop('services','lamp','lamp',0,'12vw')}${prop('services','hero-desk','desk',-.018,'(max-width:700px) 90vw, 43vw')}${prop('services','foreground-table','table',0,'100vw')}</div>`;
const editRoom=`<div class="stage" aria-hidden="true">${prop('portfolio','workstation','workstation',.022,'(max-width:700px) 150vw, 76vw')}<p class="stage__wall">Brands<br>Films<br>People<br>Culture<br>&amp; beyond</p>${prop('portfolio','director','person',-.015,'(max-width:700px) 80vw, 39vw','<p class="stage__chair">Good<br>stories<br>build<br>brands</p>')}</div>`;
const heroCopy=(id,h,extra='')=>`<h1 id="${id}">${title(h.title)}</h1>${h.line?`<p class="lead">${esc(h.line)}</p>`:''}${extra}`;

/* A client's own logo on a plate; without a logo file, their name set in type. */
const brandMark=(c,alt='')=>{
  const logo=siteAssets['logo-'+(c[3]||c[2])];
  return logo?`<span class="plate">${image(shot(logo.image,'site'),{sizes:'(max-width:700px) 45vw, 260px',alt})}</span>`
    :`<span class="plate plate--name"${alt?'':' aria-hidden="true"'}>${esc(c[0])}</span>`;
};

/* The hosts by name: each one has a title and a line of their own. */
const hosts=read('src/services/content.json').services.items,guideOf=id=>hosts.find(s=>s.id===id).guide;
const lead=[...hosts.filter(s=>s.id==='ai-podcast-production'),...hosts.filter(s=>s.id!=='ai-podcast-production')];
const character=s=>{
  const h=host(s.host);
  return `<a class="character${s.host==='ai-podcast'?' character--left':''}" href="${s.id==='ai-podcast-production'?'/ai-podcast':'/services/'+s.id}"><span class="character__art" data-clip="${catalog.clipUrl(h.clip)}">${image(shot(h.image,'site'),{sizes:'(max-width:700px) 90vw, 40vw',alt:`${s.guide.name}, masked host for ${s.title}`})}</span><strong>${esc(s.guide.name)}</strong><b>${esc(s.guide.role)}</b><q>${esc(s.guide.line)}</q></a>`;
};
const points=list=>`<ul>${list.map((p,i)=>`<li class="reveal" style="--stagger:${i%3}">${esc(p)}</li>`).join('')}</ul>`;

/* ---- pages ---- */
const pages={},extraFiles={};

function home(){
  const h=C.home;
  const best=['pgl-batman','etnica-pink','etnica-veil','wadan','shyam-sang-holi','devi','sita-ram','falaknuma','etnica-plum','nirmooha'].map(work);
  const names=C.clients.items.map(c=>brandMark(c,c[0])).join('');
  pages.index={page:'home',path:'/',...h,main:`
<section class="film-hero" data-hero aria-labelledby="home-title"><div class="film-hero__film" data-clip="${catalog.clipUrl(host('hero').clip)}" data-clip-phone="${catalog.clipUrl(host('hero').phone)}">${image(pic('site','hero'),{first:true})}</div><div class="film-hero__copy"><h1 id="home-title">${title(h.hero.title)}</h1><p class="lead">${esc(h.hero.line)}</p><div class="actions">${button(h.hero.primary,'/portfolio')}${button(h.hero.secondary,'/lets-talk',true)}</div></div></section>
<section class="band intro" id="about" aria-labelledby="intro-title"><div class="intro__copy reveal"><h2 id="intro-title">${title(h.about.title)}</h2><p>${esc(h.about.body)}</p>${link(h.about.button,'/about')}</div><figure class="intro__art reveal">${teamFilm({sizes:'(max-width:900px) 92vw, 54vw',alt:'The masked INU Media team in the podcast studio'})}<figcaption><q>${esc(guideOf('ai-podcast-production').line)}</q><span>${esc(guideOf('ai-podcast-production').name)}</span></figcaption></figure></section>
<section class="band home-services" id="services" aria-labelledby="services-title"><div class="band__head reveal"><h2 id="services-title">${title(h.services.title,false)}</h2>${link(h.services.button,'/services')}</div><div class="tiles">${catalog.homeServices(services)}</div></section>
<section class="band characters" id="characters" aria-labelledby="characters-title"><div class="band__head reveal"><h2 id="characters-title">${title(h.characters.title)}</h2>${link(h.characters.button,'/ai-podcast')}</div>${rail(lead.map(character).join(''),'The characters of INU Media')}</section>
<section class="band frames" aria-labelledby="best-title"><div class="reel__copy reveal"><h2 id="best-title">${title(h.work.title)}</h2><div><p>${esc(h.work.line)}</p>${link(h.work.button,'/portfolio')}</div></div>${rail(best.map(catalog.card).join(''),'Selected work')}</section>
<section class="band trust" id="clients" aria-labelledby="trust-title"><div class="trust__copy reveal"><h2 id="trust-title">${title(h.brands.title)}</h2><div><p>${esc(h.brands.line)}</p>${link(h.brands.button,'/clients')}</div></div><div class="marquee"><div class="marquee__row">${names}</div><div class="marquee__row" aria-hidden="true">${names}</div></div></section>
<section class="band band--tight" aria-label="INU Media in numbers">${stats(C.stats)}</section>
${closing()}`};
}

function about(){
  const a=C.about;
  const figure=person('home','hero-person','(max-width:700px) 80vw, 42vw')+`<div class="scene__desk parallax" data-depth="-0.02">${image(pic('home','hero-desk'),{first:true})}</div>`;
  pages.about={page:'about',path:'/about',...a,main:`
${scene({id:'about-title',cls:'scene--desk',room:image(pic('home','hero-room'),{first:true}),figure,copy:heroCopy('about-title',a.hero)})}
<section class="band vision" aria-label="Our vision"><p class="vision__big reveal">${esc(a.vision[0])}</p><p class="reveal">${esc(a.vision[1])}</p></section>
<section class="band philosophy" aria-labelledby="philosophy-title"><div class="philosophy__copy reveal"><h2 id="philosophy-title">${title(a.philosophy.title)}</h2><p>${esc(a.philosophy.line)}</p></div><ul>${a.philosophy.pillars.map((p,i)=>`<li class="reveal" style="--stagger:${i}">${esc(p)}</li>`).join('')}</ul></section>
<section class="band masked" aria-labelledby="masked-title"><div class="band__head reveal"><h2 id="masked-title">${title(a.masked.title,false)}</h2><p>${esc(a.masked.line)}</p></div><figure class="reveal">${teamFilm({alt:'Five masked figures in dark suits around a podcast desk'})}</figure><ol>${a.masked.items.map(([n,w,l],i)=>`<li class="reveal" style="--stagger:${i}"><h3>${esc(n)}</h3><b>${esc(w)}</b><p>${esc(l)}</p></li>`).join('')}</ol></section>
<section class="band apart" aria-labelledby="apart-title"><h2 id="apart-title" class="reveal">${title(a.apart.title)}</h2><ul>${a.apart.items.map((p,i)=>`<li class="reveal" style="--stagger:${i%3}">${esc(p)}</li>`).join('')}</ul></section>
<section class="band apart apart--why" aria-labelledby="why-inu-title"><div class="reveal"><h2 id="why-inu-title">${title(a.why.title)}</h2><p>${esc(a.why.line)}</p></div>${points(a.why.items)}</section>
<section class="band team" aria-labelledby="team-title"><figure class="reveal">${image(pic('site','masked-three'),{sizes:'(max-width:900px) 92vw, 46vw',alt:'Three masked members of the INU Media team'})}</figure><div class="reveal"><h2 id="team-title">${title(a.team.title,false)}</h2><p class="team__lead">${esc(a.team.lead)}</p><p>${esc(a.team.line)}</p><div class="founder">${image(pic('about','filmframe'),{sizes:'150px',alt:'Sahil Kohli with his camera at sunset'})}<p><strong>${esc(a.team.founder)}</strong>${esc(a.team.role)}</p></div></div></section>
<section class="band band--tight" aria-label="INU Media in numbers">${stats(C.stats)}</section>
${closing()}`};
}

/* For search engines: the tagline and as many whole sentences as fit. */
const summaryLine=s=>`${s.tagline} ${s.summary}`.match(/[^.!?]+[.!?]*\s*/g).reduce((out,x)=>(out+x).trim().length<=175?out+x:out,'').trim();
function servicePages(){
  const s=C.services;
  pages.services={page:'services',path:'/services',...s,main:`
${scene({id:'services-title',cls:'scene--set scene--office',room:image(pic('services','hero-room'),{first:true}),figure:office,copy:heroCopy('services-title',s.hero)})}
<section class="band band--tight statement" aria-label="What we are"><p class="vision__big reveal">${esc(s.intro)}</p></section>
<section class="band offers" aria-label="All services">${catalog.servicesCards(services)}</section>
<section class="band more" aria-labelledby="more-title"><h2 id="more-title" class="reveal">${title(s.more.title)}</h2><div>${s.more.items.map(([n,l,u],i)=>`<a class="reveal" style="--stagger:${i}" href="${u}"><strong>${esc(n)}</strong><span>${esc(l)}</span><i aria-hidden="true">→</i></a>`).join('')}</div></section>
<section class="band apart" aria-labelledby="choose-title"><h2 id="choose-title" class="reveal">${title(s.choose.title)}</h2>${points(s.choose.items)}</section>
${why}
${closing()}`};
  for(const item of services)pages['services/'+item.id]={page:'service',path:'/services/'+item.id,title:`${item.title} | INU Media`,
    description:summaryLine(item),
    main:catalog.detailMain(item,services,projects,{why,closing:closing()})};
}

function portfolio(){
  const p=C.portfolio,folio=catalog.folio(projects,services);
  pages.portfolio={page:'portfolio',path:'/portfolio',...p,main:`
${scene({id:'portfolio-title',cls:'scene--set scene--director',room:image(pic('portfolio','hero-room'),{first:true}),figure:editRoom,copy:heroCopy('portfolio-title',p.hero)})}
<nav class="ledger" aria-label="Work by service"><ul>${folio.ledger}</ul></nav>
<div class="chapters">${folio.chapters}</div>
<section class="band band--tight" aria-label="INU Media in numbers">${stats(C.stats)}</section>
${closing()}`};
}

function gallery(){
  const g=C.gallery;
  const wall=(part,id)=>{
    const all=[...projects,...posts],groups=part.groups.filter(([k])=>all.some(p=>p.group===k)),who=guideOf(part.guide);
    const items=all.filter(p=>groups.some(([k])=>k===p.group));
    const filters=groups.map(([k,l])=>`<button type="button" aria-pressed="false" data-filter="${k}">${esc(l)}</button>`).join('');
    return `<section class="band wall" id="${id}" data-wall aria-labelledby="${id}-title"><div class="band__head reveal"><h2 id="${id}-title">${title(part.title,false)}</h2><figure class="says"><q>${esc(who.line)}</q><figcaption>${esc(who.name)}, ${esc(who.role)}</figcaption></figure></div><div class="filters" role="group" aria-label="Show"><button type="button" aria-pressed="true" data-filter="">All</button>${filters}</div><div class="wall__grid">${catalog.region('gallery-'+id,items.map(catalog.card).join(''))}</div><div class="wall__more"><button type="button" class="button button--ghost" data-more hidden>Show more</button><a class="link" href="${g.instagram.href}" target="_blank" rel="noopener">${esc(g.instagram.label)}<i aria-hidden="true">↗</i></a></div></section>`;
  };
  const row=['etnica-veil','pgl-batman','sita-ram','falaknuma','buddha','wadan','gustaakhiyan','etnica-arches','shyam-sang-holi','devi'].map(id=>image(work(id).image,{sizes:'30vw',first:true})).join('');
  pages.gallery={page:'gallery',path:'/gallery',...g,main:`
<section class="strip-hero" data-hero aria-labelledby="gallery-title"><div class="strip-hero__copy">${heroCopy('gallery-title',g.hero)}</div><div class="marquee marquee--film" aria-hidden="true"><div class="marquee__row">${row}</div><div class="marquee__row">${row}</div></div></section>
${wall(g.video,'videos')}
${wall(g.design,'designs')}
${closing()}`};
}

function clients(){
  const c=C.clients,isSite=p=>p.tags.includes('website-development')&&!p.id.endsWith('-m');
  const sites=projects.filter(isSite);
  const entry=(x,i)=>{
    const href=x[2]?`https://www.instagram.com/${x[2]}/`:sites.find(p=>p.title.startsWith(x[0]))?.href;
    const inner=`${brandMark(x)}<strong>${esc(x[0])}</strong><span>${esc(x[1])}</span>`;
    return `<li class="reveal" style="--stagger:${i%3}">${href?`<a href="${href}" target="_blank" rel="noopener">${inner}</a>`:`<div>${inner}</div>`}</li>`;
  };
  pages.clients={page:'clients',path:'/clients',...c,main:`
${scene({id:'clients-title',cls:'scene--wide scene--city',room:image(pic('services','closing-room'),{first:true}),figure:person('services','closing-person','(max-width:700px) 60vw, 34vw'),copy:heroCopy('clients-title',c.hero)})}
<section class="band" aria-label="Clients"><ul class="roster">${c.items.map(entry).join('')}<li class="roster__say reveal"><p>${esc(c.growing.join(' '))}</p></li></ul></section>
<section class="band band--tight" aria-label="In numbers">${stats(c.stats)}</section>
<section class="band" aria-labelledby="sites-title"><div class="band__head reveal"><h2 id="sites-title">${title(c.sites.title,false)}</h2>${link('Website Development','/services/website-development')}</div><div class="sites">${sites.map(catalog.card).join('')}</div></section>
${closing()}`};
}

function podcast(){
  const p=C.podcast,start='/lets-talk?service=ai-podcast-production',ai=services.find(s=>s.id==='ai-podcast-production');
  const episode=s=>{
    const h=host(s.host),i=shot(h.image,'site');
    return `<a class="folio-card" href="/services/${s.id}" data-view data-title="${esc(s.guide.name)}" data-line="${esc(s.title)}. ${esc(s.tagline)}" data-full="${i.full}" data-group="ai" data-clip="${catalog.clipUrl(h.clip)}" data-episode="${catalog.clipUrl(h.episode)}" style="--ratio:${(i.width/i.height).toFixed(4)}"><span class="folio-card-art">${image(i,{sizes:'(max-width:700px) 92vw, 40vw',alt:`Masked AI host presenting ${s.title}`})}${catalog.T.videoBadge}</span><span class="folio-card-copy"><strong>${esc(s.guide.name)}</strong><b>${esc(s.guide.role)}, ${esc(s.title)}</b><span>${esc(s.guide.series)}. ${esc(s.guide.traits)}.</span></span></a>`;
  };
  pages['ai-podcast']={page:'podcast',path:'/ai-podcast',...p,main:`
<section class="studio-hero" data-hero data-scene aria-labelledby="podcast-title"><div class="studio-hero__art parallax" data-depth="0.08" data-clip="${catalog.clipUrl(host('masked-five').clip)}">${image(pic('site','masked-five'),{first:true,alt:'Five masked hosts in the INU Media podcast studio'})}</div><div class="studio-hero__copy">${heroCopy('podcast-title',p.hero,`<div class="actions">${button(p.hero.button,start)}<a class="button button--ghost" href="#episodes">Watch the hosts</a></div>`)}</div></section>
<section class="band episodes" id="episodes" aria-labelledby="episodes-title"><div class="band__head reveal"><h2 id="episodes-title">${title(p.episodes.title,false)}</h2><p>${esc(p.episodes.line)}</p></div><div class="wall__grid">${lead.map(episode).join('')}</div></section>
<section class="band steps" aria-labelledby="steps-title"><h2 id="steps-title" class="reveal">${title(p.steps.title,false)}</h2><ol>${p.steps.items.map((t,i)=>`<li class="reveal" style="--stagger:${i%3}"><b aria-hidden="true">${i+1}</b><span>${esc(t)}</span></li>`).join('')}</ol></section>
<section class="band philosophy" aria-labelledby="get-title"><div class="philosophy__copy reveal"><h2 id="get-title">${title(p.includes.title)}</h2><p>${esc(ai.tagline)}</p></div><ul>${ai.offerings.map((o,i)=>`<li class="reveal" style="--stagger:${i%4}">${esc(o.name)}${o.line?`<small>${esc(o.line)}</small>`:''}</li>`).join('')}</ul></section>
${closing(p.closing,start)}`};
}

const fillFields=(file,fields)=>text(file).replace(/\{\{(\w+)\}\}/g,(_,f)=>{if(!(f in fields))throw Error(`${file}: missing field ${f}`);return fields[f];});

function contactPage(){
  const k=contact.contact,c=C.contact,mapStyle=text('src/talk/map-style.json'),mapFile=`map-style.${hash(mapStyle)}.json`;
  extraFiles[mapFile]=mapStyle;
  const main=fillFields('src/talk/contact-template.html',{
    title:title(c.hero.title),line:esc(c.hero.line),invite:esc(c.invite),room:image(pic('home','hero-room'),{first:true}),
    email:esc(k.email),phones:k.phones.map(p=>`<a href="${p.href}">${esc(p.label)}</a>`).join(''),address:k.address.map(esc).join('<br>'),instagram:esc(k.instagram),
    mapUrl:'https://www.google.com/maps/search/?api=1&amp;query='+encodeURIComponent(k.mapQuery),mapLat:String(k.mapLat),mapLng:String(k.mapLng),mapStyle:'/'+mapFile,
    dialOptions:contact.dialCodes.map(d=>`<option value="${esc(d.code)}">${esc(d.label)}</option>`).join(''),
    serviceOptions:catalog.region('service-options',services.map(s=>`<option data-id="${s.id}">${esc(s.title)}</option>`).join('')),
    faqs:contact.faqs.map(f=>`<details class="reveal"><summary>${esc(f.question)}<i aria-hidden="true">+</i></summary><p>${esc(f.answer)}</p></details>`).join('')
  });
  const runtime={message:{sending:'Sending…',success:'Thank you. Our team will get back to you within 24 hours.',failure:'Your message couldn’t be sent. Email us directly at'},endpoint:'/api/contact',fallbackEmail:k.email,deliveryMode:contact.deliveryMode};
  pages['lets-talk']=pages.contact={page:'contact',path:'/lets-talk',...c,main,css:['/vendor/maplibre-gl.css'],js:['contact.js'],
    extra:`<script type="application/json" id="page-content">${JSON.stringify(runtime).replace(/</g,'\\u003c')}</script>`};
}

function privacyPage(){
  const p=privacy,allowed=/^(?:[^<>]|<\/?strong>|<a href="(?:mailto:|\/)[^"]*">|<\/a>)*$/;
  const rich=v=>{if(!allowed.test(v))throw Error(`Unsafe markup in privacy copy: ${v.slice(0,60)}`);return v;};
  const main=fillFields('src/privacy/template.html',{
    heroHeading:p.hero.heading.map(esc).join(' '),heroAccent:esc(p.hero.accent),heroDescription:esc(p.hero.description),heroUpdated:esc(p.hero.updated),
    index:p.sections.map(s=>`<a href="#${esc(s.id)}" data-legal-link="${esc(s.id)}">${esc(s.title)}</a>`).join(''),
    articles:p.sections.map(s=>`<article id="${esc(s.id)}"><h2>${esc(s.title)}</h2>${s.body.map(l=>`<p>${rich(l)}</p>`).join('')}</article>`).join(''),
    closingHeading:p.closing.heading.map(esc).join(' '),closingDescription:esc(p.closing.description),closingButton:esc(p.closing.button)
  });
  pages.privacy={page:'privacy',path:'/privacy',title:p.brand.title,description:p.brand.description,js:['privacy.js'],main};
}

[home,about,servicePages,portfolio,gallery,clients,podcast,contactPage,privacyPage].forEach(f=>f());

/* ---- the shell around them ---- */
const shell=text('src/site/shell.html'),partial=n=>text(`src/home/partials/${n}.html`).trim();
const icon=n=>`<svg aria-hidden="true"><use href="#icon-${n}"></use></svg>`,k=contact.contact;
const logo=`<img src="/home-assets/inu-logo-180.webp" srcset="/home-assets/inu-logo-180.webp 180w, /home-assets/inu-logo-360.webp 360w" sizes="96px" width="180" height="106" alt="INU Media" loading="lazy" decoding="async">`;
const footer=`<footer class="footer"><div class="footer__top"><div class="footer__brand"><a href="/" aria-label="INU Media home">${logo}</a><p>${esc(C.footer.line)}</p><div class="socials">${C.footer.socials.map(s=>`<a href="${esc(s.href)}" data-social="${esc(s.icon)}" aria-label="${esc(s.label)}" target="_blank" rel="noopener noreferrer">${icon(s.icon)}</a>`).join('')}</div></div><nav aria-label="Pages"><b>Pages</b>${C.navigation.slice(1).map(n=>`<a href="${n.href}">${esc(n.label)}</a>`).join('')}</nav><nav class="footer__services" aria-label="Services"><b>Services</b><div>${catalog.region('footer-services',services.map(s=>`<a href="/services/${s.id}">${esc(s.title)}</a>`).join(''))}</div></nav><address><b>Contact</b><a href="mailto:${esc(k.email)}">${esc(k.email)}</a>${k.phones.map(p=>`<a href="${p.href}">${esc(p.label)}</a>`).join('')}<span>${k.address.map(esc).join('<br>')}</span></address></div><div class="footer__legal"><span>© 2026 INU Media</span>${partial('footer-legal')}</div></footer>`;

(async()=>{
  const pack=async(...files)=>(await minify(files.map(text).join('\n;'),{compress:true,mangle:true})).code;
  const scripts={
    'site.js':await pack('src/site/shell.js','src/site/atmosphere.js','src/home/video.js','src/site/pages.js'),
    'contact.js':await pack('src/talk/form.js'),'privacy.js':await pack('src/privacy/experience.js')};
  const named0={};
  for(const f of ['playfair.woff2','playfair-italic.woff2'])named0['/site-assets/'+f]=use('src/site/fonts/'+f,'site-assets');
  for(const f of ['archivo.woff2','favicon-96.png','inu-logo-180.webp','inu-logo-360.webp'])named0['/home-assets/'+f]=use('src/home/assets/'+f,'home-assets');
  const named=s=>Object.entries(named0).reduce((t,[a,b])=>t.split(a).join(b),s);
  const styles=named(['src/site/base.css','src/site/atmosphere.css','src/home/video.css','src/site/pages.css'].map(text).join('\n'));
  const sound=hash(fs.readFileSync(path.join(root,'src/home/media/score.mp3')));
  const content=JSON.stringify({talk:C.talk,music:C.music,navigation:C.navigation}).replace(/</g,'\\u003c');
  const draw=p=>{
    const at=n=>n.href===p.path||(n.href==='/services'&&p.page==='service')?' aria-current="page"':'';
    const links=list=>list.map(n=>`<a href="${n.href}"${at(n)}>${esc(n.label)}</a>`).join('');
    const vars={title:esc(p.title),description:esc(p.description),page:p.page,main:p.main,extra:p.extra||'',content,footer,atmosphere:partial('field'),consent:partial('consent'),sound:C.music.on?partial('sound'):'',
      nav:links(C.navigation),mobileNav:links([...C.navigation,C.talk]),talkCurrent:p.page==='contact'?' aria-current="page"':'',
      css:(p.css||[]).map(h=>`<link rel="stylesheet" href="${h}">`).join(''),js:(p.js||[]).map(f=>`<script src="/${f}?v=${hash(scripts[f])}" defer></script>`).join('')};
    return named(shell.replace(/\{\{(\w+)\}\}/g,(_,f)=>{if(!(f in vars))throw Error('Unresolved shell field '+f);return vars[f];}))
      .replace('/site.css"',`/site.css?v=${hash(styles)}"`).replace('/site.js"',`/site.js?v=${hash(scripts['site.js'])}"`)
      .replace(/"\/media\/([\w-]+\.(?:mp3|webm))"/g,`"/media/$1?v=${sound}"`);
  };
  const html=Object.fromEntries(Object.entries(pages).map(([n,p])=>[n,draw(p)]));
  /* What the WordPress plugin, and later the dashboard, draw saved lists with. */
  const payload={note:'Generated by build/render-site.js.',templates:catalog.T,services,projects,posts,gallery:{videos:C.gallery.video.groups.map(g=>g[0]),designs:C.gallery.design.groups.map(g=>g[0])},clients:C.clients.items.map(c=>c[0]),notClients:projects.filter(p=>/INU Media|^The rebrand|AI podcast|Studio shoot|Short-format/.test(p.category)).map(p=>p.title),closing:closing(),why,
    detailShell:draw({page:'service',path:'/services/x',title:'{{pageTitle}}',description:'{{pageDescription}}',main:'{{main}}'})};
  for(const dir of ['dist','site']){
    const dest=path.join(root,dir);fs.rmSync(dest,{recursive:true,force:true});
    const write=(f,b)=>{const to=path.join(dest,f);fs.mkdirSync(path.dirname(to),{recursive:true});fs.writeFileSync(to,b);};
    const copy=(from,f)=>{const to=path.join(dest,f);fs.mkdirSync(path.dirname(to),{recursive:true});fs.copyFileSync(from,to);};
    for(const [n,h] of Object.entries(html))write(n+'.html',h);
    for(const [f,b] of Object.entries({...scripts,...extraFiles,'site.css':styles,'catalog.json':JSON.stringify(payload)}))write(f,b);
    for(const [url,abs] of used)copy(abs,url);
    copy(path.join(root,'src/home/favicon.svg'),'favicon.svg');
    fs.cpSync(path.join(root,'src/home/media'),path.join(dest,'media'),{recursive:true});
    copy(path.join(root,'node_modules/lenis/dist/lenis.min.js'),'vendor/lenis.min.js');
    /* MapLibre's three files find each other by name, so they stay together. */
    for(const f of ['maplibre-gl.mjs','maplibre-gl-shared.mjs','maplibre-gl-worker.mjs','maplibre-gl.css'])copy(path.join(root,'node_modules/maplibre-gl/dist',f),'vendor/'+f);
  }
  console.log(`Built ${Object.keys(html).length} pages, ${projects.length} pieces of work, ${posts.length} more posts in the gallery, ${used.size} files.`);
})().catch(e=>{console.error(e);process.exit(1);});
