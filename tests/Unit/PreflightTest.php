<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Preflight;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\T;

final class PreflightTest extends TestCase
{
    private const KEY = 'base64:a2tra2tra2tra2tra2tra2tra2tra2tra2tra2tra2s=';

    #[TestDox('konfigurasi yang aman lolos, baik produksi (HTTPS) maupun lokal (HTTP)')]
    public function test_konfigurasi_aman(): void
    {
        T::eq([], Preflight::problems('production', 'https://perpustakaan.contoh.id', self::KEY, false));
        T::eq([], Preflight::problems('local', 'http://127.0.0.1:8000', self::KEY, true));
    }

    #[TestDox('produksi wajib https dan tanpa debug; APP_KEY wajib kuat; APP_URL tanpa folder; APP_ENV dikenal')]
    public function test_konfigurasi_buruk_ditolak(): void
    {
        $bad = [
            'produksi lewat http' => ['production', 'http://x.id', self::KEY, false],
            'produksi dengan debug' => ['production', 'https://x.id', self::KEY, true],
            'alamat berfolder' => ['production', 'https://x.id/app', self::KEY, false],
            'alamat berakhir /' => ['production', 'https://x.id/', self::KEY, false],
            'kunci pendek' => ['production', 'https://x.id', 'base64:'.base64_encode('pendek'), false],
            'kunci kosong' => ['production', 'https://x.id', '', false],
            'env tak dikenal' => ['dev', 'https://x.id', self::KEY, false],
        ];
        foreach ($bad as $name => [$env, $url, $key, $debug]) {
            T::ok(Preflight::problems($env, $url, $key, $debug) !== [], $name);
            try {
                Preflight::assertSafe($env, $url, $key, $debug);
                T::ok(false, "$name diterima");
            } catch (RuntimeException $e) {
                T::contains('Konfigurasi belum aman', $e->getMessage());
            }
        }
    }
}
