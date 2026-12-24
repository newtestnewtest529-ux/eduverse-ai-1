<?php
namespace App\Services;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
final class PracticeHistory
{
    public static function submit(array $identity, int $lessonId, array $data): array
    {
        $key=LearningDelivery::key($data['request_key']);
        if (!is_string($data['version']) || !preg_match('/\A[a-f0-9]{64}\z/',$data['version']) || !is_array($data['answers']) || count($data['answers'])>20) throw new DomainException('Use the current practice version and answers.',400);
        $answers=$data['answers']; ksort($answers);
        $encoded=json_encode($answers,JSON_THROW_ON_ERROR);
        $db=db_connect();
        $lesson=LearningCompanion::lesson($identity,$lessonId,true);
        $where=['tenant_id'=>$identity['tenant_id'],'user_id'=>$identity['user_id']];
        $row=$db->table('learner_practice_attempts')->where($where+['request_key'=>$key])->get()->getRowArray();
        if ($row) {
            if ((int)$row['lesson_id']!==$lessonId || $row['source_version']!==$data['version']) throw new DomainException('That practice request was already used for a different attempt.',409);
            if ($row['deleted']) throw new DomainException('This attempt was removed. Reload before starting a new attempt.',410);
            if ($row['answers_json']!==$encoded) throw new DomainException('That practice request was already used for different answers. Reload before starting a new attempt.',409);
            return self::result($row);
        }
        $feedback=LessonPractice::check($lesson,['version'=>$data['version'],'answers'=>$data['answers']]);
        if ($db->table('learner_practice_attempts')->where($where)->where('created_at >=',gmdate('Y-m-d H:i:s',time()-86400))->countAllResults()>=200) throw new DomainException('You have reached 200 saved attempts in 24 hours. Try again later.',429);
        if ($db->table('learner_practice_attempts')->where($where+['deleted'=>0])->countAllResults()>=2000) throw new DomainException('Your history has 2000 saved attempts. Remove older attempts before saving another.',409);
        $snapshot=['lesson'=>['id'=>$lesson['id'],'title'=>$lesson['title'],'course_id'=>$lesson['course_id'],'course'=>$lesson['course'],'version'=>$lesson['content_hash']],'questions'=>LessonPractice::questions($lesson)];
        $row=$where+['lesson_id'=>$lessonId,'request_key'=>$key,'source_version'=>$lesson['content_hash'],'answers_json'=>$encoded,'snapshot_json'=>json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'result_json'=>json_encode($feedback,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'correct_count'=>$feedback['correct_count'],'total'=>$feedback['total'],'deleted'=>0,'created_at'=>gmdate('Y-m-d H:i:s')];
        if (!$db->table('learner_practice_attempts')->insert($row)) throw new DomainException('Practice could not be saved.',503);
        $row['id']=$db->insertID();
        return self::result($row);
    }
    private static function result(array $row): array
    {
        return json_decode($row['result_json'],true,32,JSON_THROW_ON_ERROR)+['attempt'=>['id'=>(int)$row['id'],'created_at'=>str_replace(' ','T',$row['created_at']).'Z']];
    }
    public static function detail(array $identity, int $id): array
    {
        $row=db_connect()->table('learner_practice_attempts')->where(['tenant_id'=>$identity['tenant_id'],'user_id'=>$identity['user_id'],'id'=>$id,'deleted'=>0])->get()->getRowArray();
        if (!$row) throw new DomainException('Practice attempt not found.',404);
        $lesson=LearningCompanion::lesson($identity,(int)$row['lesson_id']);
        $scores=db_connect()->table('learner_practice_attempts')->select('correct_count')->where(['tenant_id'=>$identity['tenant_id'],'user_id'=>$identity['user_id'],'lesson_id'=>$row['lesson_id'],'source_version'=>$row['source_version'],'deleted'=>0])->orderBy('id','ASC')->get()->getResultArray();
        $values=array_map(static fn($score)=>(int)$score['correct_count'],$scores);
        if (!$values) throw new DomainException('Practice attempt was removed. Refresh your history.',404);
        return json_decode($row['snapshot_json'],true,32,JSON_THROW_ON_ERROR)+['feedback'=>self::result($row),'current_version'=>$lesson['content_hash'],'comparison'=>['attempts'=>count($values),'first_correct'=>$values[0],'latest_correct'=>$values[count($values)-1],'best_correct'=>max($values),'total'=>(int)$row['total']]];
    }
    public static function remove(array $identity, int $id): array
    {
        $db=db_connect();$where=['tenant_id'=>$identity['tenant_id'],'user_id'=>$identity['user_id'],'id'=>$id];
        $row=$db->table('learner_practice_attempts')->where($where)->get()->getRowArray();
        if (!$row) throw new DomainException('Practice attempt not found.',404);
        // Keep the request marker so a lost-response retry cannot recreate removed history.
        // Clear the answer snapshot as well: deleted markers need only detect reuse, not retain choices.
        if (!$row['deleted'] && !$db->table('learner_practice_attempts')->where($where)->update(['deleted'=>1,'answers_json'=>'','snapshot_json'=>'','result_json'=>'','correct_count'=>0,'total'=>0])) throw new DomainException('Practice attempt could not be removed.',503);
        return ['id'=>$id,'deleted'=>true];
    }
    public static function index(array $identity, int $page, ?int $lessonId): array
    {
        $db=db_connect();[$from,$scope,$args]=LearningCompanion::scope($identity);
        $sql=$from.' JOIN learner_practice_attempts a ON a.lesson_id=l.id AND a.tenant_id=l.tenant_id WHERE '.$scope.' AND a.user_id=? AND a.deleted=0';$args[]=$identity['user_id'];
        if ($lessonId!==null) { LearningCompanion::lesson($identity,$lessonId);$sql.=' AND l.id=?';$args[]=$lessonId; }
        $rows=$db->query('SELECT a.id,a.lesson_id,a.source_version,a.correct_count,a.total,a.created_at,l.title AS lesson,c.id AS course_id,c.title AS course'.$sql.' ORDER BY a.created_at DESC,a.id DESC',$args)->getResultArray();
        $zone=InstitutionProfile::scheduleTimezone($db,$identity['tenant_id']);$tz=new DateTimeZone($zone);$today=new DateTimeImmutable('today',$tz);$days=[];
        for ($offset=6;$offset>=0;$offset--) $days[$today->modify('-'.$offset.' days')->format('Y-m-d')]=['attempts'=>0,'correct'=>0,'questions'=>0];
        $correct=0;$questions=0;$lessons=[];
        foreach ($rows as &$row) {
            foreach (['id','lesson_id','course_id','correct_count','total'] as $key) $row[$key]=(int)$row[$key];
            $date=(new DateTimeImmutable($row['created_at'],new DateTimeZone('UTC')))->setTimezone($tz)->format('Y-m-d');
            $row['local_date']=$date;$row['created_at']=str_replace(' ','T',$row['created_at']).'Z';
            $correct+=$row['correct_count'];$questions+=$row['total'];$lessons[$row['lesson_id']]=true;
            if (isset($days[$date])) { $days[$date]['attempts']++;$days[$date]['correct']+=$row['correct_count'];$days[$date]['questions']+=$row['total']; }
        } unset($row);
        return ['data'=>array_slice($rows,($page-1)*20,20),'meta'=>['page'=>$page,'per_page'=>20,'total'=>count($rows),'today'=>$today->format('Y-m-d'),'timezone'=>$zone],'summary'=>['attempts'=>count($rows),'lessons'=>count($lessons),'correct'=>$correct,'questions'=>$questions,'accuracy'=>$questions ? (int)round($correct*100/$questions) : null,'days'=>array_map(static fn($date,$values)=>['date'=>$date]+$values,array_keys($days),array_values($days))]];
    }
}
