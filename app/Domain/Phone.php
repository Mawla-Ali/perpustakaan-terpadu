<?php

declare(strict_types=1);

namespace App\Domain;

final class Phone
{
    public static function normalize(mixed $raw): ?string
    {
        $d = trim((string) ($raw ?? ''));
        $intl = str_starts_with($d, '+') || str_starts_with($d, '00');
        $d = preg_replace('/\D/', '', $d) ?? '';
        if ($d === '') {
            return null;
        }
        if (str_starts_with($d, '00') && $intl) {
            $d = substr($d, 2);
        }
        if ($intl) {
            return preg_match('/^[1-9]\d{7,14}$/', $d) ? $d : null;
        }
        if (str_starts_with($d, '0')) {
            $d = '62'.substr($d, 1);
        } elseif (str_starts_with($d, '8')) {
            $d = '62'.$d;
        }

        return preg_match('/^62[1-9]\d{7,12}$/', $d) ? $d : null;
    }
}
