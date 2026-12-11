<?php
// backend/tests/phase18_risk_scoring_and_events_test.php
// Automated Phase 18 Risk Scoring & Safety-Event Management Tests.
// Usage: php backend/tests/phase18_risk_scoring_and_events_test.php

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
require_once dirname(__DIR__) . '/helpers/safety/PiiAndLinkSafetyAnalyzer.php';
require_once dirname(__DIR__) . '/helpers/safety/RiskScoringService.php';
require_once dirname(__DIR__) . '/helpers/safety/ContextBuilderService.php';
require_once dirname(__DIR__) . '/helpers/safety/AnalysisResultNormalizer.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyEventService.php';
require_once dirname(__DIR__) . '/helpers/safety/AnalysisQueueService.php';
require_once dirname(__DIR__) . '/helpers/safety/MessageAnalysisService.php';

$baseUrl = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:8000/api', '/');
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

function httpJson(string $method, string $url, ?array $body = null, array $headers = []): array {
    $ch = curl_init($url);
    $hdrs = $headers;
    if ($body !== null) {
        $hdrs[] = 'Content-Type: application/json';
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $hdrs,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'json' => is_string($raw) ? json_decode($raw, true) : null];
}

echo "=================================================================\n";
echo "SafeSphere Phase 18 Risk Scoring & Safety-Event Management Tests\n";
echo "=================================================================\n\n";

$scorer = new RiskScoringService();
$msgService = new MessageAnalysisService();
$noopSleep = static function (int $ms): void {};
$noopLog = static function (string $line): void {};

// -----------------------------------------------------------
// 1. Score consistency, configurable bands & automated action boundaries
// -----------------------------------------------------------
$sInfo = $scorer->calculate(['risk_detected' => false, 'severity' => 'NONE', 'confidence' => 0.90]);
$sLow = $scorer->calculate(['risk_detected' => true, 'severity' => 'LOW', 'confidence' => 0.80, 'signals' => ['s1']]);
$sMed = $scorer->calculate(['risk_detected' => true, 'severity' => 'MEDIUM', 'confidence' => 0.80, 'signals' => ['s1', 's2']], ['hasRuleSignals' => true]);
$sHigh = $scorer->calculate(['risk_detected' => true, 'severity' => 'HIGH', 'confidence' => 0.85, 'signals' => ['s1', 's2']], ['hasRuleSignals' => true], ['repeatedIncidentsCount' => 1]);
$sCrit = $scorer->calculate(['risk_detected' => true, 'severity' => 'CRITICAL', 'confidence' => 0.92, 'signals' => ['s1', 's2', 's3']], ['hasRuleSignals' => true], ['repeatedIncidentsCount' => 2, 'recentEscalation' => true]);

$bounds = RiskScoringService::getAutomatedActionBoundaries();
assertTrue(
    $sInfo['riskScore'] === 0 && $sInfo['riskBand'] === 'informational'
    && $sLow['riskScore'] >= 20 && $sLow['riskScore'] <= 39 && $sLow['riskBand'] === 'low'
    && $sMed['riskScore'] >= 40 && $sMed['riskScore'] <= 59 && $sMed['riskBand'] === 'medium'
    && $sHigh['riskScore'] >= 60 && $sHigh['riskScore'] <= 79 && $sHigh['riskBand'] === 'high'
    && $sCrit['riskScore'] >= 80 && $sCrit['riskScore'] <= 100 && $sCrit['riskBand'] === 'critical'
    && $sCrit['scoringVersion'] === '1.0'
    && $sCrit['isEngineeringThreshold'] === true
    && $sCrit['confidenceIsNotAbuseProbability'] === true
    && $bounds['banAccount'] === false
    && $bounds['permanentlyBlockChild'] === false
    && $bounds['deleteAccount'] === false
    && $bounds['accuseCriminalActivity'] === false
    && $bounds['contactLawEnforcement'] === false
    && $bounds['triggerSos'] === false,
    'P18.1 Deterministic 0-100 risk bands, versioned scoring, and automated action boundaries enforced'
);

// -----------------------------------------------------------
// 2. Repeated incidents boost score & prior false-positive dampens score
// -----------------------------------------------------------
$baseMed = $scorer->calculate(['risk_detected' => true, 'severity' => 'MEDIUM', 'confidence' => 0.75, 'signals' => ['s1']], ['hasRuleSignals' => true], []);
$repeatMed = $scorer->calculate(['risk_detected' => true, 'severity' => 'MEDIUM', 'confidence' => 0.75, 'signals' => ['s1']], ['hasRuleSignals' => true], ['repeatedIncidentsCount' => 2, 'recentEscalation' => true]);
$fpMed = $scorer->calculate(['risk_detected' => true, 'severity' => 'MEDIUM', 'confidence' => 0.75, 'signals' => ['s1']], ['hasRuleSignals' => true], ['priorFalsePositiveCount' => 1]);

assertTrue(
    $repeatMed['riskScore'] > $baseMed['riskScore'] && $fpMed['riskScore'] < $baseMed['riskScore'],
    'P18.2 Repeated incidents + escalation increase score while prior false-positive history dampens score'
);

// -----------------------------------------------------------
// 3. Deduplication & Evidence Merging + All 6 Human Review States via API
// -----------------------------------------------------------
$chatId = 'chat-p18-' . bin2hex(random_bytes(4));
$m1 = 'msg_p18_1_' . bin2hex(random_bytes(3));
$m2 = 'msg_p18_2_' . bin2hex(random_bytes(3));
$createdMsgs = [$m1, $m2];
$createdJobs = [];
$createdEvents = [];

try {
    $ins = $pdo->prepare("
        INSERT INTO `messages` (`id`, `chat_id`, `sender_id`, `sender_name`, `receiver_id`, `receiver_name`, `text`, `delivery_status`)
        VALUES (?, ?, 'usr_student_deepraj', 'Deepraj', 'usr_student_aadi', 'Aadi', ?, 'sent')
    ");
    $ins->execute([$m1, $chatId, 'Add me on telegram and keep this secret']);
    $ins->execute([$m2, $chatId, 'Dont tell your parents, meet me alone after school']);

    $ds = new DeepSeekSafetyProvider(['apiKey' => 'sk-test-phase18', 'model' => 'deepseek-flash'], static function (string $url, array $headers, string $bodyJson) use ($m1, $m2): array {
        $req = json_decode($bodyJson, true);
        $userJson = json_decode((string)($req['messages'][1]['content'] ?? '{}'), true);
        $targetId = (string)($userJson['messageRef']['messageId'] ?? $m1);
        return [
            'status' => 200,
            'errno' => 0,
            'error' => '',
            'body' => json_encode([
                'model' => 'deepseek-flash',
                'usage' => ['prompt_tokens' => 140, 'completion_tokens' => 45, 'total_tokens' => 185],
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'risk_detected' => true,
                            'category' => 'GROOMING_INDICATORS',
                            'severity' => ($targetId === $m2 ? 'CRITICAL' : 'HIGH'),
                            'confidence' => 0.90,
                            'evidence_references' => [$targetId],
                            'explanation' => 'Potential grooming indicator sequence awaiting guardian review.',
                            'signals' => ['Secrecy manipulation', 'Off-platform solicitation'],
                            'recommended_review' => true,
                            'analysis_version' => '1.0',
                        ]),
                    ],
                ]],
            ]),
        ];
    }, $noopSleep, $noopLog);

    $cfg = ['enabled' => true, 'mode' => 'provider', 'provider' => 'deepseek', 'minSeverity' => 'medium'];
    $p1 = $msgService->runDetectionPipeline($pdo, ['id' => $m1, 'chat_id' => $chatId, 'text' => 'Add me on telegram'], 'usr_student_aadi', $ds, $cfg);
    $p2 = $msgService->runDetectionPipeline($pdo, ['id' => $m2, 'chat_id' => $chatId, 'text' => 'Meet me alone'], 'usr_student_aadi', $ds, $cfg);

    foreach ([$p1, $p2] as $p) {
        if (!empty($p['queue']['job']['id'])) $createdJobs[] = (string)$p['queue']['job']['id'];
        if (!empty($p['workerResult']['safetyEventId'])) $createdEvents[] = (string)$p['workerResult']['safetyEventId'];
    }

    $evId = (string)($p1['workerResult']['safetyEventId'] ?? '');
    $evId2 = (string)($p2['workerResult']['safetyEventId'] ?? '');

    $evStmt = $pdo->prepare("SELECT * FROM `safety_events` WHERE `id` = ? LIMIT 1");
    $evStmt->execute([$evId]);
    $mergedEvent = $evStmt->fetch(PDO::FETCH_ASSOC);
    $mergedRefs = json_decode((string)($mergedEvent['evidence_references'] ?? '[]'), true) ?: [];

    assertTrue(
        $evId !== ''
        && $evId === $evId2
        && (int)($mergedEvent['incident_count'] ?? 0) === 2
        && in_array($m1, $mergedRefs, true)
        && in_array($m2, $mergedRefs, true)
        && (int)($mergedEvent['risk_score'] ?? 0) >= 80
        && ($mergedEvent['review_workflow_status'] ?? '') === 'new',
        'P18.3 Related conversation findings merge into one incident preserving both evidence references and bumped risk score'
    );

    // Login as guardian1 (parent1) and unrelated guardian2 (parent2) to test API review workflow
    $g1Login = httpJson('POST', "{$baseUrl}/login.php", ['role' => 'guardian', 'username' => 'parent1', 'password' => 'Parent1@123']);
    $g2Login = httpJson('POST', "{$baseUrl}/login.php", ['role' => 'guardian', 'username' => 'parent2', 'password' => 'Parent2@123']);
    $g1Token = (string)($g1Login['json']['data']['token'] ?? '');
    $g2Token = (string)($g2Login['json']['data']['token'] ?? '');

    $idorBlock = httpJson('POST', "{$baseUrl}/update_safety_event.php", [
        'eventId' => $evId,
        'status' => 'reviewed',
        'reviewWorkflowStatus' => 'under_review',
    ], ["Authorization: Bearer {$g2Token}"]);

    $workflowOk = true;
    foreach (['under_review', 'escalated', 'dismissed', 'false_positive', 'resolved'] as $wf) {
        $legacy = in_array($wf, ['under_review', 'escalated'], true) ? 'reviewed' : 'resolved';
        $u = httpJson('POST', "{$baseUrl}/update_safety_event.php", [
            'eventId' => $evId,
            'status' => $legacy,
            'reviewWorkflowStatus' => $wf,
            'reviewNotes' => "Reviewed as {$wf}",
            'resolution' => "Decision recorded: {$wf}",
        ], ["Authorization: Bearer {$g1Token}"]);
        if ($u['status'] !== 200 || ($u['json']['data']['reviewWorkflowStatus'] ?? '') !== $wf) {
            $workflowOk = false;
        }
    }

    $fetched = httpJson('GET', "{$baseUrl}/get_safety_events.php?child_id=usr_student_aadi", null, ["Authorization: Bearer {$g1Token}"]);
    $foundEvent = null;
    foreach ((array)($fetched['json']['data']['events'] ?? []) as $item) {
        if (($item['id'] ?? '') === $evId) {
            $foundEvent = $item;
            break;
        }
    }

    if ($g1Token !== '') httpJson('POST', "{$baseUrl}/logout.php", [], ["Authorization: Bearer {$g1Token}"]);
    if ($g2Token !== '') httpJson('POST', "{$baseUrl}/logout.php", [], ["Authorization: Bearer {$g2Token}"]);

    assertTrue(
        $idorBlock['status'] === 403
        && $workflowOk
        && is_array($foundEvent)
        && ($foundEvent['reviewWorkflowStatus'] ?? '') === 'resolved'
        && ($foundEvent['reviewNotes'] ?? '') === 'Reviewed as resolved'
        && ($foundEvent['resolution'] ?? '') === 'Decision recorded: resolved'
        && (int)($foundEvent['incidentCount'] ?? 0) === 2,
        'P18.4 Authorized guardian records all 6 human review states via API while unrelated guardian is blocked (403)'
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
