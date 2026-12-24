<?php

namespace App\Services;

use CodeIgniter\Database\BaseBuilder;
use DateTimeImmutable;
use DateTimeZone;

final class AgendaActivities
{
    private const MANAGERS = ['organization_owner', 'platform_admin'];
    public const FORMAT = 'Y-m-d H:i:s';
    public const REMINDER_TYPES = [
        'session' => 'agenda_session', 'assignment' => 'agenda_assignment', 'exam' => 'agenda_exam', 'quiz' => 'agenda_quiz',
        'exam_close' => 'agenda_exam_close', 'quiz_close' => 'agenda_quiz_close',
    ];
    public const LEAD_TIMES = [0, 15, 60, 1440];
    public const KINDS = ['session', 'assignment', 'exam', 'quiz', 'exam_close', 'quiz_close', 'holiday'];

    public static function window(array $identity, DateTimeImmutable $start, DateTimeImmutable $end, string $kind): array
    {
        $utc = new DateTimeZone('UTC');
        $from = $start->setTimezone($utc)->format(self::FORMAT);
        $until = $end->setTimezone($utc)->format(self::FORMAT);
        $kinds = $kind === 'all' ? self::KINDS : [$kind];
        $queries = array_map(fn (string $activity): BaseBuilder => match ($activity) {
            'session' => self::sessions($identity, $start, $end, $from, $until),
            'assignment' => self::assignments($identity, $from, $until),
            'exam' => self::exams($identity, $from, $until),
            'quiz' => self::quizzes($identity, $from, $until),
            'exam_close' => self::exams($identity, $from, $until, 'closing'),
            'quiz_close' => self::quizzes($identity, $from, $until, 'closing'),
            'holiday' => self::holidays($identity, $start, $end),
        }, $kinds);
        if (!ModuleAccess::enabled($identity['tenant_id'], 'assessments')) foreach ($queries as $index => $query) {
            if (in_array($kinds[$index], ['exam', 'quiz', 'exam_close', 'quiz_close'], true)) $query->where('1=0', null, false);
        }
        return $queries;
    }

    private static function holidays(array $identity, DateTimeImmutable $start, DateTimeImmutable $end): BaseBuilder
    {
        $db = db_connect();
        $query = $db->table('academic_calendar_periods h')
            ->select("h.id AS event_id,'holiday' AS kind,h.name AS title,y.name AS context,NULL AS course_id,
                NULL AS room,CAST(h.starts_on AS DATETIME) AS event_at,CAST(h.ends_on AS DATETIME) AS end_at,1 AS legacy_local", false)
            ->join('academic_years y', 'y.id=h.academic_year_id AND y.tenant_id=h.tenant_id')
            ->where(['h.tenant_id' => $identity['tenant_id'], 'h.is_instructional' => 0])
            ->where('h.starts_on <', $end->format('Y-m-d'))->where('h.ends_on >=', $start->format('Y-m-d'));
        if ($identity['role'] === 'teacher') {
            $query->whereIn('h.academic_year_id', (new TeachingAccess())->assignments($identity)->select('ta.academic_year_id'));
        } elseif (!in_array($identity['role'], self::MANAGERS, true)) {
            $enrollments = $db->table('enrollments e')->select('e.student_id')
                ->join('sections s', 's.id=e.section_id AND s.tenant_id=e.tenant_id')
                ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
                ->where('e.status', 'active')
                ->where('e.tenant_id=h.tenant_id AND c.academic_year_id=h.academic_year_id AND e.enrolled_on <= h.ends_on', null, false)
                ->whereIn('e.student_id', self::learners($identity, 'can_view_attendance'));
            $query->where('EXISTS (' . $enrollments->getCompiledSelect() . ')', null, false);
        }
        return $query;
    }

    public static function supportedRole(array $identity): bool
    {
        return in_array($identity['role'], [...self::MANAGERS, 'teacher', 'student', 'guardian', 'parent'], true);
    }

    public static function reminderPreferences(array $identity): BaseBuilder
    {
        return db_connect()->table('notification_preferences')->where([
            'tenant_id' => $identity['tenant_id'], 'user_id' => $identity['user_id'], 'channel' => 'in_app',
        ]);
    }


    public static function preferences(array $identity): array
    {
        $preferences = array_fill_keys(array_keys(self::REMINDER_TYPES), 0);
        $rows = self::reminderPreferences($identity)->whereIn('notification_type', array_values(self::REMINDER_TYPES))
            ->get()->getResultArray();
        $kinds = array_flip(self::REMINDER_TYPES);
        foreach ($rows as $row) {
            $lead = (int) $row['lead_minutes'];
            if ($row['enabled'] && in_array($lead, self::LEAD_TIMES, true)) $preferences[$kinds[$row['notification_type']]] = $lead;
        }

        return $preferences;
    }

    public static function due(array $identity, array $preferences, DateTimeImmutable $utcNow): array
    {
        $zone = new DateTimeZone(InstitutionProfile::scheduleTimezone(db_connect(), $identity['tenant_id']));
        $now = $utcNow->setTimezone($zone);
        $from = $utcNow->modify('+1 second')->format(self::FORMAT);
        $legacyStart = $now->modify('+1 second');
        $queries = [];
        foreach ($preferences as $kind => $lead) {
            if (!$lead || (in_array($kind, ['exam', 'quiz', 'exam_close', 'quiz_close'], true) && !ModuleAccess::enabled($identity['tenant_id'], 'assessments'))) continue;
            $until = $utcNow->modify("+$lead minutes +1 second");
            $queries[] = match ($kind) {
                'session' => self::sessions($identity, $legacyStart, $now->modify("+$lead minutes +1 second"), $from, $until->format(self::FORMAT)),
                'assignment' => self::assignments($identity, $from, $until->format(self::FORMAT), true),
                'exam' => self::exams($identity, $from, $until->format(self::FORMAT)),
                'quiz' => self::quizzes($identity, $from, $until->format(self::FORMAT)),
                'exam_close' => self::exams($identity, $from, $until->format(self::FORMAT), 'closing_reminder'),
                'quiz_close' => self::quizzes($identity, $from, $until->format(self::FORMAT), 'closing_reminder'),
            };
        }
        $sortEnd = $utcNow->modify('+1440 minutes +1 second')->setTimezone($zone);
        return [$queries, $now, $sortEnd];
    }

    public static function combine(array $queries): BaseBuilder
    {
        $combined = array_shift($queries);
        foreach ($queries as $query) $combined->unionAll($query);
        return db_connect()->newQuery()->fromSubquery($combined, 'activities');
    }

    public static function localOrder(DateTimeImmutable $start, DateTimeImmutable $end): string
    {
        $zone = $start->getTimezone();
        $offset = $start->getOffset();
        $changes = $zone->getTransitions($start->getTimestamp(), $end->getTimestamp());
        $order = 'CASE WHEN legacy_local THEN event_at';
        foreach (array_slice($changes ?: [], 1) as $change) {
            $boundary = gmdate(self::FORMAT, $change['ts']);
            $order .= " WHEN event_at < '$boundary' THEN TIMESTAMPADD(SECOND, $offset, event_at)";
            $offset = $change['offset'];
        }
        return $order . " ELSE TIMESTAMPADD(SECOND, $offset, event_at) END";
    }

    private static function sessions(array $identity, DateTimeImmutable $start, DateTimeImmutable $end, string $from, string $until): BaseBuilder
    {
        $query = db_connect()->table('class_sessions cs')
            ->select("cs.id AS event_id,'session' AS kind,b.name AS title,CONCAT(c.name,' · ',s.name) AS context,
                NULL AS course_id,cs.room AS room,COALESCE(cs.starts_at_utc,cs.starts_at) AS event_at,
                COALESCE(cs.ends_at_utc,cs.ends_at) AS end_at,(cs.starts_at_utc IS NULL) AS legacy_local", false)
            ->join('sections s', 's.id=cs.section_id AND s.tenant_id=cs.tenant_id')
            ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
            ->join('subjects b', 'b.id=cs.subject_id AND b.tenant_id=cs.tenant_id')
            ->where('cs.tenant_id', $identity['tenant_id'])
            ->groupStart()->groupStart()->where('cs.starts_at_utc >=', $from)->where('cs.starts_at_utc <', $until)->groupEnd()
            ->orGroupStart()->where('cs.starts_at_utc', null)
            ->where('cs.starts_at >=', $start->format(self::FORMAT))->where('cs.starts_at <', $end->format(self::FORMAT))
            ->groupEnd()->groupEnd();
        if ($identity['role'] === 'teacher') {
            $query->whereIn('cs.id', (new TeachingAccess())->sessions($identity));
        } elseif (!in_array($identity['role'], self::MANAGERS, true)) {
            self::sectionEnrollment($query, $identity, 'cs', 'can_view_attendance');
        }
        return $query;
    }

    private static function assignments(array $identity, string $from, string $until, bool $pendingOnly = false): BaseBuilder
    {
        $db = db_connect();
        $query = $db->table('assignments a')
            ->select("a.id AS event_id,'assignment' AS kind,a.title,c.title AS context,c.id AS course_id,
                NULL AS room,a.due_at AS event_at,NULL AS end_at,0 AS legacy_local", false)
            ->join('courses c', 'c.id=a.course_id AND c.tenant_id=a.tenant_id')
            ->where('a.tenant_id', $identity['tenant_id'])->where('a.due_at >=', $from)->where('a.due_at <', $until);
        $learners = self::scopeCourseActivity($query, $identity);
        if ($learners === null) return $query;
        if ($pendingOnly) {
            $learners->join('assignment_submissions work',
                'work.tenant_id=e.tenant_id AND work.student_id=e.student_id AND work.assignment_id=a.id', 'left')
                ->where('work.submitted_at', null);
        }
        $query->where('a.available_at <=', gmdate(self::FORMAT))
            ->where('EXISTS (' . $learners->getCompiledSelect() . ')', null, false);
        return $query;
    }

    private static function quizzes(array $identity, string $from, string $until, string $phase = 'opening'): BaseBuilder
    {
        $kind = $phase === 'opening' ? 'quiz' : 'quiz_close';
        $query = db_connect()->table('online_exams q')
            ->select("q.id AS event_id,'$kind' AS kind,q.title,c.title AS context,c.id AS course_id", false)
            ->join('courses c', 'c.id=q.course_id AND c.tenant_id=q.tenant_id')
            ->where(['q.tenant_id' => $identity['tenant_id'], 'q.status' => 'published']);
        self::assessmentWindow($query, $from, $until, $phase);
        $learners = self::scopeCourseActivity($query, $identity);
        if ($learners !== null) {
            if ($phase === 'closing_reminder') self::remainingAttempts($learners);
            $query->where('EXISTS (' . $learners->getCompiledSelect() . ')', null, false);
        }
        return $query;
    }

    private static function scopeCourseActivity(BaseBuilder $query, array $identity): ?BaseBuilder
    {
        if ($identity['role'] === 'teacher') {
            $query->where(['c.instructor_user_id' => $identity['user_id'], 'c.status !=' => 'archived']);
            return null;
        }
        if (in_array($identity['role'], self::MANAGERS, true)) {
            $query->where('c.status !=', 'archived');
            return null;
        }
        $query->where('c.status', 'published');
        return db_connect()->table('course_enrollments e')->select('e.student_id')
            ->where('e.tenant_id=c.tenant_id AND e.course_id=c.id', null, false)
            ->whereIn('e.student_id', self::learners($identity, 'can_view_academics'));
    }

    private static function exams(array $identity, string $from, string $until, string $phase = 'opening'): BaseBuilder
    {
        $kind = $phase === 'opening' ? 'exam' : 'exam_close';
        $query = db_connect()->table('online_exams q')
            ->select("q.id AS event_id,'$kind' AS kind,q.title,CONCAT(c.name,' · ',s.name,' · ',b.name) AS context,NULL AS course_id", false)
            ->join('sections s', 's.id=q.section_id AND s.tenant_id=q.tenant_id')
            ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
            ->join('subjects b', 'b.id=q.subject_id AND b.tenant_id=q.tenant_id')
            ->where(['q.tenant_id' => $identity['tenant_id'], 'q.course_id' => null, 'q.portal_managed' => 1, 'q.status' => 'published']);
        self::assessmentWindow($query, $from, $until, $phase);
        if ($identity['role'] === 'teacher') {
            (new TeachingAccess())->scopeSchoolExams($query, $identity);
        } elseif (!in_array($identity['role'], self::MANAGERS, true)) {
            self::sectionEnrollment($query, $identity, 'q', 'can_view_academics', $phase === 'closing_reminder');
        }
        return $query;
    }

    private static function assessmentWindow(BaseBuilder $query, string $from, string $until, string $phase): void
    {
        $target = $phase === 'opening' ? 'q.starts_at' : 'q.ends_at';
        $end = $phase === 'opening' ? 'q.ends_at' : 'NULL';
        $query->select("NULL AS room,$target AS event_at,$end AS end_at,0 AS legacy_local", false)
            ->where($target . ' >=', $from)->where($target . ' <', $until);
        if ($phase === 'closing_reminder') $query->where('q.starts_at <=', gmdate(self::FORMAT));
    }

    private static function remainingAttempts(BaseBuilder $learners): void
    {
        $learners->where("(SELECT COUNT(*) FROM exam_attempts attempt
            WHERE attempt.tenant_id=q.tenant_id AND attempt.exam_id=q.id AND attempt.student_id=e.student_id
            AND (attempt.status!='in_progress' OR TIMESTAMPADD(MINUTE,q.duration_minutes,attempt.started_at)<=UTC_TIMESTAMP()))
            < q.attempt_limit", null, false);
    }

    private static function sectionEnrollment(BaseBuilder $query, array $identity, string $alias, string $permission, bool $closing = false): void
    {
        $scope = db_connect()->table('enrollments e')->select('e.student_id')->where('e.status', 'active')
            ->where("e.tenant_id=$alias.tenant_id AND e.section_id=$alias.section_id AND e.enrolled_on <= DATE($alias.starts_at)", null, false)
            ->whereIn('e.student_id', self::learners($identity, $permission));
        if ($closing) self::remainingAttempts($scope);
        $query->where('EXISTS (' . $scope->getCompiledSelect() . ')', null, false);
    }

    private static function learners(array $identity, string $permission): BaseBuilder
    {
        if ($identity['role'] === 'student') {
            return db_connect()->table('student_profiles p')->select('p.id')
                ->where(['p.tenant_id' => $identity['tenant_id'], 'p.user_id' => $identity['user_id']]);
        }
        return (new GuardianAccess())->linkedStudents($identity, false)
            ->where('g.' . $permission, true);
    }
}
