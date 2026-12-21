<?php

declare(strict_types=1);

namespace Tests\Feature;

use PDO;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Tests\Support\T;

final class RaceTest extends TestCase
{
    private string $dir = '';

    private string $file = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/pp-race-'.bin2hex(random_bytes(4));
        mkdir($this->dir, 0700);
        $this->file = $this->dir.'/db.sqlite';
        touch($this->file);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
    }

    private function env(): array
    {
        return [
            'PATH' => (string) getenv('PATH'), 'APP_ENV' => 'testing', 'APP_URL' => 'http://127.0.0.1:8000', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'DB_DATABASE' => $this->file, 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'LOG_CHANNEL' => 'null',
        ];
    }

    private function worker(array $args): string
    {
        $p = proc_open([PHP_BINARY, __DIR__.'/../worker.php', ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $this->env());

        return $this->collect([$p, $pipes]);
    }

    private function collect(array $proc): string
    {
        [$p, $pipes] = $proc;
        $out = trim((string) stream_get_contents($pipes[1])).trim((string) stream_get_contents($pipes[2]));
        proc_close($p);

        return $out;
    }

    private function race(array $jobs): array
    {
        $procs = [];
        foreach ($jobs as $args) {
            $procs[] = [proc_open([PHP_BINARY, __DIR__.'/../worker.php', ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $this->env()), $pipes];
        }

        return array_map(fn ($p) => $this->collect($p), $procs);
    }

    private function scalar(string $sql): int
    {
        $pdo = new PDO('sqlite:'.$this->file);

        return (int) $pdo->query($sql)->fetchColumn();
    }

    #[TestDox('balapan: 8 proses memperebutkan eksemplar terakhir, tepat satu yang berhasil')]
    public function test_eksemplar_terakhir_hanya_untuk_satu(): void
    {
        T::eq('OK', $this->worker(['setup', '8', '1', '1']), 'penyiapan');
        $out = $this->race(array_map(fn ($i) => ['loan', sprintf('AGT-%04d', $i), 'BK-0001'], range(1, 8)));
        $count = array_count_values($out);
        T::eq(1, $count['OK'] ?? 0, 'hasil: '.json_encode($out));
        T::eq(7, $count['TOLAK:422'] ?? 0, 'sisanya ditolak rapi, bukan galat: '.json_encode($out));
        T::eq(1, $this->scalar('SELECT COUNT(*) FROM loans WHERE return_date IS NULL'));
    }

    #[TestDox('balapan: batas 3 buku per anggota tetap berlaku saat 6 permintaan bersamaan')]
    public function test_batas_buku_per_anggota_saat_bersamaan(): void
    {
        T::eq('OK', $this->worker(['setup', '1', '8', '1']), 'penyiapan');
        T::eq('OK', $this->worker(['prefill', 'AGT-0001', 'BK-0001']));
        T::eq('OK', $this->worker(['prefill', 'AGT-0001', 'BK-0002']));
        $out = $this->race(array_map(fn ($i) => ['loan', 'AGT-0001', sprintf('BK-%04d', $i)], range(3, 8)));
        $count = array_count_values($out);
        T::eq(1, $count['OK'] ?? 0, 'hasil: '.json_encode($out));
        T::eq(5, $count['TOLAK:422'] ?? 0, 'hasil: '.json_encode($out));
        T::eq(3, $this->scalar('SELECT COUNT(*) FROM loans WHERE return_date IS NULL'), 'tepat 3 pinjaman aktif');
    }
}
