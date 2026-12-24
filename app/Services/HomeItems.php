<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

final class HomeItems
{
    public static function present(array $items, string $timezone, int $tenant): array
    {
        $items = array_values(array_filter($items, static fn ($item) => !in_array($item['kind'], ['admissions', 'exam', 'quiz'], true) || ModuleAccess::enabled($tenant, $item['kind'] === 'admissions' ? 'admissions' : 'assessments')));
        if (!ModuleAccess::enabled($tenant, 'reports')) foreach ($items as &$item) { if (array_key_exists('latest_report_at', $item)) $item['latest_report_at'] = null; }
        unset($item);
        $utc = new DateTimeZone('UTC');
        foreach ($items as &$item) {
            $kind = $item['kind'];
            $type = match ($kind) {
                'attendance' => 'session', 'grading' => 'assignment', 'family' => 'student',
                'admissions' => 'admissions_queue', 'setup' => 'workspace', default => $kind,
            };
            $id = match ($kind) {
                'family' => $item['student_id'], 'setup' => $tenant, 'admissions' => null, default => $item['id'] ?? null,
            };
            $item['resource'] = ['type' => $type, 'id' => $id === null ? null : (int) $id,
                'course_id' => isset($item['course_id']) ? (int) $item['course_id'] : null];
            $item['due_at_iso'] = isset($item['due_at']) ? (new DateTimeImmutable($item['due_at'], $utc))->format(DATE_RFC3339) : null;
            $start = $item['session_start_utc'] ?? null;
            if ($start === null && isset($item['starts_at'])) {
                $start = ClassSessionTime::utc($item['starts_at'], new DateTimeZone($item['schedule_timezone'] ?: $timezone));
            }
            $item['starts_at_iso'] = $start === null ? null : (new DateTimeImmutable($start, $utc))->format(DATE_RFC3339);
            unset($item['session_start_utc']);
        }
        unset($item);
        return $items;
    }
}
