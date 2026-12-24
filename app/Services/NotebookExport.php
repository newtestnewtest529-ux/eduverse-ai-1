<?php
namespace App\Services;
use DomainException;
final class NotebookExport
{
 public const LIMIT=200;
 public const BYTES=4194304;
 public static function query(array $identity, mixed $state, mixed $search):array {
  if(!is_string($state)||!in_array($state,['all','review','done','due'],true)||!is_string($search)||mb_strlen($search)>100)throw new DomainException('Choose a valid notebook filter and search up to 100 characters.',400);
  $db=db_connect();[$from,$scope,$args]=LearningCompanion::scope($identity);
  $sql=$from.' JOIN learner_notebook n ON n.lesson_id=l.id AND n.tenant_id=l.tenant_id WHERE '.$scope.' AND n.user_id=? AND n.deleted=0';$args[]=$identity['user_id'];
  $zone=new \DateTimeZone(InstitutionProfile::scheduleTimezone($db,$identity['tenant_id']));$today=(new \DateTimeImmutable('now',$zone))->format('Y-m-d');
  if($state==='due'){$sql.=" AND n.review_state='review' AND n.review_on<=?";$args[]=$today;}
  elseif($state!=='all'){$sql.=' AND n.review_state=?';$args[]=$state;}
  if($search!==''){$sql.=" AND (l.title LIKE ? ESCAPE '!' OR c.title LIKE ? ESCAPE '!' OR n.note_text LIKE ? ESCAPE '!')";$term='%'.$db->escapeLikeString($search).'%';array_push($args,$term,$term,$term);}
  return [$sql,$args,$state==='due'?' ORDER BY n.review_on ASC,n.lesson_id ASC':' ORDER BY n.updated_at DESC,n.lesson_id DESC',['today'=>$today,'timezone'=>$zone->getName()]];
 }
 public static function snapshot(array $identity,mixed $state,mixed $search):array {
  [$sql,$args,$order,$meta]=self::query($identity,$state,$search);
  $rows=db_connect()->query('SELECT n.lesson_id,l.title,c.title AS course,l.content_type,l.content,l.published_at,n.note_text,n.review_state,n.review_on,n.updated_at,n.revision,n.source_version'.$sql.$order.' LIMIT 201',$args)->getResultArray();
  if(count($rows)>self::LIMIT)throw new DomainException('Export supports up to 200 notes. Narrow the review filter or search.',409);
  $version=hash('sha256',json_encode([$identity['tenant_id'],$identity['user_id'],$state,$search,$meta,$rows],JSON_THROW_ON_ERROR));$changed=0;$out=[];$bytes=0;
  foreach($rows as $r){$current=hash('sha256',json_encode([$r['title'],$r['content_type'],$r['content'],$r['published_at']]));$stale=$current!==$r['source_version'];if($stale)$changed++;
   $entry=['lesson'=>$r['title'],'course'=>$r['course'],'note'=>$r['note_text'],'state'=>$r['review_state']==='done'?'Reviewed':'To review','review_on'=>$r['review_on']??'','updated_at'=>$r['updated_at'],'lesson_changed'=>$stale?'Yes':'No'];
   $bytes+=strlen(json_encode($entry,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));if($bytes>self::BYTES-65536)throw new DomainException('Export exceeds 4 MB. Narrow the filter or search.',409);$out[]=$entry;
  }
  return ['preview'=>['version'=>$version,'count'=>count($out),'state'=>$state,'search'=>$search,'changed_lessons'=>$changed,'max_notes'=>self::LIMIT,'max_bytes'=>self::BYTES]+$meta,'rows'=>$out];
 }
 public static function text(array $snapshot):string {
  $p=$snapshot['preview'];$out="EduVerse - Private revision notebook\nInstitution date: ".$p['today'].' ('.$p['timezone'].")\nFilter: ".$p['state']."\nSearch: ".$p['search']."\nNotes: ".$p['count']."\n\n";
  foreach($snapshot['rows'] as $index=>$r){$out.=($index+1).'. '.$r['lesson']."\nCourse: ".$r['course']."\nStatus: ".$r['state']."\nReview date: ".($r['review_on']?:'Not scheduled')."\nUpdated (UTC): ".$r['updated_at']."\nLesson changed since note saved: ".$r['lesson_changed']."\n\n".$r['note']."\n\n--------------------\n\n";}
  return $out;
 }
}
