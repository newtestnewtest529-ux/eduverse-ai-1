<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,LearningDelivery,CoursePackages};
use CodeIgniter\RESTful\ResourceController;
use DomainException;
final class CoursePackagesController extends ResourceController
{
    protected $format='json';
    private function run(callable $operation,bool $write=false)
    {
        $this->response->setHeader('Cache-Control','no-store');$db=db_connect();$done=false;
        try{$identity=(new AuthService())->authenticate($this->request);if(!$identity)throw new DomainException('Authentication required.',401);if(!$db->transBegin())throw new DomainException('Content transaction unavailable.',503);if($write)LearningDelivery::lock((int)$identity['tenant_id']);$result=$operation($identity,$db);$done=$db->transStatus()&&$db->transCommit();if(!$done)throw new DomainException('Content changes could not be saved.',500);return $this->respond($result);}
        catch(DomainException $error){return $this->fail($error->getMessage(),$error->getCode()?:400);}
        catch(\Throwable $error){log_message('error','Course package operation failed: {kind} ({code})',['kind'=>get_class($error),'code'=>$error->getCode()]);return $this->failServerError('Content operation could not complete. Refresh and retry.');}
        finally{if(!$done)$db->transRollback();}
    }
    private function body(array $keys): array
    {
        if(strlen($this->request->getBody())>CoursePackages::BYTES+4096)throw new DomainException('Content import requests are limited to 8 MB plus review metadata.',413);
        try{$data=json_decode($this->request->getBody(),true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Choose a valid JSON content package.',400);}
        if(!is_array($data)||array_diff(array_keys($data),$keys))throw new DomainException('Use supported content import properties.',400);return $data;
    }
    public function download($courseId)
    {
        return $this->run(fn($identity)=>CoursePackages::export($identity,LearningDelivery::course($identity,(int)$courseId,true)));
    }
    public function preview($courseId)
    {
        return $this->run(function($identity)use($courseId){$course=LearningDelivery::course($identity,(int)$courseId,true);$package=CoursePackages::validate($this->body(['package'])['package']??null);if(db_connect()->table('course_import_receipts')->where(['tenant_id'=>$identity['tenant_id'],'course_id'=>$courseId,'package_hash'=>CoursePackages::hash($package)])->countAllResults())throw new DomainException('This package was already imported into this course. Review its existing content.',409);$modules=CoursePackages::modules($identity,(int)$courseId);$max=max([0,...array_map('intval',array_column($modules,'position'))]);if($max+count($package['modules'])>65535)throw new DomainException('This course has no room for additional module positions.',409);return ['package_hash'=>CoursePackages::hash($package),'review_token'=>CoursePackages::target($course,$modules),'target_title'=>$course['title'],'summary'=>CoursePackages::summary($package),'import_as_drafts'=>true];});
    }
    public function import($courseId)
    {
        return $this->run(function($identity,$db)use($courseId){
            $course=LearningDelivery::course($identity,(int)$courseId,true,true);$data=$this->body(['package','review_token','request_key','confirmed']);$key=LearningDelivery::key($data['request_key']??null);
            if(($data['confirmed']??null)!==true||!is_string($data['review_token']??null)||!preg_match('/\A[a-f0-9]{64}\z/',$data['review_token']))throw new DomainException('Preview this import and explicitly confirm adding draft modules.',400);
            $package=CoursePackages::validate($data['package']??null);$packageHash=CoursePackages::hash($package);$hash=CoursePackages::hash(['package_hash'=>$packageHash,'review_token'=>$data['review_token']]);
            $receipt=$db->query('SELECT id,request_hash,result FROM course_import_receipts WHERE tenant_id=? AND course_id=? AND request_key=? FOR UPDATE',[$identity['tenant_id'],$courseId,$key])->getRowArray();
            if($receipt){if(!hash_equals($receipt['request_hash'],$hash))throw new DomainException('This request key was already used for a different content import.',409);return ['id'=>(int)$receipt['id'],'replayed'=>true]+json_decode($receipt['result'],true);}
            if($db->query('SELECT id FROM course_import_receipts WHERE tenant_id=? AND course_id=? AND package_hash=? FOR UPDATE',[$identity['tenant_id'],$courseId,$packageHash])->getRowArray())throw new DomainException('This package was already imported into this course. Review the existing content instead of adding duplicate copies.',409);
            $modules=CoursePackages::modules($identity,(int)$courseId,true);if(!hash_equals(CoursePackages::target($course,$modules),$data['review_token']))throw new DomainException('The target course or its module layout changed. Preview the import again.',409);
            $position=max([0,...array_map('intval',array_column($modules,'position'))]);if($position+count($package['modules'])>65535)throw new DomainException('This course has no room for additional module positions.',409);
            $ids=[];foreach($package['modules'] as $module){$db->table('course_modules')->insert(['tenant_id'=>$identity['tenant_id'],'course_id'=>$courseId,'title'=>$module['title'],'position'=>++$position]);$id=(int)$db->insertID();$ids[]=$id;foreach($module['lessons'] as $index=>$lesson)$db->table('lessons')->insert(['tenant_id'=>$identity['tenant_id'],'module_id'=>$id,'title'=>$lesson['title'],'position'=>$index+1,'content_type'=>$lesson['content_type']==='video_placeholder'?'text':$lesson['content_type'],'content'=>$lesson['content'],'published_at'=>null]);}
            $summary=CoursePackages::summary($package);$now=gmdate('Y-m-d H:i:s');$result=['module_ids'=>$ids,'modules'=>$summary['modules'],'lessons'=>$summary['lessons'],'video_placeholders'=>$summary['video_placeholders'],'imported_at'=>str_replace(' ','T',$now).'Z'];
            $db->table('course_import_receipts')->insert(['tenant_id'=>$identity['tenant_id'],'course_id'=>$courseId,'request_key'=>$key,'request_hash'=>$hash,'package_hash'=>$packageHash,'result'=>json_encode($result,JSON_THROW_ON_ERROR),'created_by'=>$identity['user_id'],'created_at'=>$now]);$id=(int)$db->insertID();LearningDelivery::audit($identity,(int)$courseId,'learning.content_imported');return ['id'=>$id,'replayed'=>false]+$result;
        },true);
    }
}
