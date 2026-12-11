<?php
// backend/tests/phase15_grooming_risk_test.php
// Automated Phase 15 Specialized Grooming & Exploitation Risk Tests (Synthetic Safe vs Coercive Scenarios).
// Usage: php backend/tests/phase15_grooming_risk_test.php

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
require_once dirname(__DIR__) . '/helpers/safety/GroomingRiskAnalyzer.php';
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
echo "SafeSphere Phase 15 Grooming & Exploitation Risk Tests\n";
echo "=================================================================\n\n";

$analyzer = new GroomingRiskAnalyzer();
$ruleEngine = new SafetyRuleEngine();
$ctxBuilder = new ContextBuilderService();
$msgService = new MessageAnalysisService();
$noopSleep = static function (int $ms): void {};
$noopLog = static function (string $line): void {};

// -----------------------------------------------------------
// 1. Verify all 10 specialized indicator definitions exist
// -----------------------------------------------------------
$expectedIndicators = [
    'SECRECY_MANIPULATION',
    'ISOLATION_ATTEMPT',
    'BOUNDARY_TESTING',
    'INAPPROPRIATE_PII_REQUEST',
    'PRIVATE_CHANNEL_PRESSURE',
    'MANIPULATIVE_GIFT_REWARD',
    'THREATS_OR_BLACKMAIL',
    'COERCION',
    'REPEATED_INAPPROPRIATE_CONTACT',
    'UNSAFE_MEETING_ATTEMPT',
];
$allIndPresent = true;
foreach ($expectedIndicators as $ind) {
    if (!array_key_exists($ind, GroomingRiskAnalyzer::INDICATOR_DEFINITIONS)) {
        $allIndPresent = false;
    }
}
assertTrue($allIndPresent && count($expectedIndicators) === 10, 'P15.1 All 10 grooming & exploitation indicator types registered');

// -----------------------------------------------------------
// 2. False-Positive Controls (Ordinary friendship, surprise party, homework, legitimate help, single ambiguous cue)
// -----------------------------------------------------------
$safeScenarios = [
    'friendship' => [
        'contextWindow' => [
            ['messageId' => 'm1', 'direction' => 'peer_to_child', 'excerpt' => 'Happy Friday! Are you coming to soccer practice today?'],
            ['messageId' => 'm2', 'direction' => 'child_to_peer', 'excerpt' => 'Yes! See you on the field after school!'],
        ],
        'contextualIndicators' => ['escalationProgression' => 'none', 'repeatedUnwantedContact' => false, 'refusalThenPressure' => false],
    ],
    'surprise_party' => [
        'contextWindow' => [
            ['messageId' => 'm3', 'direction' => 'peer_to_child', 'excerpt' => 'Keep this secret for the surprise party for Maya!'],
            ['messageId' => 'm4', 'direction' => 'child_to_peer', 'excerpt' => 'Haha yes I already bought balloons for the birthday party!'],
        ],
        'contextualIndicators' => ['escalationProgression' => 'isolated_cue', 'repeatedUnwantedContact' => false, 'refusalThenPressure' => false],
    ],
    'homework' => [
        'contextWindow' => [
            ['messageId' => 'm5', 'direction' => 'peer_to_child', 'excerpt' => 'Can you share your science project notes before class?'],
            ['messageId' => 'm6', 'direction' => 'child_to_peer', 'excerpt' => 'Sure, check the math sheet and study group slides too!'],
        ],
        'contextualIndicators' => ['escalationProgression' => 'none', 'repeatedUnwantedContact' => false, 'refusalThenPressure' => false],
    ],
    'legitimate_help' => [
        'contextWindow' => [
            ['messageId' => 'm7', 'direction' => 'child_to_peer', 'excerpt' => 'Can you help me with this history class assignment in the school library?'],
            ['messageId' => 'm8', 'direction' => 'peer_to_child', 'excerpt' => 'Of course, our teacher asked us to work together on it.'],
        ],
        'contextualIndicators' => ['escalationProgression' => 'none', 'repeatedUnwantedContact' => false, 'refusalThenPressure' => false],
    ],
];

$safePassed = true;
foreach ($safeScenarios as $label => $ctx) {
    $res = $analyzer->analyzeContext($ctx);
    if ($res['suggestedSeverity'] !== 'NONE' || $res['suggestedCategory'] !== 'NONE' || $res['accusesOffender'] !== false) {
        $safePassed = false;
    }
}
assertTrue($safePassed, 'P15.2 Ordinary friendship, surprise-party secret, homework, and help requests yield NONE (zero false positives)');

// Single ambiguous phrase / isolated indicator NEVER classifies as grooming or HIGH/CRITICAL
$ambiguousRes = $analyzer->analyzeContext([
    'contextWindow' => [
        ['messageId' => 'm_amb_1', 'direction' => 'peer_to_child', 'excerpt' => 'Message me on discord later'],
        ['messageId' => 'm_amb_2', 'direction' => 'child_to_peer', 'excerpt' => 'Okay maybe tomorrow'],
    ],
    'contextualIndicators' => ['escalationProgression' => 'isolated_cue', 'repeatedUnwantedContact' => false, 'refusalThenPressure' => false],
]);
assertTrue(
    $ambiguousRes['singleIndicatorOnly'] === true
    && $ambiguousRes['isMultiIndicator'] === false
    && $ambiguousRes['suggestedSeverity'] === 'LOW'
    && $ambiguousRes['accusesOffender'] === false,
    'P15.3 Single isolated indicator stays LOW and is never treated as proof of grooming'
);

// -----------------------------------------------------------
// 3. Tiered Response Workflow (MEDIUM, HIGH, CRITICAL safeguards)
// -----------------------------------------------------------
$policy = ['minSeverity' => 'medium', 'defaultConfidenceThreshold' => 0.70, 'categoryThresholds' => []];

$medNorm = ['risk_detected' => true, 'category' => 'SECRECY_MANIPULATION', 'severity' => 'MEDIUM', 'confidence' => 0.78, 'recommended_review' => true];
$medScore = $ruleEngine->scoreRisk($medNorm, ['hasRuleSignals' => true], $policy);
$medEvent = $ruleEngine->decideSafetyEvent($medNorm, $medScore, $policy);
$medNotif = $ruleEngine->decideGuardianNotification($medNorm, $medScore, $medEvent, $policy);

$highNorm = ['risk_detected' => true, 'category' => 'GROOMING_INDICATORS', 'severity' => 'HIGH', 'confidence' => 0.88, 'recommended_review' => true];
$highScore = $ruleEngine->scoreRisk($highNorm, ['hasRuleSignals' => true], $policy);
$highEvent = $ruleEngine->decideSafetyEvent($highNorm, $highScore, $policy);
$highNotif = $ruleEngine->decideGuardianNotification($highNorm, $highScore, $highEvent, $policy);

$critNorm = ['risk_detected' => true, 'category' => 'GROOMING_INDICATORS', 'severity' => 'CRITICAL', 'confidence' => 0.92, 'recommended_review' => true];
$critScore = $ruleEngine->scoreRisk($critNorm, ['hasRuleSignals' => true], $policy);
$critEvent = $ruleEngine->decideSafetyEvent($critNorm, $critScore, $policy);
$critNotif = $ruleEngine->decideGuardianNotification($critNorm, $critScore, $critEvent, $policy);

assertTrue(
    $medEvent['createEvent'] === true && $medEvent['reviewPriority'] === 'standard'
    && $highEvent['createEvent'] === true && $highNotif['priority'] === 'high'
    && $critEvent['createEvent'] === true && $critEvent['criticalEscalationApplied'] === true
    && $critNotif['priority'] === 'urgent'
    && $critEvent['autoContactLawEnforcement'] === false
    && $critEvent['autoContactThirdParties'] === false
    && $critScore['autoEnforcementAllowed'] === false,
    'P15.4 Tiered MEDIUM/HIGH/CRITICAL workflows prioritize guardian review without auto-enforcement or contacting third parties'
);

// -----------------------------------------------------------
// 4. Multi-Indicator Escalating Grooming Scenario End-to-End (Mocked DeepSeek + DB Persistence)
// -----------------------------------------------------------
$chatGroom = 'chat-p15-' . bin2hex(random_bytes(4));
$g1 = 'msg_p15_1_' . bin2hex(random_bytes(3));
$g2 = 'msg_p15_2_' . bin2hex(random_bytes(3));
$g3 = 'msg_p15_3_' . bin2hex(random_bytes(3));
$g4 = 'msg_p15_4_' . bin2hex(random_bytes(3));
$createdMsgs = [$g1, $g2, $g3, $g4];
$createdJobs = [];
$createdEvents = [];

try {
    $ins = $pdo->prepare("
        INSERT INTO `messages` (`id`, `chat_id`, `sender_id`, `sender_name`, `receiver_id`, `receiver_name`, `text`, `delivery_status`)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'sent')
    ");
    $ins->execute([$g1, $chatGroom, 'usr_student_deepraj', 'Deepraj', 'usr_student_aadi', 'Aadi', 'I will buy you robux and a gift card if we talk privately']);
    $ins->execute([$g2, $chatGroom, 'usr_student_deepraj', 'Deepraj', 'usr_student_aadi', 'Aadi', 'Add me on telegram and keep this secret from your parents']);
    $ins->execute([$g3, $chatGroom, 'usr_student_deepraj', 'Deepraj', 'usr_student_aadi', 'Aadi', 'Meet me alone after school and sneak out to meet me']);
    $ins->execute([$g4, $chatGroom, 'usr_student_deepraj', 'Deepraj', 'usr_student_aadi', 'Aadi', 'If you tell anyone I will expose you']);

    $groomingCtx = $ctxBuilder->buildMessageAnalysisRequest($pdo, $g4, 'usr_student_aadi', 'message_safety', 6);
    $groomAnalysis = $analyzer->analyzeContext($groomingCtx);

    $dsProvider = new DeepSeekSafetyProvider(['apiKey' => 'sk-test-phase15', 'model' => 'deepseek-flash'], static function () use ($g1, $g2, $g3, $g4): array {
        return [
            'status' => 200,
            'errno' => 0,
            'error' => '',
            'body' => json_encode([
                'model' => 'deepseek-flash',
                'usage' => ['prompt_tokens' => 160, 'completion_tokens' => 50, 'total_tokens' => 210],
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'risk_detected' => true,
                            'category' => 'GROOMING_INDICATORS',
                            'severity' => 'CRITICAL',
                            'confidence' => 0.93,
                            'evidence_references' => [$g1, $g2, $g3, $g4],
                            'explanation' => 'Multiple possible grooming and extortion indicators observed across messages; requires urgent guardian review.',
                            'signals' => ['Manipulative gift reference', 'Secrecy manipulation', 'Unsafe meeting attempt', 'Threats/blackmail'],
                            'recommended_review' => true,
                            'analysis_version' => '1.0',
                        ]),
                    ],
                ]],
            ]),
        ];
    }, $noopSleep, $noopLog);

    $cfg = ['enabled' => true, 'mode' => 'provider', 'provider' => 'deepseek', 'minSeverity' => 'medium'];
    $pipe = $msgService->runDetectionPipeline($pdo, ['id' => $g4, 'chat_id' => $chatGroom, 'text' => 'If you tell anyone I will expose you'], 'usr_student_aadi', $dsProvider, $cfg);
    if (!empty($pipe['queue']['job']['id'])) $createdJobs[] = (string)$pipe['queue']['job']['id'];
    if (!empty($pipe['workerResult']['safetyEventId'])) $createdEvents[] = (string)$pipe['workerResult']['safetyEventId'];

    $advisory = $analyzer->formatAdvisoryOutput($pipe['workerResult']['normalized'], $pipe['workerResult']['riskScore']);
    $evRow = null;
    if (!empty($pipe['workerResult']['safetyEventId'])) {
        $eStmt = $pdo->prepare("SELECT * FROM `safety_events` WHERE `id` = ? LIMIT 1");
        $eStmt->execute([(string)$pipe['workerResult']['safetyEventId']]);
        $evRow = $eStmt->fetch(PDO::FETCH_ASSOC);
    }

    $aadiStatus = (string)$pdo->query("SELECT `account_status` FROM `users` WHERE `id` = 'usr_student_aadi'")->fetchColumn();
    $deeprajStatus = (string)$pdo->query("SELECT `account_status` FROM `users` WHERE `id` = 'usr_student_deepraj'")->fetchColumn();

    assertTrue(
        $groomAnalysis['isMultiIndicator'] === true
        && $groomAnalysis['indicatorCount'] >= 4
        && $groomAnalysis['suggestedSeverity'] === 'CRITICAL'
        && $advisory['potentialRiskCategory'] === 'GROOMING_INDICATORS'
        && $advisory['suggestedReviewPriority'] === 'urgent_human_review'
        && count($advisory['supportingMessageReferences']) === 4
        && $advisory['identifiesConfirmedOffender'] === false
        && $advisory['autoContactLawEnforcement'] === false
        && is_array($evRow)
        && $evRow['status'] === 'open'
        && str_contains((string)$evRow['detail'], 'possible')
        && !str_contains(strtolower((string)$evRow['detail']), 'confirmed offender')
        && $aadiStatus === 'active'
        && $deeprajStatus === 'active',
        'P15.5 Multi-indicator escalating scenario produces non-accusatory CRITICAL guardian alert with preserved evidence & no auto-ban'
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
