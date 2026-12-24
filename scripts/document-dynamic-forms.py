"""Regenerate dynamic form operations in the main OpenAPI document."""
import copy
from pathlib import Path
import yaml

target = Path(__file__).resolve().parents[1] / 'docs/api-v1.yaml'
document = yaml.safe_load(target.read_text(encoding='utf-8'))
roles = ['organization_owner','platform_admin','teacher','student','guardian','parent','accountant','librarian']
types = ['text','textarea','email','phone','url','number','currency','date','time','datetime','select','multiselect','radio','checkbox','upload','reference','repeatable']
role_list = {'type':'array','minItems':1,'items':{'type':'string','enum':roles}}
condition = {'type':'object','additionalProperties':False,'required':['field','equals'],'properties':{'field':{'type':'string'},'equals':{'type':['string','number','boolean','null']}}}
field = {'type':'object','additionalProperties':False,'required':['id','type','label'],'properties':{
    'id':{'type':'string','pattern':'^[a-z][a-z0-9_]{0,49}$'},'type':{'type':'string','enum':types},'label':{'type':'string','maxLength':180},
    'prefill':{'enum':['current_user_name','current_user_email']},'section':{'type':'string'},'width':{'enum':['full','half']},'required':{'type':'boolean'},'placeholder':{'type':'string','maxLength':300},'help':{'type':'string','maxLength':2000},
    'default':{'type':['string','number','boolean','array','null']},'options':{'type':'array','maxItems':100,'items':{'type':'object','required':['value','label'],'properties':{'value':{'type':'string'},'label':{'type':'string'}}}},
    'min':{'type':'number'},'max':{'type':'number'},'minLength':{'type':'integer','minimum':0,'maximum':16000},'maxLength':{'type':'integer','minimum':0,'maximum':16000},
    'visibleWhen':condition,'requiredWhen':condition,'viewRoles':{**role_list,'minItems':0},'editRoles':{**role_list,'minItems':0},'lookup':{'enum':['learners','programs','batches']},'maxRows':{'type':'integer','minimum':1,'maximum':10},
    'upload':{'type':'object','additionalProperties':False,'required':['types'],'properties':{'types':{'type':'array','minItems':1,'items':{'enum':['png','jpeg','webp','pdf','txt']}},'maxMb':{'type':'integer','minimum':1,'maximum':4},'maxFiles':{'type':'integer','minimum':1,'maximum':5},'imageWidth':{'type':'integer','minimum':1,'maximum':1600},'imageHeight':{'type':'integer','minimum':1,'maximum':1600},'requireScan':{'type':'boolean'}}}
}}
child = copy.deepcopy(field)
child['properties']['type']['enum'] = [item for item in types if item not in ['repeatable','upload']]
field['properties']['fields'] = {'type':'array','maxItems':10,'items':child}
definition = {'type':'object','additionalProperties':False,'required':['title','context','roles','sections','fields'],'properties':{
    'title':{'type':'string','minLength':1,'maxLength':180},'description':{'type':'string','maxLength':2000},'context':{'enum':['standalone','learner','admission','course','batch','invoice']},'roles':role_list,
    'sections':{'type':'array','maxItems':20,'items':{'type':'object','additionalProperties':False,'required':['id','title'],'properties':{'id':{'type':'string'},'title':{'type':'string','maxLength':180},'description':{'type':'string','maxLength':2000}}}},
    'review':{'enum':['none','manager']},'presentation':{'enum':['continuous','steps']},
    'fields':{'type':'array','maxItems':60,'items':field}
}}
security = [{'BearerAuth':[], 'TenantSlug':[]}]
def obj(properties, required=()): return {'type':'object','additionalProperties':False,'properties':properties,'required':list(required)}
integer = {'type':'integer','minimum':1}
record = {'type':'object'}
def operation(summary, body=None, response=record, params=(), multipart=False):
    result = {'summary':summary,'description':'Authenticated, tenant-scoped dynamic forms. Publishing creates immutable versions. Field/record access, assignment, upload policy and optimistic revisions are enforced on the server.','security':security,'parameters':list(params), 'responses':{'200':{'description':'Successful operation','content':{'application/json':{'schema':response}}}}}
    for status in [400,401,403,404,409,413,429,503]: result['responses'][str(status)] = {'description':{400:'Invalid schema, values or file',401:'Authentication required',403:'Role or administration permission denied',404:'Unavailable form, record or file',409:'Stale revision, version or conflicting retry',413:'Request body exceeds 300 KB',429:'Upload rate limit exceeded',503:'Required file processor or scanner unavailable'}[status]}
    if body: result['requestBody']={'required':True,'content':{'multipart/form-data' if multipart else 'application/json':{'schema':body}}}
    return result
def path_id(name): return {'name':name,'in':'path','required':True,'schema':integer}
page = {'name':'page','in':'query','schema':{'type':'integer','minimum':1}}
revision = {'type':'integer','minimum':1}
data_values = {'type':'object','description':'Values keyed by stable field IDs; validated against the pinned published schema. Maximum serialized size 256 KB.'}
paths = {
    '/forms/templates':{'get':operation('List curated education starting templates for workspace managers')},
    '/forms/unused-uploads':{'get':operation('List your unused uploads for storage cleanup',params=[page])},
    '/forms':{
        'get':operation('List published assigned forms, or manageable drafts',params=[page,{'name':'manage','in':'query','schema':{'enum':['0','1']}},{'name':'published','in':'query','schema':{'enum':['0','1']}},{'name':'context','in':'query','schema':{'type':'string'}},{'name':'search','in':'query','schema':{'type':'string','maxLength':100}}]),
        'post':operation('Create a workspace form or operator-only platform template',obj({'schema':definition,'scope':{'enum':['workspace','platform']}},['schema']))},
    '/forms/{formId}':{
        'get':operation('Read the published form and authorized draft/version history',params=[path_id('formId')]),
        'put':operation('Save draft, restore historical version, archive or assign a template',obj({'revision':revision,'schema':definition,'restore_version':integer,'workspace_ids':{'type':'array','maxItems':100,'items':integer},'archived':{'type':'boolean'}},['revision']),params=[path_id('formId')])},
    '/forms/{formId}/response-draft':{
        'get':operation('Read your private in-progress response with current field permissions',params=[path_id('formId')]),
        'put':operation('Save a partial response; validate supplied values but allow missing required fields',obj({'version_id':integer,'revision':{'type':'integer','minimum':0},'data':data_values,'entity_id':{'type':['integer','null']},'step':{'type':'integer','minimum':0,'maximum':20}},['version_id','revision','data','step']),params=[path_id('formId')]),
        'delete':operation('Discard your private response draft using its current revision',obj({'revision':revision},['revision']),params=[path_id('formId')])},
    '/forms/{formId}/publish':{'post':operation('Publish a validated immutable form version',obj({'revision':revision},['revision']),params=[path_id('formId')])},
    '/forms/lookups/{source}':{'get':operation('Search approved records under current teaching/workspace permissions',params=[{'name':'source','in':'path','required':True,'schema':{'enum':['learners','programs','batches']}},{'name':'search','in':'query','schema':{'type':'string','maxLength':100}}])},
    '/forms/{formId}/entries':{
        'get':operation('List permitted submission metadata, 25 per page',params=[path_id('formId'),page,{'name':'status','in':'query','schema':{'enum':['submitted','pending','approved','rejected','changes_requested']}},{'name':'entity_id','in':'query','schema':integer}]),
        'post':operation('Validate and save custom values with an idempotent request key',obj({'version_id':integer,'draft_revision':{'type':'integer','minimum':0},'request_key':{'type':'string','pattern':'^[a-zA-Z0-9_-]{8,64}$'},'data':data_values,'entity_id':{'type':['integer','null']}},['version_id','request_key','data']),params=[path_id('formId')])},
    '/forms/{formId}/prefill':{'get':operation('Get explicitly configured own-profile prefill values for editable visible fields',params=[path_id('formId')])},
    '/forms/{formId}/summary':{'get':operation('Count submissions by review status and private drafts in your workspace',params=[path_id('formId')])},
    '/forms/entries/{entryId}/review':{'post':operation('Another workspace manager approves, rejects or requests changes on a pending submission',obj({'revision':revision,'decision':{'enum':['approved','rejected','changes_requested']},'comment':{'type':'string','maxLength':2000}},['revision','decision']),params=[path_id('entryId')])},
    '/forms/entries/{entryId}':{
        'get':operation('Read permitted values and the original submission schema',params=[path_id('entryId')]),
        'put':operation('Edit using the original schema and current submission revision',obj({'revision':revision,'data':data_values},['revision','data']),params=[path_id('entryId')])},
    '/forms/{formId}/files':{'post':operation('Validate, normalize and privately store a custom upload',obj({'field_id':{'type':'string'},'entry_id':integer,'file':{'type':'string','format':'binary'}},['field_id','file']),params=[path_id('formId')],multipart=True)},
    '/forms/files/{fileId}':{
        'get':operation('Download a permitted private attachment',params=[path_id('fileId')]),
        'delete':operation('Delete an uploader-owned file only when no saved entry references it',params=[path_id('fileId')])},
    '/forms/files/{fileId}/info':{'get':operation('Read permitted filename, MIME, size and processing status',params=[path_id('fileId')])},
}
paths['/forms/files/{fileId}']['get']['responses']['200']['content'] = {mime:{'schema':{'type':'string','format':'binary'}} for mime in ['image/png','application/pdf','text/plain']}
identifier={'type':['integer','string']}
meta=obj({'page':{'type':'integer'},'per_page':{'type':'integer'},'total':{'type':'integer'}},['page','per_page','total'])
form_metadata=obj({'id':integer,'title':{'type':'string'},'context':{'type':'string'},'scope':{'enum':['workspace','platform']},'revision':revision,'archived':{'type':'boolean'}},['id','title','context','scope','revision','archived'])
nullable_definition={'anyOf':[definition,{'type':'null'}]}
list_item=copy.deepcopy(form_metadata)
list_item['properties'].update({'version_id':{'type':['integer','null']},'definition':nullable_definition})
list_item['required']+=['version_id','definition']
entry_metadata=obj({key:identifier for key in ['id','version_id','user_id','revision']})
entry_metadata['properties'].update({'entity_id':{'type':['string','integer','null']},'created_at':{'type':'string'},'updated_at':{'type':'string'},'status':{'enum':['submitted','pending','approved','rejected','changes_requested']}})
entry_metadata['required']=list(entry_metadata['properties'])
entry=copy.deepcopy(entry_metadata)
entry['properties'].update({'tenant_id':identifier,'form_id':identifier,'data':data_values,'review_comment':{'type':['string','null']},'reviewed_by':{'type':['string','integer','null']},'reviewed_at':{'type':['string','null']}})
entry['required']+=['tenant_id','form_id','data']
file_info=obj({'id':integer,'name':{'type':'string'},'bytes':{'type':'integer'},'mime':{'type':'string'},'processing':{'type':'string'}},['id','name','bytes','mime','processing'])
file_item=copy.deepcopy(file_info);file_item['properties'].update({'id':identifier,'bytes':identifier,'created_at':{'type':'string'}});file_item['required']+=['created_at']
def listing(item): return obj({'data':{'type':'array','items':item},'meta':meta},['data','meta'])
responses={
 ('/forms/{formId}/prefill','get'):obj({'data':data_values,'version_id':integer},['data','version_id']),
 ('/forms/{formId}/summary','get'):obj({'submissions':{'type':'integer'},'drafts':{'type':'integer'},'by_status':obj({key:{'type':'integer'} for key in ['submitted','pending','approved','rejected','changes_requested']})},['submissions','drafts','by_status']),
 ('/forms/entries/{entryId}/review','post'):obj({'id':integer,'revision':revision,'status':{'enum':['approved','rejected','changes_requested']}},['id','revision','status']),
 ('/forms/templates','get'):obj({'data':{'type':'array','items':obj({'id':{'type':'string'},'schema':definition},['id','schema'])}},['data']),
 ('/forms','get'):listing(list_item),('/forms','post'):obj({'id':integer,'revision':revision},['id','revision']),
 ('/forms/{formId}','get'):obj({'form':form_metadata,'version_id':{'type':['integer','null']},'definition':nullable_definition,'can_manage':{'type':'boolean'},'draft':definition,'versions':{'type':'array','items':obj({'id':identifier,'version_number':identifier,'created_at':{'type':'string'}},['id','version_number','created_at'])},'workspace_ids':{'type':'array','items':integer}},['form','version_id','definition','can_manage']),
 ('/forms/{formId}','put'):obj({'id':integer,'revision':revision},['id','revision']),
 ('/forms/{formId}/publish','post'):obj({'version_id':integer,'version_number':integer,'revision':revision},['version_id','version_number','revision']),
 ('/forms/{formId}/entries','get'):listing(entry_metadata),
 ('/forms/{formId}/entries','post'):obj({'id':integer,'revision':revision,'replayed':{'type':'boolean'}},['id','replayed']),
 ('/forms/entries/{entryId}','get'):obj({'entry':entry,'definition':definition},['entry','definition']),
 ('/forms/entries/{entryId}','put'):obj({'id':integer,'revision':revision},['id','revision']),
 ('/forms/lookups/{source}','get'):obj({'data':{'type':'array','maxItems':50,'items':obj({'id':identifier,'label':{'type':'string'}},['id','label'])}},['data']),
 ('/forms/{formId}/files','post'):file_info,('/forms/files/{fileId}/info','get'):file_info,
 ('/forms/files/{fileId}','delete'):obj({'deleted':{'const':True}},['deleted']),
 ('/forms/unused-uploads','get'):listing(file_item),
}
draft_row=obj({**{key:identifier for key in ['id','tenant_id','form_id','user_id','version_id','step','revision']},'entity_id':{'type':['string','integer','null']},'data':data_values,'updated_at':{'type':'string'}})
responses[('/forms/{formId}/response-draft','get')]=obj({'draft':{'anyOf':[draft_row,{'type':'null'}]},'definition':definition,'stale':{'type':'boolean'}},['draft'])
responses[('/forms/{formId}/response-draft','put')]=obj({'id':integer,'revision':revision,'updated_at':{'type':'string'}},['id','revision','updated_at'])
responses[('/forms/{formId}/response-draft','delete')]=obj({'deleted':{'const':True}},['deleted'])
for (path,method),response in responses.items():paths[path][method]['responses']['200']['content']={'application/json':{'schema':response}}
for key,value in paths.items(): document['paths'][key]=value
custom = {'type':'object','description':'Atomic supplemental form values for core record creation. Unknown forms/fields and stale versions are rejected.','additionalProperties':obj({'version_id':integer,'data':data_values},['version_id','data'])}
for key in ['/students','/courses','/admissions','/fees/invoices']:
    document['paths'][key]['post']['requestBody']['content']['application/json']['schema']['properties']['custom_forms']=custom
school_schema=document['paths']['/school/{record}']['post']['requestBody']['content']['application/json']['schema']
for variant in school_schema.get('oneOf',[]):
    if 'class_id' in variant.get('properties',{}): variant['properties']['custom_forms']=custom
target.write_text(yaml.safe_dump(document,sort_keys=False,allow_unicode=True),encoding='utf-8')
