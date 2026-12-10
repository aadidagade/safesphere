<?php
// backend/helpers/rate_limit.php - MySQL-backed fixed/sliding window rate limiter for auth & abuse-sensitive endpoints

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

function getClientIpAddress(): string
{
    $raw = (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $clean = trim($raw);
    return $clean !== '' ? substr($clean, 0, 45) : '127.0.0.1';
}

function buildRateLimitBucketKey(string $scope, string $subject): string
{
    $cleanScope = preg_replace('/[^A-Za-z0-9_.:-]/', '_', $scope) ?: 'default';
    return substr($cleanScope . ':' . hash('sha256', strtolower(trim($subject))), 0, 160);
}

/**
 * Check if a rate-limit bucket is already exhausted WITHOUT incrementing it.
 * Fails cleanly with HTTP 429 RATE_LIMIT_EXCEEDED and Retry-After header when exceeded.
 */
function assertRateLimitNotExceeded(PDO $pdo, string $bucketKey, int $maxAttempts): void
{
    try {
        $stmt = $pdo->prepare("
            SELECT `hit_count`, GREATEST(1, TIMESTAMPDIFF(SECOND, NOW(), `expires_at`)) AS `retry_after`
            FROM `rate_limits`
            WHERE `bucket_key` = ?
              AND `expires_at` > NOW()
            LIMIT 1
        ");
        $stmt->execute([$bucketKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row && (int)$row['hit_count'] >= $maxAttempts) {
            $retryAfter = max(1, (int)$row['retry_after']);
            if (PHP_SAPI !== 'cli' && !headers_sent()) {
                header("Retry-After: {$retryAfter}");
            }
            sendError(
                'Too many attempts. Please wait a moment and try again.',
                429,
                'RATE_LIMIT_EXCEEDED',
                ['retryAfterSeconds' => $retryAfter]
            );
        }
    } catch (Throwable $e) {
        // If rate_limits table is temporarily unavailable, fail open safely rather than breaking health/auth
        error_log('[SafeSphere][rate_limit] ' . $e->getMessage());
    }
}

/**
 * Increment a rate-limit bucket and reject with 429 if limit is exceeded.
 */
function recordRateLimitHit(PDO $pdo, string $bucketKey, int $maxAttempts, int $windowSeconds, bool $enforceNow = true): int
{
    try {
        $safeWindow = max(5, $windowSeconds);
        // Opportunistic prune of stale buckets (<1% probability)
        if (random_int(1, 100) === 1) {
            $pdo->exec("DELETE FROM `rate_limits` WHERE `expires_at` < DATE_SUB(NOW(), INTERVAL 1 DAY)");
        }

        $stmt = $pdo->prepare("
            INSERT INTO `rate_limits` (`bucket_key`, `hit_count`, `window_started_at`, `expires_at`)
            VALUES (?, 1, NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND))
            ON DUPLICATE KEY UPDATE
                `hit_count` = IF(`expires_at` <= NOW(), 1, `hit_count` + 1),
                `window_started_at` = IF(`expires_at` <= NOW(), NOW(), `window_started_at`),
                `expires_at` = IF(`expires_at` <= NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND), `expires_at`)
        ");
        $stmt->execute([$bucketKey, $safeWindow, $safeWindow]);

        $sel = $pdo->prepare("
            SELECT `hit_count`, GREATEST(1, TIMESTAMPDIFF(SECOND, NOW(), `expires_at`)) AS `retry_after`
            FROM `rate_limits`
            WHERE `bucket_key` = ?
            LIMIT 1
        ");
        $sel->execute([$bucketKey]);
        $row = $sel->fetch(PDO::FETCH_ASSOC);
        $hits = $row ? (int)$row['hit_count'] : 1;

        if ($enforceNow && $hits > $maxAttempts) {
            $retryAfter = $row ? max(1, (int)$row['retry_after']) : $safeWindow;
            if (PHP_SAPI !== 'cli' && !headers_sent()) {
                header("Retry-After: {$retryAfter}");
            }
            sendError(
                'Too many requests. Please slow down and try again shortly.',
                429,
                'RATE_LIMIT_EXCEEDED',
                ['retryAfterSeconds' => $retryAfter]
            );
        }

        return $hits;
    } catch (Throwable $e) {
        error_log('[SafeSphere][rate_limit] ' . $e->getMessage());
        return 0;
    }
}

function clearRateLimitBucket(PDO $pdo, string $bucketKey): void
{
    try {
        $pdo->prepare("DELETE FROM `rate_limits` WHERE `bucket_key` = ?")->execute([$bucketKey]);
    } catch (Throwable $e) {
        error_log('[SafeSphere][rate_limit] ' . $e->getMessage());
    }
}
