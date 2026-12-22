<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Library\Accounts;
use App\Library\Repository;
use App\Support\HttpError;
use App\Support\PasswordPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class UserController extends Controller
{
    public function __construct(private Accounts $accounts, private Repository $repo)
    {
    }

    public function index(): Response
    {
        return $this->page('users', ['users' => $this->accounts->list(), 'settings' => $this->repo->settings(), 'today' => $this->repo->today()]);
    }

    public function createForm(): Response
    {
        return $this->form(null, ['role' => 'petugas']);
    }

    public function editForm(string $id): Response
    {
        $u = $this->accounts->find($id) ?? throw HttpError::notFound('Pengguna');

        return $this->form($u, ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'], 'active' => $u['active'] ? '1' : '']);
    }

    private function form(?array $user, array $values): Response
    {
        return $this->page('user_form', ['u' => $user, 'values' => $values, 'self' => $user && (int) $user['id'] === (int) request()->user()->id, 'min' => PasswordPolicy::min()]);
    }

    public function create(UserRequest $r): RedirectResponse
    {
        try {
            $this->accounts->create($r->stringOf('name'), $r->stringOf('email'), $r->stringOf('password'), $r->stringOf('role'));
        } catch (HttpError $e) {
            if (! in_array($e->status, [409, 422], true)) {
                throw $e;
            }
            $this->invalid($r, str_contains($e->getMessage(), 'Email') ? 'email' : 'name', $e->getMessage());
        }

        return $this->go('/pengguna', 'ok', 'Pengguna ditambahkan. Sampaikan kata sandi awalnya langsung kepadanya, dan minta diganti setelah masuk.');
    }

    public function delete(Request $r, string $id): RedirectResponse
    {
        $u = $this->accounts->find($id) ?? throw HttpError::notFound('Pengguna');
        try {
            $this->accounts->delete((int) $r->user()->id, (int) $id);
        } catch (HttpError $e) {
            if (! in_array($e->status, [404, 409], true)) {
                throw $e;
            }

            return $this->go('/pengguna/'.(int) $id.'/ubah', 'crit', $e->getMessage());
        }

        return $this->go('/pengguna', 'ok', 'Pengguna "'.$u['name'].'" dihapus.');
    }

    public function update(UserRequest $r, string $id): RedirectResponse
    {
        $u = $this->accounts->find($id) ?? throw HttpError::notFound('Pengguna');
        $in = ['name' => $r->stringOf('name'), 'role' => $r->stringOf('role'), 'active' => $r->input('active') === '1'];
        $plain = $r->stringOf('password');
        if ($plain !== '') {
            $in['password'] = $plain;
        }
        try {
            $this->accounts->update((int) $r->user()->id, (int) $id, $in);
        } catch (HttpError $e) {
            if (! in_array($e->status, [409, 422], true)) {
                throw $e;
            }
            $this->invalid($r, 'name', $e->getMessage());
        }
        $relogin = $plain !== '' || $in['role'] !== $u['role'] || ! $in['active'];

        return $this->go('/pengguna', 'ok', 'Pengguna diperbarui.'.($relogin ? ' Ia perlu masuk ulang di semua perangkat.' : ''));
    }
}
