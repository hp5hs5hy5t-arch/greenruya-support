<?php
declare(strict_types=1);

function db_driver(): string { return (string)cfg('db.driver', 'sqlite'); }

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $driver = db_driver();
    if ($driver === 'sqlite') {
        $path = (string)cfg('db.path');
        $dir = dirname($path);
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        $pdo = new PDO('sqlite:' . $path);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    } elseif ($driver === 'mysql') {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', cfg('db.host'), cfg('db.name'), cfg('db.charset', 'utf8mb4'));
        $pdo = new PDO($dsn, (string)cfg('db.user'), (string)cfg('db.pass'));
        $pdo->exec("SET time_zone = '+00:00'");
    } else {
        throw new RuntimeException('Unsupported db.driver');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    return $pdo;
}

function now(): string { return gmdate('Y-m-d H:i:s'); }

function q(string $sql, array $p = []): array
{
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st->fetchAll();
}

function one(string $sql, array $p = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($p);
    $r = $st->fetch();
    return $r === false ? null : $r;
}

function val(string $sql, array $p = [])
{
    $st = db()->prepare($sql);
    $st->execute($p);
    $r = $st->fetchColumn();
    return $r === false ? null : $r;
}

/** Runs a write. Returns the number of affected rows. */
function run(string $sql, array $p = []): int
{
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st->rowCount();
}

function insert(string $table, array $row): int
{
    $cols = array_keys($row);
    $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    run($sql, array_values($row));
    return (int)db()->lastInsertId();
}

function update(string $table, int $id, array $row): void
{
    $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($row)));
    run("UPDATE $table SET $set WHERE id = ?", [...array_values($row), $id]);
}

function tx(callable $fn)
{
    $pdo = db();
    if ($pdo->inTransaction()) return $fn();
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
