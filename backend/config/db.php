<?php
// backend/config/db.php - Environment-configured PDO MySQL connection

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

require_once __DIR__ . '/env.php';
require_once dirname(__DIR__) . '/helpers/response.php';

function getDbConnection(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = envValue('DB_HOST');
    $port = envInt('DB_PORT', 3306);
    $dbName = envValue('DB_NAME');
    $user = envValue('DB_USER');
    $pass = envValue('DB_PASS', '');

    if (empty($host) || empty($dbName) || empty($user)) {
        error_log('[SafeSphere][db] Missing required DB_HOST, DB_NAME, or DB_USER environment configuration.');
        sendError('Database configuration is unavailable.', 503, 'DB_UNAVAILABLE');
    }

    try {
        $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, (string)$pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        date_default_timezone_set('UTC');
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    } catch (PDOException $e) {
        safeLogException('db_connect', $e);
        sendError('Database connection unavailable. Please try again later.', 503, 'DB_UNAVAILABLE');
    }

    // Unreachable; satisfies static analyzers
    throw new RuntimeException('Database unavailable');
}
