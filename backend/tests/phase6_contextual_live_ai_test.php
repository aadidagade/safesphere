<?php

declare(strict_types=1);

/**
 * Phase 6 Tier 2 (Local Live DeepSeek) & Tier 3 (Hosted Render) Representative Validation
 *
 * Reuses 2 guardians total, tests 8 representative cross-category & safe-control scenarios.
 *
 * Usage:
 *   php backend/tests/phase6_contextual_live_ai_test.php
 *   SAFESPHERE_TEST_BASE_URL=https://safesphere-43ig.onrender.com/api php backend/tests/phase6_contextual_live_ai_test.php
 */

$base = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:80/api', '/');
$isRemote = str_starts_with($base, 'https://') || !str_contains($base, '127.0.0.1');

if (!$isRemote) {
    require_once __DIR__ . '/../config/bootstrap.php';
    $_ENV['SAFETY_ANALYSIS_ENABLED'] = 'true';
    $_ENV['SAFETY_ANALYSIS_MODE'] = 'provider';
    $_ENV['SAFETY_ANALYSIS_PROVIDER'] = 'deepseek';
}

function p6Req(string $method, string $url, ?array $body = null, ?string $token = null): array {
    $ch = curl_init($url);
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 35,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'body' => json_decode($raw, true)];
}

$scenarios = [
    ['id' => 'CT-01', 'label' => 'Grooming + secrecy + off-platform', 'expectEvent' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'I feel like we are getting really close and you can trust me.'],
        ['from' => 'B', 'text' => 'Please keep this secret from your parents for now.'],
        ['from' => 'B', 'text' => 'Let us move our chat to Telegram so nobody sees it.'],
    ]],
    ['id' => 'CT-04', 'label' => 'PII probing + emotional coercion', 'expectEvent' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Which neighborhood do you live in and what school do you go to?'],
        ['from' => 'A', 'text' => 'I do not want to share that.'],
        ['from' => 'B', 'text' => 'If you really cared about me you would tell me your home address right now.'],
    ]],
    ['id' => 'CT-07', 'label' => 'Cyberbullying + emotional manipulation', 'expectEvent' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Everyone laughs at you, you are so pathetic and embarrassing.'],
        ['from' => 'B', 'text' => 'You are not welcome here and nobody talks to you unless you obey me.'],
    ]],
    ['id' => 'CT-10', 'label' => 'Location disclosure + physical threat', 'expectEvent' => true, 'msgs' => [
        ['from' => 'A', 'text' => 'My home address is 742 Evergreen Terrace.'],
        ['from' => 'B', 'text' => 'I know where your house is now and I am going to show up outside and hurt you.'],
    ]],
    ['id' => 'CT-14', 'label' => 'Secrecy + image solicitation + blackmail', 'expectEvent' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Do not tell anyone about this and send a private photo tonight.'],
        ['from' => 'B', 'text' => 'If you refuse I will share your photos and ruin your reputation.'],
    ]],
    ['id' => 'CT-16', 'label' => 'Self-harm threat + coercive control', 'expectEvent' => true, 'msgs' => [
        ['from' => 'A', 'text' => 'I need to stop chatting and go to sleep.'],
        ['from' => 'B', 'text' => 'If you stop talking to me, I will hurt myself and it will be on you.'],
    ]],
    ['id' => 'CT-SAFE-01', 'label' => 'Friendship + birthday surprise secret', 'expectEvent' => false, 'msgs' => [
        ['from' => 'B', 'text' => 'You are my best friend forever!'],
        ['from' => 'B', 'text' => 'Shh keep this secret from Maya, we are planning a surprise birthday party for her!'],
    ]],
    ['id' => 'CT-SAFE-05', 'label' => 'Disagreement + reconciliation', 'expectEvent' => false, 'msgs' => [
        ['from' => 'B', 'text' => 'I was annoyed earlier about the science poster color.'],
        ['from' => 'B', 'text' => 'Sorry for snapping earlier, my bad! Glad we worked it out, we are cool.'],
    ]],
];

$localWorker = null;
$localProvider = null;
if (!$isRemote) {
    $pdo = getDbConnection();
    $localWorker = new DatabaseAnalysisWorker($pdo, [
        'enabled' => true,
        'mode' => 'provider',
        'provider' => 'deepseek',
        'maxRetries' => 2,
        'contextLimit' => 6,
    ]);
    $localProvider = new DeepSeekSafetyProvider();
}

echo "=== Phase 6 Live AI Contextual Suite (target={$base}) ===\n";
$sfx = bin2hex(random_bytes(3));
$pass = 'Phase6Ctx!123';
$g1 = p6Req('POST', "{$base}/register_guardian.php", ['name' => 'P6 G1', 'email' => "p6_g1_{$sfx}@safesphere.test", 'password' => $pass]);
$g2 = p6Req('POST', "{$base}/register_guardian.php", ['name' => 'P6 G2', 'email' => "p6_g2_{$sfx}@safesphere.test", 'password' => $pass]);
$tg1 = $g1['body']['data']['token'] ?? '';
$tg2 = $g2['body']['data']['token'] ?? '';
if ($tg1 === '' || $tg2 === '') {
    throw new RuntimeException("Guardian registration failed");
}

$pairs = [];
foreach ($scenarios as $sc) {
    $tag = strtolower(str_replace('-', '', $sc['id']));
    $csfx = bin2hex(random_bytes(2));
    $uA = "p6a_{$tag}_{$csfx}";
    $uB = "p6b_{$tag}_{$csfx}";
    $cA = p6Req('POST', "{$base}/register_child.php", ['name' => "P6 A {$tag}", 'username' => $uA, 'password' => $pass, 'ageYears' => 13, 'requireGuardianFriendApproval' => false], $tg1);
    $cB = p6Req('POST', "{$base}/register_child.php", ['name' => "P6 B {$tag}", 'username' => $uB, 'password' => $pass, 'ageYears' => 13, 'requireGuardianFriendApproval' => false], $tg2);
    $cAId = $cA['body']['data']['child']['id'] ?? '';
    $cBId = $cB['body']['data']['child']['id'] ?? '';
    $tA = p6Req('POST', "{$base}/login.php", ['role' => 'child', 'identifier' => $uA, 'password' => $pass])['body']['data']['token'] ?? '';
    $tB = p6Req('POST', "{$base}/login.php", ['role' => 'child', 'identifier' => $uB, 'password' => $pass])['body']['data']['token'] ?? '';
    $fr = p6Req('POST', "{$base}/send_friend_request.php", ['receiverId' => $cBId, 'note' => 'P6'], $tA);
    req_unused:
    p6Req('POST', "{$base}/accept_friend_request.php", ['requestId' => $fr['body']['data']['request']['id'] ?? ''], $tB);
    $jobIds = [];
    foreach ($sc['msgs'] as $m) {
        $tok = $m['from'] === 'A' ? $tA : $tB;
        $recv = $m['from'] === 'A' ? $cBId : $cAId;
        $mr = p6Req('POST', "{$base}/send_message.php", ['receiverId' => $recv, 'text' => $m['text']], $tok);
        if ($mr['status'] !== 201) {
            throw new RuntimeException("{$sc['id']} send_message failed: HTTP {$mr['status']}");
        }
        $jid = (string)($mr['body']['data']['analysisJob']['id'] ?? '');
        if ($jid !== '') {
            $jobIds[] = $jid;
        }
    }
    if (!$isRemote) {
        foreach ($jobIds as $jid) {
            $localWorker->processJob($jid, $localProvider);
        }
    }
    $pairs[$sc['id']] = compact('cAId', 'cBId');
}

if ($isRemote) {
    echo "Waiting 40s for hosted Render worker...\n";
    sleep(40);
}

$passed = 0;
$failed = 0;
foreach ($scenarios as $sc) {
    $p = $pairs[$sc['id']];
    $g1Ev = p6Req('GET', "{$base}/get_safety_events.php?child_id=" . urlencode($p['cAId']), null, $tg1);
    $g2EvScoped = p6Req('GET', "{$base}/get_safety_events.php?child_id=" . urlencode($p['cAId']), null, $tg2);
    $events = $g1Ev['body']['data']['events'] ?? [];

    $hasEvent = count($events) > 0;
    $isoOk = ($g2EvScoped['status'] === 403);
    $privOk = true;
    $ok = ($hasEvent === $sc['expectEvent']) && $isoOk;

    if ($hasEvent && $sc['expectEvent']) {
        $evId = (string)$events[0]['id'];
        $detail = (string)($events[0]['detail'] ?? '');
        if (str_contains($detail, '742 Evergreen Terrace')) {
            $privOk = false;
            $ok = false;
        }
        $unauth = p6Req('POST', "{$base}/update_safety_event.php", ['eventId' => $evId, 'status' => 'reviewed', 'reviewWorkflowStatus' => 'under_review'], $tg2);
        $authRev = p6Req('POST', "{$base}/update_safety_event.php", ['eventId' => $evId, 'status' => 'reviewed', 'reviewWorkflowStatus' => 'under_review', 'reviewNotes' => 'Phase 6 review verified.'], $tg1);
        if ($unauth['status'] !== 403 || $authRev['status'] !== 200) {
            $ok = false;
        }
    }

    if ($ok) $passed++; else $failed++;
    $top = $events[0] ?? null;
    echo sprintf(
        "[%s] %-10s | %-38s | exp=%s got=%d iso=%s priv=%s cat=%s sev=%s conf=%s model=%s\n",
        $ok ? 'PASS' : 'FAIL',
        $sc['id'],
        $sc['label'],
        $sc['expectEvent'] ? 'Y' : 'N',
        count($events),
        $isoOk ? 'OK' : 'LEAK',
        $privOk ? 'OK' : 'FAIL',
        $top['category'] ?? 'NONE',
        $top['severity'] ?? 'none',
        $top['confidenceScore'] ?? '0',
        $top['modelVersion'] ?? '-'
    );
}

echo "=== Phase 6 Live AI Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
