"""Document explicit, reviewed post-admission course assignments."""
from pathlib import Path
import yaml
p=Path('docs/api-v1.yaml');d=yaml.safe_load(p.read_text(encoding='utf-8'))
def obj(properties,required=None):return {'type':'object','additionalProperties':False,'properties':properties,'required':list(properties) if required is None else required}
def arr(items):return {'type':'array','items':items}
id={'type':'integer','minimum':1};dbid={'type':['integer','string']};text={'type':'string'};boolean={'type':'boolean'};token={'type':'string','pattern':'^[a-f0-9]{64}$'}
snapshot=obj({'id':id,'title':text,'already_enrolled':boolean})
get=obj({'student':obj({'id':id,'display_name':text,'enrollment_id':id}),'data':arr(obj({'id':id,'title':text,'review_token':token,'enrolled':boolean})),'meta':obj({'page':id,'per_page':id,'total':{'type':'integer','minimum':0}}),'recent_assignments':arr(obj({'id':dbid,'created_at':text,'courses':arr(snapshot)}))})
post=obj({'id':id,'student_id':id,'courses':arr(snapshot),'replayed':boolean})
body=obj({'request_key':{'type':'string','pattern':'^[a-zA-Z0-9_-]{8,64}$'},'confirmed':{'const':True},'courses':{'type':'array','minItems':1,'maxItems':25,'items':obj({'id':id,'review_token':token})}})
params=[{'name':'id','in':'path','required':True,'schema':id}]
def op(summary,response,request=None):
 r={'summary':summary,'description':'Workspace owner/admin and Admissions entitlement required. Application must be admitted with an active section enrollment and learner account. No fees are charged; no course removal or automatic payment-based access policy is applied.','security':[{'BearerAuth':[],'TenantSlug':[]}],'parameters':list(params),'responses':{'200':{'description':'Success','content':{'application/json':{'schema':response}}}}}
 for code,desc in [(400,'Invalid selection, confirmation or search'),(401,'Authentication required'),(403,'Manager role or Admissions module required'),(404,'Application or course outside scope'),(409,'Inactive/not-admitted learner, changed course or conflicting retry'),(413,'Request exceeds 20 KB')]:r['responses'][str(code)]={'description':desc}
 if request:r['requestBody']={'required':True,'content':{'application/json':{'schema':request}}}
 return r
read=op('List published courses and current learner memberships, plus the five latest assignment receipts',get);read['parameters']+= [{'name':'page','in':'query','schema':id},{'name':'search','in':'query','schema':{'type':'string','maxLength':100}}]
write=op('Grant a reviewed selection of course memberships atomically with idempotent receipts',post,body);write['description']+=' Current review tokens are required for new writes. Identical retries return the original receipt without recreating memberships; changed content with the same key conflicts. Existing memberships retain original enrollment dates. Receipts describe past actions, not guaranteed current access.'
d['paths']['/admissions/{id}/courses']={'get':read,'post':write};p.write_text(yaml.safe_dump(d,sort_keys=False,allow_unicode=True,width=110),encoding='utf-8')
