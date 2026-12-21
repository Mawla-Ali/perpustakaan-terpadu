<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Dates;
use App\Domain\Rules;
use App\Library\Repository;
use App\Support\Db;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

final class DashboardController extends Controller
{
    public function __construct(private Repository $repo, private Db $db)
    {
    }

    public function home(): RedirectResponse
    {
        return redirect('/pemantauan', 303);
    }

    public function index(): Response
    {
        $ix = $this->repo->index();
        $t = $ix->t;
        $loanTotal = (int) $this->db->value('SELECT COUNT(*) FROM loans');
        if (! $ix->books && ! $ix->members && ! $loanTotal) {
            return $this->page('dashboard_empty', []);
        }

        $late = array_values(array_filter($ix->active, static fn ($l) => $l['dueDate'] < $t));
        $dueToday = array_values(array_filter($ix->active, static fn ($l) => $l['dueDate'] === $t));
        $soon = array_values(array_filter($ix->active, static fn ($l) => ($d = Dates::diff($t, $l['dueDate'])) >= 1 && $d <= 3));
        $byDue = static fn (array $a, array $z): int => strcmp($a['dueDate'], $z['dueDate']);
        usort($late, $byDue);
        usort($soon, $byDue);
        $attention = [...$late, ...$dueToday, ...$soon];

        $copies = array_sum(array_column($ix->books, 'copies'));
        $unpaid = array_values(array_filter($ix->loans, static fn ($l) => $l['returnDate'] !== null && $l['fine'] > 0 && ! $l['finePaid']));

        $active = array_values(array_filter($ix->reservations, Rules::resActive(...)));
        $needs = array_values(array_filter($active, static function ($rv) use ($ix, $t): bool {
            $k = Rules::resState($rv, $t)['k'];
            $m = $ix->memberById[$rv['memberId']] ?? null;
            $b = $ix->bookById[$rv['bookId']] ?? null;

            return $k === 'ready' || $k === 'expired' || ($k === 'wait' && $m && $b && Rules::ownsHold($ix, $m, $b));
        }));
        usort($needs, static function ($a, $z) use ($t): int {
            $rank = ['ready' => 0, 'expired' => 1, 'wait' => 2];

            return ($rank[Rules::resState($a, $t)['k']] ?? 3) <=> ($rank[Rules::resState($z, $t)['k']] ?? 3) ?: Rules::byCreated($a, $z);
        });

        $top = [];
        foreach ($this->repo->topBookCounts(5) as $id => $n) {
            if (isset($ix->bookById[$id])) {
                $top[] = ['book' => $ix->bookById[$id], 'n' => $n];
            }
        }

        return $this->page('dashboard', [
            'ix' => $ix,
            'late' => $late,
            'dueToday' => $dueToday,
            'soon' => $soon,
            'attention' => $attention,
            'copies' => $copies,
            'running' => array_sum(array_map(static fn ($l) => Rules::fineOf($l, $t, $ix->settings['finePerDay']), $late)),
            'unpaid' => $unpaid,
            'unpaidSum' => array_sum(array_column($unpaid, 'fine')),
            'reservations' => $active,
            'needs' => $needs,
            'days' => $this->repo->perDay($t, 14),
            'top' => $top,
            'events' => $this->repo->activity(8),
        ]);
    }
}
