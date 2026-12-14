/* The contact page: the enquiry form and the studio map. */
(() => {
  'use strict';
  const content = JSON.parse(document.querySelector('#page-content').textContent);
  /* ---------- the message form ---------- */
  const form=document.querySelector('#message-form');
  const status=document.querySelector('#form-status');
  const submit=form.querySelector('button[type=submit]');
  const submitLabel=submit.querySelector('.cta-label');
  const idle=submitLabel.textContent;
  const emailPattern=/^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i;
  // A field may hold more than one control (the phone row also carries a
  // dial-code select), so the one marked data-control is the one that validates.
  const controlOf=field=>field.querySelector('[data-control]')||field.querySelector('input,textarea,select');
  const dialOf=()=>form.querySelector('#field-dial');

  for(const field of form.querySelectorAll('.field')){
    const control=controlOf(field);
    const sync=()=>field.classList.toggle('is-filled',control.value.trim()!=='');
    control.addEventListener('input',()=>{sync();if(field.classList.contains('is-invalid'))validate(field,true);});
    control.addEventListener('blur',()=>{sync();if(control.value.trim()!=='')validate(field,true);});
    sync();
  }
  function validate(field,quiet){
    const control=controlOf(field);
    const error=field.querySelector('.field-error');
    const value=control.value.trim();
    let message='';
    if(control.required&&!value)message=`${control.dataset.label} is required`;
    else if(control.type==='email'&&value&&!emailPattern.test(value))message='Enter a valid email address';
    else if(control.type==='tel'&&value){
      const digits=((dialOf()?.value||'')+value).replace(/\D/g,'');
      if(/[^\d\s]/.test(value))message='Use digits only — pick the country code from the list';
      else if(digits.length<8)message='That phone number looks too short';
      else if(digits.length>15)message='At most 15 digits, including the country code';
    }
    field.classList.toggle('is-invalid',Boolean(message));
    control.setAttribute('aria-invalid',message?'true':'false');
    error.textContent=message;
    if(message&&!quiet)control.focus({preventScroll:false});
    return !message;
  }
  function setStatus(text,tone){
    status.className=`form-status${tone?' is-'+tone:''}`;
    status.innerHTML=text;
  }
  form.addEventListener('submit',async event=>{
    event.preventDefault();
    const fields=[...form.querySelectorAll('.field')];
    let firstBad=null;
    for(const field of fields)if(!validate(field,true)&&!firstBad)firstBad=field;
    if(firstBad){setStatus('Please check the highlighted fields.','bad');controlOf(firstBad).focus();return;}

    const payload=Object.fromEntries(new FormData(form).entries());
    if(content.deliveryMode==='email-draft'){
      const subject=`INU Media — ${payload.projectType||'New project enquiry'}`;
      const phone=payload.phone?`${payload.dialCode||''} ${payload.phone}`.trim():'—';
      const body=`Name: ${payload.name}\nEmail: ${payload.email}\nPhone: ${phone}\nCompany / brand: ${payload.brand||'—'}\nProject type: ${payload.projectType||'Let’s discuss'}\n\n${payload.message}`;
      const draft=document.createElement('a');
      draft.href=`mailto:${content.fallbackEmail}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(body)}`;
      draft.textContent='Open email draft →';
      status.className='form-status';status.replaceChildren(document.createTextNode('Your draft is ready. Open it in your email app, then send. '),draft);
      draft.focus();return;
    }
    submit.disabled=true;submitLabel.textContent=content.message.sending;
    setStatus('','');
    try{
      const response=await fetch(content.endpoint,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)});
      if(!response.ok)throw new Error(String(response.status));
      form.reset();
      fields.forEach(f=>f.classList.remove('is-filled','is-invalid'));
      form.dispatchEvent(new Event('contact-reset'));
      setStatus(content.message.success,'good');
    }catch{
      const address=content.fallbackEmail;
      setStatus(`${content.message.failure} <a href="mailto:${address}">${address}</a>`,'bad');
    }finally{
      submit.disabled=false;submitLabel.textContent=idle;
    }
  });
})();
(() => {
  'use strict';
  const form=document.querySelector('#message-form'),message=document.querySelector('#field-message'),counter=document.querySelector('#message-count');
  const count=()=>counter.textContent=`${message.value.length} / ${message.maxLength}`;
  message.addEventListener('input',count);form.addEventListener('contact-reset',count);count();
  // E.164 allows 15 digits in total, so the country code eats into the
  // number's budget rather than sitting outside it.
  const dial=document.querySelector('#field-dial'),phone=document.querySelector('#field-phone');
  if(dial&&phone){
    const cap=()=>{const used=dial.value.replace(/\D/g,'').length;
      phone.maxLength=Math.max(4,15-used);
      if(phone.value.length>phone.maxLength)phone.value=phone.value.slice(0,phone.maxLength);};
    phone.addEventListener('input',()=>{
      const digits=phone.value.replace(/\D/g,'').slice(0,phone.maxLength);
      if(digits!==phone.value)phone.value=digits;});
    dial.addEventListener('change',cap);cap();
  }

  /* ---------- the studio map -----------------------------------------------
     This used to be raster tiles with one long CSS filter dropped over them,
     which is a grey map wearing a costume: every road the same colour, the
     middle crushed to black by brightness(.5), and 256px labels upscaled into
     mush on any retina screen.

     It is vector tiles now (OpenFreeMap / OpenMapTiles, no key), drawn through
     our own style in map-style.json. Road class becomes heat -- motorways run
     at the studio's orange, each step down the hierarchy cools and narrows --
     and the labels are SDF text, so they stay sharp at any pixel density and
     at any zoom.

     MapLibre is a few hundred kilobytes, so it is not loaded until the map is
     actually about to come on screen. Wheel zoom stays off so the page never
     loses the scroll; drag, pinch and the +/- do the work. */
  const mapHost=document.querySelector('[data-studio-map]');
  if(mapHost){
    const lat=parseFloat(mapHost.dataset.lat),lng=parseFloat(mapHost.dataset.lng);
    const zoom=parseFloat(mapHost.dataset.zoom)||15;
    let started=false;

    const start=async()=>{
      if(started)return;started=true;
      try{
        const {Map:MLMap,Marker,NavigationControl}=await import('/vendor/maplibre-gl.mjs');
        const map=new MLMap({
          container:mapHost.querySelector('.studio-map__canvas'),
          style:mapHost.dataset.style,
          center:[lng,lat],zoom,minZoom:11,maxZoom:18,
          scrollZoom:false,attributionControl:{compact:false},
          dragRotate:false,pitchWithRotate:false,touchZoomRotate:true,
          fadeDuration:180
        });
        map.touchZoomRotate.disableRotation();
        map.addControl(new NavigationControl({showCompass:false}),'top-left');

        const dot=document.createElement('span');
        dot.className='studio-pin';
        dot.innerHTML='<i></i><i></i>';
        new Marker({element:dot}).setLngLat([lng,lat]).addTo(map);

        /* The warm lamp is anchored to the studio, not to the middle of the
           box, so panning carries the light with the pin instead of leaving a
           bright hole in the centre of the frame. */
        const lamp=()=>{
          const point=map.project([lng,lat]);
          mapHost.style.setProperty('--lamp-x',`${Math.round(point.x)}px`);
          mapHost.style.setProperty('--lamp-y',`${Math.round(point.y)}px`);
        };
        map.on('move',lamp);map.on('resize',lamp);
        map.on('load',()=>{lamp();mapHost.classList.add('is-live');});
        // The hint is only useful until they have moved it once.
        map.on('movestart',()=>mapHost.classList.add('is-touched'));
        map.on('error',e=>{if(!mapHost.classList.contains('is-live'))mapHost.classList.add('is-flat');console.warn('studio map',e&&e.error);});
      }catch(error){
        // No WebGL, or the tiles are unreachable: the address card and the
        // Open-in-Maps link underneath still do the job.
        mapHost.classList.add('is-flat');
        console.warn('studio map unavailable',error);
      }
    };

    if('IntersectionObserver' in window){
      const watch=new IntersectionObserver(entries=>{
        if(entries[0].isIntersecting){watch.disconnect();start();}
      },{rootMargin:'300px 0px'});
      watch.observe(mapHost);
    }else start();
  }
})();
