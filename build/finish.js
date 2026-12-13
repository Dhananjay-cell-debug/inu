/* Last step: make the pages quick. Styles nothing on the first screen needs
   load without blocking, and the site's own scripts are compressed. */
const fs=require('fs'),path=require('path'),{minify}=require('terser');
const root=path.join(__dirname,'..');
const late=/<link rel="stylesheet" href="(\/?(?:vendor\/lenis|end-reveal|video)\.css[^"]*)">/g;
(async()=>{
 const scripts={};
 for(const name of ['home','about','portfolio','privacy','talk','end-reveal','video'])
  scripts[name+'.js']=(await minify(fs.readFileSync(path.join(root,'dist',name+'.js'),'utf8'),{compress:true,mangle:true})).code;
 for(const dir of ['dist','site']){
  const dest=path.join(root,dir);
  for(const [name,code] of Object.entries(scripts))fs.writeFileSync(path.join(dest,name),code);
  const pages=[...fs.readdirSync(dest).filter(f=>f.endsWith('.html')),...fs.readdirSync(path.join(dest,'services')).map(f=>'services/'+f)];
  for(const page of pages){const file=path.join(dest,page);
   fs.writeFileSync(file,fs.readFileSync(file,'utf8').replace(late,(m,href)=>`<link rel="stylesheet" href="${href}" media="print" onload="this.media='all'"><noscript>${m}</noscript>`));}
 }
 console.log('Finished: late styles no longer block, scripts compressed.');
})().catch(e=>{console.error(e);process.exit(1);});
