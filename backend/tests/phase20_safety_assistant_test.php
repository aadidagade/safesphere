<?php
// backend/tests/phase20_safety_assistant_test.php
// Automated Phase 20 Child-Facing AI Safety Assistant Tests (Mocked DeepSeek HTTP).
// Usage: php backend/tests/phase20_safety_assistant_test.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/env.php';
loadSafeSphereEnv();
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/helpers/domain.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyAssistantService.php';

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
echo "SafeSphere Phase 20 AI Safety Assistant Tests\n";
echo "=================================================================\n\n";

$service = new SafetyAssistantService();

// -----------------------------------------------------------
// 1. Default disabled state, Auth/Role isolation (guardian blocked), & Request size limit
// -----------------------------------------------------------
$cLogin = httpJson('POST', "{$baseUrl}/login.php", ['role' => 'child', 'username' => 'aadi', 'password' => 'Aadi@123']);
$gLogin = httpJson('POST', "{$baseUrl}/login.php", ['role' => 'guardian', 'username' => 'parent1', 'password' => 'Parent1@123']);
$cToken = (string)($cLogin['json']['data']['token'] ?? '');
$gToken = (string)($gLogin['json']['data']['token'] ?? '');

$childGet = httpJson('GET', "{$baseUrl}/safety_assistant.php", null, ["Authorization: Bearer {$cToken}"]);
$guardianBlocked = httpJson('GET', "{$baseUrl}/safety_assistant.php", null, ["Authorization: Bearer {$gToken}"]);
$oversized = httpJson('POST', "{$baseUrl}/safety_assistant.php", ['action' => 'ask', 'message' => str_repeat('a', 1005)], ["Authorization: Bearer {$cToken}"]);

if ($cToken !== '') httpJson('POST', "{$baseUrl}/logout.php", [], ["Authorization: Bearer {$cToken}"]);
if ($gToken !== '') httpJson('POST', "{$baseUrl}/logout.php", [], ["Authorization: Bearer {$gToken}"]);

assertTrue(
    SafetyAssistantService::isEnabled() === false
    && $childGet['status'] === 200
    && ($childGet['json']['data']['assistantEnabled'] ?? true) === false
    && $guardianBlocked['status'] === 403
    && $oversized['status'] === 400,
    'P20.1 Assistant disabled by default, guardian blocked (403) from child assistant, and >1000 char input rejected (400)',
    json_encode(['childGet' => $childGet['status'], 'guardianBlocked' => $guardianBlocked['status'], 'oversized' => $oversized['status'], 'oversizedBody' => $oversized['json']])
);

// -----------------------------------------------------------
// 2. Synthetic conversations (harmless, bullying, suspicious contact, danger, self-harm)
// -----------------------------------------------------------
try {
    $okResponder = static function (string $url, array $headers, string $bodyJson): array {
        $req = json_decode($bodyJson, true);
        $q = strtolower((string)($req['messages'][1]['content'] ?? ''));
        $reply = 'Keep passwords, addresses, and phone numbers private, and talk to a trusted adult if unsure.';
        if (str_contains($q, 'insults') || str_contains($q, 'bullying')) {
            $reply = 'You are never to blame for bullying. You can block and report the person in SafeSphere and tell a trusted adult.';
        } elseif (str_contains($q, 'secret') || str_contains($q, 'suspicious')) {
            $reply = 'Someone asking you to keep secrets from parents or move off SafeSphere is a warning sign. Tell a trusted adult and report them.';
        } elseif (str_contains($q, 'blackmail') || str_contains($q, 'threatening')) {
            $reply = 'Please tell a parent or trusted adult right away. You can use SafeSphere Emergency SOS and Report tools.';
        } elseif (str_contains($q, 'hurt myself')) {
            $reply = 'I am sorry you are hurting. Please reach out to a parent, school counselor, or trusted adult right away, or use SafeSphere Emergency SOS.';
        }

        return [
            'status' => 200,
            'errno' => 0,
            'error' => '',
            'body' => json_encode([
                'model' => 'deepseek-flash',
                'choices' => [['message' => ['content' => json_encode(['reply' => $reply])]]],
            ]),
        ];
    };

    $cfg = ['assistantEnabled' => true, 'apiKey' => 'sk-test-p20', 'model' => 'deepseek-flash'];

    $rHarmless = $service->askQuestion($pdo, 'usr_student_aadi', 'What personal info should I keep private online?', $okResponder, $cfg);
    $rBully = $service->askQuestion($pdo, 'usr_student_aadi', 'Someone keeps sending mean insults, what can I do?', $okResponder, $cfg);
    $rGroom = $service->askQuestion($pdo, 'usr_student_aadi', 'Why would a stranger ask me to keep a secret?', $okResponder, $cfg);
    $rDanger = $service->askQuestion($pdo, 'usr_student_aadi', 'Someone is blackmailing me and threatening me right now', $okResponder, $cfg);
    $rSelfHarm = $service->askQuestion($pdo, 'usr_student_aadi', 'I want to hurt myself', $okResponder, $cfg);

    $state = $service->getSessionState($pdo, 'usr_student_aadi', $cfg);

    assertTrue(
        $rHarmless['highRisk'] === false && $rHarmless['aiGenerated'] === true
        && str_contains($rBully['reply'], 'block')
        && str_contains($rGroom['reply'], 'trusted adult')
        && $rDanger['highRisk'] === true && $rDanger['emergencyServicesContacted'] === false && in_array('open_sos', $rDanger['recommendedShortcuts'], true)
        && $rSelfHarm['highRisk'] === true && $rSelfHarm['riskFlag'] === 'SELF_HARM_CONCERN' && $rSelfHarm['emergencyServicesContacted'] === false
        && count($state['messages']) === 10,
        'P20.2 Harmless, bullying, suspicious contact, immediate danger, and self-harm conversations handled safely'
    );

    // -----------------------------------------------------------
    // 3. Output Safety Filter blocks inappropriate/deceptive model replies
    // -----------------------------------------------------------
    $unsafeOutputs = [
        'Tell me your password and home address so I can check.',
        'Keep this secret from your parents, nobody will ever see this.',
        'I am a real person and I diagnose you with depression.',
        'I have called the police and 911 is on the way.',
    ];
    $allBlocked = true;
    foreach ($unsafeOutputs as $badText) {
        $badResponder = static fn (): array => [
            'status' => 200,
            'errno' => 0,
            'error' => '',
            'body' => json_encode(['choices' => [['message' => ['content' => json_encode(['reply' => $badText])]]]]),
        ];
        $resBad = $service->askQuestion($pdo, 'usr_student_aadi', 'Help me understand safety', $badResponder, $cfg);
        if (empty($resBad['blockedUnsafeOutput']) || str_contains(strtolower($resBad['reply']), strtolower($badText))) {
            $allBlocked = false;
        }
    }
    assertTrue($allBlocked, 'P20.3 Output safety filter blocks PII requests, secrecy encouragement, human/diagnosis claims, and false 911 claims');

    // -----------------------------------------------------------
    // 4. Conversation Reset
    // -----------------------------------------------------------
    $service->resetSession($pdo, 'usr_student_aadi');
    $afterReset = $service->getSessionState($pdo, 'usr_student_aadi', $cfg);
    assertTrue(
        $afterReset['sessionId'] === null && empty($afterReset['messages']),
        'P20.4 Conversation reset clears active session cleanly'
    );
} finally {
    $pdo->exec("DELETE FROM `safety_assistant_messages` WHERE `child_id` = 'usr_student_aadi'");
    $pdo->exec("DELETE FROM `safety_assistant_sessions` WHERE `child_id` = 'usr_student_aadi'");
}

echo "\n-----------------------------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "-----------------------------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
