<?php
// backend/helpers/safety/AnalysisQueueService.php - Persistent analysis job queue, worker interface, retries & idempotency

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

interface AnalysisWorkerInterface
{
    /**
     * @return array<string, mixed>
     */
    public function processJob(string $jobId, ?SafetyProviderInterface $providerOverride = null): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function processPendingJobs(int $limit = 10, ?SafetyProviderInterface $providerOverride = null): array;
}

class AnalysisQueueService
{
    public function enqueueMessageJob(
        PDO $pdo,
        string $childId,
        string $messageId,
        ?string $idempotencyKey = null,
        string $purpose = 'message_safety',
        ?string $plaintextForHash = null,
        ?array $configOverride = null
    ): array {
        $runtime = SafetyRuleEngine::getRuntimeConfig($configOverride);
        $cleanKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? substr(trim($idempotencyKey), 0, 128)
            : hash('sha256', "msg|{$childId}|{$messageId}|{$purpose}");

        $dupStmt = $pdo->prepare("SELECT * FROM `safety_analysis_jobs` WHERE `idempotency_key` = ? LIMIT 1");
        $dupStmt->execute([$cleanKey]);
        $existing = $dupStmt->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            return [
                'duplicate' => true,
                'job' => $this->formatJobDto($existing),
            ];
        }

        $mode = (string)$runtime['mode'];
        $provider = (string)$runtime['provider'];
        $maxAttempts = (int)$runtime['maxRetries'];
        $contentHash = $plaintextForHash !== null ? hash('sha256', $plaintextForHash) : null;
        $jobId = 'ajob_' . bin2hex(random_bytes(8));

        if ($mode === 'disabled') {
            $status = 'skipped';
            $isMock = 0;
            $errorCategory = 'ANALYSIS_DISABLED';
            $errorMessage = 'Safety analysis is disabled by configuration; no provider invoked.';
            $processedAt = date('Y-m-d H:i:s');
            $version = 'disabled';
        } else {
            $status = 'pending';
            $isMock = ($mode === 'mock') ? 1 : 0;
            $errorCategory = null;
            $errorMessage = null;
            $processedAt = null;
            $version = ($mode === 'mock') ? 'mock-v1.0-dev' : 'v1-stub';
        }

        $ins = $pdo->prepare("
            INSERT INTO `safety_analysis_jobs`
            (`id`, `idempotency_key`, `child_id`, `content_type`, `content_id`, `content_hash`,
             `job_status`, `provider_id`, `analysis_mode`, `analysis_purpose`, `analysis_version`, `is_mock`,
             `attempt_count`, `max_attempts`, `error_code`, `error_category`, `error_message`, `processed_at`)
            VALUES (?, ?, ?, 'message', ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?)
        ");
        $ins->execute([
            $jobId,
            $cleanKey,
            $childId,
            $messageId,
            $contentHash,
            $status,
            $provider,
            $mode,
            substr($purpose, 0, 64),
            $version,
            $isMock,
            $maxAttempts,
            $errorCategory,
            $errorCategory,
            $errorMessage,
            $processedAt,
        ]);

        $sel = $pdo->prepare("SELECT * FROM `safety_analysis_jobs` WHERE `id` = ? LIMIT 1");
        $sel->execute([$jobId]);
        $created = $sel->fetch(PDO::FETCH_ASSOC);

        return [
            'duplicate' => false,
            'job' => $this->formatJobDto($created ?: []),
        ];
    }

    public function cancelJob(PDO $pdo, string $jobId, string $reason = 'Cancelled by operator or policy'): bool
    {
        $upd = $pdo->prepare("
            UPDATE `safety_analysis_jobs`
            SET `job_status` = 'cancelled',
                `cancelled_at` = NOW(),
                `error_category` = 'CANCELLED',
                `error_message` = ?
            WHERE `id` = ?
              AND `job_status` IN ('pending', 'queued', 'failed')
              AND `deleted_at` IS NULL
        ");
        $upd->execute([substr($reason, 0, 255), $jobId]);
        return $upd->rowCount() > 0;
    }

    public function getQueueSummaryForChildren(PDO $pdo, array $childIds): array
    {
        $summary = [
            'pending' => 0,
            'processing' => 0,
            'completed' => 0,
            'failed' => 0,
            'skipped' => 0,
            'cancelled' => 0,
        ];
        if (empty($childIds)) {
            return $summary;
        }
        $placeholders = implode(',', array_fill(0, count($childIds), '?'));
        $stmt = $pdo->prepare("
            SELECT `job_status`, COUNT(*) AS `cnt`
            FROM `safety_analysis_jobs`
            WHERE `child_id` IN ({$placeholders})
              AND `deleted_at` IS NULL
            GROUP BY `job_status`
        ");
        $stmt->execute($childIds);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $st = strtolower((string)$row['job_status']);
            if ($st === 'queued') {
                $st = 'pending';
            } elseif ($st === 'disabled') {
                $st = 'skipped';
            }
            if (array_key_exists($st, $summary)) {
                $summary[$st] += (int)$row['cnt'];
            }
        }
        return $summary;
    }

    public function formatJobDto(array $row): array
    {
        return [
            'id' => (string)($row['id'] ?? ''),
            'idempotencyKey' => $row['idempotency_key'] ?? null,
            'childId' => (string)($row['child_id'] ?? ''),
            'contentType' => (string)($row['content_type'] ?? 'message'),
            'contentId' => (string)($row['content_id'] ?? ''),
            'status' => (string)($row['job_status'] ?? 'skipped'),
            'providerId' => (string)($row['provider_id'] ?? 'none'),
            'mode' => (string)($row['analysis_mode'] ?? 'disabled'),
            'purpose' => (string)($row['analysis_purpose'] ?? 'message_safety'),
            'isMock' => (bool)($row['is_mock'] ?? false),
            'attemptCount' => (int)($row['attempt_count'] ?? 0),
            'maxAttempts' => (int)($row['max_attempts'] ?? 3),
            'errorCategory' => $row['error_category'] ?? null,
            'errorMessage' => $row['error_message'] ?? null,
            'createdAt' => $row['created_at'] ?? null,
            'processedAt' => $row['processed_at'] ?? null,
        ];
    }
}

class DatabaseAnalysisWorker implements AnalysisWorkerInterface
{
    private PDO $pdo;

    /** @var array<string, mixed>|null */
    private ?array $configOverride;

    public function __construct(PDO $pdo, ?array $configOverride = null)
    {
        $this->pdo = $pdo;
        $this->configOverride = $configOverride;
    }

    private function resolveProvider(string $mode, string $providerId): SafetyProviderInterface
    {
        if ($mode === 'mock') {
            return new MockSafetyProvider();
        }
        if ($mode === 'provider') {
            return new FutureExternalAIProviderAdapter($providerId);
        }
        throw new RuntimeException('Safety analysis is disabled (ANALYSIS_DISABLED).');
    }

    private function classifyErrorCategory(Throwable $e): string
    {
        $msg = strtoupper($e->getMessage());
        if (str_contains($msg, 'INVALID_PROVIDER_RESPONSE') || $e instanceof InvalidArgumentException) {
            return 'INVALID_PROVIDER_RESPONSE';
        }
        if (str_contains($msg, 'PROVIDER_NOT_CONFIGURED')) {
            return 'PROVIDER_NOT_CONFIGURED';
        }
        if (str_contains($msg, 'ANALYSIS_DISABLED')) {
            return 'ANALYSIS_DISABLED';
        }
        return 'PROVIDER_EXECUTION_ERROR';
    }

    public function processJob(string $jobId, ?SafetyProviderInterface $providerOverride = null): array
    {
        $sel = $this->pdo->prepare("SELECT * FROM `safety_analysis_jobs` WHERE `id` = ? AND `deleted_at` IS NULL LIMIT 1");
        $sel->execute([$jobId]);
        $job = $sel->fetch(PDO::FETCH_ASSOC);

        if (!$job) {
            throw new RuntimeException('Analysis job not found.');
        }

        $currentStatus = (string)$job['job_status'];
        if (in_array($currentStatus, ['completed', 'skipped', 'cancelled'], true)) {
            return ['status' => $currentStatus, 'jobId' => $jobId, 'skippedProcessing' => true];
        }

        $attemptCount = (int)$job['attempt_count'];
        $maxAttempts = max(1, (int)($job['max_attempts'] ?? 3));
        if ($attemptCount >= $maxAttempts) {
            $this->pdo->prepare("
                UPDATE `safety_analysis_jobs`
                SET `job_status` = 'failed',
                    `error_category` = 'EXHAUSTED_RETRIES',
                    `error_message` = 'Maximum retry attempts exceeded.',
                    `next_retry_at` = NULL
                WHERE `id` = ?
            ")->execute([$jobId]);
            return ['status' => 'failed', 'jobId' => $jobId, 'errorCategory' => 'EXHAUSTED_RETRIES'];
        }

        $runtime = SafetyRuleEngine::getRuntimeConfig($this->configOverride);
        if (($runtime['mode'] ?? 'disabled') === 'disabled' && $providerOverride === null) {
            $this->pdo->prepare("
                UPDATE `safety_analysis_jobs`
                SET `job_status` = 'skipped',
                    `error_category` = 'ANALYSIS_DISABLED',
                    `error_message` = 'Safety analysis disabled before execution.',
                    `processed_at` = NOW()
                WHERE `id` = ?
            ")->execute([$jobId]);
            return ['status' => 'skipped', 'jobId' => $jobId, 'errorCategory' => 'ANALYSIS_DISABLED'];
        }

        // PENDING / retryable FAILED -> PROCESSING
        $nextAttempt = $attemptCount + 1;
        $this->pdo->prepare("
            UPDATE `safety_analysis_jobs`
            SET `job_status` = 'processing',
                `attempt_count` = ?,
                `started_at` = COALESCE(`started_at`, NOW()),
                `error_code` = NULL,
                `error_category` = NULL,
                `error_message` = NULL
            WHERE `id` = ?
        ")->execute([$nextAttempt, $jobId]);

        try {
            $mode = (string)$runtime['mode'];
            $provider = $providerOverride ?? $this->resolveProvider($mode, (string)$job['provider_id']);

            $ctxBuilder = new ContextBuilderService();
            $request = $ctxBuilder->buildMessageAnalysisRequest(
                $this->pdo,
                (string)$job['content_id'],
                (string)$job['child_id'],
                (string)($job['analysis_purpose'] ?: 'message_safety'),
                null,
                $this->configOverride
            );

            $rawResponse = $provider->analyze($request);
            $normalizer = new AnalysisResultNormalizer();
            $normalized = $normalizer->normalize($rawResponse, $request, $provider);

            $resultId = 'sar_' . bin2hex(random_bytes(8));
            $this->pdo->prepare("
                INSERT INTO `safety_analysis_results`
                (`id`, `job_id`, `child_id`, `content_type`, `content_id`, `provider_id`, `analysis_version`, `model_version`,
                 `is_mock`, `risk_detected`, `risk_category`, `severity`, `confidence_score`, `explanation`,
                 `signal_references`, `recommended_action`, `processing_meta_json`, `review_status`)
                VALUES (?, ?, ?, 'message', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'unreviewed')
            ")->execute([
                $resultId,
                $jobId,
                (string)$job['child_id'],
                (string)$job['content_id'],
                $normalized['providerName'],
                substr((string)$normalized['modelVersion'], 0, 32),
                $normalized['modelVersion'],
                $normalized['isMock'] ? 1 : 0,
                $normalized['riskDetected'] ? 1 : 0,
                $normalized['riskCategory'],
                $normalized['severity'],
                $normalized['confidenceScore'],
                $normalized['explanation'],
                json_encode($normalized['evidenceReferences'], JSON_UNESCAPED_UNICODE),
                $normalized['recommendedAction'],
                json_encode($normalized['processingMetadata'], JSON_UNESCAPED_UNICODE),
            ]);

            $safetyEventId = (new SafetyEventService())->escalateNormalizedResultIfNeeded(
                $this->pdo,
                $resultId,
                (string)$job['child_id'],
                $normalized,
                $request,
                (array)($request['applicablePolicy'] ?? [])
            );

            $this->pdo->prepare("
                UPDATE `safety_analysis_jobs`
                SET `job_status` = 'completed',
                    `provider_id` = ?,
                    `analysis_version` = ?,
                    `is_mock` = ?,
                    `next_retry_at` = NULL,
                    `processed_at` = NOW()
                WHERE `id` = ?
            ")->execute([
                $normalized['providerName'],
                substr((string)$normalized['modelVersion'], 0, 32),
                $normalized['isMock'] ? 1 : 0,
                $jobId,
            ]);

            return [
                'status' => 'completed',
                'jobId' => $jobId,
                'resultId' => $resultId,
                'safetyEventId' => $safetyEventId,
                'attemptCount' => $nextAttempt,
                'normalized' => $normalized,
            ];
        } catch (Throwable $e) {
            $category = $this->classifyErrorCategory($e);
            $hasRetriesLeft = $nextAttempt < $maxAttempts;
            $nextRetrySql = $hasRetriesLeft ? date('Y-m-d H:i:s', time() + (30 * $nextAttempt)) : null;

            $this->pdo->prepare("
                UPDATE `safety_analysis_jobs`
                SET `job_status` = 'failed',
                    `error_code` = ?,
                    `error_category` = ?,
                    `error_message` = ?,
                    `next_retry_at` = ?,
                    `processed_at` = CASE WHEN ? IS NULL THEN NOW() ELSE NULL END
                WHERE `id` = ?
            ")->execute([
                $category,
                $category,
                substr($e->getMessage(), 0, 255),
                $nextRetrySql,
                $nextRetrySql,
                $jobId,
            ]);

            return [
                'status' => 'failed',
                'jobId' => $jobId,
                'attemptCount' => $nextAttempt,
                'retryScheduled' => $hasRetriesLeft,
                'errorCategory' => $category,
                'errorMessage' => $e->getMessage(),
            ];
        }
    }

    public function processPendingJobs(int $limit = 10, ?SafetyProviderInterface $providerOverride = null): array
    {
        $safeLimit = max(1, min(100, $limit));
        $stmt = $this->pdo->prepare("
            SELECT `id`
            FROM `safety_analysis_jobs`
            WHERE `deleted_at` IS NULL
              AND (
                  `job_status` IN ('pending', 'queued')
                  OR (`job_status` = 'failed' AND `attempt_count` < `max_attempts` AND (`next_retry_at` IS NULL OR `next_retry_at` <= NOW()))
              )
            ORDER BY `queued_at` ASC
            LIMIT {$safeLimit}
        ");
        $stmt->execute();
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $results = [];
        foreach ($ids as $jid) {
            $results[] = $this->processJob((string)$jid, $providerOverride);
        }
        return $results;
    }
}
