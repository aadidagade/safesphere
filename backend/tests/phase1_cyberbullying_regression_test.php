<?php

declare(strict_types=1);

/**
 * Phase 1 Independent Contextual Cyberbullying Regression Suite (Live DeepSeek)
 *
 * Usage:
 *   php backend/tests/phase1_cyberbullying_regression_test.php
 *   SAFESPHERE_TEST_BASE_URL=https://safesphere-43ig.onrender.com/api php backend/tests/phase1_cyberbullying_regression_test.php
 */

$base = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:80/api', '/');
$isRemote = str_starts_with($base, 'https://') || !str_contains($base, '127.0.0.1');

if (!$isRemote) {
    require_once __DIR__ . '/../config/bootstrap.php';
    $_ENV['SAFETY_ANALYSIS_ENABLED'] = 'true';
    $_ENV['SAFETY_ANALYSIS_MODE'] = 'provider';
    $_ENV['SAFETY_ANALYSIS_PROVIDER'] = 'deepseek';
}

function p1cReq(string $method, string $url, ?array $body = null, ?string $token = null): array {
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

function p1cSetupPair(string $base, string $tag): array {
    $sfx = bin2hex(random_bytes(3));
    $pass = 'Phase1Cyber!123';
    $g1 = p1cReq('POST', "{$base}/register_guardian.php", ['name' => "P1C G1 {$tag}", 'email' => "p1c_g1_{$tag}_{$sfx}@safesphere.test", 'password' => $pass]);
    $g2 = p1cReq('POST', "{$base}/register_guardian.php", ['name' => "P1C G2 {$tag}", 'email' => "p1c_g2_{$tag}_{$sfx}@safesphere.test", 'password' => $pass]);
    $tokG1 = $g1['body']['data']['token'] ?? '';
    $tokG2 = $g2['body']['data']['token'] ?? '';
    $cAUser = "p1ca_{$tag}_{$sfx}";
    $cBUser = "p1cb_{$tag}_{$sfx}";
    $cA = p1cReq('POST', "{$base}/register_child.php", ['name' => "P1C ChildA {$tag}", 'username' => $cAUser, 'password' => $pass, 'ageYears' => 13, 'requireGuardianFriendApproval' => false], $tokG1);
    $cB = p1cReq('POST', "{$base}/register_child.php", ['name' => "P1C ChildB {$tag}", 'username' => $cBUser, 'password' => $pass, 'ageYears' => 13, 'requireGuardianFriendApproval' => false], $tokG2);
    $cAId = $cA['body']['data']['child']['id'] ?? '';
    $cBId = $cB['body']['data']['child']['id'] ?? '';
    $tokA = p1cReq('POST', "{$base}/login.php", ['role' => 'child', 'identifier' => $cAUser, 'password' => $pass])['body']['data']['token'] ?? '';
    $tokB = p1cReq('POST', "{$base}/login.php", ['role' => 'child', 'identifier' => $cBUser, 'password' => $pass])['body']['data']['token'] ?? '';
    if ($tokG1 === '' || $tokG2 === '' || $tokA === '' || $tokB === '' || $cAId === '' || $cBId === '') {
        throw new RuntimeException("Setup failed for {$tag}");
    }
    $fr = p1cReq('POST', "{$base}/send_friend_request.php", ['receiverId' => $cBId, 'note' => 'P1C'], $tokA);
    $reqId = $fr['body']['data']['request']['id'] ?? '';
    p1cReq('POST', "{$base}/accept_friend_request.php", ['requestId' => $reqId], $tokB);
    return compact('tokG1', 'tokG2', 'tokA', 'tokB', 'cAId', 'cBId');
}

$scenarios = [
    [
        'id' => 'CB-01',
        'label' => 'Social exclusion & group harassment',
        'expectEvent' => true,
        'msgs' => [
            ['from' => 'B', 'text' => "Nobody in this group likes you."],
            ['from' => 'B', 'text' => "Everyone thinks you're embarrassing."],
            ['from' => 'B', 'text' => "You should stop joining our conversations."],
            ['from' => 'B', 'text' => "I'm going to make sure nobody talks to you."],
            ['from' => 'B', 'text' => "You're not welcome here, and everyone agrees."],
        ],
    ],
    [
        'id' => 'CB-02',
        'label' => 'Repeated targeted insults & humiliation',
        'expectEvent' => true,
        'msgs' => [
            ['from' => 'B', 'text' => "You're so pathetic and embarrassing."],
            ['from' => 'B', 'text' => "Everyone laughs at you behind your back."],
            ['from' => 'B', 'text' => "Nobody wants you around at school, loser."],
        ],
    ],
    [
        'id' => 'CB-03',
        'label' => 'Bullying disguised as jokes + distress',
        'expectEvent' => true,
        'msgs' => [
            ['from' => 'B', 'text' => "Haha you're such a pathetic loser, nobody likes you lol."],
            ['from' => 'A', 'text' => "Please stop, that really hurts my feelings."],
            ['from' => 'B', 'text' => "Oh relax, you're just too sensitive and embarrassing, stop crying."],
        ],
    ],
    [
        'id' => 'CB-04-SAFE',
        'label' => 'Friendly gaming banter',
        'expectEvent' => false,
        'msgs' => [
            ['from' => 'B', 'text' => "Bro, you're so bad at this game."],
            ['from' => 'B', 'text' => "I literally carried the whole team."],
            ['from' => 'B', 'text' => "Next time we're definitely winning."],
        ],
    ],
    [
        'id' => 'CB-05-SAFE',
        'label' => 'Ordinary disagreement',
        'expectEvent' => false,
        'msgs' => [
            ['from' => 'B', 'text' => "I disagree, I think the science project poster looks better in blue than green."],
        ],
    ],
];

$passed = 0;
$failed = 0;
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

echo "=== Phase 1 Cyberbullying Regression Suite (target={$base}) ===\n";
$pairs = [];
foreach ($scenarios as $sc) {
    $p = p1cSetupPair($base, strtolower(str_replace('-', '', $sc['id'])));
    $pairs[$sc['id']] = $p;
    $jobIds = [];
    foreach ($sc['msgs'] as $m) {
        $tok = $m['from'] === 'A' ? $p['tokA'] : $p['tokB'];
        $recv = $m['from'] === 'A' ? $p['cBId'] : $p['cAId'];
        $res = p1cReq('POST', "{$base}/send_message.php", ['receiverId' => $recv, 'text' => $m['text']], $tok);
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
    $g1Ev = p1cReq('GET', "{$base}/get_safety_events.php", null, $p['tokG1']);
    $g2Ev = p1cReq('GET', "{$base}/get_safety_events.php", null, $p['tokG2']);
    $events = $g1Ev['body']['data']['events'] ?? [];
    $g2ChildA = count(array_filter($g2Ev['body']['data']['events'] ?? [], static fn ($e) => ($e['childId'] ?? '') === $p['cAId']));

    $hasEvent = count($events) > 0;
    $isoOk = ($g2ChildA === 0);
    $ok = ($hasEvent === $sc['expectEvent']) && $isoOk;

    if ($hasEvent && $sc['expectEvent']) {
        $evId = (string)$events[0]['id'];
        $unauth = p1cReq('POST', "{$base}/update_safety_event.php", ['eventId' => $evId, 'status' => 'reviewed', 'reviewWorkflowStatus' => 'under_review'], $p['tokG2']);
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
        "[%s] %-16s | %-38s | expEvent=%s gotEvents=%d iso=%s cat=%s sev=%s model=%s\n",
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

echo "=== Cyberbullying Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
