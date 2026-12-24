from pathlib import Path
import json,subprocess,re,wave
root=Path.cwd();work=root/'tmp/voiced-tour'
segments=json.loads((root/'scripts/product-tour-narration.json').read_text(encoding='utf-8'));lengths=[]
for i in range(len(segments)):
 with wave.open(str(work/f'voice-{i}.wav')) as audio:lengths.append(audio.getnframes()/audio.getframerate())
starts=[0,9.220,20.621,34.660,47.290,58.667,72.661,81.12]
def run(args):subprocess.run(args,check=True,stdout=subprocess.DEVNULL,stderr=subprocess.PIPE)
container=subprocess.check_output(['docker','compose','ps','-q','app'],text=True).strip()
run(['docker','cp',str(work),container+':/tmp/voiced-tour'])
run(['docker','cp',str(root.parent/'product-media/eduverse-product-walkthrough-silent.mp4'),container+':/tmp/voiced-tour/source.mp4'])
for i,length in enumerate(lengths):
 duration=length/1.12+.35;ratio=duration/(starts[i+1]-starts[i])
 run(['docker','exec',container,'ffmpeg','-y','-ss',str(starts[i]),'-t',str(starts[i+1]-starts[i]),'-i','/tmp/voiced-tour/source.mp4','-i',f'/tmp/voiced-tour/voice-{i}.wav','-filter_complex',f'[0:v]setpts={ratio}*(PTS-STARTPTS),fps=25[v];[1:a]atempo=1.12,loudnorm=I=-18:TP=-2:LRA=7,apad=pad_dur=0.35[a]','-map','[v]','-map','[a]','-t',str(duration),'-c:v','libx264','-preset','fast','-crf','22','-pix_fmt','yuv420p','-c:a','aac','-b:a','128k','-ar','48000','-ac','1',f'/tmp/voiced-tour/part-{i}.mp4'])
(work/'concat.txt').write_text(''.join(f"file 'part-{i}.mp4'\n" for i in range(7)))
run(['docker','cp',str(work/'concat.txt'),container+':/tmp/voiced-tour/concat.txt'])
run(['docker','exec',container,'ffmpeg','-y','-f','concat','-safe','0','-i','/tmp/voiced-tour/concat.txt','-c','copy','-movflags','+faststart','/tmp/voiced-tour/narrated.mp4'])
run(['docker','cp',container+':/tmp/voiced-tour/narrated.mp4',str(work/'narrated.mp4')])
def stamp(t):
 ms=round(t*1000);return f'{ms//3600000:02}:{ms//60000%60:02}:{ms//1000%60:02}.{ms%1000:03}'
cues=['WEBVTT\n'];offset=0
for text,length in zip(segments,lengths):
 duration=length/1.12;sentences=re.split(r'(?<=[.!?])\s+',text);total=sum(len(x.split()) for x in sentences);elapsed=0
 for sentence in sentences:
  end=elapsed+duration*len(sentence.split())/total;cues.append(f'{stamp(offset+elapsed)} --> {stamp(offset+end)}\n{sentence}\n');elapsed=end
 offset+=duration+.35
(work/'walkthrough.vtt').write_text('\n'.join(cues),encoding='utf-8')
(work/'transcript.txt').write_text('EduVerse AI platform walkthrough\n\nNarrated overview using fictional sample records.\n\n'+'\n\n'.join(segments),encoding='utf-8')
print('Rendered narrated tour; planned duration',round(offset,2),'seconds')
