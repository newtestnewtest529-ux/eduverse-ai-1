<?php
namespace App\Services;
use DomainException;
final class Inspiration
{
    public const META='id,tenant_id,scope,kind,title,body,language,audience,status,starts_at,ends_at,video_bytes,duration_seconds,captions,transcript,rights_note,revision,updated_at';
    public static function manager(array $i,string $scope): void
    {
        if(!in_array($scope,['workspace','platform'],true))throw new DomainException('Choose workspace or platform scope.',400);
        if(!in_array($i['role'],['organization_owner','platform_admin'],true)||($scope==='platform'&&!AuthService::isPlatformOperator($i)))throw new DomainException('Only an authorized administrator can publish this content.',403);
    }
    public static function row(int $id): array
    {
        $r=db_connect()->table('inspiration_posts')->select(self::META)->where('id',$id)->get()->getRowArray();if(!$r)throw new DomainException('Content not found.',404);return $r;
    }
    public static function accessible(array $r,?array $i,bool $allowEnded=false): bool
    {
        if($r['status']!=='published'||$r['starts_at']>gmdate('Y-m-d H:i:s')||(!$allowEnded&&$r['ends_at']<=gmdate('Y-m-d H:i:s')))return false;
        if($r['kind']==='product_tour')return $r['scope']==='platform';
        return $i&&$r['kind']==='daily_spark'&&in_array($i['role'],['student','teacher'],true)&&($r['scope']==='platform'||(int)$r['tenant_id']===$i['tenant_id'])&&($r['audience']==='all'||$r['audience']===$i['role']);
    }
    public static function present(array $r,bool $admin=false): array
    {
        foreach(['id','tenant_id','revision','video_bytes'] as $key)$r[$key]=(int)$r[$key];$r['duration_seconds']=$r['duration_seconds']===null?null:(int)$r['duration_seconds'];$r['has_video']=$r['video_bytes']>0;
        foreach(['starts_at','ends_at','updated_at'] as $key)$r[$key]=str_replace(' ','T',$r[$key]).'Z';
        if(!$admin)unset($r['tenant_id'],$r['rights_note']);return $r;
    }
    public static function publicTour(): ?array
    {
        $now=gmdate('Y-m-d H:i:s');$r=db_connect()->table('inspiration_posts')->select(self::META)->where(['scope'=>'platform','kind'=>'product_tour','status'=>'published'])->where('starts_at <=',$now)->where('ends_at >',$now)->orderBy('updated_at','DESC')->orderBy('id','DESC')->get(1)->getRowArray();return $r?self::present($r):null;
    }
    public static function terms(array $d,?array $old=null): array
    {
        $text=function($key,$max,$required=true)use($d,$old){$v=$d[$key]??$old[$key]??'';if(!is_string($v)||mb_strlen($v)>$max||($required&&trim($v)===''))throw new DomainException('Enter '.$key.' up to '.$max.' characters.',400);return trim($v);};
        $r=['title'=>$text('title',180),'body'=>$text('body',2000),'language'=>$text('language',12),'audience'=>$d['audience']??$old['audience']??'student','status'=>$d['status']??$old['status']??'draft','scope'=>$d['scope']??$old['scope']??'workspace','kind'=>$d['kind']??$old['kind']??'daily_spark','captions'=>$text('captions',16000,false),'transcript'=>$text('transcript',16000,false),'rights_note'=>$text('rights_note',500,false)];
        if(!preg_match('/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?\z/',$r['language'])||!in_array($r['audience'],['all','student','teacher'],true)||!in_array($r['status'],['draft','published','archived'],true)||!in_array($r['scope'],['workspace','platform'],true)||!in_array($r['kind'],['daily_spark','product_tour'],true))throw new DomainException('Choose supported content settings.',400);
        if($r['kind']==='product_tour')$r['audience']='all';
        if($r['kind']==='product_tour'&&$r['scope']!=='platform')throw new DomainException('Only the platform studio can publish a public product tour.',400);
        foreach(['starts_at','ends_at'] as $key){$v=$d[$key]??(isset($old[$key])?str_replace(' ','T',$old[$key]).'Z':null);$date=is_string($v)?\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$v,new \DateTimeZone('UTC')):false;if(!$date||$date->format('Y-m-d\TH:i:s\Z')!==$v||$date->format('Y')<'2000'||$date->format('Y')>'2100')throw new DomainException('Use valid UTC publication dates.',400);$r[$key]=$date->format('Y-m-d H:i:s');}
        $duration=strtotime($r['ends_at'].' UTC')-strtotime($r['starts_at'].' UTC');if($duration<60||$duration>366*86400)throw new DomainException('Schedule content for one minute to one year.',400);
        return $r;
    }
    public static function captions(string $vtt): void
    {
        if(!preg_match('/\AWEBVTT(?:\r?\n){2}/',$vtt)||str_contains($vtt,'<')||str_contains($vtt,'>')&& !str_contains($vtt,'-->'))throw new DomainException('Provide plain WebVTT captions beginning with WEBVTT and a blank line.',400);
        $cues=preg_split('/\r?\n\s*\r?\n/',trim(preg_replace('/\AWEBVTT\r?\n/','',$vtt)));$previous=0;
        foreach($cues as $cue){if(!preg_match('/\A(?:(\d+)\r?\n)?((?:\d{2}:)?\d{2}:\d{2}\.\d{3}) --> ((?:\d{2}:)?\d{2}:\d{2}\.\d{3})\r?\n([^<>]+)\z/s',$cue,$m))throw new DomainException('Use timestamped plain-text WebVTT cues without markup or cue settings.',400);$seconds=function($t){$p=explode(':',$t);$s=(float)array_pop($p);$m=(int)array_pop($p);$h=$p?(int)array_pop($p):0;if($s>=60||$m>=60)throw new DomainException('Invalid caption time.',400);return $h*3600+$m*60+$s;};$start=$seconds($m[2]);$end=$seconds($m[3]);if($start<$previous||$end<=$start)throw new DomainException('Caption cues must be ordered with positive durations.',400);$previous=$start;}
    }
}
