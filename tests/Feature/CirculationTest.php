<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Dates;
use App\Domain\Rules;
use App\Library\Repository;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\T;
use Tests\Support\World;
use Tests\TestCase;

final class CirculationTest extends TestCase
{
    #[TestDox('pinjam: sukses; judul sama dan batas 3 buku ditolak')]
    public function test_01_pinjam_sukses_judul_sama_dan_batas_3_buku_ditolak(): void
    {
        $w = new World();
        $c = $w->app->circulation;
        $m = mkMember($w);
        [$a, $b, $d, $e] = [mkBook($w, 'A', 2), mkBook($w, 'B'), mkBook($w, 'C'), mkBook($w, 'D')];
        $c->createLoan($m, $a, dueIn($w));
        T::rejects(422, fn () => $c->createLoan($m, $a, dueIn($w)), 'judul sama');
        $c->createLoan($m, $b, dueIn($w));
        $c->createLoan($m, $d, dueIn($w));
        T::rejects(422, fn () => $c->createLoan($m, $e, dueIn($w)), 'batas 3 buku');
    }

    #[TestDox('pinjam: jatuh tempo harus setelah hari ini dan paling lama 365 hari')]
    public function test_02_pinjam_jatuh_tempo_harus_setelah_hari_ini_dan_paling_lama_365_hari(): void
    {
        $w = new World();
        $m = mkMember($w);
        $b = mkBook($w);
        T::rejects(422, fn () => $w->app->circulation->createLoan($m, $b, $w->today()));
        T::rejects(422, fn () => $w->app->circulation->createLoan($m, $b, dueIn($w, -3)));
        T::rejects(422, fn () => $w->app->circulation->createLoan($m, $b, dueIn($w, 400)));
        T::rejects(404, fn () => $w->app->circulation->createLoan('TIDAK-ADA', $b, dueIn($w)));
        T::rejects(404, fn () => $w->app->circulation->createLoan($m, 'TIDAK-ADA', dueIn($w)));
    }

    #[TestDox('pinjam: eksemplar terakhir hanya untuk satu orang')]
    public function test_03_pinjam_eksemplar_terakhir_hanya_untuk_satu_orang(): void
    {
        $w = new World();
        $b = mkBook($w);
        [$m1, $m2] = [mkMember($w, 'Satu'), mkMember($w, 'Dua')];
        $w->app->circulation->createLoan($m1, $b, dueIn($w));
        T::rejects(422, fn () => $w->app->circulation->createLoan($m2, $b, dueIn($w)));
    }

    #[TestDox('pinjam: anggota nonaktif ditolak')]
    public function test_04_pinjam_anggota_nonaktif_ditolak(): void
    {
        $w = new World();
        $m = mkMember($w);
        $w->app->circulation->setMemberActive($m, false);
        T::rejects(422, fn () => $w->app->circulation->createLoan($m, mkBook($w), dueIn($w)));
    }

    #[TestDox('denda dihitung server (Rp1.000 per hari), blokir sampai lunas')]
    public function test_05_denda_dihitung_server_rp1_000_per_hari_blokir_sampai_lunas(): void
    {
        $w = new World();
        $c = $w->app->circulation;
        [$m, $b1, $b2] = [mkMember($w), mkBook($w, 'B1'), mkBook($w, 'B2')];
        $id = $c->createLoan($m, $b1, dueIn($w, 3));
        days($w, 3 + 4);
        T::rejects(422, fn () => $c->createLoan($m, $b2, dueIn($w)), 'anggota terlambat diblokir');
        $res = $c->returnLoan($id, false);
        T::eq(4000, $res['fine']);
        T::rejects(422, fn () => $c->createLoan($m, $b2, dueIn($w)), 'denda belum dibayar memblokir');
        T::rejects(409, fn () => $c->returnLoan($id, true), 'kembali dua kali');
        $c->payFine($id);
        T::rejects(409, fn () => $c->payFine($id), 'lunas dua kali');
        $c->createLoan($m, $b2, dueIn($w));
    }

    #[TestDox('tepat waktu: tanpa denda, sudah lunas')]
    public function test_06_tepat_waktu_tanpa_denda_sudah_lunas(): void
    {
        $w = new World();
        [$m, $b] = [mkMember($w), mkBook($w)];
        $id = $w->app->circulation->createLoan($m, $b, dueIn($w, 5));
        days($w, 5);
        T::eq(0, $w->app->circulation->returnLoan($id, false)['fine']);
        T::eq(true, $w->app->repo->loanById($id)['finePaid']);
    }

    #[TestDox('perpanjang: dua kali, ketiga ditolak; terlambat ditolak; dipesan orang lain ditolak')]
    public function test_07_perpanjang_dua_kali_ketiga_ditolak_terlambat_ditolak_dipesan_orang_lai(): void
    {
        $w = new World();
        $c = $w->app->circulation;
        [$m, $b] = [mkMember($w), mkBook($w)];
        $id = $c->createLoan($m, $b, dueIn($w, 7));
        $c->renewLoan($id);
        T::eq(dueIn($w, 14), $w->app->repo->loanById($id)['dueDate']);
        $c->renewLoan($id);
        T::rejects(409, fn () => $c->renewLoan($id), 'batas 2 kali');

        [$m2, $b2, $m3] = [mkMember($w, 'Dua'), mkBook($w, 'Dua'), mkMember($w, 'Tiga')];
        $id2 = $c->createLoan($m2, $b2, dueIn($w, 7));
        $c->createReservation($m3, $b2);
        T::rejects(409, fn () => $c->renewLoan($id2), 'dipesan orang lain');

        [$b3] = [mkBook($w, 'Tiga')];
        $id3 = $c->createLoan($m3, $b3, dueIn($w, 1));
        days($w, 3);
        T::rejects(409, fn () => $c->renewLoan($id3), 'terlambat');
    }

    #[TestDox('pesanan: siklus lengkap (antre, siap, ditahan, diambil, kedaluwarsa, pulihkan)')]
    public function test_08_pesanan_siklus_lengkap_antre_siap_ditahan_diambil_kedaluwarsa_pulihkan(): void
    {
        $w = new World();
        $c = $w->app->circulation;
        $repo = $w->app->repo;
        $b = mkBook($w);
        [$a, $x, $y] = [mkMember($w, 'A'), mkMember($w, 'X'), mkMember($w, 'Y')];
        T::rejects(422, fn () => $c->createReservation($x, $b), 'buku masih tersedia: pinjam langsung');
        $loan = $c->createLoan($a, $b, dueIn($w));
        $c->createReservation($x, $b);
        T::rejects(422, fn () => $c->createReservation($x, $b), 'pesanan ganda');
        T::rejects(422, fn () => $c->createReservation($a, $b), 'sedang meminjam judul itu');
        $c->createReservation($y, $b);

        $res = $c->returnLoan($loan, true);
        T::eq(1, $res['promoted'], 'hanya satu eksemplar, satu pemesan naik');
        $ix = $repo->index();
        $rx = array_values(array_filter($ix->reservations, fn ($r) => $r['memberId'] === $x))[0];
        $ry = array_values(array_filter($ix->reservations, fn ($r) => $r['memberId'] === $y))[0];
        T::eq(['siap', Dates::addDays($w->today(), 2), 'menunggu'], [$rx['status'], $rx['holdUntil'], $ry['status']]);
        T::rejects(422, fn () => $c->createLoan($y, $b, dueIn($w)), 'eksemplar ditahan untuk pemesan pertama');

        $c->createLoan($x, $b, dueIn($w));
        T::eq('diambil', $repo->reservationById($rx['id'])['status']);

        $loan2 = $repo->index()->activeByMember[$x][0]['id'];
        $c->returnLoan($loan2, true);
        $ry = $repo->reservationById($ry['id']);
        T::eq('siap', $ry['status']);
        T::rejects(409, fn () => $c->cancelReservation($ry['id'], 'kedaluwarsa'), 'belum lewat batas ambil');
        days($w, 3);
        $c->cancelReservation($ry['id'], 'kedaluwarsa');
        T::eq('kedaluwarsa', $repo->reservationById($ry['id'])['status']);
        $c->restoreReservation($ry['id']);
        T::eq('siap', $repo->reservationById($ry['id'])['status']);
    }

    #[TestDox('pesanan: batas 3 pesanan aktif; anggota terlambat tidak boleh memesan')]
    public function test_09_pesanan_batas_3_pesanan_aktif_anggota_terlambat_tidak_boleh_memesan(): void
    {
        $w = new World();
        $c = $w->app->circulation;
        $m = mkMember($w, 'Pemesan');
        $books = [];
        for ($i = 1; $i <= 4; $i++) {
            $books[] = $b = mkBook($w, "B$i");
            $c->createLoan(mkMember($w, "Pemegang $i"), $b, dueIn($w, 30));
        }
        foreach (array_slice($books, 0, 3) as $b) {
            $c->createReservation($m, $b);
        }
        T::rejects(422, fn () => $c->createReservation($m, $books[3]), 'batas pesanan aktif');

        $late = mkMember($w, 'Terlambat');
        $c->createLoan($late, mkBook($w, 'Lain'), dueIn($w, 1));
        days($w, 2);
        T::rejects(422, fn () => $c->createReservation($late, $books[3]), 'terlambat tidak boleh memesan');
    }

    #[TestDox('urungkan pengembalian: hari yang sama saja, dan pesanan kembali menunggu')]
    public function test_10_urungkan_pengembalian_hari_yang_sama_saja_dan_pesanan_kembali_menunggu(): void
    {
        $w = new World();
        $c = $w->app->circulation;
        $repo = $w->app->repo;
        [$b, $a, $x] = [mkBook($w), mkMember($w, 'A'), mkMember($w, 'X')];
        $loan = $c->createLoan($a, $b, dueIn($w));
        $c->createReservation($x, $b);
        $c->returnLoan($loan, true);
        T::eq('siap', $repo->index()->reservations[0]['status']);
        $c->undoReturn($loan);
        T::eq('menunggu', $repo->index()->reservations[0]['status']);
        T::eq(null, $repo->loanById($loan)['returnDate']);
        $c->returnLoan($loan, true);
        days($w, 1);
        T::rejects(409, fn () => $c->undoReturn($loan), 'sudah lewat hari');
    }

    #[TestDox('hapus: buku/anggota yang sedang atau pernah dipinjam ditolak (foreign key); yang belum punya riwayat bisa dihapus')]
    public function test_11_hapus_buku_anggota_dengan_riwayat_ditolak_tanpa_riwayat_boleh(): void
    {
        $w = new World();
        $c = $w->app->circulation;
        [$b, $m] = [mkBook($w), mkMember($w)];
        $loan = $c->createLoan($m, $b, dueIn($w));
        T::rejects(409, fn () => $c->deleteBook($b), 'masih dipinjam');
        T::rejects(409, fn () => $c->deleteMember($m), 'masih meminjam');
        $c->returnLoan($loan, true);
        T::rejects(409, fn () => $c->deleteBook($b), 'sudah dikembalikan tetapi punya riwayat');
        T::rejects(409, fn () => $c->deleteMember($m), 'sudah mengembalikan tetapi punya riwayat');
        T::ok($w->app->repo->loanById($loan) !== null, 'riwayat tetap utuh');
        $threw = false;
        try {
            $w->app->db->run('DELETE FROM books WHERE id = ?', [$b]);
        } catch (\Throwable) {
            $threw = true;
        }
        T::ok($threw, 'foreign key menolak penghapusan buku yang punya riwayat');
        [$b2, $m2] = [mkBook($w), mkMember($w)];
        $c->deleteBook($b2);
        $c->deleteMember($m2);
        T::eq(0, (int) $w->app->db->value('SELECT COUNT(*) FROM books WHERE id = ?', [$b2]));
        T::eq((int) $w->app->db->value("SELECT COUNT(*) FROM audit_log WHERE action IN ('buku.hapus','anggota.hapus')"), 2, 'penghapusan tercatat di jejak audit');
    }

    #[TestDox('ubah buku: eksemplar tidak boleh kurang dari yang sedang dipinjam')]
    public function test_12_ubah_buku_eksemplar_tidak_boleh_kurang_dari_yang_sedang_dipinjam(): void
    {
        $w = new World();
        $c = $w->app->circulation;
        $b = mkBook($w, 'X', 3);
        foreach (['A', 'B'] as $n) {
            $c->createLoan(mkMember($w, $n), $b, dueIn($w));
        }
        $in = ['title' => 'X', 'author' => '', 'category' => '000', 'publisher' => '', 'year' => null, 'shelf' => ''];
        T::rejects(422, fn () => $c->updateBook($b, $in + ['copies' => 1]));
        $c->updateBook($b, $in + ['copies' => 2]);
    }

    #[TestDox('kode otomatis: berurutan, tidak bisa ditentukan sendiri, dan tidak dipakai ulang setelah dihapus')]
    public function test_13_kode_otomatis_berurutan_tidak_dipakai_ulang(): void
    {
        $w = new World();
        $c = $w->app->circulation;
        T::eq(['BK-0001', 'BK-0002', 'BK-0003'], [mkBook($w), mkBook($w), mkBook($w)]);
        T::eq(['AGT-0001', 'AGT-0002'], [mkMember($w), mkMember($w)]);
        $b = $c->createBook(['id' => 'BUATAN-SENDIRI', 'title' => 'X', 'author' => '', 'category' => '000', 'publisher' => '', 'year' => null, 'copies' => 1, 'shelf' => '']);
        T::eq('BK-0004', $b);
        T::eq(false, isset($w->app->repo->index()->bookById['BUATAN-SENDIRI']));
        $c->deleteBook('BK-0004');
        T::eq('BK-0005', mkBook($w));
        $c->deleteMember('AGT-0002');
        T::eq('AGT-0003', mkMember($w));
    }

    #[TestDox('kode otomatis: melewati kode yang sudah ada (mis. data yang dimasukkan dari luar)')]
    public function test_13b_kode_otomatis_melewati_kode_yang_sudah_ada(): void
    {
        $w = new World();
        $w->app->db->insert('books', Repository::bookRow(['id' => 'BK-0001', 'title' => 'Lama', 'author' => '', 'category' => '000', 'publisher' => '', 'year' => null, 'copies' => 1, 'shelf' => '']));
        T::eq('BK-0002', mkBook($w), 'penghitung masih 0, tetapi BK-0001 sudah ada');
    }

    #[TestDox('jam: hari ini mengikuti WIB, bukan UTC')]
    public function test_jam_hari_ini_mengikuti_wib_bukan_utc(): void
    {
        $w = new World();
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-11-26 20:30:00', 'UTC'));
        T::eq('2026-11-27', $w->app->repo->today());
    }
}
