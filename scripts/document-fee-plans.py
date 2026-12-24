"""Document reusable fee plans, quotes and transactional installment assignment."""
import copy
from pathlib import Path
import yaml
target=Path(__file__).resolve().parents[1]/'docs/api-v1.yaml';doc=yaml.safe_load(target.read_text(encoding='utf-8'))
integer={'type':'integer','minimum':1};identifier={'type':['string','integer']};text={'type':'string'};date={'type':'string','format':'date'};money={'type':'string','pattern':r'^\d{1,10}\.\d{2}$'};currency={'enum':['INR','USD','EUR','GBP']}
def obj(props,required=None):return {'type':'object','additionalProperties':False,'properties':props,'required':list(props) if required is None else required}
def array(items):return {'type':'array','items':items}
def param(name,kind='path',schema=integer):return {'name':name,'in':kind,'required':kind=='path','schema':schema}
def op(summary,response,body=None,params=()):
 result={'summary':summary,'description':'Finance-manager and active Finance-module access required. Plans produce invoices, not provider charges. All writes are tenant-scoped and audited.','security':[{'BearerAuth':[],'TenantSlug':[]}],'parameters':list(params),'responses':{'200':{'description':'Success','content':{'application/json':{'schema':response}}}}}
 for code,description in [(400,'Invalid fields, amounts or dates'),(401,'Authentication required'),(403,'Finance role/module required'),(404,'Plan, learner or assignment unavailable'),(409,'Stale revision, archive or conflicting retry/duplicate assignment'),(413,'Request exceeds 300 KB')]:result['responses'][str(code)]={'description':description}
 if body:result['requestBody']={'required':True,'content':{'application/json':{'schema':body}}}
 return result
line=obj({'label':{'type':'string','minLength':1,'maxLength':180},'amount':{'type':['string','integer'],'description':'Positive decimal, at most two fractional places; JSON floats are rejected.'},'due_after_days':{'type':'integer','minimum':0,'maximum':1095}})
lines={'type':'array','minItems':1,'maxItems':24,'description':'Nondecreasing due-day offsets. Total is bounded by the Money service.','items':line}
terms={'name':{'type':'string','minLength':1,'maxLength':140},'currency':currency,'installments':lines}
metadata=obj({'id':identifier,'name':text,'currency':currency,'revision':identifier,'archived':{'type':['integer','string']},'updated_at':text})
plan=copy.deepcopy(metadata);plan['properties'].update({'tenant_id':identifier,'installments':lines,'created_by':identifier,'created_at':text});plan['required']=list(plan['properties'])
meta=obj({'page':integer,'per_page':integer,'total':{'type':'integer','minimum':0}})
quote_input={'revision':integer,'student_id':integer,'start_on':date,'issued_on':date}
schedule_line=obj({'position':integer,'label':text,'amount':money,'due_on':date})
quote=obj({'plan_id':integer,'plan_revision':integer,'name':text,'currency':currency,'student':obj({'id':identifier,'student_number':text,'display_name':text}),'start_on':date,'issued_on':date,'total':money,'schedule':array(schedule_line)})
invoice=obj({'id':identifier,'invoice_number':text,'student_id':identifier,'currency':currency,'status':text,'issued_on':date,'due_on':date,'position':identifier,'total':money,'paid':money,'balance':money})
assignment=obj({'id':identifier,'plan_id':identifier,'student_id':identifier,'plan_revision':identifier,'start_on':date,'issued_on':date,'snapshot':quote,'created_at':text,'invoices':array(invoice)})
assigned_row=obj({'id':identifier,'student_id':identifier,'start_on':date,'issued_on':date,'plan_revision':identifier,'created_at':text,'display_name':text})
custom=copy.deepcopy(doc['paths']['/fees/invoices']['post']['requestBody']['content']['application/json']['schema']['properties']['custom_forms'])
doc['paths'].update({
 '/fee-plans':{'get':op('List fee plans with bounded pagination and search',obj({'data':array(metadata),'meta':meta}),params=[param('page','query',integer),param('search','query',{'type':'string','maxLength':100})]),'post':op('Create a reusable installment schedule',obj({'id':integer,'revision':integer}),obj(terms))},
 '/fee-plans/{id}':{'get':op('Read current fee plan terms',obj({'plan':plan}),params=[param('id')]),'put':op('Edit or archive a plan using its current revision; assigned schedules are immutable snapshots',obj({'id':integer,'revision':integer}),obj({**terms,'revision':integer,'archived':{'type':'boolean'}},['revision']),[param('id')])},
 '/fee-plans/{id}/quote':{'post':op('Validate a learner and calculate exact installment dates/total without creating invoices',quote,obj(quote_input),[param('id')])},
 '/fee-plans/{id}/assign':{'post':op('Create all installment invoices, supplemental values and assignment atomically with safe retries',obj({'id':integer,'replayed':{'type':'boolean'}}),obj({**quote_input,'request_key':{'type':'string','pattern':'^[a-zA-Z0-9_-]{8,64}$'},'confirmed':{'const':True},'custom_forms':custom},list(quote_input)+['request_key','confirmed']),[param('id')])},
 '/fee-plans/{id}/assignments':{'get':op('List saved learner assignments for a fee plan',obj({'data':array(assigned_row),'meta':meta}),params=[param('id'),param('page','query',integer)])},
 '/fee-plans/assignments/{id}':{'get':op('Read original assigned terms and current invoice balances',obj({'assignment':assignment}),params=[param('id')])},
})
search=param('search','query',{'type':'string','maxLength':100,'description':'When supplied, including an empty string, returns up to 50 learner matches. Omit for the legacy full-list behavior.'})
students=doc['paths']['/fees/students']['get'];students['parameters']=[item for item in students.get('parameters',[]) if item.get('name')!='search']+[search]
target.write_text(yaml.safe_dump(doc,sort_keys=False,allow_unicode=True),encoding='utf-8')
