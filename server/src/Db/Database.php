<?php

declare(strict_types=1);

namespace EasyDev\Db;

/** Thin PDO wrapper that works with SQLite (default) and MySQL/MariaDB. */
final class Database
{
    public function __construct(public readonly \PDO $pdo, public readonly string $driver) {}

    /** @param array<string,mixed> $cfg */
    public static function connect(array $cfg): self
    {
        $driver = (string) ($cfg['driver'] ?? 'sqlite');
        $opts = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ];
        if ($driver === 'sqlite') {
            $pdo = new \PDO('sqlite:' . $cfg['path'], null, null, $opts);
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
        } elseif ($driver === 'mysql') {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['host'] ?? 'localhost', (int) ($cfg['port'] ?? 3306), $cfg['database'] ?? '');
            $pdo = new \PDO($dsn, (string) ($cfg['user'] ?? ''), (string) ($cfg['password'] ?? ''), $opts);
        } else {
            throw new \InvalidArgumentException("Unsupported database driver: $driver");
        }
        return new self($pdo, $driver);
    }

    /** @param array<int|string,mixed> $params */
    public function run(string $sql, array $params = []): \PDOStatement
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st;
    }

    /** @param array<int|string,mixed> $params @return array<string,mixed>|null */
    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @param array<int|string,mixed> $params @return list<array<string,mixed>> */
    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /** @param array<int|string,mixed> $params */
    public function value(string $sql, array $params = []): mixed
    {
        $v = $this->run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** @param array<string,mixed> $row */
    public function insert(string $table, array $row): int
    {
        $cols = array_keys($row);
        $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(',', $cols), implode(',', array_fill(0, count($cols), '?')));
        $this->run($sql, array_values($row));
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $row @param array<int|string,mixed> $whereParams */
    public function update(string $table, array $row, string $where, array $whereParams): int
    {
        $sets = implode(',', array_map(static fn (string $c): string => "$c = ?", array_keys($row)));
        return $this->run("UPDATE $table SET $sets WHERE $where", [...array_values($row), ...$whereParams])->rowCount();
    }

    /** @template T @param callable():T $fn @return T */
    public function transaction(callable $fn): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $r = $fn();
            $this->pdo->commit();
            return $r;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Inserts and ignores a unique-key conflict. Returns true if a row was inserted. */
    public function insertIgnore(string $table, array $row): bool
    {
        $cols = array_keys($row);
        $verb = $this->driver === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
        $sql = sprintf('%s INTO %s (%s) VALUES (%s)', $verb, $table, implode(',', $cols), implode(',', array_fill(0, count($cols), '?')));
        return $this->run($sql, array_values($row))->rowCount() > 0;
    }

    public function upsertSql(string $table, array $cols, array $keyCols): string
    {
        $placeholders = implode(',', array_fill(0, count($cols), '?'));
        $updates = array_diff($cols, $keyCols);
        if ($this->driver === 'mysql') {
            $set = implode(',', array_map(static fn ($c) => "$c = VALUES($c)", $updates));
            return sprintf('INSERT INTO %s (%s) VALUES (%s) ON DUPLICATE KEY UPDATE %s', $table, implode(',', $cols), $placeholders, $set);
        }
        $set = implode(',', array_map(static fn ($c) => "$c = excluded.$c", $updates));
        return sprintf('INSERT INTO %s (%s) VALUES (%s) ON CONFLICT (%s) DO UPDATE SET %s', $table, implode(',', $cols), $placeholders, implode(',', $keyCols), $set);
    }
}
