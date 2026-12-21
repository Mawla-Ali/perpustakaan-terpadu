<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Dates;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\T;
use Tests\Support\World;
use Tests\TestCase;

final class HardeningTest extends TestCase
{
    #[TestDox('header Host asing ditolak; metode aneh ditolak; HEAD diizinkan')]
    public function test_host_dan_metode(): void
    {
        $w = new World();
        $b = $w->browser();
        T::eq(400, $b->request('GET', '/masuk', [], [], ['host' => 'evil.example'])->status);
        T::ok(in_array($b->request('GET', '/masuk', [], [], ['host' => '127.0.0.1:8000.evil.example'])->status, [400, 404], true), 'host menyerupai');
        T::eq(400, $b->request('GET', '/masuk', [], [], ['host' => '127.0.0.1:9999'])->status, 'port lain');
        foreach (['PUT', 'DELETE', 'PATCH', 'TRACE', 'OPTIONS', 'CONNECT'] as $m) {
            T::eq(405, $b->request($m, '/masuk')->status, $m);
        }
        T::eq(200, $b->request('HEAD', '/masuk')->status);
    }

    #[TestDox('produksi: HTTP dialihkan ke HTTPS (308), POST ditolak, cookie __Host- + Secure, HSTS')]
    public function test_produksi_https(): void
    {
        $w = new World(['APP_ENV' => 'production', 'APP_URL' => 'https://perpustakaan.contoh.id']);
        $u = $w->user();
        $b = $w->browser();
        $r = $b->request('GET', '/pemantauan', plain: true);
        T::eq(308, $r->status);
        T::eq('https://perpustakaan.contoh.id/pemantauan', $r->headers['Location']);
        T::eq(400, $b->request('POST', '/masuk', [], [], [], [], true)->status, 'POST lewat HTTP biasa ditolak');

        $login = $b->login($u['email'], $u['password']);
        T::eq(303, $login->status);
        $c = '';
        foreach ($login->cookies as $line) {
            if (str_starts_with($line, '__Host-sid=')) {
                $c = $line;
            }
        }
        T::ok($c !== '', 'cookie __Host-sid: '.json_encode($login->cookies));
        T::containsI('secure', $c);
        T::containsI('httponly', $c);
        T::containsI('path=/', $c);
        T::containsI('samesite=strict', $c);
        T::notContains('domain=', strtolower($c));
        $page = $b->get('/pemantauan');
        T::eq(200, $page->status);
        T::contains('max-age=63072000', $page->headers['Strict-Transport-Security']);
        T::contains('upgrade-insecure-requests', $page->headers['Content-Security-Policy']);
    }

    #[TestDox('proxy: X-Forwarded-For/-Proto diabaikan kecuali dari proxy tepercaya (anti pemalsuan IP pembatas laju)')]
    public function test_proxy_tepercaya(): void
    {
        $w = new World();
        $b = $w->browser();
        $b->ip = '198.51.100.9';
        $b->get('/masuk');
        $b->post('/masuk', ['email' => 'a@contoh.id', 'password' => 'salah-salah-salah'], ['x-forwarded-for' => '6.6.6.6']);
        T::eq('198.51.100.9', $w->app->db->value("SELECT ip FROM audit_log WHERE action = 'masuk.gagal' ORDER BY id DESC LIMIT 1"), 'tanpa TRUSTED_PROXIES');

        config(['library.trusted_proxies' => ['198.51.100.9']]);
        $b->post('/masuk', ['email' => 'b@contoh.id', 'password' => 'salah-salah-salah'], ['x-forwarded-for' => '6.6.6.6']);
        T::eq('6.6.6.6', $w->app->db->value("SELECT ip FROM audit_log WHERE action = 'masuk.gagal' ORDER BY id DESC LIMIT 1"), 'dari proxy tepercaya');

        $p = new World(['APP_ENV' => 'production', 'APP_URL' => 'https://perpustakaan.contoh.id']);
        $x = $p->browser();
        $x->ip = '198.51.100.9';
        config(['library.trusted_proxies' => []]);
        T::eq(308, $x->request('GET', '/masuk', [], [], ['x-forwarded-proto' => 'https'], [], true)->status, 'proxy tak tepercaya tidak bisa mengaku HTTPS');
        config(['library.trusted_proxies' => ['198.51.100.9']]);
        T::eq(200, $x->request('GET', '/masuk', [], [], ['x-forwarded-proto' => 'https'], [], true)->status, 'proxy tepercaya');
    }

    #[TestDox('permintaan: isian terlalu besar, bukan form, UTF-8 rusak, NUL, terlalu dalam, jalur aneh')]
    public function test_pengerasan_permintaan(): void
    {
        $w = new World();
        $b = $w->browser();
        $b->get('/masuk');
        T::eq(413, $b->request('POST', '/masuk', [], ['a' => str_repeat('x', 70000)])->status, 'badan > 64 KB');
        T::eq(415, $b->request('POST', '/masuk', [], ['a' => 'b'], [], ['CONTENT_TYPE' => 'application/json'])->status, 'JSON ditolak');
        T::eq(415, $b->request('POST', '/masuk', [], ['a' => 'b'], [], ['CONTENT_TYPE' => 'multipart/form-data; boundary=x'])->status, 'unggahan tidak didukung');
        T::eq(400, $b->request('POST', '/masuk', [], ['a' => "x\xC3\x28"])->status, 'UTF-8 rusak');
        T::eq(400, $b->request('POST', '/masuk', [], ['a' => "x\0y"])->status, 'NUL di isian');
        T::eq(400, $b->request('GET', '/masuk', ['a' => "x\0y"])->status, 'NUL di query');
        T::eq(400, $b->request('POST', '/masuk', [], ['a' => ['b' => ['c' => ['d' => ['e' => 'x']]]]])->status, 'terlalu dalam');
        T::eq(400, $b->request('GET', '/a/../b')->status, 'jalur berisi ..');
        T::eq(400, $b->request('GET', '/a%00b')->status, 'jalur NUL');
        T::eq(400, $b->request('GET', '//evil.com/x')->status, 'jalur diawali //');
        T::eq(400, $b->request('GET', '/'.str_repeat('a', 3000))->status, 'jalur sangat panjang');
        T::eq(200, $b->get('/masuk')->status, 'permintaan wajar tetap dilayani');
    }

    #[TestDox('rute: jalur tak dikenal 404, metode salah 405, tidak ada kebocoran informasi')]
    public function test_rute_dan_kebocoran(): void
    {
        $w = new World();
        $a = $w->loggedIn('admin');
        foreach (['/.env', '/storage/data/perpustakaan.sqlite', '/app/Http/Kernel.php', '/database/database.sqlite', '/vendor/autoload.php', '/admin', '/phpinfo.php', '/index.php', '/artisan', '/composer.json', '/.git/config'] as $p) {
            $r = $a->get($p);
            T::eq(404, $r->status, $p);
            T::notContains('APP_KEY', $r->body);
            T::notContains('/home/', $r->body);
        }
        $a->get('/pemantauan');
        T::eq(405, $a->get('/pesanan/R-1/siap')->status);
        T::eq(405, $a->post('/pemantauan')->status);
        $up = $w->browser()->get('/up');
        T::eq([200, 'ok'], [$up->status, $up->body]);
        T::eq(0, (int) $w->app->db->value("SELECT COUNT(*) FROM sessions WHERE user_id IS NULL"), 'pemantauan /up tidak membuat sesi');
    }

    #[TestDox('galat internal: pengunjung hanya melihat kode rujukan; rincian hanya di log (izin 0600)')]
    public function test_galat_internal(): void
    {
        $dir = sys_get_temp_dir().'/pp-log-'.bin2hex(random_bytes(4));
        mkdir($dir, 0700);
        config(['logging.default' => 'single', 'logging.channels.single.path' => $dir.'/laravel.log']);
        $w = new World();
        $a = $w->loggedIn();
        $w->app->db->exec('DROP TABLE reservations');
        $r = $a->get('/peminjaman');
        T::eq(500, $r->status);
        T::contains('kode rujukan', $r->body);
        foreach (['SQLSTATE', 'reservations', 'Stack trace', '.php', 'QueryException', 'no such table'] as $leak) {
            T::notContains($leak, $r->body, "kebocoran: $leak");
        }
        T::ok(preg_match('/\b([0-9A-F]{8})\b/', strip_tags($r->body), $m) === 1, 'kode rujukan tampil');
        $log = (string) file_get_contents($dir.'/laravel.log');
        T::contains('no such table', $log, 'rincian ada di log');
        T::contains($m[1], $log, 'kode rujukan yang sama ada di log');
        T::eq('0600', substr(sprintf('%o', fileperms($dir.'/laravel.log')), -4));
        T::contains("default-src 'none'", $r->headers['Content-Security-Policy'], 'halaman galat pun membawa header keamanan');
        array_map('unlink', glob($dir.'/*') ?: []);
        rmdir($dir);
    }

    #[TestDox('penjaga tamu: cookie palsu atau tanpa cookie tidak membuat baris sesi; sesi tamu baru dibatasi per IP')]
    public function test_penjaga_tamu(): void
    {
        $w = new World();
        $b = $w->browser();
        $b->cookies['sid'] = 'bukan-cookie-terenkripsi';
        for ($i = 0; $i < 20; $i++) {
            T::ok($b->get('/pemantauan')->toLogin());
            T::eq(303, $b->post('/peminjaman', [], [], false)->status);
        }
        T::eq(0, (int) $w->app->db->value('SELECT COUNT(*) FROM sessions'), 'tabel sesi tidak bisa digelembungkan lewat alamat lain');

        $codes = [];
        for ($i = 0; $i < 45; $i++) {
            $codes[] = $w->browser()->get('/masuk')->status;
        }
        T::eq(array_fill(0, 40, 200), array_slice($codes, 0, 40));
        T::eq(429, $codes[44], 'lewat 40 sesi tamu baru per menit dari satu IP');
        $other = $w->browser();
        $other->ip = '198.51.100.77';
        T::eq(200, $other->get('/masuk')->status, 'IP lain tidak terkena');
        $w->clock->advance(61);
        T::eq(200, $w->browser()->get('/masuk')->status, 'pulih setelah semenit');
    }

    #[TestDox('header keamanan ada di semua jenis jawaban (halaman, galat, pengalihan, JSON)')]
    public function test_header_keamanan_di_semua_jawaban(): void
    {
        $w = new World();
        seeded($w);
        $a = $w->loggedIn('admin');
        $responses = [$a->get('/pemantauan'), $a->get('/tidak-ada'), $a->get('/'), $a->get('/cari/anggota', ['q' => 'a']), $w->browser()->get('/masuk'), $w->browser()->get('/pemantauan'), $w->browser()->get('/up')];
        foreach ($responses as $i => $r) {
            foreach (['Content-Security-Policy', 'X-Content-Type-Options', 'X-Frame-Options', 'Referrer-Policy', 'Permissions-Policy', 'Cross-Origin-Opener-Policy', 'Cross-Origin-Resource-Policy', 'Cache-Control'] as $h) {
                T::ok(isset($r->headers[$h]), "$h pada jawaban #$i status {$r->status}");
            }
            T::eq('nosniff', $r->headers['X-Content-Type-Options']);
            T::eq('DENY', $r->headers['X-Frame-Options']);
            T::contains('no-store', $r->headers['Cache-Control']);
            T::ok(! isset($r->headers['X-Powered-By']), 'tidak membocorkan versi PHP');
        }
        foreach ([$responses[0], $responses[1], $responses[4]] as $html) {
            T::contains("frame-ancestors 'none'", $html->headers['Content-Security-Policy']);
            T::contains("form-action 'self'", $html->headers['Content-Security-Policy']);
            T::contains("base-uri 'none'", $html->headers['Content-Security-Policy']);
        }
        $json = $responses[3];
        T::contains('application/json', $json->headers['Content-Type']);
        T::ok(is_array(json_decode($json->body, true)['items'] ?? null), 'JSON pencarian berbentuk {items: [...]}');
    }

    #[TestDox('jejak audit: tidak menyimpan kata sandi; gagal masuk hanya menyimpan sidik email')]
    public function test_jejak_audit(): void
    {
        $w = new World();
        $u = $w->user();
        $b = $w->browser();
        $b->get('/masuk');
        $b->post('/masuk', ['email' => 'rahasia.orang@contoh.id', 'password' => 'Sandi-Rahasia-Penyerang-9']);
        $b->post('/masuk', ['email' => $u['email'], 'password' => $u['password']]);
        $dump = json_encode($w->app->db->all('SELECT * FROM audit_log'));
        T::notContains('Sandi-Rahasia-Penyerang-9', $dump);
        T::notContains($u['password'], $dump);
        T::notContains('rahasia.orang@contoh.id', $dump, 'email penyerang tidak disimpan polos');
        T::contains('masuk.gagal', $dump);
        T::contains('masuk.berhasil', $dump);
        foreach ($w->app->db->all("SELECT ip FROM audit_log WHERE action LIKE 'masuk.%'") as $row) {
            T::eq('203.0.113.7', $row['ip'], 'IP tercatat untuk peristiwa lewat web');
        }
    }

    #[TestDox('laju: 120 POST per menit per pengguna; setelahnya 429 dengan Retry-After, lalu pulih')]
    public function test_laju_tulis(): void
    {
        $w = new World();
        $a = $w->loggedIn();
        $a->get('/pemantauan');
        $last = null;
        for ($i = 0; $i < 125; $i++) {
            $last = $a->post('/peminjaman/L-NOPE/perpanjang');
            if ($last->status === 429) {
                break;
            }
        }
        T::eq(429, $last->status);
        T::ok(isset($last->headers['Retry-After']), 'Retry-After');
        $w->clock->advance(61);
        T::ok($a->post('/peminjaman/L-NOPE/perpanjang')->status !== 429, 'pulih setelah jendela');
    }

    #[TestDox('laju: pencarian AJAX dibatasi 300 per menit per pengguna, lalu pulih')]
    public function test_laju_pencarian(): void
    {
        $w = new World();
        $a = $w->loggedIn();
        $codes = [];
        for ($i = 0; $i < 302; $i++) {
            $codes[] = $a->get('/cari/anggota', ['q' => 'a'])->status;
        }
        T::eq([200, 200, 429], [$codes[0], $codes[299], $codes[301]]);
        $w->clock->advance(61);
        T::eq(200, $a->get('/cari/anggota', ['q' => 'a'])->status, 'pulih setelah jendela');
    }
}
