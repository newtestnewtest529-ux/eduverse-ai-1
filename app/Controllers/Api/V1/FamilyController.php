<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\AssessmentReport;
use App\Services\GuardianAccess;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\RESTful\ResourceController;

final class FamilyController extends ResourceController
{
    protected $format = 'json';

    public function students()
    {
        $identity = (new AuthService())->authenticate($this->request);
        $access = new GuardianAccess();
        if (!$access->guardianRole($identity)) return $this->failForbidden();
        $students = $access->linkedStudents($identity)->select('u.display_name, p.student_number')
            ->join('student_profiles p', 'p.id=g.student_id AND p.tenant_id=g.tenant_id')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->orderBy('u.display_name')->get()->getResultArray();
        return $this->respond(['data' => $students]);
    }

    public function attendance($studentId)
    {
        $identity = $this->authorize($studentId, 'can_view_attendance');
        if ($identity instanceof ResponseInterface) return $identity;
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $query = db_connect()->table('attendance_records a')->select('a.status, cs.starts_at, s.name AS subject')
            ->join('class_sessions cs', 'cs.id=a.session_id AND cs.tenant_id=a.tenant_id')
            ->join('subjects s', 's.id=cs.subject_id AND s.tenant_id=cs.tenant_id')
            ->where(['a.tenant_id' => $identity['tenant_id'], 'a.student_id' => $studentId]);
        $total = $query->countAllResults(false);
        return $this->respond([
            'data' => $query->orderBy('cs.starts_at', 'DESC')->orderBy('a.id', 'DESC')->get(25, ($page - 1) * 25)->getResultArray(),
            'meta' => ['page' => $page, 'per_page' => 25, 'total' => $total],
        ]);
    }

    public function academics($studentId)
    {
        $identity = $this->authorize($studentId, 'can_view_academics');
        if ($identity instanceof ResponseInterface) return $identity;
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $scope = ['e.tenant_id' => $tenant, 'e.student_id' => $studentId, 'c.status' => 'published'];
        $courses = $db->table('course_enrollments e')->select('c.id, c.title')
            ->join('courses c', 'c.id=e.course_id AND c.tenant_id=e.tenant_id')
            ->where($scope)->orderBy('c.title')->orderBy('c.id')->get()->getResultArray();
        $grades = $db->table('assignment_submissions s')->select('c.title AS course, a.title, s.score, a.max_score, s.graded_at')
            ->join('assignments a', 'a.id=s.assignment_id AND a.tenant_id=s.tenant_id')
            ->join('courses c', 'c.id=a.course_id AND c.tenant_id=a.tenant_id')
            ->join('course_enrollments e', 'e.course_id=c.id AND e.tenant_id=c.tenant_id AND e.student_id=s.student_id')
            ->where($scope)->where('s.graded_at IS NOT NULL')->orderBy('s.graded_at', 'DESC')->orderBy('s.id', 'DESC')->get(25)->getResultArray();
        $quizzes = $db->table('exam_attempts a')->select('q.id AS assessment_id, c.title AS course, q.title, a.score, a.status, a.submitted_at')
            ->join('online_exams q', 'q.id=a.exam_id AND q.tenant_id=a.tenant_id')
            ->join('courses c', 'c.id=q.course_id AND c.tenant_id=q.tenant_id')
            ->join('course_enrollments e', 'e.course_id=c.id AND e.tenant_id=c.tenant_id AND e.student_id=a.student_id')
            ->where($scope + ['q.status' => 'published'])->whereIn('a.status', ['submitted', 'expired'])
            ->orderBy('a.submitted_at', 'DESC')->orderBy('a.id', 'DESC')->get(25)->getResultArray();
        $exams = $db->table('exam_attempts a')->select('q.id AS assessment_id, s.name AS subject, q.title, a.score, a.status, a.submitted_at')
            ->join('online_exams q', 'q.id=a.exam_id AND q.tenant_id=a.tenant_id')
            ->join('subjects s', 's.id=q.subject_id AND s.tenant_id=q.tenant_id')
            ->where(['a.tenant_id' => $tenant, 'a.student_id' => $studentId, 'q.course_id' => null, 'q.portal_managed' => 1, 'q.status' => 'published'])
            ->whereIn('a.status', ['submitted', 'expired'])->orderBy('a.submitted_at', 'DESC')->orderBy('a.id', 'DESC')->get(25)->getResultArray();
        $maxima = (new AssessmentReport())->quizMaximums($tenant, array_unique(array_merge(array_column($quizzes, 'assessment_id'), array_column($exams, 'assessment_id'))));
        $format = static fn (array $row): array => $row + ['possible_points' => $maxima[$row['assessment_id']] ?? '0.00'];
        return $this->respond([
            'courses' => $courses, 'assignment_grades' => $grades,
            'quiz_results' => \App\Services\ModuleAccess::enabled($tenant, 'assessments') ? array_map($format, $quizzes) : [], 'exam_results' => \App\Services\ModuleAccess::enabled($tenant, 'assessments') ? array_map($format, $exams) : [],
        ]);
    }

    private function authorize($studentId, string $permission): array|ResponseInterface
    {
        $identity = (new AuthService())->authenticate($this->request);
        $access = new GuardianAccess();
        if (!$access->guardianRole($identity)) return $this->failForbidden();
        $link = $access->linkedStudents($identity)->where('g.student_id', $studentId)->get()->getRowArray();
        if (!$link) return $this->failNotFound('Linked student not found.');
        return (int) $link[$permission] ? $identity : $this->failForbidden('Access to this information has not been granted.');
    }
}
