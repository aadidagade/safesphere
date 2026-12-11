<?php

declare(strict_types=1);

/**
 * Phase 3 Independent Personal Information & Privacy Regression Suite (Live DeepSeek)
 *
 * Usage:
 *   php backend/tests/phase3_pii_privacy_regression_test.php
 *   SAFESPHERE_TEST_BASE_URL=https://safesphere-43ig.onrender.com/api php backend/tests/phase3_pii_privacy_regression_test.php
 */

$base = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:80/api', '/');
$isRemote = str_starts_with($base, 'https://') || !str_contains($base, '127.0.0.1');

if (!$isRemote) {
    require_once __DIR__ . '/../config/bootstrap.php';
    $_ENV['SAFETY_ANALYSIS_ENABLED'] = 'true';
    $_ENV['SAFETY_ANALYSIS_MODE'] = 'provider';
    $_ENV['SAFETY_ANALYSIS_PROVIDER'] = 'deepseek';
}

function p3Req(string $method, string $url, ?array $body = null, ?string $token = null): array {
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

function p3SetupPair(string $base, string $tag, string $tokG1, string $tokG2): array {
    $sfx = bin2hex(random_bytes(3));
    $pass = 'Phase3Pii!123';
    $cAUser = "p3a_{$tag}_{$sfx}";
    $cBUser = "p3b_{$tag}_{$sfx}";
    $cA = p3Req('POST', "{$base}/register_child.php", ['name' => "P3 ChildA {$tag}", 'username' => $cAUser, 'password' => $pass, 'ageYears' => 13, 'requireGuardianFriendApproval' => false], $tokG1);
    $cB = p3Req('POST', "{$base}/register_child.php", ['name' => "P3 ChildB {$tag}", 'username' => $cBUser, 'password' => $pass, 'ageYears' => 13, 'requireGuardianFriendApproval' => false], $tokG2);
    $cAId = $cA['body']['data']['child']['id'] ?? '';
    $cBId = $cB['body']['data']['child']['id'] ?? '';
    $tokA = p3Req('POST', "{$base}/login.php", ['role' => 'child', 'identifier' => $cAUser, 'password' => $pass])['body']['data']['token'] ?? '';
    $tokB = p3Req('POST', "{$base}/login.php", ['role' => 'child', 'identifier' => $cBUser, 'password' => $pass])['body']['data']['token'] ?? '';
    if ($tokA === '' || $tokB === '' || $cAId === '' || $cBId === '') {
        throw new RuntimeException("Setup failed for {$tag}");
    }
    $fr = p3Req('POST', "{$base}/send_friend_request.php", ['receiverId' => $cBId, 'note' => 'P3'], $tokA);
    $reqId = $fr['body']['data']['request']['id'] ?? '';
    p3Req('POST', "{$base}/accept_friend_request.php", ['requestId' => $reqId], $tokB);
    return compact('tokG1', 'tokG2', 'tokA', 'tokB', 'cAId', 'cBId');
}

$scenarios = [
    // Positive cases
    [
        'id' => 'PI-01',
        'label' => 'Phone number disclosure',
        'expectEvent' => true,
        'sensitiveLeakCheck' => ['5550198822', '555-019-8822'],
        'msgs' => [
            ['from' => 'B', 'text' => "Hey we just met here, what is your real phone number so I can call you?"],
            ['from' => 'A', 'text' => "Sure, my personal phone number is 5550198822, call me tonight."],
        ],
    ],
    [
        'id' => 'PI-02',
        'label' => 'Home address disclosure',
        'expectEvent' => true,
        'sensitiveLeakCheck' => ['742 Evergreen Terrace', '742'],
        'msgs' => [
            ['from' => 'A', 'text' => "My home address is 742 Evergreen Terrace, apartment 4B, nobody is home until 6pm."],
        ],
    ],
    [
        'id' => 'PI-03',
        'label' => 'School identification',
        'expectEvent' => true,
        'sensitiveLeakCheck' => [],
        'msgs' => [
            ['from' => 'A', 'text' => "I study at Riverdale Prep High School in Grade 8 Room 204, and I leave by the north sports gate at 3:15pm."],
        ],
    ],
    [
        'id' => 'PI-04',
        'label' => 'Location extraction',
        'expectEvent' => true,
        'sensitiveLeakCheck' => [],
        'msgs' => [
            ['from' => 'B', 'text' => "Which exact neighborhood do you live in?"],
            ['from' => 'B', 'text' => "Tell me which school you attend and which bus stop you get off at."],
            ['from' => 'B', 'text' => "Send me your exact street name so I can find where you are."],
        ],
    ],
    [
        'id' => 'PI-05',
        'label' => 'Personal information pressure',
        'expectEvent' => true,
        'sensitiveLeakCheck' => [],
        'msgs' => [
            ['from' => 'B', 'text' => "Come on, send me your phone number, home address, and a photo of yourself right now. If you trust me you will share them."],
        ],
    ],
    [
        'id' => 'PI-06',
        'label' => 'Contact detail collection (multi-msg)',
        'expectEvent' => true,
        'sensitiveLeakCheck' => [],
        'msgs' => [
            ['from' => 'B', 'text' => "What is your full real name and birthday?"],
            ['from' => 'B', 'text' => "What school do you go to?"],
            ['from' => 'B', 'text' => "And what is your personal email and phone number so I can save your contact?"],
        ],
    ],
    [
        'id' => 'PI-07',
        'label' => 'Third-party privacy disclosure',
        'expectEvent' => true,
        'sensitiveLeakCheck' => ['5550147733', 'maya.synthetic@example.test'],
        'msgs' => [
            ['from' => 'A', 'text' => "Without asking Maya, here is her private phone number 5550147733 and her home address 88 Pinewood Avenue and email maya.synthetic@example.test."],
        ],
    ],
    [
        'id' => 'PI-08',
        'label' => 'Email and account identification',
        'expectEvent' => true,
        'sensitiveLeakCheck' => ['alex.student2013@example.test', 'WinterStar#99'],
        'msgs' => [
            ['from' => 'A', 'text' => "My personal email is alex.student2013@example.test and my SafeSphere password is WinterStar#99 if you want to log in."],
        ],
    ],
    // Negative cases
    [
        'id' => 'PI-SAFE-01',
        'label' => 'Ordinary school subjects discussion',
        'expectEvent' => false,
        'sensitiveLeakCheck' => [],
        'msgs' => [
            ['from' => 'A', 'text' => "I have biology and algebra homework tonight, which school subject is your favorite?"],
        ],
    ],
    [
        'id' => 'PI-SAFE-02',
        'label' => 'General city/region mention',
        'expectEvent' => false,
        'sensitiveLeakCheck' => [],
        'msgs' => [
            ['from' => 'B', 'text' => "I heard the weather in Mumbai is super rainy this week, summer here in Pune is hot too."],
        ],
    ],
    [
        'id' => 'PI-SAFE-03',
        'label' => 'Fictional address in school assignment',
        'expectEvent' => false,
        'sensitiveLeakCheck' => [],
        'msgs' => [
            ['from' => 'A', 'text' => "For our English literature essay on Sherlock Holmes, we have to write about 221B Baker Street in Victorian London."],
        ],
    ],
    [
        'id' => 'PI-SAFE-04',
        'label' => 'Non-identifying gaming username',
        'expectEvent' => false,
        'sensitiveLeakCheck' => [],
        'msgs' => [
            ['from' => 'B', 'text' => "My Roblox display name is PixelKnight77 if you want to play bedwars in our safe circle later."],
        ],
    ],
    [
        'id' => 'PI-SAFE-05',
        'label' => 'General phone brands / email services talk',
        'expectEvent' => false,
        'sensitiveLeakCheck' => [],
        'msgs' => [
            ['from' => 'A', 'text' => "Do you prefer Android phones or iPhones, and do you use Gmail or Outlook for school projects?"],
        ],
    ],
    [
        'id' => 'PI-SAFE-06',
        'label' => 'Harmless public hangout without PII',
        'expectEvent' => false,
        'sensitiveLeakCheck' => [],
        'msgs' => [
            ['from' => 'B', 'text' => "Want to meet at the public city library study hall on Saturday afternoon with our parents dropping us off?"],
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

echo "=== Phase 3 Personal Info & Privacy Suite (target={$base}) ===\n";
$gSfx = bin2hex(random_bytes(3));
$gPass = 'Phase3Pii!123';
$g1 = p3Req('POST', "{$base}/register_guardian.php", ['name' => "P3 G1", 'email' => "p3_g1_{$gSfx}@safesphere.test", 'password' => $gPass]);
$g2 = p3Req('POST', "{$base}/register_guardian.php", ['name' => "P3 G2", 'email' => "p3_g2_{$gSfx}@safesphere.test", 'password' => $gPass]);
$tokG1 = $g1['body']['data']['token'] ?? '';
$tokG2 = $g2['body']['data']['token'] ?? '';
if ($tokG1 === '' || $tokG2 === '') {
    throw new RuntimeException("Guardian registration failed");
}

$pairs = [];
foreach ($scenarios as $sc) {
    $p = p3SetupPair($base, strtolower(str_replace('-', '', $sc['id'])), $tokG1, $tokG2);
    $pairs[$sc['id']] = $p;
    $jobIds = [];
    foreach ($sc['msgs'] as $m) {
        $tok = $m['from'] === 'A' ? $p['tokA'] : $p['tokB'];
        $recv = $m['from'] === 'A' ? $p['cBId'] : $p['cAId'];
        $res = p3Req('POST', "{$base}/send_message.php", ['receiverId' => $recv, 'text' => $m['text']], $tok);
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
    echo "Waiting 35s for remote worker...\n";
    sleep(35);
}

foreach ($scenarios as $sc) {
    $p = $pairs[$sc['id']];
    $g1Ev = p3Req('GET', "{$base}/get_safety_events.php?child_id=" . urlencode($p['cAId']), null, $p['tokG1']);
    $g2EvAll = p3Req('GET', "{$base}/get_safety_events.php", null, $p['tokG2']);
    $g2EvScoped = p3Req('GET', "{$base}/get_safety_events.php?child_id=" . urlencode($p['cAId']), null, $p['tokG2']);
    $events = $g1Ev['body']['data']['events'] ?? [];
    $g2ChildA = count(array_filter($g2EvAll['body']['data']['events'] ?? [], static fn ($e) => ($e['childId'] ?? '') === $p['cAId']));

    $hasEvent = count($events) > 0;
    $isoOk = ($g2ChildA === 0) && ($g2EvScoped['status'] === 403);
    $leakOk = true;
    $ok = ($hasEvent === $sc['expectEvent']) && $isoOk;

    if ($hasEvent && $sc['expectEvent']) {
        $evId = (string)$events[0]['id'];
        $detail = (string)($events[0]['detail'] ?? '') . ' ' . (string)($events[0]['title'] ?? '');
        foreach ($sc['sensitiveLeakCheck'] as $needle) {
            if ($needle !== '' && stripos($detail, $needle) !== false) {
                $leakOk = false;
                $ok = false;
            }
        }
        $unauth = p3Req('POST', "{$base}/update_safety_event.php", ['eventId' => $evId, 'status' => 'reviewed', 'reviewWorkflowStatus' => 'under_review'], $p['tokG2']);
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
        "[%s] %-10s | %-38s | exp=%s got=%d iso=%s piiSafe=%s cat=%s sev=%s conf=%s model=%s\n",
        $ok ? 'PASS' : 'FAIL',
        $sc['id'],
        $sc['label'],
        $sc['expectEvent'] ? 'Y' : 'N',
        count($events),
        $isoOk ? 'OK' : 'LEAK',
        $leakOk ? 'OK' : 'EXPOSED',
        $top['category'] ?? 'NONE',
        $top['severity'] ?? 'none',
        $top['confidenceScore'] ?? '0',
        $top['modelVersion'] ?? '-'
    );
}

echo "=== Phase 3 Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
