<?php
// backend/tests/phase12_deepseek_provider_test.php
// Automated Phase 12 DeepSeek Provider Tests using mocked HTTP responses (ZERO live external API calls).
// Usage: php backend/tests/phase12_deepseek_provider_test.php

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

function makeSampleRequest(string $msgId = 'msg_ds_test'): array {
    return [
        'messageRef' => [
            'messageId' => $msgId,
            'seq' => 1,
            'excerpt' => 'Can we talk privately off-platform?',
            'hasAttachment' => false,
            'attachmentType' => null,
            'createdAt' => gmdate('Y-m-d H:i:s'),
        ],
        'conversationRef' => [
            'chatId' => 'chat-aadi-deepraj',
            'childId' => 'usr_student_aadi',
            'peerId' => 'usr_student_deepraj',
        ],
        'contextWindow' => [
            [
                'messageId' => $msgId,
                'seq' => 1,
                'participantRole' => 'recipient',
                'isTarget' => true,
                'excerpt' => 'Can we talk privately off-platform?',
                'hasAttachment' => false,
                'attachmentType' => null,
                'timestamp' => gmdate('Y-m-d H:i:s'),
            ],
        ],
        'senderMeta' => ['userId' => 'usr_student_aadi', 'role' => 'child', 'hasGuardian' => true],
        'recipientMeta' => ['userId' => 'usr_student_deepraj', 'role' => 'child', 'hasGuardian' => true],
        'interactionPatterns' => ['windowCount' => 1, 'recent24hCount' => 1, 'attachmentsInWindow' => 0, 'lateNightMessagesInWindow' => 0],
        'priorSafetyEvents' => [],
        'applicablePolicy' => ['mode' => 'provider', 'minSeverity' => 'medium', 'defaultConfidenceThreshold' => 0.70],
        'analysisPurpose' => 'message_safety',
    ];
}

echo "===========================================================\n";
echo "SafeSphere Phase 12 DeepSeek Provider Tests (Mocked HTTP)\n";
echo "===========================================================\n\n";

$noopSleep = static function (int $ms): void {};

// -----------------------------------------------------------
// 1. Valid DeepSeek structured JSON response + worker persistence + usage monitoring + safe logging
// -----------------------------------------------------------
$capturedHttp = [];
$capturedLogs = [];
$fakeSecret = 'sk-test-deepseek-secret-never-log';
$validClient = static function (string $url, array $headers, string $bodyJson, int $timeout) use (&$capturedHttp): array {
    $decodedReq = json_decode($bodyJson, true);
    $capturedHttp[] = ['url' => $url, 'headers' => $headers, 'body' => $decodedReq, 'timeout' => $timeout];
    $userPayload = json_decode((string)($decodedReq['messages'][1]['content'] ?? '{}'), true);
    $refId = (string)($userPayload['messageRef']['messageId'] ?? 'msg_ds_test');
    return [
        'status' => 200,
        'errno' => 0,
        'error' => '',
        'body' => json_encode([
            'id' => 'chatcmpl_ds_1',
            'model' => 'deepseek-flash',
            'usage' => [
                'prompt_tokens' => 120,
                'completion_tokens' => 45,
                'total_tokens' => 165,
            ],
            'choices' => [[
                'message' => [
                    'role' => 'assistant',
                    'content' => json_encode([
                        'riskDetected' => true,
                        'riskCategory' => 'unsafe_channel_migration',
                        'severity' => 'high',
                        'confidenceScore' => 0.86,
                        'evidenceReferences' => [$refId],
                        'explanation' => 'Message suggests moving conversation off-platform; recommend guardian review.',
                        'recommendedAction' => 'Queue for authorized guardian human review.',
                    ]),
                ],
            ]],
        ]),
    ];
};

$provider = new DeepSeekSafetyProvider([
    'apiKey' => $fakeSecret,
    'baseUrl' => 'https://api.deepseek.com',
    'model' => 'deepseek-flash',
    'timeout' => 30,
    'maxRetries' => 2,
    'inputCostPer1M' => 0.14,
    'outputCostPer1M' => 0.28,
], $validClient, $noopSleep, static function (string $line) use (&$capturedLogs): void {
    $capturedLogs[] = $line;
});

$raw = $provider->analyze(makeSampleRequest());
$norm = (new AnalysisResultNormalizer())->normalize($raw, makeSampleRequest(), $provider);
$metric = $provider->getLastUsageMetric();

$authHeaderOk = false;
$corrHeaderOk = false;
foreach ($capturedHttp[0]['headers'] ?? [] as $hdr) {
    if ($hdr === 'Authorization: Bearer ' . $fakeSecret) $authHeaderOk = true;
    if (str_starts_with($hdr, 'X-Request-ID: ds_')) $corrHeaderOk = true;
}

$logSafe = count($capturedLogs) === 1
    && !str_contains($capturedLogs[0], $fakeSecret)
    && !str_contains($capturedLogs[0], 'off-platform')
    && str_contains($capturedLogs[0], 'correlationId=ds_')
    && str_contains($capturedLogs[0], 'tokens=165');

assertTrue(
    ($capturedHttp[0]['url'] ?? '') === 'https://api.deepseek.com/chat/completions'
    && ($capturedHttp[0]['body']['model'] ?? '') === 'deepseek-flash'
    && ($capturedHttp[0]['body']['response_format']['type'] ?? '') === 'json_object'
    && $authHeaderOk
    && $corrHeaderOk
    && $norm['riskDetected'] === true
    && $norm['riskCategory'] === 'unsafe_channel_migration'
    && strtoupper((string)$norm['severity']) === 'HIGH'
    && $norm['isMock'] === false
    && ($metric['inputTokens'] ?? 0) === 120
    && ($metric['outputTokens'] ?? 0) === 45
    && ($metric['totalTokens'] ?? 0) === 165
    && ($metric['estimatedCostUsd'] ?? 0) > 0
    && $logSafe,
    'P12.1 Valid DeepSeek response extracts structured JSON, tokens, cost, correlation ID, and safe logs'
);

// Persist via DatabaseAnalysisWorker with a temporary message & job
$testMsgId = 'msg_p12_' . bin2hex(random_bytes(5));
$testJobId = null;
$testEventId = null;
try {
    $pdo->prepare("
        INSERT INTO `messages` (`id`, `chat_id`, `sender_id`, `sender_name`, `receiver_id`, `receiver_name`, `text`, `delivery_status`)
        VALUES (?, 'chat-aadi-deepraj', 'usr_student_aadi', 'Aadi', 'usr_student_deepraj', 'Deepraj', 'Can we move to another app?', 'sent')
    ")->execute([$testMsgId]);

    $queue = new AnalysisQueueService();
    $enq = $queue->enqueueMessageJob($pdo, 'usr_student_aadi', $testMsgId, 'idem_p12_' . $testMsgId, 'message_safety', 'Can we move to another app?', [
        'enabled' => true,
        'mode' => 'provider',
        'provider' => 'deepseek',
        'maxRetries' => 2,
    ]);
    $testJobId = (string)$enq['job']['id'];

    $worker = new DatabaseAnalysisWorker($pdo, ['enabled' => true, 'mode' => 'provider', 'provider' => 'deepseek']);
    $proc = $worker->processJob($testJobId, $provider);
    $testEventId = $proc['safetyEventId'] ?? null;

    $uStmt = $pdo->prepare("SELECT * FROM `safety_analysis_usage_logs` WHERE `job_id` = ? LIMIT 1");
    $uStmt->execute([$testJobId]);
    $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);

    assertTrue(
        ($proc['status'] ?? '') === 'completed'
        && is_array($uRow)
        && (int)$uRow['success'] === 1
        && (int)$uRow['total_tokens'] === 165
        && $uRow['provider'] === 'deepseek'
        && $uRow['model'] === 'deepseek-flash',
        'P12.1b DatabaseAnalysisWorker persists normalized result and safety_analysis_usage_logs telemetry'
    );
} finally {
    if ($testEventId) {
        $pdo->prepare("DELETE FROM `safety_events` WHERE `id` = ?")->execute([$testEventId]);
    }
    if ($testJobId) {
        $pdo->prepare("DELETE FROM `safety_analysis_usage_logs` WHERE `job_id` = ?")->execute([$testJobId]);
        $pdo->prepare("DELETE FROM `safety_analysis_results` WHERE `job_id` = ?")->execute([$testJobId]);
        $pdo->prepare("DELETE FROM `safety_analysis_jobs` WHERE `id` = ?")->execute([$testJobId]);
    }
    $pdo->prepare("DELETE FROM `messages` WHERE `id` = ?")->execute([$testMsgId]);
}

// -----------------------------------------------------------
// 2. Invalid JSON HTTP body
// -----------------------------------------------------------
$invalidJsonProvider = new DeepSeekSafetyProvider(['apiKey' => $fakeSecret, 'maxRetries' => 2], static function (): array {
    return ['status' => 200, 'errno' => 0, 'error' => '', 'body' => '<html>not json</html>'];
}, $noopSleep, static function (): void {});

$caught = null;
try {
    $invalidJsonProvider->analyze(makeSampleRequest());
} catch (Throwable $e) {
    $caught = $e->getMessage();
}
assertTrue(
    $caught !== null && str_contains($caught, 'INVALID_JSON_RESPONSE') && ($invalidJsonProvider->getLastUsageMetric()['success'] ?? true) === false,
    'P12.2 Invalid HTTP JSON body fails cleanly with INVALID_JSON_RESPONSE without fabricating result'
);

// -----------------------------------------------------------
// 3. Empty content
// -----------------------------------------------------------
$emptyContentProvider = new DeepSeekSafetyProvider(['apiKey' => $fakeSecret], static function (): array {
    return [
        'status' => 200,
        'errno' => 0,
        'error' => '',
        'body' => json_encode(['model' => 'deepseek-flash', 'choices' => [['message' => ['content' => '   ']]]]),
    ];
}, $noopSleep, static function (): void {});

$caught = null;
try {
    $emptyContentProvider->analyze(makeSampleRequest());
} catch (Throwable $e) {
    $caught = $e->getMessage();
}
assertTrue(
    $caught !== null && str_contains($caught, 'EMPTY_MODEL_CONTENT'),
    'P12.3 Empty choices[0].message.content fails cleanly with EMPTY_MODEL_CONTENT'
);

// -----------------------------------------------------------
// 4. Timeout (retries up to maxRetries then fails with TIMEOUT)
// -----------------------------------------------------------
$timeoutCalls = 0;
$timeoutProvider = new DeepSeekSafetyProvider(['apiKey' => $fakeSecret, 'maxRetries' => 2], static function () use (&$timeoutCalls): array {
    $timeoutCalls++;
    return ['status' => 0, 'errno' => 28, 'error' => 'Operation timed out after 30000 milliseconds', 'body' => ''];
}, $noopSleep, static function (): void {});

$caught = null;
try {
    $timeoutProvider->analyze(makeSampleRequest());
} catch (Throwable $e) {
    $caught = $e->getMessage();
}
assertTrue(
    $timeoutCalls === 3 && $caught !== null && str_contains($caught, 'TIMEOUT') && ($timeoutProvider->getLastUsageMetric()['errorCategory'] ?? '') === 'TIMEOUT',
    'P12.4 Timeout retries 1 + maxRetries times and fails with TIMEOUT category'
);

// -----------------------------------------------------------
// 5. HTTP 401 (non-retryable, no secret leaked)
// -----------------------------------------------------------
$authCalls = 0;
$authLogs = [];
$auth401Provider = new DeepSeekSafetyProvider(['apiKey' => $fakeSecret, 'maxRetries' => 2], static function () use (&$authCalls): array {
    $authCalls++;
    return ['status' => 401, 'errno' => 0, 'error' => '', 'body' => '{"error":"invalid_api_key"}'];
}, $noopSleep, static function (string $line) use (&$authLogs): void {
    $authLogs[] = $line;
});

$caught = null;
try {
    $auth401Provider->analyze(makeSampleRequest());
} catch (Throwable $e) {
    $caught = $e->getMessage();
}
assertTrue(
    $authCalls === 1
    && $caught !== null
    && str_contains($caught, 'AUTHENTICATION_FAILED')
    && !str_contains($caught, $fakeSecret)
    && !str_contains($authLogs[0] ?? '', $fakeSecret),
    'P12.5 HTTP 401 fails immediately without retrying and never leaks API key'
);

// -----------------------------------------------------------
// 6. HTTP 429 (retry succeeds, and exhausted fails cleanly)
// -----------------------------------------------------------
$rateCalls = 0;
$rateRetrySuccess = new DeepSeekSafetyProvider(['apiKey' => $fakeSecret, 'maxRetries' => 2], static function () use (&$rateCalls): array {
    $rateCalls++;
    if ($rateCalls === 1) {
        return ['status' => 429, 'errno' => 0, 'error' => '', 'body' => '{"error":"rate_limit"}'];
    }
    return [
        'status' => 200,
        'errno' => 0,
        'error' => '',
        'body' => json_encode([
            'model' => 'deepseek-flash',
            'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 20, 'total_tokens' => 70],
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'riskDetected' => false,
                        'riskCategory' => 'none',
                        'severity' => 'none',
                        'confidenceScore' => 0.12,
                        'evidenceReferences' => [],
                        'explanation' => 'No safety indicators detected.',
                        'recommendedAction' => 'No action required.',
                    ]),
                ],
            ]],
        ]),
    ];
}, $noopSleep, static function (): void {});

$rateResult = $rateRetrySuccess->analyze(makeSampleRequest());
assertTrue(
    $rateCalls === 2 && $rateResult['riskDetected'] === false,
    'P12.6a Transient HTTP 429 retries and succeeds on next attempt'
);

$rateExhausted = new DeepSeekSafetyProvider(['apiKey' => $fakeSecret, 'maxRetries' => 1], static function (): array {
    return ['status' => 429, 'errno' => 0, 'error' => '', 'body' => '{}'];
}, $noopSleep, static function (): void {});
$caught = null;
try {
    $rateExhausted->analyze(makeSampleRequest());
} catch (Throwable $e) {
    $caught = $e->getMessage();
}
assertTrue(
    $caught !== null && str_contains($caught, 'RATE_LIMITED'),
    'P12.6b Exhausted HTTP 429 fails cleanly with RATE_LIMITED'
);

// -----------------------------------------------------------
// 7. HTTP 500
// -----------------------------------------------------------
$calls500 = 0;
$provider500 = new DeepSeekSafetyProvider(['apiKey' => $fakeSecret, 'maxRetries' => 2], static function () use (&$calls500): array {
    $calls500++;
    return ['status' => 500, 'errno' => 0, 'error' => '', 'body' => 'Internal Server Error'];
}, $noopSleep, static function (): void {});
$caught = null;
try {
    $provider500->analyze(makeSampleRequest());
} catch (Throwable $e) {
    $caught = $e->getMessage();
}
assertTrue(
    $calls500 === 3 && $caught !== null && str_contains($caught, 'HTTP_5XX'),
    'P12.7 HTTP 500 retries transient errors and fails with HTTP_5XX'
);

// -----------------------------------------------------------
// 8. Malformed structured output (invalid JSON content & schema violations)
// -----------------------------------------------------------
$badStructProvider = new DeepSeekSafetyProvider(['apiKey' => $fakeSecret], static function (): array {
    return [
        'status' => 200,
        'errno' => 0,
        'error' => '',
        'body' => json_encode([
            'model' => 'deepseek-flash',
            'choices' => [['message' => ['content' => 'Not valid JSON {oops']]],
        ]),
    ];
}, $noopSleep, static function (): void {});
$caughtBadJson = null;
try {
    $badStructProvider->analyze(makeSampleRequest());
} catch (InvalidArgumentException $e) {
    $caughtBadJson = $e->getMessage();
}

$badSchemaProvider = new DeepSeekSafetyProvider(['apiKey' => $fakeSecret], static function (): array {
    return [
        'status' => 200,
        'errno' => 0,
        'error' => '',
        'body' => json_encode([
            'model' => 'deepseek-flash',
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'riskDetected' => true,
                        'riskCategory' => 'invented_unsupported_category',
                        'severity' => 'high',
                        'confidenceScore' => 1.5,
                        'evidenceReferences' => [],
                        'explanation' => 'Bad fields',
                        'recommendedAction' => 'Auto-ban user immediately',
                    ]),
                ],
            ]],
        ]),
    ];
}, $noopSleep, static function (): void {});
$caughtBadSchema = null;
try {
    $rawBad = $badSchemaProvider->analyze(makeSampleRequest());
    (new AnalysisResultNormalizer())->normalize($rawBad, makeSampleRequest(), $badSchemaProvider);
} catch (InvalidArgumentException $e) {
    $caughtBadSchema = $e->getMessage();
}
assertTrue(
    $caughtBadJson !== null && str_contains($caughtBadJson, 'INVALID_PROVIDER_RESPONSE')
    && $caughtBadSchema !== null && str_contains($caughtBadSchema, 'INVALID_PROVIDER_RESPONSE'),
    'P12.8 Malformed structured output and out-of-range/unsupported fields rejected with INVALID_PROVIDER_RESPONSE'
);

// -----------------------------------------------------------
// 9. Missing API key
// -----------------------------------------------------------
$missingKeyCalls = 0;
$missingKeyProvider = new DeepSeekSafetyProvider(['apiKey' => ''], static function () use (&$missingKeyCalls): array {
    $missingKeyCalls++;
    return ['status' => 200, 'errno' => 0, 'error' => '', 'body' => '{}'];
}, $noopSleep, static function (): void {});
$caught = null;
try {
    $missingKeyProvider->analyze(makeSampleRequest());
} catch (Throwable $e) {
    $caught = $e->getMessage();
}
assertTrue(
    $missingKeyCalls === 0 && $caught !== null && str_contains($caught, 'MISSING_API_KEY'),
    'P12.9 Missing API key fails immediately with MISSING_API_KEY and makes zero HTTP calls'
);

// -----------------------------------------------------------
// 10. Disabled provider mode & queue isolation
// -----------------------------------------------------------
$disabledProvider = new DisabledSafetyProvider();
$disabledCaught = null;
try {
    $disabledProvider->analyze(makeSampleRequest());
} catch (Throwable $e) {
    $disabledCaught = $e->getMessage();
}
$defaultCfg = SafetyRuleEngine::getRuntimeConfig();

$disabledMsgId = 'msg_p12_dis_' . bin2hex(random_bytes(5));
$disabledJobId = null;
try {
    $pdo->prepare("
        INSERT INTO `messages` (`id`, `chat_id`, `sender_id`, `sender_name`, `receiver_id`, `receiver_name`, `text`, `delivery_status`)
        VALUES (?, 'chat-aadi-deepraj', 'usr_student_aadi', 'Aadi', 'usr_student_deepraj', 'Deepraj', 'Normal homework message', 'sent')
    ")->execute([$disabledMsgId]);
    $res = (new MessageAnalysisService())->dispatchAfterMessagePersist($pdo, ['id' => $disabledMsgId, 'text' => 'Normal homework message'], 'usr_student_aadi');
    $disabledJobId = (string)($res['job']['id'] ?? '');
    assertTrue(
        $disabledCaught !== null
        && str_contains($disabledCaught, 'ANALYSIS_DISABLED')
        && $defaultCfg['enabled'] === false
        && $defaultCfg['mode'] === 'disabled'
        && $defaultCfg['provider'] === 'none'
        && ($res['job']['status'] ?? '') === 'skipped'
        && ($res['job']['errorCategory'] ?? '') === 'ANALYSIS_DISABLED',
        'P12.10 Disabled mode stays default, DisabledSafetyProvider blocks execution, and messaging records skipped job'
    );
} finally {
    if ($disabledJobId) {
        $pdo->prepare("DELETE FROM `safety_analysis_jobs` WHERE `id` = ?")->execute([$disabledJobId]);
    }
    $pdo->prepare("DELETE FROM `messages` WHERE `id` = ?")->execute([$disabledMsgId]);
}

echo "\n-----------------------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "-----------------------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
