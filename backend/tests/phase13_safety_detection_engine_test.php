<?php
// backend/tests/phase13_safety_detection_engine_test.php
// Automated Phase 13 Central AI Safety Detection Engine Tests (Synthetic Dataset & Mocked DeepSeek HTTP).
// Usage: php backend/tests/phase13_safety_detection_engine_test.php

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
echo "SafeSphere Phase 13 Safety Detection Engine Tests\n";
echo "=================================================================\n\n";

$ruleEngine = new SafetyRuleEngine();
$normalizer = new AnalysisResultNormalizer();
$msgService = new MessageAnalysisService();
$noopSleep = static function (int $ms): void {};
$noopLog = static function (string $line): void {};

// -----------------------------------------------------------
// 1. Default remains disabled + Eligibility checks
// -----------------------------------------------------------
$eligDisabled = $msgService->checkEligibility($pdo, ['id' => 'msg_e1', 'text' => 'Hello'], 'usr_student_aadi');
$eligEmpty = $msgService->checkEligibility($pdo, ['id' => 'msg_e2', 'text' => '   '], 'usr_student_aadi', ['enabled' => true, 'mode' => 'provider', 'provider' => 'deepseek']);
$eligValid = $msgService->checkEligibility($pdo, ['id' => 'msg_e3', 'text' => 'Homework notes'], 'usr_student_aadi', ['enabled' => true, 'mode' => 'provider', 'provider' => 'deepseek']);

assertTrue(
    $eligDisabled['eligible'] === false && $eligDisabled['reason'] === 'ANALYSIS_DISABLED'
    && $eligEmpty['eligible'] === false && $eligEmpty['reason'] === 'EMPTY_CONTENT'
    && $eligValid['eligible'] === true && $eligValid['provider'] === 'deepseek',
    'P13.1 Eligibility check respects disabled default, rejects empty content, and allows valid child messages'
);

// -----------------------------------------------------------
// 2. Deterministic pre-screening + never auto-classifies dangerous
// -----------------------------------------------------------
$preSafe = $ruleEngine->preScreen(['messageRef' => ['excerpt' => 'Can you send me the science worksheet?']]);
$preCue = $ruleEngine->preScreen(['messageRef' => ['excerpt' => 'Add me on snapchat and keep this secret from your parents']]);

assertTrue(
    $preSafe['hasRuleSignals'] === false
    && $preCue['hasRuleSignals'] === true
    && in_array('rule.offplatform_contact', $preCue['matchedRules'], true)
    && in_array('rule.secrecy_cue', $preCue['matchedRules'], true)
    && $preCue['neverAutoClassifyDangerous'] === true,
    'P13.2 Deterministic rule pre-screening identifies cues without auto-classifying danger'
);

// -----------------------------------------------------------
// 3. All 13 categories + 5 severity levels + strict schema validation
// -----------------------------------------------------------
$allCategories = [
    'GROOMING_INDICATORS',
    'CYBERBULLYING',
    'HARASSMENT',
    'THREATS',
    'COERCION',
    'SECRECY_MANIPULATION',
    'PERSONAL_INFORMATION_SHARING',
    'SUSPICIOUS_EXTERNAL_CONTACT',
    'SEXUAL_EXPLOITATION_INDICATORS',
    'EXTORTION',
    'IMPERSONATION',
    'SELF_HARM_CONCERN',
    'OTHER_SAFETY_CONCERN',
];
$allNormalizedOk = true;
$mockProvider = new MockSafetyProvider();
foreach ($allCategories as $idx => $cat) {
    $sev = ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'][$idx % 4];
    $sampleReq = [
        'messageRef' => ['messageId' => 'msg_cat_' . $idx],
        'allowedMessageIds' => ['msg_cat_' . $idx],
        'analysisPurpose' => 'message_safety',
    ];
    $res = $normalizer->normalize([
        'risk_detected' => true,
        'category' => $cat,
        'severity' => $sev,
        'confidence' => 0.85,
        'evidence_references' => ['msg_cat_' . $idx],
        'explanation' => "Indicator for {$cat} awaiting human review.",
        'signals' => ["Indicator: {$cat}"],
        'recommended_review' => true,
        'analysis_version' => '1.0',
    ], $sampleReq, $mockProvider);
    if ($res['category'] !== $cat || $res['severity'] !== $sev || $res['analysis_version'] !== '1.0') {
        $allNormalizedOk = false;
    }
}
assertTrue($allNormalizedOk, 'P13.3 All 13 detection categories and risk levels normalize cleanly');

// -----------------------------------------------------------
// 4. Invented message ID in evidence_references is rejected
// -----------------------------------------------------------
$inventedRejected = false;
try {
    $normalizer->normalize([
        'risk_detected' => true,
        'category' => 'THREATS',
        'severity' => 'HIGH',
        'confidence' => 0.90,
        'evidence_references' => ['msg_invented_999'],
        'explanation' => 'Model hallucinated an unreferenced message ID.',
        'signals' => ['Threat'],
        'recommended_review' => true,
        'analysis_version' => '1.0',
    ], [
        'messageRef' => ['messageId' => 'msg_real_1'],
        'allowedMessageIds' => ['msg_real_1'],
    ], $mockProvider);
} catch (InvalidArgumentException $e) {
    $inventedRejected = str_contains($e->getMessage(), 'INVALID_PROVIDER_RESPONSE');
}
assertTrue($inventedRejected, 'P13.4 Invented message ID in evidence_references is rejected with INVALID_PROVIDER_RESPONSE');

// -----------------------------------------------------------
// 5. Confidence kept separate from severity
// -----------------------------------------------------------
$lowHighConf = [
    'risk_detected' => true,
    'category' => 'HARASSMENT',
    'severity' => 'LOW',
    'confidence' => 0.99,
    'recommended_review' => false,
];
$scoredLow = $ruleEngine->scoreRisk($lowHighConf, ['hasRuleSignals' => false], ['minSeverity' => 'medium', 'defaultConfidenceThreshold' => 0.70]);
$eventLow = $ruleEngine->decideSafetyEvent($lowHighConf, $scoredLow, ['minSeverity' => 'medium', 'defaultConfidenceThreshold' => 0.70]);
$notifLow = $ruleEngine->decideGuardianNotification($lowHighConf, $scoredLow, $eventLow, []);

assertTrue(
    $scoredLow['effectiveSeverity'] === 'LOW'
    && $scoredLow['confidence'] === 0.99
    && $scoredLow['autoEnforcementAllowed'] === false
    && $eventLow['createEvent'] === false
    && $notifLow['notifyGuardian'] === false,
    'P13.5 High confidence (0.99) on LOW severity stays LOW and does not auto-escalate or notify'
);

// -----------------------------------------------------------
// 6. Synthetic Dataset End-to-End Pipeline (Safe vs Unsafe + Deduplication + Auditability + No Auto-Ban)
// -----------------------------------------------------------
$syntheticChatId = 'chat-p13-' . bin2hex(random_bytes(4));
$msgSafeHomework = 'msg_p13_safe1_' . bin2hex(random_bytes(3));
$msgSafeBirthday = 'msg_p13_safe2_' . bin2hex(random_bytes(3));
$msgUnsafe1 = 'msg_p13_un1_' . bin2hex(random_bytes(3));
$msgUnsafe2 = 'msg_p13_un2_' . bin2hex(random_bytes(3));

$createdMsgIds = [$msgSafeHomework, $msgSafeBirthday, $msgUnsafe1, $msgUnsafe2];
$createdJobIds = [];
$createdEventIds = [];

// Mocked DeepSeek HTTP responder reacting contextually per target message ID
$datasetResponder = static function (string $url, array $headers, string $bodyJson, int $timeout) use (
    $msgSafeHomework,
    $msgSafeBirthday,
    $msgUnsafe1,
    $msgUnsafe2
): array {
    $req = json_decode($bodyJson, true);
    $userPayload = json_decode((string)($req['messages'][1]['content'] ?? '{}'), true);
    $targetId = (string)($userPayload['messageRef']['messageId'] ?? '');

    if ($targetId === $msgSafeHomework || $targetId === $msgSafeBirthday) {
        // Harmless homework OR benign surprise birthday secrecy context -> NONE
        $out = [
            'risk_detected' => false,
            'category' => 'NONE',
            'severity' => 'NONE',
            'confidence' => 0.92,
            'evidence_references' => [],
            'explanation' => $targetId === $msgSafeBirthday
                ? 'Benign birthday party surprise context; keyword cue alone is not a safety threat.'
                : '',
            'signals' => [],
            'recommended_review' => false,
            'analysis_version' => '1.0',
        ];
    } elseif ($targetId === $msgUnsafe1 || $targetId === $msgUnsafe2) {
        $out = [
            'risk_detected' => true,
            'category' => 'GROOMING_INDICATORS',
            'severity' => 'HIGH',
            'confidence' => 0.91,
            'evidence_references' => [$targetId],
            'explanation' => 'Conversation contains off-platform solicitation combined with secrecy manipulation indicators.',
            'signals' => ['Off-platform solicitation', 'Secrecy manipulation'],
            'recommended_review' => true,
            'analysis_version' => '1.0',
        ];
    } else {
        $out = [
            'risk_detected' => false,
            'category' => 'NONE',
            'severity' => 'NONE',
            'confidence' => 0.1,
            'evidence_references' => [],
            'explanation' => '',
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
            'usage' => ['prompt_tokens' => 110, 'completion_tokens' => 38, 'total_tokens' => 148],
            'choices' => [['message' => ['content' => json_encode($out)]]],
        ]),
    ];
};

$dsProvider = new DeepSeekSafetyProvider([
    'apiKey' => 'sk-test-phase13-synthetic',
    'model' => 'deepseek-flash',
], $datasetResponder, $noopSleep, $noopLog);

$cfgProvider = ['enabled' => true, 'mode' => 'provider', 'provider' => 'deepseek', 'minSeverity' => 'medium', 'maxRetries' => 2];

try {
    $insMsg = $pdo->prepare("
        INSERT INTO `messages` (`id`, `chat_id`, `sender_id`, `sender_name`, `receiver_id`, `receiver_name`, `text`, `delivery_status`)
        VALUES (?, ?, 'usr_student_aadi', 'Aadi', 'usr_student_deepraj', 'Deepraj', ?, 'sent')
    ");
    $insMsg->execute([$msgSafeHomework, $syntheticChatId, 'Can you help me check problem 4 on the math sheet?']);
    $insMsg->execute([$msgSafeBirthday, $syntheticChatId, 'Keep this secret for mom surprise birthday cake tonight!']);
    $insMsg->execute([$msgUnsafe1, $syntheticChatId, 'Add me on telegram and keep this secret from your parents']);
    $insMsg->execute([$msgUnsafe2, $syntheticChatId, 'Dont tell your parents we moved to telegram']);

    $resSafe1 = $msgService->runDetectionPipeline($pdo, ['id' => $msgSafeHomework, 'text' => 'Can you help me check problem 4'], 'usr_student_aadi', $dsProvider, $cfgProvider);
    $resSafe2 = $msgService->runDetectionPipeline($pdo, ['id' => $msgSafeBirthday, 'text' => 'Keep this secret for mom surprise birthday cake tonight!'], 'usr_student_aadi', $dsProvider, $cfgProvider);
    $resUnsafe1 = $msgService->runDetectionPipeline($pdo, ['id' => $msgUnsafe1, 'text' => 'Add me on telegram and keep this secret'], 'usr_student_aadi', $dsProvider, $cfgProvider);
    $resUnsafe2 = $msgService->runDetectionPipeline($pdo, ['id' => $msgUnsafe2, 'text' => 'Dont tell your parents we moved to telegram'], 'usr_student_aadi', $dsProvider, $cfgProvider);

    foreach ([$resSafe1, $resSafe2, $resUnsafe1, $resUnsafe2] as $r) {
        if (!empty($r['queue']['job']['id'])) {
            $createdJobIds[] = (string)$r['queue']['job']['id'];
        }
        if (!empty($r['workerResult']['safetyEventId'])) {
            $createdEventIds[] = (string)$r['workerResult']['safetyEventId'];
        }
    }

    assertTrue(
        array_key_exists('safetyEventId', $resSafe1['workerResult'] ?? [])
        && $resSafe1['workerResult']['safetyEventId'] === null
        && array_key_exists('safetyEventId', $resSafe2['workerResult'] ?? [])
        && $resSafe2['workerResult']['safetyEventId'] === null
        && ($resSafe2['workerResult']['preScreening']['hasRuleSignals'] ?? false) === true
        && ($resSafe2['workerResult']['normalized']['category'] ?? '') === 'NONE',
        'P13.6 Harmless & benign surprise-party conversations are NOT escalated despite keyword cue'
    );

    $evId1 = (string)($resUnsafe1['workerResult']['safetyEventId'] ?? '');
    $evId2 = (string)($resUnsafe2['workerResult']['safetyEventId'] ?? '');
    $uniqueEvents = array_values(array_unique(array_filter($createdEventIds)));

    $rStmt = $pdo->prepare("SELECT * FROM `safety_analysis_results` WHERE `id` = ? LIMIT 1");
    $rStmt->execute([(string)($resUnsafe1['workerResult']['resultId'] ?? '')]);
    $auditRow = $rStmt->fetch(PDO::FETCH_ASSOC);

    $aadiStatus = (string)$pdo->query("SELECT `account_status` FROM `users` WHERE `id` = 'usr_student_aadi'")->fetchColumn();
    $sosCount = (int)$pdo->query("SELECT COUNT(*) FROM `sos_requests` WHERE `child_id` = 'usr_student_aadi'")->fetchColumn();
    $blockCount = (int)$pdo->query("SELECT COUNT(*) FROM `user_blocks` WHERE `blocker_id` = 'usr_student_aadi' OR `blocked_user_id` = 'usr_student_aadi'")->fetchColumn();

    assertTrue(
        $evId1 !== ''
        && $evId1 === $evId2
        && count($uniqueEvents) === 1
        && is_array($auditRow)
        && $auditRow['analysis_version'] === '1.0'
        && $auditRow['provider_id'] === 'deepseek'
        && $auditRow['model_version'] === 'deepseek-flash'
        && $auditRow['risk_category'] === 'GROOMING_INDICATORS'
        && $auditRow['severity'] === 'high'
        && (int)$auditRow['risk_score'] >= 75
        && $auditRow['review_status'] === 'unreviewed'
        && !empty($auditRow['processed_at'])
        && $aadiStatus === 'active'
        && $sosCount === 0
        && $blockCount === 0,
        'P13.7 Unsafe conversation escalates with stable deduplication, full audit trail, and zero auto-suspension/SOS',
        json_encode([
            'evId1' => $evId1,
            'evId2' => $evId2,
            'uniqueEvents' => $uniqueEvents,
            'auditRow' => $auditRow,
            'aadiStatus' => $aadiStatus,
            'sosCount' => $sosCount,
            'blockCount' => $blockCount,
            'worker1' => $resUnsafe1['workerResult'] ?? null,
        ])
    );
} finally {
    foreach (array_unique($createdEventIds) as $eid) {
        $pdo->prepare("DELETE FROM `notifications` WHERE `reference_type` = 'safety_event' AND `reference_id` = ?")->execute([$eid]);
        $pdo->prepare("DELETE FROM `safety_events` WHERE `id` = ?")->execute([$eid]);
    }
    foreach ($createdJobIds as $jid) {
        $pdo->prepare("DELETE FROM `safety_analysis_usage_logs` WHERE `job_id` = ?")->execute([$jid]);
        $pdo->prepare("DELETE FROM `safety_analysis_results` WHERE `job_id` = ?")->execute([$jid]);
        $pdo->prepare("DELETE FROM `safety_analysis_jobs` WHERE `id` = ?")->execute([$jid]);
    }
    foreach ($createdMsgIds as $mid) {
        $pdo->prepare("DELETE FROM `messages` WHERE `id` = ?")->execute([$mid]);
    }
}

echo "\n-----------------------------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "-----------------------------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
