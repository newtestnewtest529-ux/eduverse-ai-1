"""Document the enquiry journey and extend existing admission contracts."""
import copy
from pathlib import Path
import yaml

target=Path(__file__).resolve().parents[1]/'docs/api-v1.yaml'
doc=yaml.safe_load(target.read_text(encoding='utf-8'))
paths=doc['paths']; integer={'type':'integer','minimum':1}; identifier={'type':['integer','string']}; nullable_id={'type':['integer','string','null']}; text={'type':'string'}; nullable_text={'type':['string','null']}
def obj(properties,required=None):return {'type':'object','additionalProperties':False,'properties':properties,'required':list(properties) if required is None else required}
def array(items):return {'type':'array','items':items}
def param(name,kind='path',schema=integer):return {'name':name,'in':kind,'required':kind=='path','schema':schema}
def op(summary,response,body=None,params=(),public=False,created=False):
    result={'summary':summary,'security':[] if public else [{'BearerAuth':[],'TenantSlug':[]}],'parameters':list(params),'responses':{'200':{'description':'Success','content':{'application/json':{'schema':response}}}}}
    if created:result['responses']['201']=copy.deepcopy(result['responses']['200'])
    for code,description in [(400,'Invalid fields, consent or mapping'),(401,'Authentication required'),(403,'Insufficient role or module access'),(404,'Unavailable resource'),(409,'Stale revision or incompatible workflow state'),(413,'Request exceeds 100 KB'),(429,'Public request limit exceeded')]:result['responses'][str(code)]={'description':description}
    if body:result['requestBody']={'required':True,'content':{'application/json':{'schema':body}}}
    return result
definition=copy.deepcopy(paths['/forms']['post']['requestBody']['content']['application/json']['schema']['properties']['schema'])
public_definition=copy.deepcopy(definition);public_definition['properties']['roles']={'const':['public']}
public_field=public_definition['properties']['fields']['items'];public_field['properties']['type']['enum']=[value for value in public_field['properties']['type']['enum'] if value not in ['upload','reference','repeatable']]
for key in ['viewRoles','editRoles']:public_field['properties'][key]={'const':['public']}
mapping=obj({key:text for key in ['name','email','phone','program']},['name','email'])
faq=obj({'question':{'type':'string','minLength':1,'maxLength':180},'answer':{'type':'string','minLength':1,'maxLength':1000}})
faqs={**array(faq),'maxItems':20}
assistant=obj({'enabled':{'type':'boolean'},'faqs':faqs})
assistant.update({'if':{'properties':{'enabled':{'const':True}}},'then':{'properties':{'faqs':{'minItems':1}}}})
config=obj({'version_id':integer,'fields':array(text),'mapping':mapping,'consent_text':{'type':'string','minLength':10,'maxLength':1000},'assistant':assistant},['version_id','fields','mapping','consent_text'])
publication=obj({**{key:identifier for key in ['id','tenant_id','form_id','revision']},'slug':text,'config':config,'enabled':identifier,'expires_at':nullable_text,'updated_at':text})
publication_body=obj({'revision':{'type':'integer','minimum':0},'version_id':integer,'slug':{'type':'string','pattern':'^[a-z][a-z0-9-]{2,79}$'},'enabled':{'type':'boolean'},'expires_at':nullable_text,'fields':{'type':'array','minItems':1,'maxItems':60,'uniqueItems':True,'items':text},'mapping':mapping,'consent_text':{'type':'string','minLength':10,'maxLength':1000},'assistant':assistant},['revision','slug','enabled','fields','mapping','consent_text'])
public_response=obj({'institution':text,'definition':public_definition,'version_id':integer,'publication_revision':integer,'consent_text':text,'assistant_faqs':faqs},['institution','definition','version_id','publication_revision','consent_text'])
receive_body=obj({'version_id':integer,'publication_revision':integer,'request_key':{'type':'string','pattern':'^[a-zA-Z0-9_-]{8,64}$'},'data':{'type':'object'},'consent':{'const':True},'marketing_opt_in':{'type':'boolean','default':False},'source':{'type':'string','maxLength':100},'website':{'const':''}},['version_id','publication_revision','request_key','data','consent'])
stage={'enum':['new','contacted','counselled','closed','converted']}
row=obj({**{key:identifier for key in ['id','revision']},'contact_name':text,'email':text,'program':text,'status':stage,'assigned_to':nullable_id,'follow_up_at':nullable_text,'application_id':nullable_id,'created_at':text})
full_row=copy.deepcopy(row);full_row['properties'].update({**{key:identifier for key in ['tenant_id','publication_id','version_id','marketing_opt_in']},'phone':nullable_text,'data':{'type':'object'},'consent_at':text,'consent_text':text,'source':text,'updated_at':text});full_row['required']=list(full_row['properties'])
meta=obj({'page':integer,'per_page':integer,'total':{'type':'integer','minimum':0}})
application_link=obj({'id':identifier,'application_number':text,'status':{'enum':['submitted','admitted','rejected']},'enrollment_id':nullable_id})
event=obj({'kind':text,'note':nullable_text,'actor_user_id':nullable_id,'created_at':text})
convert_body=copy.deepcopy(paths['/admissions']['post']['requestBody']['content']['application/json']['schema'])
doc_types={'type':'array','maxItems':3,'uniqueItems':True,'items':{'enum':['identity','academic_record','other']}}
convert_body['properties'].update({'enquiry_revision':integer,'required_document_types':doc_types});convert_body['required']=list(set(convert_body.get('required',[])+['enquiry_revision']))
conversion=obj({'id':identifier,'application_number':text,'status':text,'tracking_code':{'type':'string','pattern':'^[a-f0-9]{48}$'},'replayed':{'type':'boolean'}},['id','application_number','status'])
paths.update({
 '/forms/{formId}/enquiry-publication':{'get':op('Read workspace enquiry publication configuration',obj({'publication':{'anyOf':[publication,{'type':'null'}]},'assistant_allowed':{'type':'boolean'}},['publication']),params=[param('formId')]),'put':op('Explicitly publish selected ordinary fields as a public enquiry form',obj({'revision':integer,'enabled':{'type':'boolean'},'path':text}),publication_body,[param('formId')])},
 '/public-enquiries/{workspace}/{slug}':{'get':op('Read an enabled version-approved public enquiry form',public_response,params=[param('workspace',schema=text),param('slug',schema=text)],public=True),'post':op('Receive consented public enquiry with safe retries and active-contact deduplication',obj({'accepted':{'const':True},'reference':{'type':'string','pattern':'^[a-f0-9]{32}$'}}),receive_body,[param('workspace',schema=text),param('slug',schema=text)],True)},
 '/enquiries':{'get':op('List scoped enquiries and stage counts, including due follow-ups',obj({'data':array(row),'meta':meta,'stages':obj({key:{'type':'integer','minimum':0} for key in stage['enum']})}),params=[param('page','query',integer),param('status','query',stage),param('search','query',{'type':'string','maxLength':100}),param('due','query',{'enum':['0','1']})])},
 '/enquiries/staff':{'get':op('List up to 100 active workspace managers/teachers for assignment',obj({'data':array(obj({'id':identifier,'display_name':text,'role':{'enum':['organization_owner','platform_admin','teacher']}}))}))},
 '/enquiries/{id}':{'get':op('Read an authorized enquiry, current field permissions, history and application link',obj({'enquiry':full_row,'definition':definition,'events':array(event),'application':{'anyOf':[application_link,{'type':'null'}]}}),params=[param('id')]),'put':op('Save scoped counselling, assignment and follow-up with optimistic revision',obj({'id':integer,'revision':integer,'status':stage}),obj({'revision':integer,'status':stage,'assigned_to':{'type':['integer','null']},'follow_up_at':nullable_text,'note':{'type':'string','maxLength':2000}},['revision']),[param('id')])},
 '/enquiries/{id}/convert':{'post':op('Convert a counselled enquiry to an application transactionally; identical retries return the linked application',conversion,convert_body,[param('id')],created=True)},
 '/admissions/{id}/tracking-code':{'post':op('Rotate applicant access code, revoking the previous code',obj({'tracking_code':{'type':'string','pattern':'^[a-f0-9]{48}$'}}),params=[param('id')])},
 '/admissions/{id}/document-requirements':{'put':op('Update a submitted application checklist if expected requirements still match',obj({'required_document_types':doc_types}),obj({'expected':doc_types,'required':doc_types}),[param('id')])},
 '/admissions/{id}/documents/{documentId}/review':{'post':op('Accept or reject a pending-application document with revision protection and review history',obj({'id':integer,'revision':integer,'status':{'enum':['accepted','rejected']}}),obj({'revision':integer,'status':{'enum':['accepted','rejected']},'note':{'type':'string','maxLength':2000}},['revision','status']),[param('id'),param('documentId')])},
})
paths['/admissions']['post']['requestBody']['content']['application/json']['schema']['properties']['required_document_types']=doc_types
checklist=array(obj({'type':{'enum':['identity','academic_record','other']},'accepted':{'type':'boolean'}}))
details=paths['/admissions/{id}']['get']['responses']['200']['content']['application/json']['schema']
details['properties']['data']['properties']['required_document_types']=doc_types
details['properties'].update({'checklist':checklist,'document_reviews':array(obj({'document_id':identifier,'status':text,'note':nullable_text,'original_name':text,'created_at':text}))})
details['properties']['documents']['items']['properties'].update({'review_status':{'enum':['pending','accepted','rejected']},'review_note':nullable_text,'revision':identifier,'reviewed_at':nullable_text})
public_doc=obj({'id':identifier,'document_type':text,'original_name':text,'review_status':{'enum':['pending','accepted','rejected']},'review_note':nullable_text,'revision':identifier})
paths['/public-admissions/status']['post']['responses']['200']['content']={'application/json':{'schema':obj({'application_number':text,'status':text,'submitted_at':text,'reviewed_at':nullable_text,'checklist':checklist,'documents':array(public_doc)},['application_number','status','submitted_at','reviewed_at'])}}
status_request=paths['/public-admissions/status']['post'].setdefault('requestBody',{'required':True,'content':{'application/json':{'schema':obj({'tenant':text,'tracking_code':text})}}})
status_request['content']['application/json']['schema'].setdefault('properties',{})['include_documents']={'type':'boolean','default':False,'description':'Explicitly request document checklist/feedback using the private tracking code; omitted preserves the original status-only response.'}
upload=paths['/public-admissions/documents']['post'].get('requestBody',{}).get('content',{}).get('multipart/form-data',{}).get('schema')
if upload:upload.setdefault('properties',{}).update({'replace_document_id':integer,'replace_revision':integer})
target.write_text(yaml.safe_dump(doc,sort_keys=False,allow_unicode=True),encoding='utf-8')
