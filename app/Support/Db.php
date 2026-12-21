<?php

declare(strict_types=1);

namespace App\Support;


use PDO;
use PDOException;
use PDOStatement;
use Throwable;

final class Db
{
    private bool $inTx = false;

    private ?int $configured = null;

    private function pdo(): PDO
    {
        return \Illuminate\Support\Facades\DB::connection()->getPdo();
    }

    public function isMysql(): bool
    {
        return in_array($this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME), ['mysql', 'mariadb'], true);
    }

    private function prepare(string $sql, array $params): PDOStatement
    {
        $st = $this->pdo()->prepare($sql);
        foreach ($params as $k => $v) {
            $type = $v === null ? PDO::PARAM_NULL : (is_int($v) || is_bool($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
            $st->bindValue(is_int($k) ? $k + 1 : ':'.ltrim((string) $k, ':'), is_bool($v) ? (int) $v : $v, $type);
        }
        $st->execute();

        return $st;
    }

    public function all(string $sql, array $params = []): array
    {
        return $this->prepare($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->prepare($sql, $params)->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    public function value(string $sql, array $params = []): mixed
    {
        $row = $this->prepare($sql, $params)->fetch(PDO::FETCH_NUM);

        return $row === false ? null : $row[0];
    }

    public function run(string $sql, array $params = []): int
    {
        return $this->prepare($sql, $params)->rowCount();
    }

    private static function ident(string $name): string
    {
        if (! preg_match('/^[a-z][a-z0-9_]{0,40}$/', $name)) {
            throw new \LogicException('Nama kolom/tabel tidak sah.');
        }

        return $name;
    }

    public function insert(string $table, array $row): void
    {
        $cols = array_map(self::ident(...), array_keys($row));
        $this->run('INSERT INTO '.self::ident($table).' ('.implode(',', $cols).') VALUES (:'.implode(',:', $cols).')', $row);
    }

    public function update(string $table, string $keyColumn, mixed $key, array $row): int
    {
        $set = [];
        $params = ['k' => $key];
        foreach ($row as $c => $v) {
            $set[] = self::ident($c).' = :v_'.$c;
            $params['v_'.$c] = $v;
        }

        return $this->run('UPDATE '.self::ident($table).' SET '.implode(', ', $set).' WHERE '.self::ident($keyColumn).' = :k', $params);
    }

    public function lastId(): int
    {
        return (int) $this->pdo()->lastInsertId();
    }

    public function backupTo(string $file): void
    {
        $this->pdo()->exec('VACUUM INTO '.$this->pdo()->quote($file));
    }

    public function exec(string $sql): void
    {
        $this->pdo()->exec($sql);
    }

    private static function busy(PDOException $e): bool
    {
        $code = (int) ($e->errorInfo[1] ?? 0);

        return in_array($code, [5, 6, 1205, 1213], true) || stripos($e->getMessage(), 'database is locked') !== false;
    }

    private static function tooBusy(): HttpError
    {
        return new HttpError(503, 'Server sedang sibuk. Coba lagi sebentar lagi.', ['Retry-After' => '3']);
    }

    private function begin(PDO $pdo): void
    {
        if (! $this->isMysql()) {
            $pdo->exec('BEGIN IMMEDIATE');

            return;
        }
        if ($this->configured !== spl_object_id($pdo)) {
            $pdo->exec('SET SESSION innodb_lock_wait_timeout = 5');
            $this->configured = spl_object_id($pdo);
        }
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $pdo->exec('START TRANSACTION');
        $pdo->query('SELECT id FROM settings WHERE id = 1 FOR UPDATE')->fetchAll();
    }

    public function tx(callable $fn): mixed
    {
        if ($this->inTx) {
            return $fn();
        }
        $pdo = $this->pdo();
        if ($pdo->inTransaction()) {
            $pdo->exec('SAVEPOINT pp_tx');
            $this->inTx = true;
            try {
                $result = $fn();
                $pdo->exec('RELEASE SAVEPOINT pp_tx');

                return $result;
            } catch (Throwable $e) {
                $pdo->exec('ROLLBACK TO SAVEPOINT pp_tx');
                $pdo->exec('RELEASE SAVEPOINT pp_tx');
                throw $e;
            } finally {
                $this->inTx = false;
            }
        }
        try {
            $this->begin($pdo);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->exec('ROLLBACK');
            }
            throw self::busy($e) ? self::tooBusy() : $e;
        }
        $this->inTx = true;
        try {
            $result = $fn();
            $pdo->exec('COMMIT');

            return $result;
        } catch (Throwable $e) {
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable) {
            }
            throw $e instanceof PDOException && self::busy($e) ? self::tooBusy() : $e;
        } finally {
            $this->inTx = false;
        }
    }
}
