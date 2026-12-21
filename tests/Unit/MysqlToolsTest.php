<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\MysqlTools;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Tests\Support\T;

final class MysqlToolsTest extends TestCase
{
    #[TestDox('galat sambungan MySQL dijelaskan dengan petunjuk yang tepat, tanpa membocorkan kata sandi')]
    public function test_pesan_galat(): void
    {
        $cases = [
            ["SQLSTATE[HY000] [1045] Access denied for user 'x'@'localhost' (using password: YES)", 'DB_PASSWORD'],
            ["SQLSTATE[HY000] [1049] Unknown database 'perpustakaan'", 'belum dibuat'],
            ["SQLSTATE[HY000] [1044] Access denied for user 'x'@'%' to database 'p'", 'GRANT'],
            ['SQLSTATE[HY000] [2002] Connection refused', 'DB_HOST'],
            ['SQLSTATE[HY000] [2002] No such file or directory', 'DB_HOST'],
            ['could not find driver', 'pdo_mysql'],
            ['hal lain', 'gagal'],
        ];
        foreach ($cases as [$msg, $hint]) {
            T::contains($hint, MysqlTools::explain(new \RuntimeException($msg)), $msg);
        }
        T::contains('DB_PASSWORD', MysqlTools::explain(new \RuntimeException('dibungkus', 0, new \RuntimeException('[1045] Access denied'))));
    }

    #[TestDox('berkas opsi mysqldump: kata sandi dikutip dan di-escape, soket menggantikan host/port')]
    public function test_berkas_opsi(): void
    {
        $out = MysqlTools::defaultsFile(['host' => 'db.contoh.id', 'port' => '3307', 'username' => 'pp', 'password' => 'a"b\\c #x', 'unix_socket' => '']);
        T::eq("[client]\nuser=\"pp\"\npassword=\"a\\\"b\\\\c #x\"\nhost=\"db.contoh.id\"\nport=3307\n", $out);

        $sock = MysqlTools::defaultsFile(['host' => 'x', 'port' => 1, 'username' => 'pp', 'password' => '', 'unix_socket' => '/run/mysqld/mysqld.sock']);
        T::eq("[client]\nuser=\"pp\"\nsocket=\"/run/mysqld/mysqld.sock\"\n", $sock);
        T::notContains('password', $sock, 'tanpa kata sandi, tanpa baris password');
        T::notContains('host=', $sock);
    }

    #[TestDox('peringatan versi: MySQL < 5.7 dan MariaDB < 10.3 ditandai; versi baik dan tak dikenal tidak')]
    public function test_versi(): void
    {
        foreach (['8.0.36', '5.7.44', '8.4.0-commercial', '10.11.6-MariaDB', '10.3.39-MariaDB-0ubuntu0.20.04.1', '5.5.5-10.6.12-MariaDB', 'aneh'] as $ok) {
            T::eq(null, MysqlTools::versionWarning($ok), $ok);
        }
        foreach (['5.6.51', '5.5.62', '10.2.44-MariaDB', '5.5.5-10.1.48-MariaDB'] as $old) {
            T::ok(is_string(MysqlTools::versionWarning($old)), $old);
        }
    }
}
