<?php
require_once __DIR__ . '/config.php';

/** Single shared PDO connection. */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        die(APP_DEBUG
            ? 'Database connection failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
            : 'Database unavailable. Please try again later.');
    }

    // Keep MySQL's clock in the same zone as PHP's (D-003 #7).
    $pdo->exec("SET time_zone = '+08:00'");

    return $pdo;
}

/** Run a prepared statement. Every query in this app goes through here or a PDO prepare. */
function query(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt;
}

function fetch_one(string $sql, array $params = []): ?array
{
    $row = query($sql, $params)->fetch();

    return $row === false ? null : $row;
}

function fetch_all(string $sql, array $params = []): array
{
    return query($sql, $params)->fetchAll();
}

/** First column of the first row — for COUNT/SUM style queries. */
function fetch_value(string $sql, array $params = [], $default = null)
{
    $value = query($sql, $params)->fetchColumn();

    return $value === false ? $default : $value;
}

function insert_returning_id(string $sql, array $params = []): int
{
    query($sql, $params);

    return (int) db()->lastInsertId();
}

/** Wrap a closure in a transaction; rolls back and rethrows on any exception. */
function transaction(callable $work)
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $result = $work($pdo);
        $pdo->commit();

        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
