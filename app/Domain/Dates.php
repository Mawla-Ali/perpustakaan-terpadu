<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

final class Dates
{
    public static function isDate(mixed $s): bool
    {
        if (! is_string($s) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            return false;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s, new DateTimeZone('UTC'));

        return $d !== false && $d->format('Y-m-d') === $s;
    }

    
    public static function todayIn(string $timezone, ?DateTimeImmutable $now = null): string
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return $now->setTimezone(new DateTimeZone($timezone))->format('Y-m-d');
    }

    private static function utc(string $s): int
    {
        return (int) (new DateTimeImmutable($s.' 00:00:00', new DateTimeZone('UTC')))->format('U');
    }

    
    public static function diff(string $a, string $b): int
    {
        return (int) round((self::utc($b) - self::utc($a)) / 86400);
    }

    public static function addDays(string $s, int $n): string
    {
        return (new DateTimeImmutable($s.' 00:00:00', new DateTimeZone('UTC')))->modify(($n >= 0 ? '+' : '').$n.' days')->format('Y-m-d');
    }

    public static function isWeekend(string $s): bool
    {
        $w = (int) (new DateTimeImmutable($s.' 00:00:00', new DateTimeZone('UTC')))->format('w');

        return $w === 0 || $w === 6;
    }

    public static function dateOf(?string $iso): string
    {
        return substr($iso ?? '', 0, 10);
    }

    public static function iso(DateTimeImmutable $now): string
    {
        return $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
