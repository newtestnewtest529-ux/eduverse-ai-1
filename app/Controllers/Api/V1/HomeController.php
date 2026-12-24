<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\GuardianAccess;
use App\Services\HomeItems;
use App\Services\InstitutionProfile;
use App\Services\TeachingAccess;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\RESTful\ResourceController;

final class HomeController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        if (!$identity) return $this->failUnauthorized();
        $home = match ($identity['role']) {
            'student' => ['My next steps', $this->learner($identity)],
            'teacher' => ['Today’s teaching', $this->teacher($identity)],
            'organization_owner', 'platform_admin' => ['Workspace priorities', $this->owner($identity)],
            'guardian', 'parent' => ['Family overview', $this->guardian($identity)],
            default => null,
        };
        $timezone = InstitutionProfile::scheduleTimezone(db_connect(), $identity['tenant_id']);
        return $this->respond(['title' => $home[0] ?? '',
            'items' => HomeItems::present($home[1] ?? [], $timezone, $identity['tenant_id']),
            'meta' => ['timezone' => $timezone, 'server_time' => gmdate(DATE_RFC3339)],
            'overview' => (new \App\Services\RoleOverview())->read($identity)]);
    }

    private function learner(array $identity): array
    {
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $student = $db->table('student_profiles')->select('id')
            ->where(['tenant_id' => $tenant, 'user_id' => $identity['user_id']])->get()->getRowArray();
        if (!$student) return [];
        $now = gmdate('Y-m-d H:i:s');
        $catalog = $db->table('course_enrollments e')->join('courses c', 'c.id=e.course_id AND c.tenant_id=e.tenant_id')
            ->where(['e.tenant_id' => $tenant, 'e.student_id' => $student['id'], 'c.status' => 'published']);
        $learnerId = (int) $student['id'];
        $lesson = (clone $catalog)->select('l.id,l.title,c.title AS course,c.id AS course_id')
            ->join('course_modules m', 'm.course_id=c.id AND m.tenant_id=c.tenant_id')
            ->join('lessons l', 'l.module_id=m.id AND l.tenant_id=m.tenant_id')
            ->join('lesson_progress p', 'p.lesson_id=l.id AND p.tenant_id=l.tenant_id AND p.student_id=' . $learnerId, 'left')
            ->where('l.published_at <=', $now)->where('p.completed_at', null)
            ->orderBy('e.enrolled_at', 'DESC')->orderBy('c.id', 'DESC')->orderBy('m.position')->orderBy('l.position')
            ->get(1)->getRowArray();
        $due = $catalog->select('a.id,a.title,c.title AS course,c.id AS course_id,a.due_at')
            ->join('assignments a', 'a.course_id=c.id AND a.tenant_id=c.tenant_id')
            ->join('assignment_submissions s', 's.assignment_id=a.id AND s.tenant_id=a.tenant_id AND s.student_id=' . $learnerId, 'left')
            ->where('a.available_at <=', $now)->where('a.due_at >=', $now)->where('s.submitted_at', null)
            ->orderBy('a.due_at')->orderBy('a.id')->get(4)->getResultArray();
        $upcoming = $this->sessions($tenant)
            ->join('enrollments e', 'e.section_id=cs.section_id AND e.tenant_id=cs.tenant_id')
            ->where(['e.student_id' => $learnerId, 'e.status' => 'active'])->where('e.enrolled_on <= DATE(cs.starts_at)', null, false)
            ->where('COALESCE(cs.starts_at_utc,cs.starts_at) >=', $now)
            ->where('COALESCE(cs.starts_at_utc,cs.starts_at) <', gmdate('Y-m-d H:i:s', time() + 7 * 86400))
            ->orderBy('COALESCE(cs.starts_at_utc,cs.starts_at)', 'ASC', false)->orderBy('cs.id')->get(4)->getResultArray();
        $items = $lesson ? [$lesson + ['kind' => 'lesson']] : [];
        foreach ($due as $item) $items[] = $item + ['kind' => 'assignment'];
        foreach ($upcoming as $item) $items[] = $item + ['kind' => 'session'];
        return $items;
    }

    private function teacher(array $identity): array
    {
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $zone = new \DateTimeZone(InstitutionProfile::scheduleTimezone($db, $tenant));
        $today = new \DateTimeImmutable('today', $zone);
        $utc = new \DateTimeZone('UTC');
        $sessions = $this->sessions($tenant)->whereIn('cs.id', (new TeachingAccess())->sessions($identity))
            ->groupStart()
                ->groupStart()->where('cs.starts_at_utc >=', $today->setTimezone($utc)->format('Y-m-d H:i:s'))
                    ->where('cs.starts_at_utc <', $today->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'))->groupEnd()
                ->orGroupStart()->where('cs.starts_at_utc', null)
                    ->where('cs.starts_at >=', $today->format('Y-m-d H:i:s'))
                    ->where('cs.starts_at <', $today->modify('+1 day')->format('Y-m-d H:i:s'))->groupEnd()
            ->groupEnd()->orderBy('COALESCE(cs.starts_at_utc,cs.starts_at)', 'ASC', false)->orderBy('cs.id')->get(6)->getResultArray();
        $items = [];
        foreach ($sessions as $session) {
            $count = $db->table('enrollments e')->join('attendance_records r',
                'r.tenant_id=e.tenant_id AND r.student_id=e.student_id AND r.session_id=' . (int) $session['id'], 'left')
                ->where(['e.tenant_id' => $tenant, 'e.section_id' => $session['section_id'], 'e.status' => 'active', 'r.id' => null])
                ->where('e.enrolled_on <=', substr($session['starts_at'], 0, 10))->countAllResults();
            $items[] = $session + ['kind' => 'attendance', 'pending' => $count];
        }
        $grading = $db->table('assignment_submissions s')
            ->select('a.id,a.title,c.id AS course_id,c.title AS course')->selectCount('s.id', 'pending')
            ->join('assignments a', 'a.id=s.assignment_id AND a.tenant_id=s.tenant_id')
            ->join('courses c', 'c.id=a.course_id AND c.tenant_id=a.tenant_id')
            ->where(['s.tenant_id' => $tenant, 'c.instructor_user_id' => $identity['user_id'], 's.graded_at' => null])
            ->where('s.submitted_at IS NOT NULL')->groupBy(['a.id', 'a.title', 'c.id', 'c.title'])
            ->orderBy('MAX(s.submitted_at)', 'ASC', false)->orderBy('a.id')->get(5)->getResultArray();
        foreach ($grading as $item) $items[] = $item + ['kind' => 'grading'];
        return $items;
    }

    private function sessions(int $tenant): BaseBuilder
    {
        return db_connect()->table('class_sessions cs')->select('cs.id,cs.section_id,cs.starts_at,cs.starts_at_utc AS session_start_utc,cs.schedule_timezone,s.name AS section,sub.name AS title')
            ->join('sections s', 's.id=cs.section_id AND s.tenant_id=cs.tenant_id')
            ->join('subjects sub', 'sub.id=cs.subject_id AND sub.tenant_id=cs.tenant_id')
            ->where('cs.tenant_id', $tenant);
    }

    private function owner(array $identity): array
    {
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $profile = InstitutionProfile::read($db, $tenant);
        $pending = $db->table('admission_applications')->where(['tenant_id' => $tenant, 'status' => 'submitted'])->countAllResults();
        return [
            ['kind' => 'admissions', 'title' => 'Admissions to review', 'pending' => $pending],
            ['kind' => 'setup', 'title' => 'Workspace setup', 'steps' => [
                'profile' => !empty($profile['contact_email']) && !empty($profile['timezone']) && !empty($profile['currency']),
                  'enrollment' => $db->table('enrollments')->where(['tenant_id' => $tenant, 'status' => 'active'])->countAllResults() > 0,
                  'lesson' => $db->table('lessons')->where('tenant_id', $tenant)->countAllResults() > 0,
                  'period' => $db->table('academic_years')->where('tenant_id', $tenant)->countAllResults() > 0,
                'program' => $db->table('classes')->where('tenant_id', $tenant)->countAllResults() > 0,
                'subject' => $db->table('subjects')->where('tenant_id', $tenant)->countAllResults() > 0,
                'section' => $db->table('sections')->where('tenant_id', $tenant)->countAllResults() > 0,
                'learner' => $db->table('student_profiles')->where('tenant_id', $tenant)->countAllResults() > 0,
                'activity' => $db->table('class_sessions')->where('tenant_id', $tenant)->countAllResults() > 0
                    || $db->table('courses')->where(['tenant_id' => $tenant, 'status' => 'published'])->countAllResults() > 0,
            ]],
        ];
    }

    private function guardian(array $identity): array
    {
        $rows = (new GuardianAccess())->linkedStudents($identity)->select('u.display_name AS title')
            ->select('(SELECT MAX(r.published_at) FROM report_card_publications r
                WHERE r.tenant_id=g.tenant_id AND r.student_id=g.student_id AND r.active_slot=1 AND g.can_view_academics=1) AS latest_report_at', false)
            ->join('student_profiles p', 'p.id=g.student_id AND p.tenant_id=g.tenant_id')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->orderBy('u.display_name')->orderBy('p.id')->get(12)->getResultArray();
        return array_map(static fn (array $row): array => $row + ['kind' => 'family'], $rows);
    }
}
