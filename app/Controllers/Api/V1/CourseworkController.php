<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\{AssignmentFiles,LearningDelivery};
use App\Services\AssessmentReport;
use App\Services\CsvReport;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\RESTful\ResourceController;
use DomainException;
use RuntimeException;

final class CourseworkController extends ResourceController
{
    protected $format = 'json';

    private const DATE_RULE = 'required|valid_date[Y-m-d H:i:s]';
    private const SCORE_RULE = 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[10000]';

    public function assignments($courseId)
    {
        $identity = $this->identity();
        $db = db_connect();
        $course = $this->course($identity, $courseId);
        if (!$course) return $this->failNotFound('Course not found.');
        $author = LearningController::canAuthor($identity, $course);
        $student = $author ? null : $this->student($identity, $course);
        if (!$author && !$student) return $this->failNotFound('Course not found.');
        $query = $db->table('assignments a')->select('a.id, a.title, a.instructions, a.available_at, a.due_at, a.max_score')
            ->where(['a.tenant_id' => $identity['tenant_id'], 'a.course_id' => $courseId]);
        if ($student) {
            $query->where('a.available_at <=', gmdate('Y-m-d H:i:s'));
            $query->select('s.id AS answer_id,s.submission_text, s.submitted_at, s.version_number, s.score, s.feedback, s.graded_at')
                ->join('assignment_submissions s', 's.assignment_id=a.id AND s.tenant_id=a.tenant_id AND s.student_id=' . $student, 'left');
        }
        $rows=$query->orderBy('a.due_at')->orderBy('a.id')->get()->getResultArray();
        if($student){$files=AssignmentFiles::history((int)$identity['tenant_id'],array_values(array_filter(array_column($rows,'answer_id'))),true);foreach($rows as &$row){$row['attachments']=$files[$row['answer_id']][$row['version_number']]??[];unset($row['answer_id']);}unset($row);}
        return $this->respond(['data'=>$rows]);
    }

    public function createAssignment($courseId)
    {
        $identity = $this->identity();
        $course = $this->course($identity, $courseId);
        if (!$course) return $this->failNotFound('Course not found.');
        if (!LearningController::canAuthor($identity, $course)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data)) return $this->failValidationErrors(['body' => 'A JSON object is required.']);
        if (!$this->validateData($data, [
            'title' => 'required|max_length[180]', 'instructions' => 'required|max_length[16000]',
            'available_at' => self::DATE_RULE, 'due_at' => self::DATE_RULE, 'max_score' => self::SCORE_RULE,
        ])) return $this->failValidationErrors($this->validator->getErrors());
        if (!$this->validScore($data['max_score']) || (float) $data['max_score'] <= 0) {
            return $this->failValidationErrors(['max_score' => 'Enter a positive score with at most two decimal places.']);
        }
        if ($data['due_at'] <= $data['available_at']) return $this->failValidationErrors(['due_at' => 'Due time must follow opening time.']);
        $db = db_connect();
        $saved = $db->table('assignments')->insert([
            'tenant_id' => $identity['tenant_id'], 'course_id' => $courseId, 'created_by_user_id' => $identity['user_id'],
            'title' => $data['title'], 'instructions' => $data['instructions'], 'available_at' => $data['available_at'],
            'due_at' => $data['due_at'], 'max_score' => $data['max_score'], 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        return $saved ? $this->respondCreated(['id' => (int) $db->insertID()]) : $this->failServerError('Assignment could not be saved.');
    }

    public function submitWork($assignmentId)
    {
        $identity = $this->identity();
        if ($identity['role'] !== 'student') return $this->failForbidden();
        if(strlen($this->request->getBody())>100000)return $this->fail('Answer request exceeds 100 KB.',413);
        try{$data=json_decode($this->request->getBody(),true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $error){return $this->failValidationErrors(['body'=>'Use valid answer JSON.']);}
        if(!is_array($data)||array_diff(array_keys($data),['submission_text','attachment_ids','expected_version'])||(!array_key_exists('submission_text',$data)&&!array_key_exists('attachment_ids',$data))||(array_key_exists('submission_text',$data)&&!is_string($data['submission_text']))||mb_strlen($data['submission_text']??'')>16000)return $this->failValidationErrors(['submission_text'=>'Supply answer text (up to 16000 characters) or selected attachment IDs.']);
        $ids=$data['attachment_ids']??null;
        if(array_key_exists('attachment_ids',$data)&&(!is_array($ids)||!array_is_list($ids)||count($ids)>3||count(array_filter($ids,fn($id)=>is_int($id)&&$id>0))!==count($ids)||count(array_unique($ids))!==count($ids)))return $this->failValidationErrors(['attachment_ids'=>'Choose up to three unique uploaded file IDs.']);
        if(array_key_exists('expected_version',$data)&&(!is_int($data['expected_version'])||$data['expected_version']<0))return $this->failValidationErrors(['expected_version'=>'Use the current answer version, or zero for a new answer.']);
        if(is_array($ids))sort($ids);$text=trim($data['submission_text']??'');
        $db = db_connect();
        return $this->transaction($db, function () use ($db, $identity, $assignmentId, $text, $ids, $data) {
            LearningDelivery::lock((int)$identity['tenant_id']);
            $assignment = $this->assignment($identity, $assignmentId, true);
            $course = $assignment ? $this->course($identity, $assignment['course_id']) : null;
            $student = $course ? $this->student($identity, $course) : null;
            $now = gmdate('Y-m-d H:i:s');
            if (!$student || !$assignment['available_at'] || $now < $assignment['available_at']) {
                throw new DomainException('Assignment not found.', 404);
            }
            if ($now > $assignment['due_at']) throw new DomainException('The submission deadline has passed.', 409);
            $key = ['tenant_id' => $identity['tenant_id'], 'assignment_id' => $assignmentId, 'student_id' => $student];
            $submissions = $db->table('assignment_submissions');
            $current = $submissions->where($key)->get()->getRowArray();
            if ($current && $current['graded_at']) throw new DomainException('This assignment has already been graded.', 409);
            $currentFiles=$current?AssignmentFiles::ids(AssignmentFiles::files((int)$identity['tenant_id'],(int)$current['id'],(int)$current['version_number'])):[];
            $selected=$ids??$currentFiles;if($text===''&&!$selected)throw new DomainException('Enter an answer or attach at least one file.',400);
            AssignmentFiles::validate($identity,(int)$assignmentId,(int)$student,$selected);
            if ($current && $current['submission_text'] === $text && $currentFiles===$selected) {
                return ['version_number' => (int) $current['version_number'], 'submitted_at' => $current['submitted_at']];
            }
            if(array_key_exists('expected_version',$data)&&$data['expected_version']!==($current?(int)$current['version_number']:0))throw new DomainException('A newer answer exists. Reload the assignment before submitting this revision.',409);
            $version = $current ? (int) $current['version_number'] + 1 : 1;
            $row = ['submission_text' => $text, 'submitted_at' => $now, 'version_number' => $version];
            if ($current) {
                if (!$submissions->where($key)->update($row)) throw new RuntimeException('Submission could not be saved.');
                $id = $current['id'];
            } else {
                if (!$submissions->insert($key + $row)) throw new RuntimeException('Submission could not be saved.');
                $id = $db->insertID();
            }
            if (!$db->table('assignment_submission_versions')->insert(['submission_id' => $id] + $row)) {
                throw new RuntimeException('Submission history could not be saved.');
            }
            AssignmentFiles::attach((int)$identity['tenant_id'],(int)$id,$version,$selected);
            return ['version_number' => $version, 'submitted_at' => $now];
        });
    }

    public function submissions($assignmentId)
    {
        $identity = $this->identity();
        $assignment = $this->assignment($identity, $assignmentId);
        $course = $assignment ? $this->course($identity, $assignment['course_id']) : null;
        if (!$course || !LearningController::canAuthor($identity, $course)) return $this->failNotFound('Assignment not found.');
        $db = db_connect();
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $query = $db->table('assignment_submissions s')
            ->select('s.id, s.submitted_at, s.version_number, s.grade_revision, s.score, s.feedback, s.graded_at, p.student_number, u.display_name')
            ->join('student_profiles p', 'p.id=s.student_id AND p.tenant_id=s.tenant_id')
            ->join('users u', 'u.id=p.user_id')
            ->where(['s.tenant_id' => $identity['tenant_id'], 's.assignment_id' => $assignmentId]);
        $total = $query->countAllResults(false);
        $rows = $query->orderBy('s.id')->get(20, ($page - 1) * 20)->getResultArray();
        $history = [];
        if ($rows) {
            $versions = $db->table('assignment_submission_versions')->whereIn('submission_id', array_column($rows, 'id'))
                ->orderBy('version_number', 'DESC')->get()->getResultArray();
            foreach ($versions as $version) $history[$version['submission_id']][] = $version;
        }
        $files=AssignmentFiles::history((int)$identity['tenant_id'],array_column($rows,'id'));
        foreach ($rows as &$row) {
            $row['versions'] = $history[$row['id']] ?? [];
            foreach($row['versions'] as &$version)$version['attachments']=$files[$row['id']][$version['version_number']]??[];unset($version);
        }
        unset($row);
        return $this->respond(['data' => $rows, 'assignment'=>array_intersect_key($assignment,array_flip(['id','title','max_score'])), 'meta' => ['page' => $page, 'per_page' => 20, 'total' => $total]]);
    }

    public function gradebook($courseId)
    {
        $identity = $this->identity();
        $course = $this->course($identity, $courseId);
        if (!$course || !LearningController::canAuthor($identity, $course)) return $this->failNotFound('Course not found.');
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $tenant = $identity['tenant_id'];
        $query = $this->gradebookQuery($tenant, $courseId);
        return $this->respond([
            'data' => $this->gradebookRows($tenant, $courseId, $query->get(25, ($page - 1) * 25)->getResultArray()),
            'meta' => ['page' => $page, 'per_page' => 25, 'total' => $this->gradebookQuery($tenant, $courseId)->countAllResults()],
        ]);
    }

    public function exportGradebook($courseId)
    {
        $identity = $this->identity();
        $course = $this->course($identity, $courseId);
        if (!$course || !LearningController::canAuthor($identity, $course)) return $this->failNotFound('Course not found.');
        $tenant = $identity['tenant_id'];
        if ($this->gradebookQuery($tenant, $courseId)->countAllResults() > 10000) {
            return $this->fail('This report exceeds the 10,000-row export limit.', 409);
        }
        $rows = function () use ($tenant, $courseId) {
            yield ['Student number', 'Student name', 'Assignments submitted', 'Assignments graded',
                'Assignment points earned', 'Assignment points possible', 'Quizzes completed',
                'Best quiz points earned', 'Quiz points possible'];
            for ($offset = 0; $offset < 10000; $offset += 250) {
                $batch = $this->gradebookQuery($tenant, $courseId)->get(250, $offset)->getResultArray();
                foreach ($this->gradebookRows($tenant, $courseId, $batch) as $row) {
                    yield [$row['student_number'], $row['display_name'], $row['submitted'], $row['graded'],
                        $row['points_earned'], $row['graded_points_possible'], $row['quizzes_graded'],
                        $row['quiz_points_earned'], $row['quiz_points_possible']];
                }
                if (count($batch) < 250) break;
            }
        };
        return CsvReport::attachment($this->response, 'course-' . (int) $courseId . '-gradebook.csv', $rows());
    }

    private function gradebookQuery(int $tenant, $courseId): \CodeIgniter\Database\BaseBuilder
    {
        return db_connect()->table('course_enrollments e')->select('p.id AS student_id, p.student_number, u.display_name')
            ->join('student_profiles p', 'p.id=e.student_id AND p.tenant_id=e.tenant_id')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->where(['e.tenant_id' => $tenant, 'e.course_id' => $courseId])->orderBy('u.display_name')->orderBy('p.id');
    }

    private function gradebookRows(int $tenant, $courseId, array $rows): array
    {
        $db = db_connect();
        $statistics = [];
        if ($rows) {
            $grades = $db->table('assignment_submissions s')
                ->select('s.student_id, COUNT(*) AS submitted, COUNT(s.score) AS graded, SUM(s.score) AS points_earned, SUM(CASE WHEN s.score IS NOT NULL THEN a.max_score ELSE 0 END) AS graded_points_possible', false)
                ->join('assignments a', 'a.id=s.assignment_id AND a.tenant_id=s.tenant_id')
                ->where(['s.tenant_id' => $tenant, 'a.course_id' => $courseId])
                ->whereIn('s.student_id', array_column($rows, 'student_id'))->groupBy('s.student_id')->get()->getResultArray();
            $statistics = array_column($grades, null, 'student_id');
        }
        $quizTotals = \App\Services\ModuleAccess::enabled($tenant, 'assessments') ? (new AssessmentReport())->quizTotals($tenant, $courseId, array_column($rows, 'student_id')) : [];
        foreach ($rows as &$row) {
            $row += $statistics[$row['student_id']] ?? ['submitted' => 0, 'graded' => 0, 'points_earned' => null, 'graded_points_possible' => 0];
            $row += $quizTotals[$row['student_id']] ?? ['quizzes_graded' => 0, 'quiz_points_earned' => null, 'quiz_points_possible' => 0];
        }
        unset($row);
        return $rows;
    }

    public function grade($assignmentId, $submissionId)
    {
        $identity = $this->identity();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !$this->validateData($data, [
            'score' => self::SCORE_RULE, 'feedback' => 'permit_empty|max_length[8000]',
            'version_number' => 'required|is_natural_no_zero',
        ])) return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'A JSON object is required.']);
        $db = db_connect();
        return $this->transaction($db, function () use ($db, $identity, $assignmentId, $submissionId, $data) {
            $assignment = $this->assignment($identity, $assignmentId, true);
            $course = $assignment ? $this->course($identity, $assignment['course_id']) : null;
            if (!$course || !LearningController::canAuthor($identity, $course)) throw new DomainException('Assignment not found.', 404);
            if (!$this->validScore($data['score']) || (float) $data['score'] > (float) $assignment['max_score']) {
                throw new DomainException('Score must be within the assignment maximum and have at most two decimal places.', 400);
            }
            $key = ['tenant_id' => $identity['tenant_id'], 'assignment_id' => $assignmentId, 'id' => $submissionId];
            $query = $db->table('assignment_submissions');
            $submission = $query->where($key)->get()->getRowArray();
            if (!$submission) throw new DomainException('Submission not found.', 404);
            if ((int) $submission['version_number'] !== (int) $data['version_number']) {
                throw new DomainException('The student has submitted a new version. Reload before grading.', 409);
            }
            if(array_key_exists('expected_grade_revision',$data)&&(!is_int($data['expected_grade_revision'])||$data['expected_grade_revision']<0))throw new DomainException('Use the current grade revision.',400);
            if(array_key_exists('expected_grade_revision',$data)&&$data['expected_grade_revision']!==(int)$submission['grade_revision'])throw new DomainException('Another grader changed this result. Reload before saving.',409);
            $gradeRevision=(int)$submission['grade_revision']+1;
            if (!$query->where($key)->update([
                'score' => $data['score'], 'feedback' => $data['feedback'] ?? null, 'graded_at' => gmdate('Y-m-d H:i:s'), 'grade_revision'=>$gradeRevision,
            ])) throw new RuntimeException('The grade could not be saved.');
            LearningDelivery::audit($identity,(int)$submissionId,'learning.assignment_graded');
            return ['graded' => true, 'grade_revision'=>$gradeRevision];
        });
    }

    private function identity(): array
    {
        return (new AuthService())->authenticate($this->request);
    }

    private function course(array $identity, $courseId): ?array
    {
        return db_connect()->table('courses')->where(['tenant_id' => $identity['tenant_id'], 'id' => $courseId])->get()->getRowArray();
    }

    private function student(array $identity, array $course): ?int
    {
        if ($identity['role'] !== 'student' || $course['status'] !== 'published') return null;
        $row = db_connect()->table('course_enrollments e')->select('e.student_id')
            ->join('student_profiles p', 'p.id=e.student_id AND p.tenant_id=e.tenant_id')
            ->where(['e.tenant_id' => $identity['tenant_id'], 'e.course_id' => $course['id'], 'p.user_id' => $identity['user_id']])
            ->get()->getRowArray();
        return $row ? (int) $row['student_id'] : null;
    }

    private function assignment(array $identity, $id, bool $lock = false): ?array
    {
        return db_connect()->query('SELECT * FROM assignments WHERE tenant_id=? AND id=? AND course_id IS NOT NULL' . ($lock ? ' FOR UPDATE' : ''),
            [$identity['tenant_id'], $id])->getRowArray();
    }

    private function validScore(mixed $score): bool
    {
        return preg_match('/\A\d+(?:\.\d{1,2})?\z/', (string) $score) === 1;
    }

    private function transaction(BaseConnection $db, callable $operation)
    {
        if (!$db->transBegin()) return $this->failServerError('The change could not be saved.');
        $committed = false;
        try {
            $result = $operation();
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond($result) : $this->failServerError('The change could not be saved.');
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        } catch(\Throwable $error){
            log_message('error','Coursework write failed: {kind} ({code})',['kind'=>get_class($error),'code'=>$error->getCode()]);
            return $this->failServerError('The change could not be saved. Refresh and retry.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
