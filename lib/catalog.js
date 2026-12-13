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

// "Web & tech solutions" -> "Web<br>& tech solutions" for the two-line cards.
const titleLines=t=>esc(t).replace(/ &amp; /,'<br>&amp; ');
// Last word in the orange brush: "Web &amp; tech <em>solutions</em>".
const titleAccent=t=>{const w=String(t).trim().split(/\s+/);if(w.length<2)return esc(t);const last=w.pop();return `${esc(w.join(' '))} <em>${esc(last)}</em>`;};
const firstPart=c=>String(c??'').split(' · ')[0];
const words=['Zero','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve'];
const countWord=n=>words[n]||String(n);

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
const img=(i,alt='')=>({src:esc(i.src),srcset:esc(i.srcset||`${i.src} ${i.width}w`),width:String(i.width),height:String(i.height),alt:esc(alt)});
function videoVars(p,link=false){
 const id=youtubeId(p.video);
 if(!id)return {videoAttrs:'',videoBadge:'',thumbAttr:'',viewLabel:'View project ↗'};
 return {videoAttrs:` data-video="${id}" data-video-title="${esc(p.title)}"${link?' target="_blank" rel="noopener"':''}`,videoBadge:T.videoBadge,thumbAttr:` data-yt="${id}"`,viewLabel:'Watch film ↗'};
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
const chapterOf=s=>{const f=s.folio||{};return {id:s.id,label:s.title,short:f.short||s.title,title:f.title?.length?f.title:splitTitle(s.title),tags:[s.id],description:f.description??s.tagline??'',meta:f.meta||(s.offerings||[]).map(o=>o.name).join(' · ').toUpperCase()};};
function chaptersOf(services,projects){
 const out=services.map(chapterOf).filter(c=>projects.some(p=>tagsOf(p).includes(c.id)));
 const seen=new Set();
 for(const p of projects){const tag=otherTag(p);if(!tag||seen.has(tag))continue;seen.add(tag);const name=String(p.other).trim();
  out.push({id:tag,label:name,short:name,title:splitTitle(name),tags:[tag],description:`Selected ${name} work.`,meta:name.toUpperCase()});}
 return out;
}
const inChapter=(p,c)=>tagsOf(p).some(t=>c.tags.includes(t));

/* ---- the lists ---- */

// Every list is wrapped in a named marker; the live site replaces between them.
const region=(name,html)=>`<!--catalog:${name}-->${html}<!--/catalog:${name}-->`;
const setRegion=(page,name,html)=>{const a=`<!--catalog:${name}-->`,b=`<!--/catalog:${name}-->`,i=page.indexOf(a),j=page.indexOf(b);return i<0||j<0?page:page.slice(0,i+a.length)+html+page.slice(j);};

const homeServices=list=>region('home-services',list.filter(s=>s.home).map((s,i)=>fill(T.homeService,{...img(picture(s,'homeImage')),href:`/services/${esc(s.id)}`,stagger:String(i%3),number:pad(i+1),title:titleLines(s.title),tagline:esc(s.tagline)})).join(''));
const homeWorkItems=projects=>projects.filter(p=>p.home);
const homeWork=projects=>region('home-work',homeWorkItems(projects).map((p,i)=>fill(T.homeWork,{...img(picture(p,'homeImage'),p.title),...videoVars(p),index:String(i),title:esc(p.title),category:esc(firstPart(p.category))})).join(''));
const servicesCards=list=>region('services-cards',list.map((s,i)=>fill(T.servicesCard,{...img(picture(s)),id:esc(s.id),stagger:String(i%4),index:String(i),number:pad(i+1),title:esc(s.title),tagline:esc(s.tagline),href:`/services/${esc(s.id)}`,offerings:s.offerings.map(o=>fill(T.servicesOffering,{name:esc(o.name)})).join('')})).join(''));

function folio(projects,services,brands,talkHref='/lets-talk'){
 const live=chaptersOf(services,projects);
 const chapterHtml=live.map((c,i)=>{
  const members=projects.filter(p=>inChapter(p,c));
  const cards=members.map((p,n)=>{const yt=youtubeId(p.video);return fill(T.folioCard,{...img(picture(p)),...videoVars(p,true),href:yt?`https://www.youtube.com/watch?v=${yt}`:esc(talkHref),index:String(projects.indexOf(p)),tags:esc(tagsOf(p).join(' ')),stagger:String(n%3),position:esc(p.position||'50% 50%'),title:esc(p.title),subtitle:p.subtitle?fill(T.folioSubtitle,{subtitle:esc(p.subtitle)}):'',category:esc(p.category)});}).join('');
  return fill(T.folioChapter,{id:esc(c.id),number:pad(i+1),title:c.title.map(esc).join('<br>'),description:esc(c.description),meta:esc(c.meta),count:`${members.length} ${members.length===1?'project':'projects'}`,speed:String(44+i*4),label:esc(c.label),cards});
 }).join('');
 const ledger=live.map((c,i)=>fill(T.folioLedgerItem,{id:esc(c.id),number:pad(i+1),label:esc(c.short),count:String(projects.filter(p=>inChapter(p,c)).length)})).join('');
 const figures=[[String(projects.length),'projects'],[String(live.length),'disciplines'],[brands,'brands']].map(([value,label])=>fill(T.folioFigure,{value:esc(value),label:esc(label)})).join('');
 return {chapters:region('folio-chapters',chapterHtml),ledger:region('folio-ledger',ledger),figures:region('folio-figures',figures),count:live.length};
}

/* ---- one service's page ---- */

const workFor=(s,projects)=>projects.filter(p=>{const t=tagsOf(p);return t.includes(s.id)||t.some(x=>(s.work||[]).includes(x));});

/* The page's search content: the keyword line in the H1, the lede, how the work
   runs, who it is for and the questions clients ask. A service without a guide
   simply has none. */
function guideVars(s,list,g){
 if(!g)return {kicker:'',lede:'',guide:''};
 const by=Object.fromEntries(list.map(x=>[x.id,x]));
 const steps=(g.steps||[]).map((x,n)=>fill(T.detailStep,{number:pad(n+1),name:esc(x[0]),line:esc(x[1])})).join('');
 const audience=(g.for||[]).map(text=>fill(T.detailFor,{text:esc(text)})).join('');
 const faqs=(g.faqs||[]).map(q=>fill(T.detailFaq,{question:esc(q[0]),answer:esc(q[1])})).join('');
 const links=(g.related||[]).filter(id=>by[id]&&id!==s.id).map(id=>fill(T.detailRelatedLink,{href:`/services/${esc(id)}`,title:esc(by[id].title)})).join('');
 return {kicker:g.kicker?fill(T.detailKicker,{kicker:esc(g.kicker)}):'',lede:g.lede?fill(T.detailLede,{lede:esc(g.lede)}):'',
  guide:steps||audience||faqs?fill(T.detailGuide,{titleA:esc(g.title?.[0]||''),titleB:esc(g.title?.[1]||''),steps,audience,faqs,related:links?fill(T.detailRelated,{links}):''}):''};
}

function detailMain(s,list,projects,guides,closing){
 const i=list.indexOf(s),next=list[(i+1)%list.length],work=workFor(s,projects),chapters=chaptersOf(list,projects);
 const chapter=chapters.find(c=>c.tags.includes(s.id))||chapters.find(c=>work.some(p=>inChapter(p,c)));
 const href=chapter?`/portfolio#chapter-${esc(chapter.id)}`:'/portfolio';
 const workHtml=work.length?fill(T.detailWork,{href,cards:work.slice(0,4).map((p,n)=>fill(T.detailWorkCard,{...img(picture(p)),thumbAttr:videoVars(p).thumbAttr,href,stagger:String(n),title:esc(p.title),category:esc(p.category)})).join('')}):'';
 const nx=img(picture(next));
 return fill(T.detailMain,{...img(picture(s)),...guideVars(s,list,guides?.[s.id]),number:pad(i+1),total:pad(list.length),titleAccent:titleAccent(s.title),tagline:esc(s.tagline),summary:esc(s.summary),offeringCount:pad(s.offerings.length),workCount:pad(work.length),offeringWord:countWord(s.offerings.length),
  offerings:s.offerings.map((o,n)=>fill(T.detailOffering,{stagger:String(n),number:pad(n+1),name:esc(o.name),line:esc(o.line||'')})).join(''),
  work:workHtml,nextHref:`/services/${esc(next.id)}`,nextNumber:pad((i+1)%list.length+1),nextTitle:esc(next.title),nextSrc:nx.src,nextSrcset:nx.srcset,nextWidth:nx.width,nextHeight:nx.height,
  allServices:list.map(x=>fill(T.detailAllLink,{href:`/services/${esc(x.id)}`,current:x===s?' aria-current="page"':'',title:esc(x.title)})).join(''),closing});
}

/* ---- what the pages' own scripts read (#site-content) ---- */

const servicesJson=list=>list.map(s=>({id:s.id,title:s.title,tagline:s.tagline,offerings:s.offerings.map(o=>o.name),href:'/services/'+s.id}));
const homeWorkJson=projects=>homeWorkItems(projects).map(p=>({title:p.title,category:firstPart(p.category),art:picture(p,'homeImage').full}));
const folioJson=projects=>projects.map(p=>({id:p.id,title:p.title,subtitle:p.subtitle||'',category:p.category,tags:tagsOf(p),position:p.position||'',art:picture(p).full}));

/* A page that lives one level down (/services/web-tech) cannot use relative
   paths (`home.css`, `services-assets/...`). Make every local reference
   root-relative. (A <base> would break the SVG <use href="#icon-..."> sprites.) */
function rootRelative(html){
 const local=u=>!/^(\/|#|[a-z][a-z0-9+.-]*:)/i.test(u)&&u!=='';
 html=html.replace(/\s(src|href|data-src|data-sound-src|poster)="([^"]*)"/g,(m,a,u)=>local(u)?` ${a}="/${u}"`:m);
 html=html.replace(/\ssrcset="([^"]*)"/g,(m,set)=>/^\s*data:/.test(set)?m:` srcset="${set.split(',').map(p=>{const t=p.trim();return local(t)?'/'+t:t;}).join(', ')}"`);
 return html.replace(/url\((['"]?)(?!\/|#|data:|https?:)([^)'"]+)\1\)/g,'url($1/$2$1)');
}

module.exports={T,esc,fill,pad,slug,youtubeId,picture,tagsOf,chaptersOf,splitTitle,region,setRegion,homeServices,homeWork,homeWorkItems,servicesCards,folio,detailMain,workFor,servicesJson,homeWorkJson,folioJson,rootRelative,titleLines,titleAccent,firstPart,countWord};
