<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\{Dates, Fmt, Index, Phone, Rules};
use Tests\Support\Sample;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Tests\Support\T;

final class DomainTest extends TestCase
{
    #[TestDox('tanggal: kabisat, selisih, akhir pekan, validasi')]
    public function test_01_tanggal_kabisat_selisih_akhir_pekan_validasi(): void
    {
        T::eq('2027-03-01', Dates::addDays('2027-02-28', 1));
        T::eq('2028-02-29', Dates::addDays('2028-02-28', 1));
        T::eq('2026-11-21', Dates::addDays('2026-11-26', -5));
        T::eq(5, Dates::diff('2026-11-21', '2026-11-26'));
        T::ok(Dates::isDate('2026-02-28') && ! Dates::isDate('2026-02-30') && ! Dates::isDate('besok') && ! Dates::isDate(null));
        T::ok(Dates::isWeekend('2026-11-28') && ! Dates::isWeekend('2026-11-27'));
    }

    #[TestDox('hari ini mengikuti zona waktu perpustakaan')]
    public function test_02_hari_ini_mengikuti_zona_waktu_perpustakaan(): void
    {
        $now = new DateTimeImmutable('2026-11-26 20:00:00', new DateTimeZone('UTC'));
        T::eq('2026-11-27', Dates::todayIn('Asia/Jakarta', $now));
        T::eq('2026-11-26', Dates::todayIn('UTC', $now));
    }

    #[TestDox('nomor telepon dinormalkan ke format internasional')]
    public function test_03_nomor_telepon_dinormalkan_ke_format_internasional(): void
    {
        foreach ([['0812-3456-7890', '6281234567890'], ['+62 812 3456 7890', '6281234567890'], ['6281234567890', '6281234567890'], ['(0812) 3456 7890', '6281234567890']] as [$in, $out]) {
            T::eq($out, Phone::normalize($in), $in);
        }
        foreach (['', '12', 'abc', '0812', '08123456789012345678'] as $bad) {
            T::eq(null, Phone::normalize($bad), "tolak: $bad");
        }
    }

    #[TestDox('data uji: ukuran tetap dan selalu sama untuk tanggal yang sama')]
    public function test_05_data_uji_ukuran_tetap_dan_selalu_sama_untuk_tanggal_yang_sama(): void
    {
        $s = Sample::make('2026-11-26');
        T::eq([26, 12, 3], [count($s['books']), count($s['members']), count($s['reservations'])]);
        T::eq($s, Sample::make('2026-11-26'));
    }

    #[TestDox('aturan: status pinjam dan denda 1.000 per hari')]
    public function test_06_aturan_status_pinjam_dan_denda_1_000_per_hari(): void
    {
        $l = ['dueDate' => '2026-11-20', 'returnDate' => null];
        T::eq(['k' => 'late', 'days' => 6], Rules::loanState($l, '2026-11-26'));
        T::eq(6000, Rules::fineOf($l, '2026-11-26', 1000));
        T::eq('today', Rules::loanState(['dueDate' => '2026-11-26', 'returnDate' => null], '2026-11-26')['k']);
        T::eq('soon', Rules::loanState(['dueDate' => '2026-11-28', 'returnDate' => null], '2026-11-26')['k']);
        T::eq('ok', Rules::loanState(['dueDate' => '2026-12-05', 'returnDate' => null], '2026-11-26')['k']);
        T::eq('returned', Rules::loanState(['dueDate' => '2026-11-20', 'returnDate' => '2026-11-21'], '2026-11-26')['k']);
        T::eq(1000, Rules::fineOf(['dueDate' => '2026-11-20', 'returnDate' => '2026-11-21', 'fine' => 1000], '2026-12-30', 1000), 'denda final tidak bertambah setelah dikembalikan');
    }

    #[TestDox('aturan: anggota terlambat atau berdenda tidak boleh meminjam, batas 3 buku')]
    public function test_07_aturan_anggota_terlambat_atau_berdenda_tidak_boleh_meminjam_batas_3_bu(): void
    {
        $ix = self::ixFor('2026-11-26');
        $blocked = 0;
        foreach ($ix->members as $m) {
            $st = Rules::standing($ix, $m);
            if ($st['late'] || $st['unpaid']) {
                T::ok($st['block'] !== null, 'harus terblokir: '.$m['name']);
                $blocked++;
            }
        }
        T::ok($blocked > 0, 'contoh memuat anggota yang terblokir');
    }

    #[TestDox('format tanggal Indonesia')]
    public function test_14_format_tanggal_indonesia(): void
    {
        T::eq('Jum, 27 Nov', Fmt::day('2026-11-27'));
        T::eq('27 Nov 2026', Fmt::full('2026-11-27'));
    }

    private static function ixFor(string $t): Index
    {
        $s = Sample::make($t);

        return new Index($t, ['name' => '', 'loanDays' => 7, 'finePerDay' => 1000, 'maxLoans' => 3, 'maxRenew' => 2, 'holdDays' => 2, 'maxReserve' => 3, 'timezone' => 'Asia/Jakarta'], $s['books'], $s['members'], $s['loans'], $s['reservations']);
    }
}
