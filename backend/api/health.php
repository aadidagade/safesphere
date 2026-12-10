<?php
// backend/api/health.php - Public API & database health check
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $stmt = $pdo->query("SELECT 1");
    $stmt->fetchColumn();

    sendSuccess('SafeSphere PHP MySQL API is operational.', [
        'status' => 'healthy',
        'database' => 'connected',
        'php_version' => PHP_VERSION,
        'timestamp' => date('c'),
    ]);
} catch (Throwable $e) {
    safeLogException('health', $e);
    sendError('Service unavailable.', 503, 'SERVICE_UNAVAILABLE');
}
