<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,InAppAlerts};
use CodeIgniter\RESTful\ResourceController;
use DomainException;
final class AdmissionCoursesController extends ResourceController
{
    protected $format='json';
    private function run(callable $operation,bool $write=false)
    {
        $this->response->setHeader('Cache-Control','no-store');$db=db_connect();$done=false;
        try{
            $identity=(new AuthService())->authenticate($this->request);
            if(!$identity)throw new DomainException('Authentication required.',401);
            if(!in_array($identity['role'],['organization_owner','platform_admin'],true))throw new DomainException('Admission course assignment requires a workspace manager.',403);
            if($write&&!$db->transBegin())throw new DomainException('Course assignment could not start.',500);
            $result=$operation($identity,$db);
            if($write){$done=$db->transStatus()&&$db->transCommit();if(!$done)throw new DomainException('Course assignment could not be saved.',500);}
            return $this->respond($result);
        }catch(DomainException $error){return $this->fail($error->getMessage(),$error->getCode()?:400);}
        catch(\Throwable $error){log_message('error','Admission course assignment failed: {kind} ({code})',['kind'=>get_class($error),'code'=>$error->getCode()]);return $this->failServerError('Course assignment could not complete. Refresh and retry.');}
        finally{if($write&&!$done)$db->transRollback();}
    }
    private function learner(array $identity,int $application,bool $lock=false): array
    {
        $db=db_connect();$suffix=$lock?' FOR UPDATE':'';
        $row=$db->query('SELECT id,status,enrollment_id,applicant_name FROM admission_applications WHERE id=? AND tenant_id=?'.$suffix,[$application,$identity['tenant_id']])->getRowArray();
        if(!$row)throw new DomainException('Application not found.',404);
        if($row['status']!=='admitted')throw new DomainException('Complete admission and enrollment before assigning learning courses.',409);
        $student=$db->query('SELECT e.student_id,e.status,u.status AS account_status,u.display_name FROM enrollments e JOIN student_profiles p ON p.id=e.student_id AND p.tenant_id=e.tenant_id JOIN users u ON u.id=p.user_id AND u.tenant_id=p.tenant_id WHERE e.id=? AND e.tenant_id=?'.($lock?' LOCK IN SHARE MODE':''),[$row['enrollment_id'],$identity['tenant_id']])->getRowArray();
        if(!$student||$student['status']!=='active'||$student['account_status']!=='active')throw new DomainException('An active learner and admission enrollment are required for new course access.',409);
        return ['id'=>(int)$student['student_id'],'display_name'=>$student['display_name'],'enrollment_id'=>(int)$row['enrollment_id']];
    }
    private function token(array $course): string
    {
        return hash('sha256',json_encode(array_intersect_key($course,array_flip(['id','title','description','status','updated_at','instructor_user_id'])),JSON_THROW_ON_ERROR));
    }
    public function index($application=null)
    {
        return $this->run(function($identity,$db)use($application){
            $student=$this->learner($identity,(int)$application);$search=$this->request->getGet('search')??'';
            if(!is_string($search)||mb_strlen($search)>100)throw new DomainException('Course search must be at most 100 characters.',400);
            $query=$db->table('courses')->where(['tenant_id'=>$identity['tenant_id'],'status'=>'published']);if(trim($search)!=='')$query->like('title',trim($search));
            $page=max(1,min(100000,(int)$this->request->getGet('page')));$total=(clone $query)->countAllResults();$courses=$query->orderBy('title')->orderBy('id')->get(25,($page-1)*25)->getResultArray();
            $ids=array_column($courses,'id');$enrolled=$ids?$db->table('course_enrollments')->select('course_id')->where(['tenant_id'=>$identity['tenant_id'],'student_id'=>$student['id']])->whereIn('course_id',$ids)->get()->getResultArray():[];$existing=array_map('intval',array_column($enrolled,'course_id'));
            $data=array_map(fn($course)=>['id'=>(int)$course['id'],'title'=>$course['title'],'review_token'=>$this->token($course),'enrolled'=>in_array((int)$course['id'],$existing,true)],$courses);
            $recent=$db->table('admission_course_receipts')->select('id,snapshot,created_at')->where(['tenant_id'=>$identity['tenant_id'],'application_id'=>$application])->orderBy('id','DESC')->get(5)->getResultArray();foreach($recent as &$receipt)$receipt['courses']=json_decode($receipt['snapshot'],true);unset($receipt);foreach($recent as &$receipt)unset($receipt['snapshot']);unset($receipt);
            return ['student'=>$student,'data'=>$data,'meta'=>['page'=>$page,'per_page'=>25,'total'=>$total],'recent_assignments'=>$recent];
        });
    }
    public function assign($application)
    {
        return $this->run(function($identity,$db)use($application){
            if(strlen($this->request->getBody())>20000)throw new DomainException('Request exceeds 20 KB.',413);
            try{$data=json_decode($this->request->getBody(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Use a valid JSON object for course assignment.',400);}
            if(!is_array($data)||array_diff(array_keys($data),['request_key','confirmed','courses'])||($data['confirmed']??null)!==true||!is_string($data['request_key']??null)||!preg_match('/\A[a-zA-Z0-9_-]{8,64}\z/',$data['request_key'])||!is_array($data['courses']??null)||!array_is_list($data['courses'])||!count($data['courses'])||count($data['courses'])>25)throw new DomainException('Confirm one to 25 reviewed courses with a stable request key.',400);
            $seen=[];foreach($data['courses'] as $course){if(!is_array($course)||array_diff(array_keys($course),['id','review_token'])||!is_int($course['id']??null)||$course['id']<1||isset($seen[$course['id']])||!is_string($course['review_token']??null)||!preg_match('/\A[a-f0-9]{64}\z/',$course['review_token']))throw new DomainException('Choose unique courses with their current review tokens.',400);$seen[$course['id']]=true;}
            usort($data['courses'],fn($a,$b)=>$a['id']<=>$b['id']);$hash=hash('sha256',json_encode($data['courses'],JSON_THROW_ON_ERROR));
            $student=$this->learner($identity,(int)$application,true);
            $previous=$db->query('SELECT id,request_hash,snapshot FROM admission_course_receipts WHERE tenant_id=? AND application_id=? AND request_key=? FOR UPDATE',[$identity['tenant_id'],$application,$data['request_key']])->getRowArray();
            if($previous){if(!hash_equals($previous['request_hash'],$hash))throw new DomainException('This request key was already used for different courses.',409);return ['id'=>(int)$previous['id'],'student_id'=>$student['id'],'courses'=>json_decode($previous['snapshot'],true),'replayed'=>true];}
            // Validate every selected course before creating any memberships; deterministic locks protect edits/deletes.
            $locked=[];foreach($data['courses'] as $requested){$course=$db->query('SELECT * FROM courses WHERE id=? AND tenant_id=? FOR UPDATE',[$requested['id'],$identity['tenant_id']])->getRowArray();if(!$course)throw new DomainException('A selected course is unavailable in this workspace.',404);if($course['status']!=='published'||!hash_equals($this->token($course),$requested['review_token']))throw new DomainException('A selected course changed or is no longer published. Refresh and review the selection again.',409);$locked[]=$course;}
            $snapshot=[];$now=gmdate('Y-m-d H:i:s');$added=0;
            foreach($locked as $course){$existing=$db->query('SELECT course_id FROM course_enrollments WHERE tenant_id=? AND course_id=? AND student_id=? FOR UPDATE',[$identity['tenant_id'],$course['id'],$student['id']])->getRowArray();if(!$existing){if(!$db->table('course_enrollments')->insert(['tenant_id'=>$identity['tenant_id'],'course_id'=>$course['id'],'student_id'=>$student['id'],'enrolled_at'=>$now]))throw new DomainException('Course membership could not be saved.',500);$added++;}$snapshot[]=['id'=>(int)$course['id'],'title'=>$course['title'],'already_enrolled'=>(bool)$existing];}
            $db->table('admission_course_receipts')->insert(['tenant_id'=>$identity['tenant_id'],'application_id'=>$application,'student_id'=>$student['id'],'request_key'=>$data['request_key'],'request_hash'=>$hash,'snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'created_by'=>$identity['user_id'],'created_at'=>$now]);$id=(int)$db->insertID();
            $db->table('audit_logs')->insert(['tenant_id'=>$identity['tenant_id'],'actor_user_id'=>$identity['user_id'],'entity_type'=>'admission_application','entity_id'=>$application,'action'=>'admission.courses_assigned','created_at'=>$now]);
            if($added)InAppAlerts::student($db,$identity['tenant_id'],$student['id'],'Learning courses assigned','Open My learning to access your assigned courses.');
            return ['id'=>$id,'student_id'=>$student['id'],'courses'=>$snapshot,'replayed'=>false];
        },true);
    }
}
