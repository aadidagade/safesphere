<?php
// backend/helpers/safety/SafetyEventService.php - Escalate normalized analysis findings cleanly with dedupe & human review

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

/**
 * Converts normalized analysis results into human-reviewable `safety_events` when thresholds are met.
 *
 * Guardrails:
 * - Never auto-blocks, auto-restricts, or punishes any user solely from an analysis result.
 * - Never copies full conversation logs into `safety_events`.
 * - Enforces atomic deduplication via `dedupe_key`.
 */
class SafetyEventService
{
    public function escalateNormalizedResultIfNeeded(
        PDO $pdo,
        string $resultId,
        string $childId,
        array $normalized,
        array $contextRequest,
        array $policy
    ): ?string {
        $ruleEngine = new SafetyRuleEngine();
        if (!$ruleEngine->shouldEscalateToSafetyEvent($normalized, $policy)) {
            return null;
        }

        $messageId = (string)($contextRequest['messageRef']['messageId'] ?? '');
        $peerId = (string)($contextRequest['conversationRef']['peerId'] ?? '');
        $categoryKey = (string)$normalized['riskCategory'];
        $categoryLabel = SafetyRuleEngine::getCategoryLabel($categoryKey);
        $isMock = !empty($normalized['isMock']);

        $dedupeKey = hash('sha256', "{$childId}|message|{$messageId}|{$categoryKey}");

        $existingStmt = $pdo->prepare("
            SELECT `id`
            FROM `safety_events`
            WHERE `dedupe_key` = ? AND `deleted_at` IS NULL
            LIMIT 1
        ");
        $existingStmt->execute([$dedupeKey]);
        $existingId = $existingStmt->fetchColumn();
        if (is_string($existingId) && $existingId !== '') {
            $pdo->prepare("UPDATE `safety_analysis_results` SET `safety_event_id` = ? WHERE `id` = ?")
                ->execute([$existingId, $resultId]);
            return $existingId;
        }

        // Map 'critical' onto safety_events ENUM('low','medium','high') cleanly
        $eventSeverity = match ((string)$normalized['severity']) {
            'critical', 'high' => 'high',
            'medium' => 'medium',
            default => 'low',
        };

        $mockPrefix = $isMock ? '[Simulated Mock Analysis] ' : '';
        $title = "{$mockPrefix}{$categoryLabel} Advisory For Guardian Review";

        $detail = $isMock
            ? "[SIMULATED MOCK OUTPUT — NOT REAL AI] A simulated development classifier matched {$categoryLabel} indicators (confidence "
                . number_format((float)$normalized['confidenceScore'], 2)
                . "). Full conversation logs are not copied here; authorized guardian review is required."
            : "Safety analysis flagged {$categoryLabel} indicators (confidence "
                . number_format((float)$normalized['confidenceScore'], 2)
                . "). Full conversation logs remain protected; human review is required before taking any action.";

        $signals = array_values(array_slice(array_filter(array_merge(
            [$isMock ? 'Mode: Simulated Mock Provider' : "Provider: {$normalized['providerName']}"],
            ["Category: {$categoryLabel} ({$normalized['severity']})"],
            array_map(static fn ($r) => 'Ref: ' . (string)$r, (array)($normalized['evidenceReferences'] ?? []))
        )), 0, 8));

        $peerName = null;
        if ($peerId !== '') {
            $pStmt = $pdo->prepare("SELECT `name` FROM `users` WHERE `id` = ? LIMIT 1");
            $pStmt->execute([$peerId]);
            $peerName = $pStmt->fetchColumn() ?: null;
        }

        $eventId = 'ev_' . bin2hex(random_bytes(8));
        $ins = $pdo->prepare("
            INSERT INTO `safety_events`
            (`id`, `child_id`, `type`, `title`, `category`, `detail`, `severity`, `status`, `signals`,
             `recommended_action`, `related_contact_id`, `related_contact_name`, `source_type`, `source_id`, `dedupe_key`)
            VALUES (?, ?, 'analysis_alert', ?, ?, ?, ?, 'open', ?, ?, ?, ?, 'analysis_result', ?, ?)
        ");
        $ins->execute([
            $eventId,
            $childId,
            substr($title, 0, 255),
            substr($categoryLabel, 0, 100),
            $detail,
            $eventSeverity,
            json_encode($signals, JSON_UNESCAPED_UNICODE),
            (string)$normalized['recommendedAction'],
            $peerId !== '' ? $peerId : null,
            $peerName !== null ? substr((string)$peerName, 0, 120) : null,
            $resultId,
            $dedupeKey,
        ]);

        $pdo->prepare("UPDATE `safety_analysis_results` SET `safety_event_id` = ? WHERE `id` = ?")
            ->execute([$eventId, $resultId]);

        // Notify linked guardian without exposing message content or executing auto-enforcement
        $gStmt = $pdo->prepare("SELECT `guardian_id`, `name` FROM `users` WHERE `id` = ? LIMIT 1");
        $gStmt->execute([$childId]);
        $childRow = $gStmt->fetch(PDO::FETCH_ASSOC);
        if ($childRow && !empty($childRow['guardian_id'])) {
            (new NotificationDispatcher($pdo))->dispatchNotification([
                'recipientId' => (string)$childRow['guardian_id'],
                'actorUserId' => $childId,
                'type' => 'guardian_alert',
                'title' => substr($title, 0, 200),
                'body' => substr("{$childRow['name']}: {$categoryLabel} awaiting guardian human review.", 0, 500),
                'referenceType' => 'safety_event',
                'referenceId' => $eventId,
            ], ['in_app']);
        }

        return $eventId;
    }
}
