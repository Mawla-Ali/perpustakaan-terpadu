<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;


final class Fmt
{
    private const DAYS_SHORT = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

    private const DAYS_LONG = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    private const MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    private const MONTHS_LONG = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    private static function weekday(string $date): int
    {
        return (int) (new DateTimeImmutable($date.' 00:00:00', new DateTimeZone('UTC')))->format('w');
    }


    public static function short(string $date): string
    {
        return Rules::dShort($date);
    }

    public static function day(string $date): string
    {
        return self::DAYS_SHORT[self::weekday($date)].', '.self::short($date);
    }
    public static function long(string $date): string
    {
        return self::DAYS_LONG[self::weekday($date)].', '.(int) substr($date, 8, 2).' '.self::MONTHS_LONG[(int) substr($date, 5, 2) - 1].' '.substr($date, 0, 4);
    }
    public static function full(string $date): string
    {
        return self::short($date).' '.substr($date, 0, 4);
    }
    public static function when(string $iso, string $timezone, string $today): string
    {
        try {
            $d = (new DateTimeImmutable($iso, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($timezone));
        } catch (\Exception) {
            return '';
        }
        $day = $d->format('Y-m-d');
        $hm = $d->format('H:i');
        if ($day === $today) {
            return 'Hari ini '.$hm;
        }
        if ($day === Dates::addDays($today, -1)) {
            return 'Kemarin '.$hm;
        }

        return self::short($day);
    }
    public static function initials(string $name): string
    {
        $out = '';
        foreach (array_slice(preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 2) as $w) {
            $out .= mb_strtoupper(mb_substr($w, 0, 1));
        }

        return $out;
    }
}
