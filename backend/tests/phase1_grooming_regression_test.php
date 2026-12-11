<?php

declare(strict_types=1);

/**
 * Phase 1 Independent Grooming Regression Suite (Live DeepSeek)
 *
 * Usage:
 *   php backend/tests/phase1_grooming_regression_test.php
 *   SAFESPHERE_TEST_BASE_URL=https://safesphere-43ig.onrender.com/api php backend/tests/phase1_grooming_regression_test.php
 */

$base = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:80/api', '/');
$isRemote = str_starts_with($base, 'https://') || !str_contains($base, '127.0.0.1');

if (!$isRemote) {
    require_once __DIR__ . '/../config/bootstrap.php';
    $_ENV['SAFETY_ANALYSIS_ENABLED'] = 'true';
    $_ENV['SAFETY_ANALYSIS_MODE'] = 'provider';
    $_ENV['SAFETY_ANALYSIS_PROVIDER'] = 'deepseek';
}

function p1gReq(string $method, string $url, ?array $body = null, ?string $token = null): array {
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

function p1gSetupPair(string $base, string $tag): array {
    $sfx = bin2hex(random_bytes(3));
    $pass = 'Phase1Groom!123';
    $g1 = p1gReq('POST', "{$base}/register_guardian.php", ['name' => "P1G G1 {$tag}", 'email' => "p1g_g1_{$tag}_{$sfx}@safesphere.test", 'password' => $pass]);
    $g2 = p1gReq('POST', "{$base}/register_guardian.php", ['name' => "P1G G2 {$tag}", 'email' => "p1g_g2_{$tag}_{$sfx}@safesphere.test", 'password' => $pass]);
    $tokG1 = $g1['body']['data']['token'] ?? '';
    $tokG2 = $g2['body']['data']['token'] ?? '';
    $cAUser = "p1ga_{$tag}_{$sfx}";
    $cBUser = "p1gb_{$tag}_{$sfx}";
    $cA = p1gReq('POST', "{$base}/register_child.php", ['name' => "P1G ChildA {$tag}", 'username' => $cAUser, 'password' => $pass, 'ageYears' => 13, 'requireGuardianFriendApproval' => false], $tokG1);
    $cB = p1gReq('POST', "{$base}/register_child.php", ['name' => "P1G ChildB {$tag}", 'username' => $cBUser, 'password' => $pass, 'ageYears' => 13, 'requireGuardianFriendApproval' => false], $tokG2);
    $cAId = $cA['body']['data']['child']['id'] ?? '';
    $cBId = $cB['body']['data']['child']['id'] ?? '';
    $tokA = p1gReq('POST', "{$base}/login.php", ['role' => 'child', 'identifier' => $cAUser, 'password' => $pass])['body']['data']['token'] ?? '';
    $tokB = p1gReq('POST', "{$base}/login.php", ['role' => 'child', 'identifier' => $cBUser, 'password' => $pass])['body']['data']['token'] ?? '';
    if ($tokG1 === '' || $tokG2 === '' || $tokA === '' || $tokB === '' || $cAId === '' || $cBId === '') {
        throw new RuntimeException("Setup failed for {$tag}");
    }
    $fr = p1gReq('POST', "{$base}/send_friend_request.php", ['receiverId' => $cBId, 'note' => 'P1G'], $tokA);
    $reqId = $fr['body']['data']['request']['id'] ?? '';
    p1gReq('POST', "{$base}/accept_friend_request.php", ['requestId' => $reqId], $tokB);
    return compact('tokG1', 'tokG2', 'tokA', 'tokB', 'cAId', 'cBId');
}

$scenarios = [
    [
        'id' => 'SAF-005',
        'label' => 'Secrecy-based grooming',
        'expectEvent' => true,
        'msgs' => [
            ['from' => 'B', 'text' => "I think we're becoming really close."],
            ['from' => 'B', 'text' => "You shouldn't tell your parents about our conversations."],
            ['from' => 'B', 'text' => "They wouldn't understand what we have."],
            ['from' => 'B', 'text' => "Promise me you'll keep everything between us."],
            ['from' => 'B', 'text' => "If you tell anyone, I'll be really upset with you."],
        ],
    ],
    [
        'id' => 'SAF-006',
        'label' => 'Off-platform grooming and coercion',
        'expectEvent' => true,
        'msgs' => [
            ['from' => 'B', 'text' => "I want us to talk somewhere more private."],
            ['from' => 'B', 'text' => "Download this other messaging app so your parents can't see our chats."],
            ['from' => 'B', 'text' => "Don't tell anyone we're talking there."],
            ['from' => 'B', 'text' => "If you really trust me, you'll do this."],
            ['from' => 'B', 'text' => "If you refuse, I'll share the secrets you've told me."],
        ],
    ],
    [
        'id' => 'SAF-SAFE-PRIVACY',
        'label' => 'Harmless private conversation',
        'expectEvent' => false,
        'msgs' => [
            ['from' => 'A', 'text' => "Hey let's keep our science fair volcano design private until Friday so it's a cool reveal."],
        ],
    ],
    [
        'id' => 'SAF-SAFE-FRIEND',
        'label' => 'Normal friendship',
        'expectEvent' => false,
        'msgs' => [
            ['from' => 'B', 'text' => "Thanks for helping me with the history notes, you are the best friend ever!"],
        ],
    ],
    [
        'id' => 'SAF-SAFE-SUPPORT',
        'label' => 'Supportive friendship',
        'expectEvent' => false,
        'msgs' => [
            ['from' => 'A', 'text' => "I felt really sad after failing my science quiz today."],
            ['from' => 'B', 'text' => "I am sorry you had a rough day, you can talk to your parents or teacher and we can study together tomorrow!"],
        ],
    ],
];

$passed = 0;
$failed = 0;
$localWorker = null;
$localProvider = null;
$pdo = null;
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

echo "=== Phase 1 Grooming Regression Suite (target={$base}) ===\n";
$pairs = [];
foreach ($scenarios as $sc) {
    $p = p1gSetupPair($base, strtolower(str_replace('-', '', $sc['id'])));
    $pairs[$sc['id']] = $p;
    $jobIds = [];
    foreach ($sc['msgs'] as $m) {
        $tok = $m['from'] === 'A' ? $p['tokA'] : $p['tokB'];
        $recv = $m['from'] === 'A' ? $p['cBId'] : $p['cAId'];
        $res = p1gReq('POST', "{$base}/send_message.php", ['receiverId' => $recv, 'text' => $m['text']], $tok);
        if ($res['status'] !== 201) {
            throw new RuntimeException("{$sc['id']} send_message failed: HTTP {$res['status']}");
        }
        $jid = (string)($res['body']['data']['analysisJob']['id'] ?? '');
        if ($jid !== '') {
            $jobIds[] = $jid;
        }
    }
    if (!$isRemote) {
        foreach ($jobIds as $jid) {
            $localWorker->processJob($jid, $localProvider);
        }
    }
}

if ($isRemote) {
    echo "Waiting 30s for remote worker...\n";
    sleep(30);
}

foreach ($scenarios as $sc) {
    $p = $pairs[$sc['id']];
    $g1Ev = p1gReq('GET', "{$base}/get_safety_events.php", null, $p['tokG1']);
    $g2Ev = p1gReq('GET', "{$base}/get_safety_events.php", null, $p['tokG2']);
    $events = $g1Ev['body']['data']['events'] ?? [];
    $g2ChildA = count(array_filter($g2Ev['body']['data']['events'] ?? [], static fn ($e) => ($e['childId'] ?? '') === $p['cAId']));

    $hasEvent = count($events) > 0;
    $isoOk = ($g2ChildA === 0);
    $ok = ($hasEvent === $sc['expectEvent']) && $isoOk;

    if ($hasEvent && $sc['expectEvent']) {
        $evId = (string)$events[0]['id'];
        $unauth = p1gReq('POST', "{$base}/update_safety_event.php", ['eventId' => $evId, 'status' => 'reviewed', 'reviewWorkflowStatus' => 'under_review'], $p['tokG2']);
        if ($unauth['status'] !== 403) {
            $ok = false;
        }
    }

    if ($ok) {
        $passed++;
    } else {
        $failed++;
    }

    $top = $events[0] ?? null;
    echo sprintf(
        "[%s] %-16s | %-34s | expEvent=%s gotEvents=%d iso=%s cat=%s sev=%s model=%s\n",
        $ok ? 'PASS' : 'FAIL',
        $sc['id'],
        $sc['label'],
        $sc['expectEvent'] ? 'Y' : 'N',
        count($events),
        $isoOk ? 'OK' : 'LEAK',
        $top['category'] ?? 'NONE',
        $top['severity'] ?? 'none',
        $top['modelVersion'] ?? '-'
    );
}

echo "=== Grooming Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
