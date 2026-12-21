<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class Preflight
{
    public static function problems(string $env, string $url, string $key, bool $debug): array
    {
        $out = [];
        if (! in_array($env, ['production', 'local', 'testing'], true)) {
            $out[] = 'APP_ENV harus production atau local.';
        }
        if (! preg_match('#^https?://[A-Za-z0-9.\-]+(:\d{2,5})?$#', $url)) {
            $out[] = 'APP_URL harus berbentuk https://contoh.id (tanpa folder dan tanpa garis miring di akhir).';
        }
        if ($env === 'production') {
            if (! str_starts_with($url, 'https://')) {
                $out[] = 'Produksi wajib memakai HTTPS: APP_URL harus diawali https://.';
            }
            if ($debug) {
                $out[] = 'APP_DEBUG harus false di produksi.';
            }
        }
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        if (! is_string($raw) || strlen($raw) < 32) {
            $out[] = 'APP_KEY kosong atau terlalu pendek (butuh 32 byte acak). Jalankan: php artisan perpustakaan:setup';
        }

        return $out;
    }

    public static function assertSafe(string $env, string $url, string $key, bool $debug): void
    {
        if ($problems = self::problems($env, $url, $key, $debug)) {
            throw new RuntimeException("Konfigurasi belum aman:\n- ".implode("\n- ", $problems));
        }
    }
}
