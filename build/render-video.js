/* The YouTube preview and player, on the pages that show projects. Runs before
   render-service-pages, which takes its shell from /services. */
const fs=require('fs'),path=require('path'),crypto=require('crypto');
const root=path.join(__dirname,'..'),hash=s=>crypto.createHash('sha256').update(s).digest('hex').slice(0,10);
const css=fs.readFileSync(path.join(root,'src/home/video.css'),'utf8'),js=fs.readFileSync(path.join(root,'src/home/video.js'),'utf8');
const tags=`<link rel="stylesheet" href="video.css?v=${hash(css)}"><script src="video.js?v=${hash(js)}" defer></script>`;
for(const dir of ['dist','site']){
 const dest=path.join(root,dir);fs.writeFileSync(path.join(dest,'video.css'),css);fs.writeFileSync(path.join(dest,'video.js'),js);
 for(const page of ['index','services','portfolio']){const file=path.join(dest,page+'.html');fs.writeFileSync(file,fs.readFileSync(file,'utf8').replace('</head>',tags+'</head>'));}
}
console.log('Added the video player to 3 pages.');
