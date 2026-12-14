"""One-off: turns the collected work in ../real-work into web pictures and clips for src/site.
Writes src/site/assets/*.webp, src/site/media/*.mp4, src/site/assets.json and src/portfolio/content.json. Not part of `npm run build`."""
import os,json,subprocess,shutil
from PIL import Image
R=os.path.join(os.path.dirname(__file__),'..','..','real-work'); S=os.path.join(os.path.dirname(__file__),'..','src','site')
G,P,W,D,F,PR,I,B,M,A=('graphic-design-branding','production-vfx','website-development','digital-marketing','performance-marketing','pr-media','influencer-marketing','promotion-branding','media-marketing','ai-podcast-production')
ig=lambda c:f'https://www.instagram.com/p/{c}/'
# id, title, line, services, gallery group, source (feed code or file), clip, link, crop(l,t,r,b fractions)
W_=[
('wadan','Wadan Developments','AI app film, Dubai Islands',[P],'ad-films',None,'wadan',ig('DSxNVSzEW_8')),
('m4','M4 Group','Behind the scenes of a real estate film',[P],'brand-films',None,'m4-behind-the-scenes',ig('Dd59VzEpch_')),
('etnica-pink','Etnica','Fashion film and stills',[P],'brand-films',None,'etnica-pink-city',ig('DU3dml3CkUb')),
('pgl-batman','Pro Govinda League','Desi Batman, Season 4 film',[P,B],'ad-films',None,'pgl-batman',ig('DgFRsvzhTMP')),
('onix','Onix Renewable','CGI for an ad film',[P],'vfx','DPLt9GCiAJZ',None,ig('DPLt9GCiAJZ')),
('etnica-veil','Etnica','Campaign still',[P],'campaigns','DUznNASCv5x',None,ig('DUznNASCv5x')),
('kontentwala','Kontentwala Productions','Interiors film',[P],'brand-films',None,'kontentwala-home',ig('DW4KrBqIJfS')),
('aa-toh-sahi','Aa Toh Sahi','Song video, Bigivo Music',[P],'music-videos',None,'aa-toh-sahi',ig('DIs7trvADpm')),
('falaknuma','Pro Govinda League','Grand welcome at Falaknuma Palace',[P,B],'brand-films',None,'falaknuma',ig('Da-z0zloGBt')),
('etnica-arches','Etnica','Campaign still',[P],'campaigns','DU7iNmDCheM',None,ig('DU7iNmDCheM')),

('aerobott','Aerobott','Design, social media and lead generation',[G,D],'campaigns','DgC3GV3CHEW',None,ig('DgC3GV3CHEW')),
('hexagon','Hexagon Advisory','Digital presence, Dubai',[G,D],'campaigns','DfUqOElOd2H',None,ig('DfUqOElOd2H')),
('shyam-sang-holi','Shyam Sang Holi','Song poster, Saregama Bhakti',[G],'posters','DVMIcapDTqn',None,ig('DVMIcapDTqn')),
('sita-ram','Sita Ram Sita Ram','Song poster, Chaitanya Kanhai',[G],'posters','DWn9IlojX2T',None,ig('DWn9IlojX2T')),
('living-edge','Living on the Edge','Magazine cover',[G],'branding','DLzfgW9SmFO',None,ig('DLzfgW9SmFO')),
('light-your-brand','We Light Your Brand','INU Media campaign',[G],'campaigns','DbGBuI0tNNm',None,ig('DbGBuI0tNNm')),
('labour-day','1 May, Labour Day','INU Media poster',[G],'posters','DXyh0x0DcF5',None,ig('DXyh0x0DcF5')),
('buddha','Buddha Purnima','INU Media poster',[G],'posters','DXyfBxijd2S',None,ig('DXyfBxijd2S')),
('delusion','Delusion of Doubles','Film poster',[G],'posters','C1uZezBoF6u',None,ig('C1uZezBoF6u')),
('hungry','What Your Brand Is Hungry For','INU Media campaign',[G],'campaigns','DbGBTrCte4r',None,ig('DbGBTrCte4r')),
('maharashtra','Maharashtra Day','INU Media poster',[G],'posters','DXy1kMhDRJb',None,ig('DXy1kMhDRJb')),
('rebrand','INU Media','The rebrand',[G],'branding','C-qA56mtq5-',None,ig('C-qA56mtq5-')),
('gujarat','Gujarat Day','INU Media poster',[G],'posters','DXyhuuwjRLA',None,ig('DXyhuuwjRLA')),

('gustaakhiyan','Aankhon Ki Gustaakhiyan','Digital management, Mini Films',[D,PR],'campaigns','DOTVBZ0iHNi',None,ig('DOTVBZ0iHNi')),
('skyrisers-bowlers','Thane Skyrisers','Player reels, WT20 Mumbai',[D],'reels',None,'skyrisers-bowlers',ig('DYmxJdRtQN9')),
('gustaakhiyan-2','Aankhon Ki Gustaakhiyan','Behind the scenes content',[D],'campaigns','DOmNbszDcf5',None,ig('DOmNbszDcf5')),
('skyrisers-khushi','Thane Skyrisers','Khushi Bhatia interview reel',[D],'reels',None,'skyrisers-khushi',ig('DYpb5zRNGKf')),
('window','Social Media Marketing','INU Media campaign',[D],'campaigns','DeTrWp4DuCK',None,ig('DeTrWp4DuCK')),
('bachcha-gang','Bachcha Gang','Film campaign, Mentorr Maven',[D],'campaigns','DT-eul1CFmQ',None,ig('DT-eul1CFmQ')),
('gudi-padwa','Gudi Padwa','INU Media post',[D],'posters','DWDnevrDQi8',None,ig('DWDnevrDQi8')),

('nirmooha','Nirmooha','Fashion store',[W],'ui-ux','web/nirmoha-d.png',None,'http://www.nirmohafashionhouse.com/'),
('active','Active Consultants','Recruitment website',[W],'ui-ux','web/activehrd-d.png',None,'https://activehrd.com/'),
('mentorr','Mentorr Maven Entertainment','Film studio website',[W],'ui-ux','web/mentorr-maven-d.png',None,'https://mentorr-maven-dhananjay.vercel.app/'),
('nirmooha-m','Nirmooha','The store on a phone',[W],'ui-ux','web/nirmoha-m.png',None,'http://www.nirmohafashionhouse.com/'),
('active-m','Active Consultants','The site on a phone',[W],'ui-ux','web/activehrd-m.png',None,'https://activehrd.com/'),
('mentorr-m','Mentorr Maven Entertainment','The site on a phone',[W],'ui-ux','web/mentorr-maven-m.png',None,'https://mentorr-maven-dhananjay.vercel.app/'),

('devi','Sonali Jain, Devi','Sushmita Sen at Bombay Times Fashion Week',[PR],'reels',None,'devi-fashion-week',ig('DgFD_d2BVhg')),
('hindustan-times','Hindustan Times','Press feature, Delusion of Doubles',[PR],'press','C1xzQvRtxEZ',None,ig('C1xzQvRtxEZ')),
('rakul','Sonali Jain','Rakul Preet Singh at Jaipur Times Fashion Week',[PR],'reels',None,'rakul-showstopper',ig('Dft3ufyNKpo')),
('the-print','The Print','Press feature, Avjeet Singh',[PR],'press','C1vyEGuIl2Y',None,ig('C1vyEGuIl2Y')),
('escobar','The Skincare Answer Book','Celebrity launch at Escobar',[PR,B],'reels',None,'escobar-book-launch',ig('Csq6W40sRAH')),
('mirzapur','Mirzapur The Movie','Trailer launch coverage',[PR],'reels',None,'mirzapur-trailer-launch',ig('Dc3D_x2vlnD')),

('etnica-plum','Etnica with Mahekk','Creator reel',[I],'reels',None,'etnica-plum',ig('DUf1rq9iMq-')),
('rise-fall','Rise and Fall','Meme page campaign',[I],'campaigns','DfJVoZhhBC6',None,ig('DfJVoZhhBC6')),
('etnica-olive','Etnica with Mahekk','Creator reel',[I],'reels',None,'etnica-olive',ig('DWO28lJE136')),
('zarina','Anangsha Biswas','Celebrity collaboration',[I],'reels','DfO4Y6wuzxR',None,ig('DfO4Y6wuzxR')),
('etnica-marigold','Etnica with Mahekk','Creator reel',[I],'reels',None,'etnica-marigold',ig('DUXgCQbDPGa')),

('pgl-one','Pro Govinda League','Season 4, day one',[B],'reels',None,'pgl-day-one',ig('DceS9BwImFy')),
('bridal-2','The Bridal Story','Exhibition campaign, JITO Pune',[B],'posters','DHVg_U3iviN',None,ig('DHVg_U3iviN')),
('popcon','POPCON Dubai','Pop culture festival, Skydive Dubai',[B],'campaigns','C2wrEC5AV_h',None,ig('C2wrEC5AV_h')),
('thea','Frigga Fridays at THEA','Bar night by Fly Events',[B],'reels',None,'thea-frigga-friday',ig('CztWE-jvPI6')),
('bridal','The Bridal Story','Exhibition campaign, JITO Pune',[B],'posters','DHNx5QIogrO',None,ig('DHNx5QIogrO')),
('no-arguments','No Arguments','Single release',[B],'posters','C1uUUQuShyT',None,ig('C1uUUQuShyT')),
('pgl-two','Pro Govinda League','Season 4, day two',[B],'reels',None,'pgl-day-two',ig('Dcg13-Vov-S')),

('hosts','Masked hosts, in conversation','AI podcast set',[A],'ai','',"10-ai-podcast",'/ai-podcast'),
('podcast-set','On the podcast set','Studio shoot',[A,PR],'brand-films','Dc3C-dAj6tj',None,ig('Dc3C-dAj6tj')),
('podcast-edit','Podcast clips','Short-format edit',[A],'reels',None,'podcast-edit',ig('De9Ffbxyj9d')),
('host-production','The production host','AI podcast episode',[A],'ai','',"02-production-vfx",'/ai-podcast'),
('host-influencer','The influencer host','AI podcast episode',[A],'ai','',"07-influencer-marketing",'/ai-podcast'),
]
def save(im,name,widths):
    im=im.convert('RGB'); out=[]
    for w in widths:
        if w>im.width*1.02 and out: continue
        w=min(w,im.width); h=round(im.height*w/im.width); fn=f'{name}-{w}.webp'
        im.resize((w,h),Image.LANCZOS).save(os.path.join(S,'assets',fn),quality=82,method=6); out.append({'src':f'site-assets/{fn}','width':w,'height':h})
    return out
def trim(im): # posts letterboxed with plain black
    g=im.convert('L').point(lambda v:255 if v>14 else 0); b=g.getbbox(); return im.crop(b) if b and (b[3]-b[1])<im.height*.8 else im
def poster(mp4,t=1.2):
    o=os.path.join(R,'_p.png'); subprocess.run(['ffmpeg','-v','error','-y','-ss',str(t),'-i',mp4,'-frames:v','1',o],check=True); return Image.open(o).copy()
if __name__=='__main__':
    out=[]
    for id,title,line,serv,group,srcf,clip,link in W_:
        item=dict(id=id,title=title,category=line,tags=serv,group=group,href=link)
        if clip:
            f=next(p for p in (os.path.join(R,'clips',clip+'.mp4'),os.path.join(R,'ai',clip+'.mp4')) if os.path.exists(p)); fn=clip+'.mp4'
            shutil.copy(f,os.path.join(S,'media',fn)); item['clip']='site-media/'+fn
            im=poster(f,{'aa-toh-sahi':6,'m4-behind-the-scenes':6.2,'pgl-day-one':9.5,'wadan':1,'devi-fashion-week':6.5,'rakul-showstopper':4,'etnica-plum':4,'pgl-day-two':4.5,'thea-frigga-friday':8,'podcast-edit':5,'skyrisers-bowlers':2.5,'pgl-batman':8,'etnica-pink-city':5}.get(clip,1.2))
        else:
            im=Image.open(os.path.join(R,srcf) if '/' in srcf else os.path.join(R,'feed',srcf+'.jpg')).convert('RGB'); im=trim(im)
            if srcf.endswith('-d.png'): im=im.crop((0,0,im.width,int(im.width*10/16)))
        item['image']=save(im,'work-'+id,[420,840]); out.append(item)
    json.dump({'projects':out},open(os.path.join(S,'..','portfolio','content.json'),'w',encoding='utf8'),indent=1,ensure_ascii=False)
    A_={}
    import glob
    for f in sorted(glob.glob(os.path.join(R,'ai','*.mp4'))):
        n=os.path.basename(f); shutil.copy(f,os.path.join(S,'media',n)); A_[n[3:-4]]={'clip':'site-media/'+n,'image':save(poster(f),'host-'+n[3:-4],[480,960])}
    for n in ('hero','showreel'): shutil.copy(os.path.join(R,n+'.mp4'),os.path.join(S,'media',n+'.mp4'))
    A_['hero']={'clip':'site-media/hero.mp4','image':save(poster(os.path.join(R,'hero.mp4'),.4),'hero',[800,1280])}
    A_['showreel']={'clip':'site-media/showreel.mp4','image':save(poster(os.path.join(R,'showreel.mp4'),41.2),'showreel',[640,1280])}
    C=os.path.join(R,'..','change-requests','2026-12-14','images')
    A_['masked-five']={'image':save(Image.open(os.path.join(C,'teaser.jpeg')).crop((0,0,1280,640)),'masked-five',[720,1280])}
    w=Image.open(os.path.join(C,'women.jpeg')).convert('RGB'); p=w.crop((820,930,920,1024)); w.paste(p.transpose(Image.FLIP_LEFT_RIGHT),(924,930)); A_['masked-three']={'image':save(w,'masked-three',[560,1024])}
    for f in glob.glob(os.path.join(R,'text','*.mp4')): shutil.copy(f,os.path.join(S,'media','episode-'+os.path.basename(f)[3:])); A_[os.path.basename(f)[3:-4]]['episode']='site-media/episode-'+os.path.basename(f)[3:]
    for f in glob.glob(os.path.join(R,'av','*.jpg')): A_['logo-'+os.path.basename(f)[:-4]]={'image':save(Image.open(f),'logo-'+os.path.basename(f)[:-4],[150])}
    json.dump(A_,open(os.path.join(S,'assets.json'),'w',encoding='utf8'),indent=1)
    print(len(out),'works')
