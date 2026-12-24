<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,AssignmentFiles,LearningDelivery,FormUploadProcessor};
use CodeIgniter\RESTful\ResourceController;
use DomainException;
final class AssignmentFilesController extends ResourceController
{
    protected $format='json';
    private function run(callable $operation,bool $write=false)
    {
        $db=db_connect();$done=false;$this->response->setHeader('Cache-Control','no-store');
        try{$identity=(new AuthService())->authenticate($this->request);if(!$identity)throw new DomainException('Authentication required.',401);if($write){if(!$db->transBegin())throw new DomainException('Upload transaction unavailable.',503);LearningDelivery::lock((int)$identity['tenant_id']);}$result=$operation($identity,$db);if($write){$done=$db->transStatus()&&$db->transCommit();if(!$done)throw new DomainException('File changes could not be saved.',500);}return $result instanceof \CodeIgniter\HTTP\ResponseInterface?$result:$this->respond($result);}
        catch(DomainException $error){return $this->fail($error->getMessage(),$error->getCode()?:400);}
        catch(\Throwable $error){log_message('error','Assignment file operation failed: {kind} ({code})',['kind'=>get_class($error),'code'=>$error->getCode()]);return $this->failServerError('Assignment file operation could not complete. Refresh and retry.');}
        finally{if($write&&!$done)$db->transRollback();}
    }
    public function index($assignment=null)
    {
        return $this->run(function($identity,$db)use($assignment){if($identity['role']!=='student')throw new DomainException('Only learners open their answer uploads.',403);$context=AssignmentFiles::context($identity,(int)$assignment);$current=$context['submission'];$files=$current?AssignmentFiles::files((int)$identity['tenant_id'],(int)$current['id'],(int)$current['version_number']):[];
            $unused=$db->table('assignment_files f')->select(AssignmentFiles::META)->where(['f.tenant_id'=>$identity['tenant_id'],'f.assignment_id'=>$assignment,'f.user_id'=>$identity['user_id']])->where('NOT EXISTS (SELECT 1 FROM assignment_version_files v WHERE v.file_id=f.id)',null,false)->orderBy('f.id','DESC')->get(10)->getResultArray();$now=gmdate('Y-m-d H:i:s');
            return ['attachments'=>$files,'unused'=>$unused,'current_version'=>$current?(int)$current['version_number']:0,'submission_text'=>$current['submission_text']??'','can_submit'=>$now<=$context['assignment']['due_at']&&empty($current['graded_at'])];});
    }
    public function upload($assignment)
    {
        return $this->run(function($identity,$db)use($assignment){if($identity['role']!=='student')throw new DomainException('Only learners upload answer attachments.',403);$context=AssignmentFiles::context($identity,(int)$assignment,true,true);$key=LearningDelivery::key($this->request->getPost('request_key'));$file=$this->request->getFile('file');if(!($file instanceof \CodeIgniter\HTTP\Files\UploadedFile)||!$file->isValid()||$file->getSize()<1||$file->getSize()>4194304)throw new DomainException('Choose an assignment file up to 4 MB.',400);
            $extension=strtolower(pathinfo($file->getClientName(),PATHINFO_EXTENSION));if($extension==='jpg')$extension='jpeg';$processed=FormUploadProcessor::process($file->getTempName(),$extension,['types'=>['png','jpeg','webp','pdf','txt'],'maxMb'=>4,'requireScan'=>(bool)filter_var(env('EDUVERSE_LEARNING_REQUIRE_SCAN',false),FILTER_VALIDATE_BOOLEAN)]);$base=pathinfo(basename(str_replace('\\','/',$file->getClientName())),PATHINFO_FILENAME);$name=mb_substr(preg_replace('/[^\pL\pN._ -]/u','_',$base),0,150).'.'.$processed['extension'];$hash=hash('sha256',json_encode([(int)$assignment,$name,hash_file('sha256',$file->getTempName())]));
            $previous=$db->query('SELECT id,name,mime,bytes,processing,created_at,request_hash FROM assignment_files WHERE tenant_id=? AND user_id=? AND request_key=? FOR UPDATE',[$identity['tenant_id'],$identity['user_id'],$key])->getRowArray();if($previous){if(!hash_equals($previous['request_hash'],$hash))throw new DomainException('This upload key was used for a different answer file.',409);unset($previous['request_hash']);return ['file'=>$previous,'replayed'=>true];}
            $count=$db->table('assignment_files f')->where(['f.tenant_id'=>$identity['tenant_id'],'f.assignment_id'=>$assignment,'f.user_id'=>$identity['user_id']])->where('NOT EXISTS (SELECT 1 FROM assignment_version_files v WHERE v.file_id=f.id)',null,false)->countAllResults();if($count>=10)throw new DomainException('Remove unused uploads first. An assignment permits ten unused files per learner.',409);$bytes=strlen($processed['contents']);if(LearningDelivery::usedBytes((int)$identity['tenant_id'])+$bytes>LearningDelivery::QUOTA)throw new DomainException('Workspace learning storage is full. Remove unused uploads or contact the institute.',409);AssignmentFiles::context($identity,(int)$assignment,false,true);$now=gmdate('Y-m-d H:i:s');
            $db->query('INSERT INTO assignment_files(tenant_id,assignment_id,student_id,user_id,name,mime,bytes,contents,processing,request_key,request_hash,created_at) VALUES(?,?,?,?,?,?,?,UNHEX(?),?,?,?,?)',[$identity['tenant_id'],$assignment,$context['student_id'],$identity['user_id'],$name,$processed['mime'],$bytes,bin2hex($processed['contents']),$processed['processing'],$key,$hash,$now]);$id=(int)$db->insertID();LearningDelivery::audit($identity,$id,'learning.answer_file_uploaded');return ['file'=>['id'=>$id,'name'=>$name,'mime'=>$processed['mime'],'bytes'=>$bytes,'processing'=>$processed['processing'],'created_at'=>$now],'replayed'=>false];},true);
    }
    public function content($id)
    {
        return $this->run(function($identity,$db)use($id){$file=$db->table('assignment_files')->select('id,assignment_id,user_id,name,mime,bytes')->where(['id'=>$id,'tenant_id'=>$identity['tenant_id']])->get()->getRowArray();if(!$file)throw new DomainException('File not found.',404);$context=AssignmentFiles::context($identity,(int)$file['assignment_id']);$owner=(int)$file['user_id']===(int)$identity['user_id'];$linked=$db->table('assignment_version_files')->where(['tenant_id'=>$identity['tenant_id'],'file_id'=>$id])->countAllResults()>0;if(!$owner&&(!$context['course']['can_author']||!$linked))throw new DomainException('File not found.',404);$row=$db->table('assignment_files')->select('contents')->where(['id'=>$id,'tenant_id'=>$identity['tenant_id']])->get()->getRowArray();if(!$row)throw new DomainException('File not found.',404);return $this->response->setContentType($file['mime'])->setHeader('Content-Disposition','attachment; filename="answer-'.(int)$id.'.'.pathinfo($file['name'],PATHINFO_EXTENSION).'"')->setHeader('X-Content-Type-Options','nosniff')->setHeader('Content-Length',(string)$file['bytes'])->setBody($row['contents']);});
    }
    public function remove($id)
    {
        return $this->run(function($identity,$db)use($id){if($identity['role']!=='student')throw new DomainException('Only the learner can discard an unused upload.',403);$row=$db->query('SELECT id FROM assignment_files WHERE id=? AND tenant_id=? AND user_id=? FOR UPDATE',[$id,$identity['tenant_id'],$identity['user_id']])->getRowArray();if(!$row)throw new DomainException('Unused file not found.',404);if($db->table('assignment_version_files')->where(['tenant_id'=>$identity['tenant_id'],'file_id'=>$id])->countAllResults())throw new DomainException('Submitted files are retained with answer history and cannot be discarded.',409);$db->table('assignment_files')->where('id',$id)->delete();LearningDelivery::audit($identity,(int)$id,'learning.answer_file_discarded');return ['deleted'=>true];},true);
    }
}
