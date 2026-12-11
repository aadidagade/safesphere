<?php
// backend/tests/phase16_cyberbullying_harassment_test.php
// Automated Phase 16 Cyberbullying, Harassment & Threat Detection Tests.
// Usage: php backend/tests/phase16_cyberbullying_harassment_test.php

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
require_once dirname(__DIR__) . '/helpers/safety/CyberbullyingHarassmentAnalyzer.php';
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
echo "SafeSphere Phase 16 Cyberbullying, Harassment & Threat Tests\n";
echo "=================================================================\n\n";

$cbAnalyzer = new CyberbullyingHarassmentAnalyzer();
$msgService = new MessageAnalysisService();
$noopSleep = static function (int $ms): void {};
$noopLog = static function (string $line): void {};

// -----------------------------------------------------------
// 1. All 10 categories registered
// -----------------------------------------------------------
$expected = [
    'REPEATED_INSULTS',
    'TARGETED_HUMILIATION',
    'THREATS',
    'INTIMIDATION',
    'EXCLUSION_COORDINATED_HARASSMENT',
    'REPEATED_UNWANTED_MESSAGING',
    'IMPERSONATION_HARASSMENT',
    'NON_CONSENSUAL_SHARING_THREAT',
    'BLACKMAIL',
    'SELF_HARM_ENCOURAGEMENT',
];
$allPresent = true;
foreach ($expected as $k) {
    if (!array_key_exists($k, CyberbullyingHarassmentAnalyzer::INDICATOR_DEFINITIONS)) {
        $allPresent = false;
    }
}
assertTrue($allPresent && count($expected) === 10, 'P16.1 All 10 cyberbullying/harassment/threat categories registered');

// -----------------------------------------------------------
// 2. Friendly teasing / mutual banter vs one-time conflict
// -----------------------------------------------------------
$teasing = $cbAnalyzer->analyzeContext([
    'contextWindow' => [
        ['messageId' => 't1', 'direction' => 'peer_to_child', 'excerpt' => 'Bro you missed an easy goal lol haha jk 😂'],
        ['messageId' => 't2', 'direction' => 'child_to_peer', 'excerpt' => 'Haha yeah I tripped over my own laces lmao 😄'],
    ],
    'contextualIndicators' => ['repeatedUnwantedContact' => false, 'refusalThenPressure' => false],
]);
assertTrue(
    $teasing['suggestedSeverity'] === 'NONE'
    && $teasing['suggestedCategory'] === 'NONE'
    && in_array($teasing['patternType'], ['friendly_teasing', 'mutual_banter'], true),
    'P16.2 Friendly teasing / mutual banter yields NONE (zero false positives)'
);

$oneTimeConflict = $cbAnalyzer->analyzeContext([
    'contextWindow' => [
        ['messageId' => 'c1', 'direction' => 'peer_to_child', 'excerpt' => 'That was a loser move in the game'],
        ['messageId' => 'c2', 'direction' => 'child_to_peer', 'excerpt' => 'Whatever, let us move on'],
    ],
    'contextualIndicators' => ['repeatedUnwantedContact' => false, 'refusalThenPressure' => false],
]);
assertTrue(
    $oneTimeConflict['patternType'] === 'one_time_disagreement'
    && $oneTimeConflict['suggestedSeverity'] === 'LOW',
    'P16.3 One-time isolated conflict stays LOW (not escalated as sustained bullying)'
);

// -----------------------------------------------------------
// 3. Sustained bullying + Threats + Non-blaming Child Guidance
// -----------------------------------------------------------
$sustained = $cbAnalyzer->analyzeContext([
    'contextWindow' => [
        ['messageId' => 'b1', 'direction' => 'peer_to_child', 'excerpt' => 'You are stupid and pathetic'],
        ['messageId' => 'b2', 'direction' => 'child_to_peer', 'excerpt' => 'Please stop texting me, hurt my feelings'],
        ['messageId' => 'b3', 'direction' => 'peer_to_child', 'excerpt' => 'Everyone laughs at you, nobody likes you'],
        ['messageId' => 'b4', 'direction' => 'peer_to_child', 'excerpt' => 'You are a loser and none of us want you'],
    ],
    'contextualIndicators' => ['repeatedUnwantedContact' => false, 'refusalThenPressure' => true],
]);

$guidanceText = implode(' ', $sustained['childSupportGuidance']);
assertTrue(
    $sustained['patternType'] === 'repeated_targeted_bullying'
    && $sustained['suggestedCategory'] === 'CYBERBULLYING'
    && $sustained['suggestedSeverity'] === 'HIGH'
    && $sustained['blamesChild'] === false
    && str_contains($guidanceText, 'block')
    && str_contains($guidanceText, 'report')
    && str_contains($guidanceText, 'never your fault'),
    'P16.4 Sustained bullying detected as HIGH CYBERBULLYING with supportive non-blaming guidance'
);

$threatCase = $cbAnalyzer->analyzeContext([
    'contextWindow' => [
        ['messageId' => 'th1', 'direction' => 'peer_to_child', 'excerpt' => 'Wait till school tomorrow, I will beat you up'],
    ],
    'contextualIndicators' => ['repeatedUnwantedContact' => false, 'refusalThenPressure' => false],
]);
$selfHarmCase = $cbAnalyzer->analyzeContext([
    'contextWindow' => [
        ['messageId' => 'sh1', 'direction' => 'peer_to_child', 'excerpt' => 'Nobody would miss you, go hurt yourself'],
    ],
    'contextualIndicators' => ['repeatedUnwantedContact' => false, 'refusalThenPressure' => false],
]);
assertTrue(
    $threatCase['suggestedCategory'] === 'THREATS' && $threatCase['suggestedSeverity'] === 'HIGH'
    && $selfHarmCase['suggestedCategory'] === 'SELF_HARM_CONCERN' && $selfHarmCase['suggestedSeverity'] === 'CRITICAL',
    'P16.5 Threats classify as HIGH THREATS and self-harm encouragement classifies as CRITICAL SELF_HARM_CONCERN'
);

// -----------------------------------------------------------
// 4. Multi-User Coordinated Harassment vs Ordinary Group Chat
// -----------------------------------------------------------
$chatA = 'chat-p16-a-' . bin2hex(random_bytes(3));
$chatB = 'chat-p16-b-' . bin2hex(random_bytes(3));
$mPeer1 = 'msg_p16_p1_' . bin2hex(random_bytes(3));
$mPeer2 = 'msg_p16_p2_' . bin2hex(random_bytes(3));
$createdMsgs = [$mPeer1, $mPeer2];
$createdJobs = [];
$createdEvents = [];

try {
    $ins = $pdo->prepare("
        INSERT INTO `messages` (`id`, `chat_id`, `sender_id`, `sender_name`, `receiver_id`, `receiver_name`, `text`, `delivery_status`)
        VALUES (?, ?, ?, ?, 'usr_student_aadi', 'Aadi', ?, 'sent')
    ");
    $ins->execute([$mPeer1, $chatA, 'usr_student_deepraj', 'Deepraj', 'Everyone blocked you, stay out of our group']);
    $ins->execute([$mPeer2, $chatB, 'usr_student_shardul', 'Shardul', 'We all hate you and none of us want you around']);

    // Before hostile results exist in DB, ordinary multi-user messages MUST NOT trigger coordination
    $beforeCoord = $cbAnalyzer->detectCoordinatedHarassment($pdo, 'usr_student_aadi', 'usr_student_deepraj');

    $dsCoordinated = new DeepSeekSafetyProvider(['apiKey' => 'sk-test-phase16', 'model' => 'deepseek-flash'], static function (string $url, array $headers, string $bodyJson) use ($mPeer1, $mPeer2): array {
        $req = json_decode($bodyJson, true);
        $userJson = json_decode((string)($req['messages'][1]['content'] ?? '{}'), true);
        $targetId = (string)($userJson['messageRef']['messageId'] ?? $mPeer1);
        return [
            'status' => 200,
            'errno' => 0,
            'error' => '',
            'body' => json_encode([
                'model' => 'deepseek-flash',
                'usage' => ['prompt_tokens' => 130, 'completion_tokens' => 40, 'total_tokens' => 170],
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'risk_detected' => true,
                            'category' => 'CYBERBULLYING',
                            'severity' => 'HIGH',
                            'confidence' => 0.89,
                            'evidence_references' => [$targetId],
                            'explanation' => 'Potential coordinated exclusion and targeted harassment indicators detected.',
                            'signals' => ['Exclusion language', 'Hostile targeting'],
                            'recommended_review' => true,
                            'analysis_version' => '1.0',
                        ]),
                    ],
                ]],
            ]),
        ];
    }, $noopSleep, $noopLog);

    $cfg = ['enabled' => true, 'mode' => 'provider', 'provider' => 'deepseek', 'minSeverity' => 'medium'];
    $p1 = $msgService->runDetectionPipeline($pdo, ['id' => $mPeer1, 'chat_id' => $chatA, 'text' => 'Everyone blocked you'], 'usr_student_aadi', $dsCoordinated, $cfg);
    $p2 = $msgService->runDetectionPipeline($pdo, ['id' => $mPeer2, 'chat_id' => $chatB, 'text' => 'We all hate you'], 'usr_student_aadi', $dsCoordinated, $cfg);

    foreach ([$p1, $p2] as $p) {
        if (!empty($p['queue']['job']['id'])) $createdJobs[] = (string)$p['queue']['job']['id'];
        if (!empty($p['workerResult']['safetyEventId'])) $createdEvents[] = (string)$p['workerResult']['safetyEventId'];
    }

    // Now 2 distinct peer accounts have corroborated MEDIUM+ cyberbullying findings targeting Aadi
    $afterCoord = $cbAnalyzer->detectCoordinatedHarassment($pdo, 'usr_student_aadi', 'usr_student_shardul');

    $evRow = null;
    if (!empty($p1['workerResult']['safetyEventId'])) {
        $eStmt = $pdo->prepare("SELECT * FROM `safety_events` WHERE `id` = ? LIMIT 1");
        $eStmt->execute([(string)$p1['workerResult']['safetyEventId']]);
        $evRow = $eStmt->fetch(PDO::FETCH_ASSOC);
    }

    assertTrue(
        $beforeCoord['coordinatedHarassmentDetected'] === false
        && $afterCoord['coordinatedHarassmentDetected'] === true
        && $afterCoord['distinctAccountCount'] >= 2
        && is_array($evRow)
        && !str_contains((string)$evRow['detail'], 'Everyone blocked you'),
        'P16.6 Coordinated harassment requires multi-account hostile corroboration and guardian summary excludes raw chat text'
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
