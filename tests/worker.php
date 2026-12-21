<?php

declare(strict_types=1);

use App\Domain\Dates;
use App\Library\Circulation;
use App\Library\Repository;
use App\Support\HttpError;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$circ = $app->make(Circulation::class);
$due = static fn (): string => Dates::addDays($app->make(Repository::class)->today(), 7);

try {
    switch ($argv[1]) {
        case 'setup':
            $app->make(Kernel::class)->call('migrate', ['--force' => true]);
            [$members, $books, $copies] = [(int) $argv[2], (int) $argv[3], (int) $argv[4]];
            for ($i = 1; $i <= $members; $i++) {
                $circ->createMember(['name' => "Anggota $i", 'type' => 'Dewasa', 'phone' => '', 'active' => true]);
            }
            for ($i = 1; $i <= $books; $i++) {
                $circ->createBook(['title' => "Buku $i", 'author' => '', 'category' => '000', 'publisher' => '', 'year' => null, 'copies' => $copies, 'shelf' => '']);
            }
            echo 'OK';
            break;
        case 'prefill':
            $circ->createLoan($argv[2], $argv[3], $due());
            echo 'OK';
            break;
        case 'loan':
            $circ->createLoan($argv[2], $argv[3], $due());
            echo 'OK';
            break;
    }
} catch (HttpError $e) {
    echo 'TOLAK:'.$e->status;
} catch (Throwable $e) {
    echo 'GALAT:'.$e->getMessage();
}
