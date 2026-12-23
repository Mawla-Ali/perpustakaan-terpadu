<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Lists;
use App\Domain\Rules;
use App\Http\Requests\MemberRequest;
use App\Library\Circulation;
use App\Library\Repository;
use App\Support\HttpError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class MemberController extends Controller
{
    public function __construct(private Repository $repo, private Circulation $circ)
    {
    }

    public function show(string $id): Response
    {
        $ix = $this->repo->index();
        $m = $ix->memberById[$id] ?? throw HttpError::notFound('Anggota');
        $loans = $ix->activeByMember[$m['id']] ?? [];
        usort($loans, static fn ($a, $z) => strcmp($a['dueDate'], $z['dueDate']));
        $res = array_values(array_filter($ix->resByMember[$m['id']] ?? [], Rules::resActive(...)));
        usort($res, Rules::byCreated(...));

        return $this->page('member', [
            'ix' => $ix, 'm' => $m, 'st' => Rules::standing($ix, $m), 'loans' => $loans, 'reservations' => $res,
            'history' => $this->repo->memberHistory($m['id'], 10), 'isAdmin' => $this->isAdmin(),
        ]);
    }

    public function createForm(): Response
    {
        return $this->form(null, ['type' => 'Dewasa', 'active' => '1']);
    }

    public function editForm(string $id): Response
    {
        $m = $this->repo->index()->memberById[$id] ?? throw HttpError::notFound('Anggota');

        return $this->form($m, ['name' => $m['name'], 'type' => $m['type'], 'phone' => $m['phone'],
            'active' => $m['active'] ? '1' : '', 'joined' => $m['joined']]);
    }

    private function form(?array $member, array $values): Response
    {
        return $this->page('member_form', ['member' => $member, 'values' => $values, 'types' => Lists::MEMBER_TYPES]);
    }

    public function create(MemberRequest $r): RedirectResponse
    {
        $id = $this->circ->createMember($r->payload());

        return $this->go('/anggota/'.rawurlencode($id), 'ok', 'Anggota ditambahkan.');
    }

    public function update(MemberRequest $r, string $id): RedirectResponse
    {
        $this->repo->index()->memberById[$id] ?? throw HttpError::notFound('Anggota');
        try {
            $this->circ->updateMember($id, $r->payload());
        } catch (HttpError $e) {
            $this->conflict($r, $e, 'joined');
        }

        return $this->go('/anggota/'.rawurlencode($id), 'ok', 'Data anggota diperbarui.');
    }

    private function conflict(Request $r, HttpError $e, string $field): never
    {
        if ($e->status !== 422) {
            throw $e;
        }
        $this->invalid($r, $field, $e->getMessage());
    }

    public function delete(string $id): RedirectResponse
    {
        try {
            $this->circ->deleteMember($id);
        } catch (HttpError $e) {
            if (! in_array($e->status, [404, 409], true)) {
                throw $e;
            }

            return $this->go('/anggota/'.rawurlencode($id), 'crit', $e->getMessage());
        }

        return $this->go('/pengecekan?tab=anggota', 'ok', 'Anggota dihapus.');
    }
}
