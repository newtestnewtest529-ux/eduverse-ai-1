<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,AgendaActivities,LearningDelivery,PushReminders};
use CodeIgniter\RESTful\ResourceController;
use DomainException;
final class PushRemindersController extends ResourceController
{
    protected $format='json';
    private function run(callable $work,bool $write=false){$db=db_connect();$started=false;$done=false;$this->response->setHeader('Cache-Control','no-store');try{$i=(new AuthService())->authenticate($this->request);if(!$i)throw new DomainException('Sign in to continue.',401);if(!AgendaActivities::supportedRole($i))throw new DomainException('Reminders are unavailable for this role.',403);if($write){$started=$db->transBegin();if(!$started)throw new DomainException('Reminder storage is unavailable.',503);$db->query("UPDATE push_registry_lock SET id=id WHERE id=1");LearningDelivery::lock($i['tenant_id']);}$result=$work($i);if($write){$done=$db->transStatus()&&$db->transCommit();if(!$done)throw new DomainException('Reminder change could not be saved.',503);}return $this->respond($result);}catch(DomainException $e){return $this->fail($e->getMessage(),$e->getCode()?:400);}catch(\Throwable $e){log_message('error','Push operation unavailable: {kind}',['kind'=>get_class($e)]);return $this->fail('Reminder service is temporarily unavailable.',503);}finally{if($started&&!$done)$db->transRollback();}}
    private function body(array $keys): array {if(strlen($this->request->getBody())>4096)throw new DomainException('Reminder request is too large.',413);try{$body=json_decode($this->request->getBody(),true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new DomainException('Use valid JSON.',400);}if(!is_array($body)||array_is_list($body)||array_diff(array_keys($body),$keys)||array_diff($keys,array_keys($body)))throw new DomainException('Use only supported reminder fields.',400);return $body;}
    public function settings(){return $this->run(fn($i)=>PushReminders::read($i));}
    public function save(){return $this->run(fn($i)=>PushReminders::save($i,$this->body(['revision','settings'])),true);}
    public function register(){return $this->run(fn($i)=>PushReminders::register($i,$this->body(['installation_key','token','platform','project_id']),$this->request->getHeaderLine('Authorization')),true);}
    public function disable($id){return $this->run(fn($i)=>PushReminders::disable($i,(int)$id),true);}
    public function open($id){return $this->run(fn($i)=>PushReminders::resolve($i,(int)$id));}
}
