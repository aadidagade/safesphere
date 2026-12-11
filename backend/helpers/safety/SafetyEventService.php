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
        array $policy,
        ?array $riskScoreResult = null
    ): ?string {
        $ruleEngine = new SafetyRuleEngine();
        $score = $riskScoreResult ?? $ruleEngine->scoreRisk($normalized, [], $policy);
        $eventDecision = $ruleEngine->decideSafetyEvent($normalized, $score, $policy);
        if (empty($eventDecision['createEvent'])) {
            return null;
        }

        $chatId = (string)($contextRequest['conversationRef']['chatId'] ?? '');
        $messageId = (string)($contextRequest['messageRef']['messageId'] ?? '');
        $peerId = (string)($contextRequest['conversationRef']['peerId'] ?? '');
        $canonicalCat = (string)($normalized['category'] ?? SafetyRuleEngine::normalizeCategoryKey((string)($normalized['riskCategory'] ?? '')) ?? 'OTHER_SAFETY_CONCERN');
        $categoryLabel = SafetyRuleEngine::getCategoryLabel($canonicalCat);
        $isMock = !empty($normalized['isMock']);

        // Stable conversation-incident fingerprint prevents duplicate safety events across repeated analyses
        $dedupeSeed = $chatId !== ''
            ? "{$childId}|incident|{$chatId}|{$canonicalCat}"
            : "{$childId}|message|{$messageId}|{$canonicalCat}";
        $dedupeKey = hash('sha256', $dedupeSeed);

        $existingStmt = $pdo->prepare("
            SELECT `id`, `evidence_references`, `signals`, `risk_score`, `confidence_score`, `incident_count`
            FROM `safety_events`
            WHERE (`dedupe_key` = ?
                   OR (`child_id` = ? AND `related_contact_id` <=> ? AND `category` = ? AND `source_type` = 'analysis_result' AND `status` IN ('open', 'reviewed')))
              AND `deleted_at` IS NULL
            ORDER BY `created_at` DESC
            LIMIT 1
        ");
        $existingStmt->execute([$dedupeKey, $childId, $peerId !== '' ? $peerId : null, substr($categoryLabel, 0, 100)]);
        $existingRow = $existingStmt->fetch(PDO::FETCH_ASSOC);
        $newEvidenceRefs = array_values(array_slice(array_filter(array_map(
            static fn ($r) => substr(trim((string)$r), 0, 160),
            (array)($normalized['evidence_references'] ?? $normalized['evidenceReferences'] ?? [])
        )), 0, 15));
        $newRiskScore = max(0, min(100, (int)($score['riskScore'] ?? 0)));
        $newRiskBand = (string)($score['riskBand'] ?? 'informational');
        $newConfidence = max(0.0, min(1.0, (float)($normalized['confidence'] ?? $normalized['confidenceScore'] ?? 0.0)));

        $timelineSignals = $this->buildTimelineSignals($contextRequest);
        $prioritySignal = !empty($eventDecision['criticalEscalationApplied'])
            ? 'Priority: Urgent Guardian Human Review (Critical Policy)'
            : ('Review Priority: ' . (string)($eventDecision['reviewPriority'] ?? 'standard'));
        $freshSignals = $this->buildEventSignals($normalized, $score, $categoryLabel, $prioritySignal, $timelineSignals, $isMock);

        if (is_array($existingRow) && !empty($existingRow['id'])) {
            $existingId = (string)$existingRow['id'];
            $prevRefs = !empty($existingRow['evidence_references'])
                ? (json_decode((string)$existingRow['evidence_references'], true) ?: [])
                : [];
            $mergedRefs = array_values(array_slice(array_unique(array_merge($prevRefs, $newEvidenceRefs)), 0, 25));
            $prevSignals = !empty($existingRow['signals'])
                ? (json_decode((string)$existingRow['signals'], true) ?: [])
                : [];
            $mergedSignals = $this->mergeEventSignals($prevSignals, $freshSignals);
            $mergedScore = max((int)($existingRow['risk_score'] ?? 0), $newRiskScore);
            $mergedBand = class_exists('RiskScoringService')
                ? (new RiskScoringService())->resolveRiskBand($mergedScore)
                : $newRiskBand;
            $mergedConf = max((float)($existingRow['confidence_score'] ?? 0.0), $newConfidence);

            $pdo->prepare("
                UPDATE `safety_events`
                SET `evidence_references` = ?,
                    `signals` = ?,
                    `risk_score` = ?,
                    `risk_band` = ?,
                    `confidence_score` = ?,
                    `incident_count` = `incident_count` + 1
                WHERE `id` = ?
            ")->execute([
                json_encode($mergedRefs, JSON_UNESCAPED_UNICODE),
                json_encode($mergedSignals, JSON_UNESCAPED_UNICODE),
                $mergedScore,
                $mergedBand,
                $mergedConf,
                $existingId,
            ]);

            $pdo->prepare("UPDATE `safety_analysis_results` SET `safety_event_id` = ? WHERE `id` = ?")
                ->execute([$existingId, $resultId]);
            return $existingId;
        }

        $eventSeverity = (string)($eventDecision['eventSeverity'] ?? 'medium');

        $mockPrefix = $isMock ? '[Simulated Mock Analysis] ' : '';
        $isSelfHarmCat = strtoupper((string)($normalized['category'] ?? '')) === 'SELF_HARM_CONCERN';
        $title = $isSelfHarmCat
            ? "{$mockPrefix}Supportive Check-In Needed: {$categoryLabel}"
            : "{$mockPrefix}{$categoryLabel} Advisory For Guardian Review";
        $confidenceVal = (float)($normalized['confidence'] ?? $normalized['confidenceScore'] ?? 0.0);

        if ($isSelfHarmCat) {
            $detail = $isMock
                ? "[SIMULATED MOCK OUTPUT — NOT REAL AI] A simulated classifier noted possible {$categoryLabel} cues (confidence "
                    . number_format($confidenceVal, 2)
                    . "). Please check in calmly with your child and seek professional guidance if needed."
                : "Safety analysis noticed a possible self-harm or emotional distress disclosure that may indicate your child needs supportive care (severity {$score['effectiveSeverity']}, confidence "
                    . number_format($confidenceVal, 2)
                    . "). Please check in with your child calmly and consider reaching out to a qualified professional or helpline.";
        } else {
            $detail = $isMock
                ? "[SIMULATED MOCK OUTPUT — NOT REAL AI] A simulated development classifier matched possible {$categoryLabel} indicators (confidence "
                    . number_format($confidenceVal, 2)
                    . "). Indicators are not proof of misconduct; authorized guardian review is required."
                : "Safety analysis flagged possible {$categoryLabel} indicators (severity {$score['effectiveSeverity']}, confidence "
                    . number_format($confidenceVal, 2)
                    . "). These indicators do not confirm wrongdoing; human review is required before taking any action.";
        }

        $signals = $freshSignals;

        $peerName = null;
        if ($peerId !== '') {
            $pStmt = $pdo->prepare("SELECT `name` FROM `users` WHERE `id` = ? LIMIT 1");
            $pStmt->execute([$peerId]);
            $peerName = $pStmt->fetchColumn() ?: null;
        }

        $eventId = 'ev_' . bin2hex(random_bytes(8));
        $ins = $pdo->prepare("
            INSERT INTO `safety_events`
            (`id`, `child_id`, `type`, `title`, `category`, `detail`, `severity`, `risk_score`, `risk_band`, `confidence_score`,
             `status`, `review_workflow_status`, `signals`, `evidence_references`,
             `recommended_action`, `related_contact_id`, `related_contact_name`, `source_type`, `source_id`,
             `model_version`, `analysis_version`, `scoring_version`, `dedupe_key`, `incident_count`)
            VALUES (?, ?, 'analysis_alert', ?, ?, ?, ?, ?, ?, ?, 'open', 'new', ?, ?, ?, ?, ?, 'analysis_result', ?, ?, ?, ?, ?, 1)
        ");
        $ins->execute([
            $eventId,
            $childId,
            substr($title, 0, 255),
            substr($categoryLabel, 0, 100),
            $detail,
            $eventSeverity,
            $newRiskScore,
            substr($newRiskBand, 0, 24),
            $newConfidence,
            json_encode($signals, JSON_UNESCAPED_UNICODE),
            json_encode($newEvidenceRefs, JSON_UNESCAPED_UNICODE),
            (string)$normalized['recommendedAction'],
            $peerId !== '' ? $peerId : null,
            $peerName !== null ? substr((string)$peerName, 0, 120) : null,
            $resultId,
            substr((string)($normalized['modelVersion'] ?? ''), 0, 64),
            substr((string)($normalized['analysis_version'] ?? '1.0'), 0, 32),
            substr((string)($score['scoringVersion'] ?? '1.0'), 0, 32),
            $dedupeKey,
        ]);

        $pdo->prepare("UPDATE `safety_analysis_results` SET `safety_event_id` = ? WHERE `id` = ?")
            ->execute([$eventId, $resultId]);

        // Stage 11: Guardian notification decision (in-app advisory only)
        $notifDecision = $ruleEngine->decideGuardianNotification($normalized, $score, $eventDecision, $policy);
        if (!empty($notifDecision['notifyGuardian'])) {
            $gStmt = $pdo->prepare("SELECT `guardian_id`, `name` FROM `users` WHERE `id` = ? LIMIT 1");
            $gStmt->execute([$childId]);
            $childRow = $gStmt->fetch(PDO::FETCH_ASSOC);
            if ($childRow && !empty($childRow['guardian_id'])) {
                $guardianId = (string)$childRow['guardian_id'];
                // Throttle repeated identical alerts within 15 minutes
                $dupNotif = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM `notifications`
                    WHERE `user_id` = ?
                      AND `type` = 'guardian_alert'
                      AND `reference_type` = 'safety_event'
                      AND `reference_id` = ?
                      AND `created_at` >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                ");
                $dupNotif->execute([$guardianId, $eventId]);
                if ((int)$dupNotif->fetchColumn() === 0) {
                    (new NotificationDispatcher($pdo))->dispatchNotification([
                        'recipientId' => $guardianId,
                        'actorUserId' => $childId,
                        'type' => 'guardian_alert',
                        'title' => substr($title, 0, 200),
                        'body' => substr("{$childRow['name']}: {$categoryLabel} awaiting guardian human review.", 0, 500),
                        'referenceType' => 'safety_event',
                        'referenceId' => $eventId,
                    ], (array)($notifDecision['channels'] ?? ['in_app']));
                }
            }
        }

        return $eventId;
    }

    /**
     * Phase 18: Record an authorized human review decision on a safety event.
     * Supports: new, under_review, escalated, resolved, dismissed, false_positive.
     *
     * @return array<string, mixed>
     */
    public function recordReviewDecision(
        PDO $pdo,
        string $eventId,
        string $reviewerId,
        string $workflowStatus,
        string $reviewNotes = '',
        string $resolution = '',
        ?string $assignedReviewer = null
    ): array {
        $allowed = ['new', 'under_review', 'escalated', 'resolved', 'dismissed', 'false_positive'];
        $cleanWorkflow = strtolower(trim($workflowStatus));
        if (!in_array($cleanWorkflow, $allowed, true)) {
            throw new InvalidArgumentException("Unsupported review workflow status: {$workflowStatus}");
        }

        $legacyStatus = match ($cleanWorkflow) {
            'new' => 'open',
            'under_review', 'escalated' => 'reviewed',
            'resolved', 'dismissed', 'false_positive' => 'resolved',
        };

        $assignee = $assignedReviewer !== null && trim($assignedReviewer) !== '' ? trim($assignedReviewer) : $reviewerId;
        $upd = $pdo->prepare("
            UPDATE `safety_events`
            SET `status` = ?,
                `review_workflow_status` = ?,
                `reviewed_by` = ?,
                `assigned_reviewer` = ?,
                `review_notes` = CASE WHEN ? != '' THEN ? ELSE `review_notes` END,
                `resolution` = CASE WHEN ? != '' THEN ? ELSE `resolution` END,
                `reviewed_at` = COALESCE(`reviewed_at`, NOW()),
                `resolved_at` = CASE WHEN ? = 'resolved' THEN NOW() ELSE `resolved_at` END
            WHERE `id` = ? AND `deleted_at` IS NULL
        ");
        $cleanNotes = substr(trim($reviewNotes), 0, 1000);
        $cleanResolution = substr(trim($resolution), 0, 255);
        $upd->execute([
            $legacyStatus,
            $cleanWorkflow,
            $reviewerId,
            $assignee,
            $cleanNotes,
            $cleanNotes,
            $cleanResolution,
            $cleanResolution,
            $legacyStatus,
            $eventId,
        ]);

        // Sync linked safety_analysis_results review_status if source is analysis_result
        $resultReviewStatus = match ($cleanWorkflow) {
            'new' => 'unreviewed',
            'under_review', 'resolved' => 'acknowledged',
            'escalated' => 'escalated',
            'dismissed', 'false_positive' => 'dismissed',
        };
        $pdo->prepare("
            UPDATE `safety_analysis_results`
            SET `review_status` = ?, `reviewed_by` = ?, `reviewed_at` = COALESCE(`reviewed_at`, NOW())
            WHERE `safety_event_id` = ? AND `deleted_at` IS NULL
        ")->execute([$resultReviewStatus, $reviewerId, $eventId]);

        return [
            'eventId' => $eventId,
            'status' => $legacyStatus,
            'reviewWorkflowStatus' => $cleanWorkflow,
            'assignedReviewer' => $assignee,
        ];
    }

    /**
     * @param array<string, mixed> $contextRequest
     * @return array<int, string>
     */
    private function buildTimelineSignals(array $contextRequest): array
    {
        $corr = $contextRequest['preScreening']['contextualCorrelation'] ?? null;
        if (!is_array($corr) || empty($corr['hasCrossCategoryPattern'])) {
            return [];
        }
        $timelineSignals = [];
        $timelineSignals[] = 'Trajectory: ' . (string)($corr['trajectory'] ?? 'escalating');
        if (!empty($corr['firstIndicator'])) {
            $timelineSignals[] = 'First indicator: ' . (string)$corr['firstIndicator'];
        }
        foreach ((array)($corr['categoryCombinations'] ?? []) as $combo) {
            $timelineSignals[] = 'Pattern: ' . (string)$combo;
        }
        return $timelineSignals;
    }

    /**
     * @param array<string, mixed> $normalized
     * @param array<string, mixed> $score
     * @param array<int, string> $timelineSignals
     * @return array<int, string>
     */
    private function buildEventSignals(
        array $normalized,
        array $score,
        string $categoryLabel,
        string $prioritySignal,
        array $timelineSignals,
        bool $isMock
    ): array {
        return array_values(array_slice(array_unique(array_filter(array_merge(
            [$isMock ? 'Mode: Simulated Mock Provider' : "Provider: {$normalized['providerName']}"],
            ["Category: {$categoryLabel} ({$score['effectiveSeverity']})"],
            [$prioritySignal],
            $timelineSignals,
            array_map(static fn ($s) => (string)$s, (array)($normalized['signals'] ?? [])),
            array_map(static fn ($r) => 'Ref: ' . (string)$r, (array)($normalized['evidence_references'] ?? $normalized['evidenceReferences'] ?? []))
        ))), 0, 12));
    }

    /**
     * Merge existing event signals with newly analyzed signals without duplicating timeline entries
     * or overwriting an earlier First indicator.
     *
     * @param array<int, mixed> $prevSignals
     * @param array<int, string> $freshSignals
     * @return array<int, string>
     */
    private function mergeEventSignals(array $prevSignals, array $freshSignals): array
    {
        $prevFirstIndicator = null;
        $prevTrajectory = null;
        $prevOther = [];

        foreach ($prevSignals as $raw) {
            $s = trim((string)$raw);
            if ($s === '') {
                continue;
            }
            if (str_starts_with($s, 'First indicator:')) {
                $prevFirstIndicator ??= $s;
            } elseif (str_starts_with($s, 'Trajectory:')) {
                $prevTrajectory = $s;
            } elseif (!str_starts_with($s, 'Category:') && !str_starts_with($s, 'Review Priority:') && !str_starts_with($s, 'Priority:')) {
                $prevOther[] = $s;
            }
        }

        $freshTrajectory = null;
        $freshFirstIndicator = null;
        $freshHeader = [];
        $freshOther = [];

        foreach ($freshSignals as $s) {
            $s = trim((string)$s);
            if ($s === '') {
                continue;
            }
            if (str_starts_with($s, 'Trajectory:')) {
                $freshTrajectory = $s;
            } elseif (str_starts_with($s, 'First indicator:')) {
                $freshFirstIndicator ??= $s;
            } elseif (str_starts_with($s, 'Provider:') || str_starts_with($s, 'Mode:') || str_starts_with($s, 'Category:') || str_starts_with($s, 'Review Priority:') || str_starts_with($s, 'Priority:')) {
                $freshHeader[] = $s;
            } else {
                $freshOther[] = $s;
            }
        }

        $merged = $freshHeader;
        $effectiveTrajectory = $freshTrajectory ?? $prevTrajectory;
        if ($effectiveTrajectory !== null) {
            $merged[] = $effectiveTrajectory;
        }
        $effectiveFirst = $prevFirstIndicator ?? $freshFirstIndicator;
        if ($effectiveFirst !== null) {
            $merged[] = $effectiveFirst;
        }

        $merged = array_merge($merged, $prevOther, $freshOther);
        return array_values(array_slice(array_unique(array_filter($merged)), 0, 12));
    }
}
