import sys
from pathlib import Path
import json,asyncio,edge_tts
scripts=json.loads(Path('scripts/product-tour-localizations.json').read_text(encoding='utf-8'))
async def main():
 for lang,data in scripts.items():
  if len(sys.argv)>1 and lang!=sys.argv[1]:continue
  out=Path('tmp/localized-tour')/lang;out.mkdir(parents=True,exist_ok=True)
  for i,text in enumerate(data['segments']):
   if '?' in text:raise ValueError('Invalid text encoding')
   await edge_tts.Communicate(text,data['voice'],rate=data.get('rate','+0%'),volume='-5%').save(str(out/f'voice-{i}.mp3'))
  print(lang,'narration created')
asyncio.run(main())
