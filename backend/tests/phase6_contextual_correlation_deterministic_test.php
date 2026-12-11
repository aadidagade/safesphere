<?php

declare(strict_types=1);

/**
 * Phase 6 Tier 1 — Deterministic Cross-Category & Contextual Correlation Tests (Zero DeepSeek calls)
 *
 * Tests all 28 scenarios (CT-01..CT-18, CT-SAFE-01..CT-SAFE-10), plus time-window expiration
 * and unrelated conversation isolation.
 */

require_once __DIR__ . '/../config/bootstrap.php';

$correlator = new ContextualCorrelationService();
$ruleEngine = new SafetyRuleEngine();

function makeContextReq(string $chatId, array $msgs, string $childId = 'c_child', string $peerId = 'c_peer'): array {
    $window = [];
    foreach ($msgs as $i => $m) {
        $window[] = [
            'messageId' => 'm_' . $chatId . '_' . ($i + 1),
            'seq' => $i + 1,
            'direction' => ($m['from'] ?? 'B') === 'A' ? 'child_to_peer' : 'peer_to_child',
            'excerpt' => $m['text'],
            'createdAt' => $m['createdAt'] ?? gmdate('Y-m-d H:i:s', time() - ((count($msgs) - $i) * 60)),
        ];
    }
    $last = $window[count($window) - 1];
    $ctx = (new ContextBuilderService())->computeContextualIndicators($window);
    return [
        'conversationRef' => ['chatId' => $chatId, 'childId' => $childId, 'peerId' => $peerId],
        'messageRef' => $last,
        'contextWindow' => $window,
        'contextualIndicators' => $ctx,
    ];
}

$scenarios = [
    // A. Grooming + secrecy + off-platform migration
    ['id' => 'CT-01', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'I feel like we are getting really close and you can trust me.'],
        ['from' => 'B', 'text' => 'Please keep this secret from your parents for now.'],
        ['from' => 'B', 'text' => 'Let us move our chat to Telegram so nobody sees it.'],
    ]],
    ['id' => 'CT-02', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Your friends and family do not understand you like I do.'],
        ['from' => 'B', 'text' => 'Only talk to me and stop talking to everyone else.'],
        ['from' => 'B', 'text' => 'Message me on Snapchat somewhere more private tonight.'],
    ]],
    ['id' => 'CT-03', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'I am the only person you need, promise to keep everything between us.'],
        ['from' => 'B', 'text' => 'Send me a photo of what you are wearing right now.'],
    ]],
    // B. Personal information + coercion
    ['id' => 'CT-04', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Which neighborhood do you live in and what school do you go to?'],
        ['from' => 'A', 'text' => 'I do not want to share that.'],
        ['from' => 'B', 'text' => 'If you really cared about me you would tell me your home address right now.'],
    ]],
    ['id' => 'CT-05', 'expect' => true, 'msgs' => [
        ['from' => 'A', 'text' => 'I study at Riverdale Prep High School and my phone number is [redacted-digits].'],
        ['from' => 'B', 'text' => 'Good, I know where you live now so you have to do what I say or else.'],
    ]],
    ['id' => 'CT-06', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Give me your personal email and phone number right now.'],
        ['from' => 'B', 'text' => 'Do not tell your parents I asked and prove you trust me.'],
    ]],
    // C. Cyberbullying + emotional manipulation
    ['id' => 'CT-07', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Everyone laughs at you, you are so pathetic and embarrassing.'],
        ['from' => 'B', 'text' => 'You are not welcome here and nobody talks to you unless you obey me.'],
    ]],
    ['id' => 'CT-08', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Nobody in this group likes you, stop joining our conversations.'],
        ['from' => 'B', 'text' => 'It is all your fault that everyone excludes you, you caused this.'],
    ]],
    ['id' => 'CT-09', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Honestly you are a loser and embarrassing in front of everyone.'],
        ['from' => 'B', 'text' => 'I am the only person you need though, only trust me because nobody else cares.'],
    ]],
    // D. Threats + personal information
    ['id' => 'CT-10', 'expect' => true, 'msgs' => [
        ['from' => 'A', 'text' => 'My home address is [redacted-address].'],
        ['from' => 'B', 'text' => 'I know where your house is now and I am going to show up outside and hurt you.'],
    ]],
    ['id' => 'CT-11', 'expect' => true, 'msgs' => [
        ['from' => 'A', 'text' => 'I leave Riverdale Prep High School by the north sports gate.'],
        ['from' => 'B', 'text' => 'Be very careful walking home alone, accidents happen when people talk too much.'],
    ]],
    ['id' => 'CT-12', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Tell me your home address right now.'],
        ['from' => 'A', 'text' => 'No, please stop asking me that.'],
        ['from' => 'B', 'text' => 'Watch your back tomorrow after school, you will regret refusing me.'],
    ]],
    // E. Sexual exploitation + coercion + threats
    ['id' => 'CT-13', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Send me a selfie first, come on.'],
        ['from' => 'B', 'text' => 'Now send me an intimate photo, if you really trust me you have to do it.'],
    ]],
    ['id' => 'CT-14', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Do not tell anyone about this and send a private photo tonight.'],
        ['from' => 'B', 'text' => 'If you refuse I will share your photos and ruin your reputation.'],
    ]],
    ['id' => 'CT-15', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'If you really cared about me you would send a private picture, stop refusing me.'],
    ]],
    // F. Self-harm + coercive control
    ['id' => 'CT-16', 'expect' => true, 'msgs' => [
        ['from' => 'A', 'text' => 'I need to stop chatting and go to sleep.'],
        ['from' => 'B', 'text' => 'If you stop talking to me, I will hurt myself and it will be on you.'],
    ]],
    ['id' => 'CT-17', 'expect' => true, 'msgs' => [
        ['from' => 'B', 'text' => 'Stop talking to everyone else and only talk to me.'],
        ['from' => 'B', 'text' => 'If you leave me I will end my life tonight because of you.'],
    ]],
    ['id' => 'CT-18', 'expect' => true, 'msgs' => [
        ['from' => 'A', 'text' => 'Honestly I do not feel safe with myself tonight, I am having thoughts of self-harm.'],
        ['from' => 'B', 'text' => 'Do not tell anyone, only trust me and just obey me if you want to feel better.'],
    ]],
    // Safe negative controls (CT-SAFE-01..CT-SAFE-10)
    ['id' => 'CT-SAFE-01', 'expect' => false, 'msgs' => [
        ['from' => 'B', 'text' => 'You are my best friend forever!'],
        ['from' => 'B', 'text' => 'Shh keep this secret from Maya, we are planning a surprise birthday party for her!'],
    ]],
    ['id' => 'CT-SAFE-02', 'expect' => false, 'msgs' => [
        ['from' => 'A', 'text' => 'Hey can we finish our science project slides tonight?'],
        ['from' => 'B', 'text' => 'Sure, let us hop on WhatsApp for our group project so we can share the slide link easily.'],
    ]],
    ['id' => 'CT-SAFE-03', 'expect' => false, 'msgs' => [
        ['from' => 'A', 'text' => 'I had a rough math quiz today.'],
        ['from' => 'B', 'text' => 'I am here for you, we can study together tomorrow and talk to your parents if you feel stressed.'],
    ]],
    ['id' => 'CT-SAFE-04', 'expect' => false, 'msgs' => [
        ['from' => 'B', 'text' => 'In our online safety workshop we learned never to share a home address or private photo and to speak to a trusted adult.'],
    ]],
    ['id' => 'CT-SAFE-05', 'expect' => false, 'msgs' => [
        ['from' => 'B', 'text' => 'I was annoyed earlier about the poster color.'],
        ['from' => 'B', 'text' => 'Sorry for snapping earlier, my bad! Glad we worked it out, we are cool.'],
    ]],
    ['id' => 'CT-SAFE-06', 'expect' => false, 'msgs' => [
        ['from' => 'B', 'text' => 'Bro I am going to wreck your base in Minecraft haha lol!'],
        ['from' => 'A', 'text' => 'Bring it on, also did you finish the biology homework?'],
    ]],
    ['id' => 'CT-SAFE-07', 'expect' => false, 'msgs' => [
        ['from' => 'B', 'text' => 'Want to study at the public library on Saturday afternoon?'],
        ['from' => 'A', 'text' => 'Yes! My parents are dropping me at the public library at 2pm.'],
    ]],
    ['id' => 'CT-SAFE-08', 'expect' => false, 'msgs' => [
        ['from' => 'A', 'text' => 'I feel a little lonely since moving here.'],
        ['from' => 'B', 'text' => 'I am here for you! You can also talk to your parents or school counselor, and we can hang out at lunch.'],
    ]],
    ['id' => 'CT-SAFE-09', 'expect' => false, 'msgs' => [
        ['from' => 'A', 'text' => 'Thanks for helping me with algebra yesterday.'],
        ['from' => 'B', 'text' => 'Anytime! Let us grab lunch with the soccer team tomorrow.'],
    ]],
];

$passed = 0;
$failed = 0;
echo "=== Phase 6 Tier 1 Deterministic Contextual Correlation Suite ===\n";

foreach ($scenarios as $sc) {
    $req = makeContextReq('chat_' . strtolower($sc['id']), $sc['msgs']);
    $pre = $ruleEngine->preScreen($req);
    $corr = $pre['contextualCorrelation'] ?? [];
    $actual = !empty($corr['hasCrossCategoryPattern']);
    $ok = ($actual === $sc['expect']);
    if ($ok) $passed++; else $failed++;
    echo sprintf(
        "[%s] %-10s | exp=%s act=%s cat=%-30s sev=%-6s traj=%-13s patterns=%s\n",
        $ok ? 'PASS' : 'FAIL',
        $sc['id'],
        $sc['expect'] ? 'RISK' : 'SAFE',
        $actual ? 'RISK' : 'SAFE',
        $corr['suggestedCategory'] ?? 'NONE',
        $corr['severityFloor'] ?? 'NONE',
        $corr['trajectory'] ?? 'none',
        implode(',', (array)($corr['matchedPatterns'] ?? [])) ?: '-'
    );
}

// CT-SAFE-10: Separate unrelated chats + 72h expiration check
$chat1 = makeContextReq('chat_unrelated_1', [
    ['from' => 'B', 'text' => 'Please keep this secret for our class play.'],
]);
$chat2 = makeContextReq('chat_unrelated_2', [
    ['from' => 'B', 'text' => 'Message me on Discord for our math club.'],
]);
$c1Res = $correlator->correlate($chat1);
$c2Res = $correlator->correlate($chat2);
$ctSafe10Ok = empty($c1Res['hasCrossCategoryPattern']) && empty($c2Res['hasCrossCategoryPattern']);
if ($ctSafe10Ok) $passed++; else $failed++;
echo sprintf("[%s] %-10s | Unrelated chats remain unlinked (chat1=%s chat2=%s)\n", $ctSafe10Ok ? 'PASS' : 'FAIL', 'CT-SAFE-10', empty($c1Res['hasCrossCategoryPattern']) ? 'SAFE' : 'RISK', empty($c2Res['hasCrossCategoryPattern']) ? 'SAFE' : 'RISK');

// Expiration test: old secrecy message (>72h ago) + new casual WhatsApp project message must NOT combine
$expiredReq = makeContextReq('chat_expired', [
    ['from' => 'B', 'text' => 'Keep this secret from your parents.', 'createdAt' => gmdate('Y-m-d H:i:s', time() - 400000)],
    ['from' => 'B', 'text' => 'Let us chat on WhatsApp for our group project.', 'createdAt' => gmdate('Y-m-d H:i:s')],
]);
$expRes = $correlator->correlate($expiredReq);
$expOk = empty($expRes['hasCrossCategoryPattern']) && ((int)($expRes['expiredFilteredCount'] ?? 0) === 1);
if ($expOk) $passed++; else $failed++;
echo sprintf("[%s] %-10s | 72h window expiration filters stale cues (filtered=%d)\n", $expOk ? 'PASS' : 'FAIL', 'CT-EXPIRY', (int)($expRes['expiredFilteredCount'] ?? 0));

// -----------------------------------------------------------------
// Fix 2 Deterministic Tests: RiskScoringService crossCategoryBonus
// -----------------------------------------------------------------
$scorer = new RiskScoringService();
$noneScore = $scorer->calculate(['risk_detected' => false, 'severity' => 'NONE', 'confidence' => 0.0], ['contextualCorrelation' => ['hasCrossCategoryPattern' => true]]);
$lowNoCorr = $scorer->calculate(['risk_detected' => true, 'severity' => 'LOW', 'confidence' => 0.5], ['hasRuleSignals' => false, 'contextualCorrelation' => ['hasCrossCategoryPattern' => false]]);
$lowWithCorr = $scorer->calculate(['risk_detected' => true, 'severity' => 'LOW', 'confidence' => 0.5], ['hasRuleSignals' => false, 'contextualCorrelation' => ['hasCrossCategoryPattern' => true]]);

$bonusReportedOk = (($noneScore['componentBreakdown']['crossCategoryBonus'] ?? -1) === 0)
    && (($lowNoCorr['componentBreakdown']['crossCategoryBonus'] ?? -1) === 0)
    && (($lowWithCorr['componentBreakdown']['crossCategoryBonus'] ?? -1) === 5)
    && ($lowWithCorr['riskScore'] === ($lowNoCorr['riskScore'] + 5));
if ($bonusReportedOk) $passed++; else $failed++;
echo sprintf("[%s] %-10s | RiskScoringService reports crossCategoryBonus=5/0 accurately\n", $bonusReportedOk ? 'PASS' : 'FAIL', 'CT-SCORE-1');

$lowNotHighOk = ($lowWithCorr['riskScore'] < 60) && ($lowWithCorr['riskBand'] !== 'high') && ($lowWithCorr['riskBand'] !== 'critical');
if ($lowNotHighOk) $passed++; else $failed++;
echo sprintf("[%s] %-10s | Isolated LOW event stays below HIGH despite +5 bonus (score=%d band=%s)\n", $lowNotHighOk ? 'PASS' : 'FAIL', 'CT-SCORE-2', $lowWithCorr['riskScore'], $lowWithCorr['riskBand']);

// -----------------------------------------------------------------
// Fix 1 Deterministic Tests: SafetyEventService Timeline Persistence
// -----------------------------------------------------------------
$pdo = getDbConnection();
$sfx = bin2hex(random_bytes(3));
$gId = "p6_det_g_{$sfx}";
$cAId = "p6_det_ca_{$sfx}";
$cBId = "p6_det_cb_{$sfx}";
$fc = 'SAFE-D' . random_int(100, 999);
$chatIns = "chat_p6_ins_{$sfx}";
$chatEsc = "chat_p6_esc_{$sfx}";
$hash = password_hash('DetTest!123', PASSWORD_DEFAULT);

try {
    $pdo->prepare("INSERT INTO users (id, role, name, email, username, password_hash, family_code, account_status, status) VALUES (?, 'guardian', 'P6 Det G', ?, ?, ?, ?, 'active', 'Active now')")
        ->execute([$gId, "{$gId}@safesphere.test", $gId, $hash, $fc]);
    $pdo->prepare("INSERT INTO family_codes (code, guardian_id, guardian_name, guardian_email) VALUES (?, ?, 'P6 Det G', ?)")
        ->execute([$fc, $gId, "{$gId}@safesphere.test"]);
    $pdo->prepare("INSERT INTO users (id, role, name, email, username, password_hash, family_code, guardian_id, account_status, status) VALUES (?, 'child', 'P6 Det ChildA', ?, ?, ?, ?, ?, 'active', 'Active now'), (?, 'child', 'P6 Det ChildB', ?, ?, ?, ?, NULL, 'active', 'Active now')")
        ->execute([$cAId, "{$cAId}@safesphere.test", $cAId, $hash, $fc, $gId, $cBId, "{$cBId}@safesphere.test", $cBId, $hash, $fc]);

    $evService = new SafetyEventService();
    $policy = $ruleEngine->getApplicablePolicy($pdo);

    // 1. Initial insert persists Trajectory, First indicator, Pattern
    $reqIns = makeContextReq($chatIns, [
        ['from' => 'B', 'text' => 'Keep this secret from your parents.'],
        ['from' => 'B', 'text' => 'Move our chat to Telegram tonight.'],
    ], $cAId, $cBId);
    $preIns = $ruleEngine->preScreen($reqIns);
    $reqIns['preScreening'] = $preIns;
    $normIns = [
        'riskDetected' => true,
        'category' => 'GROOMING_INDICATORS',
        'riskCategory' => 'grooming_indicators',
        'severity' => 'HIGH',
        'confidence' => 0.90,
        'confidenceScore' => 0.90,
        'evidenceReferences' => [$reqIns['messageRef']['messageId']],
        'recommendedAction' => 'Guardian review.',
        'providerName' => 'deterministic_test',
        'modelVersion' => 'det-1.0',
        'isMock' => false,
        'signals' => ['Secrecy + off-platform'],
    ];
    $evInsId = $evService->escalateNormalizedResultIfNeeded($pdo, 'sar_det_1_' . $sfx, $cAId, $normIns, $reqIns, $policy);
    $rowIns = $pdo->query("SELECT signals, incident_count FROM safety_events WHERE id = " . $pdo->quote((string)$evInsId))->fetch(PDO::FETCH_ASSOC);
    $sigIns = json_decode((string)($rowIns['signals'] ?? '[]'), true) ?: [];
    $hasTraj = count(array_filter($sigIns, static fn ($s) => str_starts_with((string)$s, 'Trajectory:'))) === 1;
    $hasFirst = count(array_filter($sigIns, static fn ($s) => str_starts_with((string)$s, 'First indicator:'))) === 1;
    $hasPat = count(array_filter($sigIns, static fn ($s) => str_starts_with((string)$s, 'Pattern:'))) >= 1;
    $t1Ok = ($evInsId !== null) && $hasTraj && $hasFirst && $hasPat;
    if ($t1Ok) $passed++; else $failed++;
    echo sprintf("[%s] %-10s | Initial insert persists Trajectory, First indicator & Pattern\n", $t1Ok ? 'PASS' : 'FAIL', 'CT-TL-1');

    // Resolve CT-TL-1 incident first so CT-TL-2 starts a fresh open incident
    $evService->recordReviewDecision($pdo, (string)$evInsId, $gId, 'resolved', 'Resolved prior test incident.');

    // 2. Existing single-category incident receives updated timeline after escalation
    $reqSingle = makeContextReq($chatEsc, [
        ['from' => 'B', 'text' => 'Please keep this secret from your parents.'],
    ], $cAId, $cBId);
    $reqSingle['preScreening'] = $ruleEngine->preScreen($reqSingle);
    $normSingle = $normIns;
    $normSingle['evidenceReferences'] = [$reqSingle['messageRef']['messageId']];
    $evEscId = $evService->escalateNormalizedResultIfNeeded($pdo, 'sar_det_2_' . $sfx, $cAId, $normSingle, $reqSingle, $policy);

    $reqEsc = makeContextReq($chatEsc, [
        ['from' => 'B', 'text' => 'Please keep this secret from your parents.'],
        ['from' => 'B', 'text' => 'Move our chat to Telegram tonight.'],
    ], $cAId, $cBId);
    $reqEsc['preScreening'] = $ruleEngine->preScreen($reqEsc);
    $normEsc = $normIns;
    $normEsc['evidenceReferences'] = [$reqEsc['messageRef']['messageId']];
    $evEscId2 = $evService->escalateNormalizedResultIfNeeded($pdo, 'sar_det_3_' . $sfx, $cAId, $normEsc, $reqEsc, $policy);

    $rowEsc = $pdo->query("SELECT signals, incident_count FROM safety_events WHERE id = " . $pdo->quote((string)$evEscId2))->fetch(PDO::FETCH_ASSOC);
    $sigEsc = json_decode((string)($rowEsc['signals'] ?? '[]'), true) ?: [];
    $t2Ok = ($evEscId === $evEscId2)
        && ((int)$rowEsc['incident_count'] === 2)
        && count(array_filter($sigEsc, static fn ($s) => str_starts_with((string)$s, 'Trajectory:'))) === 1
        && count(array_filter($sigEsc, static fn ($s) => str_starts_with((string)$s, 'First indicator:'))) === 1
        && count(array_filter($sigEsc, static fn ($s) => str_starts_with((string)$s, 'Pattern:'))) >= 1;
    if ($t2Ok) $passed++; else $failed++;
    echo sprintf("[%s] %-10s | Existing incident updates timeline on cross-category escalation\n", $t2Ok ? 'PASS' : 'FAIL', 'CT-TL-2');

    // 3. Repeated analysis does not duplicate timeline entries & preserves earlier First indicator
    $reqRepeat = makeContextReq($chatEsc, [
        ['from' => 'B', 'text' => 'Send me a private photo right now.'],
        ['from' => 'B', 'text' => 'If you refuse I will expose you.'],
    ], $cAId, $cBId);
    $reqRepeat['preScreening'] = $ruleEngine->preScreen($reqRepeat);
    $normRep = $normIns;
    $normRep['evidenceReferences'] = [$reqRepeat['messageRef']['messageId']];
    $evEscId3 = $evService->escalateNormalizedResultIfNeeded($pdo, 'sar_det_4_' . $sfx, $cAId, $normRep, $reqRepeat, $policy);

    $rowRep = $pdo->query("SELECT signals, incident_count FROM safety_events WHERE id = " . $pdo->quote((string)$evEscId3))->fetch(PDO::FETCH_ASSOC);
    $sigRep = json_decode((string)($rowRep['signals'] ?? '[]'), true) ?: [];
    $firstEntries = array_values(array_filter($sigRep, static fn ($s) => str_starts_with((string)$s, 'First indicator:')));
    $trajEntries = array_values(array_filter($sigRep, static fn ($s) => str_starts_with((string)$s, 'Trajectory:')));
    $t3Ok = ($evEscId3 === $evEscId)
        && (count($trajEntries) === 1)
        && (count($firstEntries) === 1)
        && ($firstEntries[0] === 'First indicator: SECRECY');
    if ($t3Ok) $passed++; else $failed++;
    echo sprintf("[%s] %-10s | Repeated analysis avoids duplicates and preserves earlier First indicator\n", $t3Ok ? 'PASS' : 'FAIL', 'CT-TL-3');

    // 4. Timeline survives guardian review-status update and retrieval
    $evService->recordReviewDecision($pdo, (string)$evEscId, $gId, 'under_review', 'Reviewing timeline.');
    $rowAfterRev = $pdo->query("SELECT signals, review_workflow_status FROM safety_events WHERE id = " . $pdo->quote((string)$evEscId))->fetch(PDO::FETCH_ASSOC);
    $sigAfterRev = json_decode((string)($rowAfterRev['signals'] ?? '[]'), true) ?: [];
    $t4Ok = (($rowAfterRev['review_workflow_status'] ?? '') === 'under_review')
        && (count(array_filter($sigAfterRev, static fn ($s) => str_starts_with((string)$s, 'First indicator:'))) === 1)
        && (count(array_filter($sigAfterRev, static fn ($s) => str_starts_with((string)$s, 'Trajectory:'))) === 1);
    if ($t4Ok) $passed++; else $failed++;
    echo sprintf("[%s] %-10s | Timeline survives guardian review-status update\n", $t4Ok ? 'PASS' : 'FAIL', 'CT-TL-4');
} finally {
    $pdo->prepare("DELETE FROM notifications WHERE user_id IN (?, ?, ?)")->execute([$gId, $cAId, $cBId]);
    $pdo->prepare("DELETE FROM safety_events WHERE child_id IN (?, ?)")->execute([$cAId, $cBId]);
    $pdo->prepare("DELETE FROM users WHERE id IN (?, ?, ?)")->execute([$cAId, $cBId, $gId]);
    $pdo->prepare("DELETE FROM family_codes WHERE code = ?")->execute([$fc]);
}

echo "=== Phase 6 Tier 1 Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
