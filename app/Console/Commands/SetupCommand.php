<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Library\Accounts;
use App\Support\Db;
use App\Support\MysqlTools;
use App\Support\PasswordPolicy;
use App\Support\Preflight;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB as Conn;
use Throwable;

final class SetupCommand extends Command
{
    protected $signature = 'perpustakaan:setup {--db= : mysql (bawaan) atau sqlite} {--url= : Alamat situs (APP_URL)} {--mode=production : production atau local}';

    protected $description = 'Penyiapan pertama: .env, tabel basis data, akun admin dan petugas';

    public function handle(Db $db, Accounts $accounts): int
    {
        umask(0077);
        $envFile = base_path('.env');
        $hasEnv = is_file($envFile);
        $driver = $hasEnv ? (string) config('database.default') : $this->chooseDriver();
        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            $this->components->error('Basis data harus mysql atau sqlite.');

            return self::FAILURE;
        }

        $problems = [];
        if (PHP_VERSION_ID < 80300) {
            $problems[] = 'PHP 8.3 atau lebih baru diperlukan (terpasang: '.PHP_VERSION.').';
        }
        foreach (['pdo_'.$driver, 'mbstring', 'openssl', 'ctype', 'tokenizer', 'xml', 'fileinfo'] as $ext) {
            if (! extension_loaded($ext)) {
                $problems[] = "Ekstensi PHP \"$ext\" belum aktif.";
            }
        }
        if ($problems) {
            foreach ($problems as $p) {
                $this->components->error($p);
            }

            return self::FAILURE;
        }

        foreach (['storage', 'storage/data', 'storage/logs', 'storage/backup', 'storage/framework', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'bootstrap/cache'] as $dir) {
            $path = base_path($dir);
            if (! is_dir($path) && ! mkdir($path, 0700, true)) {
                $this->components->error("Tidak bisa membuat folder $dir.");

                return self::FAILURE;
            }
            chmod($path, 0700);
        }

        if (! $hasEnv) {
            return $this->writeEnv($envFile, $driver);
        }
        $this->components->info('.env sudah ada, tidak diubah.');

        if ($driver === 'sqlite') {
            $file = (string) config('database.connections.sqlite.database');
            if (! is_file($file)) {
                touch($file);
                chmod($file, 0600);
            }
        }
        try {
            $version = (string) Conn::connection()->selectOne($driver === 'mysql' ? 'SELECT VERSION() AS v' : 'SELECT sqlite_version() AS v')->v;
        } catch (Throwable $e) {
            $this->components->error('Tidak bisa tersambung ke basis data ('.$driver.').');
            $this->line('  '.($driver === 'mysql' ? MysqlTools::explain($e) : $e->getMessage()));
            $this->line('  Rincian: '.mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()) ?? '', 0, 220));
            $this->line('  Setelah memperbaiki .env, jalankan lagi: php artisan perpustakaan:setup');

            return self::FAILURE;
        }
        $this->components->info(($driver === 'mysql' ? 'Tersambung ke MySQL/MariaDB ' : 'Memakai SQLite ').$version.'.');
        if ($driver === 'mysql' && ($warn = MysqlTools::versionWarning($version))) {
            $this->components->warn($warn);
        }

        $this->call('migrate', ['--force' => true]);
        $this->components->info('Tabel siap.');

        if ((int) $db->value('SELECT COUNT(*) FROM users') === 0) {
            $this->newLine();
            $this->line('Akun pertama (kata sandi hanya ditampilkan sekarang; catat, lalu minta masing-masing menggantinya setelah masuk):');
            foreach ([['Admin', 'admin@perpustakaan.local', 'admin'], ['Petugas', 'petugas@perpustakaan.local', 'petugas']] as [$name, $default, $role]) {
                $email = mb_strtolower((string) $this->ask('Email '.mb_strtolower($name), $default));
                $plain = PasswordPolicy::generate();
                $accounts->create($name, $email, $plain, $role);
                $this->line(sprintf('  %-8s %-34s %s', $name, $email, $plain));
            }
        } else {
            $this->components->info('Akun sudah ada, tidak ditambah. Lupa kata sandi? php artisan perpustakaan:pengguna sandi <email>');
        }
        $this->newLine();
        $this->line('Selesai. Perpustakaan masih kosong: masuk, lalu tambahkan buku dan anggota.');
        $this->line('Coba di komputer ini: php artisan serve   (APP_URL di .env harus sama persis dengan alamatnya)');

        return self::SUCCESS;
    }

    private function chooseDriver(): string
    {
        $opt = $this->option('db');
        if (is_string($opt) && $opt !== '') {
            return mb_strtolower($opt);
        }

        return $this->input->isInteractive() ? (string) $this->choice('Basis data yang dipakai', ['mysql', 'sqlite'], 0) : 'mysql';
    }

    private function writeEnv(string $envFile, string $driver): int
    {
        $env = $this->option('mode') === 'local' ? 'local' : 'production';
        $url = rtrim((string) ($this->option('url') ?: $this->ask('Alamat situs (APP_URL)', $env === 'local' ? 'http://127.0.0.1:8000' : 'https://perpustakaan.contoh.id')), '/');
        if (! preg_match('#^https?://[A-Za-z0-9.\-]+(:\d{2,5})?$#', $url)) {
            $this->components->error('APP_URL harus berbentuk https://contoh.id (tanpa garis miring di akhir, tanpa alamat tambahan).');

            return self::FAILURE;
        }
        if ($problems = Preflight::problems($env, $url, 'base64:'.base64_encode(str_repeat('k', 32)), false)) {
            foreach ($problems as $p) {
                $this->components->error($p);
            }

            return self::FAILURE;
        }
        $lines = [
            '# Dibuat oleh perpustakaan:setup. JANGAN dibagikan, dan simpan salinannya di tempat aman.',
            '# Kehilangan APP_KEY membuat semua kata sandi tidak bisa dipakai lagi.',
            "APP_ENV=$env",
            'APP_DEBUG=false',
            "APP_URL=$url",
            'APP_KEY=base64:'.base64_encode(random_bytes(32)),
            'SESSION_IDLE_MINUTES=120',
            'SESSION_MAX_HOURS=12',
            '# Isi bila aplikasi berada di belakang proxy/penyeimbang beban tepercaya (alamat IP dipisah koma):',
            'TRUSTED_PROXIES=',
            '',
            "DB_CONNECTION=$driver",
        ];
        if ($driver === 'mysql') {
            array_push(
                $lines,
                '# Sesuaikan dengan database yang Anda buat (lihat MYSQL.md). Kata sandi berisi spasi, # atau tanda kutip: tulis di dalam tanda kutip ganda.',
                'DB_HOST=127.0.0.1',
                'DB_PORT=3306',
                'DB_DATABASE=perpustakaan',
                'DB_USERNAME=perpustakaan',
                'DB_PASSWORD=',
                '# DB_SOCKET=/var/run/mysqld/mysqld.sock',
                '# MYSQL_ATTR_SSL_CA=/jalur/ca.pem',
            );
        }
        $lines[] = '';
        file_put_contents($envFile, implode("\n", $lines));
        chmod($envFile, 0600);
        $this->components->info(".env dibuat ($env, $url, $driver).");

        if ($driver === 'mysql') {
            $this->newLine();
            $this->line('Langkah berikutnya:');
            $this->line('  1. Buat database dan pengguna MySQL (panduan: MYSQL.md, langkah 2).');
            $this->line('  2. Buka .env, isi DB_DATABASE, DB_USERNAME, DB_PASSWORD (dan DB_HOST bila bukan di komputer ini).');
            $this->line('  3. Jalankan lagi: php artisan perpustakaan:setup');

            return self::SUCCESS;
        }

        $cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg(base_path('artisan')).' perpustakaan:setup'.($this->input->isInteractive() ? '' : ' --no-interaction');
        passthru($cmd, $code);

        return $code;
    }
}
