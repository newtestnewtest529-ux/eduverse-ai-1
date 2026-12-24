<?php
namespace App\Services;
use DomainException;
final class LearningDelivery
{
    public const QUOTA=262144000;
    public static function usedBytes(int $tenant): int
    {
        $db=db_connect();$assets=(int)($db->table('learning_assets')->selectSum('bytes')->where('tenant_id',$tenant)->get()->getRowArray()['bytes']??0);$answers=(int)($db->table('assignment_files')->selectSum('bytes')->where('tenant_id',$tenant)->get()->getRowArray()['bytes']??0);$boards=(int)($db->table('digital_boards')->selectSum('bytes')->where('tenant_id',$tenant)->get()->getRowArray()['bytes']??0);$backgrounds=(int)($db->table('digital_board_backgrounds')->selectSum('bytes')->where('tenant_id',$tenant)->get()->getRowArray()['bytes']??0);$inspiration=(int)($db->table('inspiration_posts')->selectSum('video_bytes')->where('tenant_id',$tenant)->get()->getRowArray()['video_bytes']??0);$help=(int)($db->table('learning_help_messages')->selectSum('image_bytes')->where('tenant_id',$tenant)->get()->getRowArray()['image_bytes']??0);return $assets+$answers+$boards+$backgrounds+$inspiration+$help;
    }
    public static function lock(int $tenant): void
    {
        if(!db_connect()->query('INSERT INTO learning_delivery_locks(tenant_id) VALUES(?) ON DUPLICATE KEY UPDATE tenant_id=VALUES(tenant_id)',[$tenant]))throw new DomainException('Learning delivery is busy. Retry.',409);
    }
    public static function course(array $identity,int $id,bool $author=false,bool $lock=false): array
    {
        $db=db_connect();$course=$db->query('SELECT * FROM courses WHERE id=? AND tenant_id=?'.($lock?' FOR UPDATE':''),[$id,$identity['tenant_id']])->getRowArray();
        if(!$course)throw new DomainException('Course not found.',404);
        $can=\App\Controllers\Api\V1\LearningController::canAuthor($identity,$course);
        if($author&&!$can)throw new DomainException('Only this course instructor or a workspace manager can manage delivery.',403);
        if(!$can){
            if($identity['role']!=='student'||$course['status']!=='published'||!$db->table('course_enrollments e')->join('student_profiles p','p.id=e.student_id AND p.tenant_id=e.tenant_id')->where(['e.tenant_id'=>$identity['tenant_id'],'e.course_id'=>$id,'p.user_id'=>$identity['user_id']])->countAllResults())throw new DomainException('Course not found.',404);
        }
        $course['can_author']=$can;return $course;
    }
    public static function audit(array $identity,int $id,string $action): void
    {
        db_connect()->table('audit_logs')->insert(['tenant_id'=>$identity['tenant_id'],'actor_user_id'=>$identity['user_id'],'entity_type'=>'learning_delivery','entity_id'=>$id,'action'=>$action,'created_at'=>gmdate('Y-m-d H:i:s')]);
    }
    public static function key(mixed $key): string
    {
        if(!is_string($key)||!preg_match('/\A[a-zA-Z0-9_-]{8,64}\z/',$key))throw new DomainException('Supply a stable request key of 8 to 64 characters.',400);return $key;
    }
    public static function blocks(string $content): string
    {
        try{$blocks=json_decode($content,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Rich content must contain a valid block list.',400);}
        if(!is_array($blocks)||!array_is_list($blocks)||!count($blocks)||count($blocks)>20)throw new DomainException('Use one to 20 lesson blocks.',400);
        foreach($blocks as $block){
            if(!is_array($block)||!in_array($block['type']??null,['paragraph','heading','callout','practice'],true))throw new DomainException('Unsupported lesson block.',400);
            $practice=$block['type']==='practice';$keys=$practice?['type','text','choices','answer','explanation']:['type','text'];
            if(array_diff(array_keys($block),$keys)||!is_string($block['text']??null)||trim($block['text'])===''||mb_strlen($block['text'])>4000)throw new DomainException('Every block needs text of up to 4000 characters.',400);
            if($practice){$choices=$block['choices']??null;if(!is_array($choices)||!array_is_list($choices)||count($choices)<2||count($choices)>5||!is_int($block['answer']??null)||$block['answer']<0||$block['answer']>=count($choices)||!is_string($block['explanation']??null)||mb_strlen($block['explanation'])>2000)throw new DomainException('Practice checks need two to five choices, a correct answer and explanation.',400);foreach($choices as $choice)if(!is_string($choice)||trim($choice)===''||mb_strlen($choice)>300)throw new DomainException('Practice choices must contain 1 to 300 characters.',400);}
        }
        return json_encode($blocks,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
    public static function video(string $path): array
    {
        SharedHosting::requireFeature('Video processing');
        if((new \finfo(FILEINFO_MIME_TYPE))->file($path)!=='video/mp4')throw new DomainException('Upload an MP4 video with matching contents.',400);
        $scanned=FormUploadProcessor::scan($path,(bool)filter_var(env('EDUVERSE_LEARNING_REQUIRE_SCAN',false),FILTER_VALIDATE_BOOLEAN));
        $pipes=[];$process=proc_open(['/usr/bin/ffprobe','-v','error','-protocol_whitelist','file','-f','mov','-show_entries','format=duration:stream=codec_type,codec_name,width,height,pix_fmt','-of','json',$path],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($process))throw new DomainException('Video inspection is unavailable.',503);
        fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$output='';$errors='';$start=microtime(true);$failed=false;
        do{$output.=stream_get_contents($pipes[1]);$errors.=stream_get_contents($pipes[2]);$status=proc_get_status($process);if(strlen($output)>65536||strlen($errors)>65536||microtime(true)-$start>10){proc_terminate($process,9);$failed=true;break;}if(!$status['running'])break;usleep(50000);}while(true);
        $output.=stream_get_contents($pipes[1]);fclose($pipes[1]);fclose($pipes[2]);proc_close($process);$probe=json_decode($output,true);$videos=0;
        if($failed||($status['exitcode']??-1)!==0||!is_array($probe))throw new DomainException('Video could not be inspected. Use a valid H.264/AAC MP4.',400);
        foreach($probe['streams']??[] as $stream){if($stream['codec_type']==='video'){if(++$videos>1||$stream['codec_name']!=='h264'||($stream['pix_fmt']??'')!=='yuv420p'||($stream['width']??0)<1||($stream['height']??0)<1||max($stream['width'],$stream['height'])>1920||$stream['width']*$stream['height']>2073600)throw new DomainException('Use one H.264 yuv420p video stream, up to 1920 pixels per side and 1080p area.',400);}elseif($stream['codec_type']!=='audio'||$stream['codec_name']!=='aac')throw new DomainException('Only H.264 video and optional AAC audio are supported.',400);}
        $duration=(float)($probe['format']['duration']??0);if($videos!==1||$duration<1||$duration>7200)throw new DomainException('Video duration must be between one second and two hours.',400);
        return ['contents'=>file_get_contents($path),'mime'=>'video/mp4','extension'=>'mp4','processing'=>'ffprobe-validated-h264'.($scanned?'+antivirus':''),'duration_seconds'=>(int)ceil($duration)];
    }
    public static function classroom(array $data): array
    {
        $title=$data['title']??null;$url=$data['join_url']??null;
        if(!is_string($title)||trim($title)===''||mb_strlen($title)>180||!is_string($url)||strlen($url)>2048||!filter_var($url,FILTER_VALIDATE_URL)||parse_url($url,PHP_URL_SCHEME)!=='https'||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null||parse_url($url,PHP_URL_PORT)!==null||parse_url($url,PHP_URL_FRAGMENT)!==null)throw new DomainException('Enter a title and HTTPS classroom URL without credentials, port or fragment.',400);
        $host=strtolower((string)parse_url($url,PHP_URL_HOST));$allowed=array_filter(array_map('trim',explode(',',strtolower((string)env('EDUVERSE_CLASSROOM_HOSTS','meet.google.com,zoom.us,teams.microsoft.com,meet.jit.si')))));$valid=false;foreach($allowed as $domain)if($host===$domain||($domain==='zoom.us'&&str_ends_with($host,'.zoom.us')))$valid=true;
        if(!$valid||!parse_url($url,PHP_URL_PATH)||parse_url($url,PHP_URL_PATH)==='/')throw new DomainException('Use a meeting link on an allowed classroom provider host.',400);
        $dates=[];foreach(['starts_at','ends_at'] as $key){$value=$data[$key]??null;$date=is_string($value)?\DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:s\\Z',$value,new \DateTimeZone('UTC')):false;if(!$date||$date->format('Y-m-d\\TH:i:s\\Z')!==$value||$date->format('Y')<'2000'||$date->format('Y')>'2100')throw new DomainException('Supply UTC classroom times as YYYY-MM-DDTHH:MM:SSZ.',400);$dates[$key]=$date;}
        $duration=$dates['ends_at']->getTimestamp()-$dates['starts_at']->getTimestamp();if($duration<300||$duration>28800)throw new DomainException('Classrooms must last five minutes to eight hours.',400);
        if(!is_bool($data['cancelled']??false))throw new DomainException('Cancelled must be true or false.',400);
        return ['title'=>trim($title),'join_url'=>$url,'starts_at'=>$dates['starts_at']->format('Y-m-d H:i:s'),'ends_at'=>$dates['ends_at']->format('Y-m-d H:i:s'),'cancelled'=>(int)($data['cancelled']??false)];
    }
}
