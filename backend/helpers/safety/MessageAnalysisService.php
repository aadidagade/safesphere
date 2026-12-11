<?php
// backend/helpers/safety/MessageAnalysisService.php - Non-blocking orchestration boundary after message persistence

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

/**
 * Coordinates post-persistence message safety analysis queueing without impacting message delivery.
 *
 * Behavior by configured mode:
 * - disabled (DEFAULT): Records a `skipped` job (`ANALYSIS_DISABLED`) cleanly; NEVER invokes mock or external providers.
 * - mock: Enqueues a `pending` job (and never blocks message delivery).
 * - provider: Enqueues a `pending` job for future external server-side worker dispatch.
 */
class MessageAnalysisService
{
    /**
     * Stage 2: Analysis eligibility check.
     *
     * @param array<string, mixed> $messageRow
     * @param array<string, mixed>|null $configOverride
     * @return array<string, mixed>
     */
    public function checkEligibility(
        PDO $pdo,
        array $messageRow,
        string $childId,
        ?array $configOverride = null
    ): array {
        $messageId = trim((string)($messageRow['id'] ?? ''));
        if ($messageId === '') {
            return ['eligible' => false, 'reason' => 'MISSING_MESSAGE_ID'];
        }

        $runtime = SafetyRuleEngine::getRuntimeConfig($configOverride);
        if (($runtime['mode'] ?? 'disabled') === 'disabled') {
            return ['eligible' => false, 'reason' => 'ANALYSIS_DISABLED', 'mode' => 'disabled'];
        }

        $text = trim((string)($messageRow['text'] ?? ''));
        $hasAttachment = !empty($messageRow['attachment_file_id']) || !empty($messageRow['attachment_type']);
        if ($text === '' && !$hasAttachment) {
            return ['eligible' => false, 'reason' => 'EMPTY_CONTENT'];
        }

        $uStmt = $pdo->prepare("SELECT `role`, `account_status` FROM `users` WHERE `id` = ? LIMIT 1");
        $uStmt->execute([$childId]);
        $userRow = $uStmt->fetch(PDO::FETCH_ASSOC);
        if (!$userRow || ($userRow['role'] ?? '') !== 'child' || ($userRow['account_status'] ?? 'active') !== 'active') {
            return ['eligible' => false, 'reason' => 'INELIGIBLE_ACCOUNT'];
        }

        return [
            'eligible' => true,
            'reason' => 'ELIGIBLE',
            'mode' => (string)$runtime['mode'],
            'provider' => (string)$runtime['provider'],
        ];
    }

    /**
     * Phase 14: Incremental analysis scheduler (message batching, cooldown intervals,
     * and event-triggered high-priority reanalysis).
     *
     * @param array<string, mixed> $messageRow
     * @param array<string, mixed> $preScreening
     * @param array<string, mixed> $contextualIndicators
     * @param array<string, mixed>|null $configOverride
     * @return array<string, mixed>
     */
    public function checkIncrementalSchedule(
        PDO $pdo,
        array $messageRow,
        string $childId,
        array $preScreening = [],
        array $contextualIndicators = [],
        ?array $configOverride = null
    ): array {
        $runtime = SafetyRuleEngine::getRuntimeConfig($configOverride);
        if (empty($runtime['incrementalEnabled'])) {
            return [
                'shouldAnalyze' => true,
                'trigger' => 'immediate',
                'priority' => 'normal',
                'reason' => 'INCREMENTAL_GATING_OFF',
            ];
        }

        // Event-triggered prioritization: risk signals bypass cooldown and batch wait
        if (
            !empty($preScreening['hasRuleSignals'])
            || !empty($contextualIndicators['refusalThenPressure'])
            || ((int)($contextualIndicators['repeatedSecrecyRequests'] ?? 0) >= 2)
            || ((int)($contextualIndicators['threateningOrCoercivePatterns'] ?? 0) >= 1)
        ) {
            return [
                'shouldAnalyze' => true,
                'trigger' => 'event_triggered',
                'priority' => 'high',
                'reason' => 'RISK_INDICATOR_TRIGGER',
            ];
        }

        $chatId = (string)($messageRow['chat_id'] ?? '');
        if ($chatId === '' && !empty($messageRow['id'])) {
            $cStmt = $pdo->prepare("SELECT `chat_id`, `seq` FROM `messages` WHERE `id` = ? LIMIT 1");
            $cStmt->execute([(string)$messageRow['id']]);
            $mRow = $cStmt->fetch(PDO::FETCH_ASSOC);
            if ($mRow) {
                $chatId = (string)$mRow['chat_id'];
                $messageRow['seq'] = (int)$mRow['seq'];
            }
        }
        if ($chatId === '') {
            return [
                'shouldAnalyze' => true,
                'trigger' => 'immediate',
                'priority' => 'normal',
                'reason' => 'NO_CHAT_SCOPE',
            ];
        }

        $cooldownSeconds = (int)($runtime['cooldownSeconds'] ?? 60);
        $batchSize = (int)($runtime['batchSize'] ?? 3);

        $lastJobStmt = $pdo->prepare("
            SELECT j.`id`, j.`queued_at`, j.`processed_at`, m.`seq` AS `msg_seq`
            FROM `safety_analysis_jobs` j
            INNER JOIN `messages` m ON m.`id` = j.`content_id`
            WHERE m.`chat_id` = ?
              AND j.`content_type` = 'message'
              AND j.`job_status` IN ('pending', 'processing', 'completed')
              AND j.`deleted_at` IS NULL
            ORDER BY m.`seq` DESC, j.`queued_at` DESC
            LIMIT 1
        ");
        $lastJobStmt->execute([$chatId]);
        $lastJob = $lastJobStmt->fetch(PDO::FETCH_ASSOC);

        if (!$lastJob) {
            return [
                'shouldAnalyze' => true,
                'trigger' => 'initial_window',
                'priority' => 'normal',
                'reason' => 'FIRST_CHAT_ANALYSIS',
            ];
        }

        // Check cooldown interval
        $lastTime = strtotime((string)($lastJob['processed_at'] ?: $lastJob['queued_at']));
        if ($cooldownSeconds > 0 && $lastTime !== false && (time() - $lastTime) < $cooldownSeconds) {
            return [
                'shouldAnalyze' => false,
                'trigger' => 'deferred',
                'priority' => 'low',
                'reason' => 'COOLDOWN_ACTIVE',
            ];
        }

        // Check routine message batch size since last analyzed sequence
        $lastSeq = (int)($lastJob['msg_seq'] ?? 0);
        $cntStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM `messages`
            WHERE `chat_id` = ? AND `seq` > ? AND `deleted_at` IS NULL
        ");
        $cntStmt->execute([$chatId, $lastSeq]);
        $pendingCount = (int)$cntStmt->fetchColumn();
        if ($pendingCount < $batchSize) {
            return [
                'shouldAnalyze' => false,
                'trigger' => 'deferred',
                'priority' => 'low',
                'reason' => 'BATCH_THRESHOLD_NOT_MET',
                'messagesSinceLastAnalysis' => $pendingCount,
                'batchSize' => $batchSize,
            ];
        }

        return [
            'shouldAnalyze' => true,
            'trigger' => 'batch_window',
            'priority' => 'normal',
            'reason' => 'BATCH_WINDOW_READY',
            'messagesSinceLastAnalysis' => $pendingCount,
        ];
    }

    /**
     * Full Phase 13/14 Detection Engine pipeline runner (for queue workers & isolated evaluation tests).
     *
     * @param array<string, mixed> $messageRow
     * @param array<string, mixed>|null $configOverride
     * @return array<string, mixed>
     */
    public function runDetectionPipeline(
        PDO $pdo,
        array $messageRow,
        string $childId,
        ?SafetyProviderInterface $providerOverride = null,
        ?array $configOverride = null
    ): array {
        $eligibility = $this->checkEligibility($pdo, $messageRow, $childId, $configOverride);
        if (empty($eligibility['eligible'])) {
            $queued = $this->dispatchAfterMessagePersist($pdo, $messageRow, $childId, $configOverride);
            return [
                'eligibility' => $eligibility,
                'incremental' => null,
                'queue' => $queued,
                'workerResult' => null,
            ];
        }

        $ctx = (new ContextBuilderService())->buildMessageAnalysisRequest(
            $pdo,
            (string)$messageRow['id'],
            $childId,
            'message_safety',
            null,
            $configOverride
        );
        $preScreening = (new SafetyRuleEngine())->preScreen($ctx);
        $incremental = $this->checkIncrementalSchedule(
            $pdo,
            $messageRow,
            $childId,
            $preScreening,
            (array)($ctx['contextualIndicators'] ?? []),
            $configOverride
        );

        if (empty($incremental['shouldAnalyze'])) {
            return [
                'eligibility' => $eligibility,
                'incremental' => $incremental,
                'queue' => ['dispatched' => false, 'reason' => (string)$incremental['reason']],
                'workerResult' => null,
            ];
        }

        $queued = $this->dispatchAfterMessagePersist($pdo, $messageRow, $childId, $configOverride);
        if (empty($queued['dispatched'])) {
            return [
                'eligibility' => $eligibility,
                'incremental' => $incremental,
                'queue' => $queued,
                'workerResult' => null,
            ];
        }

        $jobId = (string)($queued['job']['id'] ?? '');
        $worker = new DatabaseAnalysisWorker($pdo, $configOverride);
        $workerResult = $worker->processJob($jobId, $providerOverride);

        return [
            'eligibility' => $eligibility,
            'incremental' => $incremental,
            'queue' => $queued,
            'workerResult' => $workerResult,
        ];
    }

    public function dispatchAfterMessagePersist(
        PDO $pdo,
        array $messageRow,
        string $senderId,
        ?array $configOverride = null
    ): array {
        try {
            $messageId = (string)($messageRow['id'] ?? '');
            if ($messageId === '') {
                return ['dispatched' => false, 'reason' => 'MISSING_MESSAGE_ID'];
            }

            $queue = new AnalysisQueueService();
            $queued = $queue->enqueueMessageJob(
                $pdo,
                $senderId,
                $messageId,
                null,
                'message_safety',
                (string)($messageRow['text'] ?? ''),
                $configOverride
            );

            return [
                'dispatched' => true,
                'duplicate' => (bool)($queued['duplicate'] ?? false),
                'job' => $queued['job'],
            ];
        } catch (Throwable $e) {
            // Normal messaging MUST continue seamlessly even if the analysis queue fails
            error_log('[SafeSphere][MessageAnalysisService] ' . $e->getMessage());
            return [
                'dispatched' => false,
                'error' => 'ANALYSIS_DISPATCH_UNAVAILABLE',
            ];
        }
    }
}
