"""One-off: every clip of the site as a sharp WebM (VP9), cut again from the originals in real-work/.
The older .mp4 of the same name stays beside it for browsers that cannot play WebM.
python build/prepare-clips.py"""
import subprocess,os,re,glob
from concurrent.futures import ThreadPoolExecutor
H=os.path.dirname(os.path.abspath(__file__)); R=os.path.join(H,'..','..','real-work'); AI=os.path.join(H,'..','..','ai-videos'); M=os.path.join(H,'..','src','site','media')
def probe(f):
    w,h=subprocess.run(['ffprobe','-v','error','-select_streams','v:0','-show_entries','stream=width,height','-of','csv=p=0',f],capture_output=True,text=True).stdout.strip().strip(',').split(',')[:2]
    d=subprocess.run(['ffprobe','-v','error','-show_entries','format=duration','-of','csv=p=0',f],capture_output=True,text=True).stdout
    return int(w),int(h),float(d)
VP9=['-an','-c:v','libvpx-vp9','-b:v','0','-row-mt','1','-cpu-used','2','-pix_fmt','yuv420p']
def run(args,out,crf):
    if os.path.exists(out): return
    tmp=out+'.part.webm'
    subprocess.run(['ffmpeg','-v','error','-y',*args,*VP9,'-crf',str(crf),tmp],check=True); os.replace(tmp,out); print(os.path.basename(out),os.path.getsize(out)//1024,'KB',flush=True)
jobs=[]
# the cut reels: same cuts as real-work/cut.py, at up to 720p
src=open(R+'/cut.py').read(); ns={}; exec(src[:src.index('for n,(s,vf,segs)')],ns)
for n,(s,vf,segs) in ns['J'].items():
    if n=='m4-behind-the-scenes': continue
    f=f'{R}/reels/{s}.mp4'; big=min(probe(f)[:2])>=600
    if big: vf=vf.replace('960:540','1280:720').replace('540:960','720:1280')
    a=[]
    for t,d in segs: a+=['-ss',str(t),'-t',str(d),'-i',f]
    k=len(segs); fc=';'.join(f'[{i}:v]fps=25,{vf},setsar=1,format=yuv420p[v{i}]' for i in range(k))+';'+''.join(f'[v{i}]' for i in range(k))+f'concat=n={k}:v=1[o]'
    jobs.append((a+['-filter_complex',fc,'-map','[o]'],f'{M}/{n}.webm',36))
# the rest of INU's Instagram
for m in glob.glob(M+'/ig-*.mp4'):
    c=os.path.basename(m)[3:-4]; f=next(f for f in(f'{R}/reels2/{c}.mp4',f'{R}/reels/{c}.mp4') if os.path.exists(f)); d=probe(f)[2]
    jobs.append((['-ss',f'{min(d*.25,max(0,d-5.5)):.2f}','-t','5','-i',f,'-vf',"scale='min(540,iw)':-2,fps=24"],m[:-4]+'.webm',37))
# the masked hosts and the team
for f in glob.glob(AI+'/videos/*.mp4'): jobs.append((['-i',f],f'{M}/{os.path.basename(f)[:-4]}.webm',33))
for f in glob.glob(AI+'/videos-with-text/*.mp4'): jobs.append((['-i',f,'-vf',"scale='if(gt(iw,ih),1600,900)':-2"],f'{M}/episode-{os.path.basename(f)[3:-4]}.webm',34))
jobs.append((['-i',AI+'/team/masked-five.mp4'],M+'/masked-five.webm',26))
if __name__=='__main__':
    with ThreadPoolExecutor(4) as x: list(x.map(lambda j:run(*j),jobs))
    print('done',len(jobs))
