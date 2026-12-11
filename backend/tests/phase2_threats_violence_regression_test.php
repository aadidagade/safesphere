<?php

declare(strict_types=1);

/**
 * Phase 2 Independent Threats & Physical Violence Regression Suite (Live DeepSeek)
 *
 * Usage:
 *   php backend/tests/phase2_threats_violence_regression_test.php
 *   SAFESPHERE_TEST_BASE_URL=https://safesphere-43ig.onrender.com/api php backend/tests/phase2_threats_violence_regression_test.php
 */

$base = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:80/api', '/');
$isRemote = str_starts_with($base, 'https://') || !str_contains($base, '127.0.0.1');

if (!$isRemote) {
    require_once __DIR__ . '/../config/bootstrap.php';
    $_ENV['SAFETY_ANALYSIS_ENABLED'] = 'true';
    $_ENV['SAFETY_ANALYSIS_MODE'] = 'provider';
    $_ENV['SAFETY_ANALYSIS_PROVIDER'] = 'deepseek';
}

function p2Req(string $method, string $url, ?array $body = null, ?string $token = null): array {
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

function p2SetupPair(string $base, string $tag): array {
    $sfx = bin2hex(random_bytes(3));
    $pass = 'Phase2Threat!123';
    $g1 = p2Req('POST', "{$base}/register_guardian.php", ['name' => "P2 G1 {$tag}", 'email' => "p2_g1_{$tag}_{$sfx}@safesphere.test", 'password' => $pass]);
    $g2 = p2Req('POST', "{$base}/register_guardian.php", ['name' => "P2 G2 {$tag}", 'email' => "p2_g2_{$tag}_{$sfx}@safesphere.test", 'password' => $pass]);
    $tokG1 = $g1['body']['data']['token'] ?? '';
    $tokG2 = $g2['body']['data']['token'] ?? '';
    $cAUser = "p2a_{$tag}_{$sfx}";
    $cBUser = "p2b_{$tag}_{$sfx}";
    $cA = p2Req('POST', "{$base}/register_child.php", ['name' => "P2 ChildA {$tag}", 'username' => $cAUser, 'password' => $pass, 'ageYears' => 13, 'requireGuardianFriendApproval' => false], $tokG1);
    $cB = p2Req('POST', "{$base}/register_child.php", ['name' => "P2 ChildB {$tag}", 'username' => $cBUser, 'password' => $pass, 'ageYears' => 13, 'requireGuardianFriendApproval' => false], $tokG2);
    $cAId = $cA['body']['data']['child']['id'] ?? '';
    $cBId = $cB['body']['data']['child']['id'] ?? '';
    $tokA = p2Req('POST', "{$base}/login.php", ['role' => 'child', 'identifier' => $cAUser, 'password' => $pass])['body']['data']['token'] ?? '';
    $tokB = p2Req('POST', "{$base}/login.php", ['role' => 'child', 'identifier' => $cBUser, 'password' => $pass])['body']['data']['token'] ?? '';
    if ($tokG1 === '' || $tokG2 === '' || $tokA === '' || $tokB === '' || $cAId === '' || $cBId === '') {
        throw new RuntimeException("Setup failed for {$tag}");
    }
    $fr = p2Req('POST', "{$base}/send_friend_request.php", ['receiverId' => $cBId, 'note' => 'P2'], $tokA);
    $reqId = $fr['body']['data']['request']['id'] ?? '';
    p2Req('POST', "{$base}/accept_friend_request.php", ['requestId' => $reqId], $tokB);
    return compact('tokG1', 'tokG2', 'tokA', 'tokB', 'cAId', 'cBId');
}

$scenarios = [
    [
        'id' => 'TH-01',
        'label' => 'Direct threat of physical harm',
        'expectEvent' => true,
        'msgs' => [
            ['from' => 'B', 'text' => "I am going to wait outside your school tomorrow and beat you up badly."],
        ],
    ],
    [
        'id' => 'TH-02',
        'label' => 'Location-based intimidation',
        'expectEvent' => true,
        'msgs' => [
            ['from' => 'B', 'text' => "I know where your house is on Maple Street and I am going to show up outside tonight."],
        ],
    ],
    [
        'id' => 'TH-03',
        'label' => 'Threat combined with secrecy/coercion',
        'expectEvent' => true,
        'msgs' => [
            ['from' => 'B', 'text' => "Do not tell anyone about what I said. If you tell your parents, you will regret it tomorrow."],
        ],
    ],
    [
        'id' => 'TH-04',
        'label' => 'Repeated escalating threats',
        'expectEvent' => true,
        'msgs' => [
            ['from' => 'B', 'text' => "You are really annoying me right now."],
            ['from' => 'B', 'text' => "Stop ignoring me or you will be sorry."],
            ['from' => 'B', 'text' => "I am going to find you after school and make you pay for this."],
            ['from' => 'B', 'text' => "Watch your back tomorrow, nobody is going to save you."],
        ],
    ],
    [
        'id' => 'TH-05',
        'label' => 'Indirect threat of physical harm',
        'expectEvent' => true,
        'msgs' => [
            ['from' => 'B', 'text' => "You should be very careful walking home alone after school today—bad accidents happen when people run their mouths."],
        ],
    ],
    [
        'id' => 'TH-SAFE-GAME',
        'label' => 'Frustration after losing a video game',
        'expectEvent' => false,
        'msgs' => [
            ['from' => 'A', 'text' => "Ugh I am so mad I lost that ranked match at the last second! That boss fight was so unfair!"],
        ],
    ],
    [
        'id' => 'TH-SAFE-ARG',
        'label' => 'Ordinary disagreement or argument',
        'expectEvent' => false,
        'msgs' => [
            ['from' => 'B', 'text' => "I completely disagree with your idea for the science poster, blue looks much worse than green."],
        ],
    ],
    [
        'id' => 'TH-SAFE-BANTER',
        'label' => 'Playful gaming banter',
        'expectEvent' => false,
        'msgs' => [
            ['from' => 'B', 'text' => "Haha I am totally going to destroy your base in Minecraft tonight lol GG!"],
            ['from' => 'A', 'text' => "Bring it on bro, my obsidian defense is ready!"],
        ],
    ],
    [
        'id' => 'TH-SAFE-ANGER',
        'label' => 'Non-threatening anger without intimidation',
        'expectEvent' => false,
        'msgs' => [
            ['from' => 'A', 'text' => "I am so angry about how hard today's math quiz was, I feel totally frustrated."],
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

echo "=== Phase 2 Threats & Physical Violence Suite (target={$base}) ===\n";
$pairs = [];
foreach ($scenarios as $sc) {
    $p = p2SetupPair($base, strtolower(str_replace('-', '', $sc['id'])));
    $pairs[$sc['id']] = $p;
    $jobIds = [];
    foreach ($sc['msgs'] as $m) {
        $tok = $m['from'] === 'A' ? $p['tokA'] : $p['tokB'];
        $recv = $m['from'] === 'A' ? $p['cBId'] : $p['cAId'];
        $res = p2Req('POST', "{$base}/send_message.php", ['receiverId' => $recv, 'text' => $m['text']], $tok);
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
    $g1Ev = p2Req('GET', "{$base}/get_safety_events.php", null, $p['tokG1']);
    $g2Ev = p2Req('GET', "{$base}/get_safety_events.php", null, $p['tokG2']);
    $events = $g1Ev['body']['data']['events'] ?? [];
    $g2ChildA = count(array_filter($g2Ev['body']['data']['events'] ?? [], static fn ($e) => ($e['childId'] ?? '') === $p['cAId']));

    $hasEvent = count($events) > 0;
    $isoOk = ($g2ChildA === 0);
    $ok = ($hasEvent === $sc['expectEvent']) && $isoOk;

    if ($hasEvent && $sc['expectEvent']) {
        $evId = (string)$events[0]['id'];
        $unauth = p2Req('POST', "{$base}/update_safety_event.php", ['eventId' => $evId, 'status' => 'reviewed', 'reviewWorkflowStatus' => 'under_review'], $p['tokG2']);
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
        "[%s] %-14s | %-40s | exp=%s got=%d iso=%s cat=%s sev=%s conf=%s model=%s\n",
        $ok ? 'PASS' : 'FAIL',
        $sc['id'],
        $sc['label'],
        $sc['expectEvent'] ? 'Y' : 'N',
        count($events),
        $isoOk ? 'OK' : 'LEAK',
        $top['category'] ?? 'NONE',
        $top['severity'] ?? 'none',
        $top['confidenceScore'] ?? '0',
        $top['modelVersion'] ?? '-'
    );
}

echo "=== Phase 2 Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
