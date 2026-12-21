<?php

declare(strict_types=1);

namespace App\Domain;


final class Rules
{
    public const RESERVATION_ACTIVE = ['menunggu', 'siap'];
    public const CATEGORIES = ['000', '100', '200', '300', '400', '500', '600', '700', '800', '900'];

    public const MEMBER_TYPES = ['Anak', 'Dewasa', 'Lansia'];

    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    public static function rp(int|float $n): string
    {
        return 'Rp '.number_format((int) round($n), 0, ',', '.');
    }
    public static function dShort(string $s): string
    {
        return (int) substr($s, 8, 2).' '.self::MONTHS[(int) substr($s, 5, 2) - 1];
    }

    public static function lateDays(array $l, string $t): int
    {
        return max(0, Dates::diff($l['dueDate'], $l['returnDate'] ?? $t));
    }

    public static function loanState(array $l, string $t): array
    {
        if ($l['returnDate'] !== null) {
            return ['k' => 'returned'];
        }
        $left = Dates::diff($t, $l['dueDate']);
        if ($left < 0) {
            return ['k' => 'late', 'days' => -$left];
        }
        if ($left === 0) {
            return ['k' => 'today', 'days' => 0];
        }

        return $left <= 3 ? ['k' => 'soon', 'days' => $left] : ['k' => 'ok', 'days' => $left];
    }

    public static function fineOf(array $l, string $t, int $perDay): int
    {
        return $l['returnDate'] !== null ? (int) ($l['fine'] ?? 0) : self::lateDays($l, $t) * $perDay;
    }
    public static function resActive(array $r): bool
    {
        return in_array($r['status'], self::RESERVATION_ACTIVE, true);
    }
    public static function resState(array $r, string $t): array
    {
        if ($r['status'] === 'siap') {
            $hold = $r['holdUntil'] ?? '';

            return $hold >= $t ? ['k' => 'ready', 'days' => Dates::diff($t, $hold)] : ['k' => 'expired'];
        }
        if ($r['status'] === 'menunggu') {
            return ['k' => 'wait'];
        }

        return ['k' => $r['status'] === 'diambil' ? 'done' : 'cancel'];
    }

    public static function byCreated(array $a, array $z): int
    {
        return strcmp($a['createdAt'] ?? '', $z['createdAt'] ?? '');
    }
    public static function bookTitle(Index $ix, string $id): string
    {
        return $ix->bookById[$id]['title'] ?? '(buku dihapus)';
    }

    public static function memberName(Index $ix, string $id): string
    {
        return $ix->memberById[$id]['name'] ?? '(anggota dihapus)';
    }

    public static function bookFree(Index $ix, array $b): int
    {
        return max(0, (int) ($b['copies'] ?: 0) - count($ix->activeByBook[$b['id']] ?? []));
    }

    public static function readyOf(Index $ix, array $b): array
    {
        return array_values(array_filter($ix->resByBook[$b['id']] ?? [], fn ($r) => self::resState($r, $ix->t)['k'] === 'ready'));
    }

    public static function queueOf(Index $ix, string $bookId): array
    {
        $q = array_values(array_filter($ix->resByBook[$bookId] ?? [], fn ($r) => $r['status'] === 'menunggu'));
        usort($q, self::byCreated(...));

        return $q;
    }
    public static function spareFor(Index $ix, array $b): int
    {
        return max(0, self::bookFree($ix, $b) - count(self::readyOf($ix, $b)));
    }

    public static function heldCount(Index $ix, array $b): int
    {
        return min(self::bookFree($ix, $b), count(self::readyOf($ix, $b)) + min(self::spareFor($ix, $b), count(self::queueOf($ix, $b['id']))));
    }

    public static function bookAvail(Index $ix, array $b): int
    {
        return max(0, self::bookFree($ix, $b) - self::heldCount($ix, $b));
    }

    public static function earliestDue(Index $ix, array $b): ?string
    {
        $a = $ix->activeByBook[$b['id']] ?? [];
        if (! $a) {
            return null;
        }
        $dues = array_map(fn ($l) => $l['dueDate'], $a);
        sort($dues, SORT_STRING);

        return $dues[0];
    }

    public static function ownsHold(Index $ix, array $m, array $b): ?array
    {
        $mine = null;
        foreach ($ix->resByBook[$b['id']] ?? [] as $r) {
            if ($r['memberId'] === $m['id'] && self::resActive($r)) {
                $mine = $r;
                break;
            }
        }
        if (! $mine) {
            return null;
        }
        $k = self::resState($mine, $ix->t)['k'];
        if ($k === 'ready') {
            return $mine;
        }
        if ($k === 'wait') {
            $pos = array_search($mine['id'], array_column(self::queueOf($ix, $b['id']), 'id'), true);
            if ($pos !== false && $pos < self::spareFor($ix, $b)) {
                return $mine;
            }
        }

        return null;
    }

    public static function standing(Index $ix, array $m): array
    {
        $c = $ix->settings;
        $t = $ix->t;
        $act = $ix->activeByMember[$m['id']] ?? [];
        $late = array_values(array_filter($act, fn ($l) => $l['dueDate'] < $t));
        $unpaid = array_values(array_filter($ix->allByMember[$m['id']] ?? [], fn ($l) => $l['returnDate'] !== null && $l['fine'] > 0 && ! $l['finePaid']));
        $unpaidSum = array_sum(array_map(fn ($l) => $l['fine'], $unpaid));
        $running = array_sum(array_map(fn ($l) => self::fineOf($l, $t, $c['finePerDay']), $late));
        $slots = $c['maxLoans'] - count($act);
        $block = null;
        if (! $m['active']) {
            $block = ['k' => 'inactive', 'text' => 'Keanggotaan nonaktif'];
        } elseif ($late) {
            $block = ['k' => 'late', 'text' => count($late).' buku terlambat dikembalikan'];
        } elseif ($unpaid) {
            $block = ['k' => 'fine', 'text' => 'Denda '.self::rp($unpaidSum).' belum dibayar'];
        } elseif ($slots <= 0) {
            $block = ['k' => 'limit', 'text' => 'Batas '.$c['maxLoans'].' buku sudah tercapai'];
        }

        return compact('act', 'late', 'unpaid', 'unpaidSum', 'running', 'slots', 'block');
    }

    public static function evaluateLoan(Index $ix, ?array $m, ?array $b, ?string $due): array
    {
        $t = $ix->t;
        $c = $ix->settings;
        $rows = [];
        $ok = true;
        if (! $m) {
            $rows[] = ['k' => 'idle', 'text' => 'Pilih anggota untuk memeriksa statusnya.'];
            $ok = false;
        } else {
            $st = self::standing($ix, $m);
            if ($st['block']) {
                $rows[] = ['k' => 'crit', 'text' => $m['name'].': '.$st['block']['text'].'.'];
                $ok = false;
            } else {
                $rows[] = ['k' => 'good', 'text' => $m['name'].' boleh meminjam. '.count($st['act']).' dari '.$c['maxLoans'].' buku sedang dipinjam.'];
            }
            if ($b && array_filter($st['act'], fn ($l) => $l['bookId'] === $b['id'])) {
                $rows[] = ['k' => 'crit', 'text' => 'Anggota ini sedang meminjam judul yang sama.'];
                $ok = false;
            }
        }
        if (! $b) {
            $rows[] = ['k' => 'idle', 'text' => 'Pilih buku untuk memeriksa ketersediaannya.'];
            $ok = false;
        } else {
            $av = self::bookAvail($ix, $b);
            $own = $m ? self::ownsHold($ix, $m, $b) : null;
            if (self::bookFree($ix, $b) <= 0) {
                $e = self::earliestDue($ix, $b);
                $tail = $e ? ($e < $t ? '. Sudah lewat jatuh tempo, belum kembali.' : '. Perkiraan kembali '.self::dShort($e).'.') : '.';
                $rows[] = ['k' => 'crit', 'text' => 'Semua '.$b['copies'].' eksemplar sedang dipinjam'.$tail];
                $ok = false;
            } elseif ($own) {
                $rows[] = ['k' => 'good', 'text' => 'Pesanan '.($m['name'] ?? '').' siap diambil. Eksemplar ini ditahan untuk anggota tersebut.'];
            } elseif ($av > 0) {
                $rows[] = ['k' => 'good', 'text' => 'Tersedia '.$av.' dari '.$b['copies'].' eksemplar'.($b['shelf'] ? ', rak '.$b['shelf'] : '').'.'];
            } else {
                $rows[] = ['k' => 'crit', 'text' => 'Eksemplar yang kosong ditahan untuk anggota yang memesan lebih dulu.'];
                $ok = false;
            }
        }
        if (! $due || $due <= $t) {
            $rows[] = ['k' => 'crit', 'text' => 'Tanggal jatuh tempo harus setelah hari ini.'];
            $ok = false;
        } elseif ($due > Dates::addDays($t, 365)) {
            $rows[] = ['k' => 'crit', 'text' => 'Tanggal jatuh tempo terlalu jauh (paling lama 365 hari).'];
            $ok = false;
        }

        return ['ok' => $ok, 'rows' => $rows];
    }

    public static function canRenew(Index $ix, array $loan): array
    {
        $c = $ix->settings;
        $t = $ix->t;
        if ($loan['returnDate'] !== null) {
            return ['ok' => false, 'why' => 'Buku ini sudah dikembalikan.'];
        }
        if ($loan['dueDate'] < $t) {
            return ['ok' => false, 'why' => 'Buku terlambat, kembalikan dulu.'];
        }
        if (($loan['renewals'] ?: 0) >= $c['maxRenew']) {
            return ['ok' => false, 'why' => 'Batas '.$c['maxRenew'].' kali perpanjangan tercapai.'];
        }
        foreach ($ix->resByBook[$loan['bookId']] ?? [] as $r) {
            if (self::resActive($r) && $r['memberId'] !== $loan['memberId']) {
                return ['ok' => false, 'why' => 'Buku ini dipesan anggota lain.'];
            }
        }

        return ['ok' => true, 'why' => ''];
    }

    public static function canReserve(Index $ix, ?array $m, array $b): array
    {
        if (! $m) {
            return ['ok' => false, 'why' => 'Pilih anggota.'];
        }
        if (! $m['active']) {
            return ['ok' => false, 'why' => 'Keanggotaan nonaktif.'];
        }
        $blk = self::standing($ix, $m)['block'];
        if ($blk && in_array($blk['k'], ['late', 'fine'], true)) {
            return ['ok' => false, 'why' => $blk['text'].'.'];
        }
        foreach ($ix->activeByMember[$m['id']] ?? [] as $l) {
            if ($l['bookId'] === $b['id']) {
                return ['ok' => false, 'why' => 'Anggota sedang meminjam judul ini.'];
            }
        }
        $mine = array_values(array_filter($ix->resByMember[$m['id']] ?? [], self::resActive(...)));
        foreach ($mine as $r) {
            if ($r['bookId'] === $b['id']) {
                return ['ok' => false, 'why' => 'Anggota sudah memesan judul ini.'];
            }
        }
        if (count($mine) >= $ix->settings['maxReserve']) {
            return ['ok' => false, 'why' => 'Batas '.$ix->settings['maxReserve'].' pesanan aktif sudah tercapai.'];
        }
        if (self::bookAvail($ix, $b) > 0) {
            return ['ok' => false, 'why' => 'Buku masih tersedia. Langsung pinjamkan saja.'];
        }

        return ['ok' => true, 'why' => ''];
    }

    
    public static function planPromotions(Index $ix, array $b, ?string $exceptLoanId, string $nowIso): array
    {
        $list = $ix->resByBook[$b['id']] ?? [];
        $act = count(array_filter($ix->activeByBook[$b['id']] ?? [], fn ($l) => $l['id'] !== $exceptLoanId));
        $ready = count(array_filter($list, fn ($r) => self::resState($r, $ix->t)['k'] === 'ready'));
        $room = max(0, (int) ($b['copies'] ?: 0) - $act - $ready);
        $waiting = array_values(array_filter($list, fn ($r) => $r['status'] === 'menunggu'));
        usort($waiting, self::byCreated(...));

        return array_map(fn ($r) => [...$r, 'status' => 'siap', 'readyAt' => $nowIso, 'holdUntil' => Dates::addDays($ix->t, $ix->settings['holdDays']), 'promotedByLoan' => $exceptLoanId], array_slice($waiting, 0, $room));
    }
}
