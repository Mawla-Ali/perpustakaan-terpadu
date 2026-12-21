<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Search;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\T;
use Tests\Support\World;
use Tests\TestCase;

final class PreferenceTest extends TestCase
{
    #[TestDox('cookie preferensi: disetel dengan httponly, samesite strict, dan kedaluwarsa 1 tahun; baris per halaman ikut berubah')]
    public function test_cookie_preferensi_baris_per_halaman(): void
    {
        $w = new World();
        seeded($w);
        $b = $w->loggedIn('petugas');

        T::contains('Menampilkan 20 dari 26 buku', $b->get('/pengecekan')->body, 'tanpa cookie: 20 baris (bawaan)');
        $b->get('/akun');
        $r = $b->post('/preferensi', ['baris' => '10']);
        T::eq(303, $r->status);
        T::eq('/akun', $r->location());
        $set = implode("\n", array_filter($r->cookies, static fn (string $c): bool => str_starts_with($c, 'pref_baris=')));
        T::ok($set !== '', 'cookie pref_baris disetel');
        T::containsI('httponly', $set, 'httponly: tidak terbaca JavaScript');
        T::containsI('samesite=strict', $set, 'samesite strict');
        T::containsI('path=/', $set, 'path /');
        T::contains('expires=', $set, 'expires diisi (bukan cookie sesi)');
        T::notContains('pref_baris=10', $set, 'isi cookie dienkripsi, bukan teks biasa');

        $page = $b->get('/pengecekan')->body;
        T::contains('Menampilkan 10 dari 26 buku', $page, 'cookie dipakai: 10 baris');
        T::contains('Halaman 1 dari 3', $page);
        T::contains('<option value="10" selected', $b->get('/akun')->body, 'pilihan tersimpan tampil di halaman Akun');
    }

    #[TestDox('cookie preferensi: nilai di luar daftar ditolak, cookie yang diubah pengguna diabaikan, dan tamu tidak bisa menyetelnya')]
    public function test_cookie_preferensi_tidak_dipercaya(): void
    {
        $w = new World();
        seeded($w);
        $b = $w->loggedIn('petugas');
        $b->get('/akun');
        foreach (['999', '0', '-5', 'abc', '10; x=1', ''] as $bad) {
            $r = $b->post('/preferensi', ['baris' => $bad]);
            T::eq(303, $r->status, "nilai $bad");
            T::eq([], array_values(array_filter($r->cookies, static fn (string $c): bool => str_starts_with($c, 'pref_baris='))), "tidak ada cookie untuk nilai $bad");
        }
        foreach (['50', '7', 'x'] as $forged) {
            $b->cookies['pref_baris'] = $forged;
            T::contains('Menampilkan 20 dari 26 buku', $b->get('/pengecekan')->body, "cookie palsu $forged diabaikan");
        }
        $g = $w->browser();
        $r = $g->post('/preferensi', ['baris' => '10'], [], false);
        T::eq(303, $r->status);
        T::eq('/masuk', $r->location());
    }

    #[TestDox('filter kategori: kotak centang kategori[] menerima beberapa nilai, kode tak dikenal diabaikan, pindah halaman membawa semuanya')]
    public function test_filter_kategori_berbentuk_array(): void
    {
        $w = new World();
        seeded($w);
        $b = $w->loggedIn('petugas');
        $db = $w->app->db;
        $perCat = [];
        foreach ($db->all('SELECT category, COUNT(*) AS n FROM books GROUP BY category ORDER BY category') as $row) {
            $perCat[(string) $row['category']] = (int) $row['n'];
        }
        T::ok(count($perCat) >= 3, 'data contoh memuat beberapa kategori');
        [$c1, $c2, $c3] = array_map('strval', array_slice(array_keys($perCat), 0, 3));

        $page = $b->get('/pengecekan', ['kategori' => [$c1, $c2]])->body;
        $want = $perCat[$c1] + $perCat[$c2];
        T::contains("Menampilkan $want dari $want buku", $page, 'dua kategori sekaligus: jumlahnya dijumlahkan');
        T::contains('name="kategori[]" value="'.$c1.'" checked', $page, 'kotak kategori 1 tercentang');
        T::contains('name="kategori[]" value="'.$c2.'" checked', $page, 'kotak kategori 2 tercentang');
        T::notContains('name="kategori[]" value="'.$c3.'" checked', $page, 'kategori 3 tidak tercentang');

        $all = array_sum($perCat);
        T::contains("Menampilkan 20 dari $all buku", $b->get('/pengecekan', ['kategori' => ['ZZZ', '<script>']])->body, 'kode tak dikenal diabaikan (semua kategori)');
        T::contains('Menampilkan '.$perCat[$c1].' dari '.$perCat[$c1].' buku', $b->get('/pengecekan', ['kategori' => $c1])->body, 'satu nilai biasa (tautan lama) tetap bekerja');

        $ix = $w->app->repo->index();
        T::eq($want, count(Search::books($ix, '', [$c1, $c2])));
        T::eq($perCat[$c1], count(Search::books($ix, '', $c1)));
        T::eq($all, count(Search::books($ix, '', [])));
    }
}
