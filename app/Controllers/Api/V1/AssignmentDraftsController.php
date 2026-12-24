<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,AssignmentFiles,LearningDelivery};
use CodeIgniter\RESTful\ResourceController;
use DomainException;
final class AssignmentDraftsController extends ResourceController {
 protected $format='json';
 public function show($id=null){return $this->run((int)$id,'GET');}
 public function save($id){return $this->run((int)$id,'PUT');}
 public function remove($id){return $this->run((int)$id,'DELETE');}
 private function run(int $id,string $method){$db=db_connect();$started=false;$done=false;$this->response->setHeader('Cache-Control','no-store');try{
  $i=(new AuthService())->authenticate($this->request);if(!$i)throw new DomainException('Sign in to continue.',401);if($i['role']!=='student')throw new DomainException('Only learners manage their own answer drafts.',403);
  $where=['tenant_id'=>$i['tenant_id'],'assignment_id'=>$id,'user_id'=>$i['user_id']];
  if($method!=='GET'){if(!($started=$db->transBegin()))throw new DomainException('Draft storage unavailable.',503);LearningDelivery::lock($i['tenant_id']);}
  $context=$method==='DELETE'?null:AssignmentFiles::context($i,$id,$method==='PUT',$method==='PUT');
  $row=$db->table('assignment_answer_drafts')->where($where)->get()->getRowArray();
  if($method!=='GET'){
   if(strlen($this->request->getBody())>70000)throw new DomainException('Draft request is too large.',413);$d=$this->request->getJSON(true);$keys=$method==='PUT'?['revision'=>0,'submission_version'=>0,'text'=>'']:['revision'=>0];
   if(!is_array($d)||array_diff_key($d,$keys)||array_diff_key($keys,$d)||!is_int($d['revision'])||$d['revision']<0)throw new DomainException('Use the current draft revision and supported fields.',400);
   if($d['revision']!==($row?(int)$row['revision']:0))throw new DomainException('Your draft changed on another device. Reload before saving.',409);
   if($method==='DELETE'){if($row){$row=$where+['answer_text'=>'','deleted'=>1,'revision'=>$d['revision']+1,'submission_version'=>0,'updated_at'=>gmdate('Y-m-d H:i:s')];$db->table('assignment_answer_drafts')->upsert($row);}}
   else{if(!is_string($d['text'])||mb_strlen($d['text'])>16000||!is_int($d['submission_version'])||$d['submission_version']<0)throw new DomainException('Use answer text up to 16000 characters and a current submission version.',400);if($d['submission_version']!==($context['submission']?(int)$context['submission']['version_number']:0))throw new DomainException('Your submitted answer changed. Reload it before saving a draft.',409);
    $row=$where+['deleted'=>0,'answer_text'=>$d['text'],'revision'=>$d['revision']+1,'submission_version'=>$d['submission_version'],'updated_at'=>gmdate('Y-m-d H:i:s')];$db->table('assignment_answer_drafts')->upsert($row);
   }
   $done=$db->transStatus()&&$db->transCommit();if(!$done)throw new DomainException('Draft could not be saved.',500);
  }
  return $this->respond(['revision'=>$row?(int)$row['revision']:0,'draft'=>$row&&!$row['deleted']?['text'=>$row['answer_text'],'revision'=>(int)$row['revision'],'submission_version'=>(int)$row['submission_version'],'updated_at'=>$row['updated_at']]:null]);
 }catch(DomainException $e){return $this->fail($e->getMessage(),$e->getCode()?:400);}finally{if($started&&!$done)$db->transRollback();}}
}
