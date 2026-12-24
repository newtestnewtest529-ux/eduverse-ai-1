<?php

namespace App\Services;

use InvalidArgumentException;

final class ReportGradeScale
{
    public static function normalize(array $bands): array
    {
        if (!array_is_list($bands) || count($bands) > 12) {
            throw new InvalidArgumentException('Enter up to 12 grade bands.');
        }
        $normalized = [];
        $labels = [];
        foreach ($bands as $band) {
            if (!is_array($band) || count($band) !== 2 || !is_string($band['label'] ?? null)
                || !is_string($band['minimum_percent'] ?? null)) {
                throw new InvalidArgumentException('Enter a label and minimum percentage for every grade band.');
            }
            $label = trim($band['label']);
            $percent = trim($band['minimum_percent']);
            if ($label === '' || mb_strlen($label) > 20 || preg_match('/[\p{C}\p{Zl}\p{Zp}]/u', $label)) {
                throw new InvalidArgumentException('Use a grade label of 1 to 20 printable characters.');
            }
            if (!preg_match('/\A(?:[0-9]{1,2}(?:\.[0-9]{1,2})?|100(?:\.0{1,2})?)\z/', $percent)) {
                throw new InvalidArgumentException('Enter minimum percentages from 0 to 100 with at most two decimal places.');
            }
            $minimum = self::hundredths($percent);
            $key = mb_strtolower($label);
            if (isset($normalized[$minimum]) || isset($labels[$key])) {
                throw new InvalidArgumentException('Each label and minimum percentage must be unique.');
            }
            $labels[$key] = true;
            $normalized[$minimum] = ['label' => $label, 'minimum_percent' => self::percent($minimum)];
        }
        if ($normalized !== [] && !isset($normalized[0])) {
            throw new InvalidArgumentException('Include a band with a minimum percentage of 0.');
        }
        krsort($normalized, SORT_NUMERIC);
        return array_values($normalized);
    }

    public static function label(array $bands, string $score, string $possible): ?string
    {
        $maximum = self::hundredths($possible);
        if ($maximum <= 0) return null;
        $percentage = intdiv(self::hundredths($score) * 10000, $maximum);
        foreach ($bands as $band) {
            if ($percentage >= self::hundredths($band['minimum_percent'])) return $band['label'];
        }
        return null;
    }

    private static function hundredths(string $decimal): int
    {
        [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private static function percent(int $hundredths): string
    {
        return sprintf('%d.%02d', intdiv($hundredths, 100), $hundredths % 100);
    }
}
