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
