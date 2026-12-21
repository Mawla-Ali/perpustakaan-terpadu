<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Dates;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\T;
use Tests\Support\World;
use Tests\TestCase;

final class SearchTest extends TestCase
{
    #[TestDox('AJAX anggota: cocok menurut nama atau nomor, kode persis di paling atas, paling banyak 8, lengkap dengan status')]
    public function test_ajax_anggota(): void
    {
        $w = new World();
        seeded($w);
        $a = $w->loggedIn();

        $all = json_decode($a->get('/cari/anggota')->body, true)['items'];
        T::eq(8, count($all), 'tanpa kata kunci: 8 pertama (menurut nama)');
        T::eq(['id', 'title', 'sub', 'tone', 'status'], array_keys($all[0]));

        $byName = json_decode($a->get('/cari/anggota', ['q' => 'sari'])->body, true)['items'];
        T::eq(['AGT-0001'], array_column($byName, 'id'));
        T::eq('Sari Dewi Lestari', $byName[0]['title']);
        T::contains('AGT-0001', $byName[0]['sub']);
        T::ok(in_array($byName[0]['tone'], ['good', 'warn', 'crit', 'neutral'], true));

        $exact = json_decode($a->get('/cari/anggota', ['q' => 'agt-0005'])->body, true)['items'];
        T::eq('AGT-0005', $exact[0]['id']);

        T::eq([], json_decode($a->get('/cari/anggota', ['q' => 'tidak-ada-orang-begini'])->body, true)['items']);
        T::eq(200, $a->get('/cari/anggota', ['q' => str_repeat('x', 500)])->status);
        T::eq(200, $a->get('/cari/anggota', ['q' => ['bukan', 'teks']])->status);
    }

    #[TestDox('AJAX buku: judul, pengarang, atau kode; status ketersediaan; ISBN dan DDC tidak lagi dicari')]
    public function test_ajax_buku(): void
    {
        $w = new World();
        seeded($w);
        $a = $w->loggedIn();

        $hits = json_decode($a->get('/cari/buku', ['q' => 'laskar'])->body, true)['items'];
        T::ok(count($hits) >= 1);
        T::contains('Laskar', $hits[0]['title']);
        T::ok(in_array($hits[0]['tone'], ['good', 'crit'], true));
        T::ok(str_contains($hits[0]['status'], 'tersedia') || $hits[0]['status'] === 'Habis');

        $exact = json_decode($a->get('/cari/buku', ['q' => 'bk-0003'])->body, true)['items'];
        T::eq('BK-0003', $exact[0]['id']);

        $b = mkBook($w, 'Buku Langka Satu-Satunya', 1);
        $w->app->circulation->createLoan(mkMember($w, 'Peminjam Baru'), $b, dueIn($w));
        $rows = json_decode($a->get('/cari/buku', ['q' => 'langka'])->body, true)['items'];
        T::eq(['crit', 'Habis'], [$rows[0]['tone'], $rows[0]['status']]);
    }

    #[TestDox('AJAX: hanya untuk yang sudah masuk, hanya GET, jawaban JSON yang tidak bisa dibaca sebagai halaman')]
    public function test_ajax_akses_dan_jenis_jawaban(): void
    {
        $w = new World();
        $g = $w->browser();
        foreach (['/cari/anggota', '/cari/buku', '/peminjaman/periksa'] as $path) {
            T::ok($g->get($path)->toLogin(), "tamu: $path");
        }
        $a = $w->loggedIn();
        $r = $a->get('/cari/buku', ['q' => '<script>alert(1)</script>']);
        T::contains('application/json', $r->headers['Content-Type']);
        T::eq('nosniff', $r->headers['X-Content-Type-Options']);
        T::contains('no-store', $r->headers['Cache-Control']);
        T::eq(405, $a->post('/cari/buku', ['q' => 'a'])->status, 'POST tidak ada');
    }

    #[TestDox('pemeriksaan pinjam: potongan halaman berisi daftar periksa dan tombol; aktif hanya bila semuanya lolos')]
    public function test_periksa_pinjam(): void
    {
        $w = new World();
        seeded($w);
        $a = $w->loggedIn();
        $due = dueIn($w, 7);

        $r = $a->get('/peminjaman/periksa');
        T::eq(200, $r->status);
        T::contains('id="loan-check"', $r->body);
        T::notContains('<html', $r->body, 'hanya potongan, bukan seluruh halaman');
        T::contains('Pilih anggota untuk memeriksa', $r->body);
        T::ok(preg_match('/<button[^>]*\bdisabled\b/', $r->body) === 1, 'tombol mati bila belum memilih');

        $ix = $w->app->repo->index();
        $ok = array_values(array_filter($ix->members, fn ($m) => ! \App\Domain\Rules::standing($ix, $m)['block']))[0]['id'];
        $free = array_values(array_filter($ix->books, fn ($b) => \App\Domain\Rules::bookAvail($ix, $b) > 0))[0]['id'];
        $r = $a->get('/peminjaman/periksa', ['anggota' => $ok, 'buku' => $free, 'tempo' => $due]);
        T::ok(preg_match('/<button[^>]*\bdisabled\b/', $r->body) === 0, 'tombol aktif bila lolos');
        T::contains('boleh meminjam', $r->body);

        $r = $a->get('/peminjaman/periksa', ['anggota' => $ok, 'buku' => $free, 'tempo' => $w->today()]);
        T::contains('harus setelah hari ini', $r->body);
        T::ok(preg_match('/<button[^>]*\bdisabled\b/', $r->body) === 1);
        $r = $a->get('/peminjaman/periksa', ['anggota' => 'AGT-9999', 'buku' => 'BK-9999', 'tempo' => $due]);
        T::contains('Pilih anggota untuk memeriksa', $r->body);
        T::ok(preg_match('/<button[^>]*\bdisabled\b/', $r->body) === 1);
    }

    #[TestDox('formulir pinjam: kotak pilih AJAX, pemilih tanggal, tanpa tombol "Periksa", kode terpilih tampil dari alamat')]
    public function test_halaman_pinjam(): void
    {
        $w = new World();
        seeded($w);
        $a = $w->loggedIn();
        $body = $a->get('/peminjaman')->body;
        T::contains('data-loan-form', $body);
        T::contains('data-combo', $body);
        T::contains('data-datepicker', $body);
        T::contains('data-today="'.$w->today().'"', $body);
        T::contains('data-min="'.Dates::addDays($w->today(), 1).'"', $body);
        T::contains('data-max="'.Dates::addDays($w->today(), 365).'"', $body);
        T::notContains('type="date"', $body, 'tidak memakai kotak tanggal bawaan peramban');
        T::notContains('>Periksa<', $body);
        T::notContains('Ekspor', $body);
        T::notContains('Konfirmasi', $body);
        $default = Dates::addDays($w->today(), 7);
        T::contains('value="'.$default.'"', $body);
        T::contains(\App\Domain\Fmt::long($default), $body);

        $body = $a->get('/peminjaman', ['anggota' => 'AGT-0002', 'buku' => 'BK-0003'])->body;
        T::ok(preg_match('/name="anggota" value="AGT-0002"/', $body) === 1);
        T::ok(preg_match('/name="buku" value="BK-0003"/', $body) === 1);
        T::contains('Budi Santoso', $body);
        T::ok(preg_match('/data-combo-picked(?![^>]*\bhidden\b)/', $body) === 1, 'kotak terpilih tampil');
    }

    #[TestDox('mencatat peminjaman: memakai kode dari kotak pilih; kode salah ditolak rapi; tanpa slip/cetak, hanya pesan konfirmasi')]
    public function test_catat_pinjam(): void
    {
        $w = new World();
        seeded($w);
        $a = $w->loggedIn();
        $ix = $w->app->repo->index();
        $m = array_values(array_filter($ix->members, fn ($x) => ! \App\Domain\Rules::standing($ix, $x)['block']))[0];
        $b = array_values(array_filter($ix->books, fn ($x) => \App\Domain\Rules::bookAvail($ix, $x) > 0))[0];
        $a->get('/peminjaman');

        $r = $a->post('/peminjaman', ['anggota' => '', 'buku' => '', 'tempo' => dueIn($w)]);
        T::eq(303, $r->status);
        T::contains('/peminjaman', (string) $r->location());
        T::contains('Pilih anggota dan buku', (string) $a->get($r->location())->body);

        $r = $a->post('/peminjaman', ['anggota' => 'AGT-9999', 'buku' => $b['id'], 'tempo' => dueIn($w)]);
        T::eq(303, $r->status);
        T::notContains('Peminjaman tercatat', (string) $a->get($r->location())->body);
        T::eq(0, (int) $w->app->db->value('SELECT COUNT(*) FROM loans WHERE member_id = ? AND book_id = ?', ['AGT-9999', $b['id']]));

        $r = $a->post('/peminjaman', ['anggota' => $m['id'], 'buku' => $b['id'], 'tempo' => dueIn($w)]);
        T::eq(303, $r->status);
        T::eq('/peminjaman', (string) $r->location(), 'kembali ke formulir kosong, siap meminjamkan berikutnya');
        $page = $a->get($r->location())->body;
        T::contains('Peminjaman tercatat. Kembali paling lambat '.\App\Domain\Fmt::long(dueIn($w)), $page);
        T::eq(1, (int) $w->app->db->value('SELECT COUNT(*) FROM loans WHERE member_id = ? AND book_id = ? AND return_date IS NULL', [$m['id'], $b['id']]));
        T::notContains('slip', strtolower($page));
        T::notContains('Cetak', $page);
    }

    #[TestDox('pesan buku: anggota dipilih lewat kotak AJAX (kode), kode kosong atau salah ditolak rapi')]
    public function test_pesan_buku(): void
    {
        $w = new World();
        seeded($w);
        $a = $w->loggedIn();
        $ix = $w->app->repo->index();
        $full = array_values(array_filter($ix->books, fn ($x) => \App\Domain\Rules::bookAvail($ix, $x) === 0))[0]['id'];
        $body = $a->get('/buku/'.$full)->body;
        T::contains('data-combo', $body, 'formulir pesan memakai kotak pilih');
        T::notContains('Nomor atau nama anggota', $body);

        $r = $a->post('/pesanan', ['book' => $full, 'member' => '', 'kembali' => '/buku/'.$full]);
        T::eq(303, $r->status);
        T::contains('Pilih anggota dulu', $a->get($r->location())->body);
        $r = $a->post('/pesanan', ['book' => $full, 'member' => 'AGT-9999', 'kembali' => '/buku/'.$full]);
        T::contains('Pilih anggota dulu', $a->get($r->location())->body);
        T::eq(3, (int) $w->app->db->value("SELECT COUNT(*) FROM reservations WHERE status IN ('menunggu','siap')"), 'tidak ada pesanan baru');
    }

    #[TestDox('pencarian langsung: formulir pencarian punya data-live, tanpa tombol Cari; hasil di dalam wadah yang diganti')]
    public function test_pencarian_langsung(): void
    {
        $w = new World();
        seeded($w);
        $a = $w->loggedIn();

        $body = $a->get('/pengecekan')->body;
        T::contains('data-live="#check-results"', $body);
        T::contains('id="check-results"', $body);
        T::notContains('>Cari<', $body);
        T::notContains('ISBN', $body);
        T::notContains('Cetak kartu', $a->get('/pengecekan', ['tab' => 'anggota'])->body);
        T::contains('data-live="#check-results"', $a->get('/pengecekan', ['tab' => 'anggota'])->body);

        $body = $a->get('/peminjaman')->body;
        T::contains('data-live="#loan-list"', $body);
        T::contains('id="loan-list"', $body);
        T::notContains('>Cari<', $body);

        $r = $a->get('/pengecekan', ['q' => 'laskar']);
        T::contains('id="check-results"', $r->body);
        T::contains('Laskar Pelangi', $r->body);
        T::notContains('Negeri 5 Menara', $r->body);
        $r = $a->get('/pengecekan', ['tab' => 'anggota', 'q' => 'budi']);
        T::contains('Budi Santoso', $r->body);
        T::notContains('Ayu Pratiwi', $r->body);
    }

    #[TestDox('formulir buku dan anggota: tanpa DDC, ISBN, kode buku, dan nomor anggota; ada keterangan kode otomatis')]
    public function test_formulir_disederhanakan(): void
    {
        $w = new World();
        $a = $w->loggedIn('admin');
        $book = $a->get('/buku/baru')->body;
        foreach (['name="ddc"', 'name="isbn"', 'name="id"', 'Nomor DDC', 'ISBN', 'Kode buku (opsional)'] as $gone) {
            T::notContains($gone, $book, $gone);
        }
        T::contains('dibuat otomatis', $book);
        T::contains('name="title"', $book);
        $member = $a->get('/anggota/baru')->body;
        foreach (['name="id"', 'Nomor anggota (opsional)', 'type="date"'] as $gone) {
            T::notContains($gone, $member, $gone);
        }
        T::contains('dibuat otomatis', $member);

        $a->post('/buku/baru', ['title' => 'Buku Baru', 'category' => '800', 'copies' => '2']);
        $page = $a->get('/buku/BK-0001')->body;
        T::contains('BK-0001', $page);
        T::notContains('ISBN', $page);
        T::notContains('Nomor DDC', $page);

        $a->post('/anggota/baru', ['name' => 'Anggota Baru', 'type' => 'Dewasa']);
        $edit = $a->get('/anggota/AGT-0001/ubah')->body;
        T::contains('data-datepicker', $edit);
        T::contains('data-max="'.$w->today().'"', $edit);
        T::notContains('type="date"', $edit);
    }

    #[TestDox('menu: tombol pengaturan berlabel dengan ikon roda gigi; hanya admin; tema siang saja')]
    public function test_tombol_pengaturan_dan_tema(): void
    {
        $w = new World();
        $admin = $w->loggedIn('admin')->get('/pemantauan')->body;
        T::ok(preg_match('#<a href="/pengaturan"[^>]*>.*?Pengaturan#s', $admin) === 1, 'tautan pengaturan berlabel');
        T::contains('<meta name="color-scheme" content="light">', $admin);
        T::notContains('light dark', $admin);
        T::notContains('M12 2.8v3M12 18.2v3', $admin);
        $staff = $w->loggedIn('petugas')->get('/pemantauan')->body;
        T::notContains('href="/pengaturan"', $staff);

        $css = (string) file_get_contents(base_path('public/assets/app.css'));
        T::notContains('prefers-color-scheme', $css, 'tidak ada tema gelap');
        foreach (['.combo-list', '.combo-opt', '.cal-day', '.cal-nav', '.date-btn'] as $cls) {
            T::contains($cls, $css, "CSS memuat $cls (dipakai JavaScript)");
        }
        $login = $w->browser()->get('/masuk')->body;
        T::contains('content="light"', $login);
    }

    #[TestDox('fitur yang dihapus: pengingat/WhatsApp tidak ada lagi; telepon anggota tetap data biasa')]
    public function test_tanpa_pengingat(): void
    {
        $w = new World();
        seeded($w);
        $a = $w->loggedIn('admin');
        foreach (['/peminjaman', '/peminjaman?tab=terlambat', '/peminjaman?tab=pesanan', '/pemantauan', '/anggota/AGT-0001', '/anggota/baru', '/anggota/AGT-0001/ubah', '/pengaturan'] as $path) {
            $body = $a->get($path)->body;
            foreach (['Pengingat', 'WhatsApp', 'wa.me', 'diingatkan', 'Ingatkan', 'Beritahu terlambat', 'Kabari siap', 'waConsent'] as $gone) {
                T::notContains($gone, $body, "$path memuat \"$gone\"");
            }
        }
        $r = $a->get('/peminjaman', ['tab' => 'pengingat']);
        T::eq(200, $r->status);
        T::notContains('Pengingat', $r->body, 'tab lama tidak ditampilkan');
        T::notContains('href="/peminjaman?tab=pengingat"', $r->body);
        T::contains('Tidak ada yang cocok', $a->get('/peminjaman', ['tab' => 'pengingat', 'q' => 'zzzz-tidak-ada'])->body, 'tab lama jatuh ke daftar bawaan (bukan galat)');
        foreach (['/peminjaman/L-00000001/diingatkan', '/anggota/AGT-0001/diingatkan'] as $gone) {
            T::ok(in_array($a->post($gone)->status, [404, 405], true), "POST $gone");
        }
        $a->get('/anggota/baru');
        $a->post('/anggota/baru', ['name' => 'Anggota Telepon', 'type' => 'Dewasa', 'phone' => '0812-3456-7890', 'waConsent' => '1']);
        $id = (string) $w->app->db->value("SELECT id FROM members WHERE name = 'Anggota Telepon'");
        T::ok($id !== '', 'anggota dengan telepon tersimpan');
        $page = $a->get('/anggota/'.$id)->body;
        T::contains('Telepon', $page);
        T::contains('0812-3456-7890', $page);
        T::eq(302, $a->post('/anggota/baru', ['name' => 'Telepon Salah', 'type' => 'Dewasa', 'phone' => '12'])->status, 'telepon tidak sah tetap ditolak');
    }

    #[TestDox('fitur yang dihapus: data contoh, ekspor CSV, kartu anggota, dan cetak slip tidak ada lagi')]
    public function test_tanpa_data_contoh(): void
    {
        $w = new World();
        $a = $w->loggedIn('admin');
        $settings = $a->get('/pengaturan')->body;
        T::notContains('Data contoh', $settings);
        T::notContains('data contoh', strtolower($settings));
        $empty = $a->get('/pemantauan')->body;
        T::contains('Belum ada data perpustakaan', $empty);
        T::notContains('data contoh', strtolower($empty));
        foreach (['/pengaturan/contoh', '/pengaturan/contoh/hapus', '/ekspor', '/anggota/kartu.pdf', '/peminjaman/L-00000001/slip.pdf'] as $gone) {
            T::ok(in_array($a->post($gone)->status, [404, 405], true), "POST $gone");
        }
        foreach (['/ekspor', '/ekspor/aktif.csv', '/anggota/kartu.pdf', '/peminjaman/L-00000001/slip.pdf'] as $gone) {
            T::eq(404, $a->get($gone)->status, "GET $gone");
        }
    }
}
