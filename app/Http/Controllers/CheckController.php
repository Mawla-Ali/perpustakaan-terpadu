<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Lists;
use App\Domain\Search;
use App\Library\Repository;
use App\Support\Prefs;
use App\Support\Ui;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class CheckController extends Controller
{
    public function __construct(private Repository $repo)
    {
    }

    public function index(Request $r): Response
    {
        $ix = $this->repo->index();
        $tab = $this->q($r, 'tab') === 'anggota' ? 'anggota' : 'buku';
        $q = mb_substr(trim($this->q($r, 'q') ?? ''), 0, 60);
        $cats = array_values(array_unique(array_filter(
            (array) $r->query('kategori', []),
            static fn ($c): bool => is_string($c) && isset(Lists::CATEGORIES[$c]),
        )));
        $onlyFree = $this->q($r, 'tersedia') === '1';
        $rows = $tab === 'buku' ? Search::books($ix, $q, $cats, $onlyFree) : Search::members($ix, $q);

        return $this->page('check', [
            'ix' => $ix, 'tab' => $tab, 'q' => $q, 'cats' => $cats, 'onlyFree' => $onlyFree,
            'pg' => Ui::paginate($rows, max(1, (int) ($this->q($r, 'hal') ?? 1)), Prefs::perPage($r)),
            'bookCount' => count($ix->books), 'memberCount' => count($ix->members),
        ]);
    }
}
