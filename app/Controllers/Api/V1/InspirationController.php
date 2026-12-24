<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,Inspiration,LearningDelivery};
use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;
final class InspirationController extends ResourceController
{
    protected $format='json';
    private function run(callable $work,bool $write=false,bool $public=false)
    {
        $db=db_connect();$done=false;$this->response->setHeader('Cache-Control','no-store');
        try{$i=(new AuthService())->authenticate($this->request);if(!$i&&!$public)throw new DomainException('Authentication required.',401);if($write){if(!$db->transBegin())throw new DomainException('Content storage unavailable.',503);LearningDelivery::lock($i['tenant_id']);}$result=$work($i,$db);if($write){$done=$db->transStatus()&&$db->transCommit();if(!$done)throw new DomainException('Content changes could not be saved.',500);}return $result instanceof ResponseInterface?$result:$this->respond($result);}catch(DomainException $e){return $this->fail($e->getMessage(),$e->getCode()?:400);}catch(\Throwable $e){log_message('error','Inspiration request failed: {kind}',['kind'=>get_class($e)]);return $this->failServerError('Inspiration is unavailable. Retry shortly.');}finally{if($write&&!$done)$db->transRollback();}
    }
    private function body(array $keys): array
    {
        if(strlen($this->request->getBody())>80000)throw new DomainException('Request exceeds 80 KB.',413);try{$d=json_decode($this->request->getBody(),true,16,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new DomainException('Use valid JSON.',400);}if(!is_array($d)||array_is_list($d)||array_diff(array_keys($d),$keys))throw new DomainException('Unsupported inspiration properties.',400);return $d;
    }
    private function own(array $i,int $id): array
    {
        Inspiration::manager($i,'workspace');$r=db_connect()->query('SELECT '.Inspiration::META.' FROM inspiration_posts WHERE id=? FOR UPDATE',[$id])->getRowArray();if(!$r)throw new DomainException('Content not found.',404);Inspiration::manager($i,$r['scope']);if((int)$r['tenant_id']!==$i['tenant_id']&&$r['scope']!=='platform')throw new DomainException('Content not found.',404);return $r;
    }
    public function posts()
    {
        return $this->run(function($i,$db){$scope=$this->request->getGet('scope')??'workspace';if(!is_string($scope))throw new DomainException('Choose workspace or platform scope.',400);Inspiration::manager($i,$scope);$q=$db->table('inspiration_posts')->select(Inspiration::META)->where('scope',$scope);if($scope==='workspace')$q->where('tenant_id',$i['tenant_id']);$page=max(1,min(100000,(int)$this->request->getGet('page')));$total=(clone $q)->countAllResults();return ['data'=>array_map(fn($r)=>Inspiration::present($r,true),$q->orderBy('id','DESC')->get(20,($page-1)*20)->getResultArray()),'meta'=>['page'=>$page,'per_page'=>20,'total'=>$total]];});
    }
    public function createPost(){return $this->writePost(null);}
    public function updatePost($id){return $this->writePost((int)$id);}
    private function writePost(?int $id)
    {
        return $this->run(function($i,$db)use($id){$d=$this->body(['title','body','language','audience','scope','kind','status','starts_at','ends_at','asset_id','remove_video','captions','transcript','rights_note','rights_confirmed','revision','request_key']);foreach(['title','body','language','audience','scope','kind','status','starts_at','ends_at','captions','transcript','rights_note','request_key'] as $field)if(array_key_exists($field,$d)&&!is_string($d[$field]))throw new DomainException('Use text values for inspiration fields.',400);
            foreach(['remove_video','rights_confirmed'] as $field)if(array_key_exists($field,$d)&&!is_bool($d[$field]))throw new DomainException('Use true or false video options.',400);
            foreach(['asset_id','revision'] as $field)if(array_key_exists($field,$d)&&(!is_int($d[$field])||$d[$field]<1))throw new DomainException('Use a positive video ID and revision.',400);
            if($id&&array_key_exists('request_key',$d)||!$id&&array_key_exists('revision',$d))throw new DomainException('Use a creation request key or an update revision, not both.',400);
            $old=$id?$this->own($i,$id):null;
            if(!$old){Inspiration::manager($i,$d['scope']??'workspace');$key=LearningDelivery::key($d['request_key']??null);$hashData=$d;ksort($hashData);$hash=hash('sha256',json_encode($hashData,JSON_THROW_ON_ERROR));$prior=$db->table('inspiration_receipts r')->select('r.post_id AS id,p.revision,r.request_hash')->join('inspiration_posts p','p.id=r.post_id','left')->where(['r.tenant_id'=>$i['tenant_id'],'r.request_key'=>$key])->get()->getRowArray();if($prior){if(!hash_equals($prior['request_hash'],$hash))throw new DomainException('Request key already used for different content.',409);if($prior['id']===null)throw new DomainException('This creation request was deleted. Use a new request key for new content.',409);return ['id'=>(int)$prior['id'],'revision'=>(int)$prior['revision'],'replayed'=>true];}}
            $r=Inspiration::terms($d,$old);Inspiration::manager($i,$r['scope']);if($old&&($r['scope']!==$old['scope']||$r['kind']!==$old['kind']))throw new DomainException('Scope and content type cannot change after creation.',400);if($old&&($d['revision']??null)!==(int)$old['revision'])throw new DomainException('Content changed. Reload before saving.',409);
            if(isset($d['remove_video'])&&!is_bool($d['remove_video']))throw new DomainException('Remove video must be true or false.',400);
            if(isset($d['asset_id'])&&(!is_int($d['asset_id'])||$d['asset_id']<1))throw new DomainException('Choose an uploaded managed video.',400);
            if(!empty($d['asset_id'])&&($d['remove_video']??false))throw new DomainException('Choose either replace or remove video.',400);
            $video=null;$bytes=$old?(int)$old['video_bytes']:0;$duration=$old['duration_seconds']??null;
            if($d['remove_video']??false){$video='';$bytes=0;$duration=null;}
            if(isset($d['asset_id'])){$asset=$db->table('learning_assets')->where(['id'=>$d['asset_id'],'tenant_id'=>$i['tenant_id'],'kind'=>'video'])->get()->getRowArray();if(!$asset)throw new DomainException('Managed video not found.',404);LearningDelivery::course($i,(int)$asset['course_id'],true,true);if(($d['rights_confirmed']??null)!==true||$r['rights_note']==='')throw new DomainException('Confirm permission to reuse this video and provide its rights/source note.',400);$video=$asset['contents'];$bytes=(int)$asset['bytes'];$duration=$asset['duration_seconds'];}
            if($bytes>0){if($r['rights_note']==='')throw new DomainException('Keep a permission/source note with the copied video.',400);if($r['captions']===''||$r['transcript']==='')throw new DomainException('Video requires captions and a transcript.',400);Inspiration::captions($r['captions']);}
            if($r['kind']==='product_tour'&&$r['status']==='published'&&$bytes===0)throw new DomainException('A product tour requires an approved managed video.',400);
            if(LearningDelivery::usedBytes($i['tenant_id'])-($old&&$old['tenant_id']==$i['tenant_id']?(int)$old['video_bytes']:0)+($old&&$old['tenant_id']!=$i['tenant_id']?0:$bytes)>LearningDelivery::QUOTA)throw new DomainException('Workspace learning storage is full.',409);
            // Shared platform posts retain their original storage owner even when another operator edits them.
            $owner=$old?(int)$old['tenant_id']:$i['tenant_id'];if($old&&$owner!==$i['tenant_id']&&$video!==null&&$bytes>0)throw new DomainException('Only the original storage owner can replace this platform video.',403);
            $r+=['video_bytes'=>$bytes,'duration_seconds'=>$duration,'revision'=>$old?(int)$old['revision']+1:1,'updated_at'=>gmdate('Y-m-d H:i:s')];
            if(!$old){if($db->table('inspiration_posts')->where('tenant_id',$i['tenant_id'])->countAllResults()>=100)throw new DomainException('A workspace supports up to 100 inspiration posts.',409);$db->table('inspiration_posts')->insert($r+['tenant_id'=>$i['tenant_id'],'created_by'=>$i['user_id'],'request_key'=>$key,'request_hash'=>$hash]);$id=(int)$db->insertID();$db->table('inspiration_receipts')->insert(['tenant_id'=>$i['tenant_id'],'request_key'=>$key,'request_hash'=>$hash,'post_id'=>$id,'created_at'=>gmdate('Y-m-d H:i:s')]);}else{$db->table('inspiration_posts')->where('id',$id)->update($r);}
            if($video!==null&&!$db->query('UPDATE inspiration_posts SET video_contents=UNHEX(?) WHERE id=?',[bin2hex($video),$id]))throw new DomainException('Video save failed.',500);LearningDelivery::audit(array_replace($i,['tenant_id'=>$owner]),$id,'inspiration.'.$r['status']);return ['id'=>$id,'revision'=>$r['revision'],'replayed'=>false];},true);
    }
    public function deletePost($id)
    {
        return $this->run(function($i,$db)use($id){$r=$this->own($i,(int)$id);$d=$this->body(['revision']);if(($d['revision']??null)!==(int)$r['revision'])throw new DomainException('Content changed. Reload before deleting.',409);LearningDelivery::audit(array_replace($i,['tenant_id'=>(int)$r['tenant_id']]),(int)$id,'inspiration.deleted');if(!$db->table('inspiration_posts')->where('id',$id)->delete())throw new DomainException('Content deletion failed.',500);return ['deleted'=>true];},true);
    }
    public function feed()
    {
        return $this->run(function($i,$db){if(!in_array($i['role'],['student','teacher'],true))throw new DomainException('This feed is for learners and teachers.',403);$language=$this->request->getGet('language')??'en';$mode=$this->request->getGet('mode')??'today';if(!is_string($language)||!preg_match('/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?\z/',$language)||!in_array($mode,['today','saved','dismissed'],true))throw new DomainException('Choose a language and feed view.',400);$now=gmdate('Y-m-d H:i:s');$q=$db->table('inspiration_posts p')->select('p.'.str_replace(',',',p.',Inspiration::META).',COALESCE(v.saved,0) AS saved,COALESCE(v.dismissed,0) AS dismissed')->join('inspiration_preferences v','v.post_id=p.id AND v.user_id='.(int)$i['user_id'].' AND v.tenant_id='.(int)$i['tenant_id'],'left')->where(['p.kind'=>'daily_spark','p.status'=>'published','p.language'=>$language])->where('p.starts_at <=',$now)->groupStart()->where('p.scope','platform')->orGroupStart()->where('p.scope','workspace')->where('p.tenant_id',$i['tenant_id'])->groupEnd()->groupEnd()->whereIn('p.audience',['all',$i['role']]);
            if($mode==='saved')$q->where('v.saved',1);else{$q->where('p.ends_at >',$now);if($mode==='dismissed')$q->where('v.dismissed',1);else $q->groupStart()->where('v.dismissed',null)->orWhere('v.dismissed',0)->groupEnd();}
            $page=max(1,min(100000,(int)$this->request->getGet('page')));$total=(clone $q)->countAllResults();$rows=$q->orderBy('p.starts_at','DESC')->orderBy('p.id','DESC')->get(5,($page-1)*5)->getResultArray();return ['data'=>array_map(function($r){$r['saved']=(bool)$r['saved'];$r['dismissed']=(bool)$r['dismissed'];return Inspiration::present($r);},$rows),'meta'=>['page'=>$page,'per_page'=>5,'total'=>$total],'server_time'=>gmdate(DATE_RFC3339)];});
    }
    public function preference($id)
    {
        return $this->run(function($i,$db)use($id){$r=Inspiration::row((int)$id);if(!Inspiration::accessible($r,$i,true)||$r['kind']!=='daily_spark')throw new DomainException('Content not found.',404);if($r['ends_at']<=gmdate('Y-m-d H:i:s')&&!$db->table('inspiration_preferences')->where(['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id'],'post_id'=>$id,'saved'=>1])->countAllResults())throw new DomainException('Content not found.',404);$d=$this->body(['saved','dismissed']);if(!count($d)||array_key_exists('saved',$d)&&!is_bool($d['saved'])||array_key_exists('dismissed',$d)&&!is_bool($d['dismissed']))throw new DomainException('Use true or false preference values.',400);$where=['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id'],'post_id'=>$id];$row=$db->table('inspiration_preferences')->where($where)->get()->getRowArray();$values=['saved'=>(int)($d['saved']??$row['saved']??0),'dismissed'=>(int)($d['dismissed']??$row['dismissed']??0),'updated_at'=>gmdate('Y-m-d H:i:s')];if($row)$db->table('inspiration_preferences')->where($where)->update($values);else $db->table('inspiration_preferences')->insert($where+$values);return ['saved'=>(bool)$values['saved'],'dismissed'=>(bool)$values['dismissed']];},true);
    }
    public function publicMedia($id,$type='video')
    {
        $this->response->setHeader('Cache-Control','no-store');
        try{$r=Inspiration::row((int)$id);if($r['kind']!=='product_tour'||!Inspiration::accessible($r,null))return $this->failNotFound('Public product video not found.');}catch(DomainException){return $this->failNotFound('Public product video not found.');}
        return $this->media($id,$type);
    }
    public function media($id,$type='video')
    {
        return $this->run(function($i,$db)use($id,$type){$r=Inspiration::row((int)$id);$admin=false;if($i&&in_array($i['role'],['organization_owner','platform_admin'],true)){$admin=$r['scope']==='workspace'&&(int)$r['tenant_id']===$i['tenant_id']||$r['scope']==='platform'&&AuthService::isPlatformOperator($i);}
            if(!$admin&&!Inspiration::accessible($r,$i,true))throw new DomainException('Media not found.',404);if(!$r['video_bytes']||!in_array($type,['video','captions'],true))throw new DomainException('Media not found.',404);if(!$admin&&$r['kind']==='product_tour'&&!Inspiration::accessible($r,null))throw new DomainException('Media not found.',404);
            if(!$admin&&$r['kind']==='daily_spark'&&$r['ends_at']<=gmdate('Y-m-d H:i:s')&&!$db->table('inspiration_preferences')->where(['tenant_id'=>$i['tenant_id'],'user_id'=>$i['user_id'],'post_id'=>$id,'saved'=>1])->countAllResults())throw new DomainException('Media not found.',404);
            if($type==='captions')return $this->response->setContentType('text/vtt')->setHeader('X-Content-Type-Options','nosniff')->setBody($r['captions']);
            $size=(int)$r['video_bytes'];$start=0;$end=$size-1;$status=200;$range=$this->request->getHeaderLine('Range');if($range!==''){if(!preg_match('/\Abytes=(\d*)-(\d*)\z/',$range,$m)||$m[1]===''&&$m[2]==='')return $this->response->setStatusCode(416)->setHeader('Content-Range','bytes */'.$size)->setBody('');if($m[1]===''){$length=(int)$m[2];if($length<1)return $this->response->setStatusCode(416)->setHeader('Content-Range','bytes */'.$size)->setBody('');$start=max(0,$size-$length);}else{$start=(int)$m[1];$end=$m[2]===''?$end:min($end,(int)$m[2]);}if($start>$end||$start>=$size)return $this->response->setStatusCode(416)->setHeader('Content-Range','bytes */'.$size)->setBody('');$status=206;$this->response->setHeader('Content-Range','bytes '.$start.'-'.$end.'/'.$size);}
            $bytes=$db->query('SELECT SUBSTRING(video_contents,?,?) AS bytes FROM inspiration_posts WHERE id=?',[$start+1,$end-$start+1,$id])->getRowArray()['bytes'];return $this->response->setStatusCode($status)->setContentType('video/mp4')->setHeader('Accept-Ranges','bytes')->setHeader('Content-Length',(string)strlen($bytes))->setHeader('X-Content-Type-Options','nosniff')->setBody($bytes);
        },false,true);
    }
    public function publicTour(){return $this->run(fn()=>['data'=>Inspiration::publicTour()],false,true);}
}
