<?php
namespace App\Services;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;
final class PushDispatcher
{
    private static function request(string $action,array $body): array
    {
        $token=trim((string)env('EDUVERSE_EXPO_ACCESS_TOKEN',''));
        if($token===''||preg_match('/[\r\n]/',$token))throw new \RuntimeException('Push provider is not configured.');
        $response=service('curlrequest')->post('https://exp.host/--/api/v2/push/'.$action,['headers'=>['Authorization'=>'Bearer '.$token,'Accept'=>'application/json','Content-Type'=>'application/json'],'json'=>$body,'timeout'=>10,'connect_timeout'=>5,'http_errors'=>false,'allow_redirects'=>false]);
        if($response->getStatusCode()!==200||strlen($response->getBody())>262144)throw new \RuntimeException('Push provider acknowledgement unavailable.');
        return json_decode($response->getBody(),true,32,JSON_THROW_ON_ERROR);
    }
    public static function active(array $d): bool
    {
        return db_connect()->table('push_devices d')->join('user_sessions s','s.token_hash=d.session_hash AND s.user_id=d.user_id')->join('users u','u.id=d.user_id AND u.tenant_id=d.tenant_id')->join('tenants t','t.id=d.tenant_id')->where(['d.id'=>$d['id'],'d.generation'=>$d['generation'],'d.enabled'=>1,'s.revoked_at'=>null,'u.status'=>'active','t.access_status'=>'active'])->where('s.expires_at >=',gmdate('Y-m-d H:i:s'))->countAllResults()>0;
    }
    private static function identity(array $d): ?array
    {
        $member=db_connect()->table('tenant_memberships')->select('role')->where(['tenant_id'=>$d['tenant_id'],'user_id'=>$d['user_id']])->orderBy('id')->get(1)->getRowArray();
        return $member?['tenant_id'=>(int)$d['tenant_id'],'user_id'=>(int)$d['user_id'],'role'=>$member['role']]:null;
    }
    public static function dispatch(bool $dryRun=false,?callable $send=null,?DateTimeImmutable $clock=null,?int $onlyTenant=null): array
    {
        $db=db_connect();$stats=['candidates'=>0,'accepted'=>0,'failed'=>0,'uncertain'=>0,'skipped'=>0];
        if(!$dryRun&&!PushReminders::configured()&&$send===null)return $stats+['configured'=>false];
        if(!(int)$db->query("SELECT GET_LOCK('eduverse-push-dispatch',0) AS acquired")->getRowArray()['acquired'])return $stats+['busy'=>true];
        try{
            $now=$clock??new DateTimeImmutable('now',new DateTimeZone('UTC'));$after=$onlyTenant!==null?0:(int)($db->table('push_registry_lock')->get()->getRowArray()['cursor_id']??0);$processed=0;$started=microtime(true);$bounded=false;
            do{$deviceQuery=$db->table('push_devices');if($onlyTenant!==null)$deviceQuery->where('tenant_id',$onlyTenant);$devices=$deviceQuery->where('enabled',1)->where('id >',$after)->orderBy('id')->get(25)->getResultArray();
                foreach($devices as $d){$after=(int)$d['id'];$processed++;$i=self::identity($d);if(!$i||!AgendaActivities::supportedRole($i)||!self::active($d))continue;
                    $prefs=PushReminders::read($i)['settings'];
                    foreach(PushReminders::candidates($i,$prefs,$now) as $event){if(microtime(true)-$started>20){$after=max(0,(int)$d['id']-1);$bounded=true;break 3;}
                        $stamp=$event['kind']==='revision'?(new DateTimeImmutable($event['event_at'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(InstitutionProfile::scheduleTimezone($db,$i['tenant_id'])))->format('Y-m-d'):$event['event_at'];$key=hash('sha256',json_encode([$i['tenant_id'],$i['user_id'],$event['kind'],(int)$event['event_id'],$stamp],JSON_THROW_ON_ERROR));
                        if($db->table('push_deliveries')->where(['device_id'=>$d['id'],'event_key'=>$key])->countAllResults())continue;
                        $stats['candidates']++;if($dryRun)continue;
                        if(!self::active($d)){ $stats['skipped']++;break; }
                        // Re-evaluate preferences and activity/access immediately before claiming.
                        $freshIdentity=self::identity($d);if(!$freshIdentity||!AgendaActivities::supportedRole($freshIdentity)){$stats['skipped']++;continue;}$fresh=PushReminders::candidates($freshIdentity,PushReminders::read($freshIdentity)['settings'],$now);
                        if(!array_filter($fresh,static fn($e)=>$e['kind']===$event['kind']&&(int)$e['event_id']===(int)$event['event_id']&&$e['event_at']===$event['event_at'])){$stats['skipped']++;continue;}
                        if(!$db->table('push_deliveries')->insert(['device_id'=>$d['id'],'device_generation'=>$d['generation'],'tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id'],'kind'=>$event['kind'],'event_key'=>$key,'event_id'=>(int)$event['event_id'],'event_at'=>$event['event_at'],'status'=>'claimed','created_at'=>$now->format('Y-m-d H:i:s')])){$stats['failed']++;continue;}$id=(int)$db->insertID();
                        $payload=['to'=>$d['token'],'title'=>'EduVerse reminder','body'=>'You have a learning reminder. Open EduVerse to view it.','sound'=>'default','channelId'=>'learning-reminders','ttl'=>max(1,min(86400,strtotime($event['event_at'].' UTC')+($event['kind']==='revision'?3600:0)-$now->getTimestamp())),'data'=>['type'=>'eduverse-reminder','delivery_id'=>(string)$id,'tenant_id'=>(string)$i['tenant_id'],'user_id'=>(string)$i['user_id']]];
                        try{$reply=$send?$send($payload):self::request('send',[$payload]);$ticket=$reply['data'][0]??null;
                            if(($ticket['status']??null)==='ok'&&is_string($ticket['id']??null)&&preg_match('/\A[a-zA-Z0-9_-]{1,128}\z/',$ticket['id'])){$db->table('push_deliveries')->where('id',$id)->update(['status'=>'accepted','ticket'=>$ticket['id']]);$stats['accepted']++;}
                            elseif(($ticket['status']??null)==='error'){$error=$ticket['details']['error']??'ProviderRejected';self::failure($id,$d,is_string($error)?$error:'ProviderRejected');$stats['failed']++;}
                            else throw new \RuntimeException('Invalid provider acknowledgement.');
                        }catch(Throwable){$db->table('push_deliveries')->where('id',$id)->update(['status'=>'uncertain','error_code'=>'AcknowledgementUnknown']);$stats['uncertain']++;}
                    }
                }
            }while(count($devices)===25&&$processed<500);
            if(!$dryRun&&$onlyTenant===null)$db->table('push_registry_lock')->where('id',1)->update(['cursor_id'=>(!$bounded&&count($devices)<25&&$processed<500)?0:$after]);return $stats+['configured'=>PushReminders::configured()];
        }finally{$db->query("SELECT RELEASE_LOCK('eduverse-push-dispatch')");}
    }
    private static function failure(int $id,array $d,string $error): void
    {
        $code=in_array($error,['DeviceNotRegistered','MessageTooBig','MessageRateExceeded','MismatchSenderId','InvalidCredentials'],true)?$error:'ProviderRejected';
        db_connect()->table('push_deliveries')->where('id',$id)->update(['status'=>'failed','error_code'=>$code]);
        if($code==='DeviceNotRegistered')db_connect()->table('push_devices')->where(['id'=>$d['id'],'generation'=>$d['generation']])->update(['enabled'=>0]);
    }
    public static function receipts(?callable $fetch=null,?int $onlyTenant=null): int
    {
        $db=db_connect();$cleanup=$db->table('push_deliveries');if($onlyTenant!==null)$cleanup->where('tenant_id',$onlyTenant);$cleanup->where('created_at <',gmdate('Y-m-d H:i:s',time()-30*86400))->delete();if(!PushReminders::configured()&&$fetch===null)return 0;$query=$db->table('push_deliveries');if($onlyTenant!==null)$query->where('tenant_id',$onlyTenant);$rows=$query->where('status','accepted')->where('created_at <=',gmdate('Y-m-d H:i:s',time()-900))->orderBy('id')->get(100)->getResultArray();if(!$rows)return 0;
        try{$reply=$fetch?$fetch(array_column($rows,'ticket')):self::request('getReceipts',['ids'=>array_column($rows,'ticket')]);}catch(Throwable){return 0;}
        $count=0;foreach($rows as $row){$receipt=$reply['data'][$row['ticket']]??null;if(!is_array($receipt))continue;
            if(($receipt['status']??null)==='ok'){$db->table('push_deliveries')->where('id',$row['id'])->update(['status'=>'provider_received']);$count++;}
            elseif(($receipt['status']??null)==='error'){$error=$receipt['details']['error']??'ProviderRejected';self::failure((int)$row['id'],['id'=>$row['device_id'],'generation'=>$row['device_generation']],is_string($error)?$error:'ProviderRejected');$count++;}
            elseif(strtotime($row['created_at'].' UTC')<time()-86400)$db->table('push_deliveries')->where('id',$row['id'])->update(['status'=>'receipt_unknown']);
        }
        return $count;
    }
}
