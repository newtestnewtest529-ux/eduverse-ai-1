<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,MobileDesign};
use CodeIgniter\RESTful\ResourceController;
use DomainException;
final class MobileDesignController extends ResourceController {
 protected $format='json';
 public function workspace(){return $this->run(false,false);}
 public function saveWorkspace(){return $this->run(false,true);}
 public function platform(){return $this->run(true,false);}
 public function savePlatform(){return $this->run(true,true);}
 private function run(bool $platform,bool $write){
  $this->response->setHeader('Cache-Control','no-store');$db=db_connect();$done=false;$started=false;
  try{
   $i=(new AuthService())->authenticate($this->request);
   if(!$i)throw new DomainException('Sign in to continue.',401);
   if($platform?!AuthService::isPlatformOperator($i):($write&&!in_array($i['role'],['organization_owner','platform_admin'],true)))throw new DomainException('Owner access is required.',403);
   $key=$platform?'platform':'workspace:'.$i['tenant_id'];
   if(!$write)return $this->respond($platform?MobileDesign::row($key):MobileDesign::view($i['tenant_id']));
   $body=$this->request->getJSON(true);
   if(!is_array($body)||array_diff_key($body,['revision'=>0,'action'=>'','settings'=>[]])||!is_int($body['revision']??null)||$body['revision']<0||!in_array($body['action']??null,['publish','rollback'],true))throw new DomainException('Provide the current revision and a supported action.',400);
   if(!($started=$db->transBegin()))throw new DomainException('Design could not be saved.',500);
   // All publications lock the policy first, including first-use creation.
   foreach(array_unique(['platform',$key]) as $lockKey){$locked=$db->query('SELECT scope_key FROM mobile_design_settings WHERE scope_key=? FOR UPDATE',[$lockKey])->getRowArray();if(!$locked){$default=MobileDesign::row($lockKey)['settings'];$db->table('mobile_design_settings')->insert(['scope_key'=>$lockKey,'settings_json'=>json_encode($default,JSON_THROW_ON_ERROR),'revision'=>0,'updated_at'=>gmdate('Y-m-d H:i:s')]);}}
   $current=MobileDesign::row($key);
   if($body['revision']!==$current['revision'])throw new DomainException('Design changed. Reload the saved design before publishing.',409);
   $d=$body['action']==='rollback'?$current['previous']:($body['settings']??null);
   if(!is_array($d))throw new DomainException('No previous design is available.',400);
   $d=MobileDesign::validate($d,$platform);
   if(!$platform){$v=MobileDesign::view($i['tenant_id']);$p=$v['policy'];if(!$p['allow_customization'])throw new DomainException('The platform has locked workspace customization.',403);if((!in_array($d['palette'],$p['palettes'],true)&&!(!$v['can_brand']&&$d['palette']==='violet'))||!in_array($d['layout'],$p['layouts'],true))throw new DomainException('Choose a platform-approved palette and layout.',403);if(!$v['can_brand']&&$d['palette']!=='violet')throw new DomainException('Additional palettes require an active paid plan.',403);}
   $db->table('mobile_design_settings')->where('scope_key',$key)->update(['settings_json'=>json_encode($d,JSON_THROW_ON_ERROR),'previous_json'=>json_encode($current['settings'],JSON_THROW_ON_ERROR),'revision'=>$current['revision']+1,'updated_at'=>gmdate('Y-m-d H:i:s')]);
   $db->table('audit_logs')->insert(['tenant_id'=>$i['tenant_id'],'actor_user_id'=>$i['user_id'],'action'=>$platform?'platform.mobile_design_updated':'workspace.mobile_design_updated','entity_type'=>'tenant','entity_id'=>$i['tenant_id'],'metadata'=>json_encode(['action'=>$body['action'],'before'=>$current['settings'],'after'=>$d],JSON_THROW_ON_ERROR),'created_at'=>gmdate('Y-m-d H:i:s')]);
   $done=$db->transStatus()&&$db->transCommit();if(!$done)throw new DomainException('Design could not be saved.',500);
   return $this->respond($platform?MobileDesign::row($key):MobileDesign::view($i['tenant_id']));
  }catch(DomainException $e){return $this->fail($e->getMessage(),$e->getCode()?:400);}finally{if($started&&!$done)$db->transRollback();}
 }
}
