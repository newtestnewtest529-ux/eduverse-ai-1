<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

final class ClassSessionTime
{
    public static function utc(string $local, DateTimeZone $zone): ?string
    {
        $wallClock = new DateTimeImmutable($local, new DateTimeZone('UTC'));
        $seconds = $wallClock->getTimestamp();
        $transitions = $zone->getTransitions($seconds - 172800, $seconds + 172800);
        $offsets = $transitions === false
            ? [$zone->getOffset($wallClock)]
            : array_unique(array_column($transitions, 'offset'));
        $matches = [];
        foreach ($offsets as $offset) {
            $instant = $wallClock->setTimestamp($seconds - $offset);
            if ($instant->setTimezone($zone)->format('Y-m-d H:i:s') === $local) {
                $matches[] = $instant->format('Y-m-d H:i:s');
            }
        }
        // A clock change can skip a local time or make it occur twice.
        return count($matches) === 1 ? $matches[0] : null;
    }
}
