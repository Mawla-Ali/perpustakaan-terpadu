<?php

declare(strict_types=1);

namespace App\Support;

use Throwable;

final class MysqlTools
{
    public static function explain(Throwable $e): string
    {
        $text = $e->getMessage().' '.($e->getPrevious()?->getMessage() ?? '');
        $code = preg_match('/\[(\d{4})\]/', $text, $m) ? (int) $m[1] : 0;

        return match (true) {
            $code === 1045 => 'MySQL menolak nama pengguna atau kata sandi. Periksa DB_USERNAME dan DB_PASSWORD di .env (kata sandi yang berisi spasi, # atau tanda kutip harus ditulis di dalam tanda kutip ganda).',
            $code === 1049 => 'Database-nya belum dibuat. Buat dulu (lihat MYSQL.md, langkah 2), lalu pastikan DB_DATABASE di .env sama persis namanya.',
            $code === 1044 => 'Pengguna MySQL ini belum diberi hak atas database tersebut (GRANT). Lihat MYSQL.md, langkah 2.',
            in_array($code, [2002, 2003, 2006], true) || str_contains($text, 'Connection refused') => 'MySQL tidak bisa dihubungi. Pastikan layanan MySQL berjalan, dan DB_HOST serta DB_PORT di .env benar.',
            $code === 2054 || str_contains($text, 'caching_sha2_password') => 'Metode masuk MySQL tidak didukung oleh PHP ini. Perbarui ekstensi pdo_mysql, atau buat penggunanya dengan mysql_native_password.',
            str_contains($text, 'could not find driver') => 'Ekstensi PHP "pdo_mysql" belum aktif (mis. di Ubuntu: sudo apt install php-mysql).',
            default => 'Sambungan ke basis data gagal.',
        };
    }

    public static function versionWarning(string $version): ?string
    {
        if (! preg_match('/^(\d+)\.(\d+)/', $version, $m)) {
            return null;
        }
        $major = (int) $m[1];
        $minor = (int) $m[2];
        if (stripos($version, 'mariadb') !== false) {
            if (preg_match('/(\d+)\.(\d+)\.\d+-MariaDB/i', $version, $mm)) {
                [$major, $minor] = [(int) $mm[1], (int) $mm[2]];
            }

            return ($major < 10 || ($major === 10 && $minor < 3)) ? "MariaDB $major.$minor terlalu lama; pakai 10.3 atau lebih baru." : null;
        }

        return ($major < 5 || ($major === 5 && $minor < 7)) ? "MySQL $major.$minor terlalu lama; pakai 5.7 atau lebih baru (disarankan 8.0)." : null;
    }

    public static function defaultsFile(array $cfg): string
    {
        $q = static fn (string $v): string => '"'.addcslashes($v, "\\\"").'"';
        $lines = ['[client]', 'user='.$q((string) ($cfg['username'] ?? ''))];
        if (($cfg['password'] ?? '') !== '') {
            $lines[] = 'password='.$q((string) $cfg['password']);
        }
        if (($cfg['unix_socket'] ?? '') !== '') {
            $lines[] = 'socket='.$q((string) $cfg['unix_socket']);
        } else {
            $lines[] = 'host='.$q((string) ($cfg['host'] ?? '127.0.0.1'));
            $lines[] = 'port='.(int) ($cfg['port'] ?? 3306);
        }
        if (defined('PDO::MYSQL_ATTR_SSL_CA') && ! empty($cfg['options'][constant('PDO::MYSQL_ATTR_SSL_CA')])) {
            $lines[] = 'ssl-ca='.$q((string) $cfg['options'][constant('PDO::MYSQL_ATTR_SSL_CA')]);
        }

        return implode("\n", $lines)."\n";
    }
}
