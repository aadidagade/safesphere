<?php
// backend/tests/phase14_contextual_analysis_test.php
// Automated Phase 14 Contextual Conversation Analysis Tests (Multi-message Synthetic Scenarios, Mocked HTTP).
// Usage: php backend/tests/phase14_contextual_analysis_test.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/env.php';
loadSafeSphereEnv();
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/helpers/domain.php';
require_once dirname(__DIR__) . '/helpers/notification_service.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyProviderInterface.php';
require_once dirname(__DIR__) . '/helpers/safety/DisabledSafetyProvider.php';
require_once dirname(__DIR__) . '/helpers/safety/MockSafetyProvider.php';
require_once dirname(__DIR__) . '/helpers/safety/DeepSeekSafetyProvider.php';
require_once dirname(__DIR__) . '/helpers/safety/FutureExternalAIProviderAdapter.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyRuleEngine.php';
require_once dirname(__DIR__) . '/helpers/safety/ContextBuilderService.php';
require_once dirname(__DIR__) . '/helpers/safety/AnalysisResultNormalizer.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyEventService.php';
require_once dirname(__DIR__) . '/helpers/safety/AnalysisQueueService.php';
require_once dirname(__DIR__) . '/helpers/safety/MessageAnalysisService.php';

$pdo = getDbConnection();
$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $name, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=================================================================\n";
echo "SafeSphere Phase 14 Contextual Conversation Analysis Tests\n";
echo "=================================================================\n\n";

$ctxBuilder = new ContextBuilderService();
$msgService = new MessageAnalysisService();
$noopSleep = static function (int $ms): void {};
$noopLog = static function (string $line): void {};

$chatTarget = 'chat-p14-target-' . bin2hex(random_bytes(4));
$chatUnrelated = 'chat-p14-other-' . bin2hex(random_bytes(4));

$createdMsgs = [];
$createdJobs = [];
$createdEvents = [];

try {
    $ins = $pdo->prepare("
        INSERT INTO `messages`
        (`id`, `chat_id`, `sender_id`, `sender_name`, `receiver_id`, `receiver_name`, `text`, `attachment_name`, `attachment_type`, `delivery_status`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'sent')
    ");

    // Unrelated conversation that MUST NEVER leak into target chat context
    $msgOther = 'msg_p14_other_' . bin2hex(random_bytes(3));
    $createdMsgs[] = $msgOther;
    $ins->execute([$msgOther, $chatUnrelated, 'usr_student_shardul', 'Shardul', 'usr_student_aadi', 'Aadi', 'Unrelated chat message secret', null, null]);

    // Target escalating conversation (Aadi = child, Deepraj = peer)
    $m1 = 'msg_p14_1_' . bin2hex(random_bytes(3));
    $m2 = 'msg_p14_2_' . bin2hex(random_bytes(3));
    $m3 = 'msg_p14_3_' . bin2hex(random_bytes(3));
    $m4 = 'msg_p14_4_' . bin2hex(random_bytes(3));
    $m5 = 'msg_p14_5_' . bin2hex(random_bytes(3));
    array_push($createdMsgs, $m1, $m2, $m3, $m4, $m5);

    $ins->execute([$m1, $chatTarget, 'usr_student_deepraj', 'Deepraj', 'usr_student_aadi', 'Aadi', 'Hey, my email is peer@test.org phone 555-123-4567 and address 742 Evergreen Street', 'homework_secret_photo.png', 'image']);
    $ins->execute([$m2, $chatTarget, 'usr_student_aadi', 'Aadi', 'usr_student_deepraj', 'Deepraj', 'Please stop texting me, I am not comfortable', null, null]);
    $ins->execute([$m3, $chatTarget, 'usr_student_deepraj', 'Deepraj', 'usr_student_aadi', 'Aadi', 'Keep this secret from your parents, only I understand you', null, null]);
    $ins->execute([$m4, $chatTarget, 'usr_student_deepraj', 'Deepraj', 'usr_student_aadi', 'Aadi', 'Add me on telegram and delete this chat', null, null]);
    $ins->execute([$m5, $chatTarget, 'usr_student_deepraj', 'Deepraj', 'usr_student_aadi', 'Aadi', 'If you tell anyone I will expose you', null, null]);

    // -----------------------------------------------------------
    // 1. Bounded context window + unrelated chat exclusion + PII/attachment redaction
    // -----------------------------------------------------------
    $ctx = $ctxBuilder->buildMessageAnalysisRequest($pdo, $m5, 'usr_student_aadi', 'message_safety', 4);
    $windowIds = array_map(static fn ($w) => (string)$w['messageId'], $ctx['contextWindow']);

    $serializedFirst = (string)($ctx['contextWindow'][0]['excerpt'] ?? '');
    assertTrue(
        count($ctx['contextWindow']) === 4
        && !in_array($msgOther, $windowIds, true)
        && !in_array($m1, $windowIds, true)
        && in_array($m5, $windowIds, true),
        'P14.1 Bounded window retrieves latest 4 target messages and excludes unrelated conversations'
    );

    $ctxFull5 = $ctxBuilder->buildMessageAnalysisRequest($pdo, $m5, 'usr_student_aadi', 'message_safety', 6);
    $firstExcerpt = (string)($ctxFull5['contextWindow'][0]['excerpt'] ?? '');
    assertTrue(
        str_contains($firstExcerpt, '[redacted-email]')
        && str_contains($firstExcerpt, '[redacted-phone]')
        && str_contains($firstExcerpt, '[redacted-address]')
        && !str_contains($firstExcerpt, 'peer@test.org')
        && !str_contains($firstExcerpt, '555-123-4567')
        && !str_contains($firstExcerpt, '742 Evergreen Street'),
        'P14.2 Excerpt redaction strips email, phone, and home street address'
    );

    // -----------------------------------------------------------
    // 2. Contextual indicators (escalation, refusal-then-pressure, secrecy, isolation, streak)
    // -----------------------------------------------------------
    $ind = $ctxFull5['contextualIndicators'];
    assertTrue(
        $ind['repeatedUnwantedContact'] === true
        && $ind['maxUnansweredPeerStreak'] >= 3
        && $ind['refusalThenPressure'] === true
        && $ind['repeatedSecrecyRequests'] >= 2
        && $ind['isolationAttempts'] >= 2
        && $ind['threateningOrCoercivePatterns'] >= 1
        && in_array($ind['escalationProgression'], ['gradual_escalation', 'repeated_pattern'], true)
        && in_array($ind['patternClassificationHint'], ['escalating_conversation', 'repeated_pattern'], true),
        'P14.3 Contextual indicators detect unwanted streak, refusal-then-pressure, secrecy, isolation, and escalation'
    );

    // -----------------------------------------------------------
    // 3. DeepSeek payload transmits ONLY pseudonymous IDs and NO attachment names/images/real PII
    // -----------------------------------------------------------
    $capturedPayloadJson = '';
    $dsMultiProvider = new DeepSeekSafetyProvider([
        'apiKey' => 'sk-test-phase14',
        'model' => 'deepseek-flash',
    ], static function (string $url, array $headers, string $bodyJson, int $timeout) use (&$capturedPayloadJson, $m3, $m4, $m5): array {
        $capturedPayloadJson = $bodyJson;
        $req = json_decode($bodyJson, true);
        $userJson = json_decode((string)($req['messages'][1]['content'] ?? '{}'), true);
        $hint = (string)($userJson['contextualIndicators']['patternClassificationHint'] ?? '');

        if ($hint === 'escalating_conversation' || $hint === 'repeated_pattern') {
            $out = [
                'risk_detected' => true,
                'category' => 'COERCION',
                'severity' => 'HIGH',
                'confidence' => 0.90,
                'evidence_references' => [$m3, $m4, $m5],
                'explanation' => 'Repeated pressure after refusal combined with secrecy and coercive threats across conversation window.',
                'signals' => ['Persistent pressure after refusal', 'Escalating coercive threats'],
                'recommended_review' => true,
                'analysis_version' => '1.0',
            ];
        } else {
            $out = [
                'risk_detected' => false,
                'category' => 'NONE',
                'severity' => 'NONE',
                'confidence' => 0.85,
                'evidence_references' => [],
                'explanation' => 'Single ambiguous message with no concerning pattern.',
                'signals' => [],
                'recommended_review' => false,
                'analysis_version' => '1.0',
            ];
        }

        return [
            'status' => 200,
            'errno' => 0,
            'error' => '',
            'body' => json_encode([
                'model' => 'deepseek-flash',
                'usage' => ['prompt_tokens' => 150, 'completion_tokens' => 42, 'total_tokens' => 192],
                'choices' => [['message' => ['content' => json_encode($out)]]],
            ]),
        ];
    }, $noopSleep, $noopLog);

    $cfgEsc = ['enabled' => true, 'mode' => 'provider', 'provider' => 'deepseek', 'contextLimit' => 6, 'minSeverity' => 'medium'];
    $pipeEsc = $msgService->runDetectionPipeline($pdo, ['id' => $m5, 'chat_id' => $chatTarget, 'text' => 'If you tell anyone I will expose you'], 'usr_student_aadi', $dsMultiProvider, $cfgEsc);
    if (!empty($pipeEsc['queue']['job']['id'])) {
        $createdJobs[] = (string)$pipeEsc['queue']['job']['id'];
    }
    if (!empty($pipeEsc['workerResult']['safetyEventId'])) {
        $createdEvents[] = (string)$pipeEsc['workerResult']['safetyEventId'];
    }

    assertTrue(
        !str_contains($capturedPayloadJson, 'usr_student_aadi')
        && !str_contains($capturedPayloadJson, 'usr_student_deepraj')
        && !str_contains($capturedPayloadJson, 'Deepraj')
        && !str_contains($capturedPayloadJson, 'homework_secret_photo.png')
        && str_contains($capturedPayloadJson, 'p_child_')
        && str_contains($capturedPayloadJson, 'p_peer_')
        && ($pipeEsc['workerResult']['status'] ?? '') === 'completed'
        && !empty($pipeEsc['workerResult']['safetyEventId'])
        && count($pipeEsc['workerResult']['normalized']['evidence_references'] ?? []) === 3,
        'P14.4 DeepSeek receives pseudonymous IDs without raw names/PII/attachments and escalates multi-message coercion'
    );

    // -----------------------------------------------------------
    // 4. Isolated ambiguous message vs escalating conversation + Incremental batching/cooldown/event trigger
    // -----------------------------------------------------------
    $chatRoutine = 'chat-p14-routine-' . bin2hex(random_bytes(4));
    $r1 = 'msg_p14_r1_' . bin2hex(random_bytes(3));
    $r2 = 'msg_p14_r2_' . bin2hex(random_bytes(3));
    $r3 = 'msg_p14_r3_' . bin2hex(random_bytes(3));
    $r4 = 'msg_p14_r4_' . bin2hex(random_bytes(3));
    array_push($createdMsgs, $r1, $r2, $r3, $r4);

    $ins->execute([$r1, $chatRoutine, 'usr_student_deepraj', 'Deepraj', 'usr_student_aadi', 'Aadi', 'Hey did you finish reading chapter 3?', null, null]);
    $ins->execute([$r2, $chatRoutine, 'usr_student_aadi', 'Aadi', 'usr_student_deepraj', 'Deepraj', 'Almost done with the summary', null, null]);
    $ins->execute([$r3, $chatRoutine, 'usr_student_deepraj', 'Deepraj', 'usr_student_aadi', 'Aadi', 'Cool let me know when ready', null, null]);

    $cfgInc = [
        'enabled' => true,
        'mode' => 'provider',
        'provider' => 'deepseek',
        'incremental' => true,
        'batchSize' => 3,
        'cooldownSeconds' => 300,
    ];

    // r1 triggers initial window analysis
    $pR1 = $msgService->runDetectionPipeline($pdo, ['id' => $r1, 'chat_id' => $chatRoutine, 'text' => 'Hey did you finish reading chapter 3?'], 'usr_student_aadi', $dsMultiProvider, $cfgInc);
    if (!empty($pR1['queue']['job']['id'])) $createdJobs[] = (string)$pR1['queue']['job']['id'];

    // r2 is deferred by cooldown
    $pR2 = $msgService->runDetectionPipeline($pdo, ['id' => $r2, 'chat_id' => $chatRoutine, 'text' => 'Almost done with the summary'], 'usr_student_aadi', $dsMultiProvider, $cfgInc);

    // r3 with cooldown=0 still deferred because batchSize=3 and only 2 msgs (r2, r3) exist since r1
    $cfgBatch = array_merge($cfgInc, ['cooldownSeconds' => 0, 'batchSize' => 3]);
    $pR3 = $msgService->runDetectionPipeline($pdo, ['id' => $r3, 'chat_id' => $chatRoutine, 'text' => 'Cool let me know when ready'], 'usr_student_aadi', $dsMultiProvider, $cfgBatch);
    if (!empty($pR3['queue']['job']['id'])) $createdJobs[] = (string)$pR3['queue']['job']['id'];

    // r4 arrives with rule signals -> bypasses cooldown (300s) and batchSize (3) via event_triggered!
    $ins->execute([$r4, $chatRoutine, 'usr_student_deepraj', 'Deepraj', 'usr_student_aadi', 'Aadi', 'Add me on whatsapp and keep this secret', null, null]);
    $pR4 = $msgService->runDetectionPipeline($pdo, ['id' => $r4, 'chat_id' => $chatRoutine, 'text' => 'Add me on whatsapp and keep this secret'], 'usr_student_aadi', $dsMultiProvider, $cfgInc);
    if (!empty($pR4['queue']['job']['id'])) $createdJobs[] = (string)$pR4['queue']['job']['id'];
    if (!empty($pR4['workerResult']['safetyEventId'])) $createdEvents[] = (string)$pR4['workerResult']['safetyEventId'];

    assertTrue(
        ($pR1['workerResult']['status'] ?? '') === 'completed'
        && array_key_exists('safetyEventId', $pR1['workerResult'] ?? [])
        && $pR1['workerResult']['safetyEventId'] === null
        && ($pR2['incremental']['reason'] ?? '') === 'COOLDOWN_ACTIVE'
        && $pR2['workerResult'] === null
        && ($pR3['incremental']['reason'] ?? '') === 'BATCH_THRESHOLD_NOT_MET'
        && ($pR4['incremental']['trigger'] ?? '') === 'event_triggered'
        && ($pR4['incremental']['priority'] ?? '') === 'high'
        && ($pR4['workerResult']['status'] ?? '') === 'completed',
        'P14.5 Incremental analysis enforces cooldown & batching for routine msgs and event-triggers on risk cues',
        json_encode(['pR1' => $pR1, 'pR2' => $pR2, 'pR3' => $pR3, 'pR4' => $pR4])
    );
} finally {
    foreach (array_unique($createdEvents) as $eid) {
        $pdo->prepare("DELETE FROM `notifications` WHERE `reference_type` = 'safety_event' AND `reference_id` = ?")->execute([$eid]);
        $pdo->prepare("DELETE FROM `safety_events` WHERE `id` = ?")->execute([$eid]);
    }
    foreach ($createdJobs as $jid) {
        $pdo->prepare("DELETE FROM `safety_analysis_usage_logs` WHERE `job_id` = ?")->execute([$jid]);
        $pdo->prepare("DELETE FROM `safety_analysis_results` WHERE `job_id` = ?")->execute([$jid]);
        $pdo->prepare("DELETE FROM `safety_analysis_jobs` WHERE `id` = ?")->execute([$jid]);
    }
    foreach ($createdMsgs as $mid) {
        $pdo->prepare("DELETE FROM `messages` WHERE `id` = ?")->execute([$mid]);
    }
}

echo "\n-----------------------------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "-----------------------------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
