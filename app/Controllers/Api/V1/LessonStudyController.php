<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,LearningCompanion,LearningDelivery,LessonPractice,PracticeHistory,NotebookExport};
use CodeIgniter\RESTful\ResourceController;
use DomainException;
final class LessonStudyController extends ResourceController
{
    protected $format = 'json';
    private function run(callable $work, bool $write = false)
    {
        $db = db_connect(); $started = false; $done = false;
        $this->response->setHeader('Cache-Control','no-store');
        try {
            $identity = (new AuthService())->authenticate($this->request);
            if (!$identity) throw new DomainException('Sign in to continue.',401);
            if ($identity['role'] !== 'student') throw new DomainException('Only learners can access their own study notebook and practice.',403);
            if ($write) { $started = $db->transBegin(); if (!$started) throw new DomainException('Notebook storage is unavailable.',503); LearningDelivery::lock($identity['tenant_id']); }
            $result = $work($identity,$db);
            if ($write) { $done = $db->transStatus() && $db->transCommit(); if (!$done) throw new DomainException('Notebook change could not be saved.',503); }
            return $this->respond($result);
        } catch (DomainException $error) { return $this->fail($error->getMessage(),$error->getCode() ?: 400); }
        finally { if ($started && !$done) $db->transRollback(); }
    }
    private function body(array $keys): array
    {
        if (strlen($this->request->getBody()) > 40000) throw new DomainException('Study request is too large.',413);
        try { $body = json_decode($this->request->getBody(),true,16,JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new DomainException('Use valid JSON.',400); }
        if (!is_array($body) || array_is_list($body) || array_diff(array_keys($body),$keys) || array_diff($keys,array_keys($body))) throw new DomainException('Use only supported study fields.',400);
        return $body;
    }
    private static function context(array $lesson): array
    { return ['id'=>$lesson['id'],'title'=>$lesson['title'],'course_id'=>$lesson['course_id'],'course'=>$lesson['course'],'version'=>$lesson['content_hash']]; }
    private static function entry(?array $row): array
    {
        return ['revision'=>$row ? (int)$row['revision'] : 0, 'entry'=>$row && !$row['deleted'] ? [
            'note'=>$row['note_text'],'state'=>$row['review_state'],'review_on'=>$row['review_on'],
            'source_version'=>$row['source_version'],'updated_at'=>$row['updated_at'],
        ] : null];
    }
    public function practice($id)
    { return $this->run(function($identity) use ($id) { $lesson=LearningCompanion::lesson($identity,(int)$id); return ['lesson'=>self::context($lesson),'questions'=>LessonPractice::questions($lesson)]; }); }
    public function check($id)
    { return $this->run(function($identity) use ($id) { $lesson=LearningCompanion::lesson($identity,(int)$id); return LessonPractice::check($lesson,$this->body(['version','answers'])); }); }
    public function saveAttempt($id)
    { return $this->run(fn($identity)=>PracticeHistory::submit($identity,(int)$id,$this->body(['version','answers','request_key'])),true); }
    public function attempt($id)
    { return $this->run(fn($identity)=>PracticeHistory::detail($identity,(int)$id)); }
    public function removeAttempt($id)
    { return $this->run(fn($identity)=>PracticeHistory::remove($identity,(int)$id),true); }
    public function history()
    {
        return $this->run(function($identity) {
            $page=$this->request->getGet('page') ?? '1';$lesson=$this->request->getGet('lesson_id');
            if (!is_string($page) || !ctype_digit($page) || (int)$page<1 || (int)$page>100000 || ($lesson!==null && (!is_string($lesson) || !ctype_digit($lesson) || (int)$lesson<1 || strlen($lesson)>15))) throw new DomainException('Choose a valid history page and lesson.',400);
            return PracticeHistory::index($identity,(int)$page,$lesson===null ? null : (int)$lesson);
        });
    }
    public function notebook($id)
    {
        return $this->run(function($identity,$db) use ($id) {
            $lesson=LearningCompanion::lesson($identity,(int)$id);
            $row=$db->table('learner_notebook')->where(['tenant_id'=>$identity['tenant_id'],'user_id'=>$identity['user_id'],'lesson_id'=>(int)$id])->get()->getRowArray();
            return ['lesson'=>self::context($lesson)]+self::entry($row);
        });
    }
    public function save($id) { return $this->change((int)$id,false); }
    public function remove($id) { return $this->change((int)$id,true); }
    private function change(int $id, bool $remove)
    {
        return $this->run(function($identity,$db) use ($id,$remove) {
            $data=$this->body($remove ? ['revision'] : ['revision','version','note','state','review_on']);
            if (!is_int($data['revision']) || $data['revision']<0 || $data['revision']>=4294967295) throw new DomainException('Use the current notebook revision.',400);
            // Own-note deletion remains available after lesson access is withdrawn.
            $lesson=$remove ? null : LearningCompanion::lesson($identity,$id,true);
            $where=['tenant_id'=>$identity['tenant_id'],'user_id'=>$identity['user_id'],'lesson_id'=>$id];
            $row=$db->table('learner_notebook')->where($where)->get()->getRowArray();
            if (!$remove) {
                if (!is_string($data['version']) || $data['version']!==$lesson['content_hash']) throw new DomainException('The lesson changed. Reload before saving your note.',409);
                if (!is_string($data['note']) || mb_strlen($data['note'])>8000 || !in_array($data['state'],['review','done'],true)) throw new DomainException('Use a note up to 8000 characters and a valid review state.',400);
                if ($data['review_on']!==null && (!is_string($data['review_on']) || !preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/',$data['review_on']) || !($date=\DateTimeImmutable::createFromFormat('!Y-m-d',$data['review_on'])) || $date->format('Y-m-d')!==$data['review_on'])) throw new DomainException('Use a valid review date or null.',400);
            }
            $revision=$row ? (int)$row['revision'] : 0;
            if ($data['revision']!==$revision) {
                $same=$row && $revision===$data['revision']+1 && ($remove ? (bool)$row['deleted'] : !$row['deleted'] && $row['source_version']===$data['version'] && $row['note_text']===$data['note'] && $row['review_state']===$data['state'] && $row['review_on']===$data['review_on']);
                if (!$same) throw new DomainException('Your notebook changed on another device. Reload before saving.',409);
                return ($lesson ? ['lesson'=>self::context($lesson)] : [])+self::entry($row);
            }
            if ($remove && (!$row || $row['deleted'])) return self::entry($row);
            $row=$where+['note_text'=>$remove ? '' : $data['note'],'review_state'=>$remove ? 'review' : $data['state'],'review_on'=>$remove ? null : $data['review_on'],'source_version'=>$remove ? '' : $data['version'],'deleted'=>(int)$remove,'revision'=>$revision+1,'updated_at'=>gmdate('Y-m-d H:i:s')];
            if (!$db->table('learner_notebook')->upsert($row)) throw new DomainException('Notebook could not be saved.',503);
            return ($lesson ? ['lesson'=>self::context($lesson)] : [])+self::entry($row);
        },true);
    }
    public function index()
    {
        return $this->run(function($identity,$db) {
            $page=$this->request->getGet('page') ?? '1'; $state=$this->request->getGet('state') ?? 'all'; $search=$this->request->getGet('search') ?? '';
            if (!is_string($page) || !ctype_digit($page) || (int)$page<1 || (int)$page>100000 || !in_array($state,['all','review','done','due'],true) || !is_string($search) || mb_strlen($search)>100) throw new DomainException('Choose a valid notebook page, review state and search.',400);
            [$sql,$args,$order]=NotebookExport::query($identity,$state,$search);
            $total=(int)$db->query('SELECT COUNT(*) AS total'.$sql,$args)->getRowArray()['total'];
            $rows=$db->query('SELECT n.lesson_id,l.title,c.id AS course_id,c.title AS course,n.review_state AS state,n.review_on,n.updated_at,n.revision'.$sql.$order.' LIMIT 20 OFFSET '.(((int)$page-1)*20),$args)->getResultArray();
            foreach ($rows as &$row) { $row['lesson_id']=(int)$row['lesson_id']; $row['course_id']=(int)$row['course_id']; $row['revision']=(int)$row['revision']; } unset($row);
            return ['data'=>$rows,'meta'=>['page'=>(int)$page,'per_page'=>20,'total'=>$total]];
        });
    }

    private function exportQuery(bool $download):array {
        $query=$this->request->getGet();if(array_diff(array_keys($query),$download?['state','search','format','version']:['state','search']))throw new DomainException('Use supported notebook export filters.',400);
        return [$query['state']??'all',$query['search']??''];
    }
    public function exportPreview(){return $this->run(function($identity){[$state,$search]=$this->exportQuery(false);return NotebookExport::snapshot($identity,$state,$search)['preview'];});}
    public function exportNotes(){
        $this->response->setHeader('Cache-Control','no-store');$db=db_connect();$started=false;$done=false;
        try {
            $identity=(new AuthService())->authenticate($this->request);if(!$identity)throw new DomainException('Sign in to continue.',401);
            if($identity['role']!=='student')throw new DomainException('Only learners can export their own notebook.',403);
            [$state,$search]=$this->exportQuery(true);$format=$this->request->getGet('format')??'txt';$version=$this->request->getGet('version');
            if(!in_array($format,['txt','csv'],true)||!is_string($version)||!preg_match('/^[a-f0-9]{64}$/D',$version))throw new DomainException('Review the export and choose Text or CSV.',400);
            $db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$started=$db->transBegin();if(!$started)throw new DomainException('Notebook export is unavailable.',503);
            $snapshot=NotebookExport::snapshot($identity,$state,$search);if($version!==$snapshot['preview']['version'])throw new DomainException('Your notebook or lesson access changed. Review the export again.',409);
            if($format==='csv'){
                $rows=[['Lesson','Course','Note','Review status','Review date','Updated at (UTC)','Lesson changed since note saved']];foreach($snapshot['rows'] as $r)$rows[]=array_values($r);
                $response=\App\Services\CsvReport::attachment($this->response,'eduverse-revision-notebook.csv',$rows);
            }else{$response=$this->response->setContentType('text/plain','UTF-8')->setHeader('Content-Disposition','attachment; filename="eduverse-revision-notebook.txt"')->setHeader('X-Content-Type-Options','nosniff')->setBody(NotebookExport::text($snapshot));}
            if(strlen($response->getBody())>NotebookExport::BYTES)throw new DomainException('Export exceeds 4 MB. Narrow the filter or search.',409);
            $done=$db->transStatus()&&$db->transCommit();if(!$done)throw new DomainException('Notebook export could not be prepared.',503);return $response;
        }catch(DomainException $e){$this->response->removeHeader('Content-Disposition');return $this->fail($e->getMessage(),$e->getCode()?:400);}
        finally{if($started&&!$done)$db->transRollback();}
    }
}
