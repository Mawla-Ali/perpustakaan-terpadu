<?php

declare(strict_types=1);

namespace App\Library;

use App\Models\User;
use App\Support\Audit;
use App\Support\Clock;
use App\Support\Db;
use App\Support\HttpError;
use App\Support\PasswordPolicy;
use App\Support\PepperedHasher;
use Illuminate\Contracts\Hashing\Hasher;

final class Accounts
{
    public function __construct(private Db $db, private Hasher $hasher, private Audit $audit, private Clock $clock)
    {
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d\TH:i:s\Z');
    }

    public function attempt(string $email, string $plain): ?User
    {
        $u = User::query()->where('email', $email)->first();
        $tooLong = mb_strlen($plain) > PasswordPolicy::max();
        $dummy = $this->hasher instanceof PepperedHasher ? $this->hasher->dummyHash() : $this->hasher->make('bukan-kata-sandi-sungguhan');
        $ok = ! $tooLong && $this->hasher->check($plain, $u->password ?? $dummy);
        if (! $u || ! $u->active || ! $ok) {
            $this->audit->log('masuk.gagal', ['akun' => $u ? (int) $u->id : 'tak-dikenal', 'sidik' => Audit::fingerprint($email), 'sebab' => ! $u ? 'email' : (! $u->active ? 'nonaktif' : 'sandi')]);

            return null;
        }
        if ($this->hasher->needsRehash($u->password)) {
            $this->db->update('users', 'id', $u->id, ['password' => $this->hasher->make($plain)]);
        }
        $this->db->update('users', 'id', $u->id, ['last_login_at' => $this->now()]);
        $this->audit->log('masuk.berhasil', [], (int) $u->id);

        return $u;
    }

    public function list(): array
    {
        return $this->db->all('SELECT id, name, email, role, active, created_at, last_login_at FROM users ORDER BY id');
    }

    public function find(string $id): ?array
    {
        return ctype_digit($id) ? $this->db->one('SELECT id, name, email, role, active FROM users WHERE id = ?', [(int) $id]) : null;
    }

    public function create(string $name, string $email, string $plain, string $role): int
    {
        if ($problem = PasswordPolicy::problem($plain, $email, $name)) {
            throw new HttpError(422, $problem);
        }
        $hash = $this->hasher->make($plain);

        return $this->db->tx(function () use ($name, $email, $hash, $role): int {
            if ($this->db->value('SELECT 1 FROM users WHERE email = ?', [$email])) {
                throw new HttpError(422, 'Email ini sudah terdaftar.');
            }
            $this->db->insert('users', ['name' => $name, 'email' => $email, 'password' => $hash, 'role' => $role, 'active' => 1, 'created_at' => $this->now()]);
            $id = $this->db->lastId();
            $this->audit->log('pengguna.buat', ['id' => $id, 'peran' => $role]);

            return $id;
        });
    }

    public function update(int $actorId, int $id, array $in): void
    {
        if (isset($in['password']) && $problem = PasswordPolicy::problem($in['password'], '', $in['name'] ?? '')) {
            throw new HttpError(422, $problem);
        }
        $hash = isset($in['password']) ? $this->hasher->make($in['password']) : null;
        $this->db->tx(function () use ($actorId, $id, $in, $hash): void {
            $u = $this->db->one('SELECT * FROM users WHERE id = ?', [$id]) ?? throw HttpError::notFound('Pengguna');
            $loses = (isset($in['role']) && $in['role'] !== 'admin' && $u['role'] === 'admin') || (($in['active'] ?? true) === false && $u['active']);
            if ($loses && $id === $actorId) {
                throw HttpError::conflict('Anda tidak bisa menurunkan atau menonaktifkan akun Anda sendiri.');
            }
            if ($loses && $u['role'] === 'admin' && $u['active'] && (int) $this->db->value("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1") <= 1) {
                throw HttpError::conflict('Harus tersisa paling sedikit satu admin aktif.');
            }
            $row = [];
            foreach (['name', 'role'] as $k) {
                if (isset($in[$k])) {
                    $row[$k] = $in[$k];
                }
            }
            if (isset($in['active'])) {
                $row['active'] = (int) $in['active'];
            }
            if ($hash !== null) {
                $row['password'] = $hash;
            }
            if ($row) {
                $this->db->update('users', 'id', $id, $row);
            }
            $roleChanged = isset($in['role']) && $in['role'] !== $u['role'];
            if ($hash !== null || $roleChanged || ($in['active'] ?? true) === false) {
                $this->revokeSessions($id);
            }
            $this->audit->log('pengguna.ubah', ['id' => $id, 'bidang' => implode(',', array_keys($in))]);
        });
    }

    public function delete(int $actorId, int $id): void
    {
        $this->db->tx(function () use ($actorId, $id): void {
            $u = $this->db->one('SELECT * FROM users WHERE id = ?', [$id]) ?? throw HttpError::notFound('Pengguna');
            if ($id === $actorId) {
                throw HttpError::conflict('Anda tidak bisa menghapus akun Anda sendiri.');
            }
            if ($u['active']) {
                throw HttpError::conflict('Nonaktifkan akun ini dulu (Ubah pengguna, hapus centang Akun aktif), baru hapus.');
            }
            $this->revokeSessions($id);
            $this->db->run('DELETE FROM users WHERE id = ?', [$id]);
            $this->audit->log('pengguna.hapus', ['id' => $id, 'nama' => $u['name'], 'email' => $u['email']]);
        });
    }

    public function changePassword(User $user, string $currentSessionId, string $current, string $next): void
    {
        if (mb_strlen($current) > PasswordPolicy::max() || ! $this->hasher->check($current, $user->password)) {
            $this->audit->log('sandi.salah-saat-ganti');
            throw new HttpError(422, 'Kata sandi saat ini salah.');
        }
        if ($current === $next) {
            throw new HttpError(422, 'Kata sandi baru harus berbeda dari yang lama.');
        }
        if ($problem = PasswordPolicy::problem($next, $user->email, $user->name)) {
            throw new HttpError(422, $problem);
        }
        $hash = $this->hasher->make($next);
        $this->db->tx(function () use ($user, $currentSessionId, $hash): void {
            $this->db->update('users', 'id', $user->id, ['password' => $hash]);
            $this->revokeSessions((int) $user->id, $currentSessionId);
            $this->audit->log('sandi.ganti');
        });
    }

    public function setPasswordByEmail(string $email, string $plain): void
    {
        $u = $this->db->one('SELECT id FROM users WHERE email = ?', [mb_strtolower($email)]) ?? throw HttpError::notFound('Pengguna');
        if ($problem = PasswordPolicy::problem($plain, $email)) {
            throw new HttpError(422, $problem);
        }
        $this->db->update('users', 'id', $u['id'], ['password' => $this->hasher->make($plain), 'active' => 1]);
        $this->revokeSessions((int) $u['id']);
        $this->audit->log('sandi.atur-ulang-cli', ['id' => (int) $u['id']]);
    }

    public function revokeSessions(int $userId, ?string $exceptId = null): void
    {
        $this->db->run('DELETE FROM sessions WHERE user_id = ?'.($exceptId !== null ? ' AND id != ?' : ''), $exceptId !== null ? [$userId, $exceptId] : [$userId]);
    }
}
