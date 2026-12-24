<?php
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

final class RoleOverview
{
    public function read(array $identity): array
    {
        $db = db_connect();
        $tenant = (int) $identity['tenant_id'];
        $role = $identity['role'];
        $manager = in_array($role, ['organization_owner', 'platform_admin'], true);
        $timezone = InstitutionProfile::scheduleTimezone($db, $tenant);
        $today = new DateTimeImmutable('today', new DateTimeZone($timezone));
        $utc = new DateTimeZone('UTC');
        $from = $today->setTimezone($utc)->format('Y-m-d H:i:s');
        $until = $today->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
        $cards = [];
        $add = static function ($label, $value, $detail, $module) use (&$cards) { $cards[] = compact('label', 'value', 'detail', 'module'); };
        $sessions = []; $attendance = null;
        if ($manager || $role === 'teacher') {
            $people = $db->table('student_profiles p')->where('p.tenant_id', $tenant);
            $add($manager ? 'Learners' : 'My learners', (new TeachingAccess())->visibleStudents($identity, $people)->countAllResults(), $manager ? 'Saved learner profiles in this workspace' : 'Learners visible through your teaching access', 'people');
            $groups = $db->table('sections')->where('tenant_id', $tenant);
            if (!$manager) $groups->whereIn('id', (new TeachingAccess())->assignments($identity)->select('ta.section_id'));
            $add('Teaching groups', $groups->countAllResults(), 'Sections or batches available to you', 'academic');
            $query = $db->table('class_sessions cs')->select('cs.id,cs.starts_at,cs.ends_at,s.name AS group_name,c.name AS program,sub.name AS subject')
                ->join('sections s', 's.id=cs.section_id AND s.tenant_id=cs.tenant_id')->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
                ->join('subjects sub', 'sub.id=cs.subject_id AND sub.tenant_id=cs.tenant_id')->where('cs.tenant_id', $tenant)
                ->groupStart()->where('cs.starts_at_utc >=', $from)->where('cs.starts_at_utc <', $until)->groupEnd();
            // Migrated sessions carry UTC instants; use workspace-local wall times for legacy rows.
            $query->orGroupStart()->where('cs.tenant_id', $tenant)->where('cs.starts_at_utc', null)->where('cs.starts_at >=', $today->format('Y-m-d H:i:s'))->where('cs.starts_at <', $today->modify('+1 day')->format('Y-m-d H:i:s'))->groupEnd();
            // Wrap the time alternatives before applying the teacher scope.
            $sessionIds = array_column($query->get()->getResultArray(), 'id');
            $scoped = $db->table('class_sessions cs')->select('cs.id,cs.starts_at,cs.ends_at,s.name AS group_name,c.name AS program,sub.name AS subject')
                ->join('sections s', 's.id=cs.section_id AND s.tenant_id=cs.tenant_id')->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')->join('subjects sub', 'sub.id=cs.subject_id AND sub.tenant_id=cs.tenant_id')->where('cs.tenant_id', $tenant)->whereIn('cs.id', $sessionIds ?: [0]);
            if (!$manager) $scoped->whereIn('cs.id', (new TeachingAccess())->sessions($identity));
            $rows = $scoped->orderBy('cs.starts_at')->orderBy('cs.id')->get()->getResultArray();
            $add('Sessions today', count($rows), 'Starts during today in ' . $timezone, 'attendance');
            $expected = 0; $marked = 0; $absent = 0;
            $totals = [];
            if ($rows) {
                $counts = $db->table('class_sessions cs')->select("cs.id,COUNT(e.id) AS expected,COUNT(r.id) AS marked,SUM(CASE WHEN r.status='absent' THEN 1 ELSE 0 END) AS absent", false)
                    ->join('enrollments e', "e.tenant_id=cs.tenant_id AND e.section_id=cs.section_id AND e.status='active' AND e.enrolled_on<=DATE(cs.starts_at)", 'left')
                    ->join('attendance_records r', 'r.tenant_id=cs.tenant_id AND r.student_id=e.student_id AND r.session_id=cs.id', 'left')
                    ->where('cs.tenant_id', $tenant)->whereIn('cs.id', array_column($rows, 'id'))->groupBy('cs.id')->get()->getResultArray();
                $totals = array_column($counts, null, 'id');
            }
            foreach ($rows as &$row) {
                $counts = $totals[$row['id']];
                $row['expected'] = (int) $counts['expected']; $row['marked'] = (int) $counts['marked'];
                $expected += $row['expected']; $marked += $row['marked'];
                $absent += (int) $counts['absent'];
            }
            unset($row);
            $attendance = ['expected' => $expected, 'marked' => $marked, 'unmarked' => max(0, $expected - $marked), 'absent' => $absent];
            $sessions = array_slice($rows, 0, 6);
            $add('Attendance to record', $attendance['unmarked'], 'Unmarked learner/session entries today, including upcoming sessions', 'attendance');
            $grading = $db->table('assignment_submissions s')->join('assignments a', 'a.id=s.assignment_id AND a.tenant_id=s.tenant_id')->join('courses c', 'c.id=a.course_id AND c.tenant_id=a.tenant_id')->where('s.tenant_id', $tenant)->where('s.submitted_at IS NOT NULL')->where('s.graded_at', null);
            if (!$manager) $grading->where('c.instructor_user_id', $identity['user_id']);
            $add('Waiting for grading', $grading->countAllResults(), 'Submitted assignments without a grade', 'course-workspace');
            if ($manager && ModuleAccess::enabled($tenant, 'admissions')) $add('Applications to review', $db->table('admission_applications')->where(['tenant_id' => $tenant, 'status' => 'submitted'])->countAllResults(), 'Submitted applications awaiting a decision', 'admissions');
        }
        if (FinanceAccess::manage($identity) && ModuleAccess::enabled($tenant, 'finance')) {
            $balances = $db->query("SELECT i.currency,COUNT(*) AS invoices,CAST(SUM(GREATEST(t.total-COALESCE(p.paid,0),0)) AS CHAR) AS balance FROM fee_invoices i JOIN (SELECT tenant_id,invoice_id,SUM(amount) AS total FROM fee_invoice_items WHERE tenant_id=? GROUP BY tenant_id,invoice_id) t ON t.tenant_id=i.tenant_id AND t.invoice_id=i.id LEFT JOIN (SELECT tenant_id,invoice_id,currency,SUM(amount) AS paid FROM fee_payments WHERE tenant_id=? AND status='paid' GROUP BY tenant_id,invoice_id,currency) p ON p.tenant_id=i.tenant_id AND p.invoice_id=i.id AND p.currency=i.currency WHERE i.tenant_id=? AND i.status<>'void' AND t.total>COALESCE(p.paid,0) GROUP BY i.currency ORDER BY i.currency", [$tenant, $tenant, $tenant])->getResultArray();
            foreach ($balances as $balance) $add('Outstanding · ' . $balance['currency'], $balance['balance'], $balance['invoices'] . ' unpaid or partially paid invoices; all due dates', 'finance');
            if (!$balances) $add('Outstanding invoices', 0, 'No unpaid invoice balances', 'finance');
        }
        if ($role === 'librarian' && ModuleAccess::enabled($tenant, 'library')) {
            $add('Catalogue titles', $db->table('library_books')->where('tenant_id', $tenant)->countAllResults(), 'Books in your library catalogue', 'library');
            $add('Active loans', $db->table('library_loans')->where('tenant_id', $tenant)->where('returned_at', null)->countAllResults(), 'Copies currently checked out', 'library');
            $add('Overdue loans', $db->table('library_loans')->where('tenant_id', $tenant)->where('returned_at', null)->where('due_at <', gmdate('Y-m-d H:i:s'))->countAllResults(), 'Unreturned loans past their due time', 'library');
        }
        if (in_array($role, ['guardian', 'parent'], true)) $add('Linked learners', (new GuardianAccess())->linkedStudents($identity)->countAllResults(), 'Learners linked to your guardian account; individual permissions still apply', 'family');
        if ($role === 'student') {
            $learning = (new DashboardMetrics())->read($identity);
            $add('My courses', $learning['enrolled_courses'], 'Published courses you are enrolled in', 'course-workspace');
            $add('Lessons completed', $learning['lessons_completed'], 'Of ' . $learning['lessons_total'] . ' published lessons available to you', 'course-workspace');
            $add('Focus minutes', $learning['focus_minutes_this_week'], 'Completed focus sessions this week', 'course-workspace');
        }
        return ['date' => $today->format('Y-m-d'), 'timezone' => $timezone, 'role' => $role, 'workspace_type' => $identity['tenant_type'], 'generated_at' => gmdate(DATE_RFC3339), 'cards' => $cards, 'attendance' => $attendance, 'sessions' => $sessions];
    }
}
