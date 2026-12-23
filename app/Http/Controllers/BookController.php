<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Lists;
use App\Domain\Rules;
use App\Http\Requests\BookRequest;
use App\Library\Circulation;
use App\Library\Repository;
use App\Support\HttpError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class BookController extends Controller
{
    public function __construct(private Repository $repo, private Circulation $circ)
    {
    }

    public function show(string $id): Response
    {
        $ix = $this->repo->index();
        $b = $ix->bookById[$id] ?? throw HttpError::notFound('Buku');
        $loans = $ix->activeByBook[$b['id']] ?? [];
        usort($loans, static fn ($a, $z) => strcmp($a['dueDate'], $z['dueDate']));

        return $this->page('book', [
            'ix' => $ix, 'b' => $b, 'queue' => Rules::queueOf($ix, $b['id']), 'loans' => $loans,
            'avail' => Rules::bookAvail($ix, $b), 'free' => Rules::bookFree($ix, $b), 'held' => Rules::heldCount($ix, $b),
            'earliest' => Rules::earliestDue($ix, $b), 'total' => $this->repo->bookLoanTotal($b['id']),
            'isAdmin' => $this->isAdmin(), 't' => $ix->t,
        ]);
    }

    public function createForm(): Response
    {
        return $this->form(null, ['category' => '000', 'copies' => '1']);
    }

    public function editForm(string $id): Response
    {
        $b = $this->repo->index()->bookById[$id] ?? throw HttpError::notFound('Buku');

        return $this->form($b, ['title' => $b['title'], 'author' => $b['author'], 'category' => $b['category'], 'publisher' => $b['publisher'],
            'year' => (string) ($b['year'] ?? ''), 'copies' => (string) $b['copies'], 'shelf' => $b['shelf']]);
    }

    private function form(?array $book, array $values): Response
    {
        return $this->page('book_form', ['book' => $book, 'values' => $values, 'categories' => Lists::CATEGORIES]);
    }

    public function create(BookRequest $r): RedirectResponse
    {
        $id = $this->circ->createBook($r->payload());

        return $this->go('/buku/'.rawurlencode($id), 'ok', 'Buku ditambahkan.');
    }

    public function update(BookRequest $r, string $id): RedirectResponse
    {
        $this->repo->index()->bookById[$id] ?? throw HttpError::notFound('Buku');
        try {
            $this->circ->updateBook($id, $r->payload());
        } catch (HttpError $e) {
            $this->conflict($r, $e);
        }

        return $this->go('/buku/'.rawurlencode($id), 'ok', 'Buku diperbarui.');
    }

    private function conflict(Request $r, HttpError $e): never
    {
        if (! in_array($e->status, [409, 422], true)) {
            throw $e;
        }
        $this->invalid($r, 'copies', $e->getMessage());
    }

    public function delete(string $id): RedirectResponse
    {
        try {
            $this->circ->deleteBook($id);
        } catch (HttpError $e) {
            if (! in_array($e->status, [404, 409], true)) {
                throw $e;
            }

            return $this->go('/buku/'.rawurlencode($id), 'crit', $e->getMessage());
        }

        return $this->go('/pengecekan', 'ok', 'Buku dihapus.');
    }
}
