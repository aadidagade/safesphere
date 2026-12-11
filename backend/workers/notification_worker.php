<?php
// backend/workers/notification_worker.php - Persistent SOS & Notification Retry Worker (CLI only)
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/bootstrap.php';

$options = getopt('', ['once', 'sleep:', 'batch:']);
$runOnce = isset($options['once']);
$sleepSec = max(2, min(120, (int)($options['sleep'] ?? 10)));
$batchSize = max(1, min(50, (int)($options['batch'] ?? 10)));

do {
    try {
        $pdo = getDbConnection();
        $dispatcher = new NotificationDispatcher($pdo);

        // Find open SOS requests with failed or pending dispatches (respecting max 3 attempts)
        $stmt = $pdo->prepare("
            SELECT sr.`id`
            FROM `sos_requests` sr
            INNER JOIN `sos_dispatch_logs` dl ON dl.`sos_request_id` = sr.`id`
            WHERE sr.`status` IN ('dispatch_pending', 'failed')
              AND dl.`status` = 'failed'
              AND dl.`attempt_number` < 3
            GROUP BY sr.`id`, sr.`created_at`
            ORDER BY sr.`created_at` ASC
            LIMIT ?
        ");
        $stmt->bindValue(1, $batchSize, PDO::PARAM_INT);
        $stmt->execute();
        $sosIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $retriedRequests = 0;
        $succeededDispatches = 0;
        foreach ($sosIds as $sosId) {
            $res = $dispatcher->retryFailedDispatches((string)$sosId);
            $retriedRequests++;
            $succeededDispatches += (int)($res['succeededCount'] ?? 0);
        }

        echo json_encode([
            'worker' => 'notification_worker',
            'realDeliveryEnabled' => NotificationDispatcher::isRealDeliveryEnabled(),
            'retriedSosRequests' => $retriedRequests,
            'succeededDispatches' => $succeededDispatches,
            'ts' => gmdate('c'),
        ], JSON_UNESCAPED_SLASHES) . PHP_EOL;
    } catch (Throwable $e) {
        safeLogException('notification_worker', $e);
    }

    if ($runOnce) {
        break;
    }
    sleep($sleepSec);
} while (true);
