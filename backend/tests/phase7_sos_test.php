<?php
// backend/tests/phase7_sos_test.php
// Automated Phase 7 Emergency SOS, Contact Management & Notification Provider Test Suite.
// Usage:
//   1. Start PHP backend server: php -S 127.0.0.1:8000 -t backend
//   2. Run suite: php backend/tests/phase7_sos_test.php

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

echo "=================================================\n";
echo "SafeSphere Phase 7 SOS & Emergency Contact Tests\n";
echo "Target: {$baseUrl}\n";
echo "=================================================\n\n";

$testStart = date('Y-m-d H:i:s', time() - 2);

try {
    $p1 = loginAs('guardian', 'parent1', 'Parent1@123');
    $p2 = loginAs('guardian', 'parent2', 'Parent2@123');
    $aadi = loginAs('child', 'aadi', 'Aadi@123');
    $shardul = loginAs('child', 'shardul', 'Shardul@123');

    $p1Token = $p1['token'];
    $p2Token = $p2['token'];
    $aadiToken = $aadi['token'];
    $shardulToken = $shardul['token'];

    $aadiId = (string)$aadi['user']['id'];

    // ------------------------------------------------------------------
    // 1. Auth & Role Checks on Phase 7 Endpoints
    // ------------------------------------------------------------------
    assertStatusCode('P7.1 Unauthenticated update_emergency_contact.php rejected (401)', httpRequest('POST', "{$baseUrl}/update_emergency_contact.php", ['id' => 'ec_123', 'name' => 'X']), 401);
    assertStatusCode('P7.2 Unauthenticated acknowledge_sos.php rejected (401)', httpRequest('POST', "{$baseUrl}/acknowledge_sos.php", ['sosId' => 'sos_123']), 401);
    assertStatusCode('P7.3 Unauthenticated retry_sos_dispatch.php rejected (401)', httpRequest('POST', "{$baseUrl}/retry_sos_dispatch.php", ['sosId' => 'sos_123']), 401);
    assertStatusCode('P7.4 Unauthenticated get_sos_history.php rejected (401)', httpRequest('GET', "{$baseUrl}/get_sos_history.php"), 401);

    assertStatusCode('P7.5 Child blocked from update_emergency_contact.php (403 FORBIDDEN_ROLE)', httpRequest('POST', "{$baseUrl}/update_emergency_contact.php", ['id' => 'ec_123', 'name' => 'X'], ["Authorization: Bearer {$aadiToken}"]), 403, 'FORBIDDEN_ROLE');
    assertStatusCode('P7.6 Child blocked from acknowledge_sos.php (403 FORBIDDEN_ROLE)', httpRequest('POST', "{$baseUrl}/acknowledge_sos.php", ['sosId' => 'sos_123'], ["Authorization: Bearer {$aadiToken}"]), 403, 'FORBIDDEN_ROLE');
    assertStatusCode('P7.7 Child blocked from get_sos_history.php (403 FORBIDDEN_ROLE)', httpRequest('GET', "{$baseUrl}/get_sos_history.php", null, ["Authorization: Bearer {$aadiToken}"]), 403, 'FORBIDDEN_ROLE');

    // ------------------------------------------------------------------
    // 2. Emergency Contacts Management (Add, Edit, Priority, Verify, Remove)
    // ------------------------------------------------------------------
    assertStatusCode(
        'P7.8 Invalid short phone number rejected on add_emergency_contact.php (400)',
        httpRequest('POST', "{$baseUrl}/add_emergency_contact.php", [
            'name' => 'Invalid Phone',
            'relation' => 'Aunt',
            'phone' => '123',
        ], ["Authorization: Bearer {$p1Token}"]),
        400,
        'VALIDATION_ERROR'
    );

    $ec1 = httpRequest('POST', "{$baseUrl}/add_emergency_contact.php", [
        'name' => 'Uncle Rohan',
        'relation' => 'Uncle',
        'phone' => '+91 98222 11100',
        'email' => 'rohan@example.org',
        'priorityOrder' => 1,
        'notifyOnSos' => true,
        'preferredChannel' => 'sms',
        'childId' => $aadiId,
    ], ["Authorization: Bearer {$p1Token}"]);
    $ec1Id = (string)($ec1['json']['data']['contact']['id'] ?? '');
    assertCase(
        'P7.9 Guardian adds verified emergency contact with channel & priority (201)',
        $ec1['status'] === 201 && $ec1Id !== '' && (($ec1['json']['data']['contact']['preferredChannel'] ?? '') === 'sms') && (($ec1['json']['data']['contact']['verificationStatus'] ?? '') === 'verified'),
        $ec1['raw']
    );

    $ec2 = httpRequest('POST', "{$baseUrl}/add_emergency_contact.php", [
        'name' => 'Neighbor Kavita',
        'relation' => 'Neighbor',
        'phone' => '+91 98333 22211',
        'priorityOrder' => 2,
        'notifyOnSos' => false,
        'preferredChannel' => 'push',
    ], ["Authorization: Bearer {$p1Token}"]);
    $ec2Id = (string)($ec2['json']['data']['contact']['id'] ?? '');
    assertStatusCode('P7.10 Guardian adds secondary contact with notifyOnSos=false (201)', $ec2, 201);

    assertStatusCode(
        'P7.11 Unrelated guardian cannot edit parent1 emergency contact (403 FORBIDDEN_RESOURCE_OWNER)',
        httpRequest('POST', "{$baseUrl}/update_emergency_contact.php", [
            'id' => $ec1Id,
            'name' => 'Tampered',
        ], ["Authorization: Bearer {$p2Token}"]),
        403,
        'FORBIDDEN_RESOURCE_OWNER'
    );

    $ecUpd = httpRequest('POST', "{$baseUrl}/update_emergency_contact.php", [
        'id' => $ec1Id,
        'name' => 'Uncle Rohan Updated',
        'preferredChannel' => 'email',
        'priorityOrder' => 1,
        'notifyOnSos' => true,
    ], ["Authorization: Bearer {$p1Token}"]);
    assertCase(
        'P7.12 Guardian edits contact name & preferred channel cleanly (200)',
        $ecUpd['status'] === 200 && (($ecUpd['json']['data']['contact']['name'] ?? '') === 'Uncle Rohan Updated') && (($ecUpd['json']['data']['contact']['preferredChannel'] ?? '') === 'email'),
        $ecUpd['raw']
    );

    // ------------------------------------------------------------------
    // 3. Failed Notification Delivery & Retry Recovery
    // ------------------------------------------------------------------
    $failedSos = httpRequest('POST', "{$baseUrl}/trigger_sos.php", [
        'clientRequestId' => 'sos_fail_test_1',
        'simulateDeliveryFailure' => true,
    ], ["Authorization: Bearer {$aadiToken}"]);
    $failedSosId = (string)($failedSos['json']['data']['sosId'] ?? '');
    assertCase(
        'P7.13 Simulated total dispatch failure records status=failed & locationShared=false by default',
        $failedSos['status'] === 201
            && (($failedSos['json']['data']['status'] ?? '') === 'failed')
            && (($failedSos['json']['data']['locationShared'] ?? true) === false)
            && (($failedSos['json']['data']['sos']['deliverySummary']['failedCount'] ?? 0) >= 2),
        $failedSos['raw']
    );

    assertStatusCode(
        'P7.14 Unrelated guardian blocked from retrying Aadi SOS dispatch (403 FORBIDDEN_CHILD_ACCESS)',
        httpRequest('POST', "{$baseUrl}/retry_sos_dispatch.php", ['sosId' => $failedSosId], ["Authorization: Bearer {$p2Token}"]),
        403,
        'FORBIDDEN_CHILD_ACCESS'
    );

    $retryRes = httpRequest('POST', "{$baseUrl}/retry_sos_dispatch.php", [
        'sosId' => $failedSosId,
        'simulateDeliveryFailure' => false,
    ], ["Authorization: Bearer {$p1Token}"]);
    assertCase(
        'P7.15 Retry dispatch recovers failed logs and transitions SOS to status=dispatched',
        $retryRes['status'] === 200
            && (($retryRes['json']['data']['status'] ?? '') === 'dispatched')
            && ((int)($retryRes['json']['data']['sos']['dispatchAttempts'] ?? 0) >= 2),
        $retryRes['raw']
    );

    // Resolve this retried SOS before testing fresh duplicate/ack workflow
    httpRequest('POST', "{$baseUrl}/resolve_sos.php", ['sosId' => $failedSosId], ["Authorization: Bearer {$p1Token}"]);

    // ------------------------------------------------------------------
    // 4. SOS Trigger, Idempotency, Simulated vs Live Flags & History
    // ------------------------------------------------------------------
    $clientReqId = 'sos_idemp_' . bin2hex(random_bytes(4));
    $sos1 = httpRequest('POST', "{$baseUrl}/trigger_sos.php", [
        'clientRequestId' => $clientReqId,
        'locationShared' => false,
        'note' => 'Phase7 live workflow check',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $sos1Id = (string)($sos1['json']['data']['sosId'] ?? '');
    $logs1 = $sos1['json']['data']['sos']['dispatchLogs'] ?? [];

    $hasLiveInApp = false;
    $hasSimulatedExternal = false;
    $excludedKavita = true;
    foreach ($logs1 as $l) {
        if (($l['channel'] ?? '') === 'in_app' && ($l['status'] ?? '') === 'sent' && ($l['isSimulated'] ?? true) === false) {
            $hasLiveInApp = true;
        }
        if (in_array($l['channel'] ?? '', ['sms', 'email', 'push'], true) && ($l['status'] ?? '') === 'simulated' && ($l['isSimulated'] ?? false) === true) {
            $hasSimulatedExternal = true;
        }
        if (($l['recipientId'] ?? '') === $ec2Id) {
            $excludedKavita = false;
        }
    }

    assertCase(
        'P7.16 SOS dispatch logs distinguish live in_app (sent) vs mock external (simulated) & respect notifyOnSos=false',
        $sos1['status'] === 201 && $sos1Id !== '' && $hasLiveInApp && $hasSimulatedExternal && $excludedKavita,
        $sos1['raw']
    );

    // Duplicate clientRequestId AND active SOS dedup
    $sosDup = httpRequest('POST', "{$baseUrl}/trigger_sos.php", [
        'clientRequestId' => $clientReqId,
    ], ["Authorization: Bearer {$aadiToken}"]);
    $sosDup2 = httpRequest('POST', "{$baseUrl}/trigger_sos.php", [
        'clientRequestId' => 'another_key_' . bin2hex(random_bytes(3)),
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P7.17 Duplicate SOS requests return duplicate=true pointing to same sosId cleanly',
        $sosDup['status'] === 200
            && ($sosDup['json']['data']['duplicate'] ?? false) === true
            && ($sosDup['json']['data']['sosId'] ?? '') === $sos1Id
            && $sosDup2['status'] === 200
            && ($sosDup2['json']['data']['duplicate'] ?? false) === true
            && ($sosDup2['json']['data']['sosId'] ?? '') === $sos1Id,
        $sosDup['raw']
    );

    // Unrelated guardian isolation on acknowledge & history
    assertStatusCode(
        'P7.18 Unrelated guardian blocked from acknowledging Aadi SOS (403 FORBIDDEN_CHILD_ACCESS)',
        httpRequest('POST', "{$baseUrl}/acknowledge_sos.php", ['sosId' => $sos1Id], ["Authorization: Bearer {$p2Token}"]),
        403,
        'FORBIDDEN_CHILD_ACCESS'
    );

    $p2History = httpRequest('GET', "{$baseUrl}/get_sos_history.php", null, ["Authorization: Bearer {$p2Token}"]);
    $p2SosIds = array_column($p2History['json']['data']['history'] ?? [], 'id');
    assertCase('P7.19 Unrelated guardian SOS history excludes Aadi SOS', $p2History['status'] === 200 && !in_array($sos1Id, $p2SosIds, true), $p2History['raw']);

    // Guardian acknowledges SOS -> child sees status=acknowledged & receives notification
    $ackRes = httpRequest('POST', "{$baseUrl}/acknowledge_sos.php", ['sosId' => $sos1Id], ["Authorization: Bearer {$p1Token}"]);
    $aadiSosStatus = httpRequest('GET', "{$baseUrl}/get_sos_status.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $aadiNotifs = httpRequest('GET', "{$baseUrl}/get_notifications.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $foundAckNotif = false;
    foreach ($aadiNotifs['json']['data']['notifications'] ?? [] as $n) {
        if (stripos((string)($n['title'] ?? ''), 'acknowledged your SOS') !== false) {
            $foundAckNotif = true;
        }
    }
    assertCase(
        'P7.20 Guardian acknowledgement updates status=acknowledged, records timestamp, & notifies child',
        $ackRes['status'] === 200
            && (($ackRes['json']['data']['status'] ?? '') === 'acknowledged')
            && (($aadiSosStatus['json']['data']['sos']['status'] ?? '') === 'acknowledged')
            && $foundAckNotif,
        json_encode(['ack' => $ackRes['json'], 'status' => $aadiSosStatus['json'], 'notif' => $foundAckNotif])
    );

    // Guardian history contains active & past SOS
    $p1History = httpRequest('GET', "{$baseUrl}/get_sos_history.php", null, ["Authorization: Bearer {$p1Token}"]);
    $p1SosIds = array_column($p1History['json']['data']['history'] ?? [], 'id');
    assertCase('P7.21 Linked guardian SOS history lists active & resolved SOS records cleanly', $p1History['status'] === 200 && in_array($sos1Id, $p1SosIds, true) && in_array($failedSosId, $p1SosIds, true), $p1History['raw']);

    // Guardian resolves SOS
    $resRes = httpRequest('POST', "{$baseUrl}/resolve_sos.php", ['sosId' => $sos1Id], ["Authorization: Bearer {$p1Token}"]);
    $aadiSosAfter = httpRequest('GET', "{$baseUrl}/get_sos_status.php", null, ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P7.22 Linked guardian resolves SOS -> active=false cleanly',
        $resRes['status'] === 200
            && (($resRes['json']['data']['status'] ?? '') === 'resolved')
            && (($aadiSosAfter['json']['data']['active'] ?? true) === false),
        $resRes['raw']
    );

    // Child can trigger and cancel own SOS cleanly
    $shardulSos = httpRequest('POST', "{$baseUrl}/trigger_sos.php", ['clientRequestId' => 'sh_cancel_1'], ["Authorization: Bearer {$shardulToken}"]);
    $shardulSosId = (string)($shardulSos['json']['data']['sosId'] ?? '');
    $shardulCancel = httpRequest('POST', "{$baseUrl}/resolve_sos.php", ['sosId' => $shardulSosId], ["Authorization: Bearer {$shardulToken}"]);
    assertCase(
        'P7.23 Child can cancel own open SOS cleanly (status=cancelled)',
        $shardulSos['status'] === 201 && $shardulCancel['status'] === 200 && (($shardulCancel['json']['data']['status'] ?? '') === 'cancelled'),
        $shardulCancel['raw']
    );

    // Delete contacts cleanup test
    assertStatusCode('P7.24 Guardian deletes emergency contact cleanly (200)', httpRequest('POST', "{$baseUrl}/delete_emergency_contact.php", ['id' => $ec1Id], ["Authorization: Bearer {$p1Token}"]), 200);

} finally {
    try {
        $pdo->exec("DELETE FROM `sos_dispatch_logs` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `sos_requests` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `emergency_contacts` WHERE `created_at` >= " . $pdo->quote($testStart));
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

echo "\n-------------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "-------------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
