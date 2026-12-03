<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', config('db.host', 'localhost'), config('db.name'));
        if (config('db.port')) {
            $dsn .= ';port=' . (int) config('db.port');
        }
        $pdo = new PDO($dsn, config('db.user'), config('db.pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+01:00'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function scalar(string $sql, array $params = []): mixed
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(',', $cols), implode(',', array_fill(0, count($cols), '?')));
    q($sql, array_values($data));
    return (int) db()->lastInsertId();
}

function update(string $table, array $data, int $id): void
{
    $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($data)));
    q("UPDATE $table SET $set WHERE id = ?", [...array_values($data), $id]);
}

function tx(callable $fn): mixed
{
    $pdo = db();
    if ($pdo->inTransaction()) {
        return $fn();
    }
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Applique automatiquement les fichiers migrations/NNN_*.sql non encore appliqués. */
function migrate(): void
{
    $pdo = db();
    $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(190) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
    $files = glob(ROOT . '/migrations/*.sql');
    sort($files);
    $done = array_flip(q('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN));
    $pending = array_filter($files, fn($f) => !isset($done[basename($f)]));
    if (!$pending) {
        return;
    }
    if ((int) scalar("SELECT GET_LOCK('enveloppes_migrate', 30)") !== 1) {
        return;
    }
    try {
        $done = array_flip(q('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN));
        foreach ($pending as $file) {
            $name = basename($file);
            if (isset($done[$name])) {
                continue;
            }
            $sql = file_get_contents($file);
            $sql = preg_replace('/^\s*--.*$/m', '', $sql);
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                $pdo->exec($statement);
            }
            q('INSERT INTO schema_migrations (name) VALUES (?)', [$name]);
        }
    } finally {
        q("SELECT RELEASE_LOCK('enveloppes_migrate')");
    }
}
