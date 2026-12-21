<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Index;
use App\Domain\Rules;
use App\Domain\Search;
use App\Library\Repository;
use App\Support\Ui;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SearchController extends Controller
{
    private const MAX = 8;

    public function __construct(private Repository $repo)
    {
    }

    public function members(Request $r): JsonResponse
    {
        $ix = $this->repo->index();
        $q = $this->term($r);
        $items = array_map(static function (array $m) use ($ix): array {
            [$tone, $status] = Ui::standingBadge(Rules::standing($ix, $m));

            return ['id' => $m['id'], 'title' => $m['name'], 'sub' => $m['id'].' · '.($m['type'] ?: 'Umum'), 'tone' => $tone, 'status' => $status];
        }, $this->top(Search::members($ix, $q), $ix->memberById, $q));

        return response()->json(['items' => $items]);
    }

    public function books(Request $r): JsonResponse
    {
        $ix = $this->repo->index();
        $q = $this->term($r);
        $items = array_map(static function (array $b) use ($ix): array {
            $avail = Rules::bookAvail($ix, $b);

            return ['id' => $b['id'], 'title' => $b['title'], 'sub' => ($b['author'] !== '' ? $b['author'] : 'Tanpa pengarang').' · '.$b['id'],
                'tone' => $avail > 0 ? 'good' : 'crit', 'status' => $avail > 0 ? $avail.' tersedia' : 'Habis'];
        }, $this->top(Search::books($ix, $q), $ix->bookById, $q));

        return response()->json(['items' => $items]);
    }

    private function term(Request $r): string
    {
        return mb_substr(trim($this->q($r, 'q') ?? ''), 0, 60);
    }

    private function top(array $found, array $byId, string $q): array
    {
        $exact = $byId[strtoupper($q)] ?? null;
        if ($exact) {
            $found = [$exact, ...array_filter($found, static fn (array $x): bool => $x['id'] !== $exact['id'])];
        }

        return array_slice(array_values($found), 0, self::MAX);
    }
}
