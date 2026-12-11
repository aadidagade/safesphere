<?php
// backend/helpers/monitoring.php - Privacy-safe operational monitoring, queue & provider health helpers

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

function initApiLatencyMonitor(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    $start = microtime(true);
    register_shutdown_function(static function () use ($start): void {
        $durationMs = round((microtime(true) - $start) * 1000, 2);
        $threshold = max(50, envInt('API_SLOW_THRESHOLD_MS', 1000));
        $logAll = envBool('API_LATENCY_LOG', false);
        if (!$logAll && $durationMs < $threshold) {
            return;
        }
        $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'unknown'));
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $status = http_response_code() ?: 200;
        // Never log query strings, headers, cookies, tokens, or message contents
        error_log(json_encode([
            'event' => 'api_latency',
            'endpoint' => $script,
            'method' => $method,
            'status' => $status,
            'durationMs' => $durationMs,
            'slow' => $durationMs >= $threshold,
            'ts' => gmdate('c'),
        ], JSON_UNESCAPED_SLASHES));
    });
}

/**
 * Collect privacy-safe operational metrics for DB, queues, storage, notifications, and DeepSeek availability.
 * Never returns private message bodies, user PII, or API credentials.
 */
function collectOperationalMetrics(PDO $pdo): array
{
    $dbStart = microtime(true);
    $pdo->query('SELECT 1')->fetchColumn();
    $dbLatencyMs = round((microtime(true) - $dbStart) * 1000, 2);

    $stuckThresholdSec = max(60, envInt('ANALYSIS_STUCK_SECONDS', 300));

    // 1. Analysis queue metrics
    $analysisQueue = [
        'pending' => 0,
        'processing' => 0,
        'completed' => 0,
        'failed' => 0,
        'skipped' => 0,
        'cancelled' => 0,
        'stuckProcessing' => 0,
    ];
    try {
        $qStmt = $pdo->query("
            SELECT `job_status`, COUNT(*) AS cnt
            FROM `safety_analysis_jobs`
            GROUP BY `job_status`
        ");
        foreach ($qStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $st = (string)$row['job_status'];
            if (array_key_exists($st, $analysisQueue)) {
                $analysisQueue[$st] = (int)$row['cnt'];
            }
        }
        $stuckStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM `safety_analysis_jobs`
            WHERE `job_status` = 'processing'
              AND `updated_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? SECOND)
        ");
        $stuckStmt->execute([$stuckThresholdSec]);
        $analysisQueue['stuckProcessing'] = (int)$stuckStmt->fetchColumn();
    } catch (Throwable $e) {
        safeLogException('monitoring_analysis_queue', $e);
    }

    // 2. Notification delivery metrics (last 24h)
    $notifications24h = [
        'sent' => 0,
        'accepted' => 0,
        'failed' => 0,
        'simulated' => 0,
        'suppressed' => 0,
    ];
    try {
        $nStmt = $pdo->query("
            SELECT `status`, COUNT(*) AS cnt
            FROM `notification_delivery_logs`
            WHERE `created_at` >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
            GROUP BY `status`
        ");
        foreach ($nStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $st = (string)$row['status'];
            if (array_key_exists($st, $notifications24h)) {
                $notifications24h[$st] = (int)$row['cnt'];
            }
        }
    } catch (Throwable $e) {
        safeLogException('monitoring_notifications', $e);
    }

    // 3. DeepSeek / AI provider availability (metadata only, never keys or prompts)
    $aiRuntime = class_exists('SafetyRuleEngine') ? SafetyRuleEngine::getRuntimeConfig() : [
        'enabled' => false,
        'mode' => 'disabled',
        'provider' => 'none',
    ];
    $aiUsage24h = [
        'totalCalls' => 0,
        'failedCalls' => 0,
        'avgLatencyMs' => 0.0,
        'totalTokens' => 0,
    ];
    try {
        $aStmt = $pdo->query("
            SELECT
                COUNT(*) AS total_calls,
                SUM(CASE WHEN `success` = 0 THEN 1 ELSE 0 END) AS failed_calls,
                COALESCE(AVG(`latency_ms`), 0) AS avg_latency_ms,
                COALESCE(SUM(`total_tokens`), 0) AS total_tokens
            FROM `safety_analysis_usage_logs`
            WHERE `created_at` >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
        ");
        $row = $aStmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $aiUsage24h = [
                'totalCalls' => (int)$row['total_calls'],
                'failedCalls' => (int)$row['failed_calls'],
                'avgLatencyMs' => round((float)$row['avg_latency_ms'], 2),
                'totalTokens' => (int)$row['total_tokens'],
            ];
        }
    } catch (Throwable $e) {
        safeLogException('monitoring_ai_usage', $e);
    }

    // 4. Private storage health
    $storageStatus = ['driver' => 'unknown', 'writable' => false, 'freeBytes' => null];
    try {
        $driver = getFileStorageDriver();
        $storageStatus['driver'] = $driver->getDriverName();
        if (method_exists($driver, 'getRootDir')) {
            $rootDir = $driver->getRootDir();
            $storageStatus['writable'] = is_dir($rootDir) && is_writable($rootDir);
            if (is_dir($rootDir)) {
                $free = @disk_free_space($rootDir);
                $storageStatus['freeBytes'] = $free !== false ? (int)$free : null;
            }
        }
    } catch (Throwable $e) {
        safeLogException('monitoring_storage', $e);
    }

    return [
        'environment' => envValue('APP_ENV', 'development'),
        'timestamp' => gmdate('c'),
        'database' => [
            'connected' => true,
            'latencyMs' => $dbLatencyMs,
        ],
        'storage' => $storageStatus,
        'analysisQueue' => $analysisQueue,
        'notifications24h' => $notifications24h,
        'aiProvider' => [
            'enabled' => (bool)($aiRuntime['enabled'] ?? false),
            'mode' => (string)($aiRuntime['mode'] ?? 'disabled'),
            'provider' => (string)($aiRuntime['provider'] ?? 'none'),
            'realDeliveryEnabled' => class_exists('NotificationDispatcher') ? NotificationDispatcher::isRealDeliveryEnabled() : false,
            'usage24h' => $aiUsage24h,
        ],
    ];
}
