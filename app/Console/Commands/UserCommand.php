<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Library\Accounts;
use App\Support\HttpError;
use App\Support\PasswordPolicy;
use Illuminate\Console\Command;

final class UserCommand extends Command
{
    protected $signature = 'perpustakaan:pengguna {aksi : daftar | tambah | sandi} {email?} {nama?} {peran?}';

    protected $description = 'Kelola akun pengguna dari terminal';

    public function handle(Accounts $accounts): int
    {
        try {
            switch ($this->argument('aksi')) {
                case 'daftar':
                    foreach ($accounts->list() as $u) {
                        $this->line(sprintf('%-3d %-34s %-8s %s', $u['id'], $u['email'], $u['role'], $u['active'] ? 'aktif' : 'nonaktif'));
                    }

                    return self::SUCCESS;
                case 'tambah':
                    $email = mb_strtolower((string) $this->argument('email'));
                    $name = (string) $this->argument('nama');
                    $role = (string) $this->argument('peran');
                    if ($email === '' || $name === '' || ! in_array($role, ['admin', 'petugas'], true)) {
                        $this->components->error('Pakai: perpustakaan:pengguna tambah <email> <nama> <admin|petugas>');

                        return self::FAILURE;
                    }
                    $plain = PasswordPolicy::generate();
                    $accounts->create($name, $email, $plain, $role);
                    $this->line("Dibuat: $email ($role). Kata sandi awal (hanya tampil sekarang): $plain");

                    return self::SUCCESS;
                case 'sandi':
                    $email = (string) $this->argument('email');
                    if ($email === '') {
                        $this->components->error('Pakai: perpustakaan:pengguna sandi <email>');

                        return self::FAILURE;
                    }
                    $plain = PasswordPolicy::generate();
                    $accounts->setPasswordByEmail($email, $plain);
                    $this->line("Kata sandi baru untuk $email (hanya tampil sekarang): $plain");

                    return self::SUCCESS;
            }
        } catch (HttpError $e) {
            $this->components->error('Gagal: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->components->error('Perintah: daftar | tambah <email> <nama> <admin|petugas> | sandi <email>');

        return self::FAILURE;
    }
}
