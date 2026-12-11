<?php
// backend/workers/maintenance.php - Scheduled Maintenance Task Runner (CLI only)
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/bootstrap.php';

try {
    $pdo = getDbConnection();

    // 1. Prune expired/revoked sessions older than 7 days
    $delSessions = $pdo->exec("
        DELETE FROM `user_sessions`
        WHERE (`expires_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY))
           OR (`revoked_at` IS NOT NULL AND `revoked_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY))
    ");

    // 2. Prune expired or used verification tokens older than 1 day
    $delTokens = $pdo->exec("
        DELETE FROM `verification_tokens`
        WHERE (`expires_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY))
           OR (`used_at` IS NOT NULL AND `used_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY))
    ");

    // 3. Prune expired rate-limit buckets
    $delRates = 0;
    try {
        $delRates = $pdo->exec("
            DELETE FROM `rate_limit_buckets`
            WHERE `reset_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)
        ");
    } catch (Throwable $ignore) {
    }

    // 4. Auto-close abandoned screen-time sessions
    $closedScreenSessions = 0;
    if (function_exists('autoCloseStaleScreenTimeSessions')) {
        $closedScreenSessions = (int)autoCloseStaleScreenTimeSessions($pdo);
    }

    echo json_encode([
        'worker' => 'maintenance',
        'prunedSessions' => (int)$delSessions,
        'prunedVerificationTokens' => (int)$delTokens,
        'prunedRateBuckets' => (int)$delRates,
        'closedStaleScreenSessions' => $closedScreenSessions,
        'ts' => gmdate('c'),
    ], JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    safeLogException('maintenance_worker', $e);
    exit(1);
}
