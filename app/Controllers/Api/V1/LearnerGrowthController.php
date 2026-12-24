<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,InstitutionProfile,LearningDelivery};
use CodeIgniter\RESTful\ResourceController;
use DomainException;
final class LearnerGrowthController extends ResourceController
{
    protected $format='json';
    private function run(callable $work,bool $write=false)
    {
        $db=db_connect();$done=false;$this->response->setHeader('Cache-Control','no-store');
        try{$i=(new AuthService())->authenticate($this->request);if(!$i)throw new DomainException('Authentication required.',401);if($i['role']!=='student')throw new DomainException('This learning space is for learners.',403);if($write){if(!$db->transBegin())throw new DomainException('Learning storage unavailable.',503);LearningDelivery::lock($i['tenant_id']);}$student=$db->table('student_profiles')->where(['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id']])->get()->getRowArray();if(!$student)throw new DomainException('Learner profile not found.',404);$result=$work($i,$student,$db);if($write){$done=$db->transStatus()&&$db->transCommit();if(!$done)throw new DomainException('Your changes could not be saved.',500);}return $this->respond($result);}catch(DomainException $e){return $this->fail($e->getMessage(),$e->getCode()?:400);}catch(\Throwable $e){log_message('error','Learner growth failed: {kind}',['kind'=>get_class($e)]);return $this->failServerError('Learning progress unavailable. Retry shortly.');}finally{if($write&&!$done)$db->transRollback();}
    }
    private function body(array $keys): array
    {
        if(strlen($this->request->getBody())>8000)throw new DomainException('Request is too large.',413);
        try{$d=json_decode($this->request->getBody(),true,16,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new DomainException('Use valid JSON.',400);}
        if(!is_array($d)||array_is_list($d)||array_diff(array_keys($d),$keys))throw new DomainException('Unsupported learning properties.',400);return $d;
    }
    private function week(array $i): array
    {
        $zone=InstitutionProfile::scheduleTimezone(db_connect(),$i['tenant_id']);$now=new \DateTimeImmutable('now',new \DateTimeZone($zone));$start=$now->modify('monday this week')->setTime(0,0);$end=$start->modify('+7 days');$utc=new \DateTimeZone('UTC');return ['week_start'=>$start->format('Y-m-d'),'week_end'=>$end->modify('-1 day')->format('Y-m-d'),'timezone'=>$zone,'from'=>$start->setTimezone($utc)->format('Y-m-d H:i:s'),'until'=>$end->setTimezone($utc)->format('Y-m-d H:i:s')];
    }
    public function showGrowth()
    {
        return $this->run(function($i,$student,$db){$w=$this->week($i);$goal=$db->table('learner_weekly_goals')->where(['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id'],'week_start'=>$w['week_start']])->get()->getRowArray();
            $completed=$db->query("SELECT COUNT(DISTINCT p.lesson_id) AS total FROM lesson_progress p JOIN lessons l ON l.id=p.lesson_id AND l.tenant_id=p.tenant_id JOIN course_modules m ON m.id=l.module_id AND m.tenant_id=l.tenant_id JOIN courses c ON c.id=m.course_id AND c.tenant_id=m.tenant_id JOIN course_enrollments e ON e.course_id=c.id AND e.tenant_id=c.tenant_id AND e.student_id=p.student_id WHERE p.tenant_id=? AND p.student_id=? AND c.status='published' AND l.published_at<=UTC_TIMESTAMP() AND p.completed_at>=? AND p.completed_at<?",[$i['tenant_id'],$student['id'],$w['from'],$w['until']])->getRowArray();
            $feedback=$db->query("SELECT a.id AS assignment_id,a.title,c.id AS course_id,c.title AS course,s.score,s.feedback,s.graded_at FROM assignment_submissions s JOIN assignments a ON a.id=s.assignment_id AND a.tenant_id=s.tenant_id JOIN courses c ON c.id=a.course_id AND c.tenant_id=a.tenant_id JOIN course_enrollments e ON e.course_id=c.id AND e.tenant_id=c.tenant_id AND e.student_id=s.student_id WHERE s.tenant_id=? AND s.student_id=? AND c.status='published' AND s.graded_at IS NOT NULL AND s.feedback<>'' ORDER BY s.graded_at DESC,a.id DESC LIMIT 5",[$i['tenant_id'],$student['id']])->getResultArray();
            $next=$db->query("SELECT l.id,l.title,c.id AS course_id,c.title AS course,'lesson' AS kind FROM course_enrollments e JOIN courses c ON c.id=e.course_id AND c.tenant_id=e.tenant_id JOIN course_modules m ON m.course_id=c.id AND m.tenant_id=c.tenant_id JOIN lessons l ON l.module_id=m.id AND l.tenant_id=m.tenant_id LEFT JOIN lesson_progress p ON p.lesson_id=l.id AND p.tenant_id=l.tenant_id AND p.student_id=e.student_id WHERE e.tenant_id=? AND e.student_id=? AND c.status='published' AND l.published_at<=UTC_TIMESTAMP() AND p.completed_at IS NULL ORDER BY e.enrolled_at DESC,c.id DESC,m.position,l.position,l.id LIMIT 1",[$i['tenant_id'],$student['id']])->getRowArray();
            foreach($feedback as &$item){$item['assignment_id']=(int)$item['assignment_id'];$item['course_id']=(int)$item['course_id'];}unset($item);if($next){$next['id']=(int)$next['id'];$next['course_id']=(int)$next['course_id'];}
            return ['week'=>array_diff_key($w,['from'=>1,'until'=>1]),'target_lessons'=>$goal?(int)$goal['target_lessons']:null,'revision'=>$goal?(int)$goal['revision']:0,'completed_lessons'=>(int)$completed['total'],'recent_feedback'=>$feedback,'next_lesson'=>$next,'generated_at'=>gmdate(DATE_RFC3339)];});
    }
    public function saveGoal()
    {
        return $this->run(function($i,$student,$db){$d=$this->body(['target_lessons','revision','week_start']);if(!is_int($d['target_lessons']??null)||$d['target_lessons']<1||$d['target_lessons']>30||!is_int($d['revision']??null)||$d['revision']<0)throw new DomainException('Choose a weekly target of 1 to 30 lessons and the current revision.',400);$w=$this->week($i);if(!is_string($d['week_start']??null)||!preg_match('/\A\d{4}-\d{2}-\d{2}\z/',$d['week_start']))throw new DomainException('Include the week shown in your learning progress.',400);if($d['week_start']!==$w['week_start'])throw new DomainException('The learning week changed. Refresh progress before saving.',409);$where=['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id'],'week_start'=>$w['week_start']];$old=$db->table('learner_weekly_goals')->where($where)->get()->getRowArray();if($d['revision']!==($old?(int)$old['revision']:0)){if($old&&(int)$old['target_lessons']===$d['target_lessons'])return ['revision'=>(int)$old['revision'],'week_start'=>$w['week_start']];throw new DomainException('Your goal changed in another window. Refresh before saving.',409);}$revision=($old?(int)$old['revision']:0)+1;$row=['target_lessons'=>$d['target_lessons'],'revision'=>$revision,'updated_at'=>gmdate('Y-m-d H:i:s')];if($old)$db->table('learner_weekly_goals')->where($where)->update($row);else $db->table('learner_weekly_goals')->insert($where+$row);return ['revision'=>$revision,'week_start'=>$w['week_start']];},true);
    }
    private function lesson(array $i,array $student,int $id): void
    {
        $row=db_connect()->table('lessons l')->select('l.published_at,m.course_id')->join('course_modules m','m.id=l.module_id AND m.tenant_id=l.tenant_id')->where(['l.id'=>$id,'l.tenant_id'=>$i['tenant_id']])->get()->getRowArray();if(!$row||!$row['published_at']||$row['published_at']>gmdate('Y-m-d H:i:s'))throw new DomainException('Lesson not found.',404);LearningDelivery::course($i,(int)$row['course_id']);if(!db_connect()->table('lesson_progress')->where(['tenant_id'=>$i['tenant_id'],'student_id'=>$student['id'],'lesson_id'=>$id])->where('completed_at IS NOT NULL',null,false)->countAllResults())throw new DomainException('Complete the lesson before adding a reflection.',409);
    }
    public function readReflection($id)
    {
        return $this->run(function($i,$student,$db)use($id){$this->lesson($i,$student,(int)$id);$r=$db->table('learning_reflections')->where(['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id'],'lesson_id'=>$id])->get()->getRowArray();return ['reflection_text'=>$r['reflection_text']??'','revision'=>$r?(int)$r['revision']:0];});
    }
    public function saveReflection($id)
    {
        return $this->run(function($i,$student,$db)use($id){$this->lesson($i,$student,(int)$id);$d=$this->body(['reflection_text','revision']);if(!is_string($d['reflection_text']??null)||mb_strlen($d['reflection_text'])>1000||!is_int($d['revision']??null)||$d['revision']<0)throw new DomainException('Use a reflection up to 1000 characters and the current revision.',400);$where=['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id'],'lesson_id'=>$id];$old=$db->table('learning_reflections')->where($where)->get()->getRowArray();if($d['revision']!==($old?(int)$old['revision']:0)){if($old&&$old['reflection_text']===$d['reflection_text'])return ['revision'=>(int)$old['revision']];throw new DomainException('Your reflection changed. Reload before saving.',409);}$revision=($old?(int)$old['revision']:0)+1;$row=['reflection_text'=>$d['reflection_text'],'revision'=>$revision,'updated_at'=>gmdate('Y-m-d H:i:s')];if($old)$db->table('learning_reflections')->where($where)->update($row);else $db->table('learning_reflections')->insert($where+$row);return ['revision'=>$revision];},true);
    }
}
