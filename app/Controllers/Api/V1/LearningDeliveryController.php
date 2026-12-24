<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,LearningDelivery,FormUploadProcessor};
use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;
final class LearningDeliveryController extends ResourceController
{
    protected $format='json';
    private const META='id,tenant_id,course_id,kind,name,mime,bytes,processing,duration_seconds,published,revision,created_at';
    private function run(callable $work,bool $write=false)
    {
        $this->response->setHeader('Cache-Control','no-store');$db=db_connect();$done=false;
        try{$identity=(new AuthService())->authenticate($this->request);if(!$identity)throw new DomainException('Authentication required.',401);if($write){if(!$db->transBegin())throw new DomainException('Delivery transaction unavailable.',503);LearningDelivery::lock((int)$identity['tenant_id']);}$result=$work($identity,$db);if($write){$done=$db->transStatus()&&$db->transCommit();if(!$done)throw new DomainException('Delivery changes could not be saved.',500);}return $result instanceof ResponseInterface?$result:$this->respond($result);}
        catch(DomainException $error){return $this->fail($error->getMessage(),$error->getCode()?:400);}
        catch(\Throwable $error){log_message('error','Learning delivery failed: {kind} ({code})',['kind'=>get_class($error),'code'=>$error->getCode()]);return $this->failServerError('Learning delivery could not complete. Refresh and retry.');}
        finally{if($write&&!$done)$db->transRollback();}
    }
    private function body(array $keys): array
    {
        if(strlen($this->request->getBody())>30000)throw new DomainException('Request exceeds 30 KB.',413);try{$data=json_decode($this->request->getBody(),true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Use a valid JSON object.',400);}if(!is_array($data)||array_diff(array_keys($data),$keys))throw new DomainException('Use supported delivery properties.',400);return $data;
    }
    private function asset(array $identity,int $id,bool $author=false,bool $lock=false): array
    {
        $db=db_connect();$row=$db->table('learning_assets')->select(self::META)->where(['id'=>$id,'tenant_id'=>$identity['tenant_id']])->get()->getRowArray();if(!$row)throw new DomainException('Asset not found.',404);
        $course=LearningDelivery::course($identity,(int)$row['course_id'],$author,$lock);
        if(!$course['can_author']){
            $visible=$row['kind']==='material'&&(bool)$row['published'];
            if($row['kind']==='video')$visible=$db->table('lessons l')->join('course_modules m','m.id=l.module_id AND m.tenant_id=l.tenant_id')->where(['l.tenant_id'=>$identity['tenant_id'],'m.course_id'=>$row['course_id'],'l.content_type'=>'video','l.content'=>(string)$row['id']])->where('l.published_at <=',gmdate('Y-m-d H:i:s'))->countAllResults()>0;
            if(!$visible)throw new DomainException('Asset not found.',404);
        }
        return $row;
    }
    public function assets($courseId)
    {
        return $this->run(function($identity,$db)use($courseId){$course=LearningDelivery::course($identity,(int)$courseId);$query=$db->table('learning_assets')->select(self::META)->where(['tenant_id'=>$identity['tenant_id'],'course_id'=>$courseId]);if(!$course['can_author'])$query->where(['kind'=>'material','published'=>1]);$page=max(1,min(100000,(int)$this->request->getGet('page')));$total=(clone $query)->countAllResults();$used=$course['can_author']?LearningDelivery::usedBytes((int)$identity['tenant_id']):null;return ['data'=>$query->orderBy('id','DESC')->get(25,($page-1)*25)->getResultArray(),'meta'=>['page'=>$page,'per_page'=>25,'total'=>$total],'storage'=>['used_bytes'=>$used,'quota_bytes'=>LearningDelivery::QUOTA]];});
    }
    public function upload($courseId)
    {
        return $this->run(function($identity,$db)use($courseId){
            LearningDelivery::course($identity,(int)$courseId,true,true);$kind=$this->request->getPost('kind');$published=$this->request->getPost('published')??'0';$key=LearningDelivery::key($this->request->getPost('request_key'));
            if(!in_array($kind,['video','material'],true)||!in_array($published,['0','1'],true)||($kind==='video'&&$published!=='0'))throw new DomainException('Choose video (lesson-controlled visibility) or material with draft/published visibility.',400);
            $file=$this->request->getFile('file');$max=($kind==='video'?25:4)*1024*1024;
            if(!($file instanceof \CodeIgniter\HTTP\Files\UploadedFile)||!$file->isValid()||$file->getSize()<1||$file->getSize()>$max)throw new DomainException('Choose a file up to '.($kind==='video'?'25 MB for video.':'4 MB for materials.'),400);
            $extension=strtolower(pathinfo($file->getClientName(),PATHINFO_EXTENSION));if($extension==='jpg')$extension='jpeg';if(($kind==='video'&&$extension!=='mp4')||($kind==='material'&&!in_array($extension,['png','jpeg','webp','pdf','txt'],true)))throw new DomainException('Use MP4 video, or PDF/plain text/PNG/JPEG/WebP material.',400);
            $processed=$kind==='video'?LearningDelivery::video($file->getTempName()):FormUploadProcessor::process($file->getTempName(),$extension,['types'=>['png','jpeg','webp','pdf','txt'],'maxMb'=>4,'requireScan'=>(bool)filter_var(env('EDUVERSE_LEARNING_REQUIRE_SCAN',false),FILTER_VALIDATE_BOOLEAN)]);
            $base=pathinfo(basename(str_replace('\\','/',$file->getClientName())),PATHINFO_FILENAME);$name=mb_substr(preg_replace('/[^\pL\pN._ -]/u','_',$base),0,150).'.'.$processed['extension'];$bytes=strlen($processed['contents']);$hash=hash('sha256',json_encode([(int)$courseId,$kind,$name,$published,hash_file('sha256',$file->getTempName())]));
            $previous=$db->query('SELECT id,request_hash FROM learning_assets WHERE tenant_id=? AND request_key=? FOR UPDATE',[$identity['tenant_id'],$key])->getRowArray();if($previous){if(!hash_equals($previous['request_hash'],$hash))throw new DomainException('This upload key was already used for a different file.',409);return ['id'=>(int)$previous['id'],'replayed'=>true];}
            if($db->table('learning_assets')->where(['tenant_id'=>$identity['tenant_id'],'course_id'=>$courseId])->countAllResults()>=100)throw new DomainException('A course supports up to 100 assets. Remove unused assets first.',409);
            $used=LearningDelivery::usedBytes((int)$identity['tenant_id']);if($used+$bytes>LearningDelivery::QUOTA)throw new DomainException('Workspace learning storage is limited to 250 MB. Remove unused assets first.',409);
            if(!$db->query('INSERT INTO learning_assets(tenant_id,course_id,kind,name,mime,bytes,contents,processing,duration_seconds,published,request_key,request_hash,created_by,created_at) VALUES(?,?,?,?,?,?,UNHEX(?),?,?,?,?,?,?,?)',[$identity['tenant_id'],$courseId,$kind,$name,$processed['mime'],$bytes,bin2hex($processed['contents']),$processed['processing'],$processed['duration_seconds']??null,(int)$published,$key,$hash,$identity['user_id'],gmdate('Y-m-d H:i:s')]))throw new DomainException('Asset could not be stored.',500);
            $id=(int)$db->insertID();LearningDelivery::audit($identity,$id,'learning.asset_uploaded');return ['id'=>$id,'replayed'=>false];
        },true);
    }
    public function updateAsset($id)
    {
        return $this->run(function($identity,$db)use($id){$row=$this->asset($identity,(int)$id,true,true);$data=$this->body(['revision','published']);if(($data['revision']??null)!==(int)$row['revision'])throw new DomainException('Asset changed. Reload before saving.',409);if($row['kind']!=='material'||!is_bool($data['published']??null))throw new DomainException('Only material visibility can be changed; video visibility follows its lessons.',400);$db->table('learning_assets')->where('id',$id)->update(['published'=>(int)$data['published'],'revision'=>(int)$row['revision']+1]);LearningDelivery::audit($identity,(int)$id,'learning.asset_visibility');return ['id'=>(int)$id,'revision'=>(int)$row['revision']+1];},true);
    }
    public function deleteAsset($id)
    {
        return $this->run(function($identity,$db)use($id){$row=$this->asset($identity,(int)$id,true,true);$data=$this->body(['revision']);if(($data['revision']??null)!==(int)$row['revision'])throw new DomainException('Asset changed. Reload before removing.',409);if($db->table('lessons')->where(['tenant_id'=>$identity['tenant_id'],'content_type'=>'video','content'=>(string)$id])->countAllResults())throw new DomainException('A lesson uses this video. Change its lesson content before removing the asset.',409);if($db->table('digital_board_backgrounds')->where(['tenant_id'=>$identity['tenant_id'],'asset_id'=>$id])->countAllResults())throw new DomainException('A saved digital board uses this material. It cannot be removed.',409);$db->table('learning_assets')->where('id',$id)->delete();LearningDelivery::audit($identity,(int)$id,'learning.asset_deleted');return ['deleted'=>true];},true);
    }
    public function content($id)
    {
        return $this->run(function($identity,$db)use($id){$asset=$this->asset($identity,(int)$id);$size=(int)$asset['bytes'];$start=0;$end=$size-1;$status=200;$range=$this->request->getHeaderLine('Range');
            if($range!==''){
                if(!preg_match('/\Abytes=(\d*)-(\d*)\z/',$range,$parts)||($parts[1]===''&&$parts[2]===''))return $this->response->setStatusCode(416)->setHeader('Content-Range','bytes */'.$size)->setBody('');
                if($parts[1]===''){$length=(int)$parts[2];if($length<1)return $this->response->setStatusCode(416)->setHeader('Content-Range','bytes */'.$size)->setBody('');$start=max(0,$size-$length);}else{$start=(int)$parts[1];$end=$parts[2]===''?$size-1:min($size-1,(int)$parts[2]);}
                if($start>$end||$start>=$size)return $this->response->setStatusCode(416)->setHeader('Content-Range','bytes */'.$size)->setBody('');$status=206;$this->response->setHeader('Content-Range','bytes '.$start.'-'.$end.'/'.$size);
            }
            $row=$db->query('SELECT SUBSTRING(contents,?,?) AS contents FROM learning_assets WHERE id=? AND tenant_id=?',[$start+1,$end-$start+1,$id,$identity['tenant_id']])->getRowArray();
            if(!$row)throw new DomainException('Asset not found.',404);
            return $this->response->setStatusCode($status)->setContentType($asset['mime'])->setHeader('X-Content-Type-Options','nosniff')->setHeader('Accept-Ranges','bytes')->setHeader('Content-Length',(string)($end-$start+1))->setHeader('Content-Disposition',($asset['kind']==='video'?'inline':'attachment').'; filename="asset-'.(int)$id.'.'.pathinfo($asset['name'],PATHINFO_EXTENSION).'"')->setBody($row['contents']);
        });
    }
    public function classrooms($courseId)
    {
        return $this->run(function($identity,$db)use($courseId){$course=LearningDelivery::course($identity,(int)$courseId);$query=$db->table('learning_classrooms')->select('id,title,starts_at,ends_at,cancelled,revision'.($course['can_author']?',join_url':''))->where(['tenant_id'=>$identity['tenant_id'],'course_id'=>$courseId]);$page=max(1,min(100000,(int)$this->request->getGet('page')));$total=(clone $query)->countAllResults();$rows=$query->orderBy('starts_at','DESC')->orderBy('id','DESC')->get(25,($page-1)*25)->getResultArray();foreach($rows as &$row){$row['starts_at']=str_replace(' ','T',$row['starts_at']).'Z';$row['ends_at']=str_replace(' ','T',$row['ends_at']).'Z';$row['join_available']=!$row['cancelled']&&strtotime($row['starts_at'])-900<=time()&&strtotime($row['ends_at'])>=time();}unset($row);return ['data'=>$rows,'meta'=>['page'=>$page,'per_page'=>25,'total'=>$total],'server_time'=>gmdate('Y-m-d\\TH:i:s\\Z')];});
    }
    public function createClassroom($courseId)
    {
        return $this->run(function($identity,$db)use($courseId){LearningDelivery::course($identity,(int)$courseId,true,true);$data=$this->body(['title','starts_at','ends_at','join_url','request_key']);$key=LearningDelivery::key($data['request_key']??null);$terms=LearningDelivery::classroom($data);$hash=hash('sha256',json_encode([(int)$courseId,$terms],JSON_THROW_ON_ERROR));$old=$db->query('SELECT id,request_hash FROM learning_classrooms WHERE tenant_id=? AND request_key=? FOR UPDATE',[$identity['tenant_id'],$key])->getRowArray();if($old){if(!hash_equals($old['request_hash'],$hash))throw new DomainException('This request key was used for different classroom details.',409);return ['id'=>(int)$old['id'],'replayed'=>true];}$db->table('learning_classrooms')->insert($terms+['tenant_id'=>$identity['tenant_id'],'course_id'=>$courseId,'request_key'=>$key,'request_hash'=>$hash,'created_by'=>$identity['user_id'],'created_at'=>gmdate('Y-m-d H:i:s')]);$id=(int)$db->insertID();LearningDelivery::audit($identity,$id,'learning.classroom_created');return ['id'=>$id,'replayed'=>false];},true);
    }
    public function updateClassroom($id)
    {
        return $this->run(function($identity,$db)use($id){$row=$db->table('learning_classrooms')->where(['id'=>$id,'tenant_id'=>$identity['tenant_id']])->get()->getRowArray();if(!$row)throw new DomainException('Classroom not found.',404);LearningDelivery::course($identity,(int)$row['course_id'],true,true);$data=$this->body(['revision','title','starts_at','ends_at','join_url','cancelled']);if(($data['revision']??null)!==(int)$row['revision'])throw new DomainException('Classroom changed. Reload before editing.',409);$base=$row;foreach(['starts_at','ends_at'] as $key)$base[$key]=str_replace(' ','T',$row[$key]).'Z';$base['cancelled']=(bool)$row['cancelled'];$terms=LearningDelivery::classroom(array_replace($base,$data));$db->table('learning_classrooms')->where('id',$id)->update($terms+['revision'=>(int)$row['revision']+1]);LearningDelivery::audit($identity,(int)$id,'learning.classroom_updated');return ['id'=>(int)$id,'revision'=>(int)$row['revision']+1];},true);
    }
    public function join($id)
    {
        return $this->run(function($identity,$db)use($id){$row=$db->table('learning_classrooms')->where(['id'=>$id,'tenant_id'=>$identity['tenant_id']])->get()->getRowArray();if(!$row)throw new DomainException('Classroom not found.',404);LearningDelivery::course($identity,(int)$row['course_id']);if($row['cancelled']||strtotime($row['starts_at'].' UTC')-900>time()||strtotime($row['ends_at'].' UTC')<time())throw new DomainException('Join is available from 15 minutes before the class until its end; cancelled classes cannot be joined.',409);LearningDelivery::audit($identity,(int)$id,'learning.classroom_join_requested');return ['join_url'=>$row['join_url'],'ends_at'=>str_replace(' ','T',$row['ends_at']).'Z','provider_security_required'=>true];});
    }
}
