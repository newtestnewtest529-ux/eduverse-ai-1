<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,LearningDelivery,LearningCompanion};
use CodeIgniter\RESTful\ResourceController;
use DomainException;
final class QuestionBanksController extends ResourceController {
 protected $format='json';
 private function run(int $course, callable $work, bool $write=false) {
  $db=db_connect();$started=false;$done=false;$this->response->setHeader('Cache-Control','no-store');
  try {
   $i=(new AuthService())->authenticate($this->request);if(!$i)throw new DomainException('Sign in to continue.',401);
   if($write){$started=$db->transBegin();if(!$started)throw new DomainException('Storage unavailable.',503);LearningDelivery::lock($i['tenant_id']);}
   LearningDelivery::course($i,$course,true,$write);
   $where=['tenant_id'=>$i['tenant_id'],'course_id'=>$course];
   $row=$db->table('course_question_banks')->where($where)->get()->getRowArray();
   $bank=['revision'=>$row?(int)$row['revision']:0,'questions'=>$row?json_decode($row['document_json'],true):[]];
   $out=$work($i,$db,$where,$bank);
   if($write){$done=$db->transStatus()&&$db->transCommit();if(!$done)throw new DomainException('Change could not be saved.',503);}
   return $this->respond($out);
  }catch(DomainException $e){return $this->fail($e->getMessage(),$e->getCode()?:400);}
  finally{if($started&&!$done)$db->transRollback();}
 }
 private function body(array $keys):array {
  if(strlen($this->request->getBody())>900000)throw new DomainException('Request too large.',413);
  try{$b=json_decode($this->request->getBody(),true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new DomainException('Use valid JSON.',400);}
  if(!is_array($b)||array_is_list($b)||array_diff(array_keys($b),$keys)||array_diff($keys,array_keys($b)))throw new DomainException('Use supported fields.',400);return $b;
 }
 public function show($course=null){return $this->run((int)$course,fn($i,$db,$where,$bank)=>$bank);}
 public function save($course){return $this->run((int)$course,function($i,$db,$where,$bank){
  $b=$this->body(['revision','questions']);
  if(!is_int($b['revision'])||$b['revision']<0||$b['revision']>=4294967294||!is_array($b['questions'])||!array_is_list($b['questions'])||count($b['questions'])>100)throw new DomainException('Use a current revision and up to 100 questions.',400);
  $ids=[];$questions=[];
  foreach($b['questions'] as $q){
   if(!is_array($q)||array_diff(array_keys($q),['id','text','choices','answer','explanation'])||!is_string($q['id']??null)||!preg_match('/^[a-zA-Z0-9_-]{8,64}$/D',$q['id'])||isset($ids[$q['id']]))throw new DomainException('Every question needs a unique stable identifier.',400);
   $ids[$q['id']]=true;$id=$q['id'];unset($q['id']);$q['type']='practice';
   $valid=json_decode(LearningDelivery::blocks(json_encode([$q],JSON_THROW_ON_ERROR)),true)[0];unset($valid['type']);$questions[]=['id'=>$id,'text'=>$valid['text'],'choices'=>$valid['choices'],'answer'=>$valid['answer'],'explanation'=>$valid['explanation']];
  }
  if($b['revision']!==$bank['revision']){if($b['revision']+1===$bank['revision']&&$questions===$bank['questions'])return $bank;throw new DomainException('Bank changed. Reload before editing.',409);}
  $next=['revision'=>$bank['revision']+1,'questions'=>$questions];
  $db->table('course_question_banks')->replace($where+['revision'=>$next['revision'],'document_json'=>json_encode($questions,JSON_THROW_ON_ERROR)]);LearningDelivery::audit($i,$where['course_id'],'question_bank_saved');return $next;
 },true);}
 public function target($course,$lesson){return $this->run((int)$course,function($i)use($course,$lesson){$l=LearningCompanion::lesson($i,(int)$lesson);if($l['course_id']!==(int)$course)throw new DomainException('Lesson not found.',404);return ['version'=>$l['content_hash'],'title'=>$l['title'],'content_type'=>$l['content_type']];});}
 public function publish($course,$lesson){return $this->run((int)$course,function($i,$db,$where,$bank)use($course,$lesson){
  $b=$this->body(['revision','version','question_ids']);$l=LearningCompanion::lesson($i,(int)$lesson,true);
  if($l['course_id']!==(int)$course)throw new DomainException('Lesson not found.',404);
  if(!is_int($b['revision'])||$b['revision']!==$bank['revision']||!is_string($b['version'])||$b['version']!==$l['content_hash'])throw new DomainException('Bank or lesson changed. Reload before publishing.',409);
  $ids=$b['question_ids'];if(!is_array($ids)||!array_is_list($ids)||count($ids)<1||count($ids)>20||count(array_unique($ids,SORT_REGULAR))!==count($ids))throw new DomainException('Select one to 20 distinct questions.',400);
  if($l['content_type']==='blocks')$blocks=array_values(array_filter(json_decode(LearningDelivery::blocks($l['content']),true),fn($v)=>$v['type']!=='practice'));
  elseif($l['content_type']==='text'&&mb_strlen($l['content'])<=4000)$blocks=trim($l['content'])===''?[]:[['type'=>'paragraph','text'=>$l['content']]];
  else throw new DomainException('Use a text or rich-content lesson. Video and resource content cannot be replaced.',400);
  $map=array_column($bank['questions'],null,'id');foreach($ids as $id){if(!is_string($id)||!isset($map[$id]))throw new DomainException('Question no longer exists.',400);$q=$map[$id];unset($q['id']);$blocks[]=['type'=>'practice']+$q;}
  $content=LearningDelivery::blocks(json_encode($blocks,JSON_THROW_ON_ERROR));if(mb_strlen($content)>16000)throw new DomainException('Combined lesson exceeds 16000 characters. Select fewer questions.',400);
  $db->table('lessons')->where(['tenant_id'=>$i['tenant_id'],'id'=>(int)$lesson])->update(['content_type'=>'blocks','content'=>$content]);
  LearningDelivery::audit($i,(int)$lesson,'lesson_practice_applied');
  return ['saved'=>true,'lesson_id'=>(int)$lesson];
 },true);}
}

