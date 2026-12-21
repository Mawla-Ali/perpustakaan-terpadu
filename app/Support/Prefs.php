<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

final class Prefs
{
    public const COOKIE = 'pref_baris';

    public const CHOICES = [10, 20, 50];

    public const DEFAULT = 20;

    public static function perPage(Request $r): int
    {
        $v = $r->cookie(self::COOKIE);

        return is_string($v) && ctype_digit($v) && in_array((int) $v, self::CHOICES, true) ? (int) $v : self::DEFAULT;
    }

    public static function cookie(int $perPage): Cookie
    {
        return cookie(self::COOKIE, (string) $perPage, 60 * 24 * 365, '/', null, (bool) config('session.secure'), true, false, 'strict');
    }
}
