/* Checks the built site: every page, link, picture and clip is there, the old
   marker face is nowhere, and INU's own words are on the pages. */
const fs=require('fs'),path=require('path'),assert=require('assert/strict');
const root=path.join(__dirname,'..'),dist=path.join(root,'dist'),has=f=>fs.existsSync(path.join(dist,f));
const json=f=>JSON.parse(fs.readFileSync(path.join(root,f),'utf8')),C=json('src/site/content.json');
const services=json('src/services/content.json').services.items,work=json('src/portfolio/content.json').projects;
const decode=s=>s.replace(/<[^>]+>/g,' ').replace(/&amp;/g,'&').replace(/&#39;/g,"'").replace(/&quot;/g,'"').replace(/\s+/g,' ');
const files=['index','about','services','portfolio','gallery','clients','ai-podcast','lets-talk','contact','privacy',...services.map(s=>'services/'+s.id)];
const page={},problems=[],want=(ok,msg)=>{if(!ok)problems.push(msg);};
for(const f of files){want(has(f+'.html'),'missing page '+f);page[f]=fs.readFileSync(path.join(dist,f+'.html'),'utf8');}
assert.equal(services.length,10);
for(const [f,html] of Object.entries(page)){
  want((html.match(/<h1[\s>]/g)||[]).length===1,f+': needs exactly one h1');
  want(!/\{\{\w+\}\}|undefined|\[object/.test(html),f+': unfinished text');
  want(/<meta name="description" content="[^"]{40,}"/.test(html),f+': no description');
  want(!/INUBrush|INUDisplay|brush\./i.test(html),f+': old typeface');
  const ids=new Set([...html.matchAll(/\sid="([^"]+)"/g)].map(m=>m[1]));
  const urls=[...html.matchAll(/\s(?:src|href|poster|data-src|data-sound-src|data-clip|data-full|data-episode)="([^"]+)"/g)].map(m=>m[1]);
  for(const m of html.matchAll(/\ssrcset="([^"]+)"/g))urls.push(...m[1].split(',').map(x=>x.trim().split(' ')[0]));
  for(const u of new Set(urls)){
    if(/^(https?:|mailto:|tel:|data:)/.test(u))continue;
    const [,p,hash]=u.replace(/\?[^#]*/,'').match(/^([^#]*)#?(.*)$/),local=decodeURI(p).replace(/^\//,'');
    if(!p){want(!hash||ids.has(hash),`${f}: no #${hash}`);continue;}
    want(p.startsWith('/'),`${f}: relative address ${u}`);
    const target=local===''?'index.html':path.extname(local)?local:local+'.html';
    want(has(target),`${f}: nothing at ${u}`);
    if(hash&&has(target)&&target.endsWith('.html'))want(fs.readFileSync(path.join(dist,target),'utf8').includes(`id="${hash}"`),`${f}: no #${hash} on ${p}`);
  }
  for(const n of C.navigation)want(html.includes(`href="${n.href}"`),`${f}: menu is missing ${n.label}`);
}
const css=fs.readFileSync(path.join(dist,'site.css'),'utf8');
want(!/INUBrush|INUDisplay/.test(css),'site.css: old typeface');
want((css.match(/\{/g)||[]).length===(css.match(/\}/g)||[]).length,'site.css: unbalanced braces');
for(const m of css.matchAll(/url\(['"]?(\/[^)'"]+)/g))want(has(m[1].slice(1)),'site.css: nothing at '+m[1]);
// INU's own words
const says=(f,...t)=>t.flat().forEach(x=>want(decode(page[f]).includes(x),`${f}: does not say "${x}"`));
says('index',C.home.hero.line,C.home.about.body,C.stats.map(s=>s[0]));
says('about',C.about.vision,C.about.philosophy.pillars,C.about.masked.items.flat(),C.about.team.line);
says('clients',C.clients.items.map(c=>c[0]));
says('ai-podcast',C.podcast.steps.items);
for(const s of services)says('services/'+s.id,s.tagline,s.summary,s.offerings.map(o=>o.name));
// every piece of work sits in a row, and only real services are named
for(const p of work){want(p.tags.every(t=>services.some(s=>s.id===t)),p.id+': unknown service');want(page.portfolio.includes(`id="chapter-${p.tags[0]}"`),p.id+': its row is missing');}
if(problems.length){console.error([...new Set(problems)].join('\n'));process.exit(1);}
console.log(`${files.length} pages, ${services.length} services, ${work.length} pieces of work: all good.`);
