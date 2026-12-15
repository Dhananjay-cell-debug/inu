/* Draws the services list and the portfolio list.

   Used twice with the same markup: by the build (build/*.js) with the lists in
   src/, and by the live site (lib/render.js) with whatever was saved in the
   dashboard. No file access here, so both can load it.

   Placeholder values are always HTML-safe already: text goes through esc(),
   markup is built from templates. */
const T=require('./templates');

const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fill=(tpl,vars)=>tpl.replace(/\{\{(\w+)\}\}/g,(_,k)=>{if(!(k in vars))throw Error(`Catalog template field ${k} missing`);return vars[k];});
const pad=n=>String(n).padStart(2,'0');
const slug=v=>String(v??'').normalize('NFKD').replace(/[̀-ͯ]/g,'').toLowerCase().replace(/&/g,' ').replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'').slice(0,60);

// The last line of a title is set in orange italic: "Production <em>&amp; VFX</em>".
const titleAccent=(t,split)=>{const p=split?.length?split:splitTitle(t);return p.length<2?esc(t):`${esc(p[0])} <em>${esc(p[1])}</em>`;};

/* ---- pictures and videos ---- */

/** The 11-character id from any watch / youtu.be / shorts / embed / live link, or ''. */
function youtubeId(v){
 const t=String(v??'').trim();
 if(/^[\w-]{11}$/.test(t))return t;
 const m=t.match(/(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:watch\?(?:[^#]*&)?v=|embed\/|shorts\/|live\/|v\/))([\w-]{11})/i);
 return m?m[1]:'';
}
const BLANK='data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
/* An uploaded picture wins; then the YouTube thumbnail; then the build's own. */
function picture(item,which='image'){
 if(item.upload?.src)return item.upload;
 const yt=youtubeId(item.video);
 if(yt){const src=`https://i.ytimg.com/vi/${yt}/maxresdefault.jpg`;return {src,full:src,srcset:`${src} 1280w`,width:1280,height:720};}
 const pic=item[which]||item.image;
 return pic?.src?pic:{src:BLANK,full:BLANK,srcset:`${BLANK} 1w`,width:16,height:9};
}
const ratioOf=i=>(i.width/i.height||1.5).toFixed(4);
const img=(i,alt='')=>({src:esc(i.src),full:esc(i.full||i.src),srcset:esc(i.srcset||`${i.src} ${i.width}w`),width:String(i.width),height:String(i.height),ratio:ratioOf(i),alt:esc(alt)});
const clipAttrs=clip=>clip?` data-clip="${esc(clip)}"`:'';
const shapeOf=s=>s.shape||(picture(s).width<picture(s).height?'tall':'wide');
function videoVars(p){
 const id=youtubeId(p.video);
 return id?{videoAttrs:` data-video="${id}" data-video-title="${esc(p.title)}"`,videoBadge:T.videoBadge,thumbAttr:` data-yt="${id}"`}
  :{videoAttrs:'',videoBadge:p.clip||p.film?T.videoBadge:'',thumbAttr:''};
}
function card(p){
 const yt=youtubeId(p.video),href=yt?`https://www.youtube.com/watch?v=${yt}`:p.href||'/lets-talk',pic=picture(p);
 return fill(T.folioCard,{...img(pic,p.title+(p.category?', '+p.category:'')),...videoVars(p),clipAttrs:clipAttrs(p.clip),href:esc(href),linkAttrs:/^https?:/.test(href)?' target="_blank" rel="noopener"':'',group:esc(p.group||''),title:esc(p.title),category:esc(p.category)});
}

/* ---- chapters: the Portfolio page is grouped by service ---- */

const otherTag=p=>{const o=String(p.other??'').trim();return o?'other-'+(slug(o)||'other'):'';};
const tagsOf=p=>{const o=otherTag(p);return o?[...(p.tags||[]),o]:p.tags||[];};
function splitTitle(t){
 t=String(t).trim();const m=t.match(/^(.+?) (&|and) (.+)$/i);
 if(m)return [m[1],(m[2].toLowerCase()==='and'?'and':'&')+' '+m[3]];
 const w=t.split(/\s+/);if(w.length<3)return [t];
 const h=Math.ceil(w.length/2);return [w.slice(0,h).join(' '),w.slice(h).join(' ')];
}
const chapterOf=s=>{const f=s.folio||{};return {id:s.id,label:s.title,short:f.short||s.title,title:f.title?.length?f.title:splitTitle(s.title),tags:[s.id],description:f.description??s.tagline??'',order:f.order||99};};
function chaptersOf(services,projects){
 const out=services.map(chapterOf).filter(c=>projects.some(p=>tagsOf(p).includes(c.id))).sort((a,b)=>a.order-b.order);
 const seen=new Set();
 for(const p of projects){const tag=otherTag(p);if(!tag||seen.has(tag))continue;seen.add(tag);const name=String(p.other).trim();
  out.push({id:tag,label:name,short:name,title:splitTitle(name),tags:[tag],description:`Selected ${name} work.`});}
 return out;
}
const inChapter=(p,c)=>tagsOf(p).some(t=>c.tags.includes(t));

/* ---- the host who presents a service ---- */

const guideLine=s=>s.guide?.name?fill(T.guideLine,{name:esc(s.guide.name)}):'';
const guideBlock=s=>s.guide?.line?fill(T.guideBlock,{name:esc(s.guide.name),role:esc(s.guide.role),line:esc(s.guide.line),traits:esc(s.guide.traits)}):'';
const stages=s=>s.stages?.length?fill(T.stages,{items:s.stages.map(([name,line],i)=>fill(T.stage,{stagger:String(i),number:String(i+1),name:esc(name),line:esc(line)})).join('')}):'';

/* ---- the lists ---- */

// Every list is wrapped in a named marker; the live site replaces between them.
const region=(name,html)=>`<!--catalog:${name}-->${html}<!--/catalog:${name}-->`;
const setRegion=(page,name,html)=>{const a=`<!--catalog:${name}-->`,b=`<!--/catalog:${name}-->`,i=page.indexOf(a),j=page.indexOf(b);return i<0||j<0?page:page.slice(0,i+a.length)+html+page.slice(j);};

const homeServices=list=>region('home-services',list.filter(s=>s.home).sort((a,b)=>(a.homeOrder||99)-(b.homeOrder||99)).map((s,i)=>fill(T.homeService,{...img(picture(s)),shape:shapeOf(s),clipAttrs:clipAttrs(s.clip),href:`/services/${esc(s.id)}`,stagger:String(i%3),title:esc(s.homeTitle||s.title),tagline:esc(s.homeLine||s.tagline)})).join(''));
const servicesCards=list=>region('services-cards',list.map(s=>fill(T.servicesCard,{...img(picture(s)),shape:shapeOf(s),clipAttrs:clipAttrs(s.clip),id:esc(s.id),title:esc(s.title),tagline:esc(s.tagline),summary:esc(s.summary),guideLine:guideLine(s),href:`/services/${esc(s.id)}`,offerings:s.offerings.map(o=>fill(T.servicesOffering,{name:esc(o.name)})).join('')})).join(''));

/* Work made mainly for this service first, then the work it shares with another. */
const leading=(list,id)=>[...list.filter(p=>tagsOf(p)[0]===id),...list.filter(p=>tagsOf(p)[0]!==id)];

function folio(projects,services){
 const live=chaptersOf(services,projects);
 return {
  chapters:region('folio-chapters',live.map(c=>fill(T.folioChapter,{id:esc(c.id),title:c.title.length>1?`${esc(c.title[0])} <em>${esc(c.title.slice(1).join(' '))}</em>`:esc(c.title[0]),description:esc(c.description),label:esc(c.label),cards:leading(projects.filter(p=>inChapter(p,c)),c.id).map(card).join('')})).join('')),
  ledger:region('folio-ledger',live.map(c=>fill(T.folioLedgerItem,{id:esc(c.id),label:esc(c.short)})).join('')),
  count:live.length};
}

/* ---- one service's page ---- */

const workFor=(s,projects)=>projects.filter(p=>{const t=tagsOf(p);return t.includes(s.id)||t.some(x=>(s.work||[]).includes(x));});

function detailMain(s,list,projects,{closing='',why=''}={}){
 const i=list.indexOf(s),next=list[(i+1)%list.length],work=workFor(s,projects),href=`/portfolio#chapter-${esc(s.id)}`;
 return fill(T.detailMain,{...img(picture(s)),id:esc(s.id),shape:shapeOf(s),clipAttrs:clipAttrs(s.clip),titleAccent:titleAccent(s.title,s.folio?.title),tagline:esc(s.tagline),summary:esc(s.summary),guideLine:guideLine(s),guideBlock:guideBlock(s),stages:stages(s),focus:s.focus?fill(T.detailFocus,{focus:esc(s.focus)}):'',
  workLink:work.length?fill(T.detailWorkLink,{href}):'',
  offerings:s.offerings.map((o,n)=>fill(T.detailOffering,{stagger:String(n%4),name:esc(o.name),line:o.line?fill(T.detailOfferingLine,{line:esc(o.line)}):''})).join(''),
  work:work.length?fill(T.detailWork,{href,title:esc(s.title),cards:leading(work,s.id).map(card).join('')}):'',
  nextHref:`/services/${esc(next.id)}`,nextTitle:esc(next.title),
  allServices:list.map(x=>fill(T.detailAllLink,{href:`/services/${esc(x.id)}`,current:x===s?' aria-current="page"':'',title:esc(x.title)})).join(''),why,closing});
}

/* A page that lives one level down (/services/web-tech) cannot use relative
   paths (`home.css`, `services-assets/...`). Make every local reference
   root-relative. (A <base> would break the SVG <use href="#icon-..."> sprites.) */
function rootRelative(html){
 const local=u=>!/^(\/|#|[a-z][a-z0-9+.-]*:)/i.test(u)&&u!=='';
 html=html.replace(/\s(src|href|data-src|data-sound-src|poster|data-clip|data-full|data-episode)="([^"]*)"/g,(m,a,u)=>local(u)?` ${a}="/${u}"`:m);
 html=html.replace(/\ssrcset="([^"]*)"/g,(m,set)=>/^\s*data:/.test(set)?m:` srcset="${set.split(',').map(p=>{const t=p.trim();return local(t)?'/'+t:t;}).join(', ')}"`);
 return html.replace(/url\((['"]?)(?!\/|#|data:|https?:)([^)'"]+)\1\)/g,'url($1/$2$1)');
}

module.exports={T,esc,fill,pad,slug,youtubeId,picture,tagsOf,chaptersOf,splitTitle,region,setRegion,homeServices,servicesCards,folio,card,detailMain,workFor,rootRelative,titleAccent};
