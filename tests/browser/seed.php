<?php

declare(strict_types=1);

use App\Library\Repository;
use App\Support\Db;
use Tests\Support\Sample;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$repo = $app->make(Repository::class);
$db = $app->make(Db::class);
$s = Sample::make($repo->today());
foreach (['books' => 'bookRow', 'members' => 'memberRow', 'loans' => 'loanRow', 'reservations' => 'reservationRow'] as $set => $row) {
    foreach ($s[$set] as $r) {
        $db->insert($set, Repository::$row($r));
    }
}
$db->run("UPDATE counters SET last_no = ? WHERE name = 'book'", [count($s['books'])]);
$db->run("UPDATE counters SET last_no = ? WHERE name = 'member'", [count($s['members'])]);
echo sprintf("Data contoh uji: %d buku, %d anggota, %d peminjaman, %d pesanan\n", count($s['books']), count($s['members']), count($s['loans']), count($s['reservations']));
