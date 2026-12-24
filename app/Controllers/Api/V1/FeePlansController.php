<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,FinanceAccess,FeePlans};
use CodeIgniter\RESTful\ResourceController;
use DomainException;
final class FeePlansController extends ResourceController
{
    protected $format='json';
    private function run(callable $work,bool $write=false,bool $snapshot=false)
    {
        $this->response->setHeader('Cache-Control','no-store');$db=db_connect();$done=false;$transaction=$write||$snapshot;
        if($transaction&&!$db->transBegin())return $this->failServerError('The fee plan transaction could not start.');
        try{
            $identity=(new AuthService())->authenticate($this->request);
            if(!$identity)throw new DomainException('Authentication required.',401);
            if(!FinanceAccess::manage($identity))throw new DomainException('Fee plans require a finance manager.',403);
            // Dedicated lock rows avoid holding an exclusive lock on shared tenant/FK records.
            if($write)FeePlans::lock((int)$identity['tenant_id']);
            $result=$work($identity,$db);
            if($transaction){$done=$db->transStatus()&&$db->transCommit();if(!$done)return $this->failServerError('The fee plan could not be saved.');}
            return $this->respond($result);
        }catch(DomainException $error){return $this->fail($error->getMessage(),$error->getCode()?:400);}
        catch(\Throwable $error){log_message('error','Fee plan operation failed: {kind} ({code})',['kind'=>get_class($error),'code'=>$error->getCode()]);return $this->failServerError('The fee plan operation could not complete. Refresh and retry.');}
        finally{if($transaction&&!$done)$db->transRollback();}
    }
    private function body(array $keys): array
    {
        if(strlen($this->request->getBody())>300000)throw new DomainException('Request exceeds 300 KB.',413);
        $data=$this->request->getJSON(true);if(!is_array($data)||array_diff(array_keys($data),$keys))throw new DomainException('Use only supported fee plan properties.',400);return $data;
    }
    public function index()
    {
        return $this->run(function($identity,$db){$query=$db->table('fee_plans')->select('id,name,currency,revision,archived,updated_at')->where('tenant_id',$identity['tenant_id']);$search=$this->request->getGet('search');if($search!==null&&$search!==''){if(!is_string($search)||mb_strlen($search)>100)throw new DomainException('Search must be at most 100 characters.',400);$query->like('name',$search);}$page=max(1,min(100000,(int)$this->request->getGet('page')));$total=(clone $query)->countAllResults();return ['data'=>$query->orderBy('id','DESC')->get(25,($page-1)*25)->getResultArray(),'meta'=>['page'=>$page,'per_page'=>25,'total'=>$total]];});
    }
    public function create()
    {
        return $this->run(function($identity,$db){
            $body=$this->body(['name','currency','installments','request_key']);$terms=FeePlans::terms($body);$where=null;$hash=null;
            if(array_key_exists('request_key',$body)){
                $key=\App\Services\LearningDelivery::key($body['request_key']);$where=['tenant_id'=>$identity['tenant_id'],'actor_user_id'=>$identity['user_id'],'request_key'=>$key];$hash=hash('sha256',json_encode($terms,JSON_THROW_ON_ERROR));
                $receipt=$db->query('SELECT * FROM fee_plan_creation_receipts WHERE tenant_id=? AND actor_user_id=? AND request_key=? FOR UPDATE',array_values($where))->getRowArray();
                if($receipt){if(!hash_equals($receipt['request_hash'],$hash))throw new DomainException('This request key already belongs to different plan terms.',409);if(!$receipt['plan_id'])throw new DomainException('This plan was removed. Its creation cannot be replayed.',410);return ['id'=>(int)$receipt['plan_id'],'revision'=>1];}
            }
            unset($terms['total']);$terms['installments']=json_encode($terms['installments'],JSON_THROW_ON_ERROR);$now=gmdate('Y-m-d H:i:s');
            $db->table('fee_plans')->insert($terms+['tenant_id'=>$identity['tenant_id'],'created_by'=>$identity['user_id'],'created_at'=>$now,'updated_at'=>$now]);$id=(int)$db->insertID();
            if($where!==null)$db->table('fee_plan_creation_receipts')->insert($where+['request_hash'=>$hash,'plan_id'=>$id]);
            FeePlans::audit($identity,$id,'fee_plan.created');return ['id'=>$id,'revision'=>1];
        },true);
    }
    public function show($id=null){return $this->run(fn($identity)=>['plan'=>FeePlans::plan($identity,(int)$id)]);}
    public function update($id=null)
    {
        return $this->run(function($identity,$db)use($id){$plan=FeePlans::plan($identity,(int)$id,true);$data=$this->body(['revision','name','currency','installments','archived']);if(($data['revision']??null)!==(int)$plan['revision'])throw new DomainException('The fee plan changed. Reload before saving.',409);$terms=FeePlans::terms(array_replace($plan,array_intersect_key($data,array_flip(['name','currency','installments']))));if($terms['currency']!==$plan['currency']&&$db->query('SELECT id FROM fee_plan_assignments WHERE plan_id=? AND tenant_id=? LIMIT 1 LOCK IN SHARE MODE',[$id,$identity['tenant_id']])->getRowArray())throw new DomainException('Create a new plan to change currency after an assignment.',409);if(array_key_exists('archived',$data)&&!is_bool($data['archived']))throw new DomainException('Archive must be true or false.',400);unset($terms['total']);$terms['installments']=json_encode($terms['installments'],JSON_THROW_ON_ERROR);$db->table('fee_plans')->where('id',$id)->update($terms+['archived'=>array_key_exists('archived',$data)?(int)$data['archived']:$plan['archived'],'revision'=>(int)$plan['revision']+1,'updated_at'=>gmdate('Y-m-d H:i:s')]);FeePlans::audit($identity,(int)$id,'fee_plan.updated');return ['id'=>(int)$id,'revision'=>(int)$plan['revision']+1];},true);
    }
    public function quote($id){return $this->run(fn($identity)=>FeePlans::quote($identity,FeePlans::plan($identity,(int)$id),$this->body(['revision','student_id','start_on','issued_on'])));}
    public function assign($id)
    {
        return $this->run(fn($identity)=>FeePlans::assign($identity,(int)$id,$this->body(['revision','student_id','start_on','issued_on','request_key','confirmed','custom_forms'])),true);
    }
    public function assignments($id)
    {
        return $this->run(function($identity,$db)use($id){FeePlans::plan($identity,(int)$id);$query=$db->table('fee_plan_assignments a')->select('a.id,a.student_id,a.start_on,a.issued_on,a.plan_revision,a.created_at,u.display_name')->join('student_profiles p','p.id=a.student_id AND p.tenant_id=a.tenant_id')->join('users u','u.id=p.user_id AND u.tenant_id=p.tenant_id')->where(['a.plan_id'=>$id,'a.tenant_id'=>$identity['tenant_id']]);$page=max(1,min(100000,(int)$this->request->getGet('page')));$total=(clone $query)->countAllResults();return ['data'=>$query->orderBy('a.id','DESC')->get(25,($page-1)*25)->getResultArray(),'meta'=>['page'=>$page,'per_page'=>25,'total'=>$total]];});
    }
    public function assignment($id){return $this->run(fn($identity)=>['assignment'=>FeePlans::assignment($identity,(int)$id)],false,true);}
}
