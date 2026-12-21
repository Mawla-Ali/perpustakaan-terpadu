<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Db;
use App\Support\MysqlTools;
use Illuminate\Console\Command;

final class BackupCommand extends Command
{
    protected $signature = 'perpustakaan:cadangkan';

    protected $description = 'Buat salinan cadangan basis data (14 terbaru disimpan)';

    public function handle(Db $db): int
    {
        umask(0077);
        $dir = storage_path('backup');
        is_dir($dir) || mkdir($dir, 0700, true);
        $mysql = $db->isMysql();
        $ext = $mysql ? 'sql' : 'sqlite';
        $file = $dir.'/perpustakaan-'.gmdate('Ymd-His').'.'.$ext;

        if ($mysql) {
            if (! $this->dump($file)) {
                @unlink($file);

                return self::FAILURE;
            }
        } else {
            $db->backupTo($file);
        }
        chmod($file, 0600);
        $this->line(sprintf('Cadangan dibuat: %s (%.1f KB)', $file, filesize($file) / 1024));

        $all = glob($dir.'/perpustakaan-*.'.$ext) ?: [];
        rsort($all);
        foreach (array_slice($all, 14) as $old) {
            unlink($old);
        }

        return self::SUCCESS;
    }

    private function dump(string $file): bool
    {
        $cfg = (array) config('database.connections.mysql');
        $opts = tempnam(sys_get_temp_dir(), 'pp-my-');
        if ($opts === false) {
            $this->components->error('Tidak bisa membuat berkas sementara.');

            return false;
        }
        try {
            chmod($opts, 0600);
            file_put_contents($opts, MysqlTools::defaultsFile($cfg));
            foreach ([['--no-tablespaces'], []] as $extra) {
                $cmd = array_merge(['mysqldump', '--defaults-extra-file='.$opts, '--single-transaction', '--quick', '--default-character-set=utf8mb4', '--result-file='.$file], $extra, [(string) $cfg['database']]);
                [$code, $err] = $this->exec($cmd);
                if ($code === 0) {
                    return true;
                }
                if (! str_contains($err, 'unknown option')) {
                    break;
                }
            }
            if ($code === 127 || str_contains($err, 'No such file') || str_contains($err, 'not found')) {
                $this->components->error('Program mysqldump tidak ditemukan. Pasang klien MySQL (mis. Ubuntu: sudo apt install mysql-client, atau mariadb-client).');
            } else {
                $this->components->error('mysqldump gagal: '.mb_substr(trim(preg_replace('/\s+/', ' ', $err) ?? ''), 0, 300));
            }

            return false;
        } finally {
            @unlink($opts);
        }
    }

    private function exec(array $cmd): array
    {
        $p = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($p)) {
            return [127, 'not found'];
        }
        stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($p), $err];
    }
}
