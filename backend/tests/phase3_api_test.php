<?php
// backend/tests/phase3_api_test.php
// Automated Phase 3 Endpoint, Persistence, Authorization & Privacy Test Suite.
// Usage:
//   1. Start PHP backend server: php -S 127.0.0.1:8000 -t backend
//   2. Run suite: php backend/tests/phase3_api_test.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/env.php';
require_once dirname(__DIR__) . '/config/db.php';

$baseUrl = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:8000/api', '/');
$pdo = getDbConnection();

$passed = 0;
$failed = 0;
$createdSessionIds = [];
$createdReportIds = [];
$createdEventIds = [];
$createdBlockIds = [];
$createdFriendRequestIds = [];
$createdEmergencyContactIds = [];
$createdSosIds = [];
$createdFileIds = [];
$aadiOriginalProfile = null;

function httpRequest(
    string $method,
    string $url,
    $body = null,
    array $headers = [],
    ?string $cookieToken = null
): array {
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

    if ($cookieToken !== null) {
        $cookieName = envValue('SESSION_COOKIE_NAME', 'safesphere_session') ?: 'safesphere_session';
        $reqHeaders[] = "Cookie: {$cookieName}={$cookieToken}";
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
    $detail = "status={$res['status']}, code=" . var_export($actualCode, true) . ', body=' . substr($res['raw'], 0, 220);
    assertCase($name, $ok, $detail);
}

function trackLogin(string $role, string $identifier, string $password): array {
    global $baseUrl, $pdo, $createdSessionIds;
    $res = httpRequest('POST', "{$baseUrl}/login.php", [
        'role' => $role,
        'identifier' => $identifier,
        'password' => $password,
    ]);
    $token = $res['json']['data']['token'] ?? null;
    if (is_string($token) && $token !== '') {
        $hash = hash('sha256', $token);
        $stmt = $pdo->prepare('SELECT id FROM user_sessions WHERE token_hash = ? LIMIT 1');
        $stmt->execute([$hash]);
        $sid = $stmt->fetchColumn();
        if ($sid) {
            $createdSessionIds[] = (string)$sid;
        }
    }
    return $res;
}

echo "=========================================\n";
echo "SafeSphere Phase 3 Integration API Tests\n";
echo "Target: {$baseUrl}\n";
echo "=========================================\n\n";

$testStart = date('Y-m-d H:i:s');

try {
    $health = httpRequest('GET', "{$baseUrl}/health.php");
    if ($health['status'] === 0) {
        fwrite(STDERR, "ERROR: Cannot reach {$baseUrl}/health.php. Start server first.\n");
        exit(2);
    }

    // Snapshot aadi original profile for clean restore
    $profStmt = $pdo->prepare("SELECT id, school, grade, status, guardian_id FROM users WHERE username = 'aadi' LIMIT 1");
    $profStmt->execute();
    $aadiRow = $profStmt->fetch(PDO::FETCH_ASSOC);
    if (!$aadiRow) {
        throw new RuntimeException('Seeded user aadi not found');
    }
    $aadiOriginalProfile = $aadiRow;

    $p1Login = trackLogin('guardian', 'parent1', 'Parent1@123');
    $p2Login = trackLogin('guardian', 'parent2', 'Parent2@123');
    $aadiLogin = trackLogin('child', 'aadi', 'Aadi@123');
    $deeprajLogin = trackLogin('child', 'deepraj', 'Deepraj@123');

    $p1Token = (string)($p1Login['json']['data']['token'] ?? '');
    $p2Token = (string)($p2Login['json']['data']['token'] ?? '');
    $aadiToken = (string)($aadiLogin['json']['data']['token'] ?? '');
    $deeprajToken = (string)($deeprajLogin['json']['data']['token'] ?? '');

    $p1Id = (string)($p1Login['json']['data']['user']['id'] ?? '');
    $p2Id = (string)($p2Login['json']['data']['user']['id'] ?? '');
    $aadiId = (string)($aadiLogin['json']['data']['user']['id'] ?? '');
    $deeprajId = (string)($deeprajLogin['json']['data']['user']['id'] ?? '');

    $aadiGuardianToken = ($aadiRow['guardian_id'] === $p1Id) ? $p1Token : $p2Token;
    $aadiUnrelatedToken = ($aadiRow['guardian_id'] === $p1Id) ? $p2Token : $p1Token;
    $aadiGuardianId = (string)$aadiRow['guardian_id'];

    assertCase(
        'P3.0 Seed logins succeed for guardians and children',
        $p1Login['status'] === 200 && $p2Login['status'] === 200 && $aadiLogin['status'] === 200 && $deeprajLogin['status'] === 200
    );

    // ------------------------------------------------------------------
    // 1. Auth & Role Guards on all new Phase 3 endpoints
    // ------------------------------------------------------------------
    $unauthChecks = [
        ['GET', '/get_notifications.php'],
        ['POST', '/mark_notifications_read.php'],
        ['GET', '/get_files.php'],
        ['POST', '/create_file.php'],
        ['POST', '/submit_report.php'],
        ['POST', '/block_user.php'],
        ['GET', '/get_emergency_contacts.php'],
        ['POST', '/add_emergency_contact.php'],
        ['POST', '/delete_emergency_contact.php'],
        ['GET', '/get_sos_status.php'],
        ['POST', '/trigger_sos.php'],
        ['POST', '/resolve_sos.php'],
        ['GET', '/get_screen_time.php'],
        ['POST', '/save_screen_time_settings.php'],
        ['GET', '/get_guardian_activity.php'],
        ['POST', '/update_profile.php'],
    ];
    $all401 = true;
    foreach ($unauthChecks as [$method, $path]) {
        $r = httpRequest($method, "{$baseUrl}{$path}", $method === 'POST' ? [] : null);
        if ($r['status'] !== 401) {
            $all401 = false;
            echo "  [DEBUG] Unauth {$method} {$path} returned {$r['status']}\n";
        }
    }
    assertCase('P3.1 All 16 new Phase 3 endpoints reject missing token with 401', $all401);

    // Role separation checks
    assertStatusCode(
        'P3.2 Child blocked from get_screen_time.php (403)',
        httpRequest('GET', "{$baseUrl}/get_screen_time.php", null, ["Authorization: Bearer {$aadiToken}"]),
        403
    );
    assertStatusCode(
        'P3.3 Child blocked from save_screen_time_settings.php (403)',
        httpRequest('POST', "{$baseUrl}/save_screen_time_settings.php", ['dailyLimitHours' => 3, 'curfewTime' => '21:00'], ["Authorization: Bearer {$aadiToken}"]),
        403
    );
    assertStatusCode(
        'P3.4 Child blocked from get_guardian_activity.php (403)',
        httpRequest('GET', "{$baseUrl}/get_guardian_activity.php", null, ["Authorization: Bearer {$aadiToken}"]),
        403
    );
    assertStatusCode(
        'P3.5 Child blocked from add_emergency_contact.php (403)',
        httpRequest('POST', "{$baseUrl}/add_emergency_contact.php", ['name' => 'Aunt', 'relation' => 'Aunt', 'phone' => '9999999999'], ["Authorization: Bearer {$aadiToken}"]),
        403
    );
    assertStatusCode(
        'P3.6 Guardian blocked from create_file.php (403)',
        httpRequest('POST', "{$baseUrl}/create_file.php", ['name' => 'Test.pdf', 'type' => 'pdf', 'course' => 'Math', 'size' => '1 MB'], ["Authorization: Bearer {$p1Token}"]),
        403
    );
    assertStatusCode(
        'P3.7 Guardian blocked from get_files.php (403)',
        httpRequest('GET', "{$baseUrl}/get_files.php", null, ["Authorization: Bearer {$p1Token}"]),
        403
    );

    // ------------------------------------------------------------------
    // 2. Reports + Notifications Lifecycle
    // ------------------------------------------------------------------
    $reportRes = httpRequest('POST', "{$baseUrl}/submit_report.php", [
        'reportedUserId' => $deeprajId,
        'reportedUserName' => 'Deepraj',
        'category' => 'Harassment',
        'notes' => 'Phase3 automated test report details.',
        'targetType' => 'user',
    ], ["Authorization: Bearer {$aadiToken}"]);

    $repId = (string)($reportRes['json']['data']['reportId'] ?? '');
    $repEventId = (string)($reportRes['json']['data']['eventId'] ?? '');
    if ($repId !== '') $createdReportIds[] = $repId;
    if ($repEventId !== '') $createdEventIds[] = $repEventId;

    assertCase(
        'P3.8 submit_report.php persists report + safety event & returns 201',
        $reportRes['status'] === 201 && $repId !== '' && $repEventId !== '',
        $reportRes['raw']
    );

    $gNotifRes = httpRequest('GET', "{$baseUrl}/get_notifications.php", null, ["Authorization: Bearer {$aadiGuardianToken}"]);
    $notifList = $gNotifRes['json']['data']['notifications'] ?? [];
    $foundReportNotif = false;
    foreach ($notifList as $n) {
        if (($n['rawType'] ?? '') === 'safety_alert' && stripos((string)($n['title'] ?? ''), 'Harassment') !== false) {
            $foundReportNotif = true;
        }
    }
    assertCase(
        'P3.9 Guardian receives persisted safety_alert notification via get_notifications.php',
        $gNotifRes['status'] === 200 && $foundReportNotif,
        $gNotifRes['raw']
    );

    $markReadRes = httpRequest('POST', "{$baseUrl}/mark_notifications_read.php", null, ["Authorization: Bearer {$aadiGuardianToken}"]);
    assertCase(
        'P3.10 mark_notifications_read.php handles empty body & marks unread count >= 1',
        $markReadRes['status'] === 200 && ((int)($markReadRes['json']['data']['updatedCount'] ?? 0)) >= 1,
        $markReadRes['raw']
    );

    // ------------------------------------------------------------------
    // 3. Block User + Friend/Messaging Enforcement
    // ------------------------------------------------------------------
    $frReq = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    $frId = (string)($frReq['json']['data']['request']['id'] ?? '');
    if ($frId !== '') $createdFriendRequestIds[] = $frId;
    $deeprajGuardianToken = ($aadiGuardianToken === $p1Token) ? $p2Token : $p1Token;
    httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $frId], ["Authorization: Bearer {$deeprajToken}"]);
    httpRequest('POST', "{$baseUrl}/approve_friend_request_parent.php", ['requestId' => $frId], ["Authorization: Bearer {$deeprajGuardianToken}"]);

    $blockRes = httpRequest('POST', "{$baseUrl}/block_user.php", [
        'blockedUserId' => $deeprajId,
        'reason' => 'Phase3 block enforcement test',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $blkId = (string)($blockRes['json']['data']['blockId'] ?? '');
    $blkEvId = (string)($blockRes['json']['data']['safetyEventId'] ?? '');
    if ($blkId !== '') $createdBlockIds[] = $blkId;
    if ($blkEvId !== '') $createdEventIds[] = $blkEvId;

    $pairLow = strcmp($aadiId, $deeprajId) < 0 ? $aadiId : $deeprajId;
    $pairHigh = strcmp($aadiId, $deeprajId) < 0 ? $deeprajId : $aadiId;
    $fCheck = $pdo->prepare('SELECT COUNT(*) FROM friends WHERE user_low_id = ? AND user_high_id = ?');
    $fCheck->execute([$pairLow, $pairHigh]);
    $friendsRemaining = (int)$fCheck->fetchColumn();

    assertCase(
        'P3.11 block_user.php records user_blocks and severs friendship (200)',
        $blockRes['status'] === 200 && $blkId !== '' && $friendsRemaining === 0,
        $blockRes['raw']
    );

    $blockedFriendReq = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    assertStatusCode('P3.12 send_friend_request.php rejects blocked user with 403 USER_BLOCKED', $blockedFriendReq, 403, 'USER_BLOCKED');

    $blockedMsg = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'receiverId' => $aadiId,
        'text' => 'Should be blocked after block_user',
    ], ["Authorization: Bearer {$deeprajToken}"]);
    assertCase(
        'P3.13 send_message.php blocks messaging when user block exists (403)',
        $blockedMsg['status'] === 403 && in_array($blockedMsg['json']['code'] ?? '', ['USER_BLOCKED', 'NOT_FRIENDS', 'CONTACT_RESTRICTED'], true),
        $blockedMsg['raw']
    );

    // Lift test block before file-sharing test
    httpRequest('POST', "{$baseUrl}/unblock_user.php", ['blockedUserId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);

    // ------------------------------------------------------------------
    // 4. Emergency Contacts CRUD & Ownership
    // ------------------------------------------------------------------
    $ecAdd = httpRequest('POST', "{$baseUrl}/add_emergency_contact.php", [
        'name' => 'Dr. Meera',
        'relation' => 'Family Doctor',
        'phone' => '+91 98111 22334',
        'email' => 'meera.test@example.org',
    ], ["Authorization: Bearer {$aadiGuardianToken}"]);
    $ecId = (string)($ecAdd['json']['data']['contact']['id'] ?? '');
    if ($ecId !== '') $createdEmergencyContactIds[] = $ecId;

    assertCase('P3.14 add_emergency_contact.php creates contact cleanly (201)', $ecAdd['status'] === 201 && $ecId !== '', $ecAdd['raw']);

    $childEcGet = httpRequest('GET', "{$baseUrl}/get_emergency_contacts.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $childEcIds = array_column($childEcGet['json']['data']['contacts'] ?? [], 'id');
    assertCase('P3.15 Child sees guardian emergency contact via get_emergency_contacts.php', $childEcGet['status'] === 200 && in_array($ecId, $childEcIds, true), $childEcGet['raw']);

    $unrelEcDel = httpRequest('POST', "{$baseUrl}/delete_emergency_contact.php", ['id' => $ecId], ["Authorization: Bearer {$aadiUnrelatedToken}"]);
    assertStatusCode('P3.16 Unrelated guardian cannot delete emergency contact (403)', $unrelEcDel, 403, 'FORBIDDEN_RESOURCE_OWNER');

    $ownerEcDel = httpRequest('DELETE', "{$baseUrl}/delete_emergency_contact.php", ['id' => $ecId], ["Authorization: Bearer {$aadiGuardianToken}"]);
    assertCase('P3.17 Owning guardian removes emergency contact cleanly (200)', $ownerEcDel['status'] === 200, $ownerEcDel['raw']);

    // ------------------------------------------------------------------
    // 5. SOS Trigger, Privacy & Resolve Lifecycle
    // ------------------------------------------------------------------
    $sosTrigger = httpRequest('POST', "{$baseUrl}/trigger_sos.php", ['locationShared' => true], ["Authorization: Bearer {$aadiToken}"]);
    $sosId = (string)($sosTrigger['json']['data']['sosId'] ?? '');
    $sosEvId = (string)($sosTrigger['json']['data']['safetyEventId'] ?? '');
    if ($sosId !== '') $createdSosIds[] = $sosId;
    if ($sosEvId !== '') $createdEventIds[] = $sosEvId;

    assertCase('P3.18 Child trigger_sos.php persists active SOS alert (201)', $sosTrigger['status'] === 201 && $sosId !== '', $sosTrigger['raw']);

    $unrelSosGet = httpRequest('GET', "{$baseUrl}/get_sos_status.php?child_id=" . urlencode($aadiId), null, ["Authorization: Bearer {$aadiUnrelatedToken}"]);
    assertStatusCode('P3.19 Unrelated guardian cannot query another child SOS status (403)', $unrelSosGet, 403, 'FORBIDDEN_CHILD_ACCESS');

    $ownerSosGet = httpRequest('GET', "{$baseUrl}/get_sos_status.php", null, ["Authorization: Bearer {$aadiGuardianToken}"]);
    assertCase(
        'P3.20 Linked guardian sees active SOS via get_sos_status.php',
        $ownerSosGet['status'] === 200 && ($ownerSosGet['json']['data']['active'] ?? false) === true && ($ownerSosGet['json']['data']['sos']['id'] ?? '') === $sosId,
        $ownerSosGet['raw']
    );

    $unrelSosResolve = httpRequest('POST', "{$baseUrl}/resolve_sos.php", ['sosId' => $sosId], ["Authorization: Bearer {$aadiUnrelatedToken}"]);
    assertStatusCode('P3.21 Unrelated guardian cannot resolve child SOS (403)', $unrelSosResolve, 403, 'FORBIDDEN_CHILD_ACCESS');

    $ownerSosResolve = httpRequest('POST', "{$baseUrl}/resolve_sos.php", ['sosId' => $sosId], ["Authorization: Bearer {$aadiGuardianToken}"]);
    assertCase(
        'P3.22 Linked guardian resolves active SOS cleanly (200)',
        $ownerSosResolve['status'] === 200 && ($ownerSosResolve['json']['data']['active'] ?? true) === false,
        $ownerSosResolve['raw']
    );

    // ------------------------------------------------------------------
    // 6. Screen Time Settings & Honest Empty Usage Metrics
    // ------------------------------------------------------------------
    $unrelSt = httpRequest('GET', "{$baseUrl}/get_screen_time.php?child_id=" . urlencode($aadiId), null, ["Authorization: Bearer {$aadiUnrelatedToken}"]);
    assertStatusCode('P3.23 Unrelated guardian cannot read child screen-time (403)', $unrelSt, 403, 'FORBIDDEN_CHILD_ACCESS');

    $stSave = httpRequest('POST', "{$baseUrl}/save_screen_time_settings.php", [
        'dailyLimitHours' => 3.5,
        'curfewTime' => '20:30',
        'childId' => $aadiId,
    ], ["Authorization: Bearer {$aadiGuardianToken}"]);
    assertCase(
        'P3.24 Linked guardian saves screen-time limits cleanly (200)',
        $stSave['status'] === 200 && (float)($stSave['json']['data']['dailyLimitHours'] ?? 0) === 3.5 && ($stSave['json']['data']['curfewTime'] ?? '') === '20:30',
        $stSave['raw']
    );

    $stGet = httpRequest('GET', "{$baseUrl}/get_screen_time.php?child_id=" . urlencode($aadiId), null, ["Authorization: Bearer {$aadiGuardianToken}"]);
    assertCase(
        'P3.25 get_screen_time.php returns saved limits without fabricated usage days',
        $stGet['status'] === 200
            && (float)($stGet['json']['data']['dailyLimitHours'] ?? 0) === 3.5
            && ($stGet['json']['data']['curfewTime'] ?? '') === '20:30'
            && ($stGet['json']['data']['hasUsageData'] ?? true) === false
            && empty($stGet['json']['data']['days']),
        $stGet['raw']
    );

    // ------------------------------------------------------------------
    // 7. File Sharing Metadata & Guardian Activity Overview
    // ------------------------------------------------------------------
    $fileRes = httpRequest('POST', "{$baseUrl}/create_file.php", [
        'name' => 'Phase3_Biology_Notes.pdf',
        'size' => '1.4 MB',
        'type' => 'pdf',
        'course' => 'Biology',
        'visibility' => 'circle',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $fileId = (string)($fileRes['json']['data']['file']['id'] ?? '');
    if ($fileId !== '') $createdFileIds[] = $fileId;

    assertCase('P3.26 create_file.php persists file_metadata cleanly (201)', $fileRes['status'] === 201 && $fileId !== '', $fileRes['raw']);

    $filesGet = httpRequest('GET', "{$baseUrl}/get_files.php", null, ["Authorization: Bearer {$deeprajToken}"]);
    $fileIds = array_column($filesGet['json']['data']['files'] ?? [], 'id');
    assertCase('P3.27 get_files.php returns shared circle file to peer child (200)', $filesGet['status'] === 200 && in_array($fileId, $fileIds, true), $filesGet['raw']);

    $actRes = httpRequest('GET', "{$baseUrl}/get_guardian_activity.php", null, ["Authorization: Bearer {$aadiGuardianToken}"]);
    $overviewChildIds = array_column($actRes['json']['data']['childOverviews'] ?? [], 'childId');
    assertCase('P3.28 get_guardian_activity.php returns linked child overviews cleanly (200)', $actRes['status'] === 200 && in_array($aadiId, $overviewChildIds, true), $actRes['raw']);

    // ------------------------------------------------------------------
    // 8. Profile Update & Privilege Escalation Prevention
    // ------------------------------------------------------------------
    $profUpd = httpRequest('POST', "{$baseUrl}/update_profile.php", [
        'id' => $aadiGuardianId, // spoof attempt must be ignored
        'role' => 'guardian',     // privilege escalation must be ignored
        'school' => 'Northbridge Phase3 Test',
        'grade' => 'Class 9',
        'status' => 'Studying math',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $updUser = $profUpd['json']['data']['user'] ?? [];
    assertCase(
        'P3.29 update_profile.php updates allowed fields only and ignores spoofed id/role',
        $profUpd['status'] === 200
            && ($updUser['id'] ?? '') === $aadiId
            && ($updUser['role'] ?? '') === 'child'
            && ($updUser['school'] ?? '') === 'Northbridge Phase3 Test'
            && ($updUser['grade'] ?? '') === 'Class 9'
            && ($updUser['status'] ?? '') === 'Studying math',
        $profUpd['raw']
    );

} finally {
    try {
        if ($aadiOriginalProfile) {
            $restoreStmt = $pdo->prepare("UPDATE users SET school = ?, grade = ?, status = ? WHERE id = ?");
            $restoreStmt->execute([
                $aadiOriginalProfile['school'],
                $aadiOriginalProfile['grade'],
                $aadiOriginalProfile['status'],
                $aadiOriginalProfile['id'],
            ]);
        }

        $pdo->exec("DELETE FROM screen_time_daily_summaries WHERE daily_limit_minutes = 210 AND curfew_time = '20:30:00'");
        $pdo->exec("DELETE FROM notifications WHERE created_at >= " . $pdo->quote($testStart) . " OR reference_id = 'rep_5e43aa491e3b232f'");
        $pdo->exec("DELETE FROM audit_logs WHERE created_at >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM reports WHERE id = 'rep_5e43aa491e3b232f'");
        $pdo->exec("DELETE FROM safety_events WHERE id = 'ev_5379f4436198926c'");

        foreach ($createdFileIds as $fid) {
            $pdo->prepare('DELETE FROM file_access_permissions WHERE file_id = ?')->execute([$fid]);
            $pdo->prepare('DELETE FROM file_metadata WHERE id = ?')->execute([$fid]);
        }
        foreach ($createdSosIds as $sid) {
            $pdo->prepare('DELETE FROM sos_requests WHERE id = ?')->execute([$sid]);
        }
        foreach ($createdEmergencyContactIds as $ecid) {
            $pdo->prepare('DELETE FROM emergency_contacts WHERE id = ?')->execute([$ecid]);
        }
        foreach ($createdBlockIds as $bid) {
            $pdo->prepare('DELETE FROM user_blocks WHERE id = ?')->execute([$bid]);
        }
        foreach ($createdFriendRequestIds as $rid) {
            $pdo->prepare('DELETE FROM friend_requests WHERE id = ?')->execute([$rid]);
        }
        foreach ($createdReportIds as $repId) {
            $pdo->prepare('DELETE FROM reports WHERE id = ?')->execute([$repId]);
        }
        foreach ($createdEventIds as $evId) {
            $pdo->prepare('DELETE FROM safety_events WHERE id = ?')->execute([$evId]);
        }
        foreach ($createdSessionIds as $sessId) {
            $pdo->prepare('DELETE FROM user_sessions WHERE id = ?')->execute([$sessId]);
        }
    } catch (Throwable $cleanupErr) {
        fwrite(STDERR, "Cleanup warning: {$cleanupErr->getMessage()}\n");
    }
}

echo "\n-----------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "-----------------------------------------\n";

exit($failed > 0 ? 1 : 0);
