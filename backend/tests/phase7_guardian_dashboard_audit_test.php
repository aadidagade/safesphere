<?php

declare(strict_types=1);

/**
 * Phase 7 Deterministic Guardian Dashboard, Alerts & Privacy Audit Test Suite
 *
 * Zero DeepSeek API calls.
 * Verifies:
 *   1. Guardian overview real backend metrics
 *   2. Safety events retrieval + Phase 6 timeline signals + audit logging (safety_events_viewed)
 *   3. Safety event review workflow persistence (update_safety_event.php)
 *   4. Safety notifications read/delete workflow
 *   5. Cross-family isolation (HTTP 403) + denied access audit logging (guardian_child_access_denied)
 *   6. Guardian audit logs filtering (actionCategory, status, dateFrom/dateTo), privacy stripping & transparency metadata
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/env.php';
require_once dirname(__DIR__) . '/config/db.php';

$baseUrl = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:80/api', '/');
$pdo = getDbConnection();

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function httpJson(string $method, string $url, ?array $body = null, ?string $token = null): array {
    $ch = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) {
        return ['status' => 0, 'body' => ['success' => false, 'message' => $err]];
    }
    $decoded = json_decode($raw, true);
    return ['status' => $status, 'body' => is_array($decoded) ? $decoded : ['raw' => $raw]];
}

$suffix = bin2hex(random_bytes(4));
$pass = 'SafeTest#2026';

$createdUserIds = [];
$createdEventIds = [];
$createdNotifIds = [];

try {
    // 1. Register Guardian A & Child A1
    $regGA = httpJson('POST', "{$baseUrl}/register_guardian.php", [
        'name' => "P7 Guardian A {$suffix}",
        'email' => "p7_ga_{$suffix}@example.com",
        'password' => $pass,
    ]);
    assertTrue($regGA['status'] === 201 && !empty($regGA['body']['data']['token']), 'Register Guardian A');
    $tokenGA = $regGA['body']['data']['token'];
    $idGA = $regGA['body']['data']['user']['id'];
    $familyCodeA = $regGA['body']['data']['user']['familyCode'];
    $createdUserIds[] = $idGA;

    $regCA = httpJson('POST', "{$baseUrl}/register_child.php", [
        'name' => "P7 Child A {$suffix}",
        'username' => "p7childa_{$suffix}",
        'password' => $pass,
        'age' => 11,
        'familyCode' => $familyCodeA,
        'school' => 'Oakridge Middle',
        'grade' => '6th Grade',
    ], $tokenGA);
    assertTrue($regCA['status'] === 201 && !empty($regCA['body']['data']['child']['id']), 'Register Child A');
    $idCA = $regCA['body']['data']['child']['id'];
    $createdUserIds[] = $idCA;

    // 2. Register Guardian B & Child B1
    $regGB = httpJson('POST', "{$baseUrl}/register_guardian.php", [
        'name' => "P7 Guardian B {$suffix}",
        'email' => "p7_gb_{$suffix}@example.com",
        'password' => $pass,
    ]);
    assertTrue($regGB['status'] === 201 && !empty($regGB['body']['data']['token']), 'Register Guardian B');
    $tokenGB = $regGB['body']['data']['token'];
    $idGB = $regGB['body']['data']['user']['id'];
    $familyCodeB = $regGB['body']['data']['user']['familyCode'];
    $createdUserIds[] = $idGB;

    $regCB = httpJson('POST', "{$baseUrl}/register_child.php", [
        'name' => "P7 Child B {$suffix}",
        'username' => "p7childb_{$suffix}",
        'password' => $pass,
        'age' => 12,
        'familyCode' => $familyCodeB,
        'school' => 'Pinecrest Academy',
        'grade' => '7th Grade',
    ], $tokenGB);
    assertTrue($regCB['status'] === 201 && !empty($regCB['body']['data']['child']['id']), 'Register Child B');
    $idCB = $regCB['body']['data']['child']['id'];
    $createdUserIds[] = $idCB;

    // 3. Seed deterministic safety_event + notification for Guardian A (0 DeepSeek calls)
    $eventId = 'evt_p7_' . $suffix;
    $createdEventIds[] = $eventId;
    $signals = [
        'Pattern: Cross-category grooming + secrecy',
        'Trajectory: escalating',
        'First indicator: 2026-12-11T10:00:00Z',
        'Privacy-protected behavioral indicator',
    ];
    $stmtEvt = $pdo->prepare(
        "INSERT INTO `safety_events`
            (`id`, `child_id`, `type`, `title`, `category`, `detail`, `severity`, `risk_score`, `risk_band`,
             `confidence_score`, `status`, `review_workflow_status`, `signals`, `evidence_references`,
             `recommended_action`, `source_type`, `dedupe_key`, `incident_count`, `created_at`, `updated_at`)
         VALUES
            (?, ?, 'analysis_alert', 'Contextual Secrecy Pattern', 'Grooming / Secrecy Manipulation',
             'Repeated requests to keep conversation private from parents.', 'high', 78, 'high',
             0.88, 'open', 'new', ?, ?, 'Discuss safe boundaries with your child and review contact.',
             'analysis_result', ?, 2, NOW(), NOW())"
    );
    $stmtEvt->execute([
        $eventId,
        $idCA,
        json_encode($signals),
        json_encode(['Privacy-protected behavioral reference (no raw message exposed)']),
        'p7_dedupe_' . $suffix,
    ]);

    $notifId = 'notif_p7_' . $suffix;
    $createdNotifIds[] = $notifId;
    $stmtNotif = $pdo->prepare(
        "INSERT INTO `notifications` (`id`, `user_id`, `actor_user_id`, `type`, `title`, `body`, `reference_type`, `reference_id`, `is_read`, `created_at`)
         VALUES (?, ?, ?, 'guardian_alert', 'High-Priority Safety Alert', 'A contextual secrecy pattern requires guardian review.', 'safety_event', ?, 0, NOW())"
    );
    $stmtNotif->execute([$notifId, $idGA, $idCA, $eventId]);

    // 4. Verify Guardian Overview uses real backend counts
    $ovRes = httpJson('GET', "{$baseUrl}/get_guardian_overview.php", null, $tokenGA);
    assertTrue($ovRes['status'] === 200 && ($ovRes['body']['success'] ?? false) === true, 'Guardian Overview HTTP 200');
    $ovData = $ovRes['body']['data'] ?? [];
    assertTrue((int)($ovData['totals']['openSafetyEventsCount'] ?? 0) >= 1, 'Overview openSafetyEventsCount >= 1');
    assertTrue(isset($ovData['safetySummary']['overallSafetyStatus']), 'Overview safetySummary present');

    // 5. Verify get_safety_events.php returns Phase 6 timeline signals & logs safety_events_viewed
    $evRes = httpJson('GET', "{$baseUrl}/get_safety_events.php", null, $tokenGA);
    assertTrue($evRes['status'] === 200 && ($evRes['body']['success'] ?? false) === true, 'get_safety_events HTTP 200');
    $events = $evRes['body']['data']['events'] ?? [];
    $foundEvt = null;
    foreach ($events as $ev) {
        if (($ev['id'] ?? '') === $eventId) {
            $foundEvt = $ev;
            break;
        }
    }
    assertTrue($foundEvt !== null, 'Seeded safety event returned to Guardian A');
    assertTrue((int)($foundEvt['incidentCount'] ?? 0) === 2, 'incidentCount === 2 preserved');
    assertTrue(abs((float)($foundEvt['confidenceScore'] ?? 0) - 0.88) < 0.01, 'confidenceScore === 0.88 preserved');
    $sigJoined = implode(' | ', $foundEvt['signals'] ?? []);
    assertTrue(
        str_contains($sigJoined, 'Trajectory: escalating')
        && str_contains($sigJoined, 'First indicator: 2026-12-11T10:00:00Z')
        && str_contains($sigJoined, 'Pattern: Cross-category grooming + secrecy'),
        'Phase 6 contextual timeline signals preserved'
    );

    // 6. Verify update_safety_event.php review workflow persistence
    $updRes = httpJson('POST', "{$baseUrl}/update_safety_event.php", [
        'eventId' => $eventId,
        'status' => 'reviewed',
        'reviewWorkflowStatus' => 'under_review',
        'reviewDecision' => 'acknowledged',
        'resolutionNotes' => 'Reviewed during Phase 7 deterministic QA',
    ], $tokenGA);
    assertTrue($updRes['status'] === 200 && ($updRes['body']['success'] ?? false) === true, 'update_safety_event HTTP 200');

    $evResAfter = httpJson('GET', "{$baseUrl}/get_safety_events.php", null, $tokenGA);
    $foundAfter = null;
    foreach ($evResAfter['body']['data']['events'] ?? [] as $ev) {
        if (($ev['id'] ?? '') === $eventId) {
            $foundAfter = $ev;
            break;
        }
    }
    assertTrue(
        $foundAfter !== null
        && ($foundAfter['status'] ?? '') === 'reviewed'
        && ($foundAfter['reviewWorkflowStatus'] ?? '') === 'under_review'
        && ($foundAfter['reviewNotes'] ?? '') === 'Reviewed during Phase 7 deterministic QA'
        && str_contains(implode(' | ', $foundAfter['signals'] ?? []), 'First indicator: 2026-12-11T10:00:00Z'),
        'Review decision persisted and timeline signals preserved after review'
    );

    // 7. Verify notifications read & delete
    $nRes = httpJson('GET', "{$baseUrl}/get_notifications.php", null, $tokenGA);
    assertTrue($nRes['status'] === 200 && (int)($nRes['body']['data']['unreadCount'] ?? 0) >= 1, 'get_notifications unreadCount >= 1');

    $mrRes = httpJson('POST', "{$baseUrl}/mark_notifications_read.php", ['notificationId' => $notifId], $tokenGA);
    assertTrue($mrRes['status'] === 200 && ($mrRes['body']['success'] ?? false) === true, 'mark_notifications_read HTTP 200');

    $delRes = httpJson('POST', "{$baseUrl}/delete_notification.php", ['notificationId' => $notifId], $tokenGA);
    assertTrue($delRes['status'] === 200 && ($delRes['body']['success'] ?? false) === true, 'delete_notification HTTP 200');

    // 8. Verify Cross-Family Isolation & Denied Access Audit Logging
    $isoGet = httpJson('GET', "{$baseUrl}/get_safety_events.php?child_id=" . urlencode($idCA), null, $tokenGB);
    assertTrue($isoGet['status'] === 403, 'Guardian B querying Child A safety events returns HTTP 403', "Got {$isoGet['status']}");

    $isoUpd = httpJson('POST', "{$baseUrl}/update_safety_event.php", [
        'eventId' => $eventId,
        'status' => 'resolved',
    ], $tokenGB);
    assertTrue($isoUpd['status'] === 403, 'Guardian B updating Child A safety event returns HTTP 403', "Got {$isoUpd['status']}");

    // 9. Verify Guardian Audit Logs API (filters, privacy stripping, transparency, isolation)
    $auditRes = httpJson('GET', "{$baseUrl}/get_guardian_audit_logs.php", null, $tokenGA);
    assertTrue($auditRes['status'] === 200 && ($auditRes['body']['success'] ?? false) === true, 'get_guardian_audit_logs HTTP 200');
    $auditLogs = $auditRes['body']['data']['logs'] ?? [];
    $transparency = $auditRes['body']['data']['transparency'] ?? [];
    assertTrue(!empty($transparency['verifiedProtections']) && !empty($transparency['configuredPolicies']), 'Transparency metadata present');
    assertTrue((int)($auditRes['body']['data']['summary']['reviewActionsCount'] ?? 0) >= 1, 'Summary reviewActionsCount counts UPDATE_SAFETY_EVENT');

    $sawViewed = false;
    $sawDenied = false;
    $hasSensitiveLeak = false;
    foreach ($auditLogs as $log) {
        if (($log['action'] ?? '') === 'safety_events_viewed') $sawViewed = true;
        if (($log['action'] ?? '') === 'guardian_child_access_denied' && ($log['status'] ?? '') === 'denied') $sawDenied = true;
        if (array_key_exists('ip_address', $log) || array_key_exists('user_agent', $log)) $hasSensitiveLeak = true;
    }
    assertTrue($sawViewed, 'Audit log recorded safety_events_viewed');
    assertTrue($sawDenied, 'Audit log recorded guardian_child_access_denied for cross-family attempt');
    assertTrue(!$hasSensitiveLeak, 'Audit log strips IP address and user agent');

    // Filter test: actionCategory=access_denied&status=denied
    $auditDeniedRes = httpJson('GET', "{$baseUrl}/get_guardian_audit_logs.php?actionCategory=access_denied&status=denied", null, $tokenGA);
    $deniedLogs = $auditDeniedRes['body']['data']['logs'] ?? [];
    assertTrue(count($deniedLogs) >= 1 && ($deniedLogs[0]['status'] ?? '') === 'denied', 'Audit log filter actionCategory=access_denied&status=denied works');

    // Isolation test: Guardian B must NOT see Guardian A's safety_events_viewed
    $auditBRes = httpJson('GET', "{$baseUrl}/get_guardian_audit_logs.php", null, $tokenGB);
    $bLogs = $auditBRes['body']['data']['logs'] ?? [];
    $bSawGA = false;
    foreach ($bLogs as $log) {
        if (($log['actorUserId'] ?? '') === $idGA) {
            $bSawGA = true;
        }
    }
    assertTrue(!$bSawGA, 'Guardian B cannot see Guardian A audit logs');

    // Cross-family child_id probe on audit endpoint must return HTTP 403
    $auditIso = httpJson('GET', "{$baseUrl}/get_guardian_audit_logs.php?child_id=" . urlencode($idCA), null, $tokenGB);
    assertTrue($auditIso['status'] === 403, 'Guardian B querying Child A audit logs returns HTTP 403', "Got {$auditIso['status']}");

} finally {
    // Clean up synthetic test records
    if (!empty($createdNotifIds)) {
        $ph = implode(',', array_fill(0, count($createdNotifIds), '?'));
        $pdo->prepare("DELETE FROM notifications WHERE id IN ($ph)")->execute($createdNotifIds);
    }
    if (!empty($createdEventIds)) {
        $ph = implode(',', array_fill(0, count($createdEventIds), '?'));
        $pdo->prepare("DELETE FROM safety_events WHERE id IN ($ph)")->execute($createdEventIds);
    }
    if (!empty($createdUserIds)) {
        $ph = implode(',', array_fill(0, count($createdUserIds), '?'));
        $pdo->prepare("DELETE FROM `audit_logs` WHERE `actor_user_id` IN ($ph) OR `target_user_id` IN ($ph)")->execute(array_merge($createdUserIds, $createdUserIds));
        $pdo->prepare("DELETE FROM `user_sessions` WHERE `user_id` IN ($ph)")->execute($createdUserIds);
        $pdo->prepare("DELETE FROM `users` WHERE `id` IN ($ph)")->execute($createdUserIds);
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
