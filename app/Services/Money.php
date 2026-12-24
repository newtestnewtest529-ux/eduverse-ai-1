<?php
namespace App\Services;

final class Money
{
    public const MAX_MINOR = 999999999999;
    public const CURRENCIES = ['INR', 'USD', 'EUR', 'GBP'];

    public static function minor(mixed $amount): ?int
    {
        if (!is_string($amount) && !is_int($amount)) return null;
        if (!preg_match('/\A(\d{1,10})(?:\.(\d{1,2}))?\z/', (string) $amount, $parts)) return null;
        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    public static function decimal(int $minor): string
    {
        return sprintf('%d.%02d', intdiv($minor, 100), $minor % 100);
    }
}
