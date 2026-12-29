<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,DynamicForms,DynamicFormSchema,EnquiryJourney,AdmissionsAssistant,AiWorkforce};
use CodeIgniter\RESTful\ResourceController;
use DomainException;
final class EnquiriesController extends ResourceController
{
    protected $format='json';
    private function run(callable $work,bool $write=false,bool $public=false)
    {
        $this->response->setHeader('Cache-Control','no-store');$db=db_connect();$done=false;
        if($write&&!$db->transBegin())return $this->failServerError('The enquiry could not be saved.');
        try{
            $identity=$public?null:(new AuthService())->authenticate($this->request);
            if(!$public){if(!$identity)throw new DomainException('Authentication required.',401);EnquiryJourney::staff($identity);}
            $result=$work($identity,$db);
            if($write){$done=$db->transStatus()&&$db->transCommit();if(!$done)return $this->failServerError('The enquiry could not be saved.');}
            return $this->respond($result);
        }catch(DomainException $error){return $this->fail($error->getMessage(),$error->getCode()?:400);}
        finally{if($write&&!$done)$db->transRollback();}
    }
    private function body(array $keys): array
    {
        if(strlen($this->request->getBody())>100000)throw new DomainException('The enquiry request is too large.',413);
        $data=$this->request->getJSON(true);
        if(!is_array($data)||array_diff(array_keys($data),$keys))throw new DomainException('Use only supported enquiry properties.',400);
        return $data;
    }
    private function rate(string $action,int $limit): void
    {
        $db=db_connect();$window=intdiv(time(),300)*300;$key=hash('sha256','enquiries:'.$action);
        $db->query('INSERT INTO admission_request_windows(client_key,window_start,hits) VALUES(?,?,1) ON DUPLICATE KEY UPDATE hits=LEAST(hits+1,?)',[$key,$window,$limit+1]);
        $db->query('DELETE FROM admission_request_windows WHERE window_start < ? LIMIT 50',[$window-3600]);
        if((int)$db->table('admission_request_windows')->where(['client_key'=>$key,'window_start'=>$window])->get()->getRowArray()['hits']>$limit)throw new DomainException('Too many requests. Please try again in a few minutes.',429);
    }
    public function publication($formId)
    {
        return $this->run(function($identity,$db)use($formId){
            EnquiryJourney::staff($identity,true);DynamicForms::form($identity,(int)$formId,false,true);
            $row=$db->table('enquiry_publications')->where(['tenant_id'=>$identity['tenant_id'],'form_id'=>$formId])->get()->getRowArray();
            if($row)$row['config']=json_decode($row['config'],true);
            return ['publication'=>$row,'assistant_allowed'=>AiWorkforce::admissionGrant((int)$identity['tenant_id'])['allowed']];
        });
    }
    public function publish($formId)
    {
        return $this->run(function($identity,$db)use($formId){
            EnquiryJourney::staff($identity,true);
            $db->query('SELECT id FROM dynamic_forms WHERE id=? FOR UPDATE',[$formId]);
            $form=DynamicForms::form($identity,(int)$formId,false,true);
            $data=$this->body(['revision','version_id','slug','enabled','expires_at','fields','mapping','consent_text','assistant']);
            $old=$db->table('enquiry_publications')->where(['tenant_id'=>$identity['tenant_id'],'form_id'=>$formId])->get()->getRowArray();
            if(!is_int($data['revision']??null)||$data['revision']!==(int)($old['revision']??0))throw new DomainException('The publication changed. Reload before saving.',409);
            if(!is_string($data['slug']??null)||!preg_match('/\A[a-z][a-z0-9-]{2,79}\z/',$data['slug']))throw new DomainException('Use a public URL name of 3-80 lowercase letters, numbers or hyphens, starting with a letter.',400);
            if(!is_bool($data['enabled']??null)||!is_string($data['consent_text']??null)||strlen(trim($data['consent_text']))<10||mb_strlen($data['consent_text'])>1000)throw new DomainException('Set availability and explain the purpose of collecting contact details (10-1000 characters).',400);
            $expires=$data['expires_at']??null;
            if($expires!==null&&(!is_string($expires)||!($date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$expires))||$date->format('Y-m-d\TH:i')!==$expires))throw new DomainException('Use a valid UTC expiry date/time.',400);
            if($db->table('enquiry_publications')->where(['tenant_id'=>$identity['tenant_id'],'slug'=>$data['slug']])->where('form_id !=',$formId)->countAllResults())throw new DomainException('Another form uses this public URL name.',409);
            if($data['enabled']&&($data['version_id']??null)!==(int)$form['published_version_id'])throw new DomainException('The form version changed. Reload before publishing its enquiry link.',409);
            $config=['version_id'=>(int)$form['published_version_id'],'fields'=>$data['fields']??null,'mapping'=>$data['mapping']??null,'consent_text'=>trim($data['consent_text'])];
            if($data['enabled'])EnquiryJourney::publicSchema($form,$config,(int)$identity['tenant_id']);
            elseif(!$old)throw new DomainException('Publish an available form before creating its enquiry link.',400);
            else $config=$old?json_decode($old['config'],true):$config;
            // Older clients omit the optional assistant property; preserve previously approved content.
            $oldConfig=$old?json_decode($old['config'],true):[];
            if(array_key_exists('assistant',$data))$config['assistant']=AdmissionsAssistant::normalize($data['assistant']);
            elseif(isset($oldConfig['assistant']))$config['assistant']=$oldConfig['assistant'];
            $changes=['slug'=>$data['slug'],'config'=>json_encode($config,JSON_THROW_ON_ERROR),'enabled'=>(int)$data['enabled'],'expires_at'=>$expires===null?null:str_replace('T',' ',$expires).':00','revision'=>(int)($old['revision']??0)+1,'updated_at'=>gmdate('Y-m-d H:i:s')];
            if($old)$db->table('enquiry_publications')->where('id',$old['id'])->update($changes);
            else $db->table('enquiry_publications')->insert($changes+['tenant_id'=>$identity['tenant_id'],'form_id'=>$formId]);
            DynamicForms::audit($identity,'form.enquiry_publication_updated',(int)$formId,['revision'=>$changes['revision'],'enabled'=>$data['enabled']]);
            return ['revision'=>$changes['revision'],'enabled'=>$data['enabled'],'path'=>'/enquire/'.$db->table('tenants')->select('slug')->where('id',$identity['tenant_id'])->get()->getRowArray()['slug'].'/'.$data['slug']];
        },true);
    }
    public function publicForm($workspace,$slug)
    {
        return $this->run(function()use($workspace,$slug){
            $this->rate('read:'.$this->request->getIPAddress(),120);
            $publication=EnquiryJourney::publication($workspace,$slug);
            $faqs=AdmissionsAssistant::publicAnswers($publication['config']['assistant']??null);
            if($faqs&&!AiWorkforce::admissionGrant((int)$publication['tenant_id'])['allowed'])$faqs=[];
            return ['institution'=>$publication['institution'],'definition'=>$publication['definition'],'version_id'=>$publication['version_id'],'publication_revision'=>(int)$publication['revision'],'consent_text'=>$publication['config']['consent_text'],'assistant_faqs'=>$faqs];
        },false,true);
    }
    public function receive($workspace,$slug)
    {
        // Rate accounting must commit even when validation fails.
        try{$this->rate('submit:'.$this->request->getIPAddress(),60);}catch(DomainException $error){return $this->fail($error->getMessage(),429);}
        return $this->run(function($_,$db)use($workspace,$slug){
            $publication=EnquiryJourney::publication($workspace,$slug);
            $db->query('SELECT id FROM enquiry_publications WHERE id=? FOR UPDATE',[$publication['id']]);
            $publication=EnquiryJourney::publication($workspace,$slug);
            $this->rate('tenant:'.$publication['tenant_id'],500);
            $data=$this->body(['version_id','publication_revision','request_key','data','consent','marketing_opt_in','source','website']);
            if(!is_string($data['request_key']??null)||!preg_match('/\A[a-zA-Z0-9_-]{8,64}\z/',$data['request_key']))throw new DomainException('Supply a stable request key.',400);
            if(($data['consent']??null)!==true||!is_bool($data['marketing_opt_in']??false))throw new DomainException('Confirm the contact consent to send your enquiry.',400);
            if(!is_string($data['source']??'website')||mb_strlen($data['source']??'website')>100)throw new DomainException('Source is too long.',400);
            if(!is_string($data['website']??'')||($data['website']??'')!=='')throw new DomainException('Please leave the website verification field empty.',400);
            $hash=hash('sha256',json_encode([$data['version_id']??null,$data['publication_revision']??null,$data['data']??[],$data['marketing_opt_in']??false,$data['source']??'website'],JSON_THROW_ON_ERROR));
            $receipt=$db->table('enquiry_receipts')->where(['publication_id'=>$publication['id'],'request_key'=>$data['request_key']])->get()->getRowArray();
            if($receipt){if(!hash_equals($receipt['payload_hash'],$hash))throw new DomainException('This request key was already used for different answers.',409);return ['accepted'=>true,'reference'=>$receipt['receipt']];}
            if(($data['version_id']??null)!==$publication['version_id']||($data['publication_revision']??null)!==(int)$publication['revision'])throw new DomainException('This form changed. Reload and review your answers before sending.',409);
            $values=DynamicFormSchema::validate($publication['definition']['fields'],$data['data']??[],['role'=>'public','tenant_id'=>(int)$publication['tenant_id'],'user_id'=>0],(int)$publication['form_id'],$publication['version_id']);
            $mapping=$publication['config']['mapping'];$name=trim($values[$mapping['name']]??'');$email=strtolower(trim($values[$mapping['email']]??''));$phone=trim($values[$mapping['phone']??'']??'');$program=trim($values[$mapping['program']??'']??'');
            if(mb_strlen($name)<2||mb_strlen($name)>180||mb_strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||mb_strlen($phone)>40||mb_strlen($program)>180)throw new DomainException('Check your name, email, phone and program details.',400);
            $activeKey=hash('sha256',$publication['id'].'|'.mb_strtolower($name).'|'.$email.'|'.mb_strtolower($program));
            $existing=$db->table('admission_enquiries')->where(['tenant_id'=>$publication['tenant_id'],'active_key'=>$activeKey])->get()->getRowArray();
            $now=gmdate('Y-m-d H:i:s');
            if(!$existing){
                $db->table('admission_enquiries')->insert(['tenant_id'=>$publication['tenant_id'],'publication_id'=>$publication['id'],'version_id'=>$publication['version_id'],'contact_name'=>$name,'email'=>$email,'phone'=>$phone?:null,'program'=>$program,'data'=>json_encode((object)$values,JSON_THROW_ON_ERROR),'consent_at'=>$now,'consent_text'=>$publication['config']['consent_text'],'marketing_opt_in'=>(int)($data['marketing_opt_in']??false),'source'=>$data['source']??'website','active_key'=>$activeKey,'created_at'=>$now,'updated_at'=>$now]);
                $enquiry=(int)$db->insertID();EnquiryJourney::event((int)$publication['tenant_id'],$enquiry,null,'received');
            }else $enquiry=(int)$existing['id'];
            $reference=bin2hex(random_bytes(16));
            $db->table('enquiry_receipts')->insert(['publication_id'=>$publication['id'],'request_key'=>$data['request_key'],'enquiry_id'=>$enquiry,'payload_hash'=>$hash,'receipt'=>$reference,'created_at'=>$now]);
            return ['accepted'=>true,'reference'=>$reference];
        },true,true);
    }
    public function index()
    {
        return $this->run(function($identity){
            $query=EnquiryJourney::query($identity);$counts=array_fill_keys(EnquiryJourney::STATES,0);
            foreach((clone $query)->select('status,COUNT(*) AS total',false)->groupBy('status')->get()->getResultArray() as $row)$counts[$row['status']]=(int)$row['total'];
            if($status=$this->request->getGet('status')){if(!is_string($status)||!in_array($status,EnquiryJourney::STATES,true))throw new DomainException('Choose a supported enquiry stage.',400);$query->where('status',$status);}
            if($search=$this->request->getGet('search')){if(!is_string($search)||mb_strlen($search)>100)throw new DomainException('Search must be at most 100 characters.',400);$query->groupStart()->like('contact_name',$search)->orLike('email',$search)->orLike('program',$search)->groupEnd();}
            if($this->request->getGet('due')==='1')$query->where('follow_up_at <=',gmdate('Y-m-d H:i:s'))->whereNotIn('status',['closed','converted']);
            $page=max(1,min(100000,(int)$this->request->getGet('page')));$total=(clone $query)->countAllResults();
            return ['data'=>$query->select('id,contact_name,email,program,status,assigned_to,follow_up_at,application_id,revision,created_at')->orderBy('id','DESC')->get(25,($page-1)*25)->getResultArray(),'meta'=>['page'=>$page,'per_page'=>25,'total'=>$total],'stages'=>$counts];
        });
    }
    public function staff()
    {
        return $this->run(function($identity,$db){
            EnquiryJourney::staff($identity,true);
            $q=$db->table('users u')->select('u.id,u.display_name,m.role')->join('tenant_memberships m','m.user_id=u.id AND m.tenant_id=u.tenant_id')->where(['u.tenant_id'=>$identity['tenant_id'],'u.status'=>'active'])->whereIn('m.role',['organization_owner','platform_admin','teacher']);
            $search=$this->request->getGet('search');
            if($search!==null){if(!is_string($search)||mb_strlen($search)>100)throw new DomainException('Search must be at most 100 characters.',400);if(trim($search)!=='')$q->like('u.display_name',trim($search));}
            $pageValue=$this->request->getGet('page');$page=filter_var($pageValue??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
            if($page===false)throw new DomainException('Use a valid staff page.',400);
            $total=$q->countAllResults(false);$size=$pageValue===null?100:25;
            return ['data'=>$q->orderBy('u.display_name')->orderBy('u.id')->get($size,($page-1)*$size)->getResultArray(),'meta'=>['page'=>$page,'per_page'=>$size,'total'=>$total]];
        });
    }
    public function show($id=null)
    {
        return $this->run(function($identity,$db)use($id){
            $row=EnquiryJourney::query($identity)->where('id',$id)->get()->getRowArray();if(!$row)throw new DomainException('Enquiry not found.',404);
            $row['data']=json_decode($row['data'],true);unset($row['active_key'],$row['conversion_hash']);
            $row['assigned_name']=$row['assigned_to'] ? ($db->table('users')->select('display_name')->where(['id'=>$row['assigned_to'],'tenant_id'=>$identity['tenant_id']])->get()->getRowArray()['display_name']??null) : null;
            $schema=DynamicForms::secureVersion((int)$db->table('enquiry_publications')->where('id',$row['publication_id'])->get()->getRowArray()['form_id'],(int)$row['version_id'])['definition'];
            $row['data']=(object)DynamicFormSchema::redact($schema['fields'],$row['data'],$identity['role']);
            return ['enquiry'=>$row,'definition'=>DynamicForms::forRole($schema,$identity['role']),'events'=>$db->table('enquiry_events')->select('kind,note,actor_user_id,created_at')->where(['tenant_id'=>$identity['tenant_id'],'enquiry_id'=>$id])->orderBy('id','DESC')->get(100)->getResultArray(),'application'=>$row['application_id']?$db->table('admission_applications')->select('id,application_number,status,enrollment_id')->where(['id'=>$row['application_id'],'tenant_id'=>$identity['tenant_id']])->get()->getRowArray():null];
        });
    }
    public function update($id=null)
    {
        return $this->run(function($identity,$db)use($id){
            $row=EnquiryJourney::query($identity)->where('id',$id)->get()->getRowArray();if(!$row)throw new DomainException('Enquiry not found.',404);
            $db->query('SELECT id FROM enquiry_publications WHERE id=? FOR UPDATE',[$row['publication_id']]);
            $row=$db->query('SELECT * FROM admission_enquiries WHERE id=? AND tenant_id=? FOR UPDATE',[$id,$identity['tenant_id']])->getRowArray();if(!$row||($identity['role']==='teacher'&&(int)$row['assigned_to']!==$identity['user_id']))throw new DomainException('Enquiry not found.',404);
            $data=$this->body(['revision','status','assigned_to','follow_up_at','note']);
            if(($data['revision']??null)!==(int)$row['revision'])throw new DomainException('The enquiry changed. Reload before saving.',409);
            if($row['status']==='converted')throw new DomainException('This enquiry has become an application. Continue in Admissions.',409);
            $status=$data['status']??$row['status'];$transitions=['new'=>['new','contacted','closed'],'contacted'=>['contacted','counselled','closed'],'counselled'=>['counselled','contacted','closed'],'closed'=>['closed','new']];
            if(!is_string($status)||!in_array($status,$transitions[$row['status']],true))throw new DomainException('Follow the enquiry stages: new, contacted, counselled, then convert; closed enquiries can reopen as new.',409);
            if(!is_string($data['note']??'')||mb_strlen($data['note']??'')>2000||($status!==$row['status']&&trim($data['note']??'')===''))throw new DomainException('Add a counselling note when changing stage (up to 2000 characters).',400);
            $changes=['status'=>$status,'revision'=>(int)$row['revision']+1,'updated_at'=>gmdate('Y-m-d H:i:s')];
            if(array_key_exists('assigned_to',$data)){
                EnquiryJourney::staff($identity,true);$user=$data['assigned_to'];
                if($user!==null&&(!is_int($user)||!$db->table('users u')->join('tenant_memberships m','m.user_id=u.id AND m.tenant_id=u.tenant_id')->where(['u.id'=>$user,'u.tenant_id'=>$identity['tenant_id'],'u.status'=>'active'])->whereIn('m.role',['organization_owner','platform_admin','teacher'])->countAllResults()))throw new DomainException('Assign an active owner, admin or teacher in this workspace.',400);
                $changes['assigned_to']=$user;
            }
            if(array_key_exists('follow_up_at',$data)){
                $date=$data['follow_up_at'];if($date!==null&&(!is_string($date)||!($parsed=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$date))||$parsed->format('Y-m-d\TH:i')!==$date))throw new DomainException('Choose a valid UTC follow-up date/time.',400);
                $changes['follow_up_at']=$date===null?null:str_replace('T',' ',$date).':00';
            }
            if($status==='closed'){$changes['active_key']=null;$changes['follow_up_at']=null;}
            elseif($row['status']==='closed'){
                $key=hash('sha256',$row['publication_id'].'|'.mb_strtolower($row['contact_name']).'|'.$row['email'].'|'.mb_strtolower($row['program']));
                if($db->table('admission_enquiries')->where(['tenant_id'=>$identity['tenant_id'],'active_key'=>$key])->where('id !=',$id)->countAllResults())throw new DomainException('Another active enquiry already exists for these details.',409);
                $changes['active_key']=$key;
            }
            $db->table('admission_enquiries')->where('id',$id)->update($changes);
            if(array_key_exists('assigned_to',$changes)&&(int)($changes['assigned_to']??0)!==(int)($row['assigned_to']??0))EnquiryJourney::event($identity['tenant_id'],(int)$id,$identity['user_id'],'assignment',$changes['assigned_to']?'Assigned to staff #'.$changes['assigned_to']:'Unassigned');
            EnquiryJourney::event($identity['tenant_id'],(int)$id,$identity['user_id'],$status!==$row['status']?'stage.'.$status:'updated',trim($data['note']??'')?:null);
            return ['id'=>(int)$id,'revision'=>$changes['revision'],'status'=>$status];
        },true);
    }
}
