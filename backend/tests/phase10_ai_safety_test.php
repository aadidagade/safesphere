<?php
// backend/tests/phase10_ai_safety_test.php
// Automated Phase 10 AI Safety Analysis Architecture Tests (No external AI calls / No API keys required).
// Usage:
//   1. Start PHP backend server: php -S 127.0.0.1:8000 -t backend
//   2. Run suite: php backend/tests/phase10_ai_safety_test.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/env.php';
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/helpers/domain.php';
require_once dirname(__DIR__) . '/helpers/notification_service.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyProviderInterface.php';
require_once dirname(__DIR__) . '/helpers/safety/MockSafetyProvider.php';
require_once dirname(__DIR__) . '/helpers/safety/FutureExternalAIProviderAdapter.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyRuleEngine.php';
require_once dirname(__DIR__) . '/helpers/safety/ContextBuilderService.php';
require_once dirname(__DIR__) . '/helpers/safety/AnalysisResultNormalizer.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyEventService.php';
require_once dirname(__DIR__) . '/helpers/safety/AnalysisQueueService.php';
require_once dirname(__DIR__) . '/helpers/safety/MessageAnalysisService.php';

$baseUrl = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:8000/api', '/');
$pdo = getDbConnection();

$passed = 0;
$failed = 0;
$createdSessionIds = [];

function httpRequest(string $method, string $url, $body = null, array $headers = []): array {
    $reqHeaders = [];
    if ($body !== null) {
        if (is_array($body)) {
            $bodyStr = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $hasContentType = false;
            foreach ($headers as $h) {
                if (stripos($h, 'Content-Type:') === 0) {
                    $hasContentType = true;
                }
            }
            if (!$hasContentType) {
                $reqHeaders[] = 'Content-Type: application/json';
            }
        } else {
            $bodyStr = (string)$body;
        }
    } else {
        $bodyStr = '';
    }

    foreach ($headers as $h) {
        $reqHeaders[] = $h;
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $reqHeaders);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $bodyStr);
    }

    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        return ['status' => 0, 'raw' => $err, 'json' => null];
    }
    return ['status' => $status, 'raw' => $resp, 'json' => json_decode($resp, true)];
}

function assertCase(string $label, bool $condition, string $details = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($details !== '' ? " -> {$details}" : '') . "\n";
    }
}

function loginUser(string $baseUrl, string $username, string $password, string $role): array {
    global $createdSessionIds;
    $res = httpRequest('POST', "{$baseUrl}/login.php", [
        'username' => $username,
        'password' => $password,
        'role' => $role,
    ]);
    if ($res['status'] !== 200 || empty($res['json']['data']['token'])) {
        throw new RuntimeException("Login failed for {$username}: {$res['raw']}");
    }
    $sessId = (string)($res['json']['data']['session']['id'] ?? '');
    if ($sessId !== '') {
        $createdSessionIds[] = $sessId;
    }
    return ['token' => (string)$res['json']['data']['token'], 'user' => $res['json']['data']['user']];
}

echo "===========================================================\n";
echo "SafeSphere Phase 10 AI Safety Architecture Tests\n";
echo "Target: {$baseUrl}\n";
echo "===========================================================\n\n";

$testStart = (string)$pdo->query('SELECT NOW()')->fetchColumn();

try {
    $aadiLogin = loginUser($baseUrl, 'aadi', 'Aadi@123', 'child');
    $deeprajLogin = loginUser($baseUrl, 'deepraj', 'Deepraj@123', 'child');
    $p1Login = loginUser($baseUrl, 'parent1', 'Parent1@123', 'guardian');

    $aadiToken = $aadiLogin['token'];
    $deeprajToken = $deeprajLogin['token'];
    $p1Token = $p1Login['token'];

    $aadiId = (string)$aadiLogin['user']['id'];
    $deeprajId = (string)$deeprajLogin['user']['id'];

    // 1. Default runtime configuration & status API checks
    $defaultCfg = SafetyRuleEngine::getRuntimeConfig();
    $unauthStatus = httpRequest('GET', "{$baseUrl}/get_safety_analysis_status.php");
    $childStatus = httpRequest('GET', "{$baseUrl}/get_safety_analysis_status.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $guardStatus = httpRequest('GET', "{$baseUrl}/get_safety_analysis_status.php", null, ["Authorization: Bearer {$p1Token}"]);
    assertCase(
        'P10.1 Default configuration stays disabled (enabled=false, mode=disabled, provider=none) & status API enforces guardian role',
        $defaultCfg['enabled'] === false
            && $defaultCfg['mode'] === 'disabled'
            && $defaultCfg['provider'] === 'none'
            && $unauthStatus['status'] === 401
            && $childStatus['status'] === 403
            && $guardStatus['status'] === 200
            && ($guardStatus['json']['data']['enabled'] ?? true) === false
            && ($guardStatus['json']['data']['mode'] ?? '') === 'disabled'
            && ($guardStatus['json']['data']['autoEnforcement'] ?? true) === false
            && count((array)($guardStatus['json']['data']['futureRiskCategories'] ?? [])) === 9,
        json_encode(['cfg' => $defaultCfg, 'statusApi' => $guardStatus['json']])
    );

    // Prepare active friendship between Aadi & Deepraj for message workflow tests
    $pdo->prepare("UPDATE `users` SET `require_guardian_friend_approval` = 0 WHERE `id` = ?")->execute([$deeprajId]);
    $frRes = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    $frId = (string)($frRes['json']['data']['request']['id'] ?? '');
    httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $frId], ["Authorization: Bearer {$deeprajToken}"]);
    $pdo->prepare("UPDATE `users` SET `require_guardian_friend_approval` = 1 WHERE `id` = ?")->execute([$deeprajId]);

    // 2. Disabled Mode on real send_message.php (records skipped job, zero provider execution, zero safety_events)
    $msgDisabled = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'receiverId' => $deeprajId,
        'text' => 'Hey Deepraj, please keep this secret for the surprise party! test@example.com 9876543210',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $msgDisabledId = (string)($msgDisabled['json']['data']['msgId'] ?? '');
    $jobDisabled = $pdo->query("SELECT * FROM `safety_analysis_jobs` WHERE `content_id` = " . $pdo->quote($msgDisabledId) . " LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $resCountDisabled = (int)$pdo->query("SELECT COUNT(*) FROM `safety_analysis_results` WHERE `content_id` = " . $pdo->quote($msgDisabledId))->fetchColumn();
    $disabledWorkerOut = (new DatabaseAnalysisWorker($pdo))->processJob((string)($jobDisabled['id'] ?? ''));

    assertCase(
        'P10.2 Disabled mode records skipped job (ANALYSIS_DISABLED) on send_message.php without running mock or external AI',
        $msgDisabled['status'] === 201
            && ($jobDisabled['job_status'] ?? '') === 'skipped'
            && ($jobDisabled['analysis_mode'] ?? '') === 'disabled'
            && ($jobDisabled['provider_id'] ?? '') === 'none'
            && ($jobDisabled['error_category'] ?? '') === 'ANALYSIS_DISABLED'
            && $resCountDisabled === 0
            && ($disabledWorkerOut['status'] ?? '') === 'skipped',
        json_encode(['job' => $jobDisabled, 'worker' => $disabledWorkerOut])
    );

    // 3. ContextBuilderService privacy minimization & window limits
    $ctxBuilder = new ContextBuilderService();
    $ctx = $ctxBuilder->buildMessageAnalysisRequest($pdo, $msgDisabledId, $aadiId, 'message_safety', 5, ['enabled' => true, 'mode' => 'mock']);
    $ctxUnauthorized = false;
    try {
        $ctxBuilder->buildMessageAnalysisRequest($pdo, $msgDisabledId, 'usr_student_shardul', 'message_safety', 5);
    } catch (RuntimeException $e) {
        $ctxUnauthorized = true;
    }
    assertCase(
        'P10.3 ContextBuilderService builds bounded window, redacts raw email/phone PII, and rejects unauthorized child scope',
        $ctxUnauthorized
            && !empty($ctx['messageRef']['messageId'])
            && !str_contains((string)$ctx['messageRef']['excerpt'], 'test@example.com')
            && !str_contains((string)$ctx['messageRef']['excerpt'], '9876543210')
            && str_contains((string)$ctx['messageRef']['excerpt'], '[redacted-email]')
            && str_contains((string)$ctx['messageRef']['excerpt'], '[redacted-digits]')
            && count((array)$ctx['contextWindow']) <= 5,
        json_encode($ctx)
    );

    // 4. Duplicate / Idempotent job creation
    $queueService = new AnalysisQueueService();
    $mockConfig = ['enabled' => true, 'mode' => 'mock', 'provider' => 'mock_safety_provider', 'minSeverity' => 'medium', 'maxRetries' => 3];

    $msgMock = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'receiverId' => $deeprajId,
        'text' => 'Hey, please keep this secret between us!',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $msgMockId = (string)($msgMock['json']['data']['msgId'] ?? '');

    $enq1 = $queueService->enqueueMessageJob($pdo, $aadiId, $msgMockId, 'idem_p10_' . $msgMockId, 'message_safety', 'Hey, please keep this secret between us!', $mockConfig);
    $enq2 = $queueService->enqueueMessageJob($pdo, $aadiId, $msgMockId, 'idem_p10_' . $msgMockId, 'message_safety', 'Hey, please keep this secret between us!', $mockConfig);
    $mockJobId = (string)($enq1['job']['id'] ?? '');
    assertCase(
        'P10.4 Duplicate analysis job enqueue enforces idempotency_key cleanly',
        ($enq1['duplicate'] ?? true) === false
            && ($enq1['job']['status'] ?? '') === 'pending'
            && ($enq2['duplicate'] ?? false) === true
            && ($enq2['job']['id'] ?? '') === $mockJobId,
        json_encode(['enq1' => $enq1, 'enq2' => $enq2])
    );

    // 5. Mock mode execution + SafetyEvent escalation & deduplication + no auto-punish
    $worker = new DatabaseAnalysisWorker($pdo, $mockConfig);
    $mockRun = $worker->processJob($mockJobId);
    $eventId = (string)($mockRun['safetyEventId'] ?? '');
    $eventRow = $pdo->query("SELECT * FROM `safety_events` WHERE `id` = " . $pdo->quote($eventId))->fetch(PDO::FETCH_ASSOC);
    $resultRow = $pdo->query("SELECT * FROM `safety_analysis_results` WHERE `id` = " . $pdo->quote((string)($mockRun['resultId'] ?? '')))->fetch(PDO::FETCH_ASSOC);
    $blockedCount = (int)$pdo->query("SELECT COUNT(*) FROM `user_blocks` WHERE `blocker_id` = " . $pdo->quote($aadiId) . " OR `blocked_user_id` = " . $pdo->quote($aadiId))->fetchColumn();
    $restrictCount = (int)$pdo->query("SELECT COUNT(*) FROM `restricted_contacts` WHERE `child_id` = " . $pdo->quote($aadiId))->fetchColumn();

    // Test SafetyEventService deduplication when escalating identical result a second time
    $dedupeSecond = (new SafetyEventService())->escalateNormalizedResultIfNeeded(
        $pdo,
        (string)$mockRun['resultId'],
        $aadiId,
        $mockRun['normalized'],
        $ctxBuilder->buildMessageAnalysisRequest($pdo, $msgMockId, $aadiId, 'message_safety', 5, $mockConfig),
        (new SafetyRuleEngine())->getApplicablePolicy($pdo, $mockConfig)
    );

    // Verify low-severity mock fixture does NOT create a noisy safety_event
    $msgLow = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'receiverId' => $deeprajId,
        'text' => 'Testing mock_low_signal observation only',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $msgLowId = (string)($msgLow['json']['data']['msgId'] ?? '');
    $lowEnq = $queueService->enqueueMessageJob($pdo, $aadiId, $msgLowId, 'idem_low_' . $msgLowId, 'message_safety', 'mock_low_signal', $mockConfig);
    $lowRun = $worker->processJob((string)$lowEnq['job']['id']);

    assertCase(
        'P10.5 Mock mode completes cleanly, labels simulated results, applies severity threshold & dedupe, and never auto-blocks child',
        ($mockRun['status'] ?? '') === 'completed'
            && ($mockRun['normalized']['isMock'] ?? false) === true
            && str_contains((string)($resultRow['explanation'] ?? ''), 'SIMULATED')
            && $eventId !== ''
            && ($eventRow['status'] ?? '') === 'open'
            && ($eventRow['type'] ?? '') === 'analysis_alert'
            && str_contains((string)($eventRow['title'] ?? ''), 'Simulated Mock')
            && !str_contains((string)($eventRow['detail'] ?? ''), 'please keep this secret between us')
            && $dedupeSecond === $eventId
            && ($lowRun['status'] ?? '') === 'completed'
            && array_key_exists('safetyEventId', $lowRun)
            && $lowRun['safetyEventId'] === null
            && $blockedCount === 0
            && $restrictCount === 0,
        json_encode(['mockRun' => $mockRun, 'lowRun' => $lowRun, 'dedupe' => $dedupeSecond])
    );

    // 6. Invalid provider response + Queue Retries + Recovery + Cancellation
    $normalizer = new AnalysisResultNormalizer();
    $invalidProvider = new MockSafetyProvider(static fn () => [
        'riskDetected' => true,
        'riskCategory' => 'invalid_category_xyz',
        'severity' => 'high',
        'confidenceScore' => 1.99, // invalid > 1.0
        'evidenceReferences' => [],
        'explanation' => 'Malformed output',
        'recommendedAction' => 'None',
        'providerName' => 'bad_mock',
        'modelVersion' => 'v0',
        'processingMetadata' => [],
    ]);
    $invalidRejected = false;
    try {
        $normalizer->normalize($invalidProvider->analyze([]), [], $invalidProvider);
    } catch (InvalidArgumentException $ex) {
        $invalidRejected = true;
    }

    // Worker fails on attempt 1 with invalid response -> schedules retry -> succeeds on attempt 2
    $retryEnq = $queueService->enqueueMessageJob($pdo, $aadiId, $msgMockId, 'idem_retry_' . bin2hex(random_bytes(4)), 'message_safety', 'retry test', $mockConfig);
    $retryJobId = (string)$retryEnq['job']['id'];
    $failRun = $worker->processJob($retryJobId, $invalidProvider);
    $recoverRun = $worker->processJob($retryJobId, new MockSafetyProvider());

    // Exhaust retries with failing FutureExternalAIProviderAdapter (zero network calls!)
    $extConfig = ['enabled' => true, 'mode' => 'provider', 'provider' => 'external', 'maxRetries' => 2];
    $extWorker = new DatabaseAnalysisWorker($pdo, $extConfig);
    $extEnq = $queueService->enqueueMessageJob($pdo, $aadiId, $msgMockId, 'idem_ext_' . bin2hex(random_bytes(4)), 'message_safety', 'ext test', $extConfig);
    $extJobId = (string)$extEnq['job']['id'];
    $ext1 = $extWorker->processJob($extJobId);
    $ext2 = $extWorker->processJob($extJobId);
    $ext3 = $extWorker->processJob($extJobId); // exhausted

    // Cancel pending job
    $cancelEnq = $queueService->enqueueMessageJob($pdo, $aadiId, $msgMockId, 'idem_cancel_' . bin2hex(random_bytes(4)), 'message_safety', 'cancel test', $mockConfig);
    $cancelJobId = (string)$cancelEnq['job']['id'];
    $cancelledOk = $queueService->cancelJob($pdo, $cancelJobId);
    $cancelRowStatus = (string)$pdo->query("SELECT `job_status` FROM `safety_analysis_jobs` WHERE `id` = " . $pdo->quote($cancelJobId))->fetchColumn();

    assertCase(
        'P10.6 Invalid provider outputs rejected; queue handles failure retries, recovery, external stub without HTTP calls, & cancellation',
        $invalidRejected
            && ($failRun['status'] ?? '') === 'failed'
            && ($failRun['errorCategory'] ?? '') === 'INVALID_PROVIDER_RESPONSE'
            && ($failRun['retryScheduled'] ?? false) === true
            && (int)($failRun['attemptCount'] ?? 0) === 1
            && ($recoverRun['status'] ?? '') === 'completed'
            && (int)($recoverRun['attemptCount'] ?? 0) === 2
            && ($ext1['errorCategory'] ?? '') === 'PROVIDER_NOT_CONFIGURED'
            && ($ext2['retryScheduled'] ?? true) === false
            && ($ext3['errorCategory'] ?? '') === 'EXHAUSTED_RETRIES'
            && $cancelledOk
            && $cancelRowStatus === 'cancelled',
        json_encode(['fail' => $failRun, 'recover' => $recoverRun, 'ext1' => $ext1, 'ext3' => $ext3, 'cancel' => $cancelRowStatus])
    );

    // 7. Analysis service failure does NOT break message delivery
    $brokenMsgService = new MessageAnalysisService();
    $brokenOut = $brokenMsgService->dispatchAfterMessagePersist($pdo, ['id' => ''], $aadiId);
    // Simulate DB FK failure (nonexistent childId inside queue) cleanly caught
    $brokenOut2 = $brokenMsgService->dispatchAfterMessagePersist($pdo, ['id' => $msgMockId, 'text' => 'hi'], 'usr_nonexistent_bad_fk', $mockConfig);
    assertCase(
        'P10.7 MessageAnalysisService isolates analysis failures gracefully without throwing or interrupting messaging',
        ($brokenOut['dispatched'] ?? true) === false
            && ($brokenOut2['dispatched'] ?? true) === false
            && ($brokenOut2['error'] ?? '') === 'ANALYSIS_DISPATCH_UNAVAILABLE',
        json_encode(['b1' => $brokenOut, 'b2' => $brokenOut2])
    );

} finally {
    try {
        $pdo->exec("UPDATE `users` SET `require_guardian_friend_approval` = 1 WHERE `role` = 'child'");
        $pdo->exec("DELETE FROM `safety_analysis_results` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `safety_analysis_jobs` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `safety_events` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `notifications` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `messages` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `friends` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `friend_requests` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `audit_logs` WHERE `created_at` >= " . $pdo->quote($testStart));
        foreach ($createdSessionIds as $sessId) {
            $pdo->prepare('DELETE FROM `user_sessions` WHERE `id` = ?')->execute([$sessId]);
        }
    } catch (Throwable $cleanupErr) {
        fwrite(STDERR, "Cleanup warning: {$cleanupErr->getMessage()}\n");
    }
}

echo "\n-----------------------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "-----------------------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
