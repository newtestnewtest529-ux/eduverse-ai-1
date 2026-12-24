import sys
from pathlib import Path
import json,subprocess,re,shutil
root=Path.cwd();scripts=json.loads((root/'scripts/product-tour-localizations.json').read_text(encoding='utf-8'));starts=[0,9.220,20.621,34.660,47.290,58.667,72.661,81.12]
container=subprocess.check_output(['docker','compose','ps','-q','app'],text=True).strip()
def run(args):subprocess.run(args,check=True,stdout=subprocess.DEVNULL,stderr=subprocess.PIPE)
def probe(path):return json.loads(subprocess.check_output(['docker','exec',container,'ffprobe','-v','error','-show_entries','format=duration','-of','json',path],text=True))['format']['duration']
def stamp(t):
 ms=round(t*1000);return f'{ms//3600000:02}:{ms//60000%60:02}:{ms//1000%60:02}.{ms%1000:03}'
run(['docker','cp',str(root.parent/'product-media/eduverse-product-walkthrough-silent.mp4'),container+':/tmp/tour-source.mp4'])
for lang,data in scripts.items():
 if len(sys.argv)>1 and lang!=sys.argv[1]:continue
 work=root/'tmp/localized-tour'/lang;target='/tmp/tour-'+lang
 run(['docker','exec',container,'mkdir','-p',target]);run(['docker','cp',str(work)+'/.',container+':'+target]);lengths=[float(probe(f'{target}/voice-{i}.mp3')) for i in range(7)]
 speed=max(1,(sum(lengths)/114));durations=[length/speed+.3 for length in lengths];print(lang,'duration',round(sum(durations),2),'speed',round(speed,2),flush=True)
 for i,duration in enumerate(durations):
  ratio=duration/(starts[i+1]-starts[i])
  run(['docker','exec',container,'ffmpeg','-y','-ss',str(starts[i]),'-t',str(starts[i+1]-starts[i]),'-i','/tmp/tour-source.mp4','-i',f'{target}/voice-{i}.mp3','-filter_complex',f'[0:v]setpts={ratio}*(PTS-STARTPTS),fps=25[v];[1:a]atempo={speed},loudnorm=I=-18:TP=-2:LRA=7,apad=pad_dur=0.3[a]','-map','[v]','-map','[a]','-t',str(duration),'-c:v','libx264','-preset','fast','-crf','22','-pix_fmt','yuv420p','-c:a','aac','-b:a','128k','-ar','48000','-ac','1',f'{target}/part-{i}.mp4'])
 (work/'concat.txt').write_text(''.join(f"file 'part-{i}.mp4'\n" for i in range(7)))
 run(['docker','cp',str(work/'concat.txt'),container+':'+target+'/concat.txt'])
 run(['docker','exec',container,'ffmpeg','-y','-f','concat','-safe','0','-i',target+'/concat.txt','-c','copy','-movflags','+faststart',target+'/walkthrough.mp4'])
 asset=root/'assets/product-tour';run(['docker','cp',container+':'+target+'/walkthrough.mp4',str(asset/f'walkthrough-{lang}.mp4')])
 cues=['WEBVTT\n'];offset=0
 for text,duration in zip(data['segments'],durations):
  sentences=re.split(r'(?<=[।.!?])\s+',text);total=sum(len(x.split()) for x in sentences);elapsed=0
  for sentence in sentences:
   end=elapsed+(duration-.3)*len(sentence.split())/total;cues.append(f'{stamp(offset+elapsed)} --> {stamp(offset+end)}\n{sentence}\n');elapsed=end
  offset+=duration
 (asset/f'walkthrough-{lang}.vtt').write_text('\n'.join(cues),encoding='utf-8');(asset/f'transcript-{lang}.txt').write_text('\n\n'.join(data['segments']),encoding='utf-8')
 for file in [f'walkthrough-{lang}.mp4',f'walkthrough-{lang}.vtt',f'transcript-{lang}.txt']:shutil.copyfile(asset/file,root.parent/'product-media'/file)
 assert float(probe(target+'/walkthrough.mp4'))<120
