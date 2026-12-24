<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

final class DashboardMetrics
{
    public function read(array $identity): array
    {
        $db = db_connect();
        $zone = new DateTimeZone(InstitutionProfile::scheduleTimezone($db, $identity['tenant_id']));
        $utc = new DateTimeZone('UTC');
        $today = new DateTimeImmutable('today', $zone);
        $week = $today->modify('monday this week');
        $learning = $db->query("SELECT COUNT(DISTINCT c.id) AS courses, COUNT(DISTINCT l.id) AS lessons,
            COUNT(DISTINCT CASE WHEN lp.completed_at IS NOT NULL THEN l.id END) AS completed
            FROM course_enrollments ce
            JOIN student_profiles p ON p.id=ce.student_id AND p.tenant_id=ce.tenant_id
            JOIN courses c ON c.id=ce.course_id AND c.tenant_id=ce.tenant_id AND c.status='published'
            LEFT JOIN course_modules m ON m.course_id=c.id AND m.tenant_id=c.tenant_id
            LEFT JOIN lessons l ON l.module_id=m.id AND l.tenant_id=m.tenant_id AND l.published_at<=?
            LEFT JOIN lesson_progress lp ON lp.lesson_id=l.id AND lp.student_id=p.id AND lp.tenant_id=p.tenant_id
            WHERE ce.tenant_id=? AND p.user_id=?", [gmdate('Y-m-d H:i:s'), $identity['tenant_id'], $identity['user_id']])->getRowArray();
        $key = ['tenant_id' => $identity['tenant_id'], 'user_id' => $identity['user_id'], 'status' => 'completed'];
        $completedThisWeek = $db->table('focus_sessions')->where($key)
            ->where('ends_at >=', $week->setTimezone($utc)->format('Y-m-d H:i:s'))
            ->where('ends_at <', $week->modify('+7 days')->setTimezone($utc)->format('Y-m-d H:i:s'))->countAllResults();
        $history = $db->table('focus_sessions')->select('ends_at')->where($key)->orderBy('ends_at', 'DESC')->get();
        $streak = 0;
        $cursor = $today;
        $previous = null;
        while ($row = $history->getUnbufferedRow('array')) {
            $day = (new DateTimeImmutable($row['ends_at'], $utc))->setTimezone($zone)->format('Y-m-d');
            if ($day === $previous || $day > $today->format('Y-m-d')) continue;
            if ($streak === 0 && $day === $today->modify('-1 day')->format('Y-m-d')) $cursor = $today->modify('-1 day');
            if ($day !== $cursor->format('Y-m-d')) break;
            $streak++;
            $previous = $day;
            $cursor = $cursor->modify('-1 day');
        }
        $history->freeResult();
        return ['enrolled_courses' => (int) $learning['courses'], 'lessons_total' => (int) $learning['lessons'],
            'lessons_completed' => (int) $learning['completed'], 'focus_minutes_this_week' => $completedThisWeek * FocusSessions::MINUTES,
            'focus_streak_days' => $streak, 'timezone' => $zone->getName(), 'week_starts_on' => $week->format('Y-m-d')];
    }
}
