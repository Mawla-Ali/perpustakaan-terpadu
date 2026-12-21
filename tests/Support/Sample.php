<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Dates;

final class Sample
{
    private int $seed = 20261126;

    private static function i32(int $x): int
    {
        $x &= 0xFFFFFFFF;

        return $x >= 0x80000000 ? $x - 0x100000000 : $x;
    }

    private static function imul(int $a, int $b): int
    {
        $a &= 0xFFFFFFFF;
        $b &= 0xFFFFFFFF;
        $ah = ($a >> 16) & 0xFFFF;
        $al = $a & 0xFFFF;

        return self::i32(($al * $b) + ((($ah * $b) & 0xFFFF) << 16));
    }

    private static function ushr(int $x, int $n): int
    {
        return ($x & 0xFFFFFFFF) >> $n;
    }

    private function rnd(): float
    {
        $this->seed = self::i32($this->seed);
        $this->seed = self::i32($this->seed + 0x6D2B79F5);
        $s = $this->seed;
        $t = self::imul($s ^ self::ushr($s, 15), 1 | $s);
        $t = self::i32(self::i32($t + self::imul($t ^ self::ushr($t, 7), 61 | $t)) ^ $t);

        return (self::ushr($t ^ self::ushr($t, 14), 0)) / 4294967296;
    }

    private static function pad(int $n, int $w = 2): string
    {
        return str_pad((string) $n, $w, '0', STR_PAD_LEFT);
    }

    public static function make(string $T): array
    {
        return (new self)->build($T);
    }

    private function build(string $T): array
    {
        $B = [
            ['Bumi Manusia', 'Pramoedya Ananta Toer', '800', '899.221', 1980, 3, '800-A1'],
            ['Laskar Pelangi', 'Andrea Hirata', '800', '899.221', 2005, 4, '800-A1'],
            ['Laut Bercerita', 'Leila S. Chudori', '800', '899.221', 2017, 2, '800-A2'],
            ['Cantik Itu Luka', 'Eka Kurniawan', '800', '899.221', 2002, 2, '800-A2'],
            ['Hujan', 'Tere Liye', '800', '899.221', 2016, 3, '800-A2'],
            ['Sapiens: Riwayat Singkat Umat Manusia', 'Yuval Noah Harari', '900', '909', 2017, 2, '900-B1'],
            ['Atomic Habits', 'James Clear', '100', '158.1', 2019, 3, '100-B1'],
            ['Filosofi Teras', 'Henry Manampiring', '100', '188', 2018, 3, '100-B1'],
            ['Max Havelaar', 'Multatuli', '800', '839.31', null, 2, '800-A3'],
            ['Arus Balik', 'Pramoedya Ananta Toer', '800', '899.221', 1995, 1, '800-A1'],
            ['Kalkulus Jilid 1', 'Varberg, Purcell & Rigdon', '500', '515', null, 3, '500-C1'],
            ['Fisika Dasar', 'Halliday, Resnick & Walker', '500', '530', null, 2, '500-C1'],
            ['Biologi', 'Campbell, Reece & Mitchell', '500', '570', null, 2, '500-C2'],
            ['Algoritma dan Pemrograman', 'Rinaldi Munir', '000', '005.1', null, 3, '000-D1'],
            ['Database System Concepts', 'Silberschatz, Korth & Sudarshan', '000', '005.74', null, 2, '000-D1'],
            ['Clean Code', 'Robert C. Martin', '000', '005.1', 2008, 2, '000-D2'],
            ['Kamus Besar Bahasa Indonesia', 'Badan Pengembangan dan Pembinaan Bahasa', '400', '499.221', null, 2, '400-E1'],
            ['Sosiologi: Suatu Pengantar', 'Soerjono Soekanto', '300', '301', null, 3, '300-F1'],
            ['Dasar-Dasar Ilmu Politik', 'Miriam Budiardjo', '300', '320', null, 2, '300-F1'],
            ['Principles of Economics', 'N. Gregory Mankiw', '300', '330', null, 2, '300-F2'],
            ["Membumikan Al-Qur'an", 'M. Quraish Shihab', '200', '297.122', null, 2, '200-G1'],
            ['Negeri 5 Menara', 'A. Fuadi', '800', '899.221', 2009, 3, '800-A3'],
            ['Perahu Kertas', 'Dee Lestari', '800', '899.221', 2009, 2, '800-A3'],
            ['Sang Pemimpi', 'Andrea Hirata', '800', '899.221', 2006, 2, '800-A1'],
            ['The Story of Art', 'E. H. Gombrich', '700', '709', null, 1, '700-H1'],
            ['Sejarah Indonesia Modern 1200–2008', 'M. C. Ricklefs', '900', '959.8', 2008, 2, '900-B1'],
        ];
        $books = [];
        foreach ($B as $i => $b) {
            $books[] = ['id' => 'BK-'.self::pad($i + 1, 4), 'title' => $b[0], 'author' => $b[1], 'category' => $b[2],
                'publisher' => '', 'year' => $b[4], 'copies' => $b[5], 'shelf' => $b[6]];
        }
        $M = [
            ['Sari Dewi Lestari', 'Dewasa', true], ['Budi Santoso', 'Dewasa', true], ['Ayu Pratiwi', 'Anak', true],
            ['Rizky Ramadhan', 'Dewasa', true], ['Nur Aisyah', 'Dewasa', true], ['Agus Wijaya', 'Lansia', false],
            ['Dewi Anggraini', 'Anak', true], ['Fajar Nugroho', 'Dewasa', true], ['Putri Maharani', 'Anak', true],
            ['Hendra Kusuma', 'Dewasa', true], ['Lestari Wulandari', 'Lansia', false], ['Dimas Prakoso', 'Anak', true],
        ];
        $members = [];
        foreach ($M as $i => $m) {
            $members[] = ['id' => 'AGT-'.self::pad($i + 1, 4), 'name' => $m[0], 'type' => $m[1],
                'phone' => '0812-5550-'.self::pad(101 + $i * 7, 4),
                'joined' => Dates::addDays($T, -(40 + $i * 23)), 'active' => $i !== 10];
        }

        $loans = [];
        $n = 0;
        $mk = function (int $memberNo, int $bookNo, int $loanAgo, int $dueAgo, array $extra = []) use (&$loans, &$n, $T): void {
            $loanDate = Dates::addDays($T, -$loanAgo);
            $id = 'L-S'.self::pad(++$n, 3);
            $h = 8 + (int) floor($this->rnd() * 8);
            $mi = (int) floor($this->rnd() * 60);
            $loans[] = [
                'id' => $id, 'bookId' => 'BK-'.self::pad($bookNo, 4), 'memberId' => 'AGT-'.self::pad($memberNo, 4),
                'loanDate' => $loanDate, 'dueDate' => Dates::addDays($T, -$dueAgo), 'returnDate' => null, 'renewals' => 0, 'fine' => 0, 'finePaid' => true,
                'at' => $loanDate.'T'.self::pad($h).':'.self::pad($mi).':00',
                ...$extra,
            ];
        };
        $mk(1, 1, 12, 5);
        $mk(4, 11, 10, 3);
        $mk(4, 14, 6, -1);
        $mk(6, 6, 23, 9, ['renewals' => 1]);
        $mk(3, 2, 5, -2);
        $mk(3, 9, 7, 0);
        $mk(5, 8, 3, -4);
        $mk(5, 17, 3, -4);
        $mk(7, 3, 2, -5);
        $mk(8, 12, 1, -6);
        $mk(8, 13, 1, -6);
        $mk(9, 5, 4, -3);
        $mk(10, 18, 8, 1);
        $mk(2, 7, 6, -1);
        $mk(2, 10, 2, -5);
        $mk(7, 24, 0, -7);
        $mk(12, 15, 15, 8, ['returnDate' => Dates::addDays($T, -3), 'returnedAt' => Dates::addDays($T, -3).'T10:20:00', 'fine' => 5000, 'finePaid' => false]);
        $eligible = array_values(array_map(fn ($m) => $m['id'], array_filter($members, fn ($m) => $m['active'])));
        for ($d = 20; $d >= 2; $d--) {
            $day = Dates::addDays($T, -$d);
            $count = Dates::isWeekend($day) ? (int) floor($this->rnd() * 2) : 1 + (int) floor($this->rnd() * 3);
            for ($k = 0; $k < $count; $k++) {
                $r1 = $this->rnd();
                $r2 = $this->rnd();
                $bi = (int) floor($r1 * $r2 * count($books));
                $mi = (int) floor($this->rnd() * count($eligible));
                $dur = 1 + (int) floor($this->rnd() * min(10, $d - 1));
                $returnDate = Dates::addDays($day, $dur);
                $lateBy = max(0, $dur - 7);
                $rh = 9 + (int) floor($this->rnd() * 8);
                $rm = (int) floor($this->rnd() * 60);
                $mk((int) substr($eligible[$mi], 4), $bi + 1, $d, $d - 7, [
                    'returnDate' => $returnDate, 'returnedAt' => $returnDate.'T'.self::pad($rh).':'.self::pad($rm).':00',
                    'fine' => $lateBy * 1000, 'finePaid' => true,
                ]);
            }
        }
        $reservations = [
            ['id' => 'R-S001', 'bookId' => 'BK-0010', 'memberId' => 'AGT-0003', 'status' => 'menunggu', 'createdAt' => Dates::addDays($T, -1).'T10:12:00', ],
            ['id' => 'R-S002', 'bookId' => 'BK-0010', 'memberId' => 'AGT-0007', 'status' => 'menunggu', 'createdAt' => $T.'T08:40:00', ],
            ['id' => 'R-S003', 'bookId' => 'BK-0009', 'memberId' => 'AGT-0009', 'status' => 'siap', 'createdAt' => Dates::addDays($T, -3).'T09:00:00', 'readyAt' => Dates::addDays($T, -1).'T11:00:00', 'holdUntil' => Dates::addDays($T, 1), ],
        ];

        return compact('books', 'members', 'loans', 'reservations');
    }
}
