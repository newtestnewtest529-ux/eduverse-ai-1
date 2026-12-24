<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\StudentProvisioner;
use App\Services\TeachingAccess;
use RuntimeException;
use CodeIgniter\RESTful\ResourceController;

final class StudentsController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $auth = new AuthService();
        $identity = $auth->authenticate($this->request);
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin', 'teacher'], true)) return $this->failForbidden();
        $query = db_connect()->table('student_profiles p')->select('p.id,p.student_number,u.display_name')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')->where('p.tenant_id', $identity['tenant_id']);
        if ($identity['role'] !== 'teacher') $query->select('u.email,p.date_of_birth');
        $this->response->setHeader('Cache-Control', 'no-store');
        $query = (new TeachingAccess())->visibleStudents($identity, $query);
        $search = $this->request->getGet('search');
        if ($search !== null && (!is_string($search) || mb_strlen($search) > 180)) return $this->failValidationErrors(['search' => 'Use a search within 180 characters.']);
        if (is_string($search) && trim($search) !== '') {
            $query->groupStart()->like('u.display_name', trim($search))->orLike('p.student_number', trim($search));
            if ($identity['role'] !== 'teacher') $query->orLike('u.email', trim($search));
            $query->groupEnd();
        }
        $page = $this->request->getGet('page');
        if ($page !== null && (!is_string($page) || !preg_match('/^[1-9]\d{0,4}$/D', $page))) return $this->failValidationErrors(['page' => 'Use a page between 1 and 99999.']);
        $total = $page === null ? null : $query->countAllResults(false);
        $query->orderBy('u.display_name')->orderBy('p.id');
        $rows = $page === null ? $query->get()->getResultArray() : $query->get(25, ((int) $page - 1) * 25)->getResultArray();
        return $this->respond(['data' => $rows] + ($page === null ? [] : ['meta' => ['page' => (int) $page, 'per_page' => 25, 'total' => $total]]));
    }

    private function profileDocument(array $identity, int $id, bool $lock=false):array
    {
        $row=db_connect()->query('SELECT p.id,p.student_number,p.date_of_birth,u.display_name,u.email,u.status,u.updated_at FROM student_profiles p JOIN users u ON u.id=p.user_id AND u.tenant_id=p.tenant_id WHERE p.tenant_id=? AND p.id=?'.($lock?' FOR UPDATE':''),[$identity['tenant_id'],$id])->getRowArray();
        if(!$row)throw new \DomainException('Learner not found.',404);
        $row['id']=(int)$row['id'];$version=hash('sha256',json_encode([$identity['tenant_id'],$row],JSON_THROW_ON_ERROR));
        $zone=new \DateTimeZone(\App\Services\InstitutionProfile::scheduleTimezone(db_connect(),$identity['tenant_id']));
        return ['data'=>$row,'version'=>$version,'meta'=>['today'=>(new \DateTimeImmutable('now',$zone))->format('Y-m-d'),'timezone'=>$zone->getName()]];
    }
    public function profile($id){return $this->profileOperation((int)$id,false);}
    public function updateProfile($id){return $this->profileOperation((int)$id,true);}
    private function profileOperation(int $id,bool $write)
    {
        $db=db_connect();$started=false;$done=false;$this->response->setHeader('Cache-Control','no-store');
        try{
            $identity=(new AuthService())->authenticate($this->request);if(!$identity)throw new \DomainException('Sign in to continue.',401);
            if(!in_array($identity['role'],['organization_owner','platform_admin'],true))throw new \DomainException('Only workspace administrators can manage learner profiles.',403);
            if($write){$started=$db->transBegin();if(!$started)throw new \DomainException('Profile storage is unavailable.',503);}
            $current=$this->profileDocument($identity,$id,$write);
            if($write){
                if(strlen($this->request->getBody())>5000)throw new \DomainException('Profile request is too large.',413);
                try{$body=json_decode($this->request->getBody(),true,16,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new \DomainException('Use valid profile JSON.',400);}
                $keys=['version','display_name','date_of_birth'];if(!is_array($body)||array_is_list($body)||array_diff(array_keys($body),$keys)||array_diff($keys,array_keys($body)))throw new \DomainException('Use supported profile fields only.',400);
                if(!is_string($body['version'])||!preg_match('/^[a-f0-9]{64}$/D',$body['version'])||!is_string($body['display_name'])||mb_strlen(trim($body['display_name']))<2||mb_strlen(trim($body['display_name']))>180||preg_match('/[\x00-\x1F\x7F]/u',$body['display_name']))throw new \DomainException('Use the current profile version and a name of 2 to 180 characters.',400);
                $name=trim($body['display_name']);$dob=$body['date_of_birth'];
                if($dob!==null){if(!is_string($dob)||!preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D',$dob))throw new \DomainException('Use a real date of birth on or before the institution date, or leave it blank.',400);$date=\DateTimeImmutable::createFromFormat('!Y-m-d',$dob);if(!$date||$date->format('Y-m-d')!==$dob||$dob>$current['meta']['today'])throw new \DomainException('Use a real date of birth on or before the institution date, or leave it blank.',400);}
                $same=$current['data']['display_name']===$name&&$current['data']['date_of_birth']===$dob;
                if(!$same){
                    if($body['version']!==$current['version'])throw new \DomainException('Learner profile changed. Reload before editing.',409);
                    $profile=$db->table('student_profiles')->where(['tenant_id'=>$identity['tenant_id'],'id'=>$id])->get()->getRowArray();
                    $db->table('student_profiles')->where(['tenant_id'=>$identity['tenant_id'],'id'=>$id])->update(['date_of_birth'=>$dob]);
                    $db->table('users')->where(['tenant_id'=>$identity['tenant_id'],'id'=>$profile['user_id']])->update(['display_name'=>$name,'updated_at'=>gmdate('Y-m-d H:i:s')]);
                    $db->table('audit_logs')->insert(['tenant_id'=>$identity['tenant_id'],'actor_user_id'=>$identity['user_id'],'action'=>'people.learner_profile_updated','entity_type'=>'student_profile','entity_id'=>$id,'created_at'=>gmdate('Y-m-d H:i:s')]);
                    $current=$this->profileDocument($identity,$id);
                }
                $done=$db->transStatus()&&$db->transCommit();if(!$done)throw new \DomainException('Profile could not be saved.',503);
            }
            return $this->respond($current);
        }catch(\DomainException $e){return $this->fail($e->getMessage(),$e->getCode()?:400);}
        finally{if($started&&!$done)$db->transRollback();}
    }

    public function creationOptions(){
        $i=(new AuthService())->authenticate($this->request);$this->response->setHeader('Cache-Control','no-store');
        if(!$i)return $this->failUnauthorized();if(!in_array($i['role'],['organization_owner','platform_admin'],true))return $this->failForbidden();
        return $this->respond(\App\Services\LearnerCreation::calendar($i));
    }

    public function create()
    {
        $identity = (new AuthService())->authenticate($this->request);
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin'], true)) return $this->failForbidden();
        $this->response->setHeader('Cache-Control','no-store');
        if(strlen($this->request->getBody())>524288)return $this->fail('Learner request is too large.',413);
        try{$data=json_decode($this->request->getBody(),true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){return $this->fail('Use valid learner JSON.',400);}
        if(!is_array($data)||array_is_list($data))return $this->fail('Use a learner object.',400);
        if(array_key_exists('request_key',$data)){
            try{return $this->respondCreated(\App\Services\LearnerCreation::create($identity,$data));}
            catch(\DomainException $e){return $this->fail($e->getMessage(),$e->getCode()?:400);}
        }

        $rules = ['display_name' => 'required|min_length[2]|max_length[180]', 'email' => 'required|valid_email|max_length[254]', 'student_number' => 'required|max_length[60]', 'password' => 'required|min_length[12]|max_length[128]', 'date_of_birth' => 'permit_empty|valid_date[Y-m-d]'];
        if (!$this->validateData($data, $rules)) return $this->failValidationErrors($this->validator->getErrors());
        $db = db_connect();
        $db->transBegin();
        try {
            $student = (new StudentProvisioner($db))->create($identity['tenant_id'], $data);
            \App\Services\DynamicForms::capture($identity,'learner',(int)$student['id'],$data['custom_forms']??[]);
            if (!$db->transCommit()) {
                $db->transRollback();
                return $this->failServerError('Student creation could not be completed.');
            }
        } catch (\DomainException $error) {
            $db->transRollback(); return $this->fail($error->getMessage(),$error->getCode()?:400);
        } catch (RuntimeException $error) {
            $db->transRollback();
            if ((int) $error->getCode() === 1062) {
                return $this->fail('Student email or number already exists.', 409);
            }
            throw $error;
        }
        return $this->respondCreated($student);
    }
}
