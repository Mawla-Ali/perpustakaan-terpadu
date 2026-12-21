<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Library\Circulation;
use App\Library\Repository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ReservationController extends Controller
{
    public function __construct(private Repository $repo, private Circulation $circ)
    {
    }

    public function create(Request $r): RedirectResponse
    {
        $bookId = strtoupper(trim($this->field($r, 'book') ?? ''));
        $fallback = '/buku/'.rawurlencode($bookId);
        $memberId = strtoupper(trim($this->field($r, 'member') ?? ''));
        if (! isset($this->repo->index()->memberById[$memberId])) {
            return $this->go($this->back($r, $fallback), 'crit', 'Pilih anggota dulu.');
        }

        return $this->attempt($r, $fallback, fn () => $this->circ->createReservation($memberId, $bookId), 'Pesanan dicatat.');
    }

    public function ready(Request $r, string $id): RedirectResponse
    {
        return $this->attempt($r, '/peminjaman?tab=pesanan', fn () => $this->circ->readyReservation($id), 'Pesanan siap diambil.');
    }

    public function cancel(Request $r, string $id): RedirectResponse
    {
        return $this->attempt($r, '/peminjaman?tab=pesanan', fn () => $this->circ->cancelReservation($id, 'batal'), 'Pesanan dibatalkan.');
    }

    public function close(Request $r, string $id): RedirectResponse
    {
        return $this->attempt($r, '/peminjaman?tab=pesanan', fn () => $this->circ->cancelReservation($id, 'kedaluwarsa'), 'Pesanan ditutup.');
    }

    public function restore(Request $r, string $id): RedirectResponse
    {
        return $this->attempt($r, '/peminjaman?tab=pesanan', fn () => $this->circ->restoreReservation($id), 'Pesanan dipulihkan.');
    }
}
