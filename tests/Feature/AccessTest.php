<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\HttpError;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\T;
use Tests\Support\World;
use Tests\TestCase;

final class AccessTest extends TestCase
{
    #[TestDox('tanpa login: semua halaman dan semua POST dialihkan ke /masuk')]
    public function test_tanpa_login_semua_dialihkan(): void
    {
        $w = new World();
        seeded($w);
        $b = $w->browser();
        foreach (['/', '/pemantauan', '/peminjaman', '/pengecekan', '/buku/BK-0001', '/anggota/AGT-0001', '/cari/anggota', '/cari/buku', '/peminjaman/periksa', '/pengguna', '/pengaturan', '/akun'] as $path) {
            $r = $b->get($path);
            T::ok($r->toLogin(), "$path → ".$r->status.' '.$r->location());
            T::notContains('Sapiens', $r->body);
        }
        foreach (['/peminjaman', '/buku/baru', '/anggota/baru', '/pesanan', '/pengaturan', '/pengguna/baru', '/keluar', '/peminjaman/L-1/kembali'] as $path) {
            $r = $b->post($path, [], [], false);
            T::eq(303, $r->status, "POST $path");
            T::eq('/masuk', $r->location());
        }
        T::eq(0, (int) $w->app->db->value('SELECT COUNT(*) FROM sessions'), 'tamu tanpa cookie tidak membuat baris sesi');
    }

    #[TestDox('masuk: pesan galat sama untuk email tak dikenal dan sandi salah; 401; tidak jadi masuk')]
    public function test_masuk_pesan_galat_seragam(): void
    {
        $w = new World();
        $u = $w->user();
        $b = $w->browser();
        $b->get('/masuk');
        $wrong = $b->post('/masuk', ['email' => $u['email'], 'password' => 'salah-salah-salah']);
        $none = $b->post('/masuk', ['email' => 'tidak-ada@contoh.id', 'password' => 'salah-salah-salah']);
        T::eq([401, 401], [$wrong->status, $none->status]);
        $strip = fn (string $h): string => preg_replace('/value="[^"]*"/', '', $h);
        T::eq($strip($wrong->body), $strip($none->body), 'badan jawaban identik');
        T::contains('Email atau kata sandi salah.', $wrong->body);
        T::ok($b->get('/pemantauan')->toLogin(), 'tetap tamu');
    }

    #[TestDox('masuk: pembatas laju (5 percobaan per IP+email) mengunci, juga untuk sandi yang benar')]
    public function test_masuk_pembatas_laju_per_ip_email(): void
    {
        $w = new World();
        $u = $w->user();
        $b = $w->browser();
        $b->get('/masuk');
        for ($i = 0; $i < 5; $i++) {
            T::eq(401, $b->post('/masuk', ['email' => $u['email'], 'password' => "salah-$i-salah-salah"])->status);
        }
        $r = $b->post('/masuk', ['email' => $u['email'], 'password' => $u['password']]);
        T::eq(429, $r->status);
        T::ok((int) ($r->headers['Retry-After'] ?? 0) > 0, 'Retry-After');
        T::ok($b->get('/pemantauan')->toLogin(), 'tidak ada sesi saat terkunci');
        $w->clock->advance(901);
        $b->get('/masuk');
        T::eq(303, $b->post('/masuk', ['email' => $u['email'], 'password' => $u['password']])->status);
    }

    #[TestDox('masuk: satu IP tidak bisa menyapu banyak akun (30 per 15 menit)')]
    public function test_masuk_satu_ip_banyak_akun(): void
    {
        $w = new World();
        $b = $w->browser();
        $b->get('/masuk');
        $codes = [];
        for ($i = 0; $i < 32; $i++) {
            $codes[] = $b->post('/masuk', ['email' => "orang$i@contoh.id", 'password' => 'salah-salah-salah'])->status;
        }
        T::eq(429, $codes[31]);
        T::eq(401, $codes[0]);
    }

    #[TestDox('masuk: satu akun tidak bisa ditebak dari banyak IP (30 per jam)')]
    public function test_masuk_satu_akun_banyak_ip(): void
    {
        $w = new World();
        $u = $w->user();
        $codes = [];
        for ($i = 0; $i < 32; $i++) {
            $b = $w->browser();
            $b->ip = '198.51.100.'.($i + 1);
            $b->get('/masuk');
            $codes[] = $b->post('/masuk', ['email' => $u['email'], 'password' => "salah-$i-salah-salah"])->status;
        }
        T::eq(401, $codes[0]);
        T::eq(429, $codes[31], 'terdistribusi pun tetap dibatasi per email');
        $b = $w->browser();
        $b->get('/masuk');
        T::eq(429, $b->post('/masuk', ['email' => $u['email'], 'password' => $u['password']])->status, 'sandi benar pun ditolak saat terkunci');
    }

    #[TestDox('sesi: cookie HttpOnly + SameSite=Strict, nilainya terenkripsi, isi sesi tidak terbaca di basis data')]
    public function test_sesi_cookie_dan_penyimpanan(): void
    {
        $w = new World();
        $u = $w->user();
        $b = $w->browser();
        $r = $b->login($u['email'], $u['password']);
        $cookie = '';
        foreach ($r->cookies as $c) {
            if (str_starts_with($c, 'sid=')) {
                $cookie = $c;
            }
        }
        T::ok($cookie !== '', 'ada cookie sesi');
        T::containsI('httponly', $cookie);
        T::containsI('samesite=strict', $cookie);
        T::notContains('XSRF-TOKEN', implode(';', $r->cookies), 'tidak ada cookie CSRF yang bisa dibaca JavaScript');
        $id = $b->sessionId();
        T::eq(40, strlen((string) $id));
        T::ok($b->cookies['sid'] !== $id, 'nilai cookie bukan ID sesi polos (terenkripsi)');
        $row = $w->app->db->one('SELECT payload, user_id, ip_address FROM sessions WHERE id = ?', [$id]);
        T::ok($row !== null, 'baris sesi ada');
        T::eq($u['id'], (int) $row['user_id']);
        T::notContains('login_at', (string) base64_decode((string) $row['payload']), 'isi sesi terenkripsi');
        T::notContains('_token', (string) base64_decode((string) $row['payload']));
    }

    #[TestDox('sesi: pengalihan setelah login hanya ke alamat internal (anti open redirect)')]
    public function test_sesi_anti_open_redirect(): void
    {
        $w = new World();
        $u = $w->user();
        foreach (['//evil.com', 'https://evil.com', '/\\evil.com', '/..//evil.com', 'javascript:alert(1)', "/a\r\nSet-Cookie: x=1", '/peminjaman?tab=a<script>'] as $bad) {
            $b = $w->browser();
            $b->get('/masuk');
            $r = $b->post('/masuk', ['email' => $u['email'], 'password' => $u['password'], 'lanjut' => $bad]);
            T::eq('/', $r->location(), "lanjut=$bad");
            T::notContains('evil', (string) $r->headers['Location']);
        }
        $b = $w->browser();
        $b->get('/masuk');
        T::eq('/peminjaman?tab=terlambat', $b->post('/masuk', ['email' => $u['email'], 'password' => $u['password'], 'lanjut' => '/peminjaman?tab=terlambat'])->location());
    }

    #[TestDox('sesi: halaman yang dituju sebelum masuk diingat, lalu dibuka setelah masuk')]
    public function test_sesi_lanjut_setelah_masuk(): void
    {
        $w = new World();
        $u = $w->user();
        $b = $w->browser();
        $r = $b->get('/peminjaman', ['tab' => 'riwayat']);
        T::ok($r->toLogin());
        T::contains('lanjut=', (string) $r->location());
        $login = $b->follow($r);
        T::eq(200, $login->status);
        T::contains('name="lanjut"', $login->body);
        $r = $b->post('/masuk', ['email' => $u['email'], 'password' => $u['password'], 'lanjut' => '/peminjaman?tab=riwayat']);
        T::eq('/peminjaman?tab=riwayat', $r->location());
    }

    #[TestDox('sesi: fiksasi sesi (ID sebelum masuk dibuang, cookie palsu tidak berlaku)')]
    public function test_sesi_fiksasi(): void
    {
        $w = new World();
        $u = $w->user();

        $planted = $w->browser();
        $planted->cookies['sid'] = str_repeat('A', 43);
        T::ok($planted->get('/pemantauan')->toLogin());

        $victim = $w->browser();
        $victim->get('/masuk');
        $pre = $victim->cookies;
        $preId = $victim->sessionId();
        $victim->post('/masuk', ['email' => $u['email'], 'password' => $u['password']]);
        T::ok($victim->sessionId() !== $preId, 'ID sesi berganti setelah masuk');
        T::eq(200, $victim->get('/pemantauan')->status);
        $attacker = $w->browser();
        $attacker->cookies = $pre;
        T::ok($attacker->get('/pemantauan')->toLogin(), 'ID lama tidak membuka apa pun');
        T::eq(0, (int) $w->app->db->value('SELECT COUNT(*) FROM sessions WHERE id = ?', [$preId]), 'baris sesi lama dihapus');
    }

    #[TestDox('sesi: kedaluwarsa karena menganggur (120 menit) dan batas mutlak (12 jam)')]
    public function test_sesi_kedaluwarsa(): void
    {
        $w = new World();
        $b = $w->loggedIn();
        T::eq(200, $b->get('/pemantauan')->status);
        $w->clock->advance(119 * 60);
        T::eq(200, $b->get('/pemantauan')->status, 'masih dalam batas menganggur');
        $w->clock->advance(121 * 60);
        T::ok($b->get('/pemantauan')->toLogin(), 'menganggur lebih dari 120 menit');

        $b2 = $w->loggedIn();
        for ($i = 0; $i < 11; $i++) {
            $w->clock->advance(3600);
            T::eq(200, $b2->get('/pemantauan')->status, "jam ke-".($i + 1));
        }
        $w->clock->advance(3600 + 300);
        T::ok($b2->get('/pemantauan')->toLogin(), 'batas mutlak 12 jam');
    }

    #[TestDox('sesi: keluar mencabut sesi di server; GET /keluar tidak ada')]
    public function test_sesi_keluar(): void
    {
        $w = new World();
        $b = $w->loggedIn();
        $old = $b->cookies;
        T::eq(405, $b->get('/keluar')->status);
        $b->get('/pemantauan');
        T::eq(303, $b->post('/keluar')->status);
        T::ok($b->get('/pemantauan')->toLogin(), 'sudah keluar');
        $replay = $w->browser();
        $replay->cookies = $old;
        T::ok($replay->get('/pemantauan')->toLogin(), 'cookie lama tidak berlaku lagi');
    }

    #[TestDox('sesi: ganti sandi mengeluarkan perangkat lain; nonaktif mencabut sesi')]
    public function test_sesi_ganti_sandi_dan_nonaktif(): void
    {
        $w = new World();
        $u = $w->user('admin');
        $a = $w->browser();
        $a->login($u['email'], $u['password']);
        $other = $w->browser();
        $other->login($u['email'], $u['password']);
        $a->get('/akun');
        $r = $a->post('/akun', ['current' => $u['password'], 'next' => 'sandi-baru-yang-panjang-1', 'confirm' => 'sandi-baru-yang-panjang-1']);
        T::eq(303, $r->status);
        T::eq(200, $a->get('/pemantauan')->status, 'sesi ini tetap');
        T::ok($other->get('/pemantauan')->toLogin(), 'perangkat lain keluar');

        $staff = $w->user('petugas');
        $s = $w->browser();
        $s->login($staff['email'], $staff['password']);
        T::eq(200, $s->get('/pemantauan')->status);
        $a->get('/pengguna');
        $r = $a->post('/pengguna/'.$staff['id'].'/ubah', ['name' => 'Tester', 'role' => 'petugas', 'password' => '']);
        T::eq(303, $r->status);
        T::ok($s->get('/pemantauan')->toLogin(), 'akun dinonaktifkan: sesi mati');
        $s2 = $w->browser();
        $s2->get('/masuk');
        T::eq(401, $s2->post('/masuk', ['email' => $staff['email'], 'password' => $staff['password']])->status, 'tidak bisa masuk');
    }

    #[TestDox('ubah pengguna: mengganti nama saja tidak mengeluarkan siapa pun; mengganti peran mengeluarkan pengguna itu')]
    public function test_ubah_nama_tidak_mengeluarkan(): void
    {
        $w = new World();
        $staff = $w->user('petugas');
        $s = $w->browser();
        $s->login($staff['email'], $staff['password']);
        $admin = $w->user('admin');
        $a = $w->browser();
        $a->login($admin['email'], $admin['password']);
        $a->get('/pengguna');

        T::eq(303, $a->post('/pengguna/'.$staff['id'].'/ubah', ['name' => 'Nama Baru', 'role' => 'petugas', 'active' => '1'])->status);
        T::eq(200, $s->get('/pemantauan')->status, 'petugas tetap masuk setelah namanya diubah');

        $a->get('/pengguna/'.$admin['id'].'/ubah');
        T::eq(303, $a->post('/pengguna/'.$admin['id'].'/ubah', ['name' => 'Admin Baru', 'role' => 'admin', 'active' => '1'])->status);
        T::eq(200, $a->get('/pemantauan')->status, 'admin tetap masuk setelah mengubah namanya sendiri');

        T::eq(303, $a->post('/pengguna/'.$staff['id'].'/ubah', ['name' => 'Nama Baru', 'role' => 'admin', 'active' => '1'])->status);
        T::ok($s->get('/pemantauan')->toLogin(), 'peran berubah: harus masuk ulang');
    }

    #[TestDox('sesi: akun yang dinonaktifkan langsung terlempar di permintaan berikutnya (lapisan kedua, tanpa menunggu sesi dicabut)')]
    public function test_sesi_akun_nonaktif_lapisan_kedua(): void
    {
        $w = new World();
        $b = $w->loggedIn();
        T::eq(200, $b->get('/pemantauan')->status);
        $w->app->db->run('UPDATE users SET active = 0');
        $r = $b->get('/pemantauan');
        T::ok($r->toLogin(), 'terlempar: '.$r->status);
    }

    #[TestDox('sesi: paling banyak 10 sesi aktif per akun; yang terlama dibuang')]
    public function test_sesi_batas_jumlah(): void
    {
        $w = new World();
        $u = $w->user();
        $first = null;
        for ($i = 0; $i < 12; $i++) {
            $b = $w->browser();
            $b->login($u['email'], $u['password']);
            $b->get('/pemantauan');
            $first ??= $b;
            $w->clock->advance(5);
        }
        T::eq(10, (int) $w->app->db->value('SELECT COUNT(*) FROM sessions WHERE user_id = ?', [$u['id']]));
        T::ok($first->get('/pemantauan')->toLogin(), 'sesi tertua sudah dibuang');
    }

    #[TestDox('kata sandi: kebijakan ditolak; hash Argon2id/bcrypt, bukan teks asli; tidak pernah ikut tersimpan sebagai isian lama')]
    public function test_sandi_kebijakan_dan_hash(): void
    {
        $w = new World();
        foreach (['pendek', 'password123', '1234567890', 'kata-sandi-aman-sekali'] as $i => $plain) {
            try {
                $w->app->accounts->create('Nama', "u$i@contoh.id", $plain, 'petugas');
                T::ok($i === 3, "terima: $plain");
            } catch (HttpError $e) {
                T::ok($i < 3, "tolak: $plain");
                T::eq(422, $e->status);
            }
        }
        T::rejects(422, fn () => $w->app->accounts->create('Budi', 'budi.santoso@contoh.id', 'budi.santoso@contoh.id', 'petugas'), 'sandi = email');
        $hash = (string) $w->app->db->value('SELECT password FROM users LIMIT 1');
        T::ok(str_starts_with($hash, '$argon2id$') || str_starts_with($hash, '$2y$'), 'bentuk hash: '.substr($hash, 0, 9));
        T::notContains('kata-sandi-aman', $hash);

        $u = $w->user('admin');
        $a = $w->browser();
        $a->login($u['email'], $u['password']);
        $a->get('/akun');
        $r = $a->post('/akun', ['current' => 'sandi-saat-ini-salah-xyz', 'next' => 'sandi-baru-rahasia-777', 'confirm' => 'sandi-baru-rahasia-777']);
        T::eq(302, $r->status, 'ditolak dan dikembalikan ke formulir');
        $page = $a->follow($r);
        T::eq(200, $page->status);
        T::notContains('sandi-baru-rahasia-777', $page->body);
        T::notContains('sandi-saat-ini-salah-xyz', $page->body);
        T::contains('Kata sandi saat ini salah.', $page->body);
    }

    #[TestDox('CSRF: POST tanpa token, token salah, token sesi lain, dan token kedaluwarsa ditolak')]
    public function test_csrf_token(): void
    {
        $w = new World();
        seeded($w);
        $a = $w->loggedIn();
        $a->get('/peminjaman');
        $evil = $w->loggedIn();
        $evil->get('/peminjaman');
        $payload = ['anggota' => 'AGT-0003', 'buku' => 'BK-0001', 'tempo' => dueIn($w)];
        T::eq(419, $a->post('/peminjaman', $payload, [], false)->status, 'tanpa token');
        T::eq(419, $a->post('/peminjaman', $payload + ['_token' => 'x'], [], true)->status, 'token sembarang');
        T::eq(419, $a->post('/peminjaman', $payload + ['_token' => $evil->token()])->status, 'token sesi lain');
        T::eq(419, $a->post('/peminjaman', $payload + ['_token' => str_repeat('0', 40)])->status);
        T::eq(0, (int) $w->app->db->value('SELECT COUNT(*) FROM loans WHERE id NOT LIKE \'L-S%\''), 'tidak ada yang tercatat');
        T::eq(303, $a->post('/peminjaman', $payload)->status, 'dengan token yang benar berhasil');

        $u = $w->user();
        $c = $w->browser();
        $c->get('/masuk');
        $w->clock->advance(7201);
        T::eq(419, $c->post('/masuk', ['email' => $u['email'], 'password' => $u['password']])->status);
    }

    #[TestDox('CSRF: asal permintaan (Origin / Sec-Fetch-Site / Referer) diperiksa, gagal tertutup')]
    public function test_csrf_asal_permintaan(): void
    {
        $w = new World();
        $a = $w->loggedIn('admin');
        $a->get('/pengaturan');
        $payload = ['_token' => $a->token(), 'name' => 'X', 'loanDays' => '7', 'finePerDay' => '1000', 'maxLoans' => '3', 'maxRenew' => '2', 'holdDays' => '2', 'maxReserve' => '3', 'timezone' => 'Asia/Jakarta'];
        $try = fn (array $h): int => $a->request('POST', '/pengaturan', [], $payload, $h)->status;
        T::eq(419, $try(['origin' => 'https://evil.example', 'sec-fetch-site' => 'cross-site']), 'lintas situs');
        T::eq(419, $try(['origin' => 'https://evil.example']), 'origin asing');
        T::eq(419, $try(['sec-fetch-site' => 'same-site', 'origin' => World::URL]), 'sub-domain lain (same-site) ditolak');
        T::eq(419, $try(['origin' => 'null']), 'Origin null tanpa petunjuk lain');
        T::eq(419, $try([]), 'tanpa header asal sama sekali');
        T::eq(419, $try(['referer' => 'https://evil.example/halaman']), 'referer asing');
        T::eq(419, $try(['origin' => 'http://127.0.0.1:8001']), 'port lain');
        T::eq(303, $try(['origin' => 'null', 'sec-fetch-site' => 'same-origin']), 'Chrome dengan kebijakan referrer: sah');
        T::eq(303, $try(['origin' => World::URL]), 'Origin sama');
        T::eq(303, $try(['referer' => World::URL.'/pengaturan']), 'Referer sama (peramban lama)');
    }

    #[TestDox('CSRF: halaman galat 419 tidak membocorkan rincian dan membawa header keamanan')]
    public function test_csrf_halaman_galat(): void
    {
        $w = new World();
        $a = $w->loggedIn();
        $a->get('/peminjaman');
        $r = $a->post('/peminjaman', ['anggota' => 'x'], [], false);
        T::eq(419, $r->status);
        T::contains('kedaluwarsa', $r->body);
        T::notContains('TokenMismatch', $r->body);
        T::notContains('.php', $r->body);
        T::contains("default-src 'none'", $r->headers['Content-Security-Policy']);
    }

    #[TestDox('hapus pengguna: harus dinonaktifkan dulu, bukan akun sendiri; sesinya dicabut dan jejak audit tetap ada')]
    public function test_hapus_pengguna_dua_langkah(): void
    {
        $w = new World();
        $staff = $w->user('petugas', 'Petugas Lama');
        $s = $w->browser();
        $s->login($staff['email'], $staff['password']);
        $admin = $w->user('admin');
        $a = $w->browser();
        $a->login($admin['email'], $admin['password']);
        $count = fn (int $id): int => (int) $w->app->db->value('SELECT COUNT(*) FROM users WHERE id = ?', [$id]);

        T::notContains('/hapus"', $a->get('/pengguna/'.$staff['id'].'/ubah')->body, 'akun aktif: tidak ada tombol hapus');
        $r = $a->post('/pengguna/'.$staff['id'].'/hapus');
        T::eq(303, $r->status);
        T::eq('/pengguna/'.$staff['id'].'/ubah', $r->location());
        T::eq(1, $count((int) $staff['id']), 'akun aktif tidak terhapus');

        $a->get('/pengguna');
        $a->post('/pengguna/'.$admin['id'].'/hapus');
        T::eq(1, $count((int) $admin['id']), 'akun sendiri tidak terhapus');

        $a->get('/pengguna');
        T::eq(303, $a->post('/pengguna/'.$staff['id'].'/ubah', ['name' => 'Petugas Lama', 'role' => 'petugas'])->status);
        T::contains('/pengguna/'.$staff['id'].'/hapus', $a->get('/pengguna/'.$staff['id'].'/ubah')->body, 'akun nonaktif: tombol hapus tampil');

        $r = $a->post('/pengguna/'.$staff['id'].'/hapus');
        T::eq(303, $r->status);
        T::eq('/pengguna', $r->location());
        T::eq(0, $count((int) $staff['id']), 'akun terhapus');
        T::eq(0, (int) $w->app->db->value('SELECT COUNT(*) FROM sessions WHERE user_id = ?', [$staff['id']]), 'sesinya dicabut');
        T::ok($s->get('/pemantauan')->toLogin(), 'perangkat petugas itu keluar');
        $detail = (string) $w->app->db->value("SELECT detail FROM audit_log WHERE action = 'pengguna.hapus' ORDER BY id DESC LIMIT 1");
        T::contains($staff['email'], $detail, 'jejak audit menyimpan email yang dihapus');
        T::ok((int) $w->app->db->value("SELECT COUNT(*) FROM audit_log WHERE user_id = ?", [$staff['id']]) >= 1, 'jejak audit lama (masuk) tetap ada');

        T::eq(404, $a->post('/pengguna/99999/hapus')->status);
    }

    #[TestDox('peran: petugas tidak bisa menghapus, mengubah pengaturan, atau mengelola pengguna (GET maupun POST)')]
    public function test_peran_petugas_terbatas(): void
    {
        $w = new World();
        seeded($w);
        $p = $w->loggedIn('petugas');
        $p->get('/pemantauan');
        foreach (['/pengguna', '/pengguna/baru', '/pengguna/1/ubah', '/pengaturan'] as $path) {
            T::eq(403, $p->get($path)->status, "GET $path");
        }
        foreach (['/buku/BK-0001/hapus', '/anggota/AGT-0001/hapus', '/pengaturan', '/pengguna/baru', '/pengguna/1/ubah', '/pengguna/1/hapus'] as $path) {
            T::eq(403, $p->post($path, ['name' => 'x'])->status, "POST $path");
        }
        T::eq(26, (int) $w->app->db->value('SELECT COUNT(*) FROM books'), 'tidak ada yang terhapus');
        T::notContains('href="/pengguna"', $p->get('/pemantauan')->body, 'menu pengguna tidak tampil bagi petugas');
        T::notContains('href="/pengaturan"', $p->body(), 'menu pengaturan tidak tampil bagi petugas');
    }

    #[TestDox('peran: admin boleh; admin tidak bisa menurunkan/menonaktifkan diri sendiri atau admin terakhir')]
    public function test_peran_admin_tidak_bisa_mengunci_diri(): void
    {
        $w = new World();
        $u = $w->user('admin');
        $a = $w->browser();
        $a->login($u['email'], $u['password']);
        T::eq(200, $a->get('/pengguna')->status);
        $a->get('/pengguna/'.$u['id'].'/ubah');
        $r = $a->post('/pengguna/'.$u['id'].'/ubah', ['name' => 'Aku', 'role' => 'petugas', 'active' => '1']);
        T::eq(302, $r->status, 'ditolak dan dikembalikan ke formulir');
        T::eq('admin', $w->app->db->value('SELECT role FROM users WHERE id = ?', [$u['id']]));
        $r = $a->post('/pengguna/'.$u['id'].'/ubah', ['name' => 'Aku', 'role' => 'admin']);
        T::eq(302, $r->status);
        T::eq(1, (int) $w->app->db->value('SELECT active FROM users WHERE id = ?', [$u['id']]));
    }
}
