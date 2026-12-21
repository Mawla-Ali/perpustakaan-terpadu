<?php

declare(strict_types=1);

namespace App\Library;

use App\Support\Audit;
use App\Support\Clock;
use App\Support\Db;
use App\Support\HttpError;
use App\Domain\Dates;
use App\Domain\Index;
use App\Domain\Rules;

final class Circulation
{
    public function __construct(private Db $db, private Repository $repo, private Audit $audit, private Clock $clock)
    {
    }

    private function nowIso(): string
    {
        return Dates::iso($this->clock->now());
    }

    private function nextCode(string $counter, string $prefix, int $width, array $taken): string
    {
        do {
            $this->db->run('UPDATE counters SET last_no = last_no + 1 WHERE name = ?', [$counter]);
            $id = $prefix.'-'.str_pad((string) (int) $this->db->value('SELECT last_no FROM counters WHERE name = ?', [$counter]), $width, '0', STR_PAD_LEFT);
        } while (isset($taken[$id]));

        return $id;
    }

    private function loanOrFail(Index $ix, string $id): array
    {
        return $ix->loanById[$id] ?? $this->repo->loanById($id) ?? throw HttpError::notFound('Peminjaman');
    }

    public function createBook(array $in): string
    {
        return $this->db->tx(function () use ($in): string {
            $id = $this->nextCode('book', 'BK', 4, $this->repo->index()->bookById);
            $this->db->insert('books', Repository::bookRow(['id' => $id] + $in));

            return $id;
        });
    }

    public function updateBook(string $id, array $in): void
    {
        $this->db->tx(function () use ($id, $in): void {
            $ix = $this->repo->index();
            $b = $ix->bookById[$id] ?? throw HttpError::notFound('Buku');
            $out = count($ix->activeByBook[$id] ?? []);
            if ($in['copies'] < $out) {
                throw new HttpError(422, "Eksemplar tidak boleh kurang dari $out yang sedang dipinjam.");
            }
            $row = Repository::bookRow([...$b, ...$in, 'id' => $id]);
            unset($row['id']);
            $this->db->update('books', 'id', $id, $row);
        });
    }

    public function deleteBook(string $id): void
    {
        $this->db->tx(function () use ($id): void {
            $ix = $this->repo->index();
            if (! isset($ix->bookById[$id])) {
                throw HttpError::notFound('Buku');
            }
            if (! empty($ix->activeByBook[$id])) {
                throw HttpError::conflict('Buku masih dipinjam. Tunggu sampai dikembalikan.');
            }
            if ($this->db->value('SELECT 1 FROM loans WHERE book_id = ?', [$id])) {
                throw HttpError::conflict('Buku ini sudah punya riwayat peminjaman, jadi tidak bisa dihapus agar riwayatnya tetap utuh.');
            }
            $this->db->run('DELETE FROM reservations WHERE book_id = ?', [$id]);
            $this->db->run('DELETE FROM books WHERE id = ?', [$id]);
            $this->audit->log('buku.hapus', ['buku' => $id]);
        });
    }

    private function applyMember(array $m, array $in, string $today): array
    {
        if (isset($in['joined'])) {
            if ($in['joined'] > $today) {
                throw new HttpError(422, 'Tanggal bergabung tidak boleh di masa depan.');
            }
            $m['joined'] = $in['joined'];
        }
        foreach (['name', 'type', 'phone', 'active'] as $k) {
            $m[$k] = $in[$k];
        }
        return $m;
    }

    public function createMember(array $in): string
    {
        return $this->db->tx(function () use ($in): string {
            $ix = $this->repo->index();
            $id = $this->nextCode('member', 'AGT', 4, $ix->memberById);
            $m = $this->applyMember(['id' => $id, 'joined' => $ix->t], $in, $ix->t);
            $this->db->insert('members', Repository::memberRow($m));

            return $id;
        });
    }

    public function updateMember(string $id, array $in): void
    {
        $this->db->tx(function () use ($id, $in): void {
            $ix = $this->repo->index();
            $m = $this->applyMember($ix->memberById[$id] ?? throw HttpError::notFound('Anggota'), $in, $ix->t);
            $row = Repository::memberRow($m);
            unset($row['id']);
            $this->db->update('members', 'id', $id, $row);
        });
    }

    public function setMemberActive(string $id, bool $active): void
    {
        $this->db->tx(function () use ($id, $active): void {
            if ($this->db->update('members', 'id', $id, ['active' => (int) $active]) === 0) {
                throw HttpError::notFound('Anggota');
            }
        });
    }

    public function deleteMember(string $id): void
    {
        $this->db->tx(function () use ($id): void {
            $ix = $this->repo->index();
            if (! isset($ix->memberById[$id])) {
                throw HttpError::notFound('Anggota');
            }
            if (! empty($ix->activeByMember[$id])) {
                throw HttpError::conflict('Anggota masih meminjam buku. Selesaikan pengembaliannya dulu.');
            }
            if ($this->db->value('SELECT 1 FROM loans WHERE member_id = ?', [$id])) {
                throw HttpError::conflict('Anggota ini sudah punya riwayat peminjaman, jadi tidak bisa dihapus. Nonaktifkan saja lewat Ubah anggota (hapus centang Aktif).');
            }
            $this->db->run('DELETE FROM reservations WHERE member_id = ?', [$id]);
            $this->db->run('DELETE FROM members WHERE id = ?', [$id]);
            $this->audit->log('anggota.hapus', ['anggota' => $id]);
        });
    }

    public function createLoan(string $memberId, string $bookId, string $dueDate): string
    {
        return $this->db->tx(function () use ($memberId, $bookId, $dueDate): string {
            $ix = $this->repo->index();
            $m = $ix->memberById[$memberId] ?? throw HttpError::notFound('Anggota');
            $b = $ix->bookById[$bookId] ?? throw HttpError::notFound('Buku');
            $check = Rules::evaluateLoan($ix, $m, $b, $dueDate);
            if (! $check['ok']) {
                $why = array_map(static fn ($r) => $r['text'], array_filter($check['rows'], static fn ($r) => $r['k'] === 'crit'));
                throw new HttpError(422, implode(' ', $why) ?: 'Peminjaman ditolak.');
            }
            $now = $this->nowIso();
            $this->db->run("UPDATE reservations SET status = 'diambil', taken_at = ? WHERE member_id = ? AND book_id = ? AND status IN ('menunggu', 'siap')", [$now, $memberId, $bookId]);
            $id = $this->nextCode('loan', 'L', 8, []);
            $this->db->insert('loans', Repository::loanRow(['id' => $id, 'bookId' => $bookId, 'memberId' => $memberId, 'loanDate' => $ix->t, 'dueDate' => $dueDate,
                'returnDate' => null, 'renewals' => 0, 'fine' => 0, 'finePaid' => true, 'at' => $now]));

            return $id;
        });
    }

    public function returnLoan(string $id, bool $finePaid): array
    {
        return $this->db->tx(function () use ($id, $finePaid): array {
            $ix = $this->repo->index();
            $loan = $this->loanOrFail($ix, $id);
            if ($loan['returnDate'] !== null) {
                throw HttpError::conflict('Buku ini sudah dikembalikan.');
            }
            $fine = Rules::lateDays($loan, $ix->t) * $ix->settings['finePerDay'];
            $this->db->update('loans', 'id', $id, ['return_date' => $ix->t, 'returned_at' => $this->nowIso(), 'fine' => $fine, 'fine_paid' => (int) ($fine === 0 ? true : $finePaid)]);
            $fresh = $this->repo->index();
            $book = $fresh->bookById[$loan['bookId']] ?? null;
            $promoted = $book ? Rules::planPromotions($fresh, $book, $id, $this->nowIso()) : [];
            foreach ($promoted as $p) {
                $row = Repository::reservationRow($p);
                unset($row['id']);
                $this->db->update('reservations', 'id', $p['id'], $row);
            }

            return ['fine' => $fine, 'promoted' => count($promoted)];
        });
    }

    public function undoReturn(string $id): void
    {
        $this->db->tx(function () use ($id): void {
            $ix = $this->repo->index();
            $loan = $this->loanOrFail($ix, $id);
            if ($loan['returnDate'] === null) {
                throw HttpError::conflict('Buku ini belum dikembalikan.');
            }
            if ($loan['returnDate'] !== $ix->t) {
                throw HttpError::conflict('Pengembalian hari sebelumnya tidak bisa dibatalkan.');
            }
            $book = $ix->bookById[$loan['bookId']] ?? null;
            if ($book && count($ix->activeByBook[$book['id']] ?? []) >= $book['copies']) {
                throw HttpError::conflict('Eksemplar ini sudah dipinjam orang lain, pengembalian tidak bisa dibatalkan.');
            }
            $this->db->update('loans', 'id', $id, ['return_date' => null, 'returned_at' => null, 'fine' => 0, 'fine_paid' => 1]);
            $this->db->run("UPDATE reservations SET status = 'menunggu', ready_at = NULL, hold_until = NULL, promoted_by_loan = NULL WHERE promoted_by_loan = ? AND status = 'siap'", [$id]);
            $this->audit->log('pengembalian.urungkan', ['pinjam' => $id]);
        });
    }

    public function renewLoan(string $id): void
    {
        $this->db->tx(function () use ($id): void {
            $ix = $this->repo->index();
            $loan = $this->loanOrFail($ix, $id);
            $ok = Rules::canRenew($ix, $loan);
            if (! $ok['ok']) {
                throw HttpError::conflict($ok['why']);
            }
            $this->db->update('loans', 'id', $id, ['due_date' => Dates::addDays($loan['dueDate'], $ix->settings['loanDays']), 'renewals' => $loan['renewals'] + 1]);
        });
    }

    public function payFine(string $id): void
    {
        $this->db->tx(function () use ($id): void {
            $loan = $this->loanOrFail($this->repo->index(), $id);
            if ($loan['returnDate'] === null || $loan['fine'] <= 0 || $loan['finePaid']) {
                throw HttpError::conflict('Tidak ada denda yang belum dibayar pada peminjaman ini.');
            }
            $this->db->update('loans', 'id', $id, ['fine_paid' => 1]);
            $this->audit->log('denda.lunas', ['pinjam' => $id, 'jumlah' => $loan['fine']]);
        });
    }

    public function createReservation(string $memberId, string $bookId): void
    {
        $this->db->tx(function () use ($memberId, $bookId): void {
            $ix = $this->repo->index();
            $m = $ix->memberById[$memberId] ?? throw HttpError::notFound('Anggota');
            $b = $ix->bookById[$bookId] ?? throw HttpError::notFound('Buku');
            $v = Rules::canReserve($ix, $m, $b);
            if (! $v['ok']) {
                throw new HttpError(422, $v['why']);
            }
            $this->db->insert('reservations', Repository::reservationRow(['id' => $this->nextCode('reservation', 'R', 8, []), 'bookId' => $bookId, 'memberId' => $memberId, 'status' => 'menunggu', 'createdAt' => $this->nowIso()]));
        });
    }

    public function readyReservation(string $id): void
    {
        $this->db->tx(function () use ($id): void {
            $ix = $this->repo->index();
            $r = $ix->resById[$id] ?? throw HttpError::notFound('Pesanan');
            if ($r['status'] !== 'menunggu') {
                throw HttpError::conflict('Pesanan ini tidak sedang menunggu.');
            }
            $m = $ix->memberById[$r['memberId']] ?? null;
            $b = $ix->bookById[$r['bookId']] ?? null;
            if (! $m || ! $b || ! Rules::ownsHold($ix, $m, $b)) {
                throw HttpError::conflict('Belum ada eksemplar kosong untuk pesanan ini.');
            }
            $this->db->update('reservations', 'id', $id, ['status' => 'siap', 'ready_at' => $this->nowIso(), 'hold_until' => Dates::addDays($ix->t, $ix->settings['holdDays'])]);
        });
    }

    public function cancelReservation(string $id, string $status): void
    {
        if (! in_array($status, ['batal', 'kedaluwarsa'], true)) {
            throw new HttpError(400, 'Status tidak dikenal.');
        }
        $this->db->tx(function () use ($id, $status): void {
            $ix = $this->repo->index();
            $r = $ix->resById[$id] ?? throw HttpError::notFound('Pesanan');
            if ($status === 'kedaluwarsa' && Rules::resState($r, $ix->t)['k'] !== 'expired') {
                throw HttpError::conflict('Pesanan ini belum lewat batas pengambilan.');
            }
            $this->db->update('reservations', 'id', $id, ['prev_status' => $r['status'], 'status' => $status, 'canceled_at' => $this->nowIso()]);
        });
    }

    public function restoreReservation(string $id): void
    {
        $this->db->tx(function () use ($id): void {
            $ix = $this->repo->index();
            $r = $ix->resById[$id] ?? $this->repo->reservationById($id) ?? throw HttpError::notFound('Pesanan');
            if (! in_array($r['status'], ['batal', 'kedaluwarsa'], true) || empty($r['prevStatus'])) {
                throw HttpError::conflict('Pesanan ini tidak bisa dikembalikan.');
            }
            foreach ($ix->resByMember[$r['memberId']] ?? [] as $q) {
                if ($q['id'] !== $r['id'] && $q['bookId'] === $r['bookId'] && Rules::resActive($q)) {
                    throw HttpError::conflict('Anggota sudah punya pesanan aktif untuk buku ini.');
                }
            }
            $this->db->update('reservations', 'id', $id, ['status' => $r['prevStatus'], 'prev_status' => null, 'canceled_at' => null]);
        });
    }

    public function updateSettings(array $in): void
    {
        $this->db->tx(function () use ($in): void {
            $this->db->update('settings', 'id', 1, Repository::settingsRow($in));
            $this->repo->forgetSettings();
            $this->audit->log('pengaturan.ubah');
        });
    }
}
