<?php
namespace App\Commands;
use CodeIgniter\CLI\{BaseCommand,CLI};
use App\Services\LearningCompanion;

/** Local-only demo fixture, created through the same APIs used by the portal. */
final class SeedAiDemo extends BaseCommand
{
 protected $group='AI';
 protected $name='ai:seed-demo';
 protected $description='Create a separate temporary AI validation workspace, learners and approved lessons (development only).';
 public function run(array $params)
 {
  if(ENVIRONMENT!=='development'){CLI::error('Demo seeding is available only in development.');return EXIT_ERROR;}
  $slug='ai-demo-'.gmdate('md').'-'.bin2hex(random_bytes(3));$password='Demo!'.bin2hex(random_bytes(8));
  $api=function(string $path,string $method='GET',?array $body=null,?string $token=null)use($slug):array{
   $headers="Content-Type: application/json\r\nX-Tenant-Slug: $slug\r\n";if($token)$headers.="Authorization: Bearer $token\r\n";
   $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>$headers,'content'=>$body===null?'':json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'timeout'=>20,'ignore_errors'=>true,'follow_location'=>0]]);
   $raw=file_get_contents('http://127.0.0.1:8080/api/v1'.$path,false,$ctx);$status=0;foreach($http_response_header??[] as $h)if(preg_match('#^HTTP/\S+ (\d+)#',$h,$m))$status=(int)$m[1];
   if($status<200||$status>=300)throw new \RuntimeException('Demo workflow stopped at '.$method.' '.$path.' (HTTP '.$status.'). Existing workspaces were not changed.');
   return json_decode($raw,true,32,JSON_THROW_ON_ERROR);
  };
  try{
   $owner=$api('/auth/register','POST',['tenant_name'=>'Temporary AI Validation Lab','tenant_slug'=>$slug,'display_name'=>'Demo institute owner','email'=>'owner@example.test','password'=>$password]);$token=$owner['access_token'];$tenant=(int)$owner['tenant_id'];
   $caps=LearningCompanion::limits();$daily=min(30,$caps['workspace_daily']);$perLearner=min(5,$caps['learner_daily'],$daily);$now=gmdate('Y-m-d H:i:s');
   // A bounded local demonstration grant is the only direct storage mutation.
   // No provider keys, existing grants or platform-operator memberships are changed.
   $db=db_connect();$db->transStart();
   $db->table('ai_workspace_entitlements')->insert(['tenant_id'=>$tenant,'tier'=>'free','daily_limit'=>$daily,'learner_limit'=>$perLearner,'allow_byok'=>1,'expires_at'=>gmdate('Y-m-d H:i:s',time()+7*86400),'reason'=>'Temporary synthetic AI validation lab; expires after seven days.','revision'=>1,'granted_by'=>$owner['user_id']??null,'updated_at'=>$now]);
   $db->table('audit_logs')->insert(['tenant_id'=>$tenant,'actor_user_id'=>$owner['user_id']??null,'entity_type'=>'ai_demo','entity_id'=>$tenant,'action'=>'ai_demo_seeded','metadata'=>json_encode(['synthetic'=>true,'expires_in_days'=>7]),'created_at'=>$now]);$db->transComplete();if(!$db->transStatus())throw new \RuntimeException('Demo grant could not be saved.');
   $learners=[];foreach(['English','Hindi','Marathi'] as $index=>$language){$email=strtolower($language).'@example.test';$s=$api('/students','POST',['display_name'=>$language.' demo learner (synthetic)','email'=>$email,'student_number'=>'AI-DEMO-'.($index+1),'password'=>$password],$token);$learners[]=['id'=>$s['id'],'email'=>$email,'language'=>$language];}
   $course=$api('/courses','POST',['title'=>'AI Validation Lab — Maths and Science','description'=>'Synthetic testing only. No live assessment or real learner data.','status'=>'published'],$token);
   $module=$api('/learning/courses/'.$course['id'].'/modules','POST',['title'=>'Try explanations, hints, mistakes and language support','position'=>1],$token);
   foreach($learners as $s)$api('/learning/courses/'.$course['id'].'/enrollments','POST',['student_id'=>$s['id']],$token);
   $fixtures=json_decode(file_get_contents(ROOTPATH.'docs/ai-demo-questions.json'),true,32,JSON_THROW_ON_ERROR);$saved=[];
   foreach($fixtures as $index=>$f){
    $text=$f['notes']."\n\nSample questions for manual validation:\n";foreach($f['questions'] as $q)$text.='- '.$q['question'].($q['attempt']!==''?' My attempted work: '.$q['attempt']:'')."\n";
    $l=$api('/learning/modules/'.$module['id'].'/lessons','POST',['title'=>$f['title'],'position'=>$index+1,'content_type'=>'text','content'=>$text,'published'=>true],$token);
    $source=$api('/learning/companion/lessons/'.$l['id'].'/source','GET',null,$token);
    $api('/learning/companion/lessons/'.$l['id'].'/source','PUT',['source_text'=>$f['notes'],'content_hash'=>$source['content_hash'],'revision'=>$source['revision'],'approved'=>true],$token);$saved[]=['id'=>$l['id'],'title'=>$f['title'],'questions'=>count($f['questions'])];
   }
   $p=$api('/learning/companion/status','GET',null,$token)['policy'];$api('/learning/companion/policy','PUT',['enabled'=>true,'languages'=>['en','hi','mr'],'daily_limit'=>$daily,'learner_limit'=>$perLearner,'revision'=>$p['revision']],$token);
   foreach($api('/learning/companion/access','GET',null,$token)['data'] as $s)$api('/learning/companion/access/'.$s['user_id'],'PUT',['enabled'=>true,'authorization_confirmed'=>true,'authorization_note'=>'Synthetic adult demonstration account, created solely for manual platform validation.','revision'=>$s['revision']],$token);
   $state=$api('/learning/companion/status','GET',null,$token);
   $result=['workspace'=>$slug,'owner_email'=>'owner@example.test','temporary_password'=>$password,'learners'=>$learners,'lessons'=>$saved,'daily_per_learner'=>$perLearner,'workspace_daily'=>$daily,'provider_ready'=>$state['provider_ready'],'deployment_authorized'=>$state['deployment_authorized'],'consent_required'=>true,'live_ai_requests_sent'=>0];
   CLI::write(json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));return EXIT_SUCCESS;
  }catch(\Throwable $e){CLI::error($e->getMessage());CLI::error('Demo workspace identifier: '.$slug);return EXIT_ERROR;}
 }
}
