<?php
// backend/workers/analysis_worker.php - Persistent Safety Analysis Queue Worker (CLI only)
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/bootstrap.php';

$options = getopt('', ['once', 'sleep:', 'batch:']);
$runOnce = isset($options['once']);
$sleepSec = max(1, min(60, (int)($options['sleep'] ?? 5)));
$batchSize = max(1, min(50, (int)($options['batch'] ?? 10)));
$stuckSeconds = max(60, envInt('ANALYSIS_STUCK_SECONDS', 300));

function recoverStuckAnalysisJobs(PDO $pdo, int $stuckSeconds): array
{
    // Re-queue jobs stuck in 'processing' if retries remain
    $requeue = $pdo->prepare("
        UPDATE `safety_analysis_jobs`
        SET `job_status` = 'pending',
            `error_category` = 'WORKER_RECOVERED_STUCK',
            `error_message` = 'Recovered from stale processing state after worker interruption.'
        WHERE `job_status` = 'processing'
          AND `updated_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? SECOND)
          AND `attempt_count` < `max_attempts`
    ");
    $requeue->execute([$stuckSeconds]);
    $requeuedCount = $requeue->rowCount();

    // Mark permanently stuck jobs that exhausted retries as failed
    $fail = $pdo->prepare("
        UPDATE `safety_analysis_jobs`
        SET `job_status` = 'failed',
            `error_code` = 'STUCK_TIMEOUT',
            `error_category` = 'STUCK_TIMEOUT',
            `error_message` = 'Job exceeded stuck processing threshold and max retry attempts.',
            `processed_at` = UTC_TIMESTAMP()
        WHERE `job_status` = 'processing'
          AND `updated_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? SECOND)
          AND `attempt_count` >= `max_attempts`
    ");
    $fail->execute([$stuckSeconds]);
    $failedCount = $fail->rowCount();

    return ['requeued' => $requeuedCount, 'failed' => $failedCount];
}

do {
    try {
        $pdo = getDbConnection();
        $recovered = recoverStuckAnalysisJobs($pdo, $stuckSeconds);
        $worker = new DatabaseAnalysisWorker($pdo);
        $processed = $worker->processPendingJobs($batchSize);

        $summary = [
            'worker' => 'analysis_worker',
            'recovered' => $recovered,
            'processedCount' => count($processed),
            'ts' => gmdate('c'),
        ];
        echo json_encode($summary, JSON_UNESCAPED_SLASHES) . PHP_EOL;
    } catch (Throwable $e) {
        safeLogException('analysis_worker', $e);
    }

    if ($runOnce) {
        break;
    }
    sleep($sleepSec);
} while (true);
