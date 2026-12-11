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
            $normalizedId = strtolower(trim($providerId));
            if (in_array($normalizedId, ['deepseek', 'deepseek_safety_provider'], true)) {
                return new DeepSeekSafetyProvider();
            }
            return new FutureExternalAIProviderAdapter($providerId);
        }
        return new DisabledSafetyProvider();
    }

    private function classifyErrorCategory(Throwable $e): string
    {
        $msg = strtoupper($e->getMessage());
        $knownCategories = [
            'INVALID_PROVIDER_RESPONSE',
            'MISSING_API_KEY',
            'AUTHENTICATION_FAILED',
            'RATE_LIMITED',
            'TIMEOUT',
            'CONNECTION_ERROR',
            'HTTP_5XX',
            'HTTP_4XX',
            'INVALID_JSON_RESPONSE',
            'EMPTY_MODEL_CONTENT',
            'PROVIDER_NOT_CONFIGURED',
            'ANALYSIS_DISABLED',
        ];
        foreach ($knownCategories as $cat) {
            if (str_contains($msg, $cat)) {
                return $cat;
            }
        }
        if ($e instanceof InvalidArgumentException) {
            return 'INVALID_PROVIDER_RESPONSE';
        }
        return 'PROVIDER_EXECUTION_ERROR';
    }

    private function recordUsageMetric(
        string $jobId,
        ?SafetyProviderInterface $provider,
        ?string $overrideErrorCategory = null
    ): void {
        if (!($provider instanceof DeepSeekSafetyProvider)) {
            return;
        }
        $metric = $provider->getLastUsageMetric();
        if (!is_array($metric)) {
            return;
        }
        $success = $overrideErrorCategory !== null ? 0 : (!empty($metric['success']) ? 1 : 0);
        $errorCat = $overrideErrorCategory ?? ($metric['errorCategory'] ?? null);
        try {
            $this->pdo->prepare("
                INSERT INTO `safety_analysis_usage_logs`
                (`id`, `correlation_id`, `job_id`, `provider`, `model`, `request_timestamp`,
                 `input_tokens`, `output_tokens`, `total_tokens`, `latency_ms`,
                 `success`, `error_category`, `http_status`, `estimated_cost_usd`)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([
                'usg_' . bin2hex(random_bytes(8)),
                substr((string)($metric['correlationId'] ?? ''), 0, 64),
                $jobId,
                substr((string)($metric['provider'] ?? 'deepseek'), 0, 64),
                substr((string)($metric['model'] ?? 'deepseek-flash'), 0, 64),
                (string)($metric['requestTimestamp'] ?? gmdate('Y-m-d H:i:s')),
                max(0, (int)($metric['inputTokens'] ?? 0)),
                max(0, (int)($metric['outputTokens'] ?? 0)),
                max(0, (int)($metric['totalTokens'] ?? 0)),
                max(0, (int)($metric['latencyMs'] ?? 0)),
                $success,
                $errorCat !== null ? substr((string)$errorCat, 0, 64) : null,
                isset($metric['httpStatus']) ? (int)$metric['httpStatus'] : null,
                $metric['estimatedCostUsd'] ?? null,
            ]);
        } catch (Throwable $ignore) {
            // Usage telemetry must never break job processing or message delivery
        }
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

        $provider = null;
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

            $ruleEngine = new SafetyRuleEngine();
            $preScreening = $ruleEngine->preScreen($request, $this->pdo);
            $request['preScreening'] = $preScreening;

            $rawResponse = $provider->analyze($request);
            $normalizer = new AnalysisResultNormalizer();
            $normalized = $normalizer->normalize($rawResponse, $request, $provider);
            $this->recordUsageMetric($jobId, $provider, null);

            $policy = (array)($request['applicablePolicy'] ?? []);
            $peerId = (string)($request['conversationRef']['peerId'] ?? '');
            $historyContext = [
                'escalationProgression' => (string)($request['contextualIndicators']['escalationProgression'] ?? 'none'),
                'recentEscalation' => in_array((string)($request['contextualIndicators']['escalationProgression'] ?? 'none'), ['gradual_escalation', 'sudden_shift', 'repeated_pattern'], true),
                'repeatedIncidentsCount' => 0,
                'priorConfirmedEventsCount' => 0,
                'priorFalsePositiveCount' => 0,
            ];
            try {
                $histStmt = $this->pdo->prepare("
                    SELECT
                        SUM(CASE WHEN `review_workflow_status` IN ('new', 'under_review', 'escalated', 'resolved') THEN 1 ELSE 0 END) AS `active_or_confirmed`,
                        SUM(CASE WHEN `review_workflow_status` = 'false_positive' THEN 1 ELSE 0 END) AS `fp_count`
                    FROM `safety_events`
                    WHERE `child_id` = ?
                      AND `related_contact_id` <=> ?
                      AND `deleted_at` IS NULL
                      AND `created_at` >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                ");
                $histStmt->execute([(string)$job['child_id'], $peerId !== '' ? $peerId : null]);
                $histRow = $histStmt->fetch(PDO::FETCH_ASSOC);
                if ($histRow) {
                    $historyContext['repeatedIncidentsCount'] = (int)($histRow['active_or_confirmed'] ?? 0);
                    $historyContext['priorConfirmedEventsCount'] = (int)($histRow['active_or_confirmed'] ?? 0);
                    $historyContext['priorFalsePositiveCount'] = (int)($histRow['fp_count'] ?? 0);
                }
            } catch (Throwable $ignore) {
                // Keep safe zero history defaults if columns unavailable
            }

            $riskScoreResult = $ruleEngine->scoreRisk($normalized, $preScreening, $policy, $historyContext);

            $resultId = 'sar_' . bin2hex(random_bytes(8));
            $this->pdo->prepare("
                INSERT INTO `safety_analysis_results`
                (`id`, `job_id`, `child_id`, `content_type`, `content_id`, `provider_id`, `analysis_version`, `model_version`,
                 `is_mock`, `risk_detected`, `risk_category`, `severity`, `confidence_score`, `risk_score`, `explanation`,
                 `signal_references`, `signals_json`, `recommended_action`, `recommended_review`, `processing_meta_json`, `review_status`)
                VALUES (?, ?, ?, 'message', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'unreviewed')
            ")->execute([
                $resultId,
                $jobId,
                (string)$job['child_id'],
                (string)$job['content_id'],
                $normalized['providerName'],
                substr((string)($normalized['analysis_version'] ?? $normalized['modelVersion']), 0, 32),
                $normalized['modelVersion'],
                $normalized['isMock'] ? 1 : 0,
                $normalized['riskDetected'] ? 1 : 0,
                $normalized['category'],
                (string)($normalized['severityLower'] ?? strtolower((string)$normalized['severity'])),
                $normalized['confidenceScore'],
                (int)($riskScoreResult['riskScore'] ?? 0),
                $normalized['explanation'],
                json_encode($normalized['evidenceReferences'], JSON_UNESCAPED_UNICODE),
                json_encode($normalized['signals'] ?? [], JSON_UNESCAPED_UNICODE),
                $normalized['recommendedAction'],
                !empty($normalized['recommended_review']) ? 1 : 0,
                json_encode($normalized['processingMetadata'], JSON_UNESCAPED_UNICODE),
            ]);

            $safetyEventService = new SafetyEventService();
            $safetyEventId = $safetyEventService->escalateNormalizedResultIfNeeded(
                $this->pdo,
                $resultId,
                (string)$job['child_id'],
                $normalized,
                $request,
                $policy,
                $riskScoreResult
            );

            // Also protect the receiving child when interpersonal risks (grooming, threats, bullying, coercion, PII extraction, or coercive self-harm threats) target them
            $peerIdForTarget = (string)($request['conversationRef']['peerId'] ?? '');
            $canonicalCatForTarget = strtoupper((string)($normalized['category'] ?? 'NONE'));
            $msgExcerptLower = strtolower((string)($request['messageRef']['excerpt'] ?? ''));
            $isCoerciveSelfHarmThreat = ($canonicalCatForTarget === 'SELF_HARM_CONCERN') && (
                str_contains($msgExcerptLower, 'if you stop talking')
                || str_contains($msgExcerptLower, 'if you tell')
                || str_contains($msgExcerptLower, 'if you refuse')
                || str_contains($msgExcerptLower, 'it will be on you')
                || str_contains($msgExcerptLower, 'because of you')
                || str_contains($msgExcerptLower, 'have to comply')
                || str_contains($msgExcerptLower, 'do not leave or')
                || str_contains($msgExcerptLower, 'or i am going to hurt myself')
            );
            $senderOnlyCategories = $isCoerciveSelfHarmThreat ? ['NONE'] : ['NONE', 'SELF_HARM_CONCERN'];
            if (
                $peerIdForTarget !== ''
                && $peerIdForTarget !== (string)$job['child_id']
                && !in_array($canonicalCatForTarget, $senderOnlyCategories, true)
            ) {
                $peerStmt = $this->pdo->prepare("SELECT `role`, `account_status` FROM `users` WHERE `id` = ? LIMIT 1");
                $peerStmt->execute([$peerIdForTarget]);
                $peerRow = $peerStmt->fetch(PDO::FETCH_ASSOC);
                if ($peerRow && ($peerRow['role'] ?? '') === 'child' && ($peerRow['account_status'] ?? 'active') === 'active') {
                    $peerRequest = $request;
                    $peerRequest['conversationRef']['peerId'] = (string)$job['child_id'];
                    $peerNormalized = $normalized;
                    if ($isCoerciveSelfHarmThreat) {
                        $peerNormalized['category'] = 'COERCION';
                        $peerNormalized['riskCategory'] = 'coercion';
                    }
                    $safetyEventService->escalateNormalizedResultIfNeeded(
                        $this->pdo,
                        $resultId,
                        $peerIdForTarget,
                        $peerNormalized,
                        $peerRequest,
                        $policy,
                        $riskScoreResult
                    );
                }
            }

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
                'preScreening' => $preScreening,
                'riskScore' => $riskScoreResult,
                'normalized' => $normalized,
            ];
        } catch (Throwable $e) {
            $category = $this->classifyErrorCategory($e);
            $this->recordUsageMetric($jobId, $provider, $category);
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
