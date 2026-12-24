<?php
namespace App\Services;
use DomainException;
final class AssignmentFiles
{
    public const META='f.id,f.name,f.mime,f.bytes,f.processing,f.created_at';
    public static function context(array $identity,int $id,bool $lock=false,bool $open=false): array
    {
        $db=db_connect();$assignment=$db->query('SELECT * FROM assignments WHERE id=? AND tenant_id=? AND course_id IS NOT NULL'.($lock?' FOR UPDATE':''),[$id,$identity['tenant_id']])->getRowArray();if(!$assignment)throw new DomainException('Assignment not found.',404);
        $course=LearningDelivery::course($identity,(int)$assignment['course_id']);$student=null;
        if($identity['role']==='student')$student=$db->table('student_profiles')->select('id')->where(['tenant_id'=>$identity['tenant_id'],'user_id'=>$identity['user_id']])->get()->getRowArray()['id']??null;
        $submission=$student?$db->table('assignment_submissions')->where(['tenant_id'=>$identity['tenant_id'],'assignment_id'=>$id,'student_id'=>$student])->get()->getRowArray():null;$now=gmdate('Y-m-d H:i:s');
        if(!$course['can_author']&&(!$assignment['available_at']||$assignment['available_at']>$now))throw new DomainException('Assignment not found.',404);
        if($open&&(!$student||$identity['role']!=='student'))throw new DomainException('Only enrolled learners upload assignment files.',403);
        if($open&&($now>$assignment['due_at']||!empty($submission['graded_at'])))throw new DomainException('This assignment no longer accepts uploads or revisions.',409);
        return ['assignment'=>$assignment,'course'=>$course,'student_id'=>$student?(int)$student:null,'submission'=>$submission];
    }
    public static function files(int $tenant,int $submission,int $version): array
    {
        return db_connect()->table('assignment_version_files v')->select(self::META)->join('assignment_files f','f.id=v.file_id AND f.tenant_id=v.tenant_id')->where(['v.tenant_id'=>$tenant,'v.submission_id'=>$submission,'v.version_number'=>$version])->orderBy('f.id')->get()->getResultArray();
    }
    public static function history(int $tenant,array $submissions,bool $currentOnly=false): array
    {
        if(!$submissions)return [];$query=db_connect()->table('assignment_version_files v')->select(self::META.',v.submission_id,v.version_number')->join('assignment_files f','f.id=v.file_id AND f.tenant_id=v.tenant_id')->where('v.tenant_id',$tenant)->whereIn('v.submission_id',$submissions);if($currentOnly)$query->join('assignment_submissions s','s.id=v.submission_id AND s.tenant_id=v.tenant_id AND s.version_number=v.version_number');$result=[];foreach($query->orderBy('f.id')->get()->getResultArray() as $file){$submission=$file['submission_id'];$version=$file['version_number'];unset($file['submission_id'],$file['version_number']);$result[$submission][$version][]=$file;}return $result;
    }
    public static function ids(array $files): array{$ids=array_map('intval',array_column($files,'id'));sort($ids);return $ids;}
    public static function validate(array $identity,int $assignment,int $student,array $ids): void
    {
        foreach($ids as $id)if(!db_connect()->query('SELECT id FROM assignment_files WHERE id=? AND tenant_id=? AND assignment_id=? AND student_id=? AND user_id=? LOCK IN SHARE MODE',[$id,$identity['tenant_id'],$assignment,$student,$identity['user_id']])->getRowArray())throw new DomainException('Choose files uploaded by this learner for this assignment.',400);
    }
    public static function attach(int $tenant,int $submission,int $version,array $ids): void
    {
        foreach($ids as $id)if(!db_connect()->table('assignment_version_files')->insert(['tenant_id'=>$tenant,'submission_id'=>$submission,'version_number'=>$version,'file_id'=>$id]))throw new DomainException('Assignment files could not be attached.',500);
    }
}
