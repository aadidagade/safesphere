<?php
// backend/tests/phase4_friendship_test.php
// Exhaustive Phase 4 Friendship Lifecycle, Policy Gate, Authorization & Transition Test Suite.
// Usage:
//   1. Start PHP backend server: php -S 127.0.0.1:8000 -t backend
//   2. Run suite: php backend/tests/phase4_friendship_test.php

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
$createdRequestIds = [];
$createdBlockIds = [];
$createdRestrictionIds = [];
$createdEventIds = [];
$createdMessageIds = [];
$originalChildPolicies = [];

function httpRequest(
    string $method,
    string $url,
    $body = null,
    array $headers = []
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

function countCanonicalFriendship(PDO $pdo, string $userA, string $userB): int {
    $low = strcmp($userA, $userB) < 0 ? $userA : $userB;
    $high = strcmp($userA, $userB) < 0 ? $userB : $userA;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `friends` WHERE `user_low_id` = ? AND `user_high_id` = ? AND `status` = 'active'");
    $stmt->execute([$low, $high]);
    return (int)$stmt->fetchColumn();
}

echo "=================================================\n";
echo "SafeSphere Phase 4 Friendship Lifecycle Tests\n";
echo "Target: {$baseUrl}\n";
echo "=================================================\n\n";

$testStart = (string)$pdo->query('SELECT NOW()')->fetchColumn();

try {
    $health = httpRequest('GET', "{$baseUrl}/health.php");
    if ($health['status'] === 0) {
        fwrite(STDERR, "ERROR: Cannot reach {$baseUrl}/health.php. Start server first.\n");
        exit(2);
    }

    // Snapshot original approval policy flags for all child accounts
    $cRows = $pdo->query("SELECT id, username, guardian_id, require_guardian_friend_approval FROM users WHERE role = 'child'")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cRows as $cr) {
        $originalChildPolicies[$cr['id']] = (int)$cr['require_guardian_friend_approval'];
    }

    $p1Login = trackLogin('guardian', 'parent1', 'Parent1@123');
    $p2Login = trackLogin('guardian', 'parent2', 'Parent2@123');
    $aadiLogin = trackLogin('child', 'aadi', 'Aadi@123');
    $deeprajLogin = trackLogin('child', 'deepraj', 'Deepraj@123');
    $shardulLogin = trackLogin('child', 'shardul', 'Shardul@123');

    $p1Token = (string)($p1Login['json']['data']['token'] ?? '');
    $p2Token = (string)($p2Login['json']['data']['token'] ?? '');
    $aadiToken = (string)($aadiLogin['json']['data']['token'] ?? '');
    $deeprajToken = (string)($deeprajLogin['json']['data']['token'] ?? '');
    $shardulToken = (string)($shardulLogin['json']['data']['token'] ?? '');

    $p1Id = (string)($p1Login['json']['data']['user']['id'] ?? '');
    $p2Id = (string)($p2Login['json']['data']['user']['id'] ?? '');
    $aadiId = (string)($aadiLogin['json']['data']['user']['id'] ?? '');
    $deeprajId = (string)($deeprajLogin['json']['data']['user']['id'] ?? '');
    $shardulId = (string)($shardulLogin['json']['data']['user']['id'] ?? '');

    // Identify guardians dynamically per child
    $guardianTokenById = [$p1Id => $p1Token, $p2Id => $p2Token];
    $guardianByChild = [];
    foreach ($cRows as $cr) {
        $gid = (string)($cr['guardian_id'] ?? '');
        $guardianByChild[$cr['id']] = [
            'guardianId' => $gid,
            'guardianToken' => $guardianTokenById[$gid] ?? '',
            'unrelatedToken' => ($gid === $p1Id) ? $p2Token : $p1Token,
        ];
    }

    $deeprajGuardianToken = $guardianByChild[$deeprajId]['guardianToken'];
    $deeprajUnrelatedToken = $guardianByChild[$deeprajId]['unrelatedToken'];
    $shardulGuardianToken = $guardianByChild[$shardulId]['guardianToken'];

    // Ensure clean slate between seed children
    $pdo->exec("DELETE FROM `friends`");
    $pdo->exec("DELETE FROM `friend_requests`");

    // ------------------------------------------------------------------
    // 1. Auth & Validation & Rejection Guards
    // ------------------------------------------------------------------
    assertStatusCode(
        'P4.1 cancel_friend_request.php rejects missing auth (401)',
        httpRequest('POST', "{$baseUrl}/cancel_friend_request.php", ['requestId' => 'req_dummy']),
        401
    );
    assertStatusCode(
        'P4.2 remove_friend.php rejects missing auth (401)',
        httpRequest('POST', "{$baseUrl}/remove_friend.php", ['friendId' => $deeprajId]),
        401
    );
    assertStatusCode(
        'P4.3 update_child_friend_policy.php blocks child role (403)',
        httpRequest('POST', "{$baseUrl}/update_child_friend_policy.php", ['childId' => $aadiId, 'requireGuardianFriendApproval' => false], ["Authorization: Bearer {$aadiToken}"]),
        403
    );
    assertStatusCode(
        'P4.4 Self-friend request rejected (400 SELF_REQUEST)',
        httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $aadiId], ["Authorization: Bearer {$aadiToken}"]),
        400,
        'SELF_REQUEST'
    );
    assertStatusCode(
        'P4.5 Nonexistent user friend request rejected (404 RECEIVER_NOT_FOUND)',
        httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => 'usr_does_not_exist'], ["Authorization: Bearer {$aadiToken}"]),
        404,
        'RECEIVER_NOT_FOUND'
    );
    assertStatusCode(
        'P4.6 Guardian user friend request rejected (404 RECEIVER_NOT_FOUND)',
        httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $p1Id], ["Authorization: Bearer {$aadiToken}"]),
        404,
        'RECEIVER_NOT_FOUND'
    );

    // ------------------------------------------------------------------
    // 2. Lifecycle Path A: Guardian Approval REQUIRED (Child decides FIRST!)
    // ------------------------------------------------------------------
    // Explicitly enforce requireGuardianFriendApproval = true for Deepraj
    $polReqTrue = httpRequest('POST', "{$baseUrl}/update_child_friend_policy.php", [
        'childId' => $deeprajId,
        'requireGuardianFriendApproval' => true,
    ], ["Authorization: Bearer {$deeprajGuardianToken}"]);
    assertCase('P4.7 Guardian sets requireGuardianFriendApproval=true on Deepraj', $polReqTrue['status'] === 200, $polReqTrue['raw']);

    // Step 1: Child A (aadi) sends to Child B (deepraj)
    $send1 = httpRequest('POST', "{$baseUrl}/send_friend_request.php", [
        'receiverId' => $deeprajId,
        'note' => 'Let us collaborate on Science!',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $req1Id = (string)($send1['json']['data']['request']['id'] ?? '');
    if ($req1Id !== '') $createdRequestIds[] = $req1Id;
    assertCase(
        'P4.8 Child A sends request -> initial status is pending_child',
        $send1['status'] === 201 && ($send1['json']['data']['request']['status'] ?? '') === 'pending_child',
        $send1['raw']
    );

    // Step 2: Duplicate outgoing and reverse active requests blocked
    $dupFwd = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    assertStatusCode('P4.9 Duplicate forward request rejected (409 REQUEST_EXISTS)', $dupFwd, 409, 'REQUEST_EXISTS');

    $dupRev = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $aadiId], ["Authorization: Bearer {$deeprajToken}"]);
    assertStatusCode('P4.10 Duplicate reverse request rejected (409 REQUEST_EXISTS)', $dupRev, 409, 'REQUEST_EXISTS');

    // Step 3: Child B sees request in incoming; Child A sees in outgoing; Guardian sees ONLY in childPending (NOT parentPending)
    $deeprajList = httpRequest('GET', "{$baseUrl}/get_friend_requests.php", null, ["Authorization: Bearer {$deeprajToken}"]);
    $aadiList = httpRequest('GET', "{$baseUrl}/get_friend_requests.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $guardList = httpRequest('GET', "{$baseUrl}/get_friend_requests.php?child_id=" . urlencode($deeprajId), null, ["Authorization: Bearer {$deeprajGuardianToken}"]);

    assertCase(
        'P4.11 Child B sees incoming request while Guardian parentPending remains empty until child decides',
        in_array($req1Id, array_column($deeprajList['json']['data']['incoming'] ?? [], 'id'), true)
            && in_array($req1Id, array_column($aadiList['json']['data']['sent'] ?? [], 'id'), true)
            && !in_array($req1Id, array_column($guardList['json']['data']['parentPending'] ?? [], 'id'), true)
            && in_array($req1Id, array_column($guardList['json']['data']['childPending'] ?? [], 'id'), true),
        json_encode(['deepraj' => $deeprajList['json'], 'guard' => $guardList['json']])
    );

    // Step 4: Guardian CANNOT approve OR reject before child decides
    $prematureApprove = httpRequest('POST', "{$baseUrl}/approve_friend_request_parent.php", ['requestId' => $req1Id], ["Authorization: Bearer {$deeprajGuardianToken}"]);
    assertStatusCode('P4.12 Guardian cannot approve before child decides (409 CHILD_DECISION_REQUIRED)', $prematureApprove, 409, 'CHILD_DECISION_REQUIRED');

    $prematureReject = httpRequest('POST', "{$baseUrl}/reject_friend_request_parent.php", ['requestId' => $req1Id], ["Authorization: Bearer {$deeprajGuardianToken}"]);
    assertStatusCode('P4.13 Guardian cannot reject before child decides (409 CHILD_DECISION_REQUIRED)', $prematureReject, 409, 'CHILD_DECISION_REQUIRED');

    // Step 5: Child A cannot accept on Child B's behalf
    $wrongAccept = httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $req1Id], ["Authorization: Bearer {$aadiToken}"]);
    assertStatusCode('P4.14 Sender cannot accept own friend request (403 FORBIDDEN_RESOURCE_OWNER)', $wrongAccept, 403, 'FORBIDDEN_RESOURCE_OWNER');

    // Step 6: Child B accepts -> policy requires guardian -> enters accepted_pending_guardian (no friendship yet)
    $accept1 = httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $req1Id], ["Authorization: Bearer {$deeprajToken}"]);
    $guardListAfterAccept = httpRequest('GET', "{$baseUrl}/get_friend_requests.php?child_id=" . urlencode($deeprajId), null, ["Authorization: Bearer {$deeprajGuardianToken}"]);
    assertCase(
        'P4.15 Child B accepts under required policy -> status accepted_pending_guardian & zero friendship rows yet',
        $accept1['status'] === 200
            && ($accept1['json']['data']['status'] ?? '') === 'accepted_pending_guardian'
            && ($accept1['json']['data']['requiresGuardianApproval'] ?? false) === true
            && countCanonicalFriendship($pdo, $aadiId, $deeprajId) === 0
            && in_array($req1Id, array_column($guardListAfterAccept['json']['data']['parentPending'] ?? [], 'id'), true),
        $accept1['raw']
    );

    // Re-accepting while pending guardian blocked
    $reAccept = httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $req1Id], ["Authorization: Bearer {$deeprajToken}"]);
    assertStatusCode('P4.16 Double child accept rejected (409 ALREADY_AWAITING_GUARDIAN)', $reAccept, 409, 'ALREADY_AWAITING_GUARDIAN');

    // Unrelated guardian cannot approve
    $unrelApprove = httpRequest('POST', "{$baseUrl}/approve_friend_request_parent.php", ['requestId' => $req1Id], ["Authorization: Bearer {$deeprajUnrelatedToken}"]);
    assertStatusCode('P4.17 Unrelated guardian approve blocked (403 FORBIDDEN_CHILD_ACCESS)', $unrelApprove, 403, 'FORBIDDEN_CHILD_ACCESS');

    // Step 7: Deepraj's guardian approves -> status becomes accepted & single canonical friendship activates
    $guardApprove = httpRequest('POST', "{$baseUrl}/approve_friend_request_parent.php", ['requestId' => $req1Id], ["Authorization: Bearer {$deeprajGuardianToken}"]);
    assertCase(
        'P4.18 Linked guardian approves -> friendship becomes active cleanly (canonical row count = 1)',
        $guardApprove['status'] === 200
            && ($guardApprove['json']['data']['status'] ?? '') === 'accepted'
            && countCanonicalFriendship($pdo, $aadiId, $deeprajId) === 1,
        $guardApprove['raw']
    );

    // Already friends guard
    $alreadyFr = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    assertStatusCode('P4.19 Request when already active friends rejected (409 ALREADY_FRIENDS)', $alreadyFr, 409, 'ALREADY_FRIENDS');

    // ------------------------------------------------------------------
    // 3. Remove Friend + Re-Request Cleanliness
    // ------------------------------------------------------------------
    $remFriend = httpRequest('POST', "{$baseUrl}/remove_friend.php", ['friendId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    $aadiFriendsAfterRem = httpRequest('GET', "{$baseUrl}/get_friends.php", null, ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P4.20 Child removes active friend -> canonical friendship row removed cleanly',
        $remFriend['status'] === 200
            && countCanonicalFriendship($pdo, $aadiId, $deeprajId) === 0
            && !in_array($deeprajId, array_column($aadiFriendsAfterRem['json']['data']['friends'] ?? [], 'id'), true),
        $remFriend['raw']
    );

    // ------------------------------------------------------------------
    // 4. Lifecycle Path B: Child Declines -> Guardian CANNOT Approve!
    // ------------------------------------------------------------------
    $send2 = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    $req2Id = (string)($send2['json']['data']['request']['id'] ?? '');
    if ($req2Id !== '') $createdRequestIds[] = $req2Id;

    $dec2 = httpRequest('POST', "{$baseUrl}/decline_friend_request.php", ['requestId' => $req2Id], ["Authorization: Bearer {$deeprajToken}"]);
    assertCase(
        'P4.21 Child declines incoming request -> status becomes declined, zero friendship',
        $dec2['status'] === 200
            && ($dec2['json']['data']['status'] ?? '') === 'declined'
            && countCanonicalFriendship($pdo, $aadiId, $deeprajId) === 0,
        $dec2['raw']
    );

    // CRITICAL: Guardian CANNOT approve a declined request!
    $approveDeclined = httpRequest('POST', "{$baseUrl}/approve_friend_request_parent.php", ['requestId' => $req2Id], ["Authorization: Bearer {$deeprajGuardianToken}"]);
    assertCase(
        'P4.22 Guardian CANNOT approve a request declined by child (409 INVALID_STATUS_TRANSITION)',
        $approveDeclined['status'] === 409
            && ($approveDeclined['json']['code'] ?? '') === 'INVALID_STATUS_TRANSITION'
            && countCanonicalFriendship($pdo, $aadiId, $deeprajId) === 0,
        $approveDeclined['raw']
    );

    $acceptDeclined = httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $req2Id], ["Authorization: Bearer {$deeprajToken}"]);
    assertStatusCode('P4.23 Child cannot accept previously declined request (409 INVALID_STATUS_TRANSITION)', $acceptDeclined, 409, 'INVALID_STATUS_TRANSITION');

    // Declined list contains req2
    $deeprajAfterDec = httpRequest('GET', "{$baseUrl}/get_friend_requests.php", null, ["Authorization: Bearer {$deeprajToken}"]);
    assertCase(
        'P4.24 Declined request appears in declined list',
        in_array($req2Id, array_column($deeprajAfterDec['json']['data']['declined'] ?? [], 'id'), true)
    );

    // ------------------------------------------------------------------
    // 5. Lifecycle Path C: Child Accepts -> Guardian Rejects -> Recorded & Blocked
    // ------------------------------------------------------------------
    $send3 = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    $req3Id = (string)($send3['json']['data']['request']['id'] ?? '');
    if ($req3Id !== '') $createdRequestIds[] = $req3Id;

    httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $req3Id], ["Authorization: Bearer {$deeprajToken}"]);
    $guardRej3 = httpRequest('POST', "{$baseUrl}/reject_friend_request_parent.php", ['requestId' => $req3Id], ["Authorization: Bearer {$deeprajGuardianToken}"]);

    $dbReq3Stmt = $pdo->prepare("SELECT status, guardian_reviewer_id, guardian_responded_at FROM friend_requests WHERE id = ? LIMIT 1");
    $dbReq3Stmt->execute([$req3Id]);
    $dbReq3 = $dbReq3Stmt->fetch(PDO::FETCH_ASSOC);

    assertCase(
        'P4.25 Guardian rejects child-accepted request -> rejected_by_parent recorded & no friendship created',
        $guardRej3['status'] === 200
            && ($dbReq3['status'] ?? '') === 'rejected_by_parent'
            && !empty($dbReq3['guardian_reviewer_id'])
            && !empty($dbReq3['guardian_responded_at'])
            && countCanonicalFriendship($pdo, $aadiId, $deeprajId) === 0,
        json_encode(['res' => $guardRej3['json'], 'db' => $dbReq3])
    );

    $approveRejected = httpRequest('POST', "{$baseUrl}/approve_friend_request_parent.php", ['requestId' => $req3Id], ["Authorization: Bearer {$deeprajGuardianToken}"]);
    assertStatusCode('P4.26 Rejected request cannot later be approved (409 INVALID_STATUS_TRANSITION)', $approveRejected, 409, 'INVALID_STATUS_TRANSITION');

    // ------------------------------------------------------------------
    // 6. Lifecycle Path D: Guardian Approval NOT Required (Immediate Activation)
    // ------------------------------------------------------------------
    $polReqFalse = httpRequest('POST', "{$baseUrl}/update_child_friend_policy.php", [
        'childId' => $shardulId,
        'requireGuardianFriendApproval' => false,
    ], ["Authorization: Bearer {$shardulGuardianToken}"]);
    assertCase('P4.27 Guardian disables required friend approval for Shardul (policy = false)', $polReqFalse['status'] === 200 && ($polReqFalse['json']['data']['requireGuardianFriendApproval'] ?? true) === false, $polReqFalse['raw']);

    $send4 = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $shardulId], ["Authorization: Bearer {$aadiToken}"]);
    $req4Id = (string)($send4['json']['data']['request']['id'] ?? '');
    if ($req4Id !== '') $createdRequestIds[] = $req4Id;

    $accept4 = httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $req4Id], ["Authorization: Bearer {$shardulToken}"]);
    $chat4 = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'receiverId' => $shardulId,
        'text' => 'Phase4 direct-policy chat verify',
    ], ["Authorization: Bearer {$aadiToken}"]);
    if (!empty($chat4['json']['data']['msgId'])) {
        $createdMessageIds[] = $chat4['json']['data']['msgId'];
    }

    assertCase(
        'P4.28 With guardian approval disabled, child accept activates friendship immediately and allows chat',
        $accept4['status'] === 200
            && ($accept4['json']['data']['status'] ?? '') === 'accepted'
            && ($accept4['json']['data']['requiresGuardianApproval'] ?? true) === false
            && countCanonicalFriendship($pdo, $aadiId, $shardulId) === 1
            && $chat4['status'] === 201,
        json_encode(['accept4' => $accept4['json'], 'chat4' => $chat4['json']])
    );

    // Guardian can remove child's friend too cleanly
    $guardRem4 = httpRequest('POST', "{$baseUrl}/remove_friend.php", ['friendId' => $aadiId, 'childId' => $shardulId], ["Authorization: Bearer {$shardulGuardianToken}"]);
    assertCase(
        'P4.29 Linked guardian removes friend cleanly via remove_friend.php',
        $guardRem4['status'] === 200 && countCanonicalFriendship($pdo, $aadiId, $shardulId) === 0,
        $guardRem4['raw']
    );

    // ------------------------------------------------------------------
    // 7. Cancel Outgoing Request + Blocked / Restricted Peer Prevention
    // ------------------------------------------------------------------
    $send5 = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $shardulId], ["Authorization: Bearer {$aadiToken}"]);
    $req5Id = (string)($send5['json']['data']['request']['id'] ?? '');
    if ($req5Id !== '') $createdRequestIds[] = $req5Id;

    $wrongCancel = httpRequest('POST', "{$baseUrl}/cancel_friend_request.php", ['requestId' => $req5Id], ["Authorization: Bearer {$shardulToken}"]);
    assertStatusCode('P4.30 Receiver cannot cancel sender outgoing request (403 FORBIDDEN_RESOURCE_OWNER)', $wrongCancel, 403, 'FORBIDDEN_RESOURCE_OWNER');

    $cancel5 = httpRequest('POST', "{$baseUrl}/cancel_friend_request.php", ['requestId' => $req5Id], ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P4.31 Sender cancels outgoing request cleanly (status = cancelled)',
        $cancel5['status'] === 200 && ($cancel5['json']['data']['status'] ?? '') === 'cancelled',
        $cancel5['raw']
    );

    $acceptCancelled = httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $req5Id], ["Authorization: Bearer {$shardulToken}"]);
    assertStatusCode('P4.32 Receiver cannot accept cancelled request (409 INVALID_STATUS_TRANSITION)', $acceptCancelled, 409, 'INVALID_STATUS_TRANSITION');

    // Restricted contact blocked from sending friend request
    $restRes = httpRequest('POST', "{$baseUrl}/restrict_contact.php", [
        'childId' => $deeprajId,
        'contactId' => $shardulId,
        'contactName' => 'Shardul',
        'reason' => 'Phase4 restricted policy check',
    ], ["Authorization: Bearer {$deeprajGuardianToken}"]);
    if (!empty($restRes['json']['data']['id'])) {
        $createdRestrictionIds[] = $restRes['json']['data']['id'];
    }
    $sendRestricted = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $deeprajId], ["Authorization: Bearer {$shardulToken}"]);
    assertStatusCode('P4.33 Request to restricted contact rejected (403 CONTACT_RESTRICTED)', $sendRestricted, 403, 'CONTACT_RESTRICTED');

    // Blocked user prevented from sending friend request
    $blkRes = httpRequest('POST', "{$baseUrl}/block_user.php", [
        'blockedUserId' => $shardulId,
        'reason' => 'Phase4 block check',
    ], ["Authorization: Bearer {$aadiToken}"]);
    if (!empty($blkRes['json']['data']['blockId'])) $createdBlockIds[] = $blkRes['json']['data']['blockId'];
    if (!empty($blkRes['json']['data']['safetyEventId'])) $createdEventIds[] = $blkRes['json']['data']['safetyEventId'];

    $sendBlocked = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $aadiId], ["Authorization: Bearer {$shardulToken}"]);
    assertStatusCode('P4.34 Request to blocked user rejected (403 USER_BLOCKED)', $sendBlocked, 403, 'USER_BLOCKED');

} finally {
    try {
        foreach ($originalChildPolicies as $cid => $pol) {
            $pdo->prepare("UPDATE `users` SET `require_guardian_friend_approval` = ? WHERE `id` = ?")->execute([$pol, $cid]);
        }
        $pdo->exec("DELETE FROM `messages` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `restricted_contacts` WHERE `reason` = 'Phase4 restricted policy check'");
        $pdo->exec("DELETE FROM `friends` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `friend_requests` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `user_blocks` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `notifications` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `safety_events` WHERE `created_at` >= " . $pdo->quote($testStart));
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
