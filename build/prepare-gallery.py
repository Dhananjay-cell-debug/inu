"""One-off: the rest of INU's Instagram, as Gallery posts. Reads ../real-work/gallery.txt
(number|title|line|group|services), real-work/posts.json and the saved posts and reels.
Writes src/site/assets/ig-*.webp, src/site/media/ig-*.mp4, src/gallery/instagram.json, and adds
the pieces that carry a service to src/portfolio/content.json. Also the client logos and the team
film. Not part of `npm run build`."""
import os,json,subprocess,shutil,glob
from PIL import Image,ImageDraw
H=os.path.dirname(os.path.abspath(__file__));R=os.path.join(H,'..','..','real-work');SRC=os.path.join(H,'..','src');S=os.path.join(SRC,'site')
def save(im,name,widths,q=78):
    im=im.convert('RGB');out=[]
    for w in widths:
        if w>im.width*1.02 and out: continue
        w=min(w,im.width);h=round(im.height*w/im.width);fn=f'{name}-{w}.webp'
        im.resize((w,h),Image.LANCZOS).save(os.path.join(S,'assets',fn),quality=q,method=6);out.append({'src':f'site-assets/{fn}','width':w,'height':h})
    return out
def trim(im):
    b=im.convert('L').point(lambda v:255 if v>14 else 0).getbbox();return im.crop(b) if b and (b[3]-b[1])<im.height*.8 and (b[3]-b[1])>im.height*.3 else im
def frame(mp4,t):
    o=os.path.join(R,'_p.png');subprocess.run(['ffmpeg','-v','error','-y','-ss',str(t),'-i',mp4,'-frames:v','1',o],check=True);return Image.open(o).copy()
def seconds(mp4): return float(subprocess.check_output(['ffprobe','-v','error','-show_entries','format=duration','-of','csv=p=0',mp4]))
posts=json.load(open(os.path.join(R,'posts.json'),encoding='utf8'))
FRAME={198:.35,182:.3,192:.3}   # covers that are plain black: take a frame instead
out=[];add=[]
for l in open(os.path.join(R,'gallery.txt'),encoding='utf8').read().splitlines():
    p=l.split('|');n=int(p[0]);r=posts[n-1];c=r['code']
    film=r['type'].startswith('Clip');mp4=next((f for f in (f'{R}/reels2/{c}.mp4',f'{R}/reels/{c}.mp4') if os.path.exists(f)),None)
    im=frame(mp4,seconds(mp4)*FRAME[n]) if n in FRAME and mp4 else trim(Image.open(f'{R}/feed/{c}.jpg').convert('RGB'))
    item=dict(id='ig-'+c.lower().replace('_','-'),title=p[1],category=p[2],tags=p[4].split('+') if len(p)>4 else [],group=p[3],href=f'https://www.instagram.com/p/{c}/',image=save(im,'ig-'+c,[360,640]))
    if film: item['film']=True
    if film and mp4 and p[3]!='festivals':
        d=seconds(mp4);t=min(d*.25,max(0,d-5.5));fn=f'ig-{c}.mp4'
        if not os.path.exists(f'{S}/media/{fn}'):
            subprocess.run(['ffmpeg','-v','error','-y','-ss',f'{t:.2f}','-t','5','-i',mp4,'-an','-vf',"scale='min(400,iw)':-2,fps=24,format=yuv420p",'-c:v','libx264','-crf','31','-preset','slow','-movflags','+faststart',f'{S}/media/{fn}'],check=True)
        item['clip']='site-media/'+fn
    (add if item['tags'] else out).append(item)
os.makedirs(os.path.join(SRC,'gallery'),exist_ok=True)
json.dump({'posts':out},open(os.path.join(SRC,'gallery','instagram.json'),'w',encoding='utf8'),indent=1,ensure_ascii=False)
pf=os.path.join(SRC,'portfolio','content.json');P=json.load(open(pf,encoding='utf8'))
P['projects']=[p for p in P['projects'] if not p['id'].startswith('ig-')]+add
json.dump(P,open(pf,'w',encoding='utf8'),indent=1,ensure_ascii=False)

# ---- logos: one 3:2 plate each, the client's own logo on its own colour
L=os.path.join(R,'logos');PLATE=(480,320)
def plate(im,bg,scale=.74,hs=.62):
    im=im.convert('RGBA');im=im.crop(im.getbbox());k=min(PLATE[0]*scale/im.width,PLATE[1]*hs/im.height)
    im=im.resize((round(im.width*k),round(im.height*k)),Image.LANCZOS);o=Image.new('RGBA',PLATE,bg);o.alpha_composite(im,((PLATE[0]-im.width)//2,(PLATE[1]-im.height)//2));return o
A=json.load(open(os.path.join(S,'assets.json'),encoding='utf8'))
for k in [k for k in A if k.startswith('logo-')]: del A[k]
def put(k,im): A['logo-'+k]={'image':save(im,'plate-'+k,[240,480],88)}
svg=lambda f:Image.open(os.path.join(L,f))
put('wadandevelopments',plate(svg('wadan-logo.png'),'#3b2517'));put('aerobott_drone',plate(Image.open(os.path.join(L,'aerobott.png')),'#ffffff',.66))
put('activehrd',plate(svg('active.png'),'#ffffff',.72));put('mentorrmaven',plate(svg('mentorr.webp'),'#4527a8',.8,.94))
put('onixrenewable',plate(Image.open(os.path.join(L,'onix.png')),'#ffffff',.56));put('rustomjee_spaces',plate(Image.open(os.path.join(L,'rustomjee.png')),'#ffffff',.76));put('nirmooha',plate(svg('nirmooha.png'),'#0c2538',.78))
for f in glob.glob(os.path.join(R,'av','*.jpg')):
    k=os.path.basename(f)[:-4]
    if 'logo-'+k in A or k=='sonalijain_fashion': continue
    im=Image.open(f).convert('RGB')
    if k=='masterdeepakhairexpert': im=im.resize((480,480),Image.LANCZOS).crop((0,60,480,380));put(k,im);continue
    bg=im.getpixel((3,3)) if k!='kontent__wala' else (214,16,0)
    if k=='kontent__wala': im=im.crop((14,40,136,110))
    h=320 if k not in('etnica_official','hexagonadvisorydxb','kontent__wala') else 400 if k!='kontent__wala' else 210
    im=im.resize((round(im.width*h/im.height),h),Image.LANCZOS);o=Image.new('RGB',PLATE,bg);o.paste(im,((480-im.width)//2,(320-im.height)//2));put(k,o)

# ---- the team film
T=os.path.join(H,'..','..','ai-videos','team','masked-five.mp4');shutil.copy(T,os.path.join(S,'media','masked-five.mp4'))
A['masked-five']={'clip':'site-media/masked-five.mp4','image':save(frame(T,0.05),'masked-five',[720,1280],84)}
A.pop('showreel',None)
for f in glob.glob(os.path.join(S,'assets','logo-*.webp'))+glob.glob(os.path.join(S,'assets','showreel*.webp'))+[os.path.join(S,'media','showreel.mp4')]:
    if os.path.exists(f): os.remove(f)
json.dump(A,open(os.path.join(S,'assets.json'),'w',encoding='utf8'),indent=1)
print(len(out),'gallery posts,',len(add),'new in the portfolio')
