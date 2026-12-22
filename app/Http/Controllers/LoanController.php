<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Dates;
use App\Domain\Fmt;
use App\Domain\Index;
use App\Domain\Rules;
use App\Library\Circulation;
use App\Library\Repository;
use App\Support\HttpError;
use App\Support\Prefs;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

final class LoanController extends Controller
{
    private const TABS = ['aktif' => 'Dipinjam', 'terlambat' => 'Terlambat', 'pesanan' => 'Pesanan', 'riwayat' => 'Riwayat'];

    public function __construct(private Repository $repo, private Circulation $circ)
    {
    }

    private function formOf(Request $r, Index $ix): array
    {
        $member = $ix->memberById[strtoupper(trim($this->q($r, 'anggota') ?? ''))] ?? null;
        $book = $ix->bookById[strtoupper(trim($this->q($r, 'buku') ?? ''))] ?? null;
        $dueIn = $this->q($r, 'tempo');
        $due = $dueIn !== null && Dates::isDate($dueIn) ? $dueIn : Dates::addDays($ix->t, $ix->settings['loanDays']);

        return ['member' => $member, 'book' => $book, 'due' => $due, 'check' => Rules::evaluateLoan($ix, $member, $book, $due)];
    }

    public function index(Request $r): Response
    {
        $ix = $this->repo->index();

        return $this->page('loans', ['ix' => $ix, 'form' => $this->formOf($r, $ix)] + $this->listData($r, $ix));
    }

    public function check(Request $r): Response
    {
        $ix = $this->repo->index();

        return response()->view('partials.loan_check', ['form' => $this->formOf($r, $ix)]);
    }

    private function listData(Request $r, Index $ix): array
    {
        $t = $ix->t;
        $tab = $this->q($r, 'tab');
        $tab = is_string($tab) && isset(self::TABS[$tab]) ? $tab : 'aktif';
        $q = mb_substr(trim($this->q($r, 'q') ?? ''), 0, 60);
        $k = mb_strtolower($q);
        $hit = static fn (string ...$s): bool => $k === '' || array_filter($s, static fn ($x) => str_contains(mb_strtolower($x), $k)) !== [];
        $matchLoan = static fn (array $l): bool => $hit($l['bookId'], Rules::bookTitle($ix, $l['bookId']), $l['memberId'], Rules::memberName($ix, $l['memberId']));
        $byDue = static fn (array $a, array $z): int => strcmp($a['dueDate'], $z['dueDate']);

        $late = array_values(array_filter($ix->active, static fn ($l) => $l['dueDate'] < $t));
        $resActive = array_values(array_filter($ix->reservations, Rules::resActive(...)));
        $counts = ['aktif' => count($ix->active), 'terlambat' => count($late), 'pesanan' => count($resActive), 'riwayat' => null];
        $page = max(1, (int) ($this->q($r, 'hal') ?? 1));
        $per = Prefs::perPage($r);

        if ($tab === 'riwayat') {
            $h = $this->repo->history($q, $per, ($page - 1) * $per);
            $pages = max(1, (int) ceil($h['total'] / $per));
            if ($page > $pages) {
                $page = $pages;
                $h = $this->repo->history($q, $per, ($page - 1) * $per);
            }
            $pg = ['items' => $h['rows'], 'page' => $page, 'pages' => $pages, 'total' => $h['total']];
        } elseif ($tab === 'pesanan') {
            $rank = ['ready' => 0, 'expired' => 1, 'wait' => 2];
            $list = array_values(array_filter($resActive, static fn ($x) => $hit($x['bookId'], Rules::bookTitle($ix, $x['bookId']), $x['memberId'], Rules::memberName($ix, $x['memberId']))));
            usort($list, static fn ($a, $z) => ($rank[Rules::resState($a, $t)['k']] ?? 3) <=> ($rank[Rules::resState($z, $t)['k']] ?? 3) ?: Rules::byCreated($a, $z));
            $pg = Ui::paginate($list, $page, $per);
        } else {
            $list = array_values(array_filter($tab === 'terlambat' ? $late : $ix->active, $matchLoan));
            usort($list, $byDue);
            $pg = Ui::paginate($list, $page, $per);
        }

        return ['tab' => $tab, 'tabs' => self::TABS, 'counts' => $counts, 'q' => $q, 'pg' => $pg];
    }

    public function create(Request $r): RedirectResponse
    {
        $input = ['member' => strtoupper(trim($this->field($r, 'anggota') ?? '')), 'book' => strtoupper(trim($this->field($r, 'buku') ?? '')), 'due' => trim($this->field($r, 'tempo') ?? '')];
        $code = ['nullable', 'regex:/^[A-Z0-9][A-Z0-9._-]{0,19}$/'];
        $v = Validator::make($input, ['member' => $code, 'book' => $code, 'due' => ['required', 'date_format:Y-m-d']], [], ['member' => 'Anggota', 'book' => 'Buku', 'due' => 'Jatuh tempo']);
        $retry = href('/peminjaman', ['anggota' => $input['member'], 'buku' => $input['book'], 'tempo' => $input['due']]);
        if ($v->fails() || $input['member'] === '' || $input['book'] === '' || ! Dates::isDate($input['due'])) {
            return $this->go($retry, 'crit', $v->errors()->first() ?: 'Pilih anggota dan buku dulu.');
        }
        try {
            $this->circ->createLoan($input['member'], $input['book'], $input['due']);
        } catch (HttpError $e) {
            if (! in_array($e->status, [404, 422], true)) {
                throw $e;
            }

            return $this->go($retry, 'crit', $e->getMessage());
        }

        return $this->go('/peminjaman', 'ok', 'Peminjaman tercatat. Kembali paling lambat '.Fmt::long($input['due']).'.');
    }

    public function returnForm(Request $r, string $id): Response|RedirectResponse
    {
        $ix = $this->repo->index();
        $loan = $ix->loanById[$id] ?? throw HttpError::notFound('Peminjaman');
        if ($loan['returnDate'] !== null) {
            return $this->go('/peminjaman', 'warn', 'Buku ini sudah dikembalikan.');
        }
        $late = Rules::lateDays($loan, $ix->t);

        return $this->page('loan_return', ['ix' => $ix, 'loan' => $loan, 'late' => $late, 'fine' => $late * $ix->settings['finePerDay'], 'back' => self::safePath($this->q($r, 'kembali'), '/peminjaman')]);
    }

    public function returnDo(Request $r, string $id): RedirectResponse
    {
        $paid = $this->field($r, 'denda') !== 'belum';

        return $this->attempt($r, '/peminjaman', function () use ($id, $paid): string {
            $res = $this->circ->returnLoan($id, $paid);
            $msg = 'Buku sudah dikembalikan.';
            if ($res['fine'] > 0) {
                $msg .= ' Denda '.rp($res['fine']).($paid ? ' lunas.' : ' belum dibayar.');
            }
            if ($res['promoted'] > 0) {
                $msg .= ' '.$res['promoted'].' pesanan sekarang siap diambil.';
            }

            return $msg;
        }, 'Buku sudah dikembalikan.');
    }

    public function undo(Request $r, string $id): RedirectResponse
    {
        return $this->attempt($r, '/peminjaman?tab=riwayat', fn () => $this->circ->undoReturn($id), 'Pengembalian dibatalkan.');
    }

    public function renew(Request $r, string $id): RedirectResponse
    {
        return $this->attempt($r, '/peminjaman', fn () => $this->circ->renewLoan($id), 'Masa pinjam diperpanjang.');
    }

    public function payFine(Request $r, string $id): RedirectResponse
    {
        return $this->attempt($r, '/peminjaman?tab=riwayat', fn () => $this->circ->payFine($id), 'Denda ditandai lunas.');
    }
}
