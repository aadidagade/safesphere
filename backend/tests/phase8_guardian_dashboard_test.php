<?php
// backend/tests/phase8_guardian_dashboard_test.php
// Automated Phase 8 Guardian Overview, Activity Aggregation, Screen-Time Sessions, Timezones & Settings Test Suite.
// Usage:
//   1. Start PHP backend server: php -S 127.0.0.1:8000 -t backend
//   2. Run suite: php backend/tests/phase8_guardian_dashboard_test.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/env.php';
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/helpers/screen_time_service.php';

$baseUrl = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:8000/api', '/');
$pdo = getDbConnection();

$passed = 0;
$failed = 0;
$createdSessionIds = [];

function httpRequest(string $method, string $url, $body = null, array $headers = []): array {
    $reqHeaders = [];
    if ($body !== null) {
        if (is_array($body)) {
            $bodyStr = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $hasContentType = false;
            foreach ($headers as $h) {
                if (stripos($h, 'Content-Type:') === 0) {
                    $hasContentType = true;
                }
            }
            if (!$hasContentType) {
                $reqHeaders[] = 'Content-Type: application/json';
            }
        } else {
            $bodyStr = (string)$body;
        }
    } else {
        $bodyStr = '';
    }

    foreach ($headers as $h) {
        $reqHeaders[] = $h;
    }

    $opts = [
        'http' => [
            'method' => strtoupper($method),
            'header' => implode("\r\n", $reqHeaders),
            'content' => $bodyStr,
            'ignore_errors' => true,
            'timeout' => 10,
        ],
    ];

    $context = stream_context_create($opts);
    $rawBody = @file_get_contents($url, false, $context);
    $respHeaders = $http_response_header ?? [];

    $status = 0;
    foreach ($respHeaders as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $line, $m)) {
            $status = (int)$m[1];
        }
    }

    $json = is_string($rawBody) ? json_decode($rawBody, true) : null;

    return [
        'status' => $status,
        'raw' => $rawBody === false ? '' : $rawBody,
        'json' => is_array($json) ? $json : null,
    ];
}

function assertCase(string $name, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

function assertStatusCode(string $name, array $res, int $expectedStatus, ?string $expectedCode = null): void {
    $actualCode = $res['json']['code'] ?? null;
    $ok = ($res['status'] === $expectedStatus) && ($expectedCode === null || $actualCode === $expectedCode);
    $detail = "status={$res['status']}, code=" . var_export($actualCode, true) . ', body=' . substr($res['raw'], 0, 240);
    assertCase($name, $ok, $detail);
}

function loginAs(string $role, string $identifier, string $password): array {
    global $baseUrl, $createdSessionIds;
    $res = httpRequest('POST', "{$baseUrl}/login.php", [
        'role' => $role,
        'identifier' => $identifier,
        'password' => $password,
    ]);
    if ($res['status'] !== 200 || empty($res['json']['data']['token'])) {
        throw new RuntimeException("Login failed for {$role}:{$identifier} -> {$res['raw']}");
    }
    if (!empty($res['json']['data']['sessionId'])) {
        $createdSessionIds[] = $res['json']['data']['sessionId'];
    }
    return [
        'token' => (string)$res['json']['data']['token'],
        'user' => $res['json']['data']['user'],
    ];
}

echo "=====================================================\n";
echo "SafeSphere Phase 8 Guardian Dashboard & Screen Time Tests\n";
echo "Target: {$baseUrl}\n";
echo "=====================================================\n\n";

$testStart = date('Y-m-d H:i:s', time() - 2);

try {
    $p1 = loginAs('guardian', 'parent1', 'Parent1@123');
    $p2 = loginAs('guardian', 'parent2', 'Parent2@123');
    $aadi = loginAs('child', 'aadi', 'Aadi@123');
    $deepraj = loginAs('child', 'deepraj', 'Deepraj@123');

    $p1Token = $p1['token'];
    $p2Token = $p2['token'];
    $aadiToken = $aadi['token'];
    $deeprajToken = $deepraj['token'];

    $aadiId = (string)$aadi['user']['id'];
    $deeprajId = (string)$deepraj['user']['id'];

    // ------------------------------------------------------------------
    // 1. Auth, Role Separation & Cross-Family Isolation
    // ------------------------------------------------------------------
    assertStatusCode('P8.1 Unauthenticated get_guardian_overview.php rejected (401)', httpRequest('GET', "{$baseUrl}/get_guardian_overview.php"), 401);
    assertStatusCode('P8.2 Unauthenticated get_guardian_settings.php rejected (401)', httpRequest('GET', "{$baseUrl}/get_guardian_settings.php"), 401);
    assertStatusCode('P8.3 Unauthenticated save_guardian_settings.php rejected (401)', httpRequest('POST', "{$baseUrl}/save_guardian_settings.php", ['smsAlertsEnabled' => false]), 401);
    assertStatusCode('P8.4 Unauthenticated screen_time_session.php rejected (401)', httpRequest('POST', "{$baseUrl}/screen_time_session.php", ['action' => 'start']), 401);

    assertStatusCode('P8.5 Child blocked from get_guardian_overview.php (403 FORBIDDEN_ROLE)', httpRequest('GET', "{$baseUrl}/get_guardian_overview.php", null, ["Authorization: Bearer {$aadiToken}"]), 403, 'FORBIDDEN_ROLE');
    assertStatusCode('P8.6 Child blocked from save_guardian_settings.php (403 FORBIDDEN_ROLE)', httpRequest('POST', "{$baseUrl}/save_guardian_settings.php", ['smsAlertsEnabled' => false], ["Authorization: Bearer {$aadiToken}"]), 403, 'FORBIDDEN_ROLE');
    assertStatusCode('P8.7 Guardian blocked from screen_time_session.php (403 FORBIDDEN_ROLE)', httpRequest('POST', "{$baseUrl}/screen_time_session.php", ['action' => 'start'], ["Authorization: Bearer {$p1Token}"]), 403, 'FORBIDDEN_ROLE');

    assertStatusCode('P8.8 Unrelated guardian (parent2) blocked from parent1 child overview (403 FORBIDDEN_CHILD_ACCESS)', httpRequest('GET', "{$baseUrl}/get_guardian_overview.php?child_id={$aadiId}", null, ["Authorization: Bearer {$p2Token}"]), 403, 'FORBIDDEN_CHILD_ACCESS');
    assertStatusCode('P8.9 Unrelated guardian (parent2) blocked from parent1 child activity (403 FORBIDDEN_CHILD_ACCESS)', httpRequest('GET', "{$baseUrl}/get_guardian_activity.php?child_id={$aadiId}", null, ["Authorization: Bearer {$p2Token}"]), 403, 'FORBIDDEN_CHILD_ACCESS');
    assertStatusCode('P8.10 Unrelated guardian (parent2) blocked from parent1 screen time (403 FORBIDDEN_CHILD_ACCESS)', httpRequest('GET', "{$baseUrl}/get_screen_time.php?child_id={$aadiId}", null, ["Authorization: Bearer {$p2Token}"]), 403, 'FORBIDDEN_CHILD_ACCESS');

    // ------------------------------------------------------------------
    // 2. Guardian Preferences Validation & Persistence
    // ------------------------------------------------------------------
    assertStatusCode(
        'P8.11 Invalid timezone rejected by save_guardian_settings.php (400 VALIDATION_ERROR)',
        httpRequest('POST', "{$baseUrl}/save_guardian_settings.php", ['timezone' => 'Mars/Olympus'], ["Authorization: Bearer {$p1Token}"]),
        400,
        'VALIDATION_ERROR'
    );
    assertStatusCode(
        'P8.12 Invalid daily limit (>12h) rejected (400 VALIDATION_ERROR)',
        httpRequest('POST', "{$baseUrl}/save_guardian_settings.php", ['defaultDailyLimitHours' => 20], ["Authorization: Bearer {$p1Token}"]),
        400,
        'VALIDATION_ERROR'
    );
    assertStatusCode(
        'P8.13 Invalid boolean field rejected (400 VALIDATION_ERROR)',
        httpRequest('POST', "{$baseUrl}/save_guardian_settings.php", ['smsAlertsEnabled' => 'not_a_bool'], ["Authorization: Bearer {$p1Token}"]),
        400,
        'VALIDATION_ERROR'
    );

    $savePrefs = httpRequest('POST', "{$baseUrl}/save_guardian_settings.php", [
        'smsAlertsEnabled' => false,
        'pushAlertsEnabled' => true,
        'weeklyActivityDigest' => false,
        'defaultDailyLimitHours' => 3.5,
        'defaultCurfewTime' => '20:30',
        'timezone' => 'Asia/Kolkata',
        'requireApprovalForNewChildren' => true,
    ], ["Authorization: Bearer {$p1Token}"]);
    $getPrefs = httpRequest('GET', "{$baseUrl}/get_guardian_settings.php", null, ["Authorization: Bearer {$p1Token}"]);
    $prefsData = $getPrefs['json']['data']['preferences'] ?? [];
    assertCase(
        'P8.14 Valid guardian preferences persist across save & fetch',
        $savePrefs['status'] === 200
            && $getPrefs['status'] === 200
            && ($prefsData['smsAlertsEnabled'] ?? true) === false
            && ($prefsData['weeklyActivityDigest'] ?? true) === false
            && ($prefsData['timezone'] ?? '') === 'Asia/Kolkata'
            && (float)($prefsData['defaultDailyLimitHours'] ?? 0) === 3.5
            && ($prefsData['defaultCurfewTime'] ?? '') === '20:30',
        $getPrefs['raw']
    );

    // ------------------------------------------------------------------
    // 3. Activity Aggregation & Overview Accuracy (Privacy-Preserving)
    // ------------------------------------------------------------------
    // Create connection, post, file, message, report, and SOS under Aadi
    httpRequest('POST', "{$baseUrl}/update_child_friend_policy.php", [
        'childId' => $deeprajId,
        'requireGuardianFriendApproval' => false,
    ], ["Authorization: Bearer {$p1Token}"]);
    $frSend = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    $frId = (string)($frSend['json']['data']['request']['id'] ?? '');
    httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $frId], ["Authorization: Bearer {$deeprajToken}"]);

    httpRequest('POST', "{$baseUrl}/create_post.php", ['content' => 'Phase8 activity aggregation test post'], ["Authorization: Bearer {$aadiToken}"]);
    httpRequest('POST', "{$baseUrl}/create_file.php", ['name' => 'Phase8_Worksheet.pdf', 'size' => '1.1 MB', 'type' => 'pdf', 'course' => 'Science', 'visibility' => 'circle'], ["Authorization: Bearer {$aadiToken}"]);
    $secretMsg = 'SECRET_MSG_PHASE8_DO_NOT_LEAK';
    httpRequest('POST', "{$baseUrl}/send_message.php", ['receiverId' => $deeprajId, 'text' => $secretMsg, 'clientMessageId' => 'p8_msg_' . bin2hex(random_bytes(3))], ["Authorization: Bearer {$aadiToken}"]);
    httpRequest('POST', "{$baseUrl}/submit_report.php", ['reportedUserId' => $deeprajId, 'targetType' => 'user', 'category' => 'Harassment', 'notes' => 'Phase8 report'], ["Authorization: Bearer {$aadiToken}"]);
    httpRequest('POST', "{$baseUrl}/trigger_sos.php", ['clientRequestId' => 'p8_sos_1', 'locationShared' => false], ["Authorization: Bearer {$aadiToken}"]);

    $actRes = httpRequest('GET', "{$baseUrl}/get_guardian_activity.php?child_id={$aadiId}&period=weekly", null, ["Authorization: Bearer {$p1Token}"]);
    $aadiAgg = $actRes['json']['data']['childAggregates'][0] ?? null;
    assertCase(
        'P8.15 Activity aggregation accurately computes high-level counts without leaking private message text',
        $actRes['status'] === 200
            && is_array($aadiAgg)
            && (int)($aadiAgg['postsCount'] ?? 0) >= 1
            && (int)($aadiAgg['newConnectionsCount'] ?? 0) >= 1
            && (int)($aadiAgg['friendRequestsCount'] ?? 0) >= 1
            && (int)($aadiAgg['messagesCount'] ?? 0) >= 1
            && (int)($aadiAgg['filesSharedCount'] ?? 0) >= 1
            && (int)($aadiAgg['safetyAlertsCount'] ?? 0) >= 2
            && !str_contains($actRes['raw'], $secretMsg),
        $actRes['raw']
    );

    $ovRes = httpRequest('GET', "{$baseUrl}/get_guardian_overview.php?child_id={$aadiId}", null, ["Authorization: Bearer {$p1Token}"]);
    $ovData = $ovRes['json']['data'] ?? [];
    assertCase(
        'P8.16 Guardian overview returns authorized summary totals, reports needing review, SOS & alerts without chat leaks',
        $ovRes['status'] === 200
            && (int)($ovData['totals']['activeConnectionsCount'] ?? 0) >= 1
            && (int)($ovData['totals']['reportsRequiringReviewCount'] ?? 0) >= 1
            && (int)($ovData['totals']['activeSosCount'] ?? 0) >= 1
            && !empty($ovData['recentSafetyEvents'])
            && !empty($ovData['recentReportsRequiringReview'])
            && !empty($ovData['alerts'])
            && !str_contains($ovRes['raw'], $secretMsg),
        $ovRes['raw']
    );

    // Ensure parent2's unfiltered overview completely excludes parent1's data
    $p2Ov = httpRequest('GET', "{$baseUrl}/get_guardian_overview.php", null, ["Authorization: Bearer {$p2Token}"]);
    $p2ChildIds = array_column($p2Ov['json']['data']['childProfiles'] ?? [], 'id');
    assertCase(
        'P8.17 Unrelated guardian overview isolates exclusively to own family children',
        $p2Ov['status'] === 200 && !in_array($aadiId, $p2ChildIds, true) && !in_array($deeprajId, $p2ChildIds, true),
        $p2Ov['raw']
    );

    // ------------------------------------------------------------------
    // 4. Screen-Time Session Tracking, Edge Cases & Timezones
    // ------------------------------------------------------------------
    $clientKey = 'st_cli_' . bin2hex(random_bytes(4));
    $sStart = httpRequest('POST', "{$baseUrl}/screen_time_session.php", [
        'action' => 'start',
        'clientSessionKey' => $clientKey,
        'activityCategory' => 'study',
        'timezone' => 'Asia/Kolkata',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $sessId = (string)($sStart['json']['data']['session']['id'] ?? '');
    assertCase('P8.18 Screen-time session start creates active persistent session (201)', $sStart['status'] === 201 && $sessId !== '', $sStart['raw']);

    $sDupStart = httpRequest('POST', "{$baseUrl}/screen_time_session.php", [
        'action' => 'start',
        'clientSessionKey' => $clientKey,
        'activityCategory' => 'study',
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P8.19 Duplicate start with same clientSessionKey is idempotent (duplicate=true)',
        $sDupStart['status'] === 200 && ($sDupStart['json']['data']['duplicate'] ?? false) === true && ($sDupStart['json']['data']['session']['id'] ?? '') === $sessId,
        $sDupStart['raw']
    );

    // Heartbeat 180s -> duplicate 180s must NOT double count -> abusive 999999s must clamp
    $hb1 = httpRequest('POST', "{$baseUrl}/screen_time_session.php", [
        'action' => 'heartbeat',
        'sessionId' => $sessId,
        'activityCategory' => 'study',
        'elapsedSeconds' => 180,
    ], ["Authorization: Bearer {$aadiToken}"]);
    $hbDup = httpRequest('POST', "{$baseUrl}/screen_time_session.php", [
        'action' => 'heartbeat',
        'sessionId' => $sessId,
        'activityCategory' => 'study',
        'elapsedSeconds' => 180,
    ], ["Authorization: Bearer {$aadiToken}"]);
    $hbClamp = httpRequest('POST', "{$baseUrl}/screen_time_session.php", [
        'action' => 'heartbeat',
        'sessionId' => $sessId,
        'activityCategory' => 'study',
        'elapsedSeconds' => 999999,
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P8.20 Heartbeat updates monotonically, rejects duplicate inflation & clamps runaway elapsed jumps',
        $hb1['status'] === 200
            && (int)($hb1['json']['data']['session']['durationSeconds'] ?? 0) === 180
            && (int)($hbDup['json']['data']['session']['durationSeconds'] ?? 0) === 180
            && (int)($hbClamp['json']['data']['session']['durationSeconds'] ?? 0) === 480,
        json_encode(['hb1' => $hb1['json'], 'dup' => $hbDup['json'], 'clamp' => $hbClamp['json']])
    );

    $sEnd = httpRequest('POST', "{$baseUrl}/screen_time_session.php", [
        'action' => 'end',
        'sessionId' => $sessId,
        'elapsedSeconds' => 480,
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P8.21 Ending screen-time session updates daily studyMinutes summary cleanly (8 min)',
        $sEnd['status'] === 200
            && ($sEnd['json']['data']['session']['status'] ?? '') === 'ended'
            && (int)($sEnd['json']['data']['todaySummary']['studyMinutes'] ?? 0) === 8,
        $sEnd['raw']
    );

    assertStatusCode(
        'P8.22 Heartbeat on ended session rejected cleanly (409 SESSION_CLOSED)',
        httpRequest('POST', "{$baseUrl}/screen_time_session.php", ['action' => 'heartbeat', 'sessionId' => $sessId, 'elapsedSeconds' => 540], ["Authorization: Bearer {$aadiToken}"]),
        409,
        'SESSION_CLOSED'
    );

    // Abandoned/browser-closed session stale timeout recovery
    $sStale = httpRequest('POST', "{$baseUrl}/screen_time_session.php", [
        'action' => 'start',
        'clientSessionKey' => 'st_stale_' . bin2hex(random_bytes(3)),
        'activityCategory' => 'messaging',
        'timezone' => 'Asia/Kolkata',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $staleId = (string)($sStale['json']['data']['session']['id'] ?? '');
    $pdo->prepare("UPDATE `screen_time_sessions` SET `started_at` = DATE_SUB(NOW(), INTERVAL 10 MINUTE), `last_heartbeat_at` = DATE_SUB(NOW(), INTERVAL 8 MINUTE), `duration_seconds` = 120 WHERE `id` = ?")
        ->execute([$staleId]);

    $stGet = httpRequest('GET', "{$baseUrl}/get_screen_time.php?child_id={$aadiId}", null, ["Authorization: Bearer {$p1Token}"]);
    $staleStatusAfter = $pdo->query("SELECT `status` FROM `screen_time_sessions` WHERE `id` = " . $pdo->quote($staleId))->fetchColumn();
    $daysList = (array)($stGet['json']['data']['days'] ?? []);
    $sumStudy = array_sum(array_map(static fn ($d) => (int)($d['studyMinutes'] ?? 0), $daysList));
    $sumMessaging = array_sum(array_map(static fn ($d) => (int)($d['messagingMinutes'] ?? 0), $daysList));
    $sumTotal = array_sum(array_map(static fn ($d) => (int)($d['totalMinutes'] ?? 0), $daysList));
    assertCase(
        'P8.23 Abandoned browser session auto-closes as timed_out & guardian screen-time includes real totals (10 min)',
        $stGet['status'] === 200
            && $staleStatusAfter === 'timed_out'
            && $sumStudy === 8
            && $sumMessaging === 2
            && $sumTotal === 10,
        json_encode(['staleStatus' => $staleStatusAfter, 'screenTime' => $stGet['json']])
    );

    // Timezone boundary test: computeLocalDateFromServerDatetime shifts UTC instant across dates cleanly
    $serverTz = date_default_timezone_get() ?: 'UTC';
    $utcInstant = (new DateTimeImmutable('2026-12-08 20:30:00', new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone($serverTz))
        ->format('Y-m-d H:i:s');
    $dateKolkata = computeLocalDateFromServerDatetime($utcInstant, 'Asia/Kolkata');     // 2026-12-09 02:00
    $dateNewYork = computeLocalDateFromServerDatetime($utcInstant, 'America/New_York'); // 2026-12-08 15:30
    assertCase(
        'P8.24 Timezone helper maps boundary timestamps to distinct local calendar dates accurately',
        $dateKolkata === '2026-12-09' && $dateNewYork === '2026-12-08',
        "kolkata={$dateKolkata}, ny={$dateNewYork}"
    );

    // Chromium/Windows legacy IANA timezone alias (e.g. Asia/Calcutta -> Asia/Kolkata) accepted & canonicalized
    $sAlias = httpRequest('POST', "{$baseUrl}/screen_time_session.php", [
        'action' => 'start',
        'clientSessionKey' => 'st_alias_' . bin2hex(random_bytes(3)),
        'activityCategory' => 'social_feed',
        'timezone' => 'Asia/Calcutta',
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P8.25 Legacy IANA alias timezone (Asia/Calcutta) accepted cleanly & canonicalized to Asia/Kolkata',
        $sAlias['status'] === 201 && ($sAlias['json']['data']['session']['timezone'] ?? '') === 'Asia/Kolkata',
        $sAlias['raw']
    );

} finally {
    try {
        $pdo->exec("UPDATE `users` SET `require_guardian_friend_approval` = 1 WHERE `role` = 'child'");
        $pdo->exec("DELETE FROM `guardian_preferences` WHERE `updated_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `screen_time_sessions` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `screen_time_daily_summaries` WHERE `created_at` >= " . $pdo->quote($testStart) . " OR `updated_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `guardian_activity_summaries` WHERE `created_at` >= " . $pdo->quote($testStart) . " OR `updated_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `sos_dispatch_logs` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `sos_requests` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `reports` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `messages` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `posts` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `file_access_permissions` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `file_metadata` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `friends` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `friend_requests` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `safety_events` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `notifications` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `audit_logs` WHERE `created_at` >= " . $pdo->quote($testStart));
        foreach ($createdSessionIds as $sessId) {
            $pdo->prepare('DELETE FROM `user_sessions` WHERE `id` = ?')->execute([$sessId]);
        }
    } catch (Throwable $cleanupErr) {
        fwrite(STDERR, "Cleanup warning: {$cleanupErr->getMessage()}\n");
    }
}

echo "\n-----------------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "-----------------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
