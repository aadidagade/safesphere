<?php
// backend/tests/phase5_messaging_test.php
// Automated Phase 5 Direct Messaging Authorization, Pagination, Deduplication & Privacy Test Suite.
// Usage:
//   1. Start PHP backend server: php -S 127.0.0.1:8000 -t backend
//   2. Run suite: php backend/tests/phase5_messaging_test.php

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

echo "=================================================\n";
echo "SafeSphere Phase 5 Direct Messaging Tests\n";
echo "Target: {$baseUrl}\n";
echo "=================================================\n\n";

$testStart = (string)$pdo->query('SELECT NOW()')->fetchColumn();

try {
    $health = httpRequest('GET', "{$baseUrl}/health.php");
    if ($health['status'] === 0) {
        fwrite(STDERR, "ERROR: Cannot reach {$baseUrl}/health.php. Start server first.\n");
        exit(2);
    }

    $p1Login = trackLogin('guardian', 'parent1', 'Parent1@123');
    $aadiLogin = trackLogin('child', 'aadi', 'Aadi@123');
    $deeprajLogin = trackLogin('child', 'deepraj', 'Deepraj@123');
    $shardulLogin = trackLogin('child', 'shardul', 'Shardul@123');

    $p1Token = (string)($p1Login['json']['data']['token'] ?? '');
    $aadiToken = (string)($aadiLogin['json']['data']['token'] ?? '');
    $deeprajToken = (string)($deeprajLogin['json']['data']['token'] ?? '');
    $shardulToken = (string)($shardulLogin['json']['data']['token'] ?? '');

    $aadiId = (string)($aadiLogin['json']['data']['user']['id'] ?? '');
    $deeprajId = (string)($deeprajLogin['json']['data']['user']['id'] ?? '');
    $shardulId = (string)($shardulLogin['json']['data']['user']['id'] ?? '');

    // Clean any pre-existing friend/message state before testing
    $pdo->exec("DELETE FROM `messages`");
    $pdo->exec("DELETE FROM `friends`");
    $pdo->exec("DELETE FROM `friend_requests`");

    // ------------------------------------------------------------------
    // 1. Auth, Role & Privacy Guards
    // ------------------------------------------------------------------
    assertStatusCode('P5.1 Unauthenticated send_message.php rejected (401)', httpRequest('POST', "{$baseUrl}/send_message.php", ['receiverId' => $deeprajId, 'text' => 'hi']), 401);
    assertStatusCode('P5.2 Unauthenticated get_messages.php rejected (401)', httpRequest('GET', "{$baseUrl}/get_messages.php?partner_id=" . urlencode($deeprajId)), 401);
    assertStatusCode('P5.3 Unauthenticated mark_messages_read.php rejected (401)', httpRequest('POST', "{$baseUrl}/mark_messages_read.php", ['chatId' => 'chat-aadi-deepraj']), 401);

    // Guardian CANNOT read or send private messages
    assertStatusCode('P5.4 Guardian blocked from get_chats.php (403 FORBIDDEN_ROLE)', httpRequest('GET', "{$baseUrl}/get_chats.php", null, ["Authorization: Bearer {$p1Token}"]), 403, 'FORBIDDEN_ROLE');
    assertStatusCode('P5.5 Guardian blocked from get_messages.php (403 FORBIDDEN_ROLE)', httpRequest('GET', "{$baseUrl}/get_messages.php?chat_id=chat-aadi-deepraj", null, ["Authorization: Bearer {$p1Token}"]), 403, 'FORBIDDEN_ROLE');
    assertStatusCode('P5.6 Guardian blocked from send_message.php (403 FORBIDDEN_ROLE)', httpRequest('POST', "{$baseUrl}/send_message.php", ['receiverId' => $deeprajId, 'text' => 'guardian peek'], ["Authorization: Bearer {$p1Token}"]), 403, 'FORBIDDEN_ROLE');
    assertStatusCode('P5.7 Guardian blocked from mark_messages_read.php (403 FORBIDDEN_ROLE)', httpRequest('POST', "{$baseUrl}/mark_messages_read.php", ['chatId' => 'chat-aadi-deepraj'], ["Authorization: Bearer {$p1Token}"]), 403, 'FORBIDDEN_ROLE');

    // Non-friend and invalid recipient checks
    assertStatusCode('P5.8 Self-messaging rejected (400 SELF_MESSAGE)', httpRequest('POST', "{$baseUrl}/send_message.php", ['receiverId' => $aadiId, 'text' => 'self'], ["Authorization: Bearer {$aadiToken}"]), 400, 'SELF_MESSAGE');
    assertStatusCode('P5.9 Nonexistent recipient rejected (404 RECEIVER_NOT_FOUND)', httpRequest('POST', "{$baseUrl}/send_message.php", ['receiverId' => 'usr_nonexistent_999', 'text' => 'hi'], ["Authorization: Bearer {$aadiToken}"]), 404, 'RECEIVER_NOT_FOUND');
    assertStatusCode('P5.10 Non-friend send_message.php rejected (403 NOT_FRIENDS)', httpRequest('POST', "{$baseUrl}/send_message.php", ['receiverId' => $deeprajId, 'text' => 'not friends yet'], ["Authorization: Bearer {$aadiToken}"]), 403, 'NOT_FRIENDS');
    assertStatusCode('P5.11 Non-friend get_messages.php rejected (403 NOT_FRIENDS)', httpRequest('GET', "{$baseUrl}/get_messages.php?partner_id=" . urlencode($deeprajId), null, ["Authorization: Bearer {$aadiToken}"]), 403, 'NOT_FRIENDS');

    // ------------------------------------------------------------------
    // 2. Establish Active Friendship Between Aadi & Deepraj cleanly
    // ------------------------------------------------------------------
    $frSend = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    $frId = (string)($frSend['json']['data']['request']['id'] ?? '');
    httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $frId], ["Authorization: Bearer {$deeprajToken}"]);
    httpRequest('POST', "{$baseUrl}/approve_friend_request_parent.php", ['requestId' => $frId], ["Authorization: Bearer {$p1Token}"]);

    // ------------------------------------------------------------------
    // 3. Send Message, Sender Spoof Prevention, Canonical Chat ID & Idempotency
    // ------------------------------------------------------------------
    $clientMsgId = 'cmsg_test_' . bin2hex(random_bytes(4));
    $msg1 = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'senderId' => $shardulId,          // must be ignored
        'chatId' => 'chat-fake-spoofed',    // must be ignored
        'receiverId' => $deeprajId,
        'clientMessageId' => $clientMsgId,
        'text' => 'Msg #1 from Aadi to Deepraj',
        'attachment' => [
            'name' => 'Phase5_Homework.pdf',
            'size' => '512 KB',
            'type' => 'pdf',
            'course' => 'Mathematics',
        ],
    ], ["Authorization: Bearer {$aadiToken}"]);

    $msg1Id = (string)($msg1['json']['data']['msgId'] ?? '');
    $chatId = (string)($msg1['json']['data']['chatId'] ?? '');
    $attFileId = (string)($msg1['json']['data']['message']['attachment']['fileId'] ?? '');

    assertCase(
        'P5.12 Authorized friend sends message with attachment (201), canonical chat_id & derived sender',
        $msg1['status'] === 201
            && $msg1Id !== ''
            && $chatId === 'chat-aadi-deepraj'
            && ($msg1['json']['data']['duplicate'] ?? true) === false
            && ($msg1['json']['data']['message']['status'] ?? '') === 'sent'
            && $attFileId !== '',
        $msg1['raw']
    );

    // Duplicate retry with same clientMessageId returns existing message without creating duplicate row
    $msg1Retry = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'receiverId' => $deeprajId,
        'clientMessageId' => $clientMsgId,
        'text' => 'Msg #1 from Aadi to Deepraj',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $msgCountStmt = $pdo->prepare("SELECT COUNT(*) FROM `messages` WHERE `chat_id` = ?");
    $msgCountStmt->execute([$chatId]);
    assertCase(
        'P5.13 Duplicate clientMessageId returns 200 duplicate=true with zero extra DB rows',
        $msg1Retry['status'] === 200
            && ($msg1Retry['json']['data']['duplicate'] ?? false) === true
            && ($msg1Retry['json']['data']['msgId'] ?? '') === $msg1Id
            && (int)$msgCountStmt->fetchColumn() === 1,
        $msg1Retry['raw']
    );

    // ------------------------------------------------------------------
    // 4. Outsider Isolation Checks
    // ------------------------------------------------------------------
    assertStatusCode(
        'P5.14 Outsider blocked from retrieving conversation by chat_id (403 FORBIDDEN_CHAT_ACCESS)',
        httpRequest('GET', "{$baseUrl}/get_messages.php?chat_id=chat-aadi-deepraj", null, ["Authorization: Bearer {$shardulToken}"]),
        403,
        'FORBIDDEN_CHAT_ACCESS'
    );
    assertStatusCode(
        'P5.15 Outsider blocked from marking conversation read (403 FORBIDDEN_CHAT_ACCESS)',
        httpRequest('POST', "{$baseUrl}/mark_messages_read.php", ['chatId' => 'chat-aadi-deepraj'], ["Authorization: Bearer {$shardulToken}"]),
        403,
        'FORBIDDEN_CHAT_ACCESS'
    );
    $shardulChats = httpRequest('GET', "{$baseUrl}/get_chats.php", null, ["Authorization: Bearer {$shardulToken}"]);
    assertCase(
        'P5.16 Outsider get_chats.php does not leak Aadi-Deepraj thread',
        $shardulChats['status'] === 200 && empty($shardulChats['json']['data']['chats']),
        $shardulChats['raw']
    );

    // ------------------------------------------------------------------
    // 5. Pagination, Unread Count, Delivery Status & Read Receipts
    // ------------------------------------------------------------------
    // Send 4 more messages so total = 5 (#1..#5)
    for ($i = 2; $i <= 5; $i++) {
        // slight 1-second or deterministic order: insert via API
        httpRequest('POST', "{$baseUrl}/send_message.php", [
            'receiverId' => $deeprajId,
            'text' => "Msg #{$i} sequence item",
        ], ["Authorization: Bearer {$aadiToken}"]);
        usleep(50000);
    }

    // Recipient polls get_chats.php -> unreadCount = 5, lastMessage = Msg #5, delivery becomes 'delivered'
    $deeprajChats = httpRequest('GET', "{$baseUrl}/get_chats.php", null, ["Authorization: Bearer {$deeprajToken}"]);
    $dThread = $deeprajChats['json']['data']['chats'][0] ?? null;
    assertCase(
        'P5.17 Recipient get_chats.php shows unreadCount=5 and latest lastMessage preview',
        $deeprajChats['status'] === 200
            && is_array($dThread)
            && ((int)($dThread['unreadCount'] ?? 0)) === 5
            && ($dThread['lastMessage']['text'] ?? '') === 'Msg #5 sequence item',
        $deeprajChats['raw']
    );

    // Sender checks delivery status after recipient poll -> delivered
    $aadiMsgsAfterPoll = httpRequest('GET', "{$baseUrl}/get_messages.php?chat_id=chat-aadi-deepraj&limit=10", null, ["Authorization: Bearer {$aadiToken}"]);
    $firstSenderMsgStatus = $aadiMsgsAfterPoll['json']['data']['messages'][0]['status'] ?? '';
    assertCase(
        'P5.18 Sender observes delivery_status updated to delivered after recipient fetches',
        $firstSenderMsgStatus === 'delivered',
        $aadiMsgsAfterPoll['raw']
    );

    // Paginated retrieval limit=2
    $page1 = httpRequest('GET', "{$baseUrl}/get_messages.php?chat_id=chat-aadi-deepraj&limit=2", null, ["Authorization: Bearer {$deeprajToken}"]);
    $p1Msgs = $page1['json']['data']['messages'] ?? [];
    $nextCursor1 = (string)($page1['json']['data']['nextBeforeId'] ?? '');
    $page2 = httpRequest('GET', "{$baseUrl}/get_messages.php?chat_id=chat-aadi-deepraj&limit=2&before_id=" . urlencode($nextCursor1), null, ["Authorization: Bearer {$deeprajToken}"]);
    $p2Msgs = $page2['json']['data']['messages'] ?? [];
    $nextCursor2 = (string)($page2['json']['data']['nextBeforeId'] ?? '');
    $page3 = httpRequest('GET', "{$baseUrl}/get_messages.php?chat_id=chat-aadi-deepraj&limit=2&before_id=" . urlencode($nextCursor2), null, ["Authorization: Bearer {$deeprajToken}"]);
    $p3Msgs = $page3['json']['data']['messages'] ?? [];

    assertCase(
        'P5.19 Paginated history (limit=2) returns disjoint chronological pages with nextBeforeId',
        $page1['status'] === 200
            && count($p1Msgs) === 2
            && ($page1['json']['data']['hasMore'] ?? false) === true
            && count($p2Msgs) === 2
            && ($page2['json']['data']['hasMore'] ?? false) === true
            && count($p3Msgs) === 1
            && ($page3['json']['data']['hasMore'] ?? true) === false
            && $p1Msgs[0]['id'] !== $p2Msgs[0]['id']
            && $p2Msgs[0]['id'] !== $p3Msgs[0]['id'],
        json_encode(['p1' => count($p1Msgs), 'p2' => count($p2Msgs), 'p3' => count($p3Msgs)])
    );

    // Mark messages as read by Deepraj
    $markRead = httpRequest('POST', "{$baseUrl}/mark_messages_read.php", ['chatId' => 'chat-aadi-deepraj'], ["Authorization: Bearer {$deeprajToken}"]);
    $deeprajChatsAfterRead = httpRequest('GET', "{$baseUrl}/get_chats.php", null, ["Authorization: Bearer {$deeprajToken}"]);
    $aadiMsgsAfterRead = httpRequest('GET', "{$baseUrl}/get_messages.php?chat_id=chat-aadi-deepraj&limit=10", null, ["Authorization: Bearer {$aadiToken}"]);
    $allReadForSender = true;
    foreach ($aadiMsgsAfterRead['json']['data']['messages'] ?? [] as $m) {
        if (($m['status'] ?? '') !== 'read') {
            $allReadForSender = false;
        }
    }

    assertCase(
        'P5.20 mark_messages_read.php clears unreadCount=0 and flips sender receipts to read',
        $markRead['status'] === 200
            && ((int)($markRead['json']['data']['markedReadCount'] ?? 0)) === 5
            && ((int)($deeprajChatsAfterRead['json']['data']['chats'][0]['unreadCount'] ?? -1)) === 0
            && $allReadForSender,
        json_encode(['markRead' => $markRead['json'], 'chats' => $deeprajChatsAfterRead['json']])
    );

    // ------------------------------------------------------------------
    // 6. Guardian Restriction & Block Enforcement (Send + Retrieve)
    // ------------------------------------------------------------------
    httpRequest('POST', "{$baseUrl}/restrict_contact.php", [
        'childId' => $aadiId,
        'contactId' => $deeprajId,
        'contactName' => 'Deepraj',
        'reason' => 'Phase5 chat restriction test',
    ], ["Authorization: Bearer {$p1Token}"]);

    assertStatusCode('P5.21 Sending while restricted rejected (403 CONTACT_RESTRICTED)', httpRequest('POST', "{$baseUrl}/send_message.php", ['receiverId' => $deeprajId, 'text' => 'blocked by guardian'], ["Authorization: Bearer {$aadiToken}"]), 403, 'CONTACT_RESTRICTED');
    assertStatusCode('P5.22 Retrieving messages while restricted rejected (403 CONTACT_RESTRICTED)', httpRequest('GET', "{$baseUrl}/get_messages.php?chat_id=chat-aadi-deepraj", null, ["Authorization: Bearer {$aadiToken}"]), 403, 'CONTACT_RESTRICTED');

    $chatsWhileRestricted = httpRequest('GET', "{$baseUrl}/get_chats.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $restrictedThread = $chatsWhileRestricted['json']['data']['chats'][0] ?? null;
    assertCase(
        'P5.23 get_chats.php withholds transcript and marks isRestricted=true under restriction',
        is_array($restrictedThread) && ($restrictedThread['isRestricted'] ?? false) === true && empty($restrictedThread['messages']),
        $chatsWhileRestricted['raw']
    );

    httpRequest('POST', "{$baseUrl}/unrestrict_contact.php", [
        'childId' => $aadiId,
        'contactId' => $deeprajId,
    ], ["Authorization: Bearer {$p1Token}"]);

    assertStatusCode(
        'P5.24 Retrieving conversation resumes after restriction lifted (200)',
        httpRequest('GET', "{$baseUrl}/get_messages.php?chat_id=chat-aadi-deepraj", null, ["Authorization: Bearer {$aadiToken}"]),
        200
    );

    // Block enforcement
    httpRequest('POST', "{$baseUrl}/block_user.php", [
        'blockedUserId' => $deeprajId,
        'reason' => 'Phase5 block messaging test',
    ], ["Authorization: Bearer {$aadiToken}"]);

    assertStatusCode('P5.25 Sending message after block rejected (403)', httpRequest('POST', "{$baseUrl}/send_message.php", ['receiverId' => $deeprajId, 'text' => 'after block'], ["Authorization: Bearer {$aadiToken}"]), 403);
    assertStatusCode('P5.26 Retrieving messages after block rejected (403)', httpRequest('GET', "{$baseUrl}/get_messages.php?chat_id=chat-aadi-deepraj", null, ["Authorization: Bearer {$aadiToken}"]), 403);

    $chatsAfterBlock = httpRequest('GET', "{$baseUrl}/get_chats.php", null, ["Authorization: Bearer {$aadiToken}"]);
    assertCase('P5.27 Blocked thread excluded from get_chats.php', $chatsAfterBlock['status'] === 200 && empty($chatsAfterBlock['json']['data']['chats']), $chatsAfterBlock['raw']);

} finally {
    try {
        $pdo->exec("DELETE FROM `messages` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `file_access_permissions` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `file_metadata` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `restricted_contacts` WHERE `reason` = 'Phase5 chat restriction test'");
        $pdo->exec("DELETE FROM `user_blocks` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `friends` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `friend_requests` WHERE `created_at` >= " . $pdo->quote($testStart));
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
