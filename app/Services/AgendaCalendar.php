<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

final class AgendaCalendar
{
    public const DAYS = 90;
    private const FORMAT = 'Ymd\THis\Z';
    private const LABELS = [
        'session' => 'Class session', 'assignment' => 'Assignment deadline',
        'exam' => 'School exam', 'quiz' => 'Course quiz',
        'exam_close' => 'School exam closes', 'quiz_close' => 'Course quiz closes',
        'holiday' => 'Holiday',
    ];

    public static function render(iterable $events, int $tenant, DateTimeZone $workspaceZone): string
    {
        $utc = new DateTimeZone('UTC');
        $stamp = gmdate(self::FORMAT);
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//EduVerse//Agenda//EN',
            'CALSCALE:GREGORIAN', 'NAME:EduVerse Agenda', 'X-WR-CALNAME:EduVerse Agenda'];
        foreach ($events as $event) {
            $id = hash('sha256', $tenant . ':' . $event['kind'] . ':' . $event['event_id']);
            $label = self::LABELS[$event['kind']];
            $title = str_ends_with($event['kind'], '_close') ? $label . ': ' . $event['title'] : $event['title'];
            array_push($lines, 'BEGIN:VEVENT', 'UID:' . $id . '@eduverse', 'DTSTAMP:' . $stamp,
                'SUMMARY:' . self::escapeText($title),
                'DESCRIPTION:' . self::escapeText($label . "\n" . $event['context']));
            if ($event['kind'] === 'holiday') {
                $start = new DateTimeImmutable($event['event_at'], $utc);
                $end = new DateTimeImmutable($event['end_at'], $utc);
                $lines[] = 'DTSTART;VALUE=DATE:' . $start->format('Ymd');
                $lines[] = 'DTEND;VALUE=DATE:' . $end->modify('+1 day')->format('Ymd');
            } else {
                $zone = $event['legacy_local'] ? $workspaceZone : $utc;
                $start = (new DateTimeImmutable($event['event_at'], $zone))->setTimezone($utc);
                $lines[] = 'DTSTART:' . $start->format(self::FORMAT);
                if ($event['end_at'] !== null) {
                    $end = (new DateTimeImmutable($event['end_at'], $zone))->setTimezone($utc);
                    if ($end > $start) $lines[] = 'DTEND:' . $end->format(self::FORMAT);
                }
            }
            if ($event['room']) $lines[] = 'LOCATION:' . self::escapeText($event['room']);
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    private static function escapeText(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
        return strtr($value, ["\\" => "\\\\", ';' => '\\;', ',' => '\\,', "\r\n" => '\\n', "\r" => '\\n', "\n" => '\\n']);
    }

    private static function fold(string $line): string
    {
        $parts = [];
        $limit = 75;
        while (strlen($line) > $limit) {
            $part = mb_strcut($line, 0, $limit, 'UTF-8');
            $parts[] = $part;
            $line = substr($line, strlen($part));
            $limit = 74;
        }
        $parts[] = $line;
        return implode("\r\n ", $parts);
    }
}
