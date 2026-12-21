<?php

declare(strict_types=1);

namespace App\Library;

use App\Support\Clock;
use App\Support\Db;
use App\Domain\Dates;
use App\Domain\Index;

final class Repository
{
    private const BOOK = ['id' => 'id', 'title' => 'title', 'author' => 'author', 'category' => 'category', 'publisher' => 'publisher', 'year' => 'year', 'copies' => 'copies', 'shelf' => 'shelf'];

    private const MEMBER = ['id' => 'id', 'name' => 'name', 'type' => 'type', 'phone' => 'phone', 'joined' => 'joined', 'active' => 'active'];

    private const LOAN = ['id' => 'id', 'bookId' => 'book_id', 'memberId' => 'member_id', 'loanDate' => 'loan_date', 'dueDate' => 'due_date', 'returnDate' => 'return_date', 'renewals' => 'renewals', 'fine' => 'fine', 'finePaid' => 'fine_paid', 'at' => 'logged_at', 'returnedAt' => 'returned_at'];

    private const RES = ['id' => 'id', 'bookId' => 'book_id', 'memberId' => 'member_id', 'status' => 'status', 'createdAt' => 'placed_at', 'readyAt' => 'ready_at', 'holdUntil' => 'hold_until', 'takenAt' => 'taken_at', 'promotedByLoan' => 'promoted_by_loan', 'prevStatus' => 'prev_status', 'canceledAt' => 'canceled_at'];

    private const SETTINGS = ['name' => 'name', 'loanDays' => 'loan_days', 'finePerDay' => 'fine_per_day', 'maxLoans' => 'max_loans', 'maxRenew' => 'max_renew', 'holdDays' => 'hold_days', 'maxReserve' => 'max_reserve', 'timezone' => 'timezone'];

    private const BOOLS = ['active', 'finePaid'];

    private const INTS = ['year', 'copies', 'renewals', 'fine', 'loanDays', 'finePerDay', 'maxLoans', 'maxRenew', 'holdDays', 'maxReserve'];

    private ?array $settings = null;

    public function __construct(private Db $db, private Clock $clock)
    {
    }

    private static function fromRow(array $row, array $map): array
    {
        $o = [];
        foreach ($map as $api => $col) {
            $v = $row[$col] ?? null;
            if (in_array($api, self::BOOLS, true)) {
                $v = (bool) $v;
            } elseif ($v !== null && in_array($api, self::INTS, true)) {
                $v = (int) $v;
            }
            $o[$api] = $v;
        }

        return $o;
    }

    private static function toRow(array $a, array $map): array
    {
        $r = [];
        foreach ($map as $api => $col) {
            $v = $a[$api] ?? null;
            $r[$col] = in_array($api, self::BOOLS, true) ? (int) (bool) $v : $v;
        }

        return $r;
    }

    public static function book(array $row): array
    {
        return self::fromRow($row, self::BOOK);
    }

    public static function member(array $row): array
    {
        return self::fromRow($row, self::MEMBER);
    }

    public static function loan(array $row): array
    {
        return self::fromRow($row, self::LOAN);
    }

    public static function reservation(array $row): array
    {
        return self::fromRow($row, self::RES);
    }

    public static function bookRow(array $a): array
    {
        return self::toRow($a, self::BOOK);
    }

    public static function memberRow(array $a): array
    {
        return self::toRow($a, self::MEMBER);
    }

    public static function loanRow(array $a): array
    {
        return self::toRow($a, self::LOAN);
    }

    public static function reservationRow(array $a): array
    {
        return self::toRow($a, self::RES);
    }

    public static function settingsRow(array $a): array
    {
        return self::toRow($a, self::SETTINGS);
    }

    public function settings(): array
    {
        return $this->settings ??= self::fromRow($this->db->one('SELECT * FROM settings WHERE id = 1') ?? [], self::SETTINGS);
    }

    public function forgetSettings(): void
    {
        $this->settings = null;
    }

    public function lateCount(): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM loans WHERE return_date IS NULL AND due_date < ?', [$this->today()]);
    }

    public function today(): string
    {
        return Dates::todayIn($this->settings()['timezone'], $this->clock->now());
    }

    public function index(): Index
    {
        return new Index(
            $this->today(),
            $this->settings(),
            array_map(self::book(...), $this->db->all('SELECT * FROM books ORDER BY LENGTH(id), id')),
            array_map(self::member(...), $this->db->all('SELECT * FROM members ORDER BY LENGTH(id), id')),
            array_map(self::loan(...), $this->db->all('SELECT * FROM loans WHERE return_date IS NULL OR (fine > 0 AND fine_paid = 0) ORDER BY id')),
            array_map(self::reservation(...), $this->db->all("SELECT * FROM reservations WHERE status IN ('menunggu', 'siap') ORDER BY id")),
        );
    }

    private static function like(string $q): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
    }

    public function history(string $q, int $limit, int $offset): array
    {
        $join = 'FROM loans l LEFT JOIN books b ON b.id = l.book_id LEFT JOIN members m ON m.id = l.member_id WHERE l.return_date IS NOT NULL';
        $p = [];
        if ($q !== '') {
            $join .= " AND (l.book_id LIKE :q1 ESCAPE '!' OR l.member_id LIKE :q2 ESCAPE '!' OR b.title LIKE :q3 ESCAPE '!' OR m.name LIKE :q4 ESCAPE '!')";
            $p += ['q1' => self::like($q), 'q2' => self::like($q), 'q3' => self::like($q), 'q4' => self::like($q)];
        }
        $total = (int) $this->db->value('SELECT COUNT(*) '.$join, $p);
        $rows = $this->db->all('SELECT l.* '.$join.' ORDER BY COALESCE(l.returned_at, l.return_date) DESC, l.id DESC LIMIT :lim OFFSET :off', $p + ['lim' => $limit, 'off' => $offset]);

        return ['rows' => array_map(self::loan(...), $rows), 'total' => $total];
    }

    public function memberHistory(string $memberId, int $limit): array
    {
        return array_map(self::loan(...), $this->db->all('SELECT * FROM loans WHERE member_id = ? AND return_date IS NOT NULL ORDER BY COALESCE(returned_at, return_date) DESC, id DESC LIMIT ?', [$memberId, $limit]));
    }

    public function bookLoanTotal(string $bookId): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM loans WHERE book_id = ?', [$bookId]);
    }

    public function perDay(string $today, int $days = 14): array
    {
        $from = Dates::addDays($today, -($days - 1));
        $out = $this->db->all('SELECT loan_date AS d, COUNT(*) AS c FROM loans WHERE loan_date >= ? GROUP BY loan_date', [$from]);
        $in = $this->db->all('SELECT return_date AS d, COUNT(*) AS c FROM loans WHERE return_date >= ? GROUP BY return_date', [$from]);
        $o = array_column($out, 'c', 'd');
        $i = array_column($in, 'c', 'd');
        $list = [];
        for ($k = $days - 1; $k >= 0; $k--) {
            $d = Dates::addDays($today, -$k);
            $list[] = ['date' => $d, 'n' => (int) ($o[$d] ?? 0), 'r' => (int) ($i[$d] ?? 0)];
        }

        return $list;
    }

    public function topBookCounts(int $limit = 50): array
    {
        return array_map('intval', array_column($this->db->all('SELECT book_id, COUNT(*) AS n FROM loans GROUP BY book_id ORDER BY n DESC, book_id LIMIT ?', [$limit]), 'n', 'book_id'));
    }

    public function activity(int $limit = 8): array
    {
        $events = [];
        foreach ($this->db->all('SELECT member_id, book_id, logged_at FROM loans ORDER BY logged_at DESC LIMIT ?', [$limit]) as $r) {
            $events[] = ['at' => $r['logged_at'], 'kind' => 'out', 'memberId' => $r['member_id'], 'bookId' => $r['book_id']];
        }
        foreach ($this->db->all('SELECT member_id, book_id, return_date, returned_at FROM loans WHERE return_date IS NOT NULL ORDER BY COALESCE(returned_at, return_date) DESC LIMIT ?', [$limit]) as $r) {
            $events[] = ['at' => $r['returned_at'] ?? $r['return_date'].'T09:00:00', 'kind' => 'in', 'memberId' => $r['member_id'], 'bookId' => $r['book_id']];
        }
        usort($events, static fn ($a, $z) => strcmp($z['at'], $a['at']));

        return array_slice($events, 0, $limit);
    }

    public function reservationById(string $id): ?array
    {
        $row = $this->db->one('SELECT * FROM reservations WHERE id = ?', [$id]);

        return $row ? self::reservation($row) : null;
    }

    public function loanById(string $id): ?array
    {
        $row = $this->db->one('SELECT * FROM loans WHERE id = ?', [$id]);

        return $row ? self::loan($row) : null;
    }
}
