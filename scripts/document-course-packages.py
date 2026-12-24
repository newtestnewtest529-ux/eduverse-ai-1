"""Document native content package export and reviewed draft import."""
from pathlib import Path
import yaml
p=Path('docs/api-v1.yaml');d=yaml.safe_load(p.read_text(encoding='utf-8'))
def obj(props,required=None):return {'type':'object','additionalProperties':False,'properties':props,'required':list(props) if required is None else required}
id={'type':'integer','minimum':1};count={'type':'integer','minimum':0};text={'type':'string'};token={'type':'string','pattern':'^[a-f0-9]{64}$'}
lesson=obj({'title':{'type':'string','minLength':1,'maxLength':180},'content_type':{'enum':['text','resource','blocks','video_placeholder']},'content':{'type':'string','minLength':1,'maxLength':16000}})
module=obj({'title':{'type':'string','minLength':1,'maxLength':180},'lessons':{'type':'array','maxItems':500,'items':lesson}})
package=obj({'format':{'const':'eduverse.course'},'version':{'const':1},'title':{'type':'string','minLength':1,'maxLength':180},'description':{'type':'string','maxLength':10000},'modules':{'type':'array','minItems':1,'maxItems':100,'items':module}})
summary=obj({'modules':id,'lessons':count,'video_placeholders':count,'external_links':count,'module_preview':{'type':'array','items':obj({'title':text,'lessons':count})}})
result=obj({'id':id,'replayed':{'type':'boolean'},'module_ids':{'type':'array','minItems':1,'items':id},'modules':id,'lessons':count,'video_placeholders':count,'imported_at':{'type':'string','format':'date-time'}})
def op(summary,response,body=None):
 r={'summary':summary,'description':'Current course instructor or workspace manager required. Native JSON v1 only; not SCORM/LTI/ZIP. At most 8 MB, 100 modules and 500 total lessons. User data, grades, quizzes, assignments, classroom links and asset binaries are excluded. Private video lessons become text reattachment placeholders. External resource URLs are retained.','security':[{'BearerAuth':[],'TenantSlug':[]}],'parameters':[{'name':'courseId','in':'path','required':True,'schema':id}],'responses':{'200':{'description':'Success','content':{'application/json':{'schema':response}}}}}
 for code,desc in [(400,'Invalid JSON, format version, title, lesson or package properties'),(401,'Authentication required'),(403,'Current course author permission required'),(404,'Course unavailable in this workspace'),(409,'Stale target review, conflicting retry, duplicate package or insufficient module positions'),(413,'Package/request bounds exceeded')]:r['responses'][str(code)]={'description':desc}
 if body:r['requestBody']={'required':True,'content':{'application/json':{'schema':body}}}
 return r
export=op('Export a consistent author-only snapshot of portable course lesson content',obj({'package':package,'summary':summary}))
preview=op('Validate a native content package and preview appending draft modules without changing content',obj({'package_hash':token,'review_token':token,'target_title':text,'summary':summary,'import_as_drafts':{'const':True}}),obj({'package':package}))
apply=op('Append reviewed modules/lessons atomically as drafts with duplicate and retry protection',result,obj({'package':package,'review_token':token,'request_key':{'type':'string','pattern':'^[a-zA-Z0-9_-]{8,64}$'},'confirmed':{'const':True}}));apply['description']+=' Requires the preview review_token for the current target course/module layout. Existing content, title, memberships and progress are retained. Identical retries return the original receipt; changed requests or an already imported normalized package conflict. Imported content must be reviewed/published separately.'
d['paths']['/learning/courses/{courseId}/content-package']={'get':export}
d['paths']['/learning/courses/{courseId}/content-import/preview']={'post':preview}
d['paths']['/learning/courses/{courseId}/content-import']={'post':apply}
p.write_text(yaml.safe_dump(d,sort_keys=False,allow_unicode=True,width=110),encoding='utf-8')
