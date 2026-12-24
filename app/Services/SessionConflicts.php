<?php

namespace App\Services;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class SessionConflicts
{
    private const FORMAT = 'Y-m-d H:i:s';

    public static function lockWorkspace(BaseConnection $db, int $tenant, bool $exclusive = true): bool
    {
        $lock = $exclusive ? 'FOR UPDATE' : 'LOCK IN SHARE MODE';
        return $db->query("SELECT id FROM tenants WHERE id=? AND access_status='active' $lock", [$tenant])->getRowArray() !== null;
    }

    public static function roomName(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    public static function forSession(BaseConnection $db, int $tenant, array $session, ?int $exclude = null): ?string
    {
        $scheduled = $db->table('class_sessions cs')->where('cs.tenant_id', $tenant);
        if ($exclude !== null) $scheduled->where('cs.id !=', $exclude);
        if (self::overlaps((clone $scheduled)->where('cs.section_id', $session['section_id']), $session)) return 'section';
        if (($session['room'] ?? '') !== '') {
            $room = $db->escape($session['room']);
            $roomSchedule = (clone $scheduled)->where("CAST(LOWER(TRIM(REGEXP_REPLACE(cs.room, '[[:space:]]+', ' '))) AS BINARY)
                = CAST(LOWER($room) AS BINARY)", null, false);
            if (self::overlaps($roomSchedule, $session)) return 'room';
        }
        $teachers = $db->table('teaching_assignments')->select('staff_id')->where([
            'tenant_id' => $tenant, 'section_id' => $session['section_id'], 'subject_id' => $session['subject_id'],
        ]);
        $teacherSchedule = self::teacherSchedule($scheduled)->whereIn('ta.staff_id', $teachers);
        return self::overlaps($teacherSchedule, $session) ? 'teacher' : null;
    }

    public static function forTeacherAssignment(BaseConnection $db, int $tenant, array $assignment): bool
    {
        $utc = new DateTimeZone('UTC');
        $zone = new DateTimeZone(InstitutionProfile::scheduleTimezone($db, $tenant));
        $now = new DateTimeImmutable('now', $utc);
        $from = $now->format(self::FORMAT);
        $localFrom = $now->setTimezone($zone)->format(self::FORMAT);
        $upcoming = $db->table('class_sessions cs')->where('cs.tenant_id', $tenant)->groupStart()
            ->where('cs.ends_at_utc >', $from)->orGroupStart()->where('cs.ends_at_utc', null)->where('cs.ends_at >', $localFrom)
            ->groupEnd()->groupEnd();
        $added = (clone $upcoming)->select('cs.id,cs.starts_at,cs.ends_at,cs.starts_at_utc,cs.ends_at_utc')
            ->where(['cs.section_id' => $assignment['section_id'], 'cs.subject_id' => $assignment['subject_id']])
            ->get()->getResultArray();
        $alreadyAssigned = self::teacherSchedule($upcoming)->where('ta.staff_id', $assignment['staff_id']);
        foreach ($added as $session) {
            foreach (['starts_at', 'ends_at'] as $field) {
                $instant = $session[$field . '_utc'] !== null
                    ? new DateTimeImmutable($session[$field . '_utc'], $utc)
                    : new DateTimeImmutable($session[$field], $zone);
                $session[$field] = $instant->setTimezone($zone)->format(self::FORMAT);
                $session[$field . '_utc'] = $instant->setTimezone($utc)->format(self::FORMAT);
            }
            if (self::overlaps((clone $alreadyAssigned)->where('cs.id !=', $session['id']), $session)) return true;
        }
        return false;
    }

    private static function teacherSchedule(BaseBuilder $scheduled): BaseBuilder
    {
        return $scheduled->join('teaching_assignments ta',
            'ta.tenant_id=cs.tenant_id AND ta.section_id=cs.section_id AND ta.subject_id=cs.subject_id');
    }

    public static function overlaps(BaseBuilder $query, array $session): bool
    {
        return $query->groupStart()
            ->groupStart()->where('cs.starts_at_utc <', $session['ends_at_utc'])->where('cs.ends_at_utc >', $session['starts_at_utc'])->groupEnd()
            ->orGroupStart()->where('cs.starts_at_utc', null)
            ->where('cs.starts_at <', $session['ends_at'])->where('cs.ends_at >', $session['starts_at'])->groupEnd()
            ->groupEnd()->countAllResults() > 0;
    }
}
