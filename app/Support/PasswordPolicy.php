<?php

declare(strict_types=1);

namespace App\Support;

final class PasswordPolicy
{
    private const COMMON = ['password', 'password1', 'password123', '1234567890', '0123456789', '1234567891', 'qwertyuiop', 'qwerty12345', 'iloveyou12', 'perpustakaan', 'perpustakaan1', 'perpustakaan123', 'admin12345', 'administrator', 'welcome123', 'abc1234567', 'sandi12345', 'katasandi', 'katasandi1', 'indonesia1', 'indonesia123', '1q2w3e4r5t', 'letmein123'];

    public static function min(): int
    {
        return (int) config('library.password.min');
    }

    public static function max(): int
    {
        return (int) config('library.password.max');
    }

    public static function problem(string $plain, string $email = '', string $name = ''): ?string
    {
        $len = mb_strlen($plain);
        if ($len < self::min()) {
            return 'Kata sandi paling sedikit '.self::min().' karakter.';
        }
        if ($len > self::max()) {
            return 'Kata sandi terlalu panjang (paling banyak '.self::max().' karakter).';
        }
        $low = mb_strtolower($plain);
        if (in_array($low, self::COMMON, true) || preg_match('/^(.)\1+$/u', $plain)) {
            return 'Kata sandi terlalu mudah ditebak. Pakai kalimat atau gabungan kata yang unik.';
        }
        $local = mb_strtolower(explode('@', $email)[0]);
        if ($local !== '' && mb_strlen($local) >= 4 && str_contains($low, $local)) {
            return 'Kata sandi tidak boleh memuat bagian email.';
        }
        if ($name !== '' && mb_strlen($name) >= 4 && str_contains($low, mb_strtolower($name))) {
            return 'Kata sandi tidak boleh memuat nama.';
        }

        return null;
    }

    public static function generate(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $out = [];
        for ($g = 0; $g < 4; $g++) {
            $part = '';
            for ($i = 0; $i < 4; $i++) {
                $part .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $out[] = $part;
        }

        return implode('-', $out);
    }
}
