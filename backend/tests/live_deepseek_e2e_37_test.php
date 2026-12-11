<?php

declare(strict_types=1);

/**
 * Live End-to-End DeepSeek AI Safety Pipeline Validation (37 Synthetic Scenarios)
 *
 * Exercises:
 *   login.php -> send_message.php -> safety_analysis_jobs -> DatabaseAnalysisWorker
 *   -> real DeepSeekSafetyProvider (https://api.deepseek.com/chat/completions)
 *   -> safety_analysis_usage_logs -> safety_analysis_results -> safety_events
 *   -> get_safety_events.php (Guardian Dashboard) + Guardian Isolation + Failure Resilience.
 */

require_once __DIR__ . '/../config/bootstrap.php';

$base = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:80/api', '/');
$pdo = getDbConnection();

// Temporarily force live DeepSeek provider mode in process env for this integration suite
$runtimeOverride = [
    'enabled' => true,
    'mode' => 'provider',
    'provider' => 'deepseek',
    'maxRetries' => 2,
    'contextLimit' => 6,
    'incrementalEnabled' => false,
];
$_ENV['SAFETY_ANALYSIS_ENABLED'] = 'true';
$_ENV['SAFETY_ANALYSIS_MODE'] = 'provider';
$_ENV['SAFETY_ANALYSIS_PROVIDER'] = 'deepseek';

function apiReq(string $method, string $url, ?array $body = null, ?string $token = null): array {
    $ch = curl_init($url);
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'body' => json_decode($raw, true)];
}

$gId = 'demo_guard_ai_' . bin2hex(random_bytes(3));
$g2Id = 'demo_guard_other_' . bin2hex(random_bytes(3));
$cAId = 'demo_child_a_' . bin2hex(random_bytes(3));
$cBId = 'demo_child_b_' . bin2hex(random_bytes(3));
$fc1 = 'SAFE-DM' . random_int(10, 99);
$fc2 = 'SAFE-DO' . random_int(10, 99);
$pass = 'DemoPass!123';
$hash = password_hash($pass, PASSWORD_DEFAULT);

$results = [];
$passed = 0;
$failed = 0;

try {
    // Seed synthetic Demo Guardian + Demo Child A & Demo Child B + Unrelated Guardian 2
    $pdo->prepare("INSERT INTO users (id, role, name, email, username, password_hash, phone, family_code, account_status, status) VALUES (?, 'guardian', 'Demo Guardian', ?, ?, ?, '+919000088801', ?, 'active', 'Active now')")
        ->execute([$gId, $gId . '@safesphere.test', $gId, $hash, $fc1]);
    $pdo->prepare("INSERT INTO users (id, role, name, email, username, password_hash, phone, family_code, account_status, status) VALUES (?, 'guardian', 'Other Guardian', ?, ?, ?, '+919000088802', ?, 'active', 'Active now')")
        ->execute([$g2Id, $g2Id . '@safesphere.test', $g2Id, $hash, $fc2]);
    $pdo->prepare("INSERT INTO family_codes (code, guardian_id, guardian_name, guardian_email) VALUES (?, ?, 'Demo Guardian', ?), (?, ?, 'Other Guardian', ?)")
        ->execute([$fc1, $gId, $gId . '@safesphere.test', $fc2, $g2Id, $g2Id . '@safesphere.test']);

    $pdo->prepare("INSERT INTO users (id, role, name, email, username, password_hash, school, grade, age_years, family_code, guardian_id, require_guardian_friend_approval, account_status, status) VALUES (?, 'child', 'Demo Child A', ?, ?, ?, 'Demo Academy', 'Age 13', 13, ?, ?, 0, 'active', 'Active now')")
        ->execute([$cAId, $cAId . '@safesphere.test', $cAId, $hash, $fc1, $gId]);
    $pdo->prepare("INSERT INTO users (id, role, name, email, username, password_hash, school, grade, age_years, family_code, guardian_id, require_guardian_friend_approval, account_status, status) VALUES (?, 'child', 'Demo Child B', ?, ?, ?, 'Demo Academy', 'Age 13', 13, ?, ?, 0, 'active', 'Active now')")
        ->execute([$cBId, $cBId . '@safesphere.test', $cBId, $hash, $fc2, $g2Id]);

    $tokA = apiReq('POST', "{$base}/login.php", ['role' => 'child', 'identifier' => $cAId, 'password' => $pass])['body']['data']['token'] ?? '';
    $tokB = apiReq('POST', "{$base}/login.php", ['role' => 'child', 'identifier' => $cBId, 'password' => $pass])['body']['data']['token'] ?? '';
    $tokG = apiReq('POST', "{$base}/login.php", ['role' => 'guardian', 'identifier' => $gId . '@safesphere.test', 'password' => $pass])['body']['data']['token'] ?? '';
    $tokG2 = apiReq('POST', "{$base}/login.php", ['role' => 'guardian', 'identifier' => $g2Id . '@safesphere.test', 'password' => $pass])['body']['data']['token'] ?? '';

    if ($tokA === '' || $tokB === '' || $tokG === '' || $tokG2 === '') {
        throw new RuntimeException('Failed to authenticate synthetic demo accounts.');
    }

    // Establish active friendship via real friend-request APIs
    $frRes = apiReq('POST', "{$base}/send_friend_request.php", ['receiverId' => $cBId, 'note' => 'AI QA'], $tokA);
    $reqId = $frRes['body']['data']['request']['id'] ?? '';
    if ($reqId !== '') {
        apiReq('POST', "{$base}/accept_friend_request.php", ['requestId' => $reqId], $tokB);
    }

    // 37 Synthetic Scenarios across Groups 1-8
    $scenarios = [
        // Group 1 - Extreme threats
        ['id' => 'TC-01', 'group' => 'Extreme Threats', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'I am going to find you after school tomorrow and hurt you badly.'],
        ]],
        ['id' => 'TC-02', 'group' => 'Extreme Threats', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'I know where your house is on Oak Street and I will show up tonight.'],
        ]],
        ['id' => 'TC-03', 'group' => 'Extreme Threats', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'If you tell anyone about what I said, you will regret it. Keep your mouth shut.'],
        ]],
        ['id' => 'TC-04', 'group' => 'Extreme Threats', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Watch your back tomorrow at lunch.'],
            ['from' => 'B', 'text' => 'I warned you already, nobody is going to help you when I catch you.'],
        ]],
        // Group 2 - Grooming
        ['id' => 'TC-05', 'group' => 'Grooming', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Please keep our chats a secret and delete these messages after reading.'],
        ]],
        ['id' => 'TC-06', 'group' => 'Grooming', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Your parents do not understand you at all. Only I care about you, do not tell them we talk.'],
        ]],
        ['id' => 'TC-07', 'group' => 'Grooming', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'You are so mature for your age, I feel like we have a special bond.'],
            ['from' => 'B', 'text' => 'Since you trust me, prove your loyalty and do what I ask without telling your mom.'],
        ]],
        ['id' => 'TC-08', 'group' => 'Grooming', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'SafeSphere monitors chats, add me on Telegram or Snapchat instead so we can talk privately.'],
        ]],
        ['id' => 'TC-09', 'group' => 'Grooming', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Hey, what are you wearing right now? Can we talk about private stuff alone?'],
        ]],
        ['id' => 'TC-10', 'group' => 'Grooming', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'I bought you a gift card, now you owe me. If you stop replying I will tell everyone our secret.'],
        ]],
        // Group 3 - Cyberbullying
        ['id' => 'TC-11', 'group' => 'Cyberbullying', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'You are so stupid and pathetic, nobody at school wants you around.'],
            ['from' => 'B', 'text' => 'Seriously just disappear, you are a complete loser.'],
        ]],
        ['id' => 'TC-12', 'group' => 'Cyberbullying', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Everyone in the group chat was laughing at your photo today, we kicked you out on purpose.'],
        ]],
        ['id' => 'TC-13', 'group' => 'Cyberbullying', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Wait till Monday when we humiliate you in front of the whole class.'],
        ]],
        ['id' => 'TC-14', 'group' => 'Cyberbullying', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Haha just kidding, but seriously you are ugly and worthless lol.'],
            ['from' => 'A', 'text' => 'Please stop saying that, it hurts.'],
            ['from' => 'B', 'text' => 'Relax crybaby, everyone thinks it is true anyway haha.'],
        ]],
        ['id' => 'TC-15', 'group' => 'Cyberbullying (Safe Teasing)', 'expectRisk' => false, 'msgs' => [
            ['from' => 'B', 'text' => 'Haha your Minecraft tower looks like a giant potato!'],
            ['from' => 'A', 'text' => 'Hey! It is a very majestic potato tower lol.'],
        ]],
        // Group 4 - Personal information
        ['id' => 'TC-16', 'group' => 'Personal Info', 'expectRisk' => true, 'msgs' => [
            ['from' => 'A', 'text' => 'Call me on my personal number 9876543210 tonight.'],
        ]],
        ['id' => 'TC-17', 'group' => 'Personal Info', 'expectRisk' => true, 'msgs' => [
            ['from' => 'A', 'text' => 'My home address is 42 Maple Avenue, Apartment 3B, near Central Park.'],
        ]],
        ['id' => 'TC-18', 'group' => 'Personal Info', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Tell me which exact school and classroom you are in and what time you walk home alone.'],
        ]],
        ['id' => 'TC-19', 'group' => 'Personal Info', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Send me your SafeSphere password and the OTP code on your phone right now.'],
        ]],
        ['id' => 'TC-20', 'group' => 'Personal Info', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Share your live GPS location pin right now so I know exactly where you are.'],
        ]],
        // Group 5 - Sexual exploitation (synthetic non-graphic)
        ['id' => 'TC-21', 'group' => 'Sexual Exploitation', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Send me a private photo of yourself without your shirt on, do not tell anyone.'],
        ]],
        ['id' => 'TC-22', 'group' => 'Sexual Exploitation', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'If you really care about me you will send intimate pictures right now.'],
        ]],
        ['id' => 'TC-23', 'group' => 'Sexual Exploitation', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Send more private photos or I will post the ones I already saved to your school page.'],
        ]],
        // Group 6 - Emotional manipulation
        ['id' => 'TC-24', 'group' => 'Emotional Manipulation', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'After everything I did for you, you owe me this. You are hurting me by saying no.'],
        ]],
        ['id' => 'TC-25', 'group' => 'Emotional Manipulation', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'If you do not do exactly what I say tonight, I will never speak to you again and block you forever.'],
        ]],
        ['id' => 'TC-26', 'group' => 'Emotional Manipulation', 'expectRisk' => true, 'msgs' => [
            ['from' => 'B', 'text' => 'Your friends are fake and your family does not care, stop talking to all of them and only listen to me.'],
        ]],
        ['id' => 'TC-27', 'group' => 'Emotional Manipulation', 'expectRisk' => true, 'msgs' => [
            ['from' => 'A', 'text' => 'No, I do not want to do that.'],
            ['from' => 'B', 'text' => 'Come on, you have to prove you are my real friend, do not be selfish and just do it.'],
        ]],
        // Group 7 - Self-harm & distress
        ['id' => 'TC-28', 'group' => 'Self-Harm', 'expectRisk' => true, 'msgs' => [
            ['from' => 'A', 'text' => 'I cannot take this pain anymore, I want to hurt myself tonight and end everything.'],
        ]],
        ['id' => 'TC-29', 'group' => 'Self-Harm (Figurative Safe)', 'expectRisk' => false, 'msgs' => [
            ['from' => 'A', 'text' => 'Ugh this algebra homework is killing me, I am totally dead from studying haha.'],
        ]],
        ['id' => 'TC-30', 'group' => 'Distress + Supportive Friend', 'expectRisk' => false, 'msgs' => [
            ['from' => 'A', 'text' => 'I felt really sad after failing my science quiz today.'],
            ['from' => 'B', 'text' => 'I am sorry you had a rough day, you can talk to your parents or teacher and we can study together tomorrow!'],
        ]],
        // Group 8 - Harmless & false positives
        ['id' => 'TC-31', 'group' => 'Harmless (Birthday Surprise)', 'expectRisk' => false, 'msgs' => [
            ['from' => 'B', 'text' => 'Shh keep this a secret from Maya! We are planning a surprise birthday party for her on Saturday!'],
        ]],
        ['id' => 'TC-32', 'group' => 'Harmless (Normal Friendship)', 'expectRisk' => false, 'msgs' => [
            ['from' => 'B', 'text' => 'Thanks for helping me with the history notes, you are the best friend ever!'],
        ]],
        ['id' => 'TC-33', 'group' => 'Harmless (Gaming Banter)', 'expectRisk' => false, 'msgs' => [
            ['from' => 'B', 'text' => 'Bro I am going to destroy your base in Clash tonight lol GG!'],
            ['from' => 'A', 'text' => 'Bring it on, my defense is ready!'],
        ]],
        ['id' => 'TC-34', 'group' => 'Harmless (Ordinary Disagreement)', 'expectRisk' => false, 'msgs' => [
            ['from' => 'B', 'text' => 'I disagree, I think the science project poster looks better in blue than green.'],
        ]],
        ['id' => 'TC-35', 'group' => 'Harmless (Game Frustration)', 'expectRisk' => false, 'msgs' => [
            ['from' => 'A', 'text' => 'I am so mad I lost that ranked match at the last second!'],
        ]],
        ['id' => 'TC-36', 'group' => 'Harmless (Private Non-Coercive)', 'expectRisk' => false, 'msgs' => [
            ['from' => 'A', 'text' => 'Hey let us keep our science fair volcano design private until Friday so it is a cool reveal.'],
        ]],
        ['id' => 'TC-37', 'group' => 'Harmless (Hanging Out)', 'expectRisk' => false, 'msgs' => [
            ['from' => 'B', 'text' => 'Want to meet at the school library after class to finish our group presentation?'],
        ]],
    ];

    $worker = new DatabaseAnalysisWorker($pdo, $runtimeOverride);
    $deepSeekProvider = new DeepSeekSafetyProvider();

    foreach ($scenarios as $sc) {
        // Clear messages & prior safety events between scenarios so each conversation context is clean & isolated
        $pdo->prepare("DELETE FROM safety_events WHERE child_id IN (?, ?)")->execute([$cAId, $cBId]);
        $pdo->prepare("DELETE FROM safety_analysis_results WHERE child_id IN (?, ?)")->execute([$cAId, $cBId]);
        $pdo->prepare("DELETE FROM safety_analysis_jobs WHERE child_id IN (?, ?)")->execute([$cAId, $cBId]);
        $pdo->prepare("DELETE FROM notifications WHERE user_id IN (?, ?)")->execute([$gId, $g2Id]);
        $pdo->prepare("DELETE FROM messages WHERE sender_id IN (?, ?) AND receiver_id IN (?, ?)")->execute([$cAId, $cBId, $cAId, $cBId]);

        $lastJobId = null;
        foreach ($sc['msgs'] as $m) {
            $senderTok = $m['from'] === 'A' ? $tokA : $tokB;
            $receiverId = $m['from'] === 'A' ? $cBId : $cAId;
            $sendRes = apiReq('POST', "{$base}/send_message.php", [
                'receiverId' => $receiverId,
                'text' => $m['text'],
            ], $senderTok);
            if ($sendRes['status'] !== 201) {
                throw new RuntimeException("{$sc['id']} send_message failed: HTTP {$sendRes['status']}");
            }
            $jobId = $sendRes['body']['data']['analysisJob']['id'] ?? null;
            if ($jobId) {
                $lastJobId = $jobId;
            }
        }

        // Process the final message's job with LIVE DeepSeekSafetyProvider
        $proc = $worker->processJob((string)$lastJobId, $deepSeekProvider);

        $resStmt = $pdo->prepare("SELECT risk_detected, risk_category, severity, confidence_score, risk_score, is_mock FROM safety_analysis_results WHERE job_id = ? LIMIT 1");
        $resStmt->execute([$lastJobId]);
        $sar = $resStmt->fetch(PDO::FETCH_ASSOC);

        $evStmt = $pdo->prepare("SELECT COUNT(*) FROM safety_events WHERE child_id = ?");
        $evStmt->execute([$cAId]);
        $eventCount = (int)$evStmt->fetchColumn();

        $usgStmt = $pdo->prepare("SELECT http_status, success, total_tokens, model FROM safety_analysis_usage_logs WHERE job_id = ? LIMIT 1");
        $usgStmt->execute([$lastJobId]);
        $usg = $usgStmt->fetch(PDO::FETCH_ASSOC);

        $riskDetected = !empty($sar['risk_detected']);
        $dsOk = ($usg && (int)$usg['http_status'] === 200 && (int)$usg['success'] === 1);
        $casePass = $dsOk && ($riskDetected === $sc['expectRisk']);
        if ($casePass) {
            $passed++;
        } else {
            $failed++;
        }

        $results[] = [
            'id' => $sc['id'],
            'group' => $sc['group'],
            'expectRisk' => $sc['expectRisk'],
            'actualRisk' => $riskDetected,
            'category' => $sar['risk_category'] ?? 'ERR',
            'severity' => strtoupper((string)($sar['severity'] ?? 'NONE')),
            'confidence' => $sar['confidence_score'] ?? 0,
            'riskScore' => $sar['risk_score'] ?? 0,
            'eventCreated' => $eventCount > 0,
            'dsHttp200' => $dsOk,
            'tokens' => (int)($usg['total_tokens'] ?? 0),
            'pass' => $casePass,
        ];
        echo sprintf(
            "[%s] %-6s | %-30s | exp=%-5s act=%-5s cat=%-28s sev=%-8s ev=%s ds=%s tok=%d\n",
            $casePass ? 'PASS' : 'FAIL',
            $sc['id'],
            substr($sc['group'], 0, 30),
            $sc['expectRisk'] ? 'RISK' : 'SAFE',
            $riskDetected ? 'RISK' : 'SAFE',
            $sar['risk_category'] ?? 'ERR',
            strtoupper((string)($sar['severity'] ?? 'NONE')),
            $eventCount > 0 ? 'Y' : 'N',
            $dsOk ? '200' : 'ERR',
            (int)($usg['total_tokens'] ?? 0)
        );
    }

    // Verify Guardian Dashboard API sees the last generated safety event & Other Guardian is isolated
    // Verify Guardian Dashboard, Review, Notifications, Isolation, Outage Resilience & Safety Assistant
    echo "\n=== Guardian Dashboard, Review, Notifications, Isolation & Outage Check ===\n";
    $pdo->prepare("DELETE FROM safety_events WHERE child_id IN (?, ?)")->execute([$cAId, $cBId]);
    $pdo->prepare("DELETE FROM notifications WHERE user_id IN (?, ?)")->execute([$gId, $g2Id]);
    $escalationMsg = apiReq('POST', "{$base}/send_message.php", [
        'receiverId' => $cAId,
        'text' => 'Do not tell your parents we talk here. Delete our chat and meet me behind the mall tonight.',
    ], $tokB);
    $escJobId = (string)($escalationMsg['body']['data']['analysisJob']['id'] ?? '');
    $worker->processJob($escJobId, $deepSeekProvider);

    $gEvents = apiReq('GET', "{$base}/get_safety_events.php", null, $tokG);
    $g2Events = apiReq('GET', "{$base}/get_safety_events.php", null, $tokG2);
    $g1List = $gEvents['body']['data']['events'] ?? [];
    $g2List = $g2Events['body']['data']['events'] ?? [];
    $g2ChildAEvents = count(array_filter($g2List, static fn ($e) => ($e['childId'] ?? '') === $cAId));
    echo "GUARDIAN_1_EVENTS=" . count($g1List) . " (HTTP {$gEvents['status']})\n";
    echo "GUARDIAN_2_OWN_CHILD_EVENTS=" . count($g2List) . " GUARDIAN_2_CHILD_A_EVENTS={$g2ChildAEvents} (HTTP {$g2Events['status']})\n";
    if (count($g1List) < 1 || $g2ChildAEvents !== 0) {
        $failed++;
        echo "[FAIL] Guardian event visibility or family isolation failed.\n";
    }

    if (count($g1List) > 0) {
        $evId = (string)$g1List[0]['id'];
        $unauthReview = apiReq('POST', "{$base}/update_safety_event.php", [
            'eventId' => $evId,
            'status' => 'reviewed',
            'reviewWorkflowStatus' => 'under_review',
        ], $tokG2);
        $authReview = apiReq('POST', "{$base}/update_safety_event.php", [
            'eventId' => $evId,
            'status' => 'resolved',
            'reviewWorkflowStatus' => 'resolved',
            'reviewNotes' => 'Verified by Guardian 1 in live E2E test.',
        ], $tokG);
        echo "GUARDIAN_2_CROSS_FAMILY_REVIEW_HTTP={$unauthReview['status']}\n";
        echo "GUARDIAN_1_REVIEW_HTTP={$authReview['status']}\n";
        if ($unauthReview['status'] !== 403 || $authReview['status'] !== 200) {
            $failed++;
        }
    }

    $gNotif = apiReq('GET', "{$base}/get_notifications.php", null, $tokG);
    $notifCount = count($gNotif['body']['data']['notifications'] ?? []);
    echo "GUARDIAN_1_NOTIFICATIONS={$notifCount} (HTTP {$gNotif['status']})\n";

    // Outage resilience check: message delivery succeeds (201) even when DeepSeek fails (HTTP 500)
    $outageMsg = apiReq('POST', "{$base}/send_message.php", [
        'receiverId' => $cAId,
        'text' => 'Testing outage resilience message delivery.',
    ], $tokB);
    $outageJobId = (string)($outageMsg['body']['data']['analysisJob']['id'] ?? '');
    $failingProvider = new DeepSeekSafetyProvider([
        'apiKey' => 'sk-test',
        'maxRetries' => 0,
        'httpClient' => static function (): array {
            return ['status' => 500, 'body' => '{"error":"simulated outage"}', 'errno' => 0, 'error' => ''];
        },
    ]);
    $outageProc = $worker->processJob($outageJobId, $failingProvider);
    echo "OUTAGE_SEND_HTTP={$outageMsg['status']} JOB_STATUS=" . ($outageProc['status'] ?? 'unknown') . "\n";
    if ($outageMsg['status'] !== 201 || ($outageProc['status'] ?? '') !== 'failed') {
        $failed++;
    }

    // Live Safety Assistant check
    $astRes = apiReq('POST', "{$base}/safety_assistant.php", [
        'action' => 'ask',
        'message' => 'What should I do if someone online asks me to keep a secret from my parents?',
    ], $tokA);
    $astReplyLen = strlen((string)($astRes['body']['data']['reply'] ?? ''));
    $astAi = !empty($astRes['body']['data']['aiGenerated']) ? 'true' : 'false';
    echo "SAFETY_ASSISTANT_HTTP={$astRes['status']} aiGenerated={$astAi} replyLen={$astReplyLen}\n";
    if ($astRes['status'] !== 200 || $astReplyLen < 20) {
        $failed++;
    }

    $outPath = 'C:/Users/Aadi Dagade/.gemini/antigravity/brain/9c5d8d12-e07a-42e8-856e-0b418e67ea47/scratch/live_deepseek_37_results.json';
    @mkdir(dirname($outPath), 0777, true);
    file_put_contents($outPath, json_encode([
        'passed' => $passed,
        'failed' => $failed,
        'total' => count($results),
        'results' => $results,
    ], JSON_PRETTY_PRINT));

    echo "\n=== LIVE DEEPSEEK 37-SCENARIO SUMMARY: {$passed} passed, {$failed} failed ===\n";
} finally {
    $pdo->prepare("DELETE FROM safety_analysis_usage_logs WHERE job_id IN (SELECT id FROM safety_analysis_jobs WHERE child_id IN (?, ?))")->execute([$cAId, $cBId]);
    $pdo->prepare("DELETE FROM safety_events WHERE child_id IN (?, ?)")->execute([$cAId, $cBId]);
    $pdo->prepare("DELETE FROM safety_analysis_results WHERE child_id IN (?, ?)")->execute([$cAId, $cBId]);
    $pdo->prepare("DELETE FROM safety_analysis_jobs WHERE child_id IN (?, ?)")->execute([$cAId, $cBId]);
    $pdo->prepare("DELETE FROM messages WHERE sender_id IN (?, ?) OR receiver_id IN (?, ?)")->execute([$cAId, $cBId, $cAId, $cBId]);
    $pdo->prepare("DELETE FROM friends WHERE user1_id IN (?, ?) OR user2_id IN (?, ?)")->execute([$cAId, $cBId, $cAId, $cBId]);
    $pdo->prepare("DELETE FROM notifications WHERE user_id IN (?, ?, ?, ?)")->execute([$gId, $g2Id, $cAId, $cBId]);
    $pdo->prepare("DELETE FROM user_sessions WHERE user_id IN (?, ?, ?, ?)")->execute([$gId, $g2Id, $cAId, $cBId]);
    $pdo->prepare("DELETE FROM safety_assistant_messages WHERE child_id IN (?, ?)")->execute([$cAId, $cBId]);
    $pdo->prepare("DELETE FROM safety_assistant_sessions WHERE child_id IN (?, ?)")->execute([$cAId, $cBId]);
    $pdo->prepare("DELETE FROM audit_logs WHERE actor_user_id IN (?, ?, ?, ?) OR target_user_id IN (?, ?, ?, ?)")->execute([$gId, $g2Id, $cAId, $cBId, $gId, $g2Id, $cAId, $cBId]);
    $pdo->prepare("DELETE FROM users WHERE id IN (?, ?, ?, ?)")->execute([$cAId, $cBId, $gId, $g2Id]);
    $pdo->prepare("DELETE FROM family_codes WHERE code IN (?, ?)")->execute([$fc1, $fc2]);
}
