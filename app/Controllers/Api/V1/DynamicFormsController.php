<?php
namespace App\Controllers\Api\V1;

use App\Services\{AuthService,DynamicForms,DynamicFormSchema};
use CodeIgniter\RESTful\ResourceController;
use DomainException;

final class DynamicFormsController extends ResourceController
{
    protected $format = 'json';
    private function identity(): array { $this->response->setHeader('Cache-Control','no-store'); $identity=(new AuthService())->authenticate($this->request);if(!$identity)throw new DomainException('Authentication required.',401);return $identity; }
    private function run(callable $work, bool $transaction = false)
    {
        $db = db_connect(); $committed = false;
        if ($transaction && !$db->transBegin()) return $this->failServerError('The form change could not start.');
        try {
            $result = $work($this->identity(),$db);
            if ($transaction) { $committed = $db->transStatus() && $db->transCommit(); if (!$committed) return $this->failServerError('The form change could not be saved.'); }
            return $this->respond($result);
        } catch (DomainException $error) { return $this->fail($error->getMessage(),$error->getCode() ?: 400); }
        finally { if ($transaction && !$committed) $db->transRollback(); }
    }
    private function body(array $allowed): array
    {
        if(strlen($this->request->getBody())>300*1024)throw new DomainException('Form request exceeds 300 KB.',413);
        $data = $this->request->getJSON(true);
        if (!is_array($data) || array_diff(array_keys($data),$allowed)) throw new DomainException('Unsupported request properties.',400);
        return $data;
    }
    public function index()
    {
        return $this->run(function($identity,$db) {
            $manage = $this->request->getGet('manage') === '1';
            $query = $db->table('dynamic_forms f')->select('f.*')->orderBy('f.id','DESC');
            if ($manage) {
                if (!DynamicForms::manager($identity)) throw new DomainException('Form administration requires a workspace owner/admin.',403);
                if (!AuthService::isPlatformOperator($identity)) $query->where(['f.tenant_id'=>$identity['tenant_id'],'f.scope'=>'workspace']);
            } else $query->join('dynamic_form_assignments a','a.form_id=f.id')->join('dynamic_form_versions v','v.id=f.published_version_id AND v.form_id=f.id')->where(['a.tenant_id'=>$identity['tenant_id'],'a.enabled'=>1,'f.archived'=>0])->where("JSON_CONTAINS(v.definition,JSON_QUOTE(".$db->escape($identity['role'])."),'$.roles') = 1",null,false);
            if($this->request->getGet('published')==='1')$query->where('f.published_version_id IS NOT NULL');
            if ($context = $this->request->getGet('context')) $query->where('f.context',$context);
            if($search=$this->request->getGet('search')){if(!is_string($search)||mb_strlen($search)>100)throw new DomainException('Search must be at most 100 characters.',400);$query->like('f.title',$search);}
            if(!$manage)foreach(['invoice'=>'finance','admission'=>'admissions'] as $context=>$module)if(!\App\Services\ModuleAccess::enabled($identity['tenant_id'],$module))$query->where('f.context !=',$context);
            $page = max(1,(int)$this->request->getGet('page')); $total = (clone $query)->countAllResults();
            $rows = $query->limit(25,($page-1)*25)->get()->getResultArray(); $result = [];
            foreach ($rows as $row) {
                $schema = $row['published_version_id'] ? DynamicForms::version((int)$row['published_version_id'])['definition'] : null;
                if (!$manage && !in_array($identity['role'],$schema['roles'],true)) continue;
                $result[] = ['id'=>(int)$row['id'],'title'=>$row['title'],'context'=>$row['context'],'scope'=>$row['scope'],'revision'=>(int)$row['revision'],'archived'=>(bool)$row['archived'],'version_id'=>$row['published_version_id'] ? (int)$row['published_version_id'] : null,'definition'=>$schema ? DynamicForms::forRole($schema,$identity['role']) : null];
            }
            return ['data'=>$result,'meta'=>['page'=>$page,'per_page'=>25,'total'=>$total]];
        });
    }
    public function prefill($id)
    {
        return $this->run(function($identity,$db)use($id){
            $form=DynamicForms::form($identity,(int)$id);
            $schema=DynamicForms::version((int)$form['published_version_id'])['definition'];
            if(!in_array($identity['role'],$schema['roles'],true))throw new DomainException('Your role cannot fill this form.',403);
            $user=$db->table('users')->select('display_name,email')->where(['id'=>$identity['user_id'],'tenant_id'=>$identity['tenant_id']])->get()->getRowArray();
            $values=[];
            foreach($schema['fields'] as $field){
                $key=['current_user_name'=>'display_name','current_user_email'=>'email'][$field['prefill']??'']??null;
                if($key&&in_array($identity['role'],$field['editRoles'],true)&&in_array($identity['role'],$field['viewRoles'],true)&&!isset($field['visibleWhen'])&&isset($user[$key]))$values[$field['id']]=$user[$key];
            }
            return ['data'=>(object)$values,'version_id'=>(int)$form['published_version_id']];
        });
    }
    public function templates()
    {
        return $this->run(function($identity){
            if(!DynamicForms::manager($identity))throw new DomainException('Form templates require a workspace owner/admin.',403);
            return ['data'=>\App\Services\EducationFormTemplates::all()];
        });
    }
    public function create()
    {
        return $this->run(function($identity,$db) {
            if (!DynamicForms::manager($identity)) throw new DomainException('Form administration requires a workspace owner/admin.',403);
            $data = $this->body(['schema','scope']); $scope = $data['scope'] ?? 'workspace';
            if (!in_array($scope,['workspace','platform'],true) || ($scope === 'platform' && !AuthService::isPlatformOperator($identity))) throw new DomainException('Platform templates require a deployment operator.',403);
            $schema = DynamicFormSchema::definition($data['schema'] ?? null);
            $db->table('dynamic_forms')->insert(['tenant_id'=>$identity['tenant_id'],'scope'=>$scope,'title'=>$schema['title'],'context'=>$schema['context'],'draft'=>json_encode($schema,JSON_THROW_ON_ERROR),'created_by'=>$identity['user_id'],'created_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s')]);
            $id = (int)$db->insertID();
            $db->table('dynamic_form_assignments')->insert(['form_id'=>$id,'tenant_id'=>$identity['tenant_id']]);
            DynamicForms::audit($identity,'form.created',$id); return ['id'=>$id,'revision'=>1];
        },true);
    }
    public function show($id = null)
    {
        return $this->run(function($identity,$db) use($id) {
            $raw = $db->table('dynamic_forms')->where('id',$id)->get()->getRowArray();
            if (!$raw) throw new DomainException('Form not found.',404);
            $manage = DynamicForms::manages($identity,$raw);
            $form = DynamicForms::form($identity,(int)$id,$manage);
            $published = $form['published_version_id'] ? DynamicForms::version((int)$form['published_version_id']) : null;
            $result = ['form'=>['id'=>(int)$form['id'],'title'=>$form['title'],'context'=>$form['context'],'scope'=>$form['scope'],'revision'=>(int)$form['revision'],'archived'=>(bool)$form['archived']], 'version_id'=>$published ? (int)$published['id'] : null,'definition'=>$published ? DynamicForms::forRole($published['definition'],$identity['role']) : null,'can_manage'=>$manage];
            if ($manage) {
                $result['draft'] = json_decode($form['draft'],true,512,JSON_THROW_ON_ERROR);
                $result['versions'] = $db->table('dynamic_form_versions')->select('id,version_number,created_at')->where('form_id',$id)->orderBy('version_number','DESC')->get(50)->getResultArray();
                $result['workspace_ids'] = array_map('intval',array_column($db->table('dynamic_form_assignments')->where(['form_id'=>$id,'enabled'=>1])->get()->getResultArray(),'tenant_id'));
            }
            return $result;
        });
    }
    public function update($id = null)
    {
        return $this->run(function($identity,$db) use($id) {
            $form = DynamicForms::form($identity,(int)$id,true);
            $locked = $db->query('SELECT revision FROM dynamic_forms WHERE id=? FOR UPDATE',[$id])->getRowArray();
            $data = $this->body(['revision','schema','restore_version','workspace_ids','archived']);
            if (!is_int($data['revision'] ?? null) || $data['revision'] !== (int)$locked['revision']) throw new DomainException('This form changed. Reload before saving.',409);
            $changes = ['revision'=>$data['revision']+1,'updated_at'=>gmdate('Y-m-d H:i:s')];
            if (isset($data['schema']) || isset($data['restore_version'])) {
                if (isset($data['restore_version'])) { if(!is_int($data['restore_version'])||$data['restore_version']<1)throw new DomainException('Choose a valid version ID.',400);$version=DynamicForms::version($data['restore_version']); if ((int)$version['form_id'] !== (int)$id) throw new DomainException('Version not found.',404); $schema=$version['definition']; }
                else $schema=DynamicFormSchema::definition($data['schema']);
                if ($form['published_version_id'] && $schema['context'] !== $form['context']) throw new DomainException('A published form cannot change its linked record context.',409);
                $changes += ['draft'=>json_encode($schema,JSON_THROW_ON_ERROR),'title'=>$schema['title'],'context'=>$schema['context']];
            }
            if (array_key_exists('archived',$data)) { if (!is_bool($data['archived'])) throw new DomainException('Archive must be true or false.',400); $changes['archived']=(int)$data['archived']; }
            if (isset($data['workspace_ids'])) {
                $ids=$data['workspace_ids'];
                if (!is_array($ids) || !array_is_list($ids) || count($ids)>100 || array_filter($ids,fn($v)=>!is_int($v)||$v<1)) throw new DomainException('Assign up to 100 valid workspace IDs.',400);
                if ($form['scope'] !== 'platform' && $ids !== [(int)$form['tenant_id']]) throw new DomainException('Workspace forms cannot be assigned to other institutions.',403);
                if ($form['scope'] === 'platform' && !AuthService::isPlatformOperator($identity)) throw new DomainException('Only deployment operators assign platform templates.',403);
                foreach ($ids as $tenant) if (!$db->table('tenants')->where('id',$tenant)->countAllResults()) throw new DomainException('An assigned workspace does not exist.',404);
                $db->table('dynamic_form_assignments')->where('form_id',$id)->delete();
                foreach (array_unique($ids) as $tenant) $db->table('dynamic_form_assignments')->insert(['form_id'=>$id,'tenant_id'=>$tenant]);
            }
            $db->table('dynamic_forms')->where('id',$id)->update($changes); DynamicForms::audit($identity,'form.draft_updated',(int)$id,['revision'=>$changes['revision']]+array_intersect_key($data,array_flip(['workspace_ids','archived','restore_version'])));
            return ['id'=>(int)$id,'revision'=>$changes['revision']];
        },true);
    }
    public function publish($id)
    {
        return $this->run(function($identity,$db) use($id) {
            DynamicForms::form($identity,(int)$id,true);
            $form=$db->query('SELECT * FROM dynamic_forms WHERE id=? FOR UPDATE',[$id])->getRowArray();
            $data=$this->body(['revision']);
            if (($data['revision'] ?? null) !== (int)$form['revision']) throw new DomainException('This form changed. Reload before publishing.',409);
            $schema=DynamicFormSchema::definition(json_decode($form['draft'],true,512,JSON_THROW_ON_ERROR));
            if (!$schema['fields']) throw new DomainException('Add at least one field before publishing.',400);
            $contextRoles=match($schema['context']){'course'=>['organization_owner','platform_admin','teacher'],'invoice'=>['organization_owner','platform_admin','accountant'],default=>['organization_owner','platform_admin']};
            if ($schema['context'] !== 'standalone' && array_diff($schema['roles'],$contextRoles)) throw new DomainException('The selected roles cannot create or supplement this core record type.',400);
            foreach($schema['fields'] as $field)if($field['type']==='upload'&&($field['upload']['requireScan']??false)&&!env('EDUVERSE_CLAMAV_HOST'))throw new DomainException('Configure ClamAV before publishing a field that requires antivirus scanning.',400);
            $types = function($fields,$prefix='') use (&$types) { $result=[]; foreach($fields as $field) { $key=$prefix.$field['id']; $result[$key]=$field['type']; if($field['type']==='repeatable') $result += $types($field['fields'],$key.'.'); } return $result; };
            $currentTypes=$types($schema['fields']);
            $newTypes=$currentTypes;
            foreach($db->table('dynamic_form_field_registry')->where('form_id',$id)->whereIn('field_path',array_keys($currentTypes))->get()->getResultArray() as $old){if($currentTypes[$old['field_path']]!==$old['field_type'])throw new DomainException('A published field ID cannot change type. Retire it and add a new field.',409);unset($newTypes[$old['field_path']]);}
            if($newTypes)$db->table('dynamic_form_field_registry')->insertBatch(array_map(fn($path,$type)=>['form_id'=>$id,'field_path'=>$path,'field_type'=>$type],array_keys($newTypes),array_values($newTypes)));
            $number=(int)($db->table('dynamic_form_versions')->selectMax('version_number','n')->where('form_id',$id)->get()->getRowArray()['n'] ?? 0)+1;
            $db->table('dynamic_form_versions')->insert(['form_id'=>$id,'version_number'=>$number,'definition'=>json_encode($schema,JSON_THROW_ON_ERROR),'created_by'=>$identity['user_id'],'created_at'=>gmdate('Y-m-d H:i:s')]);
            $version=(int)$db->insertID();
            $db->table('dynamic_forms')->where('id',$id)->update(['published_version_id'=>$version,'revision'=>(int)$form['revision']+1,'archived'=>0,'updated_at'=>gmdate('Y-m-d H:i:s')]);
            DynamicForms::audit($identity,'form.published',(int)$id,['version_id'=>$version,'version_number'=>$number]); return ['version_id'=>$version,'version_number'=>$number,'revision'=>(int)$form['revision']+1];
        },true);
    }
    public function lookup($kind)
    {
        return $this->run(function($identity) use($kind) { $query=DynamicForms::referenceQuery($identity,$kind); $search=mb_substr((string)$this->request->getGet('search'),0,100); if($search!=='') $query->like($kind==='learners'?'u.display_name':'p.name',$search); return ['data'=>$query->orderBy('p.id','DESC')->get(50)->getResultArray()]; });
    }
    public function entries($id)
    {
        return $this->run(function($identity,$db) use($id) {
            DynamicForms::form($identity,(int)$id,false,true); $query=$db->table('dynamic_form_entries')->select('id,version_id,user_id,entity_id,revision,status,created_at,updated_at')->where(['tenant_id'=>$identity['tenant_id'],'form_id'=>$id]);
            if(!DynamicForms::manager($identity)) $query->where('user_id',$identity['user_id']);
            if($status=$this->request->getGet('status')){if(!is_string($status)||!in_array($status,['submitted','pending','approved','rejected','changes_requested'],true))throw new DomainException('Choose a supported submission status.',400);$query->where('status',$status);}
            if($entity=$this->request->getGet('entity_id')){if(!is_string($entity)||!ctype_digit($entity))throw new DomainException('Choose a valid linked record ID.',400);$query->where('entity_id',(int)$entity);}
            $page=max(1,(int)$this->request->getGet('page')); $total=(clone $query)->countAllResults(); return ['data'=>$query->orderBy('id','DESC')->limit(25,($page-1)*25)->get()->getResultArray(),'meta'=>['page'=>$page,'per_page'=>25,'total'=>$total]];
        });
    }
    public function entry($id)
    {
        return $this->run(function($identity) use($id) {
            $entry=DynamicForms::entry($identity,(int)$id); $version=DynamicForms::secureVersion((int)$entry['form_id'],(int)$entry['version_id']);
            unset($entry['request_hash'],$entry['request_key']);
            $entry['data']=(object)DynamicFormSchema::redact($version['definition']['fields'],$entry['data'],$identity['role']);
            return ['entry'=>$entry,'definition'=>DynamicForms::forRole($version['definition'],$identity['role'])];
        });
    }
    public function submit($id)
    {
        return $this->run(function($identity,$db) use($id) {
            $form=DynamicForms::form($identity,(int)$id);
            $db->query('SELECT id FROM dynamic_forms WHERE id=? FOR UPDATE',[$id])->getRowArray();
            $form=DynamicForms::form($identity,(int)$id);
            $data=$this->body(['version_id','data','entity_id','request_key','draft_revision']);
            if(!is_string($data['request_key']??null)||!preg_match('/\A[a-zA-Z0-9_-]{8,64}\z/',$data['request_key'])) throw new DomainException('Supply a stable request key for safe retries.',400);
            $old=$db->table('dynamic_form_entries')->where(['tenant_id'=>$identity['tenant_id'],'form_id'=>$id,'request_key'=>$data['request_key']])->get()->getRowArray();
            $hash=hash('sha256',json_encode([$data['version_id']??null,$data['entity_id']??null,$data['data']??[]],JSON_THROW_ON_ERROR));
            if($old) { if((int)$old['user_id']!==(int)$identity['user_id'] || !hash_equals($old['request_hash'],$hash)) throw new DomainException('Request key conflict: reuse the key only for an identical request.',409); return ['id'=>(int)$old['id'],'replayed'=>true]; }
            if(($data['version_id']??null)!==(int)$form['published_version_id']) throw new DomainException('The published form changed. Reload before submitting.',409);
            $version=DynamicForms::version((int)$form['published_version_id']); $schema=$version['definition'];
            if(!in_array($identity['role'],$schema['roles'],true)) throw new DomainException('Your role cannot submit this form.',403);
            $entity=DynamicForms::entity($identity,$schema['context'],$data['entity_id']??null);
            if($entity && $db->table('dynamic_form_entries')->where(['tenant_id'=>$identity['tenant_id'],'form_id'=>$id,'entity_id'=>$entity])->countAllResults()) throw new DomainException('This record already has values. Open its saved submission to edit.',409);
            $values=DynamicFormSchema::validate($schema['fields'],$data['data']??[],$identity,(int)$id,(int)$version['id']);
            $db->table('dynamic_form_entries')->insert(['tenant_id'=>$identity['tenant_id'],'form_id'=>$id,'version_id'=>$version['id'],'user_id'=>$identity['user_id'],'entity_id'=>$entity,'data'=>json_encode((object)$values,JSON_THROW_ON_ERROR),'status'=>($schema['review']??'none')==='manager'?'pending':'submitted','request_key'=>$data['request_key'],'request_hash'=>$hash,'created_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s')]);
            $entry=(int)$db->insertID();
            if(isset($data['draft_revision'])){
                if(!is_int($data['draft_revision'])||$data['draft_revision']<0)throw new DomainException('Choose a valid draft revision.',400);
                $db->table('dynamic_form_response_drafts')->where(['tenant_id'=>$identity['tenant_id'],'form_id'=>$id,'user_id'=>$identity['user_id'],'version_id'=>$version['id'],'revision'=>$data['draft_revision']])->delete();
            }
            DynamicForms::syncFiles($identity,$entry,$schema['fields'],$values); DynamicForms::audit($identity,'form.entry_created',(int)$id,['entry_id'=>$entry,'version_id'=>(int)$version['id']]); return ['id'=>$entry,'revision'=>1,'replayed'=>false];
        },true);
    }
    /** One private in-progress response per user/form, separate from completed entries. */
    public function responseDraft($id)
    {
        return $this->run(function($identity,$db) use($id) {
            $form=DynamicForms::form($identity,(int)$id,false,true);
            $row=$db->table('dynamic_form_response_drafts')->where(['tenant_id'=>$identity['tenant_id'],'form_id'=>$id,'user_id'=>$identity['user_id']])->get()->getRowArray();
            if(!$row)return ['draft'=>null];
            $schema=DynamicForms::secureVersion((int)$id,(int)$row['version_id'])['definition'];
            if(!in_array($identity['role'],$schema['roles'],true))throw new DomainException('Your role cannot access this draft.',403);
            $row['data']=(object)DynamicFormSchema::redact($schema['fields'],json_decode($row['data'],true),$identity['role']);
            return ['draft'=>$row,'definition'=>DynamicForms::forRole($schema,$identity['role']),'stale'=>(int)$row['version_id']!==(int)$form['published_version_id']];
        });
    }
    public function saveResponseDraft($id)
    {
        return $this->run(function($identity,$db) use($id) {
            $db->query('SELECT id FROM dynamic_forms WHERE id=? FOR UPDATE',[$id]);
            $form=DynamicForms::form($identity,(int)$id);
            $data=$this->body(['version_id','revision','data','entity_id','step']);
            if(($data['version_id']??null)!==(int)$form['published_version_id'])throw new DomainException('The form changed. Review the saved draft before starting the current version.',409);
            $schema=DynamicForms::version((int)$form['published_version_id'])['definition'];
            if(!in_array($identity['role'],$schema['roles'],true))throw new DomainException('Your role cannot save this form.',403);
            $where=['tenant_id'=>$identity['tenant_id'],'form_id'=>$id,'user_id'=>$identity['user_id']];
            $old=$db->table('dynamic_form_response_drafts')->where($where)->get()->getRowArray();
            if(!is_int($data['revision']??null)||$data['revision']!==(int)($old['revision']??0))throw new DomainException('Your draft changed in another session. Reload before saving.',409);
            if(!is_int($data['step']??null)||$data['step']<0||$data['step']>count($schema['sections']))throw new DomainException('Choose a valid form step.',400);
            $entity=($data['entity_id']??null)===null?null:DynamicForms::entity($identity,$schema['context'],$data['entity_id']);
            $values=DynamicFormSchema::validate($schema['fields'],$data['data']??[],$identity,(int)$id,(int)$form['published_version_id'],false,[],true);
            $changes=['version_id'=>$form['published_version_id'],'entity_id'=>$entity,'data'=>json_encode((object)$values,JSON_THROW_ON_ERROR),'step'=>$data['step'],'revision'=>(int)($old['revision']??0)+1,'updated_at'=>gmdate('Y-m-d H:i:s')];
            if($old){$draft=(int)$old['id'];$db->table('dynamic_form_response_drafts')->where('id',$draft)->update($changes);}else{$db->table('dynamic_form_response_drafts')->insert($where+$changes);$draft=(int)$db->insertID();}
            $db->table('dynamic_form_draft_files')->where('draft_id',$draft)->delete();
            foreach($schema['fields'] as $field)if($field['type']==='upload')foreach($values[$field['id']]??[] as $file)$db->table('dynamic_form_draft_files')->insert(['draft_id'=>$draft,'file_id'=>$file]);
            DynamicForms::audit($identity,'form.response_draft_saved',(int)$id,['draft_id'=>$draft,'revision'=>$changes['revision']]);
            return ['id'=>$draft,'revision'=>$changes['revision'],'updated_at'=>$changes['updated_at']];
        },true);
    }
    public function deleteResponseDraft($id)
    {
        return $this->run(function($identity,$db) use($id) {
            // Owners can discard their draft even after archive/unassignment.
            $db->query('SELECT id FROM dynamic_forms WHERE id=? FOR UPDATE',[$id]);
            $data=$this->body(['revision']);
            $where=['tenant_id'=>$identity['tenant_id'],'form_id'=>$id,'user_id'=>$identity['user_id']];
            $row=$db->table('dynamic_form_response_drafts')->where($where)->get()->getRowArray();
            if(!$row)throw new DomainException('Draft not found.',404);
            if(($data['revision']??null)!==(int)$row['revision'])throw new DomainException('Your draft changed. Reload before discarding.',409);
            $db->table('dynamic_form_response_drafts')->where('id',$row['id'])->delete();
            DynamicForms::audit($identity,'form.response_draft_deleted',(int)$id);
            return ['deleted'=>true];
        },true);
    }
    public function updateEntry($id)
    {
        return $this->run(function($identity,$db) use($id) {
            $entry=DynamicForms::entry($identity,(int)$id);
            DynamicForms::form($identity,(int)$entry['form_id']);
            $db->query('SELECT id FROM dynamic_forms WHERE id=? FOR UPDATE',[$entry['form_id']])->getRowArray();
            $locked=$db->query('SELECT revision,status FROM dynamic_form_entries WHERE id=? FOR UPDATE',[$id])->getRowArray();
            if(in_array($locked['status'],['pending','approved','rejected'],true))throw new DomainException('This submission is locked for review. A reviewer must request changes before it can be edited.',409);
            $data=$this->body(['revision','data']);
            if(($data['revision']??null)!==(int)$locked['revision']) throw new DomainException('This submission changed. Reload before editing.',409);
            $schema=DynamicForms::secureVersion((int)$entry['form_id'],(int)$entry['version_id'])['definition'];
            if(!in_array($identity['role'],$schema['roles'],true))throw new DomainException('Your role cannot edit this submission.',403);
            $values=DynamicFormSchema::validate($schema['fields'],$data['data']??[],$identity,(int)$entry['form_id'],(int)$entry['version_id'],false,$entry['data']);
            foreach($schema['fields'] as $field) if((!DynamicFormSchema::visible($field,$values,$identity['role']) || !in_array($identity['role'],$field['editRoles']??DynamicFormSchema::ROLES,true)) && array_key_exists($field['id'],$entry['data'])) $values[$field['id']]=$entry['data'][$field['id']];
            $db->table('dynamic_form_entries')->where('id',$id)->update(['data'=>json_encode((object)$values,JSON_THROW_ON_ERROR),'status'=>$locked['status']==='changes_requested'?'pending':'submitted','review_comment'=>null,'reviewed_by'=>null,'reviewed_at'=>null,'revision'=>(int)$locked['revision']+1,'updated_at'=>gmdate('Y-m-d H:i:s')]);
            DynamicForms::syncFiles($identity,(int)$id,$schema['fields'],$values);
            DynamicForms::audit($identity,'form.entry_updated',(int)$entry['form_id'],['entry_id'=>(int)$id,'revision'=>(int)$locked['revision']+1]); return ['id'=>(int)$id,'revision'=>(int)$locked['revision']+1];
        },true);
    }
    public function reviewEntry($id)
    {
        return $this->run(function($identity,$db)use($id){
            if(!DynamicForms::manager($identity))throw new DomainException('Only workspace managers review submissions.',403);
            $entry=DynamicForms::entry($identity,(int)$id);
            DynamicForms::form($identity,(int)$entry['form_id']);
            if((int)$entry['user_id']===(int)$identity['user_id'])throw new DomainException('Another workspace manager must review your submission.',403);
            $db->query('SELECT id FROM dynamic_forms WHERE id=? FOR UPDATE',[$entry['form_id']]);
            $current=$db->query('SELECT revision,status FROM dynamic_form_entries WHERE id=? FOR UPDATE',[$id])->getRowArray();
            $data=$this->body(['revision','decision','comment']);
            if(($data['revision']??null)!==(int)$current['revision'])throw new DomainException('The submission changed. Reload before reviewing.',409);
            if($current['status']!=='pending')throw new DomainException('Only pending submissions can be reviewed.',409);
            if(!in_array($data['decision']??null,['approved','rejected','changes_requested'],true))throw new DomainException('Choose approve, reject or request changes.',400);
            $comment=$data['comment']??'';
            if(!is_string($comment)||mb_strlen($comment)>2000||($data['decision']!=='approved'&&trim($comment)===''))throw new DomainException('Provide a reason for rejection or requested changes, up to 2000 characters.',400);
            $revision=(int)$current['revision']+1;
            $db->table('dynamic_form_entries')->where('id',$id)->update(['status'=>$data['decision'],'review_comment'=>$comment,'reviewed_by'=>$identity['user_id'],'reviewed_at'=>gmdate('Y-m-d H:i:s'),'revision'=>$revision,'updated_at'=>gmdate('Y-m-d H:i:s')]);
            DynamicForms::audit($identity,'form.entry_reviewed',(int)$entry['form_id'],['entry_id'=>(int)$id,'decision'=>$data['decision'],'revision'=>$revision]);
            return ['id'=>(int)$id,'revision'=>$revision,'status'=>$data['decision']];
        },true);
    }
    public function summary($id)
    {
        return $this->run(function($identity,$db)use($id){
            if(!DynamicForms::manager($identity))throw new DomainException('Form summaries require a workspace manager.',403);
            DynamicForms::form($identity,(int)$id,false,true);
            $query=$db->table('dynamic_form_entries')->where(['tenant_id'=>$identity['tenant_id'],'form_id'=>$id]);
            $counts=['submitted'=>0,'pending'=>0,'approved'=>0,'rejected'=>0,'changes_requested'=>0];
            foreach($query->select('status,COUNT(*) AS total',false)->groupBy('status')->get()->getResultArray() as $row)$counts[$row['status']]=(int)$row['total'];
            return ['submissions'=>array_sum($counts),'by_status'=>$counts,'drafts'=>$db->table('dynamic_form_response_drafts')->where(['tenant_id'=>$identity['tenant_id'],'form_id'=>$id])->countAllResults()];
        });
    }

}
