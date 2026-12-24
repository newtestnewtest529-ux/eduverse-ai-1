"""Extend API contracts for atomic admission completion and applicant fee review."""
from pathlib import Path
import copy
import yaml
p=Path('docs/api-v1.yaml');doc=yaml.safe_load(p.read_text(encoding='utf-8'));paths=doc['paths']
def obj(props,required=None):return {'type':'object','additionalProperties':False,'properties':props,'required':list(props) if required is None else required}
integer={'type':'integer','minimum':1};nullable={'type':['integer','string','null']};boolean={'type':'boolean'}
quote=copy.deepcopy(paths['/fee-plans/{id}/quote']['post']);quote['summary']='Review an applicant installment schedule before creating a learner or invoices';quote['description']='Admission manager and Finance entitlement required. Application must still be submitted. Creates no records.'
body=quote['requestBody']['content']['application/json']['schema'];body['properties'].pop('student_id');body['properties']['plan_id']=integer;body['required']=['plan_id','revision','start_on','issued_on']
response=quote['responses']['200']['content']['application/json']['schema'];response['properties'].pop('student');response['properties']['applicant_name']={'type':'string'};response['required']=[key for key in response['required'] if key!='student']+['applicant_name']
paths['/admissions/{id}/fee-quote']={'post':quote}
decision=paths['/admissions/{id}/decision']['post'];decision['description']='Optionally creates a reviewed fee-plan assignment and all invoices in the same transaction as learner creation/enrollment. Repeating an identical completed request with its request_key returns the original result; changed or separately keyed decisions conflict. Finance must be enabled when fee_plan is supplied. Admission alone remains supported.'
body=decision['requestBody']['content']['application/json']['schema'];custom=copy.deepcopy(paths['/fees/invoices']['post']['requestBody']['content']['application/json']['schema']['properties']['custom_forms'])
body['properties'].update({'request_key':{'type':'string','pattern':'^[a-zA-Z0-9_-]{8,64}$'},'custom_forms':custom,'fee_plan':obj({'plan_id':integer,'revision':integer,'start_on':{'type':'string','format':'date'},'issued_on':{'type':'string','format':'date'},'confirmed':{'const':True},'custom_forms':custom},['plan_id','revision','start_on','issued_on','confirmed'])})
response=decision['responses']['200']['content']['application/json']['schema'];response['properties'].update({'fee_plan_assignment_id':nullable,'replayed':boolean})
show=paths['/admissions/{id}']['get']['responses']['200']['content']['application/json']['schema'];show['properties']['completion']=obj({'needs_learner_account':boolean,'account_conflict':boolean,'student_id':nullable,'finance_enabled':boolean,'fee_plan_assignment_id':nullable})
p.write_text(yaml.safe_dump(doc,sort_keys=False,allow_unicode=True,width=110),encoding='utf-8')
