(() => {
  'use strict';
  const content = JSON.parse(document.querySelector('#site-content').textContent);
  const reduce = matchMedia('(prefers-reduced-motion: reduce)');
  const finePointer = matchMedia('(pointer: fine)');
  const menuButton = document.querySelector('.menu-toggle');
  const mobileNav = document.querySelector('#mobile-nav');
  const header = document.querySelector('.header');
  const hero = document.querySelector('[data-hero]');
  const character = document.querySelector('.character-reveal');
  const grain = document.querySelector('#film-grain');
  const burn = document.querySelector('#film-burn');
  // Music is switched in src/site/content.json (music.on). While it is off these stand-ins are never shown or played.
  const soundtrack = document.querySelector('#soundtrack') || new Audio();
  const soundButton = document.querySelector('#sound-toggle') || document.createElement('button');
  const soundLabel = document.querySelector('#sound-label') || document.createElement('span');
  const soundStatus = document.querySelector('#sound-status') || document.createElement('p');
  const burnSound = new Audio();
  burnSound.preload = 'none';
  burnSound.volume = 0.26;
  let soundEnabled = false, audioPending = false, volumeTimer = 0;
  let lenis = null;
  function closeMenu(){menuButton.setAttribute('aria-expanded','false');menuButton.setAttribute('aria-label','Open menu');mobileNav.hidden=true;}
  menuButton.addEventListener('click',()=>{const open=menuButton.getAttribute('aria-expanded')!=='true';menuButton.setAttribute('aria-expanded',String(open));menuButton.setAttribute('aria-label',open?'Close menu':'Open menu');mobileNav.hidden=!open;});
  mobileNav.querySelectorAll('a').forEach(a=>a.addEventListener('click',closeMenu));
  document.addEventListener('keydown',e=>{if(e.key==='Escape')closeMenu();});
  document.addEventListener('click',e=>{if(!e.target.closest('.header'))closeMenu();});
  matchMedia('(max-width:1180px)').addEventListener('change',closeMenu);

  function configureScrolling(){lenis?.destroy();lenis=null;if(!reduce.matches&&finePointer.matches&&window.Lenis){lenis=new Lenis({autoRaf:true,lerp:0.085,smoothWheel:true,syncTouch:false,anchors:false,prevent:node=>node.hasAttribute('data-lenis-prevent')});}}
  configureScrolling();
  addEventListener('inu:lock',e=>{document.documentElement.classList.toggle('is-locked',e.detail);if(e.detail)lenis?.stop();else lenis?.start();});
  finePointer.addEventListener('change',configureScrolling);
  document.querySelectorAll('a[href^="#"]').forEach(link=>link.addEventListener('click',event=>{
    const target=document.querySelector(link.getAttribute('href'));
    if(!target)return;
    event.preventDefault();
    const top=link.hash==='#top'?0:Math.max(0,target.getBoundingClientRect().top+scrollY-90);
    if(lenis){lenis.resize();lenis.scrollTo(top,{duration:1.35});}
    else window.scrollTo({top,behavior:reduce.matches?'instant':'smooth'});
    history.replaceState(null,'',link.hash);
  }));
  let frame=0,mouseX=0,mouseY=0,currentX=0,currentY=0;
  let bounds=[],documentHeight=1,heroHeight=1;
  const clamp=(v,min,max)=>Math.max(min,Math.min(max,v));
  function measure(){bounds=[...document.querySelectorAll('[data-scene]')].map(section=>({section,top:section.getBoundingClientRect().top+scrollY,height:section.offsetHeight,layers:[...section.querySelectorAll('.parallax')]}));documentHeight=Math.max(1,document.documentElement.scrollHeight-innerHeight);heroHeight=hero?hero.offsetHeight:0;requestFrame();}
  function requestFrame(){if(!frame&&!document.hidden)frame=requestAnimationFrame(update);}
  function update(){
    frame=0;
    const y=scrollY,small=innerWidth<=700;
    header.classList.toggle('is-sticky',y>64);
    currentX+=(mouseX-currentX)*.045;currentY+=(mouseY-currentY)*.045;
    if(!reduce.matches){
      for(const b of bounds){if(y+innerHeight<b.top-150||y>b.top+b.height+150)continue;const distance=clamp(y-b.top,-innerHeight,b.height);for(const layer of b.layers){const depth=Number(layer.dataset.depth)||0;layer.style.setProperty('--py',`${(distance*depth*(small?.35:1)+currentY*depth*28).toFixed(2)}px`);layer.style.setProperty('--px',`${(currentX*depth*35).toFixed(2)}px`);}}
      if(character)character.style.setProperty('--character-scale',(1+clamp(y/(heroHeight*.55),0,1)*.075).toFixed(4));
    }
    if(Math.abs(mouseX-currentX)>.003||Math.abs(mouseY-currentY)>.003)requestFrame();
  }
  addEventListener('scroll',requestFrame,{passive:true});
  addEventListener('resize',measure,{passive:true});
  hero?.addEventListener('pointermove',e=>{if(reduce.matches||!finePointer.matches)return;mouseX=e.clientX/innerWidth-.5;mouseY=e.clientY/innerHeight-.5;requestFrame();},{passive:true});
  hero?.addEventListener('pointerleave',()=>{mouseX=mouseY=0;requestFrame();});
  document.fonts.ready.then(measure);addEventListener('load',measure,{once:true});measure();

  const flare=document.querySelector('.section-flare');
  const revealedSections=new Set();
  const revealObserver=new IntersectionObserver(entries=>{for(const entry of entries)if(entry.isIntersecting){entry.target.classList.add('is-visible');revealObserver.unobserve(entry.target);}},{threshold:.08,rootMargin:'100000px 0px 25px 0px'});
  if(!reduce.matches){document.documentElement.classList.add('motion-ready');document.querySelectorAll('.reveal').forEach(el=>revealObserver.observe(el));}
  const sceneObserver=new IntersectionObserver(entries=>{for(const entry of entries){if(entry.isIntersecting&&!revealedSections.has(entry.target)&&!reduce.matches){revealedSections.add(entry.target);flare.classList.remove('is-active');requestAnimationFrame(()=>flare.classList.add('is-active'));}}},{threshold:.24});
  document.querySelectorAll('[data-warm]').forEach(el=>sceneObserver.observe(el));
  // Tiny abstract embers, capped at 24 fps and paused outside the hero.
  const canvas=document.querySelector('.embers')||document.createElement('canvas'),ctx=canvas.getContext('2d',{alpha:true});
  let emberFrame=0,heroVisible=true,lastParticleTime=0,canvasW=1,canvasH=1;
  const particles=Array.from({length:28},(_,i)=>({x:(Math.sin(i*23.1)+1)/2,y:(i*.137)%1,speed:.014+(i%4)*.004,radius:.5+(i%3)*.3,phase:i*1.7}));
  function sizeCanvas(){const r=canvas.getBoundingClientRect();const dpr=Math.min(devicePixelRatio,1.5);canvasW=r.width;canvasH=r.height;canvas.width=Math.round(r.width*dpr);canvas.height=Math.round(r.height*dpr);ctx.setTransform(dpr,0,0,dpr,0,0);}
  function renderEmbers(now){emberFrame=0;if(!heroVisible||document.hidden||reduce.matches)return;emberFrame=requestAnimationFrame(renderEmbers);if(now-lastParticleTime<1000/24)return;const dt=Math.min((now-lastParticleTime)/1000,.05);lastParticleTime=now;ctx.clearRect(0,0,canvasW,canvasH);const count=innerWidth<700?12:28;for(let i=0;i<count;i++){const p=particles[i];p.y=(p.y-p.speed*dt+1)%1;const opacity=Math.sin(p.y*Math.PI)*(.25+.25*Math.sin(now*.0005+p.phase));ctx.fillStyle=`rgba(255,${125+i%3*24},35,${Math.max(0,opacity)})`;ctx.shadowBlur=0;ctx.shadowColor='#ff7519';ctx.beginPath();ctx.ellipse(canvasW*(.32+p.x*.38)+Math.sin(now*.0002+p.phase)*9,canvasH*(.12+p.y*.72),p.radius,p.radius*1.8,0,0,Math.PI*2);ctx.fill();}}
  function startEmbers(){if(!emberFrame&&!reduce.matches&&!document.hidden&&heroVisible)emberFrame=requestAnimationFrame(renderEmbers);}
  if(hero)new IntersectionObserver(entries=>{heroVisible=entries[0].isIntersecting;if(heroVisible)startEmbers();else{cancelAnimationFrame(emberFrame);emberFrame=0;}},{threshold:0}).observe(hero);
  sizeCanvas();addEventListener('resize',sizeCanvas,{passive:true});startEmbers();

  function mediaSource(video){if(video.src)return;video.src=video.canPlayType('video/webm; codecs="vp9"')?video.dataset.src:video.dataset.src.replace('.webm','.mp4');}
  let burnTimeout=0;
  function endBurn(){burn.classList.remove('is-playing');burn.pause();clearTimeout(burnTimeout);}
  function playBurn(withSound=false){
    if(reduce.matches||navigator.connection?.saveData)return;
    mediaSource(burn);burn.currentTime=0;burn.muted=true;
    burn.play().then(()=>{burn.classList.add('is-playing');if(withSound&&soundEnabled){if(!burnSound.src)burnSound.src=burn.dataset.soundSrc||'/media/burn-sound.mp3';burnSound.currentTime=0;burnSound.play().catch(()=>{});}}).catch(endBurn);
    clearTimeout(burnTimeout);burnTimeout=setTimeout(endBurn,2200);
  }
  burn.addEventListener('ended',endBurn);burn.addEventListener('error',endBurn);
  const startAtmosphere=()=>{if(reduce.matches||navigator.connection?.saveData)return;mediaSource(grain);grain.muted=true;grain.play().catch(()=>{});};
  if(document.readyState==='complete'){startAtmosphere();playBurn();}else addEventListener('load',()=>{startAtmosphere();playBurn();},{once:true});

  /* ---------- soundtrack ----------------------------------------------------
     One continuous score across the whole visit. Every page is its own
     document, so the <audio> element is destroyed on each navigation; we carry
     the preference AND the playhead across in sessionStorage, advance the head
     by however long the next document took to boot, and resume there. The
     result reads as one unbroken track rather than a stop/start.
     If the browser declines to autoplay, the button keeps the user's stated
     intent and the score starts on their very next gesture. */
  const SOUND_KEY='inu-sound',HEAD_KEY='inu-sound-head',STAMP_KEY='inu-sound-stamp';
  const store=(k,v)=>{try{sessionStorage.setItem(k,v);}catch{}};
  const recall=k=>{try{return sessionStorage.getItem(k);}catch{return null;}};
  const remember=on=>store(SOUND_KEY,on?'on':'off');
  const remembered=()=>recall(SOUND_KEY)==='on';
  function saveHead(){if(soundEnabled&&soundtrack.duration)
    {store(HEAD_KEY,String(soundtrack.currentTime));store(STAMP_KEY,String(Date.now()));}}
  function restoreHead(){
    const head=parseFloat(recall(HEAD_KEY)),stamp=parseFloat(recall(STAMP_KEY));
    if(!isFinite(head))return;
    /* Cap the catch-up so a long detour does not skip half the track. */
    const gap=isFinite(stamp)?clamp((Date.now()-stamp)/1000,0,6):0;
    const seek=()=>{const d=soundtrack.duration;if(d)soundtrack.currentTime=(head+gap)%d;};
    if(soundtrack.readyState>0)seek();else soundtrack.addEventListener('loadedmetadata',seek,{once:true});
  }
  soundtrack.addEventListener('timeupdate',saveHead);
  addEventListener('pagehide',saveHead);

  let resumeArmed=false;
  function armResume(){
    if(resumeArmed)return;resumeArmed=true;
    const gestures=['pointerdown','keydown','touchstart'];
    const go=e=>{
      gestures.forEach(t=>removeEventListener(t,go,true));resumeArmed=false;
      /* A press on the toggle itself is the user changing their mind — let the
         click handler own it instead of racing it. */
      if(e.target?.closest?.('#sound-toggle'))return;
      setSound(true,true);
    };
    gestures.forEach(t=>addEventListener(t,go,{capture:true,passive:true}));
  }
  function paintSound(on){
    soundButton.setAttribute('aria-pressed',String(on));
    soundButton.setAttribute('aria-label',on?'Sound on: mute the cinematic soundtrack':'Sound off: play the cinematic soundtrack');
    soundLabel.textContent=on?'Sound on':'Sound off';
  }
  function fadeVolume(target,complete){clearInterval(volumeTimer);const start=soundtrack.volume,started=performance.now();volumeTimer=setInterval(()=>{const t=clamp((performance.now()-started)/650,0,1);soundtrack.volume=start+(target-start)*t;if(t===1){clearInterval(volumeTimer);complete?.();}},35);}
  async function setSound(enabled,carried=false){
    if(audioPending)return;
    if(!enabled){soundEnabled=false;remember(false);paintSound(false);fadeVolume(0,()=>soundtrack.pause());burnSound.pause();return;}
    audioPending=true;if(!carried)soundLabel.textContent='Loading';
    try{
      if(!soundtrack.src)soundtrack.src=soundtrack.dataset.src;
      if(carried)restoreHead();
      soundtrack.volume=0;await soundtrack.play();
      soundEnabled=true;remember(true);paintSound(true);
      fadeVolume(content.music.volume||.3);
      if(!carried)playBurn(true);
      soundStatus.textContent='Cinematic soundtrack enabled.';
    }
    catch{
      soundEnabled=false;
      /* Intent survives a blocked autoplay: the button still reads Sound on,
         and the score joins in on the next press or key. */
      if(carried){soundEnabled=true;paintSound(true);armResume();}
      else{paintSound(false);soundStatus.textContent='Audio could not start. Tap Sound off to try again.';}
    }
    finally{audioPending=false;}
  }
  soundButton.addEventListener('click',()=>setSound(!soundEnabled));
  if(content.music.on&&remembered())setSound(true,true);
  /* A hidden tab parks the *visuals* only. The soundtrack keeps running: the
     user asked for it to stop on their command and on nothing else. */
  document.addEventListener('visibilitychange',()=>{
    if(document.hidden){grain.pause();burn.pause();cancelAnimationFrame(emberFrame);emberFrame=0;cancelAnimationFrame(frame);frame=0;saveHead();}
    else{startAtmosphere();startEmbers();requestFrame();if(soundEnabled&&soundtrack.paused)soundtrack.play().catch(()=>{});}
  });
  reduce.addEventListener('change',()=>{configureScrolling();if(reduce.matches){document.documentElement.classList.remove('motion-ready');grain.pause();endBurn();cancelAnimationFrame(emberFrame);emberFrame=0;document.querySelectorAll('.parallax').forEach(e=>{e.style.removeProperty('--px');e.style.removeProperty('--py');});}else{startAtmosphere();startEmbers();}requestFrame();});
})();
