<?php
namespace App\Controllers\Api\V1;
use App\Services\AuthService;
use App\Services\ModuleAccess;
use CodeIgniter\RESTful\ResourceController;
final class MobileSetupController extends ResourceController
{
    protected $format='json';
    public function status()
    {
        $this->response->setHeader('Cache-Control','no-store');
        $identity=(new AuthService())->authenticate($this->request);
        if(!in_array($identity['role']??null,['organization_owner','platform_admin'],true)||!ModuleAccess::enabled($identity['tenant_id'],'academics'))return $this->failForbidden();
        $db=db_connect();$tenant=$identity['tenant_id'];$counts=[];
        foreach(['years'=>'academic_years','programs'=>'classes','batches'=>'sections','subjects'=>'subjects','learners'=>'student_profiles','enrollments'=>'enrollments','sessions'=>'class_sessions'] as $key=>$table){
            $query=$db->table($table)->where('tenant_id',$tenant);
            if($key==='enrollments')$query->where('status','active');
            $counts[$key]=$query->countAllResults();
        }
        $counts['course_access']=$db->table('course_enrollments ce')->join('courses c','c.id=ce.course_id AND c.tenant_id=ce.tenant_id')->where(['ce.tenant_id'=>$tenant,'c.status'=>'published'])->countAllResults();
        return $this->respond(['counts'=>$counts,'scope'=>'workspace_setup_presence']);
    }
}
