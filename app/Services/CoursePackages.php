<?php
namespace App\Services;
use DomainException;
final class CoursePackages
{
    public const BYTES=8388608;
    public static function stable(mixed $value): mixed
    {
        if(!is_array($value))return $value;if(!array_is_list($value))ksort($value);return array_map([self::class,'stable'],$value);
    }
    public static function hash(array $value): string{return hash('sha256',json_encode(self::stable($value),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}
    private static function title(mixed $value): string
    {
        if(!is_string($value)||trim($value)===''||mb_strlen($value)>180)throw new DomainException('Every course, module and lesson title must contain 1 to 180 characters.',400);return trim($value);
    }
    public static function validate(mixed $package): array
    {
        if(!is_array($package)||array_diff(array_keys($package),['format','version','title','description','modules'])||($package['format']??null)!=='eduverse.course'||($package['version']??null)!==1||!is_string($package['description']??null)||mb_strlen($package['description'])>10000||!is_array($package['modules']??null)||!array_is_list($package['modules'])||!count($package['modules'])||count($package['modules'])>100)throw new DomainException('Use an EduVerse course package v1 with a description and one to 100 modules.',400);
        $clean=['format'=>'eduverse.course','version'=>1,'title'=>self::title($package['title']??null),'description'=>$package['description'],'modules'=>[]];$total=0;
        foreach($package['modules'] as $module){
            if(!is_array($module)||array_diff(array_keys($module),['title','lessons'])||!is_array($module['lessons']??null)||!array_is_list($module['lessons']))throw new DomainException('Each module needs a title and lesson list; IDs, memberships and visibility flags are not imported.',400);
            $row=['title'=>self::title($module['title']??null),'lessons'=>[]];
            foreach($module['lessons'] as $lesson){
                if(++$total>500)throw new DomainException('A content package supports at most 500 lessons.',400);
                if(!is_array($lesson)||array_diff(array_keys($lesson),['title','content_type','content'])||!in_array($lesson['content_type']??null,['text','resource','blocks','video_placeholder'],true)||!is_string($lesson['content']??null)||trim($lesson['content'])===''||mb_strlen($lesson['content'])>16000)throw new DomainException('Lessons need a title and bounded text/resource/blocks/video_placeholder content; raw video IDs and publication flags are rejected.',400);
                $content=$lesson['content'];
                if($lesson['content_type']==='resource'&&(strlen($content)>2048||!filter_var($content,FILTER_VALIDATE_URL)||parse_url($content,PHP_URL_SCHEME)!=='https'||parse_url($content,PHP_URL_USER)!==null||parse_url($content,PHP_URL_PASS)!==null))throw new DomainException('Resource lessons need HTTPS URLs without embedded credentials.',400);
                if($lesson['content_type']==='blocks')$content=json_encode(self::stable(json_decode(LearningDelivery::blocks($content),true)),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                $row['lessons'][]=['title'=>self::title($lesson['title']??null),'content_type'=>$lesson['content_type'],'content'=>$content];
            }
            $clean['modules'][]=$row;
        }
        if(strlen(json_encode($clean,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))>self::BYTES)throw new DomainException('Course packages are limited to 8 MB.',413);
        return $clean;
    }
    public static function summary(array $package): array
    {
        $lessons=0;$videos=0;$links=0;$modules=[];foreach($package['modules'] as $module){$modules[]=['title'=>$module['title'],'lessons'=>count($module['lessons'])];foreach($module['lessons'] as $lesson){$lessons++;$videos+=(int)($lesson['content_type']==='video_placeholder');$links+=(int)($lesson['content_type']==='resource');}}
        return ['modules'=>count($modules),'lessons'=>$lessons,'video_placeholders'=>$videos,'external_links'=>$links,'module_preview'=>$modules];
    }
    public static function modules(array $identity,int $course,bool $lock=false): array
    {
        return db_connect()->query('SELECT id,title,position FROM course_modules WHERE tenant_id=? AND course_id=? ORDER BY position,id'.($lock?' FOR UPDATE':''),[$identity['tenant_id'],$course])->getResultArray();
    }
    public static function target(array $course,array $modules): string
    {
        return self::hash(['course'=>array_intersect_key($course,array_flip(['id','title','status','instructor_user_id','updated_at'])),'modules'=>$modules]);
    }
    public static function export(array $identity,array $course): array
    {
        $db=db_connect();$modules=self::modules($identity,(int)$course['id']);if(count($modules)>100)throw new DomainException('Export supports at most 100 modules per package. Split this course before exporting.',413);
        $lessons=$db->table('lessons l')->select('l.module_id,l.title,l.content_type,l.content,l.position')->join('course_modules m','m.id=l.module_id AND m.tenant_id=l.tenant_id')->where(['l.tenant_id'=>$identity['tenant_id'],'m.course_id'=>$course['id']])->orderBy('l.position')->orderBy('l.id')->get(501)->getResultArray();if(count($lessons)>500)throw new DomainException('Export supports at most 500 lessons per package. Split this course before exporting.',413);
        $grouped=[];foreach($lessons as $lesson){$type=$lesson['content_type'];$content=$lesson['content'];if($type==='video'){$type='video_placeholder';$content='Video not included. Upload the authorized video in this course and change this draft lesson to Managed video.';}$grouped[$lesson['module_id']][]=['title'=>$lesson['title'],'content_type'=>$type,'content'=>$content];}
        $package=['format'=>'eduverse.course','version'=>1,'title'=>$course['title'],'description'=>$course['description']??'','modules'=>array_map(fn($module)=>['title'=>$module['title'],'lessons'=>$grouped[$module['id']]??[]],$modules)];$package=self::validate($package);
        return ['package'=>$package,'summary'=>self::summary($package)];
    }
}
