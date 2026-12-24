"""Document private learning assets, rich lessons and scheduled external classrooms."""
from pathlib import Path
import copy,yaml
p=Path('docs/api-v1.yaml');d=yaml.safe_load(p.read_text(encoding='utf-8'))
def obj(props,required=None):return {'type':'object','additionalProperties':False,'properties':props,'required':list(props) if required is None else required}
def arr(items):return {'type':'array','items':items}
id={'type':'integer','minimum':1};dbid={'type':['integer','string']};text={'type':'string'};boolean={'type':'boolean'};key={'type':'string','pattern':'^[a-zA-Z0-9_-]{8,64}$'};utc={'type':'string','format':'date-time','pattern':'Z$'}
meta=obj({'page':id,'per_page':id,'total':{'type':'integer','minimum':0}})
asset=obj({**{k:dbid for k in ['id','tenant_id','course_id','bytes','published','revision']},'kind':{'enum':['video','material']},'name':text,'mime':text,'processing':text,'duration_seconds':{'type':['integer','string','null']},'created_at':text})
receipt=obj({'id':id,'replayed':boolean});saved=obj({'id':id,'revision':id})
def op(summary,response,body=None,params=(),multipart=False):
 r={'summary':summary,'description':'Current course instructor/workspace manager manages delivery. Enrolled learners access published course resources; all access is tenant-scoped.','security':[{'BearerAuth':[],'TenantSlug':[]}],'parameters':[{'name':name,'in':'path','required':True,'schema':id} for name in params],'responses':{'200':{'description':'Success','content':{'application/json':{'schema':response}}}}}
 for code,desc in [(400,'Invalid data/file/range inputs'),(401,'Authentication required'),(403,'Course author permission required'),(404,'Unavailable course, asset or classroom'),(409,'Stale revision, conflicting retry, referenced video, storage bound or closed join window'),(413,'Request size limit exceeded'),(503,'Scanner/video inspection unavailable')]:r['responses'][str(code)]={'description':desc}
 if body:r['requestBody']={'required':True,'content':{'multipart/form-data' if multipart else 'application/json':{'schema':body}}}
 return r
assets=op('List course assets and bounded workspace learning storage',obj({'data':arr(asset),'meta':meta,'storage':obj({'used_bytes':{'type':['integer','null'],'minimum':0},'quota_bytes':id})}),params=['courseId']);assets['parameters'].append({'name':'page','in':'query','schema':id})
filebody=obj({'kind':{'enum':['video','material']},'file':{'type':'string','format':'binary'},'published':{'enum':['0','1']},'request_key':key},['kind','file','request_key'])
upload=op('Upload a private inspected MP4 or processed course material with safe retries',receipt,filebody,['courseId'],True);upload['description']+=' MP4 H.264/yuv420p and optional AAC, up to 25 MB/2 hours/1080p area; materials PDF, UTF-8 text or raster images up to 4 MB. Course limit 100 assets; tenant learning quota 250 MB. Video visibility follows referencing published lessons. Mandatory antivirus is optional configuration and fails closed when enabled without a scanner.'
content=op('Download authorized private asset bytes with single-byte-range support',{},params=['id']);content['parameters'].append({'name':'Range','in':'header','schema':{'type':'string'}});content['responses']['200']={'description':'Complete file','content':{'application/octet-stream':{'schema':{'type':'string','format':'binary'}}}};content['responses']['206']={'description':'Authorized single byte range'};content['responses']['416']={'description':'Unsatisfiable/malformed byte range'}
classfields={'title':{'type':'string','minLength':1,'maxLength':180},'starts_at':utc,'ends_at':utc,'join_url':{'type':'string','format':'uri','maxLength':2048}}
classrow=obj({'id':dbid,'title':text,'starts_at':utc,'ends_at':utc,'cancelled':dbid,'revision':dbid,'join_available':boolean,'join_url':{'type':'string','format':'uri'}},['id','title','starts_at','ends_at','cancelled','revision','join_available'])
classes=op('List scheduled classrooms; learner responses omit provider URLs',obj({'data':arr(classrow),'meta':meta,'server_time':utc}),params=['courseId']);classes['parameters'].append({'name':'page','in':'query','schema':id})
create=op('Schedule an external-provider live classroom with safe retries',receipt,obj({**classfields,'request_key':key}),['courseId']);create['description']+=' UTC start/end required; duration five minutes to eight hours. Links must use configured trusted HTTPS hosts. This schedules an existing meeting; it does not create provider meetings or enforce provider participant/moderator security.'
d['paths'].update({
 '/learning/courses/{courseId}/assets':{'get':assets,'post':upload},
 '/learning/assets/{id}/content':{'get':content},
 '/learning/assets/{id}':{'put':op('Publish or unpublish material with revision protection',saved,obj({'revision':id,'published':boolean}),['id']),'delete':op('Remove an unused asset; referenced videos are protected',obj({'deleted':{'const':True}}),obj({'revision':id}),['id'])},
 '/learning/courses/{courseId}/classrooms':{'get':classes,'post':create},
 '/learning/classrooms/{id}':{'put':op('Edit, cancel or restore a scheduled classroom using its current revision',saved,obj({**classfields,'revision':id,'cancelled':boolean},['revision']),['id'])},
 '/learning/classrooms/{id}/join':{'post':op('Request a provider link during the current classroom join window',obj({'join_url':{'type':'string','format':'uri'},'ends_at':utc,'provider_security_required':{'const':True}}),params=['id'])}
})
for path,method in [('/learning/modules/{id}/lessons','post'),('/learning/lessons/{id}','put')]:
 operation=d['paths'][path][method];operation['responses']['413']={'description':'Lesson JSON request exceeds 100 KB'};schema=operation['requestBody']['content']['application/json']['schema'];schema['properties']['content_type']['enum']=['text','resource','blocks','video'];schema['properties']['content']['description']='Text/HTTPS URL, validated JSON block array, or numeric ID of an uploaded video in the same course. Blocks support paragraph, heading, callout and ungraded practice choices; no arbitrary HTML/scripts.'
outline=d['paths']['/learning/courses/{id}']['get']['responses']['200']['content']['application/json']['schema'];outline['properties']['modules']['items']['properties']['lessons']['items']['properties']['content_type']['enum']=['text','resource','blocks','video']
p.write_text(yaml.safe_dump(d,sort_keys=False,allow_unicode=True,width=110),encoding='utf-8')
