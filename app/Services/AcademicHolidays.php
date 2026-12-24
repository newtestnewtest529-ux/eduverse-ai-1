<?php

namespace App\Services;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class AcademicHolidays
{
    public static function records(BaseConnection $db, int $tenant, int $yearId): BaseBuilder
    {
        return $db->table('academic_calendar_periods')->where([
            'tenant_id' => $tenant, 'academic_year_id' => $yearId, 'is_instructional' => 0,
        ]);
    }

    public static function blocksSession(BaseConnection $db, int $tenant, int $yearId, array $session): bool
    {
        $lastDay = substr($session['ends_at'], 0, 10);
        $startsBeforeEnd = substr($session['ends_at'], 11) === '00:00:00' ? 'starts_on <' : 'starts_on <=';
        return self::records($db, $tenant, $yearId)
            ->where($startsBeforeEnd, $lastDay)->where('ends_on >=', substr($session['starts_at'], 0, 10))
            ->countAllResults() > 0;
    }

    public static function overlapsScheduledSession(BaseConnection $db, int $tenant, int $yearId, string $start, string $end): bool
    {
        $zone = new DateTimeZone(InstitutionProfile::scheduleTimezone($db, $tenant));
        $utc = new DateTimeZone('UTC');
        $localEnd = (new DateTimeImmutable($end, $utc))->modify('+1 day')->format('Y-m-d');
        $format = 'Y-m-d H:i:s';
        return SessionConflicts::overlaps(
            $db->table('class_sessions cs')->join('sections s', 's.id=cs.section_id AND s.tenant_id=cs.tenant_id')
                ->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')
                ->where(['cs.tenant_id' => $tenant, 'c.academic_year_id' => $yearId]),
            ['starts_at' => $start . ' 00:00:00', 'ends_at' => $localEnd . ' 00:00:00',
                'starts_at_utc' => (new DateTimeImmutable($start, $zone))->setTimezone($utc)->format($format),
                'ends_at_utc' => (new DateTimeImmutable($localEnd, $zone))->setTimezone($utc)->format($format)]
        );
    }
}
