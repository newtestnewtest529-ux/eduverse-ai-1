from pathlib import Path
import yaml
p=Path('docs/api-v1.yaml');d=yaml.safe_load(p.read_text(encoding='utf-8'))
id={'type':['integer','string']};text={'type':'string'};nullable={'type':['string','null']}
def obj(props,required=None):return {'type':'object','properties':props,'required':list(props) if required is None else required,'additionalProperties':False}
lesson=obj({'id':id,'module_id':id,'title':text,'content_type':{'enum':['text','resource','blocks','video']},'content':text,'position':id,'published_at':nullable,'completed_at':nullable},['id','module_id','title','content_type','content','position','published_at'])
module=obj({'id':id,'title':text,'position':id,'lessons':{'type':'array','items':lesson}})
progress=obj({**{k:{'type':'integer','minimum':0} for k in ['total','completed','remaining']},'percent':{'type':'integer','minimum':0,'maximum':100},'next_lesson_id':{'type':['integer','null'],'minimum':1}})
response=obj({'data':obj({'id':id,'title':text,'description':nullable,'status':{'enum':['draft','published','archived']}}),'modules':{'type':'array','items':module},'can_author':{'type':'boolean'},'progress':{'anyOf':[progress,{'type':'null'}]}})
op=d['paths']['/learning/courses/{id}']['get'];op['description']='Learner progress counts only published lessons visible at request time. next_lesson_id is the first incomplete lesson in module/lesson position order; null when none remain. Author progress is null. Modules without currently visible lessons are omitted from learner outlines. Opening a lesson does not write completion.';op['responses']['200']['content']={'application/json':{'schema':response}}
p.write_text(yaml.safe_dump(d,sort_keys=False,allow_unicode=True,width=110),encoding='utf-8')
