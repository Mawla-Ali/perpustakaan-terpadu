<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\T;
use Tests\Support\World;
use Tests\TestCase;

final class InjectionTest extends TestCase
{
    #[TestDox('XSS: nama, judul, pencarian, parameter alamat, pesan sekali-tampil semuanya dilolos di semua tempat')]
    public function test_xss_dilolos_di_semua_tempat(): void
    {
        $w = new World();
        $a = $w->loggedIn('admin');
        $x = '<script>alert(1)</script>"\'><img src=x onerror=alert(2)>';
        $a->get('/anggota/baru');
        T::eq(303, $a->post('/anggota/baru', ['name' => $x, 'type' => 'Dewasa', 'phone' => ''])->status);
        $a->get('/buku/baru');
        T::eq(303, $a->post('/buku/baru', ['title' => $x, 'author' => $x, 'publisher' => $x, 'category' => '000', 'copies' => '1'])->status);
        $pages = [['/anggota/AGT-0001', []], ['/buku/BK-0001', []], ['/pengecekan', []], ['/pengecekan', ['tab' => 'anggota']], ['/peminjaman', []], ['/pemantauan', []], ['/peminjaman', ['anggota' => 'AGT-0001', 'buku' => 'BK-0001']]];
        foreach ($pages as [$path, $q]) {
            $body = $a->get($path, $q)->body;
            T::notContains('<script>alert', $body, $path);
            T::notContains('<img src=x', $body, $path);
        }
        T::contains('&lt;script&gt;alert(1)&lt;/script&gt;', $a->get('/anggota/AGT-0001')->body);
        $body = $a->get('/pengecekan', ['q' => '"><script>alert(3)</script>'])->body;
        T::notContains('<script>alert(3)', $body);
        T::contains('&quot;&gt;&lt;script&gt;', $body);
        $body = $a->get('/peminjaman', ['anggota' => '"><svg onload=alert(4)>', 'buku' => "' onfocus='alert(5)", 'tempo' => '"><b>'])->body;
        T::notContains('<svg onload', $body);
        T::notContains("' onfocus='alert", $body);
        T::notContains('"><b>', $body);
        $a->post('/pesanan', ['book' => 'XSS-B', 'member' => $x, 'kembali' => '/buku/BK-0001']);
        T::notContains('<script>alert', $a->get('/buku/BK-0001')->body);
    }

    #[TestDox('XSS: CSP melarang skrip/gaya sebaris dan sumber luar; tak ada {!! !!}, style=, onclick= di templat')]
    public function test_xss_csp_dan_templat(): void
    {
        $w = new World();
        seeded($w);
        $a = $w->loggedIn('admin');
        $pages = [['/pemantauan', []], ['/peminjaman', []], ['/peminjaman', ['tab' => 'riwayat']], ['/peminjaman', ['tab' => 'pesanan']], ['/pengecekan', []], ['/pengecekan', ['tab' => 'anggota']],
            ['/buku/BK-0001', []], ['/anggota/AGT-0001', []], ['/pengguna', []], ['/pengaturan', []], ['/akun', []], ['/buku/baru', []], ['/anggota/baru', []]];
        foreach ($pages as [$path, $q]) {
            $r = $a->get($path, $q);
            T::eq(200, $r->status, $path);
            $csp = $r->headers['Content-Security-Policy'];
            T::contains("default-src 'none'", $csp);
            T::notContains('unsafe-inline', $csp);
            T::notContains('unsafe-eval', $csp);
            T::ok(! preg_match('/\sstyle\s*=|\son[a-z]+\s*=|javascript:|<script(?![^>]*\bsrc=)/i', $r->body), "sebaris di $path");
            T::ok(! preg_match('#(?:src|href)="https?://(?!wa\.me/)#', $r->body), "sumber luar di $path");
        }
        $files = array_merge(
            glob(base_path('resources/views/*.blade.php')) ?: [],
            glob(base_path('resources/views/*/*.blade.php')) ?: [],
            glob(base_path('resources/views/*/*/*.blade.php')) ?: [],
            [base_path('public/assets/app.js')],
        );
        T::ok(count($files) > 20, 'templat ditemukan: '.count($files));
        foreach ($files as $f) {
            $code = (string) file_get_contents($f);
            T::ok(! preg_match('/\sstyle\s*=\s*"|\bon(click|load|error|submit|change)\s*=|innerHTML|document\.write|eval\(|\{!!/i', $code), basename($f));
        }
    }

    #[TestDox('SQL injection: pencarian, kode di alamat, dan isian formulir tidak mengubah basis data')]
    public function test_sqli_pencarian_dan_kode(): void
    {
        $w = new World();
        seeded($w);
        $a = $w->loggedIn('admin');
        $tables = fn (): array => $w->app->db->all("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name");
        $counts = fn (): array => $w->app->db->all('SELECT (SELECT COUNT(*) FROM books) b, (SELECT COUNT(*) FROM members) m, (SELECT COUNT(*) FROM loans) l, (SELECT COUNT(*) FROM users) u');
        $before = $tables();
        $c0 = $counts();
        $evil = ["' OR '1'='1", "'; DROP TABLE books; --", '" OR ""="', "%' UNION SELECT password,2,3,4,5,6,7,8,9,10,11 FROM users --", '\\', '%', '_', "\x27\x00"];
        foreach ($evil as $e) {
            foreach ([['/pengecekan', ['q' => $e]], ['/peminjaman', ['q' => $e, 'tab' => 'riwayat']], ['/peminjaman', ['anggota' => $e, 'buku' => $e]], ['/peminjaman/periksa', ['anggota' => $e, 'buku' => $e, 'tempo' => $e]], ['/cari/anggota', ['q' => $e]], ['/cari/buku', ['q' => $e]]] as [$path, $q]) {
                $r = $a->get($path, $q);
                T::ok(in_array($r->status, [200, 400], true), "$path status ".$r->status);
                T::notContains('$argon2', $r->body);
            }
        }
        foreach (["BK-0001' OR '1'='1", 'BK-0001;DROP', '../../etc/passwd', 'BK-0001%27', str_repeat('A', 80)] as $id) {
            T::ok(in_array($a->get('/buku/'.rawurlencode($id))->status, [400, 404], true), "buku/$id");
            T::ok(in_array($a->get('/anggota/'.rawurlencode($id))->status, [400, 404], true), "anggota/$id");
        }
        T::eq(0, $w->app->repo->history('%', 20, 0)['total'], '% harfiah');
        T::eq(0, $w->app->repo->history('_____', 20, 0)['total'], '_ harfiah');
        T::eq(0, $w->app->repo->history('!', 20, 0)['total'], '! (tanda pengecualian LIKE) harfiah');
        T::ok($w->app->repo->history('', 20, 0)['total'] > 0);
        T::eq($before, $tables());
        T::eq($c0, $counts());
    }

    #[TestDox('SQL injection: isian formulir disimpan apa adanya sebagai data (tanda kutip, titik koma)')]
    public function test_sqli_isian_disimpan_apa_adanya(): void
    {
        $w = new World();
        $a = $w->loggedIn('admin');
        $a->get('/buku/baru');
        $title = "Robert'); DROP TABLE books;-- \"Tabel\"";
        T::eq(303, $a->post('/buku/baru', ['title' => $title, 'category' => '000', 'copies' => '1'])->status);
        T::eq($title, $w->app->db->value('SELECT title FROM books WHERE id = ?', ['BK-0001']));
        T::eq(1, (int) $w->app->db->value("SELECT COUNT(*) FROM sqlite_master WHERE name = 'books'"));
    }

    #[TestDox('mass assignment: kolom yang tidak ada di formulir (kode, active, tanggal bergabung) diabaikan atau ditolak')]
    public function test_mass_assignment(): void
    {
        $w = new World();
        $a = $w->loggedIn('petugas');
        $a->get('/buku/baru');
        T::eq(303, $a->post('/buku/baru', ['title' => 'Uji', 'category' => '000', 'copies' => '1', 'id' => 'MA-1', 'sample' => '1', 'copies_out' => '99'])->status);
        T::eq(['BK-0001'], array_column($w->app->db->all('SELECT id FROM books'), 'id'), 'kode buku selalu dari penghitung, bukan dari isian');

        $a->get('/anggota/baru');
        T::eq(302, $a->post('/anggota/baru', ['name' => 'Uji', 'type' => 'Dewasa', 'active' => '0'])->status, 'nilai aneh untuk kotak centang ditolak');
        T::eq(303, $a->post('/anggota/baru', ['name' => 'Uji', 'type' => 'Dewasa', 'id' => 'MA-M', 'sample' => '1', 'active' => '1'])->status);
        T::eq(['AGT-0001'], array_column($w->app->db->all('SELECT id FROM members'), 'id'), 'nomor anggota selalu dari penghitung');
        T::eq(1, (int) $w->app->db->value('SELECT active FROM members WHERE id = ?', ['AGT-0001']), 'anggota baru selalu aktif');

        $a->get('/anggota/baru');
        T::eq(303, $a->post('/anggota/baru', ['name' => 'Masa depan', 'type' => 'Dewasa', 'joined' => '2999-01-01'])->status);
        T::eq($w->today(), $w->app->db->value('SELECT joined FROM members WHERE id = ?', ['AGT-0002']), 'joined diabaikan saat membuat');
        $a->get('/anggota/AGT-0002/ubah');
        T::eq(302, $a->post('/anggota/AGT-0002/ubah', ['name' => 'Masa depan', 'type' => 'Dewasa', 'joined' => '2999-01-01', 'active' => '1'])->status, 'tanggal bergabung di masa depan ditolak saat mengubah');
        T::eq($w->today(), $w->app->db->value('SELECT joined FROM members WHERE id = ?', ['AGT-0002']));
    }

    #[TestDox('validasi: nilai di luar batas ditolak (dikembalikan ke formulir), tidak membuat data setengah jadi')]
    public function test_validasi_di_luar_batas(): void
    {
        $w = new World();
        $a = $w->loggedIn('admin');
        $a->get('/buku/baru');
        $bad = [
            ['title' => '', 'category' => '000', 'copies' => '1'],
            ['title' => 'X', 'category' => '999', 'copies' => '1'],
            ['title' => 'X', 'category' => '000', 'copies' => '0'],
            ['title' => 'X', 'category' => '000', 'copies' => '1000'],
            ['title' => 'X', 'category' => '000', 'copies' => '-1'],
            ['title' => 'X', 'category' => '000', 'copies' => '1e3'],
            ['title' => 'X', 'category' => '000', 'copies' => '1', 'year' => '12'],
            ['title' => str_repeat('A', 201), 'category' => '000', 'copies' => '1'],
            ['title' => "X\x01", 'category' => '000', 'copies' => '1'],
            ['title' => ['array'], 'category' => '000', 'copies' => '1'],
        ];
        foreach ($bad as $i => $p) {
            T::eq(302, $a->post('/buku/baru', $p)->status, 'kasus '.$i.' '.json_encode($p));
        }
        T::eq(0, (int) $w->app->db->value('SELECT COUNT(*) FROM books'));
        $a->get('/pengaturan');
        foreach ([['loanDays' => '0'], ['loanDays' => '91'], ['finePerDay' => '-1'], ['maxLoans' => 'abc'], ['timezone' => 'Mars/Olympus'], ['name' => str_repeat('N', 61)]] as $i => $over) {
            $p = $over + ['name' => 'P', 'loanDays' => '7', 'finePerDay' => '1000', 'maxLoans' => '3', 'maxRenew' => '2', 'holdDays' => '2', 'maxReserve' => '3', 'timezone' => 'Asia/Jakarta'];
            T::eq(302, $a->post('/pengaturan', $p)->status, 'pengaturan '.$i);
        }
        T::eq('', (string) $w->app->db->value('SELECT name FROM settings WHERE id = 1'), 'pengaturan tidak berubah');
    }
}
