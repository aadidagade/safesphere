<?php

declare(strict_types=1);

/**
 * Phase 23: Deployment Architecture, Workers, Monitoring & Security Config Tests
 */

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/domain.php';
require_once __DIR__ . '/../helpers/storage_service.php';
require_once __DIR__ . '/../helpers/notification_service.php';
require_once __DIR__ . '/../helpers/safety/SafetyRuleEngine.php';
require_once __DIR__ . '/../helpers/monitoring.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

function assertEq($actual, $expected, string $label): void {
    global $passed, $failed;
    if ($actual === $expected) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label} (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")\n";
    }
}

function httpGet(string $path, array $headers = []): array {
    $base = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:80/api', '/');
    $ch = curl_init($base . '/' . ltrim($path, '/'));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $raw = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $hdrText = substr($raw, 0, $headerSize);
    $bodyText = substr($raw, $headerSize);
    return ['status' => $status, 'headers' => $hdrText, 'body' => json_decode($bodyText, true)];
}

$pdo = getDbConnection();
$stuckJobId = null;

try {
    echo "\n=== Phase 23: Deployment, Workers & Monitoring Tests ===\n";

    // 1. Health & Security Headers
    echo "\n[1] Health check & security headers\n";
    $health = httpGet('health.php');
    assertEq($health['status'], 200, 'GET /api/health.php returns 200');
    assertEq($health['body']['data']['status'] ?? null, 'healthy', 'health.php reports healthy');
    assertEq($health['body']['data']['database'] ?? null, 'connected', 'health.php reports database connected');
    assertTrue(stripos($health['headers'], 'X-Content-Type-Options: nosniff') !== false, 'X-Content-Type-Options: nosniff header present');
    assertTrue(stripos($health['headers'], 'X-Frame-Options: DENY') !== false, 'X-Frame-Options: DENY header present');
    assertTrue(stripos($health['headers'], 'Referrer-Policy: strict-origin-when-cross-origin') !== false, 'Referrer-Policy header present');
    assertTrue(stripos($health['headers'], 'Permissions-Policy:') !== false, 'Permissions-Policy header present');

    // 2. Monitoring Endpoint & Metrics Collection
    echo "\n[2] Monitoring endpoint & privacy-safe metrics\n";
    $configuredToken = trim((string)envValue('MONITORING_TOKEN', ''));
    $unauthMon = httpGet('monitoring.php');
    if ($configuredToken === '') {
        assertEq($unauthMon['status'], 503, 'monitoring.php returns 503 when MONITORING_TOKEN is unconfigured');
    } else {
        assertEq($unauthMon['status'], 401, 'monitoring.php rejects missing X-Monitoring-Token with 401');
        $authMon = httpGet('monitoring.php', ['X-Monitoring-Token: ' . $configuredToken]);
        assertEq($authMon['status'], 200, 'monitoring.php returns 200 with valid X-Monitoring-Token');
    }

    $metrics = collectOperationalMetrics($pdo);
    assertEq($metrics['database']['connected'] ?? false, true, 'collectOperationalMetrics reports DB connected');
    assertTrue(isset($metrics['database']['latencyMs']), 'collectOperationalMetrics reports DB latencyMs');
    assertTrue(isset($metrics['analysisQueue']['stuckProcessing']), 'collectOperationalMetrics tracks stuckProcessing jobs');
    assertTrue(isset($metrics['notifications24h']['failed']), 'collectOperationalMetrics tracks failed notifications');
    assertEq($metrics['aiProvider']['enabled'] ?? true, false, 'AI safety analysis remains disabled by default');
    $metricsJson = json_encode($metrics);
    assertTrue(strpos($metricsJson, 'DEEPSEEK_API_KEY') === false && strpos($metricsJson, 'password_hash') === false, 'Monitoring metrics leak zero secrets');

    // 3. Stuck job recovery & CLI Workers (--once)
    echo "\n[3] Workers & stuck job recovery\n";
    $stuckJobId = 'ajob_p23_stuck_' . bin2hex(random_bytes(4));
    $childStmt = $pdo->query("SELECT id FROM users WHERE role = 'child' LIMIT 1");
    $childId = (string)$childStmt->fetchColumn();
    $pdo->prepare("
        INSERT INTO `safety_analysis_jobs`
        (`id`, `idempotency_key`, `child_id`, `content_type`, `content_id`, `job_status`, `provider_id`, `analysis_mode`, `analysis_purpose`, `attempt_count`, `max_attempts`, `updated_at`)
        VALUES (?, ?, ?, 'message', 'msg_p23_test', 'processing', 'none', 'disabled', 'message_safety', 1, 3, DATE_SUB(UTC_TIMESTAMP(), INTERVAL 600 SECOND))
    ")->execute([$stuckJobId, 'p23_stuck_' . $stuckJobId, $childId]);

    $phpBin = PHP_BINARY;
    $out1 = shell_exec(escapeshellarg($phpBin) . ' ' . escapeshellarg(__DIR__ . '/../workers/analysis_worker.php') . ' --once');
    $dec1 = json_decode(trim((string)$out1), true);
    assertEq($dec1['worker'] ?? null, 'analysis_worker', 'analysis_worker.php --once outputs JSON status');
    assertTrue(($dec1['recovered']['requeued'] ?? 0) >= 1, 'analysis_worker.php recovers stale processing job');

    $jobStatusStmt = $pdo->prepare("SELECT job_status FROM safety_analysis_jobs WHERE id = ?");
    $jobStatusStmt->execute([$stuckJobId]);
    assertEq($jobStatusStmt->fetchColumn(), 'skipped', 'Stuck job recovered and processed to skipped (disabled mode)');

    $out2 = shell_exec(escapeshellarg($phpBin) . ' ' . escapeshellarg(__DIR__ . '/../workers/notification_worker.php') . ' --once');
    $dec2 = json_decode(trim((string)$out2), true);
    assertEq($dec2['worker'] ?? null, 'notification_worker', 'notification_worker.php --once outputs JSON status');
    assertEq($dec2['realDeliveryEnabled'] ?? true, false, 'notification_worker.php keeps realDeliveryEnabled=false in dev');

    $out3 = shell_exec(escapeshellarg($phpBin) . ' ' . escapeshellarg(__DIR__ . '/../workers/maintenance.php'));
    $dec3 = json_decode(trim((string)$out3), true);
    assertEq($dec3['worker'] ?? null, 'maintenance', 'maintenance.php outputs JSON summary');

    // 4. Environment templates & deploy files exist
    echo "\n[4] Environment templates & deploy artifacts\n";
    $root = dirname(__DIR__, 2);
    assertTrue(is_file($root . '/.env.development.example'), '.env.development.example exists');
    assertTrue(is_file($root . '/.env.staging.example'), '.env.staging.example exists');
    assertTrue(is_file($root . '/.env.production.example'), '.env.production.example exists');
    assertTrue(is_file($root . '/deploy/nginx/safesphere.conf'), 'deploy/nginx/safesphere.conf exists');
    assertTrue(is_file($root . '/deploy/php/php-production.ini'), 'deploy/php/php-production.ini exists');
    assertTrue(is_file($root . '/deploy/scripts/backup.sh'), 'deploy/scripts/backup.sh exists');
    assertTrue(is_file($root . '/deploy/scripts/restore.sh'), 'deploy/scripts/restore.sh exists');
    assertTrue(is_file($root . '/docs/PRODUCTION_DEPLOYMENT.md'), 'docs/PRODUCTION_DEPLOYMENT.md exists');
    assertTrue(is_file($root . '/docs/ENVIRONMENT_CONFIGURATION.md'), 'docs/ENVIRONMENT_CONFIGURATION.md exists');
    assertTrue(is_file($root . '/docs/BACKUP_AND_RECOVERY.md'), 'docs/BACKUP_AND_RECOVERY.md exists');
    assertTrue(is_file($root . '/docs/MONITORING.md'), 'docs/MONITORING.md exists');

} finally {
    if ($stuckJobId !== null) {
        $pdo->prepare("DELETE FROM safety_analysis_jobs WHERE id = ?")->execute([$stuckJobId]);
    }
}

echo "\n=== Phase 23 Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
