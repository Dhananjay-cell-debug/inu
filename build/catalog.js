/* The services list and the work list from src/, with their pictures and clips
   resolved, plus everything lib/catalog.js can draw with them. */
const fs=require('fs'),path=require('path'),crypto=require('crypto');
const root=path.join(__dirname,'..'),draw=require('../lib/catalog');
const read=f=>JSON.parse(fs.readFileSync(path.join(root,f),'utf8'));

/* Every file a page asks for goes through use(): it gets its content hash in
   its name (so it can be cached for good) and render-site.js copies it. */
const used=new Map(),names=new Map();
function use(file,publicDir){
 const key=publicDir+'|'+file;if(names.has(key))return names.get(key);
 const abs=path.join(root,file),ext=path.extname(file);
 const digest=crypto.createHash('sha256').update(fs.readFileSync(abs)).digest('hex').slice(0,10);
 const url=`/${publicDir}/${path.basename(file,ext)}.${digest}${ext}`;
 names.set(key,url);used.set(url,abs);return url;
}
const PLACES={site:'src/site/assets',home:'src/home/assets',services:'src/services/assets',portfolio:'src/portfolio/assets',about:'src/about/assets',contact:'src/contact-assets'};
/** {src, full, srcset, width, height} from a list of sizes. */
function shot(variants,place){
 const list=variants.map(v=>({...v,src:use(`${PLACES[place]}/${path.basename(v.src)}`,'site-assets')}));
 const chosen=list[1]||list[0];
 return {src:chosen.src,full:list.at(-1).src,srcset:list.map(v=>`${v.src} ${v.width}w`).join(', '),width:chosen.width,height:chosen.height};
}
const clipUrl=src=>src?use('src/site/media/'+path.basename(src),'site-media'):'';

const siteAssets=read('src/site/assets.json');
function resolve(){
 const services=read('src/services/content.json').services.items.map(({host,...s})=>({...s,image:shot(siteAssets[host].image,'site'),clip:clipUrl(siteAssets[host].clip)}));
 const projects=read('src/portfolio/content.json').projects.map(p=>({...p,image:shot(p.image,'site'),clip:clipUrl(p.clip)}));
 return {services,projects};
}
module.exports={...draw,resolve,use,used,shot,clipUrl,siteAssets,read};
