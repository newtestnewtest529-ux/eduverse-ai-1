"""Document private, version-retained assignment attachments and answer preconditions."""
from pathlib import Path
import yaml
p=Path('docs/api-v1.yaml');d=yaml.safe_load(p.read_text(encoding='utf-8'))
def obj(props,required=None):return {'type':'object','additionalProperties':False,'properties':props,'required':list(props) if required is None else required}
id={'type':'integer','minimum':1};dbid={'type':['integer','string']};text={'type':'string'};nullable={'type':['string','null']};number={'type':['integer','string','null']};boolean={'type':'boolean'}
file=obj({'id':dbid,'name':text,'mime':text,'bytes':dbid,'processing':text,'created_at':text});files={'type':'array','items':file}
def op(summary,response,body=None,params=(),multipart=False):
 r={'summary':summary,'description':'Tenant/course enrollment and assignment availability are checked. Learners manage their own uploads; instructors/workspace managers may download only files retained with a submitted version.','security':[{'BearerAuth':[],'TenantSlug':[]}],'parameters':[{'name':name,'in':'path','required':True,'schema':id} for name in params],'responses':{'200':{'description':'Success','content':{'application/json':{'schema':response}}}}}
 for code,desc in [(400,'Invalid file or answer fields'),(401,'Authentication required'),(403,'Learner or course-author permission required'),(404,'Assignment/file unavailable to this account'),(409,'Deadline, grade, stale answer, conflicting upload retry, retained history or storage limit'),(413,'Request size bound exceeded'),(503,'Required scanner unavailable')]:r['responses'][str(code)]={'description':desc}
 if body:r['requestBody']={'required':True,'content':{'multipart/form-data' if multipart else 'application/json':{'schema':body}}}
 return r
read=obj({'attachments':files,'unused':files,'current_version':{'type':'integer','minimum':0},'submission_text':text,'can_submit':boolean})
listing=op('Read the learner current answer and up to ten unused private uploads',read,params=['assignmentId'])
upload=op('Upload a private processed answer file with safe retries while submissions remain open',obj({'file':file,'replayed':boolean}),obj({'file':{'type':'string','format':'binary'},'request_key':{'type':'string','pattern':'^[a-zA-Z0-9_-]{8,64}$'}}),['assignmentId'],True);upload['description']+=' PDF/plain UTF-8 text/PNG/JPEG/WebP, up to 4 MB. PDF sanitization is limited to ten pages. Existing learning antivirus configuration applies. Uploads use the shared 250 MB workspace learning quota and do not create submissions.'
download=op('Download the own private answer file or an authorized submitted-version attachment',{},params=['id']);download['responses']['200']={'description':'Private processed file','content':{'application/octet-stream':{'schema':{'type':'string','format':'binary'}}}}
d['paths']['/learning/assignments/{assignmentId}/files']={'get':listing,'post':upload}
d['paths']['/learning/assignment-files/{id}/content']={'get':download}
d['paths']['/learning/assignment-files/{id}']={'delete':op('Discard an owned unused upload; submitted-version files cannot be removed',obj({'deleted':{'const':True}}),params=['id'])}
answer=d['paths']['/learning/assignments/{id}/submission']['put'];answer['description']='Answer text, up to three own uploaded files, or both. attachment_ids omitted preserves the current file set for older text-only clients; [] explicitly removes files from the next revision while retaining history. expected_version optionally protects against stale edits; the web client supplies it. Identical current text/file sets return the existing version. Deadlines and graded submissions remain enforced.'
body=obj({'submission_text':{'type':'string','maxLength':16000},'attachment_ids':{'type':'array','maxItems':3,'uniqueItems':True,'items':id},'expected_version':{'type':'integer','minimum':0}},[]);body['anyOf']=[{'required':['submission_text']},{'required':['attachment_ids']}]
answer['requestBody']={'required':True,'content':{'application/json':{'schema':body}}};answer['responses']['200']['content']={'application/json':{'schema':obj({'version_number':id,'submitted_at':text})}};answer['responses']['409']={'description':'Deadline, already graded, changed answer version or unavailable files'};answer['responses']['413']={'description':'Answer JSON exceeds 100 KB'}
base={'id':dbid,'title':text,'instructions':text,'available_at':nullable,'due_at':text,'max_score':dbid};learner={**base,'submission_text':nullable,'submitted_at':nullable,'version_number':number,'score':number,'feedback':nullable,'graded_at':nullable,'attachments':files}
d['paths']['/learning/courses/{id}/assignments']['get']['responses']['200']['content']={'application/json':{'schema':obj({'data':{'type':'array','items':{'oneOf':[obj(base),obj(learner)]}}})}}
version=obj({'submission_id':dbid,'version_number':dbid,'submission_text':text,'submitted_at':text,'attachments':files})
submission=obj({'id':dbid,'submitted_at':nullable,'version_number':dbid,'score':number,'feedback':nullable,'graded_at':nullable,'student_number':text,'display_name':text,'versions':{'type':'array','items':version}})
d['paths']['/learning/assignments/{id}/submissions']['get']['responses']['200']['content']={'application/json':{'schema':obj({'data':{'type':'array','items':submission},'meta':obj({'page':id,'per_page':id,'total':{'type':'integer','minimum':0}})})}}
p.write_text(yaml.safe_dump(d,sort_keys=False,allow_unicode=True,width=110),encoding='utf-8')
