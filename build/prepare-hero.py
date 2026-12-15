"""One-off: Home's opening film, cut from INU's own 1080p work (real-work/reels).
No behind-the-scenes shoots and none of the M4 Group crew: the owner does not want them shown.
python build/prepare-hero.py"""
import subprocess,os,glob
H=os.path.dirname(os.path.abspath(__file__)); R=os.path.join(H,'..','..','real-work','reels'); M=os.path.join(H,'..','src','site','media')
A='DgFRsvzhTMP'; F='Da-z0zloGBt'; E=[('DUXgCQbDPGa',8),('DU3dml3CkUb',22.2),('DUf1rq9iMq-',15.2)]
# (reel, second, length, where the subject is, 0 left to 1 right, for the upright phone film)
CUT=[(A,57,2,.5),(E,0,3,0),(F,.2,2.8,.5),(A,15,2.8,.5),(A,40.1,1.8,.45),(A,76.2,2.2,.5),(A,107.2,2.2,.5),(A,110.2,3,.5)]
def film(phone,out,codec,fps=25):
    a=[];fc=[];n=0;parts=[]
    for k,(s,t,d,x) in enumerate(CUT):
        if s is E:
            use=E[1:2] if phone else E; names=[]
            for c,at in use:
                a+=['-ss',str(at),'-t',str(d),'-i',f'{R}/{c}.mp4']
                fc.append(f'[{n}:v]fps={fps},scale={"720:1280" if phone else "640:1138"}:flags=lanczos,crop={"720:1280" if phone else "640:1080:0:20"},setsar=1,format=yuv420p[p{n}]'); names.append(f'[p{n}]'); n+=1
            fc.append(''.join(names)+(f'hstack=3[c{k}]' if not phone else f'null[c{k}]'))
        else:
            a+=['-ss',str(t),'-t',str(d),'-i',f'{R}/{s}.mp4']; turn='transpose=2,' if s==A else ''
            # lower left 88%: leaves the league's corner logo out
            box=f'crop=iw*.88:ih*.88:0:ih*.12,' ; shape=f"crop=ih*9/16:ih:(iw*{x/.88:.3f}-ow/2):0,scale=720:1280:flags=lanczos" if phone else 'scale=1920:1080:flags=lanczos'
            fc.append(f'[{n}:v]fps={fps},{turn}{box}{shape},setsar=1,format=yuv420p[c{k}]'); n+=1
        parts.append(f'[c{k}]')
    fc.append(''.join(parts)+f'concat=n={len(CUT)}:v=1[o]')
    base=['ffmpeg','-v','error','-y',*a,'-filter_complex',';'.join(fc),'-map','[o]','-an',*codec]; log=out+'.log'
    if 'libvpx-vp9' in codec: subprocess.run([*base,'-pass','1','-passlogfile',log,'-f','null',os.devnull],check=True); base+=['-pass','2','-passlogfile',log]
    subprocess.run([*base,out],check=True)
    for l in glob.glob(log+'*'): os.remove(l)
    print(os.path.basename(out),os.path.getsize(out)//1024,'KB')
vp9=lambda q:['-c:v','libvpx-vp9','-b:v',q,'-row-mt','1','-tile-columns','2','-cpu-used','2','-pix_fmt','yuv420p']
x264=lambda q:['-c:v','libx264','-crf',str(q),'-preset','slow','-pix_fmt','yuv420p','-movflags','+faststart']
film(False,M+'/home-film.webm',vp9('2300k')); film(False,M+'/home-film.mp4',x264(28)); film(True,M+'/home-film-phone.webm',vp9('1300k')); film(True,M+'/home-film-phone.mp4',x264(29))
