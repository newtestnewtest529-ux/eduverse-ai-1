<?php
namespace App\Services;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
final class PushReminders
{
    public const DEFAULTS=['classes'=>0,'assignments'=>0,'revision_enabled'=>false,'revision_hour'=>18,'quiet_start'=>22,'quiet_end'=>7];
    public static function configured(): bool { return filter_var(env('EDUVERSE_PUSH_ENABLED',false),FILTER_VALIDATE_BOOLEAN) && trim((string)env('EDUVERSE_EXPO_ACCESS_TOKEN',''))!=='' && self::project()!==''; }
    public static function project(): string {return (string)env('EDUVERSE_EXPO_PROJECT_ID','');}
    public static function available(array $i): array {return ['classes'=>ModuleAccess::enabled($i['tenant_id'],'agenda')&&ModuleAccess::enabled($i['tenant_id'],'academics'),'assignments'=>ModuleAccess::enabled($i['tenant_id'],'agenda')&&ModuleAccess::enabled($i['tenant_id'],'learning'),'revision'=>$i['role']==='student'&&ModuleAccess::enabled($i['tenant_id'],'learning')];}
    public static function quiet(int $hour,array $s): bool {return $s['quiet_start']===$s['quiet_end'] ? false : ($s['quiet_start']<$s['quiet_end'] ? $hour >= $s['quiet_start'] && $hour < $s['quiet_end'] : $hour >= $s['quiet_start'] || $hour < $s['quiet_end']);}
    public static function validate(mixed $s): array
    {
        if (!is_array($s)||count($s)!==6||array_diff(array_keys($s),array_keys(self::DEFAULTS))) throw new DomainException('Use the supported reminder fields.',400);
        foreach (['classes','assignments'] as $key) if (!in_array($s[$key]??null,[0,15,60,1440],true)) throw new DomainException('Choose Off, 15 minutes, 1 hour or 1 day.',400);
        foreach (['revision_hour','quiet_start','quiet_end'] as $key) if (!is_int($s[$key]??null)||$s[$key]<0||$s[$key]>23) throw new DomainException('Use an hour from 0 to 23.',400);
        if (!is_bool($s['revision_enabled']??null)) throw new DomainException('Choose a valid revision preference.',400);
        if ($s['revision_enabled'] && self::quiet($s['revision_hour'],$s)) throw new DomainException('Choose a revision hour outside quiet hours.',400);
        return array_replace(self::DEFAULTS,$s);
    }
    public static function read(array $i): array
    {
        $row=db_connect()->table('learner_push_settings')->where(['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id']])->get()->getRowArray();
        $devices=db_connect()->table('push_devices')->select('id,platform,enabled,updated_at')->where(['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id']])->orderBy('id','DESC')->get()->getResultArray();
        foreach($devices as &$d){$d['id']=(int)$d['id'];$d['enabled']=(bool)$d['enabled'];}unset($d);
        return ['revision'=>$row?(int)$row['revision']:0,'settings'=>$row?json_decode($row['settings_json'],true):self::DEFAULTS,'timezone'=>InstitutionProfile::scheduleTimezone(db_connect(),$i['tenant_id']),'available'=>self::available($i),'provider'=>['configured'=>self::configured(),'project_id'=>self::project()],'devices'=>$devices];
    }
    public static function save(array $i,array $body): array
    {
        if(!is_int($body['revision'])||$body['revision']<0||$body['revision']>=4294967295)throw new DomainException('Use the current settings revision.',400);
        $s=self::validate($body['settings']);$a=self::available($i);$current=self::read($i);
        if(($s['classes']&&!$a['classes']&&$s['classes']!==$current['settings']['classes'])||($s['assignments']&&!$a['assignments']&&$s['assignments']!==$current['settings']['assignments'])||($s['revision_enabled']&&!$a['revision']&&!$current['settings']['revision_enabled']))throw new DomainException('This reminder category is unavailable for your role or workspace.',403);
        if($current['revision']!==$body['revision']){if($current['revision']===$body['revision']+1&&$current['settings']===$s)return $current;throw new DomainException('Reminder preferences changed on another device. Reload before saving.',409);}
        if(!db_connect()->table('learner_push_settings')->upsert(['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id'],'revision'=>$body['revision']+1,'settings_json'=>json_encode($s,JSON_THROW_ON_ERROR)]))throw new DomainException('Reminder preferences could not be saved.',503);
        return self::read($i);
    }
    public static function register(array $i,array $body,string $authorization): array
    {
        if(!is_string($body['installation_key'])||!preg_match('/\A[a-f0-9]{64}\z/',$body['installation_key'])||!is_string($body['token'])||!preg_match('/\A(?:ExponentPushToken|ExpoPushToken)\[[a-zA-Z0-9_-]{10,200}\]\z/',$body['token'])||!in_array($body['platform'],['android','ios'],true)||self::project()===''||$body['project_id']!==self::project())throw new DomainException('Use a valid device registration for this application project.',400);
        $db=db_connect();$hash=hash('sha256',$body['installation_key']);$old=$db->table('push_devices')->where('installation_hash',$hash)->get()->getRowArray();
        $conflict=$db->table('push_devices')->where('token',$body['token'])->get()->getRowArray();
        if($conflict&&$conflict['installation_hash']!==$hash)throw new DomainException('That push registration belongs to a different installation.',409);
        if((!$old||!$old['enabled']||(int)$old['tenant_id']!==$i['tenant_id']||(int)$old['user_id']!==$i['user_id'])&&$db->table('push_devices')->where(['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id'],'enabled'=>1])->countAllResults()>=10)throw new DomainException('Disable an older device before registering another.',409);
        $sessionHash=hash('sha256',preg_replace('/^Bearer\s+/i','',$authorization));
        if($old&&$old['session_hash']!==$sessionHash){$previous=$db->table('user_sessions')->select('id')->where('token_hash',$old['session_hash'])->get()->getRowArray();$incoming=$db->table('user_sessions')->select('id')->where('token_hash',$sessionHash)->get()->getRowArray();if($previous&&$incoming&&(int)$incoming['id']<(int)$previous['id'])throw new DomainException('This installation is associated with a newer sign-in. Reopen the app before registering.',409);}
        $same=$old&&(int)$old['tenant_id']===$i['tenant_id']&&(int)$old['user_id']===$i['user_id']&&$old['session_hash']===$sessionHash&&$old['token']===$body['token']&&$old['enabled'];
        $data=['installation_hash'=>$hash,'tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id'],'session_hash'=>$sessionHash,'token'=>$body['token'],'platform'=>$body['platform'],'generation'=>$same?(int)$old['generation']:($old?(int)$old['generation']+1:1),'enabled'=>1,'updated_at'=>gmdate('Y-m-d H:i:s')];
        if($old){$db->table('push_devices')->where('id',$old['id'])->update($data);$id=(int)$old['id'];}else{$db->table('push_devices')->insert($data);$id=(int)$db->insertID();}
        if(!$db->transStatus())throw new DomainException('Device registration could not be saved.',503);
        return ['id'=>$id,'generation'=>$data['generation'],'enabled'=>true];
    }
    public static function disable(array $i,int $id): array
    {
        $q=db_connect()->table('push_devices')->where(['id'=>$id,'tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id']]);
        if(!(clone $q)->get()->getRowArray())throw new DomainException('Device not found.',404);
        if(!$q->update(['enabled'=>0]))throw new DomainException('Device could not be disabled.',503);
        return ['id'=>$id,'enabled'=>false];
    }
    public static function revisions(array $i,string $today): array
    {
        [$from,$scope,$args]=LearningCompanion::scope($i);
        $rows=db_connect()->query('SELECT n.lesson_id,l.title,c.title AS course'.$from.' JOIN learner_notebook n ON n.tenant_id=l.tenant_id AND n.lesson_id=l.id WHERE '.$scope." AND n.user_id=? AND n.deleted=0 AND n.review_state='review' AND n.review_on<=? ORDER BY n.review_on,n.lesson_id LIMIT 100",[...$args,$i['user_id'],$today])->getResultArray();foreach($rows as &$r)$r['lesson_id']=(int)$r['lesson_id'];unset($r);return $rows;
    }
    public static function candidates(array $i,array $s,DateTimeImmutable $now): array
    {
        $zone=new DateTimeZone(InstitutionProfile::scheduleTimezone(db_connect(),$i['tenant_id']));$local=$now->setTimezone($zone);$a=self::available($i);
        if(self::quiet((int)$local->format('G'),$s))return [];
        [$queries]=AgendaActivities::due($i,['session'=>$a['classes']?$s['classes']:0,'assignment'=>$a['assignments']?$s['assignments']:0],$now);
        $events=$queries?AgendaActivities::combine($queries)->get(100)->getResultArray():[];
        foreach($events as &$event){if($event['legacy_local'])$event['event_at']=(new DateTimeImmutable($event['event_at'],$zone))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');}unset($event);
        if($a['revision']&&$s['revision_enabled']&&(int)$local->format('G')===$s['revision_hour']&&self::revisions($i,$local->format('Y-m-d'))) $events[]=['kind'=>'revision','event_id'=>0,'event_at'=>$local->setTime($s['revision_hour'],0)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')];
        return $events;
    }
    public static function resolve(array $i,int $id): array
    {
        $job=db_connect()->table('push_deliveries')->where(['id'=>$id,'tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id']])->get()->getRowArray();
        if(!$job)throw new DomainException('Reminder not found.',404);
        $a=self::available($i);$zone=new DateTimeZone(InstitutionProfile::scheduleTimezone(db_connect(),$i['tenant_id']));
        if($job['kind']==='revision'){
            if(!$a['revision'])throw new DomainException('Revision is no longer available.',404);
            return ['kind'=>'revision','revisions'=>self::revisions($i,(new DateTimeImmutable('now',$zone))->format('Y-m-d'))];
        }
        if(!($job['kind']==='session'?$a['classes']:$a['assignments']))throw new DomainException('This activity is no longer available.',404);
        $date=new DateTimeImmutable($job['event_at'],new DateTimeZone('UTC'));
        $queries=AgendaActivities::window($i,$date->modify('-1 day')->setTimezone($zone),$date->modify('+1 day')->setTimezone($zone),$job['kind']);
        $event=AgendaActivities::combine($queries)->where('event_id',(int)$job['event_id'])->get()->getRowArray();
        if(!$event)throw new DomainException('This activity changed or is no longer available. Open your agenda.',404);
        return ['kind'=>$job['kind'],'activity'=>['id'=>(int)$event['event_id'],'title'=>$event['title'],'context'=>$event['context'],'course_id'=>$event['course_id']?(int)$event['course_id']:null,'time'=>$event['event_at'],'timezone'=>$event['legacy_local']?$zone->getName():'UTC','room'=>$event['room']]];
    }
}
