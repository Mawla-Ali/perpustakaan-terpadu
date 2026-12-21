<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PepperedHasher;
use Illuminate\Hashing\BcryptHasher;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\T;

final class PepperedHasherTest extends TestCase
{
    private function hasher(string $key): PepperedHasher
    {
        return new PepperedHasher(new BcryptHasher(['rounds' => 4]), $key);
    }

    #[TestDox('hash cocok dengan kunci yang sama, tidak cocok dengan kunci lain atau kata sandi lain')]
    public function test_merica(): void
    {
        $a = $this->hasher('base64:'.base64_encode(str_repeat('a', 32)));
        $b = $this->hasher('base64:'.base64_encode(str_repeat('b', 32)));
        $hash = $a->make('kalimat-rahasia-panjang');
        T::ok($a->check('kalimat-rahasia-panjang', $hash));
        T::ok(! $a->check('kalimat-rahasia-panjanG', $hash));
        T::ok(! $b->check('kalimat-rahasia-panjang', $hash), 'kunci lain: kata sandi benar pun ditolak');
        T::ok($a->make('kalimat-rahasia-panjang') !== $hash, 'garam acak: dua hash berbeda');
        T::notContains('kalimat', $hash);
    }

    #[TestDox('kata sandi sangat panjang atau berisi NUL tetap dihitung seluruhnya (tanpa batas 72 byte bcrypt)')]
    public function test_pra_hash(): void
    {
        $h = $this->hasher('base64:'.base64_encode(str_repeat('a', 32)));
        $long = str_repeat('x', 100);
        $hash = $h->make($long.'1');
        T::ok($h->check($long.'1', $hash));
        T::ok(! $h->check($long.'2', $hash), 'karakter setelah byte ke-72 ikut dihitung');
        $nul = $h->make("abc\0def");
        T::ok($h->check("abc\0def", $nul));
        T::ok(! $h->check('abc', $nul), 'NUL tidak memotong kata sandi');
    }

    #[TestDox('tanpa APP_KEY, pemakaian gagal dengan pesan jelas (bukan diam-diam memakai merica kosong)')]
    public function test_tanpa_kunci(): void
    {
        $this->expectException(RuntimeException::class);
        $this->hasher('')->make('apa-saja-panjang');
    }
}
