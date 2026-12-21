<?php

declare(strict_types=1);

use App\Domain\Dates;
use App\Library\Repository;
use Tests\Support\Sample;
use Tests\Support\World;

function mkBook(World $w, string $title = 'Buku', int $copies = 1): string
{
    return $w->app->circulation->createBook(['title' => $title, 'author' => '', 'category' => '000', 'publisher' => '', 'year' => null, 'copies' => $copies, 'shelf' => '']);
}

function mkMember(World $w, string $name = 'Anggota'): string
{
    return $w->app->circulation->createMember(['name' => $name, 'type' => 'Dewasa', 'phone' => '', 'active' => true]);
}

function dueIn(World $w, int $days = 7): string
{
    return Dates::addDays($w->today(), $days);
}

function days(World $w, int $n): void
{
    $w->clock->advance($n * 86400);
}

function seeded(World $w): void
{
    $s = Sample::make($w->today());
    $db = $w->app->db;
    foreach (['books' => 'bookRow', 'members' => 'memberRow', 'loans' => 'loanRow', 'reservations' => 'reservationRow'] as $set => $row) {
        foreach ($s[$set] as $r) {
            $db->insert($set, Repository::$row($r));
        }
    }
    $db->run("UPDATE counters SET last_no = ? WHERE name = 'book'", [count($s['books'])]);
    $db->run("UPDATE counters SET last_no = ? WHERE name = 'member'", [count($s['members'])]);
}
