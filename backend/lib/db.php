<?php
declare(strict_types=1);

function obtener_pdo(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? 'mariadb');
    $port = getenv('DB_PORT') ?: ($_ENV['DB_PORT'] ?? '3306');
    $dbName = getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? ($_ENV['MARIADB_DATABASE'] ?? 'bingo'));
    $user = getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? ($_ENV['MARIADB_USER'] ?? 'bingo_app'));
    $pass = getenv('DB_PASSWORD') ?: (getenv('DB_PASS') ?: ($_ENV['DB_PASSWORD'] ?? ($_ENV['DB_PASS'] ?? ($_ENV['MARIADB_PASSWORD'] ?? ''))));

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbName);

    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}