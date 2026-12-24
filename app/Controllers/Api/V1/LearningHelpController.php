<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,LearningDelivery};
use CodeIgniter\RESTful\ResourceController;
use DomainException;

final class LearningHelpController extends ResourceController
{
    protected $format = 'json';
    private bool $writing = false;
    private function run(callable $work, bool $write = false)
    {
        $db = db_connect(); $committed = false;
        $this->response->setHeader('Cache-Control', 'no-store');
        try {
            $i = (new AuthService())->authenticate($this->request);
            if (!$i) throw new DomainException('Sign in to use learning support.', 401);
            if (!in_array($i['role'], ['student','teacher','organization_owner','platform_admin'], true)) throw new DomainException('Learning support is available to learners and course staff.', 403);
            if ($write) {
                if (!$db->transBegin()) throw new DomainException('Learning support is temporarily unavailable.', 503);
                LearningDelivery::lock($i['tenant_id']);
            }
            $this->writing = $write;
            $result = $work($i, $db);
            if ($write) {
                $committed = $db->transStatus() && $db->transCommit();
                if (!$committed) throw new DomainException('Your change could not be saved. Retry safely.', 500);
            }
            return $result instanceof \CodeIgniter\HTTP\ResponseInterface ? $result : $this->respond($result);
        } catch (DomainException $e) { return $this->fail($e->getMessage(), $e->getCode() ?: 400);
        } catch (\Throwable $e) {
            log_message('error', 'Learning support failed: {kind}', ['kind'=>get_class($e)]);
            return $this->failServerError('Learning support unavailable. Please retry.');
        } finally { if ($write && !$committed) $db->transRollback(); }
    }
    private function body(array $allowed): array
    {
        if (strlen($this->request->getBody()) > 2900000) throw new DomainException('Use a screenshot smaller than 2 MB.', 413);
        try { $d = json_decode($this->request->getBody(), true, 16, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new DomainException('Use valid JSON.', 400); }
        if (!is_array($d) || array_is_list($d) || array_diff(array_keys($d), $allowed)) throw new DomainException('Unsupported learning support properties.', 400);
        return $d;
    }
    private function text(mixed $value, int $max, string $name): string
    {
        if (!is_string($value) || trim($value)==='' || mb_strlen($value)>$max) throw new DomainException("Enter $name, up to $max characters.", 400);
        return trim($value);
    }
    private function revision(array $d): int
    {
        if (!is_int($d['revision']??null) || $d['revision']<1) throw new DomainException('Include the current conversation revision.', 400);
        return $d['revision'];
    }
    private function page(): int
    {
        $value = $this->request->getGet('page') ?? '1';
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,5}\z/', $value)) throw new DomainException('Choose a valid page.',400);
        return (int)$value;
    }
    private function scope(array $i): array
    {
        $sql = ' FROM lessons l JOIN course_modules m ON m.id=l.module_id AND m.tenant_id=l.tenant_id JOIN courses c ON c.id=m.course_id AND c.tenant_id=m.tenant_id ';
        $where = 'l.tenant_id=?'; $args = [$i['tenant_id']];
        if ($i['role']==='student') {
            $where .= " AND c.status='published' AND l.published_at<=UTC_TIMESTAMP() AND EXISTS(SELECT 1 FROM course_enrollments e JOIN student_profiles p ON p.id=e.student_id AND p.tenant_id=e.tenant_id WHERE e.tenant_id=c.tenant_id AND e.course_id=c.id AND p.user_id=?)";
            $args[] = $i['user_id'];
        } elseif ($i['role']==='teacher') { $where .= ' AND c.instructor_user_id=?'; $args[]=$i['user_id']; }
        return [$sql,$where,$args];
    }
    private function thread(array $i, int $id): array
    {
        [$sql,$where,$args]=$this->scope($i);
        $sql .= ' JOIN learning_help_threads t ON t.lesson_id=l.id AND t.tenant_id=l.tenant_id JOIN users u ON u.id=t.learner_user_id AND u.tenant_id=t.tenant_id ';
        $where .= ' AND t.id=?'; $args[]=$id;
        if ($i['role']==='student') { $where.=' AND t.learner_user_id=?'; $args[]=$i['user_id']; }
        $row=db_connect()->query('SELECT t.*,c.id AS course_id,c.title AS course,l.title AS lesson,u.display_name AS learner'.$sql.' WHERE '.$where.($this->writing?' FOR UPDATE':''),$args)->getRowArray();
        if (!$row) throw new DomainException('Conversation not found or course access changed.',404);
        foreach (['id','tenant_id','lesson_id','learner_user_id','course_id','revision'] as $key) $row[$key]=(int)$row[$key];
        return $row;
    }
    public function lessons()
    {
        return $this->run(function($i,$db){
            [$sql,$where,$args]=$this->scope($i); $page=$this->page();
            $rows=$db->query('SELECT l.id,l.title,c.id AS course_id,c.title AS course'.$sql.' WHERE '.$where.' ORDER BY c.title,m.position,l.position,l.id LIMIT 26 OFFSET '.(($page-1)*25),$args)->getResultArray();
            $more=count($rows)>25; $rows=array_slice($rows,0,25);
            foreach($rows as &$row){$row['id']=(int)$row['id'];$row['course_id']=(int)$row['course_id'];}
            return ['data'=>$rows,'page'=>$page,'has_more'=>$more];
        });
    }
    public function index()
    {
        return $this->run(function($i,$db){
            [$sql,$where,$args]=$this->scope($i);
            $sql.=' JOIN learning_help_threads t ON t.lesson_id=l.id AND t.tenant_id=l.tenant_id JOIN users u ON u.id=t.learner_user_id AND u.tenant_id=t.tenant_id ';
            if ($i['role']==='student') {$where.=' AND t.learner_user_id=?';$args[]=$i['user_id'];}
            $summary=$db->query("SELECT COUNT(*) AS total,COALESCE(SUM(t.status='waiting_teacher'),0) AS waiting_teacher,COALESCE(SUM(t.status='waiting_learner'),0) AS waiting_learner,COALESCE(SUM(t.status='resolved'),0) AS resolved,COALESCE(SUM(EXISTS(SELECT 1 FROM learning_help_messages h WHERE h.thread_id=t.id AND h.user_id<>? AND h.id>COALESCE((SELECT s.message_id FROM learning_help_seen s WHERE s.thread_id=t.id AND s.user_id=?),0))),0) AS unread".$sql.' WHERE '.$where,[$i['user_id'],$i['user_id'],...$args])->getRowArray();
            $status=$this->request->getGet('status')??'all';
            if (!in_array($status,['all','waiting_teacher','waiting_learner','resolved'],true)) throw new DomainException('Choose a valid conversation status.',400);
            if($status!=='all'){$where.=' AND t.status=?';$args[]=$status;}
            $page=$this->page();
            $rows=$db->query('SELECT t.id,t.title,t.status,t.revision,t.lesson_id,t.updated_at,c.id AS course_id,c.title AS course,l.title AS lesson,u.display_name AS learner,EXISTS(SELECT 1 FROM learning_help_messages h WHERE h.thread_id=t.id AND h.user_id<>? AND h.id>COALESCE((SELECT s.message_id FROM learning_help_seen s WHERE s.thread_id=t.id AND s.user_id=?),0)) AS unread'.$sql.' WHERE '.$where.' ORDER BY t.updated_at DESC,t.id DESC LIMIT 21 OFFSET '.(($page-1)*20),[$i['user_id'],$i['user_id'],...$args])->getResultArray();
            $more=count($rows)>20;$rows=array_slice($rows,0,20);
            foreach($rows as &$row){foreach(['id','revision','lesson_id','course_id'] as $k)$row[$k]=(int)$row[$k];$row['unread']=(bool)$row['unread'];}
            return ['data'=>$rows,'summary'=>array_map('intval',$summary),'page'=>$page,'has_more'=>$more,'generated_at'=>gmdate(DATE_RFC3339)];
        });
    }
    private function image(mixed $value): ?string
    {
        if ($value===null) return null;
        if (!is_string($value) || strlen($value)>2800000 || !preg_match('#\Adata:image/(png|jpeg);base64,([A-Za-z0-9+/=]+)\z#',$value,$m)) throw new DomainException('Attach a PNG or JPEG image up to 2 MB.',400);
        $bytes=base64_decode($m[2],true);$info=$bytes===false?false:@getimagesizefromstring($bytes);
        if (!$info || strlen($bytes)>2097152 || !in_array($info[2],[IMAGETYPE_PNG,IMAGETYPE_JPEG],true) || $info[0]*$info[1]>8000000) throw new DomainException('Use a valid PNG or JPEG up to 2 MB and 8 megapixels.',400);
        $image=@imagecreatefromstring($bytes);if(!$image)throw new DomainException('Image could not be processed.',400);
        ob_start();imagepng($image,null,7);$safe=ob_get_clean();imagedestroy($image);
        if(strlen($safe)>2097152)throw new DomainException('Processed screenshot exceeds 2 MB. Resize it and retry.',400);
        return $safe;
    }
    private function receipt(array $i,string $key,string $hash,?int $thread=null): ?array
    {
        $old=db_connect()->table('learning_help_messages')->select('id,thread_id,request_hash')->where(['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id'],'request_key'=>$key])->get()->getRowArray();
        if(!$old)return null;
        if(!hash_equals($old['request_hash'],$hash)||($thread!==null&&(int)$old['thread_id']!==$thread))throw new DomainException('This request key was already used for a different message.',409);
        return ['thread_id'=>(int)$old['thread_id'],'message_id'=>(int)$old['id']];
    }
    private function message(array $i,int $thread,array $d,string $hash): int
    {
        $db=db_connect();
        if($db->table('learning_help_messages')->where('thread_id',$thread)->countAllResults()>=100)throw new DomainException('This conversation has reached 100 messages. Start a new lesson question.',409);
        $image=$this->image($d['image']??null);
        if($image && LearningDelivery::usedBytes($i['tenant_id'])+strlen($image)>LearningDelivery::QUOTA)throw new DomainException('Workspace storage is full. Send text or ask an administrator to free space.',409);
        $db->table('learning_help_messages')->insert(['tenant_id'=>$i['tenant_id'],'thread_id'=>$thread,'user_id'=>$i['user_id'],'author_role'=>$i['role'],'body'=>$d['body'],'image_contents'=>$image,'image_bytes'=>$image?strlen($image):0,'request_key'=>$d['request_key'],'request_hash'=>$hash,'created_at'=>gmdate('Y-m-d H:i:s')]);
        return (int)$db->insertID();
    }
    private function terms(array $d): array
    {
        $d['body']=$this->text($d['body']??null,2000,'a message');$d['request_key']=LearningDelivery::key($d['request_key']??null);
        if(isset($d['image'])&&!is_string($d['image']))throw new DomainException('Use an image data URL.',400);
        return $d;
    }
    public function create()
    {
        return $this->run(function($i,$db){
            if($i['role']!=='student')throw new DomainException('Only learners can start a lesson question.',403);
            $d=$this->terms($this->body(['lesson_id','title','body','image','request_key']));$d['title']=$this->text($d['title']??null,120,'a short question title');
            if(!is_int($d['lesson_id']??null)||$d['lesson_id']<1)throw new DomainException('Choose an available lesson.',400);
            [$sql,$where,$args]=$this->scope($i);$lesson=$db->query('SELECT l.id'.$sql.' WHERE '.$where.' AND l.id=? FOR UPDATE',[...$args,$d['lesson_id']])->getRowArray();
            if(!$lesson)throw new DomainException('Lesson not found or enrollment changed.',404);
            ksort($d);$hash=hash('sha256',json_encode($d,JSON_THROW_ON_ERROR));$old=$this->receipt($i,$d['request_key'],$hash);
            if($old)return $old;
            if($db->table('learning_help_threads')->where(['tenant_id'=>$i['tenant_id'],'learner_user_id'=>$i['user_id']])->where('status !=','resolved')->countAllResults()>=50)throw new DomainException('You have 50 open questions. Follow up or resolve an existing question first.',409);
            $db->table('learning_help_threads')->insert(['tenant_id'=>$i['tenant_id'],'lesson_id'=>$d['lesson_id'],'learner_user_id'=>$i['user_id'],'title'=>$d['title'],'status'=>'waiting_teacher','revision'=>1,'created_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s')]);$id=(int)$db->insertID();
            $message=$this->message($i,$id,$d,$hash);LearningDelivery::audit($i,$id,'help_question_created');
            return ['thread_id'=>$id,'message_id'=>$message];
        },true);
    }
    public function showThread($id)
    {
        return $this->run(function($i,$db)use($id){
            $thread=$this->thread($i,(int)$id);
            $rows=$db->query('SELECT h.id,h.user_id,h.author_role,h.body,h.image_bytes,h.created_at,u.display_name AS author FROM learning_help_messages h JOIN users u ON u.id=h.user_id AND u.tenant_id=h.tenant_id WHERE h.thread_id=? ORDER BY h.id LIMIT 100',[$id])->getResultArray();
            foreach($rows as &$r){foreach(['id','user_id','image_bytes'] as $k)$r[$k]=(int)$r[$k];$r['mine']=$r['user_id']===$i['user_id'];}
            return ['thread'=>$thread,'messages'=>$rows,'can_resolve'=>$i['role']!=='teacher'];
        });
    }
    public function reply($id)
    {
        return $this->run(function($i,$db)use($id){
            $thread=$this->thread($i,(int)$id);$d=$this->terms($this->body(['body','image','revision','request_key']));$revision=$this->revision($d);
            $hashTerms=$d;unset($hashTerms['revision']);ksort($hashTerms);$hash=hash('sha256',json_encode($hashTerms,JSON_THROW_ON_ERROR));$old=$this->receipt($i,$d['request_key'],$hash,(int)$id);if($old)return $old;
            if($revision!==$thread['revision'])throw new DomainException('New activity arrived. Refresh the conversation before replying; your draft is kept.',409);
            if($thread['status']==='resolved')throw new DomainException('Reopen this question before replying.',409);
            $message=$this->message($i,(int)$id,$d,$hash);
            $db->table('learning_help_threads')->where('id',$id)->update(['status'=>$i['role']==='student'?'waiting_teacher':'waiting_learner','revision'=>$revision+1,'updated_at'=>gmdate('Y-m-d H:i:s')]);
            LearningDelivery::audit($i,(int)$id,'help_reply_created');return ['thread_id'=>(int)$id,'message_id'=>$message];
        },true);
    }
    public function status($id)
    {
        return $this->run(function($i,$db)use($id){
            $t=$this->thread($i,(int)$id);if($i['role']==='teacher')throw new DomainException('The learner or workspace manager can resolve or reopen a question.',403);
            $d=$this->body(['status','revision']);$revision=$this->revision($d);
            if(!in_array($d['status']??null,['resolved','waiting_teacher'],true))throw new DomainException('Resolve the question or reopen it for a teacher.',400);
            if($d['status']===$t['status'])return ['revision'=>$t['revision'],'status'=>$t['status']];
            if($revision!==$t['revision'])throw new DomainException('The conversation changed. Refresh before changing its status.',409);
            if($d['status']==='waiting_teacher'&&$t['status']!=='resolved')throw new DomainException('This question is already open.',409);
            $db->table('learning_help_threads')->where('id',$id)->update(['status'=>$d['status'],'revision'=>$revision+1,'updated_at'=>gmdate('Y-m-d H:i:s')]);LearningDelivery::audit($i,(int)$id,'help_'.$d['status']);return ['revision'=>$revision+1,'status'=>$d['status']];
        },true);
    }
    public function seen($id)
    {
        return $this->run(function($i,$db)use($id){
            $this->thread($i,(int)$id);$d=$this->body(['message_id']);
            if(!is_int($d['message_id']??null)||!$db->table('learning_help_messages')->where(['id'=>$d['message_id'],'thread_id'=>$id])->countAllResults())throw new DomainException('Choose a message in this conversation.',400);
            $db->query('INSERT INTO learning_help_seen(tenant_id,thread_id,user_id,message_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE message_id=GREATEST(message_id,VALUES(message_id))',[$i['tenant_id'],$id,$i['user_id'],$d['message_id']]);return ['seen'=>true];
        },true);
    }
    public function imageFile($id,$messageId)
    {
        return $this->run(function($i,$db)use($id,$messageId){
            $this->thread($i,(int)$id);$row=$db->table('learning_help_messages')->select('image_contents')->where(['thread_id'=>$id,'id'=>$messageId])->get()->getRowArray();
            if(!$row||!$row['image_contents'])throw new DomainException('Screenshot not found.',404);
            return $this->response->setHeader('Content-Type','image/png')->setHeader('X-Content-Type-Options','nosniff')->setHeader('Content-Disposition','inline; filename="lesson-question.png"')->setBody($row['image_contents']);
        });
    }
}
