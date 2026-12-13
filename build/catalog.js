/* The two lists from src/, with their pictures resolved, plus everything
   lib/catalog.js can draw with them. */
const fs=require('fs'),path=require('path'),crypto=require('crypto');
const root=path.join(__dirname,'..'),draw=require('../lib/catalog');
const read=f=>JSON.parse(fs.readFileSync(path.join(root,f),'utf8'));

/* Images: {src, full, srcset, width, height}. */
const digest=file=>crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex').slice(0,10);
const hashedName=(name,file)=>{const ext=path.extname(name);return name.slice(0,-ext.length)+'.'+digest(file)+ext;};
// variants: [{src:'services-assets/x-640.webp',width,height}, ...]; srcDir holds the originals.
function imageOf(variants,srcDir,publicDir,{hashed=true}={}){
 const list=variants.map(v=>{const name=path.basename(v.src);return {...v,src:hashed?`${publicDir}/${hashedName(name,path.join(root,srcDir,name))}`:v.src};});
 const chosen=list[1]||list[0];
 return {src:chosen.src,full:list.at(-1).src,srcset:list.map(v=>`${v.src} ${v.width}w`).join(', '),width:chosen.width,height:chosen.height};
}

/* `homeHashed:false` keeps home-assets paths raw, because render-home
   fingerprints its own files after rendering. */
function resolve({homeHashed=true}={}){
 const services=read('src/services/content.json'),portfolio=read('src/portfolio/content.json'),guides=read('src/services/guide.json');
 const sAssets=read('src/services/assets.json'),pAssets=read('src/portfolio/assets.json'),hAssets=read('src/home/assets.json');
 const svc=services.services.items.map(({image,homeArt,...s})=>{
  const card=imageOf(sAssets['card-'+image],'src/services/assets','services-assets');
  return {...s,image:card,homeImage:homeArt?imageOf(hAssets['service-'+homeArt],'src/home/assets','home-assets',{hashed:homeHashed}):card};
 });
 const projects=portfolio.projects.map(({homeArt,...p})=>{
  const art=imageOf(pAssets['project-'+p.id],'src/portfolio/assets','portfolio-assets');
  return {...p,image:art,homeImage:homeArt?imageOf(hAssets['work-'+homeArt],'src/home/assets','home-assets',{hashed:homeHashed}):art};
 });
 return {services:svc,projects,guides,brands:portfolio.story.stats[0].value};
}
module.exports={...draw,resolve};
