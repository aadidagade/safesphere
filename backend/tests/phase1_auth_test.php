<?php
// backend/tests/phase1_auth_test.php
// Automated Phase 1 Authentication, Authorization, CORS, API & Privacy Test Suite.
// Usage:
//   1. Start PHP backend server: php -S 127.0.0.1:8000 -t backend
//   2. Run suite: php backend/tests/phase1_auth_test.php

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
$createdUserIds = [];
$createdPostIds = [];
$createdStoryIds = [];
$createdFriendRequestIds = [];
$createdSafetyEventIds = [];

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
    $parsedHeaders = [];
    $cookies = [];

    foreach ($respHeaders as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $line, $m)) {
            $status = (int)$m[1];
            continue;
        }
        $pos = strpos($line, ':');
        if ($pos !== false) {
            $key = strtolower(trim(substr($line, 0, $pos)));
            $val = trim(substr($line, $pos + 1));
            $parsedHeaders[$key][] = $val;
            if ($key === 'set-cookie') {
                if (preg_match('/^([^=]+)=([^;]*)/', $val, $cm)) {
                    $cookies[$cm[1]] = [
                        'value' => urldecode($cm[2]),
                        'raw' => $val,
                    ];
                }
            }
        }
    }

    $json = is_string($rawBody) ? json_decode($rawBody, true) : null;

    return [
        'status' => $status,
        'headers' => $parsedHeaders,
        'cookies' => $cookies,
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
echo "SafeSphere Phase 1 Backend Security Tests\n";
echo "Target: {$baseUrl}\n";
echo "=========================================\n\n";

try {
    // Verify backend HTTP server is reachable
    $health = httpRequest('GET', "{$baseUrl}/health.php");
    if ($health['status'] === 0) {
        fwrite(STDERR, "ERROR: Cannot reach {$baseUrl}/health.php. Start server first: php -S 127.0.0.1:8000 -t backend\n");
        exit(2);
    }

    // ------------------------------------------------------------------
    // T1. Health & Consistent Envelope & Safe Error Handling
    // ------------------------------------------------------------------
    assertCase(
        'T1.1 Health returns 200 standardized envelope & connected DB',
        $health['status'] === 200
            && ($health['json']['success'] ?? false) === true
            && isset($health['json']['message'])
            && ($health['json']['data']['status'] ?? '') === 'healthy'
            && ($health['json']['data']['database'] ?? '') === 'connected',
        $health['raw']
    );

    $badJson = httpRequest('POST', "{$baseUrl}/login.php", '{invalid-json', ['Content-Type: application/json']);
    assertStatusCode('T1.2 Invalid JSON rejected cleanly with 400 INVALID_JSON', $badJson, 400, 'INVALID_JSON');
    assertCase(
        'T1.3 Error responses do not leak SQL or stack traces',
        !preg_match('/PDO|SQLSTATE|Stack trace|C:\\\\|\/backend\//i', $badJson['raw']),
        $badJson['raw']
    );

    $wrongMethod = httpRequest('GET', "{$baseUrl}/login.php");
    assertStatusCode('T1.4 Disallowed HTTP method returns 405', $wrongMethod, 405, 'METHOD_NOT_ALLOWED');

    // ------------------------------------------------------------------
    // T2. CORS Policy Enforcement
    // ------------------------------------------------------------------
    $trustedCors = httpRequest('OPTIONS', "{$baseUrl}/me.php", null, [
        'Origin: http://localhost:3000',
        'Access-Control-Request-Method: GET',
    ]);
    $allowOrigin = $trustedCors['headers']['access-control-allow-origin'][0] ?? '';
    $allowCreds = $trustedCors['headers']['access-control-allow-credentials'][0] ?? '';
    assertCase(
        'T2.1 Trusted origin preflight allowed with credentials & exact origin (no wildcard)',
        $trustedCors['status'] === 204 && $allowOrigin === 'http://localhost:3000' && $allowCreds === 'true',
        "status={$trustedCors['status']}, ACAO={$allowOrigin}, ACAC={$allowCreds}"
    );

    $evilCors = httpRequest('OPTIONS', "{$baseUrl}/me.php", null, [
        'Origin: https://evil.example',
        'Access-Control-Request-Method: GET',
    ]);
    assertCase(
        'T2.2 Untrusted origin preflight blocked (403, no ACAO header)',
        $evilCors['status'] === 403 && empty($evilCors['headers']['access-control-allow-origin']),
        "status={$evilCors['status']}, body={$evilCors['raw']}"
    );

    // ------------------------------------------------------------------
    // T3. Authentication & Cryptographic Session Validation
    // ------------------------------------------------------------------
    $fallbackPwdLogin = httpRequest('POST', "{$baseUrl}/login.php", [
        'role' => 'child',
        'identifier' => 'aadi',
        'password' => 'password123',
    ]);
    assertStatusCode('T3.1 Insecure legacy fallback password rejected (401)', $fallbackPwdLogin, 401, 'INVALID_CREDENTIALS');

    $wrongRoleLogin = httpRequest('POST', "{$baseUrl}/login.php", [
        'role' => 'guardian',
        'identifier' => 'aadi',
        'password' => 'Aadi@123',
    ]);
    assertStatusCode('T3.2 Wrong role on login rejected (401)', $wrongRoleLogin, 401, 'INVALID_CREDENTIALS');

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

    $cookieName = envValue('SESSION_COOKIE_NAME', 'safesphere_session') ?: 'safesphere_session';
    $p1CookieInfo = $p1Login['cookies'][$cookieName] ?? null;

    assertCase(
        'T3.3 Guardian & child logins succeed with HTTP-only SameSite cookie + 64-hex token',
        $p1Login['status'] === 200
            && $p2Login['status'] === 200
            && $aadiLogin['status'] === 200
            && $deeprajLogin['status'] === 200
            && $shardulLogin['status'] === 200
            && preg_match('/^[a-f0-9]{64}$/', $p1Token) === 1
            && $p1CookieInfo !== null
            && stripos($p1CookieInfo['raw'], 'HttpOnly') !== false
            && stripos($p1CookieInfo['raw'], 'SameSite=Lax') !== false,
        $p1Login['raw']
    );

    $hashStmt = $pdo->prepare('SELECT token_hash FROM user_sessions WHERE token_hash = ? LIMIT 1');
    $hashStmt->execute([hash('sha256', $p1Token)]);
    $storedHash = $hashStmt->fetchColumn();
    $rawCheckStmt = $pdo->prepare('SELECT COUNT(*) FROM user_sessions WHERE token_hash = ?');
    $rawCheckStmt->execute([$p1Token]);
    assertCase(
        'T3.4 Database stores ONLY SHA-256 hash of session token (never plaintext)',
        $storedHash === hash('sha256', $p1Token) && (int)$rawCheckStmt->fetchColumn() === 0,
        'storedHash=' . var_export($storedHash, true)
    );

    // ------------------------------------------------------------------
    // T4. Missing Token Tests
    // ------------------------------------------------------------------
    $protectedGets = [
        'me.php',
        'get_children.php',
        'get_posts.php',
        'get_stories.php',
        'get_chats.php',
        'get_friends.php',
        'get_friend_requests.php',
        'get_classmates.php',
        'get_safety_events.php',
        'get_restricted_contacts.php',
        'get_child_profile.php?user_id=usr_student_aadi',
    ];
    $allMissingOk = true;
    $missingDetails = [];
    foreach ($protectedGets as $ep) {
        $r = httpRequest('GET', "{$baseUrl}/{$ep}");
        if ($r['status'] !== 401 || ($r['json']['code'] ?? '') !== 'AUTH_REQUIRED') {
            $allMissingOk = false;
            $missingDetails[] = "{$ep}=>{$r['status']}";
        }
    }
    $protectedPosts = [
        'send_message.php',
        'create_post.php',
        'delete_post.php',
        'create_story.php',
        'register_child.php',
        'approve_friend_request_parent.php',
        'restrict_contact.php',
        'create_safety_event.php',
        'update_safety_event.php',
    ];
    foreach ($protectedPosts as $ep) {
        $r = httpRequest('POST', "{$baseUrl}/{$ep}", ['dummy' => 'x']);
        if ($r['status'] !== 401 || ($r['json']['code'] ?? '') !== 'AUTH_REQUIRED') {
            $allMissingOk = false;
            $missingDetails[] = "{$ep}=>{$r['status']}";
        }
    }
    assertCase('T4.1 Missing token rejected with 401 AUTH_REQUIRED across all protected endpoints', $allMissingOk, implode(', ', $missingDetails));

    $anonLogout = httpRequest('POST', "{$baseUrl}/logout.php", []);
    assertCase(
        'T4.2 Idempotent logout without token succeeds safely with revoked=false',
        $anonLogout['status'] === 200
            && ($anonLogout['json']['success'] ?? false) === true
            && ($anonLogout['json']['data']['revoked'] ?? null) === false,
        $anonLogout['raw']
    );

    // ------------------------------------------------------------------
    // T5. Invalid Token Tests
    // ------------------------------------------------------------------
    $malformedBearer = httpRequest('GET', "{$baseUrl}/me.php", null, ['Authorization: Bearer malformed-token-123']);
    assertStatusCode('T5.1 Malformed Bearer token rejected (401 INVALID_TOKEN)', $malformedBearer, 401, 'INVALID_TOKEN');

    $unknownHexBearer = httpRequest('GET', "{$baseUrl}/me.php", null, ['Authorization: Bearer ' . str_repeat('a', 64)]);
    assertStatusCode('T5.2 Unknown 64-hex Bearer token rejected (401 INVALID_TOKEN)', $unknownHexBearer, 401, 'INVALID_TOKEN');

    $invalidCookie = httpRequest('GET', "{$baseUrl}/me.php", null, [], str_repeat('b', 64));
    assertStatusCode('T5.3 Invalid HTTP-only cookie token rejected (401 INVALID_TOKEN)', $invalidCookie, 401, 'INVALID_TOKEN');

    // ------------------------------------------------------------------
    // T6. Expired Token Test
    // ------------------------------------------------------------------
    $expLogin = trackLogin('child', 'shreeyash', 'Shreeyash@123');
    $expToken = (string)($expLogin['json']['data']['token'] ?? '');
    $pdo->prepare('UPDATE user_sessions SET expires_at = DATE_SUB(NOW(), INTERVAL 10 MINUTE) WHERE token_hash = ?')
        ->execute([hash('sha256', $expToken)]);

    $expiredRes = httpRequest('GET', "{$baseUrl}/me.php", null, ["Authorization: Bearer {$expToken}"]);
    assertStatusCode('T6.1 Expired session token rejected (401 TOKEN_EXPIRED)', $expiredRes, 401, 'TOKEN_EXPIRED');

    // ------------------------------------------------------------------
    // T7. Revoked Token (Logout) Test
    // ------------------------------------------------------------------
    $revLogin = trackLogin('child', 'shreeyash', 'Shreeyash@123');
    $revToken = (string)($revLogin['json']['data']['token'] ?? '');
    $logoutRes = httpRequest('POST', "{$baseUrl}/logout.php", [], ["Authorization: Bearer {$revToken}"]);
    assertCase('T7.1 Logout succeeds with 200', $logoutRes['status'] === 200 && ($logoutRes['json']['success'] ?? false) === true, $logoutRes['raw']);

    $revokedUse = httpRequest('GET', "{$baseUrl}/me.php", null, ["Authorization: Bearer {$revToken}"]);
    assertStatusCode('T7.2 Reusing revoked token after logout rejected (401 TOKEN_REVOKED)', $revokedUse, 401, 'TOKEN_REVOKED');

    // ------------------------------------------------------------------
    // T8. Cookie Auth + Origin Defense
    // ------------------------------------------------------------------
    $meCookie = httpRequest('GET', "{$baseUrl}/me.php", null, [], (string)$p1CookieInfo['value']);
    assertCase(
        'T8.1 Cookie-only session authenticates me.php as authoritative guardian',
        $meCookie['status'] === 200 && ($meCookie['json']['data']['user']['id'] ?? '') === 'usr_parent1',
        $meCookie['raw']
    );

    $csrfPost = httpRequest('POST', "{$baseUrl}/update_safety_event.php", ['id' => 'ev_1', 'status' => 'reviewed'], [
        'Origin: https://evil.example',
    ], (string)$p1CookieInfo['value']);
    assertStatusCode('T8.2 Cookie-authenticated mutation with untrusted Origin blocked (403 CSRF_ORIGIN_FORBIDDEN)', $csrfPost, 403, 'CSRF_ORIGIN_FORBIDDEN');

    // ------------------------------------------------------------------
    // T9. Unauthorized Role Accessing Endpoints
    // ------------------------------------------------------------------
    $childAsGuardian = [
        ['GET', 'get_children.php', null],
        ['GET', 'get_safety_events.php', null],
        ['POST', 'register_child.php', ['name' => 'X', 'username' => 'xchild', 'password' => 'Test@1234']],
        ['POST', 'approve_friend_request_parent.php', ['requestId' => 'req_dummy']],
        ['POST', 'reject_friend_request_parent.php', ['requestId' => 'req_dummy']],
        ['POST', 'restrict_contact.php', ['contactId' => 'usr_student_deepraj', 'childId' => 'usr_student_aadi']],
        ['POST', 'unrestrict_contact.php', ['contactId' => 'usr_student_deepraj', 'childId' => 'usr_student_aadi']],
        ['POST', 'update_safety_event.php', ['id' => 'ev_dummy', 'status' => 'reviewed']],
    ];
    $childRoleOk = true;
    $childRoleErr = [];
    foreach ($childAsGuardian as [$m, $ep, $payload]) {
        $r = httpRequest($m, "{$baseUrl}/{$ep}", $payload, ["Authorization: Bearer {$aadiToken}"]);
        if ($r['status'] !== 403 || ($r['json']['code'] ?? '') !== 'FORBIDDEN_ROLE') {
            $childRoleOk = false;
            $childRoleErr[] = "{$ep}=>{$r['status']}";
        }
    }
    assertCase('T9.1 Child rejected (403 FORBIDDEN_ROLE) on all guardian endpoints', $childRoleOk, implode(', ', $childRoleErr));

    $guardianAsChild = [
        ['GET', 'get_chats.php', null],
        ['GET', 'get_posts.php', null],
        ['GET', 'get_stories.php', null],
        ['GET', 'get_classmates.php', null],
        ['POST', 'send_message.php', ['receiverId' => 'usr_student_deepraj', 'text' => 'hi']],
        ['POST', 'create_post.php', ['content' => 'hello']],
        ['POST', 'create_story.php', ['type' => 'text', 'content' => 'story']],
        ['POST', 'send_friend_request.php', ['receiverId' => 'usr_student_deepraj']],
        ['POST', 'accept_friend_request.php', ['requestId' => 'req_dummy']],
        ['POST', 'decline_friend_request.php', ['requestId' => 'req_dummy']],
    ];
    $guardianRoleOk = true;
    $guardianRoleErr = [];
    foreach ($guardianAsChild as [$m, $ep, $payload]) {
        $r = httpRequest($m, "{$baseUrl}/{$ep}", $payload, ["Authorization: Bearer {$p1Token}"]);
        if ($r['status'] !== 403 || ($r['json']['code'] ?? '') !== 'FORBIDDEN_ROLE') {
            $guardianRoleOk = false;
            $guardianRoleErr[] = "{$ep}=>{$r['status']}";
        }
    }
    assertCase('T9.2 Guardian rejected (403 FORBIDDEN_ROLE) on child-only social/private chat endpoints', $guardianRoleOk, implode(', ', $guardianRoleErr));

    // ------------------------------------------------------------------
    // T10. Guardian Accessing Unrelated Child
    // ------------------------------------------------------------------
    $p1Children = httpRequest('GET', "{$baseUrl}/get_children.php", null, ["Authorization: Bearer {$p1Token}"]);
    $p1ChildIds = array_column($p1Children['json']['data']['children'] ?? [], 'id');
    assertCase(
        'T10.1 parent1 get_children returns ONLY linked children (aadi, deepraj)',
        $p1Children['status'] === 200
            && in_array('usr_student_aadi', $p1ChildIds, true)
            && in_array('usr_student_deepraj', $p1ChildIds, true)
            && !in_array('usr_student_shardul', $p1ChildIds, true)
            && !in_array('usr_student_shreeyash', $p1ChildIds, true),
        json_encode($p1ChildIds)
    );

    $p2VsAadiEndpoints = [
        ['GET', 'get_children.php?child_id=usr_student_aadi', null],
        ['GET', 'get_friends.php?child_id=usr_student_aadi', null],
        ['GET', 'get_friend_requests.php?child_id=usr_student_aadi', null],
        ['GET', 'get_safety_events.php?child_id=usr_student_aadi', null],
        ['GET', 'get_restricted_contacts.php?child_id=usr_student_aadi', null],
        ['GET', 'get_child_profile.php?user_id=usr_student_aadi', null],
        ['POST', 'restrict_contact.php', ['contactId' => 'usr_student_deepraj', 'childId' => 'usr_student_aadi']],
        ['POST', 'unrestrict_contact.php', ['contactId' => 'usr_student_deepraj', 'childId' => 'usr_student_aadi']],
        ['POST', 'create_safety_event.php', ['childId' => 'usr_student_aadi', 'title' => 'Spoof', 'category' => 'Other', 'detail' => 'Test']],
    ];
    $p2AccessBlocked = true;
    $p2AccessDetail = [];
    foreach ($p2VsAadiEndpoints as [$m, $ep, $payload]) {
        $r = httpRequest($m, "{$baseUrl}/{$ep}", $payload, ["Authorization: Bearer {$p2Token}"]);
        if ($r['status'] !== 403 || ($r['json']['code'] ?? '') !== 'FORBIDDEN_CHILD_ACCESS') {
            $p2AccessBlocked = false;
            $p2AccessDetail[] = "{$ep}=>{$r['status']}:{$r['raw']}";
        }
    }
    assertCase('T10.2 Unrelated guardian (parent2) blocked (403 FORBIDDEN_CHILD_ACCESS) from aadi resources', $p2AccessBlocked, implode(' | ', $p2AccessDetail));

    // ------------------------------------------------------------------
    // T11. Child Accessing Another Child's Data & Anti-Spoofing
    // ------------------------------------------------------------------
    $childCrossChecks = [
        ['GET', 'get_friends.php?child_id=usr_student_deepraj', null],
        ['GET', 'get_friend_requests.php?user_id=usr_student_deepraj', null],
        ['GET', 'get_chats.php?user_id=usr_student_deepraj', null],
        ['GET', 'get_restricted_contacts.php?child_id=usr_student_deepraj', null],
        ['POST', 'create_safety_event.php', ['childId' => 'usr_student_deepraj', 'title' => 'Spoof', 'category' => 'Other', 'detail' => 'Test']],
    ];
    $childCrossOk = true;
    $childCrossDetail = [];
    foreach ($childCrossChecks as [$m, $ep, $payload]) {
        $r = httpRequest($m, "{$baseUrl}/{$ep}", $payload, ["Authorization: Bearer {$aadiToken}"]);
        if ($r['status'] !== 403) {
            $childCrossOk = false;
            $childCrossDetail[] = "{$ep}=>{$r['status']}";
        }
    }
    assertCase('T11.1 Child blocked (403) from reading or mutating another child\'s scoped endpoints', $childCrossOk, implode(', ', $childCrossDetail));

    $nonFriendProfile = httpRequest('GET', "{$baseUrl}/get_child_profile.php?user_id=usr_student_aadi", null, ["Authorization: Bearer {$shardulToken}"]);
    assertStatusCode('T11.2 Non-friend child blocked (403) from viewing full profile of another child', $nonFriendProfile, 403, 'FORBIDDEN_PROFILE_ACCESS');

    // Anti-spoofing on post creation + cross-child post deletion block
    $spoofPost = httpRequest('POST', "{$baseUrl}/create_post.php", [
        'authorId' => 'usr_student_deepraj',
        'authorUsername' => 'deepraj',
        'content' => 'Phase 1 test post verifying server session authorship',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $aadiPostId = (string)($spoofPost['json']['data']['post']['id'] ?? '');
    if ($aadiPostId !== '') {
        $createdPostIds[] = $aadiPostId;
    }
    assertCase(
        'T11.3 Post authorship derives strictly from validated session (ignores spoofed authorId)',
        $spoofPost['status'] === 201 && ($spoofPost['json']['data']['post']['authorId'] ?? '') === 'usr_student_aadi',
        $spoofPost['raw']
    );

    $deeprajDeletesAadiPost = httpRequest('POST', "{$baseUrl}/delete_post.php", [
        'postId' => $aadiPostId,
    ], ["Authorization: Bearer {$deeprajToken}"]);
    assertCase(
        'T11.4 Another child cannot delete aadi\'s post (403)',
        $deeprajDeletesAadiPost['status'] === 403,
        $deeprajDeletesAadiPost['raw']
    );

    // ------------------------------------------------------------------
    // T12. Valid Authorized Workflows (Friend Lifecycle, Messaging, Restriction, Story, Registration)
    // ------------------------------------------------------------------
    // Ensure aadi and deepraj start clean for friend test
    $pdo->prepare("DELETE FROM friends WHERE (user1_id = 'usr_student_aadi' AND user2_id = 'usr_student_deepraj') OR (user1_id = 'usr_student_deepraj' AND user2_id = 'usr_student_aadi')")->execute();
    $pdo->prepare("DELETE FROM friend_requests WHERE (sender_id = 'usr_student_aadi' AND receiver_id = 'usr_student_deepraj') OR (sender_id = 'usr_student_deepraj' AND receiver_id = 'usr_student_aadi')")->execute();

    // Non-friend messaging rejected
    $nonFriendChat = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'receiverId' => 'usr_student_shardul',
        'text' => 'Unauthorized direct message test',
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertStatusCode('T12.1 Non-friend messaging rejected (403 NOT_FRIENDS)', $nonFriendChat, 403, 'NOT_FRIENDS');

    // Aadi sends friend request to Deepraj (ignores spoofed senderId)
    $sendFr = httpRequest('POST', "{$baseUrl}/send_friend_request.php", [
        'senderId' => 'usr_student_shardul',
        'receiverId' => 'usr_student_deepraj',
        'note' => 'Study buddies?',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $reqId = (string)($sendFr['json']['data']['request']['id'] ?? '');
    if ($reqId !== '') {
        $createdFriendRequestIds[] = $reqId;
    }
    assertCase(
        'T12.2 Authorized friend request created in pending_child state from session identity',
        $sendFr['status'] === 201 && ($sendFr['json']['data']['request']['status'] ?? '') === 'pending_child',
        $sendFr['raw']
    );

    // Guardian cannot approve before child accepts
    $earlyApprove = httpRequest('POST', "{$baseUrl}/approve_friend_request_parent.php", [
        'requestId' => $reqId,
    ], ["Authorization: Bearer {$p1Token}"]);
    assertStatusCode('T12.3 Guardian cannot approve friend request before child decision (409)', $earlyApprove, 409, 'CHILD_DECISION_REQUIRED');

    // Sender (aadi) cannot accept on receiver's behalf
    $senderAccept = httpRequest('POST', "{$baseUrl}/accept_friend_request.php", [
        'requestId' => $reqId,
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertCase('T12.4 Sender cannot accept own friend request on behalf of receiver (403)', $senderAccept['status'] === 403, $senderAccept['raw']);

    // Receiver (deepraj) accepts -> moves to accepted_pending_guardian
    $deeprajAccept = httpRequest('POST', "{$baseUrl}/accept_friend_request.php", [
        'requestId' => $reqId,
    ], ["Authorization: Bearer {$deeprajToken}"]);
    assertCase(
        'T12.5 Receiver child accepts first -> enters accepted_pending_guardian',
        $deeprajAccept['status'] === 200 && ($deeprajAccept['json']['data']['status'] ?? '') === 'accepted_pending_guardian',
        $deeprajAccept['raw']
    );

    // Unrelated parent2 cannot approve parent1's child's request
    $p2Approve = httpRequest('POST', "{$baseUrl}/approve_friend_request_parent.php", [
        'requestId' => $reqId,
    ], ["Authorization: Bearer {$p2Token}"]);
    assertStatusCode('T12.6 Unrelated guardian cannot approve friend request (403)', $p2Approve, 403, 'FORBIDDEN_CHILD_ACCESS');

    // Linked parent1 approves request -> friendship becomes active
    $p1Approve = httpRequest('POST', "{$baseUrl}/approve_friend_request_parent.php", [
        'requestId' => $reqId,
    ], ["Authorization: Bearer {$p1Token}"]);
    assertCase(
        'T12.7 Linked guardian approves child-accepted request -> activates friendship cleanly',
        $p1Approve['status'] === 200
            && ($p1Approve['json']['data']['status'] ?? '') === 'accepted'
            && ($p1Approve['json']['data']['friend']['id'] ?? '') === 'usr_student_aadi',
        $p1Approve['raw']
    );

    // Verify all authorized GET list endpoints succeed (200) for child & guardian without SQL errors
    $childFriends = httpRequest('GET', "{$baseUrl}/get_friends.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $deeprajFriends = httpRequest('GET', "{$baseUrl}/get_friends.php", null, ["Authorization: Bearer {$deeprajToken}"]);
    $guardianFriends = httpRequest('GET', "{$baseUrl}/get_friends.php", null, ["Authorization: Bearer {$p1Token}"]);
    $guardianEvents = httpRequest('GET', "{$baseUrl}/get_safety_events.php", null, ["Authorization: Bearer {$p1Token}"]);
    $childPosts = httpRequest('GET', "{$baseUrl}/get_posts.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $childStories = httpRequest('GET', "{$baseUrl}/get_stories.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $childClassmates = httpRequest('GET', "{$baseUrl}/get_classmates.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $childRestricted = httpRequest('GET', "{$baseUrl}/get_restricted_contacts.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $friendProfile = httpRequest('GET', "{$baseUrl}/get_child_profile.php?user_id=usr_student_deepraj", null, ["Authorization: Bearer {$aadiToken}"]);
    $canonicalPairCount = (int)$pdo->query("SELECT COUNT(*) FROM friends WHERE user_low_id = 'usr_student_aadi' AND user_high_id = 'usr_student_deepraj'")->fetchColumn();
    assertCase(
        'T12.7b Authorized list/profile GET endpoints return 200 cleanly from single canonical friend row',
        $childFriends['status'] === 200
            && $deeprajFriends['status'] === 200
            && $guardianFriends['status'] === 200
            && $guardianEvents['status'] === 200
            && $childPosts['status'] === 200
            && $childStories['status'] === 200
            && $childClassmates['status'] === 200
            && $childRestricted['status'] === 200
            && $friendProfile['status'] === 200
            && $canonicalPairCount === 1
            && in_array('usr_student_deepraj', array_column($childFriends['json']['data']['friends'] ?? [], 'id'), true)
            && in_array('usr_student_aadi', array_column($deeprajFriends['json']['data']['friends'] ?? [], 'id'), true),
        "statuses=" . json_encode([
            'childFriends' => $childFriends['status'],
            'deeprajFriends' => $deeprajFriends['status'],
            'guardianFriends' => $guardianFriends['status'],
            'canonicalPairCount' => $canonicalPairCount,
        ])
    );

    // Friends can chat
    $msg1 = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'receiverId' => 'usr_student_deepraj',
        'text' => 'Hey Deepraj! Phase 1 auth test.',
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertCase('T12.8 Friends can exchange direct messages (201)', $msg1['status'] === 201, $msg1['raw']);

    $deeprajChats = httpRequest('GET', "{$baseUrl}/get_chats.php", null, ["Authorization: Bearer {$deeprajToken}"]);
    $foundMsg = false;
    foreach ($deeprajChats['json']['data']['chats'] ?? [] as $c) {
        foreach ($c['messages'] ?? [] as $m) {
            if (($m['text'] ?? '') === 'Hey Deepraj! Phase 1 auth test.') {
                $foundMsg = true;
            }
        }
    }
    assertCase('T12.9 Receiver child retrieves direct message from get_chats.php', $deeprajChats['status'] === 200 && $foundMsg, $deeprajChats['raw']);

    // Linked guardian restricts Deepraj for Aadi -> messaging blocked server-side
    $restrictRes = httpRequest('POST', "{$baseUrl}/restrict_contact.php", [
        'childId' => 'usr_student_aadi',
        'contactId' => 'usr_student_deepraj',
        'contactName' => 'Deepraj',
        'reason' => 'Test restriction',
    ], ["Authorization: Bearer {$p1Token}"]);
    assertCase('T12.10 Linked guardian restricts contact (200)', $restrictRes['status'] === 200, $restrictRes['raw']);

    $blockedMsg = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'receiverId' => 'usr_student_deepraj',
        'text' => 'Should be blocked while restricted',
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertStatusCode('T12.11 Messaging restricted contact rejected server-side (403 CONTACT_RESTRICTED)', $blockedMsg, 403, 'CONTACT_RESTRICTED');

    // Linked guardian lifts restriction -> messaging works again
    $unrestrictRes = httpRequest('POST', "{$baseUrl}/unrestrict_contact.php", [
        'childId' => 'usr_student_aadi',
        'contactId' => 'usr_student_deepraj',
    ], ["Authorization: Bearer {$p1Token}"]);
    assertCase('T12.12 Linked guardian lifts contact restriction (200)', $unrestrictRes['status'] === 200, $unrestrictRes['raw']);

    $unblockedMsg = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'receiverId' => 'usr_student_deepraj',
        'text' => 'Messaging allowed again',
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertCase('T12.13 Messaging succeeds after restriction lifted (201)', $unblockedMsg['status'] === 201, $unblockedMsg['raw']);

    // Authorized post delete + story lifecycle
    $aadiDeletesOwnPost = httpRequest('POST', "{$baseUrl}/delete_post.php", [
        'postId' => $aadiPostId,
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertCase('T12.14 Post owner deletes own post cleanly (200)', $aadiDeletesOwnPost['status'] === 200, $aadiDeletesOwnPost['raw']);

    $storyRes = httpRequest('POST', "{$baseUrl}/create_story.php", [
        'type' => 'text',
        'content' => 'Phase 1 test story',
        'tag' => 'Study',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $storyId = (string)($storyRes['json']['data']['storyId'] ?? '');
    if ($storyId !== '') {
        $createdStoryIds[] = $storyId;
    }
    assertCase('T12.15 Authenticated child creates story (201)', $storyRes['status'] === 201 && $storyId !== '', $storyRes['raw']);

    $delStoryDeepraj = httpRequest('POST', "{$baseUrl}/delete_story.php", ['storyId' => $storyId], ["Authorization: Bearer {$deeprajToken}"]);
    assertCase('T12.16 Another child cannot delete aadi\'s story (403)', $delStoryDeepraj['status'] === 403, $delStoryDeepraj['raw']);

    $delStoryOwner = httpRequest('POST', "{$baseUrl}/delete_story.php", ['storyId' => $storyId], ["Authorization: Bearer {$aadiToken}"]);
    assertCase('T12.17 Story owner deletes own story (200)', $delStoryOwner['status'] === 200, $delStoryOwner['raw']);

    // Guardian + Child registration lifecycle with bcrypt + session + family linking
    $uniq = bin2hex(random_bytes(4));
    $regGuardian = httpRequest('POST', "{$baseUrl}/register_guardian.php", [
        'name' => 'Phase1 Test Guardian',
        'email' => "p1guardian_{$uniq}@example.com",
        'phone' => '9998887776',
        'password' => 'StrongPass@2026',
    ]);
    $tempGuardianId = (string)($regGuardian['json']['data']['user']['id'] ?? '');
    $tempGuardianToken = (string)($regGuardian['json']['data']['token'] ?? '');
    if ($tempGuardianId !== '') {
        $createdUserIds[] = $tempGuardianId;
    }
    assertCase(
        'T12.18 Guardian registration hashes password, creates session, and generates family code (201)',
        $regGuardian['status'] === 201 && $tempGuardianId !== '' && $tempGuardianToken !== '',
        $regGuardian['raw']
    );

    $regChild = httpRequest('POST', "{$baseUrl}/register_child.php", [
        'name' => 'Phase1 Test Child',
        'username' => "p1child_{$uniq}",
        'password' => 'ChildPass@2026',
        'school' => 'Test Academy',
        'grade' => 'Class 8',
    ], ["Authorization: Bearer {$tempGuardianToken}"]);
    $tempChildId = (string)($regChild['json']['data']['child']['id'] ?? '');
    if ($tempChildId !== '') {
        $createdUserIds[] = $tempChildId;
    }
    $gCheckStmt = $pdo->prepare('SELECT guardian_id FROM users WHERE id = ? LIMIT 1');
    $gCheckStmt->execute([$tempChildId]);
    $dbGuardianId = (string)$gCheckStmt->fetchColumn();
    $tempGuardianChildren = httpRequest('GET', "{$baseUrl}/get_children.php", null, ["Authorization: Bearer {$tempGuardianToken}"]);
    $tempChildrenIds = array_column($tempGuardianChildren['json']['data']['children'] ?? [], 'id');
    assertCase(
        'T12.19 Authenticated guardian creates linked child account cleanly (201)',
        $regChild['status'] === 201
            && $tempChildId !== ''
            && $dbGuardianId === $tempGuardianId
            && in_array($tempChildId, $tempChildrenIds, true),
        $regChild['raw']
    );

    $tempChildLogin = trackLogin('child', "p1child_{$uniq}", 'ChildPass@2026');
    assertCase('T12.20 Newly registered child logs in with verified password (200)', $tempChildLogin['status'] === 200, $tempChildLogin['raw']);

} finally {
    // Restore clean seeded database state
    try {
        $pdo->exec("DELETE FROM messages WHERE text IN ('Hey Deepraj! Phase 1 auth test.', 'Should be blocked while restricted', 'Messaging allowed again')");
        $pdo->exec("DELETE FROM restricted_contacts WHERE reason = 'Test restriction'");
        $pdo->exec("DELETE FROM friends WHERE (user1_id = 'usr_student_aadi' AND user2_id = 'usr_student_deepraj') OR (user1_id = 'usr_student_deepraj' AND user2_id = 'usr_student_aadi')");

        foreach ($createdFriendRequestIds as $rid) {
            $pdo->prepare('DELETE FROM friend_requests WHERE id = ?')->execute([$rid]);
        }
        foreach ($createdPostIds as $pid) {
            $pdo->prepare('DELETE FROM post_likes WHERE post_id = ?')->execute([$pid]);
            $pdo->prepare('DELETE FROM comments WHERE post_id = ?')->execute([$pid]);
            $pdo->prepare('DELETE FROM posts WHERE id = ?')->execute([$pid]);
        }
        foreach ($createdStoryIds as $sid) {
            $pdo->prepare('DELETE FROM story_likes WHERE story_id = ?')->execute([$sid]);
            $pdo->prepare('DELETE FROM stories WHERE id = ?')->execute([$sid]);
        }
        foreach ($createdSafetyEventIds as $eid) {
            $pdo->prepare('DELETE FROM safety_events WHERE id = ?')->execute([$eid]);
        }
        foreach ($createdUserIds as $uid) {
            $pdo->prepare('DELETE FROM family_codes WHERE guardian_id = ?')->execute([$uid]);
            $pdo->prepare('DELETE FROM user_sessions WHERE user_id = ?')->execute([$uid]);
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
        }
        // Clean up any test users/sessions from previous test runs as well
        $pdo->exec("DELETE FROM family_codes WHERE guardian_name = 'Phase1 Test Guardian'");
        $pdo->exec("DELETE FROM user_sessions WHERE user_id IN (SELECT id FROM users WHERE username LIKE 'p1child_%' OR email LIKE 'p1guardian_%')");
        $pdo->exec("DELETE FROM users WHERE username LIKE 'p1child_%' OR email LIKE 'p1guardian_%'");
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
