<?php

declare(strict_types=1);

namespace App\Domain;

final class Index
{
    public array $bookById = [];
    public array $memberById = [];
    public array $loanById = [];
    public array $resById = [];
    public array $active = [];
    public array $activeByBook = [];
    public array $activeByMember = [];
    public array $allByMember = [];
    public array $allByBook = [];
    public array $resByBook = [];
    public array $resByMember = [];

    public function __construct(public readonly string $t, public readonly array $settings, public readonly array $books, public readonly array $members, public readonly array $loans, public readonly array $reservations)
    {
        foreach ($books as $b) {
            $this->bookById[$b['id']] = $b;
        }
        foreach ($members as $m) {
            $this->memberById[$m['id']] = $m;
        }
        foreach ($loans as $l) {
            $this->loanById[$l['id']] = $l;
            $this->allByMember[$l['memberId']][] = $l;
            $this->allByBook[$l['bookId']][] = $l;
            if ($l['returnDate'] === null) {
                $this->active[] = $l;
                $this->activeByBook[$l['bookId']][] = $l;
                $this->activeByMember[$l['memberId']][] = $l;
            }
        }
        foreach ($reservations as $r) {
            $this->resById[$r['id']] = $r;
            $this->resByBook[$r['bookId']][] = $r;
            $this->resByMember[$r['memberId']][] = $r;
        }
    }

    public static function build(array $s, string $t): self
    {
        return new self($t, $s['settings'], $s['books'], $s['members'], $s['loans'], $s['reservations']);
    }
}
