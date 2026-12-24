<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\TeachingAccess;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\RESTful\ResourceController;

final class LearningController extends ResourceController
{
    protected $format = 'json';

    public static function canAuthor(array $identity, array $course): bool
    {
        return in_array($identity['role'], ['organization_owner', 'platform_admin'], true)
            || ($identity['role'] === 'teacher' && (int) ($course['instructor_user_id'] ?? 0) === $identity['user_id']);
    }

    public function mine()
    {
        $identity = $this->identity();
        if ($identity['role'] !== 'student') return $this->failForbidden();
        $db = db_connect();
        $this->response->setHeader('Cache-Control', 'no-store');
        $courses = $db->table('course_enrollments ce')->select('c.id, c.title, c.description, ce.student_id')
            ->join('student_profiles p', 'p.id=ce.student_id AND p.tenant_id=ce.tenant_id')
            ->join('courses c', 'c.id=ce.course_id AND c.tenant_id=ce.tenant_id')
            ->where(['ce.tenant_id' => $identity['tenant_id'], 'p.user_id' => $identity['user_id'], 'c.status' => 'published'])
            ->orderBy('c.title')->get()->getResultArray();
        // One batched query, limited to this learner's enrolled, published courses.
        $progress = [];
        if ($courses) {
            $rows = $db->table('course_modules m')->select('m.course_id, l.id, lp.completed_at')
                ->join('lessons l', 'l.module_id=m.id AND l.tenant_id=m.tenant_id')
                ->join('lesson_progress lp', 'lp.lesson_id=l.id AND lp.tenant_id=l.tenant_id AND lp.student_id=' . (int) $courses[0]['student_id'], 'left')
                ->where('m.tenant_id', $identity['tenant_id'])->whereIn('m.course_id', array_column($courses, 'id'))
                ->where('l.published_at <=', date('Y-m-d H:i:s'))
                ->orderBy('m.position')->orderBy('l.position')->orderBy('l.id')->get()->getResultArray();
            foreach ($rows as $row) {
                $key = $row['course_id'];
                $progress[$key] ??= ['total'=>0, 'completed'=>0, 'remaining'=>0, 'percent'=>0, 'next_lesson_id'=>null];
                $progress[$key]['total']++;
                if ($row['completed_at']) $progress[$key]['completed']++;
                elseif ($progress[$key]['next_lesson_id'] === null) $progress[$key]['next_lesson_id'] = (int) $row['id'];
            }
        }
        foreach ($courses as &$course) {
            $p = $progress[$course['id']] ?? ['total'=>0, 'completed'=>0, 'remaining'=>0, 'percent'=>0, 'next_lesson_id'=>null];
            $p['remaining'] = $p['total'] - $p['completed'];
            $p['percent'] = $p['total'] ? (int) floor(100 * $p['completed'] / $p['total']) : 0;
            $course['progress'] = $p;
            unset($course['student_id']);
        }
        unset($course);
        return $this->respond(['data' => $courses]);
    }

    public function outline($id)
    {
        $this->response->setHeader('Cache-Control','no-store');
        $identity = $this->identity();
        $tenant = $identity['tenant_id'];
        $db = db_connect();
        $course = $this->course($tenant, $id);
        if (!$course) return $this->failNotFound('Course not found.');
        $author = self::canAuthor($identity, $course);
        $student = $author ? null : $this->enrolledStudent($identity, $course);
        if (!$author && !$student) return $this->failNotFound('Course not found.');

        $modules = $db->table('course_modules')->select('id, title, position')
            ->where(['tenant_id' => $tenant, 'course_id' => $id])->orderBy('position')->get()->getResultArray();
        $query = $db->table('lessons l')->select('l.id, l.module_id, l.title, l.content_type, l.content, l.position, l.published_at')
            ->join('course_modules m', 'm.id=l.module_id AND m.tenant_id=l.tenant_id')
            ->where(['m.course_id' => $id, 'l.tenant_id' => $tenant])->orderBy('l.position');
        if ($student) {
            $query->select('p.completed_at')->join('lesson_progress p',
                'p.lesson_id=l.id AND p.tenant_id=l.tenant_id AND p.student_id=' . (int) $student['id'], 'left')
                ->where('l.published_at <=', date('Y-m-d H:i:s'));
        }
        $lessons = [];
        foreach ($query->get()->getResultArray() as $lesson) $lessons[$lesson['module_id']][] = $lesson;
        foreach ($modules as &$module) $module['lessons'] = $lessons[$module['id']] ?? [];
        unset($module);
        if($student)$modules=array_values(array_filter($modules,fn($module)=>count($module['lessons'])>0));

        $progress=null;
        if($student){
            $ordered=[];foreach($modules as $module)foreach($module['lessons'] as $lesson)$ordered[]=$lesson;
            $completed=count(array_filter($ordered,fn($lesson)=>!empty($lesson['completed_at'])));
            $next=null;foreach($ordered as $lesson)if(empty($lesson['completed_at'])){$next=(int)$lesson['id'];break;}
            $progress=['total'=>count($ordered),'completed'=>$completed,'remaining'=>count($ordered)-$completed,'percent'=>count($ordered)?(int)floor(100*$completed/count($ordered)):0,'next_lesson_id'=>$next];
        }
        return $this->respond([
            'data' => array_intersect_key($course, array_flip(['id', 'title', 'description', 'status'])),
            'modules' => $modules, 'can_author' => $author, 'progress'=>$progress,
        ]);
    }

    public function createModule($id)
    {
        $identity = $this->identity();
        $course = $this->course($identity['tenant_id'], $id);
        if (!$course) return $this->failNotFound('Course not found.');
        if (!self::canAuthor($identity, $course)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !$this->validateData($data, [
            'title' => 'required|max_length[180]', 'position' => 'required|is_natural_no_zero|less_than_equal_to[65535]',
        ])) return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'A JSON object is required.']);

        return $this->write(fn () => db_connect()->table('course_modules')->insert([
            'tenant_id' => $identity['tenant_id'], 'course_id' => $id,
            'title' => $data['title'], 'position' => $data['position'],
        ]), 'A module already uses that position.');
    }

    public function createLesson($moduleId)
    {
        $identity = $this->identity();
        $module = db_connect()->table('course_modules')->where(['tenant_id' => $identity['tenant_id'], 'id' => $moduleId])->get()->getRowArray();
        if (!$module) return $this->failNotFound('Module not found.');
        $course = $this->course($identity['tenant_id'], $module['course_id']);
        if (!$course || !self::canAuthor($identity, $course)) return $this->failForbidden();
        return $this->lessonWrite($identity,(int)$course['id'],function()use($identity,$moduleId,$course){
            $lesson=$this->lessonInput(null,(int)$course['id']);if($lesson instanceof \CodeIgniter\HTTP\ResponseInterface)return $lesson;
            return $this->write(fn()=>db_connect()->table('lessons')->insert(['tenant_id'=>$identity['tenant_id'],'module_id'=>$moduleId]+$lesson),'A lesson already uses that position.');
        });
    }

    public function updateLesson($lessonId)
    {
        $identity = $this->identity();
        $current = $this->lesson($identity['tenant_id'], $lessonId);
        if (!$current) return $this->failNotFound('Lesson not found.');
        $course = $this->course($identity['tenant_id'], $current['course_id']);
        if (!$course || !self::canAuthor($identity, $course)) return $this->failForbidden();
        return $this->lessonWrite($identity,(int)$course['id'],function()use($identity,$lessonId,$current,$course){
            $lesson=$this->lessonInput($current['published_at'],(int)$course['id']);if($lesson instanceof \CodeIgniter\HTTP\ResponseInterface)return $lesson;
            return $this->write(fn()=>db_connect()->table('lessons')->where(['tenant_id'=>$identity['tenant_id'],'id'=>$lessonId])->update($lesson),'A lesson already uses that position.',(int)$lessonId);
        });
    }

    public function enroll($courseId)
    {
        $identity = $this->identity();
        $tenant = $identity['tenant_id'];
        $course = $this->course($tenant, $courseId);
        if (!$course) return $this->failNotFound('Course not found.');
        if (!self::canAuthor($identity, $course)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !$this->validateData($data, ['student_id' => 'required|is_natural_no_zero'])) {
            return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'A JSON object is required.']);
        }
        $db = db_connect();
        $query = $db->table('student_profiles p')->where(['p.tenant_id' => $tenant, 'p.id' => $data['student_id']]);
        if (!(new TeachingAccess())->visibleStudents($identity, $query)->countAllResults()) {
            return $this->failNotFound('Student not found.');
        }
        if (!$db->query('INSERT INTO course_enrollments (tenant_id, course_id, student_id, enrolled_at)
            VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE enrolled_at=course_enrollments.enrolled_at',
            [$tenant, $courseId, $data['student_id'], date('Y-m-d H:i:s')])) {
            return $this->failServerError('Enrollment could not be saved.');
        }
        return $this->respond(['enrolled' => true]);
    }

    public function previewBatch($courseId)
    {
        $this->response->setHeader('Cache-Control','no-store');
        $identity=$this->identity();
        if(!in_array($identity['role'],['organization_owner','platform_admin'],true))return $this->failForbidden();
        $sectionId=$this->request->getGet('section_id');
        if(!is_string($sectionId)||!ctype_digit($sectionId)||(int)$sectionId<1)return $this->failValidationErrors(['section_id'=>'Choose a batch.']);
        $tenant=$identity['tenant_id'];$db=db_connect();$course=$this->course($tenant,$courseId);
        $section=$db->table('sections')->select('id,name')->where(['tenant_id'=>$tenant,'id'=>$sectionId])->get()->getRowArray();
        if(!$course||!$section)return $this->failNotFound();
        if($course['status']!=='published')return $this->fail('Choose a published course.',409);
        $rows=$db->table('enrollments')->select('student_id')->where(['tenant_id'=>$tenant,'section_id'=>$sectionId,'status'=>'active'])->orderBy('student_id')->get(1001)->getResultArray();
        if(!$rows||count($rows)>1000)return $this->fail('Choose a batch with 1–1000 active enrollments.',409);
        $ids=array_map('intval',array_column($rows,'student_id'));
        $existing=$db->table('course_enrollments')->where(['tenant_id'=>$tenant,'course_id'=>$courseId])->whereIn('student_id',$ids)->countAllResults();
        return $this->respond(['course'=>['id'=>(int)$courseId,'title'=>$course['title'],'status'=>$course['status']], 'section'=>['id'=>(int)$sectionId,'name'=>$section['name']], 'student_ids'=>$ids,'active_count'=>count($ids),'existing_count'=>$existing,'to_add'=>count($ids)-$existing]);
    }

    public function enrollBatch($courseId)
    {
        $identity = $this->identity();
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin'], true)) return $this->failForbidden();
        $tenant = $identity['tenant_id'];
        $course = $this->course($tenant, $courseId);
        if (!$course) return $this->failNotFound('Course not found.');
        if ($course['status'] === 'archived') return $this->fail('An archived course cannot receive batch enrollments.', 409);
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !$this->validateData($data, ['section_id' => 'required|is_natural_no_zero'])) {
            return $this->failValidationErrors(['section_id' => 'Choose a section or batch.']);
        }
        if(array_key_exists('expected_student_ids',$data)){
            $ids=$data['expected_student_ids'];
            if(!is_array($ids)||!array_is_list($ids)||count($ids)<1||count($ids)>1000||count(array_unique($ids,SORT_REGULAR))!==count($ids)||!is_string($data['expected_title']??null)||mb_strlen($data['expected_title'])>180)return $this->failValidationErrors(['expected_student_ids'=>'Reload the course access review.']);
            foreach($ids as $id)if(!is_int($id)||$id<1)return $this->failValidationErrors(['expected_student_ids'=>'Use the reviewed learner IDs.']);
        }
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError('Batch enrollment could not be saved.');
        $committed = false;
        try {
            $section = $db->query('SELECT id FROM sections WHERE tenant_id=? AND id=? FOR UPDATE', [$tenant, $data['section_id']])->getRowArray();
            if (!$section) return $this->failNotFound('Section or batch not found.');
            $lockedCourse = $db->query('SELECT status,title FROM courses WHERE tenant_id=? AND id=? FOR UPDATE', [$tenant, $courseId])->getRowArray();
            if (!$lockedCourse) return $this->failNotFound('Course not found.');
            if ($lockedCourse['status'] === 'archived') return $this->fail('An archived course cannot receive batch enrollments.', 409);
            $active = db_connect()->table('enrollments')->where([
                'tenant_id' => $tenant, 'section_id' => $section['id'], 'status' => 'active',
            ])->countAllResults();
            if (!$active) return $this->fail(['section_id' => 'There are no active learners in this section or batch.'], 409);
            if(isset($data['expected_student_ids'])){
                $current=array_map('intval',array_column($db->table('enrollments')->select('student_id')->where(['tenant_id'=>$tenant,'section_id'=>$section['id'],'status'=>'active'])->orderBy('student_id')->get()->getResultArray(),'student_id'));
                $expected=$data['expected_student_ids'];sort($expected,SORT_NUMERIC);
                if($current!==$expected||$lockedCourse['status']!=='published'||$lockedCourse['title']!==$data['expected_title'])return $this->fail('Batch membership or course details changed. Reload the review.',409);
            }
            if (!$db->query('INSERT INTO course_enrollments (tenant_id, course_id, student_id, enrolled_at)
                SELECT e.tenant_id, ?, e.student_id, ? FROM enrollments e
                JOIN student_profiles p ON p.id=e.student_id AND p.tenant_id=e.tenant_id
                WHERE e.tenant_id=? AND e.section_id=? AND e.status=?
                ON DUPLICATE KEY UPDATE enrolled_at=course_enrollments.enrolled_at',
                [$courseId, date('Y-m-d H:i:s'), $tenant, $section['id'], 'active'])) {
                return $this->failServerError('Batch enrollment could not be saved.');
            }
            $added = $db->affectedRows();
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond(['added_count' => $added, 'active_count' => (int) $active])
                : $this->failServerError('Batch enrollment could not be saved.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    public function complete($lessonId)
    {
        $identity = $this->identity();
        $tenant = $identity['tenant_id'];
        $lesson = $this->lesson($tenant, $lessonId);
        if (!$lesson || !$lesson['published_at'] || $lesson['published_at'] > date('Y-m-d H:i:s')) {
            return $this->failNotFound('Lesson not found.');
        }
        $course = $this->course($tenant, $lesson['course_id']);
        $student = $course ? $this->enrolledStudent($identity, $course) : null;
        if (!$student) return $this->failNotFound('Lesson not found.');
        $now = date('Y-m-d H:i:s');
        if (!db_connect()->query('INSERT INTO lesson_progress (tenant_id, student_id, lesson_id, progress_percent, completed_at, updated_at)
            VALUES (?, ?, ?, 100, ?, ?) ON DUPLICATE KEY UPDATE progress_percent=100,
            completed_at=COALESCE(lesson_progress.completed_at, ?), updated_at=?',
            [$tenant, $student['id'], $lessonId, $now, $now, $now, $now])) {
            return $this->failServerError('Completion could not be saved.');
        }
        return $this->respond(['completed' => true]);
    }

    public function assignInstructor($courseId)
    {
        $identity = $this->identity();
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin'], true)) return $this->failForbidden();
        $tenant = $identity['tenant_id'];
        if (!$this->course($tenant, $courseId)) return $this->failNotFound('Course not found.');
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !$this->validateData($data, ['user_id' => 'required|is_natural_no_zero'])) {
            return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'A JSON object is required.']);
        }
        $db = db_connect();
        $teacher = $db->table('tenant_memberships m')->join('users u', 'u.id=m.user_id AND u.tenant_id=m.tenant_id')
            ->where(['m.tenant_id' => $tenant, 'm.user_id' => $data['user_id'], 'm.role' => 'teacher', 'u.status' => 'active'])
            ->countAllResults();
        if (!$teacher) return $this->failNotFound('Active teacher not found.');
        if (!$db->table('courses')->where(['tenant_id' => $tenant, 'id' => $courseId])->update([
            'instructor_user_id' => $data['user_id'], 'updated_at' => date('Y-m-d H:i:s'),
        ])) return $this->failServerError('Instructor could not be assigned.');
        return $this->respond(['user_id' => (int) $data['user_id']]);
    }

    private function lessonWrite(array $identity,int $course,callable $operation)
    {
        $db=db_connect();$done=false;if(!$db->transBegin())return $this->failServerError('Lesson could not be saved.');
        try{\App\Services\LearningDelivery::lock((int)$identity['tenant_id']);\App\Services\LearningDelivery::course($identity,$course,true,true);$response=$operation();if($response->getStatusCode()<300){$done=$db->transStatus()&&$db->transCommit();if(!$done)return $this->failServerError('Lesson could not be saved.');}return $response;}
        catch(\DomainException $error){return $this->fail($error->getMessage(),$error->getCode()?:400);}
        catch(\Throwable $error){log_message('error','Lesson save failed: {kind} ({code})',['kind'=>get_class($error),'code'=>$error->getCode()]);return $this->failServerError('Lesson could not be saved. Refresh and retry.');}
        finally{if(!$done)$db->transRollback();}
    }

    private function lessonInput(?string $currentPublication = null,?int $courseId=null): array|\CodeIgniter\HTTP\ResponseInterface
    {
        if(strlen($this->request->getBody())>100000)return $this->fail('Lesson request exceeds 100 KB.',413);
        try{$data=json_decode($this->request->getBody(),true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){return $this->failValidationErrors(['body'=>'Use valid lesson JSON.']);}
        if (!is_array($data)) return $this->failValidationErrors(['body' => 'A JSON object is required.']);
        if (!$this->validateData($data, [
            'title' => 'required|max_length[180]', 'position' => 'required|is_natural_no_zero|less_than_equal_to[65535]',
            'content_type' => 'required|in_list[text,resource,blocks,video]', 'content' => 'required|max_length[16000]',
        ])) return $this->failValidationErrors($this->validator->getErrors());
        if (!is_bool($data['published'] ?? null)) return $this->failValidationErrors(['published' => 'Choose draft or published.']);
        $content = trim($data['content']);
        if ($content === '') return $this->failValidationErrors(['content' => 'Enter lesson content.']);
        if ($data['content_type'] === 'resource' && (strlen($content) > 2048 || !filter_var($content, FILTER_VALIDATE_URL)
            || strtolower((string) parse_url($content, PHP_URL_SCHEME)) !== 'https'
            || parse_url($content, PHP_URL_USER) !== null)) {
            return $this->failValidationErrors(['content' => 'Enter an HTTPS resource URL without credentials.']);
        }
        try{
            if($data['content_type']==='blocks')$content=\App\Services\LearningDelivery::blocks($content);
            if($data['content_type']==='video'){
                if(!ctype_digit($content)||(int)$content<1||!db_connect()->table('learning_assets')->where(['id'=>(int)$content,'tenant_id'=>$this->identity()['tenant_id'],'course_id'=>$courseId,'kind'=>'video'])->countAllResults())throw new \DomainException('Choose an uploaded video from this course.',400);
                $content=(string)(int)$content;
            }
        }catch(\DomainException $error){return $this->fail($error->getMessage(),$error->getCode());}
        return [
            'title' => $data['title'], 'position' => $data['position'], 'content_type' => $data['content_type'],
            'content' => $content, 'published_at' => $data['published'] ? ($currentPublication ?? date('Y-m-d H:i:s')) : null,
        ];
    }

    private function identity(): array
    {
        return (new AuthService())->authenticate($this->request);
    }

    private function course(int $tenant, $id): ?array
    {
        return db_connect()->table('courses')->where(['tenant_id' => $tenant, 'id' => $id])->get()->getRowArray();
    }

    private function lesson(int $tenant, $id): ?array
    {
        return db_connect()->table('lessons l')->select('l.published_at, m.course_id')
            ->join('course_modules m', 'm.id=l.module_id AND m.tenant_id=l.tenant_id')
            ->where(['l.tenant_id' => $tenant, 'l.id' => $id])->get()->getRowArray();
    }

    private function enrolledStudent(array $identity, array $course): ?array
    {
        if ($identity['role'] !== 'student' || $course['status'] !== 'published') return null;
        return db_connect()->table('course_enrollments ce')->select('s.id')
            ->join('student_profiles s', 's.id=ce.student_id AND s.tenant_id=ce.tenant_id')
            ->where(['ce.tenant_id' => $identity['tenant_id'], 'ce.course_id' => $course['id'], 's.user_id' => $identity['user_id']])
            ->get()->getRowArray();
    }

    private function write(callable $operation, string $conflict, ?int $id = null)
    {
        try {
            if (!$operation()) {
                return (int) db_connect()->error()['code'] === 1062
                    ? $this->fail($conflict, 409) : $this->failServerError('The learning record could not be saved.');
            }
        } catch (DatabaseException $error) {
            if ((int) $error->getCode() === 1062) return $this->fail($conflict, 409);
            throw $error;
        }
        return $id === null ? $this->respondCreated(['id' => (int) db_connect()->insertID()]) : $this->respond(['id' => $id]);
    }
}
