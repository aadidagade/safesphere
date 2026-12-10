<?php
// backend/setup_db.php - Initialize SafeSphere schema from environment configuration (CLI only)

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

require_once __DIR__ . '/config/env.php';
loadSafeSphereEnv();

$host = envValue('DB_HOST');
$port = envInt('DB_PORT', 3306);
$user = envValue('DB_USER');
$pass = envValue('DB_PASS', '');

if (empty($host) || empty($user)) {
    fwrite(STDERR, "ERROR: DB_HOST and DB_USER must be set in .env before running setup.\n");
    exit(1);
}

try {
    $dsn = "mysql:host={$host};port={$port};charset=utf8mb4";
    $pdo = new PDO($dsn, $user, (string)$pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $sql = file_get_contents(__DIR__ . '/database.sql');
    if ($sql === false) {
        throw new RuntimeException('Unable to read database.sql');
    }

    $pdo->exec($sql);
    echo "SUCCESS: Database schema verified successfully.\n";

    $dbName = envValue('DB_NAME', 'safesphere');
    $stmt = $pdo->query("SELECT COUNT(*) FROM `{$dbName}`.`users`");
    echo "Existing users in DB: " . (int)$stmt->fetchColumn() . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Setup failed: " . $e->getMessage() . "\n");
    exit(1);
}
