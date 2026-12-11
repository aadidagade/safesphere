<?php
// backend/api/monitoring.php - Token-gated operational & queue monitoring endpoint (zero PII/secrets)
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

$expectedToken = trim((string)envValue('MONITORING_TOKEN', ''));
$providedToken = trim((string)($_SERVER['HTTP_X_MONITORING_TOKEN'] ?? ''));

if ($expectedToken === '') {
    sendError('Monitoring endpoint is not configured.', 503, 'MONITORING_UNCONFIGURED');
}
if ($providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
    sendError('Unauthorized monitoring access.', 401, 'UNAUTHORIZED_MONITORING');
}

try {
    $pdo = getDbConnection();
    $metrics = collectOperationalMetrics($pdo);
    sendSuccess('Operational metrics retrieved.', $metrics);
} catch (Throwable $e) {
    safeLogException('monitoring_endpoint', $e);
    sendError('Failed to collect operational metrics.', 503, 'MONITORING_ERROR');
}
