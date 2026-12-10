<?php
// backend/tests/phase6_safety_controls_test.php
// Automated Phase 6 Reporting, Blocking, Unblocking, Guardian Restrictions & Safety Events Test Suite.
// Usage:
//   1. Start PHP backend server: php -S 127.0.0.1:8000 -t backend
//   2. Run suite: php backend/tests/phase6_safety_controls_test.php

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
echo "SafeSphere Phase 6 Safety Controls Tests\n";
echo "Target: {$baseUrl}\n";
echo "=================================================\n\n";

$testStart = date('Y-m-d H:i:s', time() - 2);

try {
    $p1 = loginAs('guardian', 'parent1', 'Parent1@123');
    $p2 = loginAs('guardian', 'parent2', 'Parent2@123');
    $aadi = loginAs('child', 'aadi', 'Aadi@123');
    $deepraj = loginAs('child', 'deepraj', 'Deepraj@123');
    $shardul = loginAs('child', 'shardul', 'Shardul@123');

    $p1Token = $p1['token'];
    $p2Token = $p2['token'];
    $aadiToken = $aadi['token'];
    $deeprajToken = $deepraj['token'];
    $shardulToken = $shardul['token'];

    $aadiId = (string)$aadi['user']['id'];
    $deeprajId = (string)$deepraj['user']['id'];
    $shardulId = (string)$shardul['user']['id'];

    // ------------------------------------------------------------------
    // 1. Auth & Role Enforcement on Phase 6 Endpoints
    // ------------------------------------------------------------------
    assertStatusCode('P6.1 Unauthenticated get_reports.php rejected (401)', httpRequest('GET', "{$baseUrl}/get_reports.php"), 401);
    assertStatusCode('P6.2 Unauthenticated get_report_status.php rejected (401)', httpRequest('GET', "{$baseUrl}/get_report_status.php?report_id=rep_123"), 401);
    assertStatusCode('P6.3 Unauthenticated update_report_status.php rejected (401)', httpRequest('POST', "{$baseUrl}/update_report_status.php", ['reportId' => 'rep_123', 'status' => 'under_review']), 401);
    assertStatusCode('P6.4 Unauthenticated unblock_user.php rejected (401)', httpRequest('POST', "{$baseUrl}/unblock_user.php", ['blockedUserId' => $deeprajId]), 401);
    assertStatusCode('P6.5 Unauthenticated get_blocked_users.php rejected (401)', httpRequest('GET', "{$baseUrl}/get_blocked_users.php"), 401);

    assertStatusCode('P6.6 Child blocked from update_report_status.php (403 FORBIDDEN_ROLE)', httpRequest('POST', "{$baseUrl}/update_report_status.php", ['reportId' => 'rep_123', 'status' => 'under_review'], ["Authorization: Bearer {$aadiToken}"]), 403, 'FORBIDDEN_ROLE');
    assertStatusCode('P6.7 Child blocked from restrict_contact.php (403 FORBIDDEN_ROLE)', httpRequest('POST', "{$baseUrl}/restrict_contact.php", ['contactId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]), 403, 'FORBIDDEN_ROLE');

    // ------------------------------------------------------------------
    // 2. Establish Friendship & Sample Content (Post, Story, File, Message)
    // ------------------------------------------------------------------
    httpRequest('POST', "{$baseUrl}/update_child_friend_policy.php", [
        'childId' => $deeprajId,
        'requireGuardianFriendApproval' => false,
    ], ["Authorization: Bearer {$p1Token}"]);

    $frSend = httpRequest('POST', "{$baseUrl}/send_friend_request.php", [
        'receiverId' => $deeprajId,
        'note' => 'Phase6 friend setup',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $reqId = (string)($frSend['json']['data']['request']['id'] ?? '');
    $frAccept = httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $reqId], ["Authorization: Bearer {$deeprajToken}"]);
    assertStatusCode('P6.8 Setup friendship between Aadi and Deepraj active cleanly', $frAccept, 200);

    $postRes = httpRequest('POST', "{$baseUrl}/create_post.php", [
        'content' => 'Phase6 test post content by Aadi',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $aadiPostId = (string)($postRes['json']['data']['post']['id'] ?? '');
    assertCase('P6.9 Setup post created cleanly', $postRes['status'] === 201 && $aadiPostId !== '', $postRes['raw']);

    $storyRes = httpRequest('POST', "{$baseUrl}/create_story.php", [
        'type' => 'text',
        'content' => 'Phase6 test story by Aadi',
        'tag' => 'Study',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $aadiStoryId = (string)($storyRes['json']['data']['storyId'] ?? '');
    assertCase('P6.10 Setup story created cleanly', $storyRes['status'] === 201 && $aadiStoryId !== '', $storyRes['raw']);

    $fileRes = httpRequest('POST', "{$baseUrl}/create_file.php", [
        'name' => 'Phase6_Homework.pdf',
        'size' => '1.5 MB',
        'type' => 'pdf',
        'course' => 'Math',
        'visibility' => 'circle',
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertStatusCode('P6.11 Setup shared file created cleanly', $fileRes, 201);

    $secretText = 'SECRET_PRIVATE_CHAT_TEXT_DO_NOT_LEAK';
    $msgRes = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'receiverId' => $aadiId,
        'text' => $secretText,
        'clientMessageId' => 'p6_msg_' . bin2hex(random_bytes(4)),
    ], ["Authorization: Bearer {$deeprajToken}"]);
    $deeprajMsgId = (string)($msgRes['json']['data']['msgId'] ?? '');
    assertCase('P6.12 Deepraj sends direct message to Aadi (201)', $msgRes['status'] === 201 && $deeprajMsgId !== '', $msgRes['raw']);

    // ------------------------------------------------------------------
    // 3. Reporting Lifecycle: User, Post, Story, Message Reference + Privacy
    // ------------------------------------------------------------------
    $repUserRes = httpRequest('POST', "{$baseUrl}/submit_report.php", [
        'reportedUserId' => $shardulId,
        'targetType' => 'user',
        'category' => 'Suspicious behavior',
        'notes' => 'Suspicious account behavior test',
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertStatusCode('P6.13 Report another user persisted (201)', $repUserRes, 201);

    $repPostRes = httpRequest('POST', "{$baseUrl}/submit_report.php", [
        'targetType' => 'post',
        'targetId' => $aadiPostId,
        'category' => 'Inappropriate content',
        'notes' => 'Reporting post content',
    ], ["Authorization: Bearer {$deeprajToken}"]);
    assertStatusCode('P6.14 Report a post persisted with derived author (201)', $repPostRes, 201);
    $postReportId = (string)($repPostRes['json']['data']['reportId'] ?? '');

    $repStoryRes = httpRequest('POST', "{$baseUrl}/submit_report.php", [
        'targetType' => 'story',
        'targetId' => $aadiStoryId,
        'category' => 'Cyberbullying',
        'notes' => 'Reporting story slide',
    ], ["Authorization: Bearer {$deeprajToken}"]);
    assertStatusCode('P6.15 Report a story persisted (201)', $repStoryRes, 201);

    // Outsider cannot report private message between Aadi & Deepraj
    assertStatusCode(
        'P6.16 Outsider blocked from reporting another pair\'s message (403 FORBIDDEN_CHAT_ACCESS)',
        httpRequest('POST', "{$baseUrl}/submit_report.php", [
            'targetType' => 'message_reference',
            'targetId' => $deeprajMsgId,
            'category' => 'Harassment',
        ], ["Authorization: Bearer {$shardulToken}"]),
        403,
        'FORBIDDEN_CHAT_ACCESS'
    );

    // Participant reports message_reference
    $repMsgRes = httpRequest('POST', "{$baseUrl}/submit_report.php", [
        'targetType' => 'message_reference',
        'targetId' => $deeprajMsgId,
        'category' => 'Threats',
        'notes' => 'Uncomfortable message in chat',
    ], ["Authorization: Bearer {$aadiToken}"]);
    $msgReportId = (string)($repMsgRes['json']['data']['reportId'] ?? '');
    $msgEventId = (string)($repMsgRes['json']['data']['eventId'] ?? '');
    assertCase(
        'P6.17 Participant reports message_reference as high-severity (201)',
        $repMsgRes['status'] === 201 && $msgReportId !== '' && (($repMsgRes['json']['data']['severity'] ?? '') === 'high'),
        $repMsgRes['raw']
    );

    // Ensure private message text was NOT leaked into guardian safety_events or get_reports
    $p1Events = httpRequest('GET', "{$baseUrl}/get_safety_events.php", null, ["Authorization: Bearer {$p1Token}"]);
    $p1Reports = httpRequest('GET', "{$baseUrl}/get_reports.php", null, ["Authorization: Bearer {$p1Token}"]);
    assertCase(
        'P6.18 Raw private chat text never exposed in safety_events or reports',
        !str_contains($p1Events['raw'], $secretText) && !str_contains($p1Reports['raw'], $secretText),
        'Secret message text appeared in guardian payload'
    );

    // Unrelated child (Deepraj) cannot query Aadi's report status; reporter Aadi can
    assertStatusCode('P6.19 Other child cannot read reporter\'s report status (403)', httpRequest('GET', "{$baseUrl}/get_report_status.php?report_id={$msgReportId}", null, ["Authorization: Bearer {$deeprajToken}"]), 403, 'FORBIDDEN_REPORT_ACCESS');
    assertStatusCode('P6.20 Reporter child can read own report status (200)', httpRequest('GET', "{$baseUrl}/get_report_status.php?report_id={$msgReportId}", null, ["Authorization: Bearer {$aadiToken}"]), 200);

    // Reporter identity privacy: P1 inspecting Aadi's external peer report or own child's report must never leak reporter_id field
    $hasRawReporterId = false;
    foreach ($p1Reports['json']['data']['reports'] ?? [] as $repRow) {
        if (array_key_exists('reporterId', $repRow) || array_key_exists('reporter_id', $repRow)) {
            $hasRawReporterId = true;
        }
    }
    assertCase('P6.21 get_reports.php omits raw reporterId for reviewer privacy', !$hasRawReporterId, $p1Reports['raw']);

    // Guardian review workflow & unrelated guardian isolation
    // Note: repUserRes is from Aadi against Shardul (P2's child), whereas repMsgRes involves only P1's children!
    assertStatusCode(
        'P6.22 Unrelated guardian (parent2) blocked from reviewing Aadi<->Deepraj report (403 FORBIDDEN_CHILD_ACCESS)',
        httpRequest('POST', "{$baseUrl}/update_report_status.php", [
            'reportId' => $msgReportId,
            'status' => 'under_review',
        ], ["Authorization: Bearer {$p2Token}"]),
        403,
        'FORBIDDEN_CHILD_ACCESS'
    );

    $updRep1 = httpRequest('POST', "{$baseUrl}/update_report_status.php", [
        'reportId' => $msgReportId,
        'status' => 'under_review',
        'reviewDecision' => 'acknowledged',
        'resolutionNotes' => 'Inspecting report signals',
    ], ["Authorization: Bearer {$p1Token}"]);
    assertCase(
        'P6.23 Linked guardian transitions report submitted -> under_review cleanly',
        $updRep1['status'] === 200 && (($updRep1['json']['data']['status'] ?? '') === 'under_review'),
        $updRep1['raw']
    );

    $updRep2 = httpRequest('POST', "{$baseUrl}/update_report_status.php", [
        'reportId' => $msgReportId,
        'status' => 'action_taken',
        'reviewDecision' => 'warning_issued',
        'resolutionNotes' => 'Guidance shared with both children',
    ], ["Authorization: Bearer {$p1Token}"]);
    assertCase(
        'P6.24 Linked guardian finalizes report with reviewDecision & notes cleanly',
        $updRep2['status'] === 200
            && (($updRep2['json']['data']['status'] ?? '') === 'action_taken')
            && (($updRep2['json']['data']['reviewDecision'] ?? '') === 'warning_issued'),
        $updRep2['raw']
    );

    // Safety event synced to resolved
    $p1EventsAfterRep = httpRequest('GET', "{$baseUrl}/get_safety_events.php", null, ["Authorization: Bearer {$p1Token}"]);
    $syncedEv = null;
    foreach ($p1EventsAfterRep['json']['data']['events'] ?? [] as $ev) {
        if (($ev['id'] ?? '') === $msgEventId) {
            $syncedEv = $ev;
        }
    }
    assertCase(
        'P6.25 Linked safety_event synced to status=resolved & reportStatus=action_taken',
        is_array($syncedEv) && ($syncedEv['status'] ?? '') === 'resolved' && ($syncedEv['reportStatus'] ?? '') === 'action_taken',
        json_encode($syncedEv)
    );

    assertStatusCode(
        'P6.26 Finalized report rejects invalid transition back to under_review (409 INVALID_STATUS_TRANSITION)',
        httpRequest('POST', "{$baseUrl}/update_report_status.php", [
            'reportId' => $msgReportId,
            'status' => 'under_review',
        ], ["Authorization: Bearer {$p1Token}"]),
        409,
        'INVALID_STATUS_TRANSITION'
    );

    // ------------------------------------------------------------------
    // 4. Blocking & Enforcement Across All Protected Features
    // ------------------------------------------------------------------
    $blkRes = httpRequest('POST', "{$baseUrl}/block_user.php", [
        'blockedUserId' => $deeprajId,
        'reason' => 'Phase6 block enforcement test',
    ], ["Authorization: Bearer {$aadiToken}"]);
    assertCase('P6.27 Aadi blocks Deepraj cleanly (200)', $blkRes['status'] === 200 && (($blkRes['json']['data']['status'] ?? '') === 'active'), $blkRes['raw']);

    // Friendship severed cleanly
    $aadiFriendsAfterBlk = httpRequest('GET', "{$baseUrl}/get_friends.php", null, ["Authorization: Bearer {$aadiToken}"]);
    assertCase('P6.28 Existing friendship severed when block created', $aadiFriendsAfterBlk['status'] === 200 && empty($aadiFriendsAfterBlk['json']['data']['friends']), $aadiFriendsAfterBlk['raw']);

    // Blocker sees blocked list; blocked user excluded from classmates directory
    $blkList = httpRequest('GET', "{$baseUrl}/get_blocked_users.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $cmList = httpRequest('GET', "{$baseUrl}/get_classmates.php", null, ["Authorization: Bearer {$deeprajToken}"]);
    $cmIds = array_map(static fn ($c) => $c['id'] ?? '', $cmList['json']['data']['classmates'] ?? []);
    assertCase(
        'P6.29 Blocked user listed in get_blocked_users.php & hidden from get_classmates.php',
        in_array($deeprajId, $blkList['json']['data']['blockedIds'] ?? [], true) && !in_array($aadiId, $cmIds, true),
        $blkList['raw']
    );

    // Attempted interactions after block: friend requests, messaging, profile, posts/likes/comments, stories/likes, files
    assertStatusCode('P6.30 Blocked user cannot send friend request (403 USER_BLOCKED)', httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $aadiId], ["Authorization: Bearer {$deeprajToken}"]), 403, 'USER_BLOCKED');
    assertStatusCode('P6.31 Blocked user cannot send message (403)', httpRequest('POST', "{$baseUrl}/send_message.php", ['receiverId' => $aadiId, 'text' => 'blocked msg'], ["Authorization: Bearer {$deeprajToken}"]), 403);
    assertStatusCode('P6.32 Blocked user cannot view restricted profile (403 USER_BLOCKED)', httpRequest('GET', "{$baseUrl}/get_child_profile.php?user_id={$aadiId}", null, ["Authorization: Bearer {$deeprajToken}"]), 403, 'USER_BLOCKED');
    assertStatusCode('P6.33 Blocked user cannot like blocker post (403 USER_BLOCKED)', httpRequest('POST', "{$baseUrl}/like_post.php", ['postId' => $aadiPostId], ["Authorization: Bearer {$deeprajToken}"]), 403, 'USER_BLOCKED');
    assertStatusCode('P6.34 Blocked user cannot comment on blocker post (403 USER_BLOCKED)', httpRequest('POST', "{$baseUrl}/add_comment.php", ['postId' => $aadiPostId, 'text' => 'hello'], ["Authorization: Bearer {$deeprajToken}"]), 403, 'USER_BLOCKED');
    assertStatusCode('P6.35 Blocked user cannot like blocker story (403 USER_BLOCKED)', httpRequest('POST', "{$baseUrl}/like_story.php", ['storyId' => $aadiStoryId], ["Authorization: Bearer {$deeprajToken}"]), 403, 'USER_BLOCKED');

    $deeprajPosts = httpRequest('GET', "{$baseUrl}/get_posts.php", null, ["Authorization: Bearer {$deeprajToken}"]);
    $deeprajPostIds = array_map(static fn ($p) => $p['id'] ?? '', $deeprajPosts['json']['data']['posts'] ?? []);
    $deeprajFiles = httpRequest('GET', "{$baseUrl}/get_files.php", null, ["Authorization: Bearer {$deeprajToken}"]);
    $deeprajFileNames = array_map(static fn ($f) => $f['name'] ?? '', $deeprajFiles['json']['data']['files'] ?? []);
    assertCase(
        'P6.36 Blocker posts & circle files filtered from blocked user feeds',
        !in_array($aadiPostId, $deeprajPostIds, true) && !in_array('Phase6_Homework.pdf', $deeprajFileNames, true),
        json_encode(['posts' => $deeprajPostIds, 'files' => $deeprajFileNames])
    );

    // Blocked user cannot unblock themselves
    assertStatusCode('P6.37 Blocked user cannot lift own block via unblock_user.php (404 BLOCK_NOT_FOUND)', httpRequest('POST', "{$baseUrl}/unblock_user.php", ['blockedUserId' => $aadiId], ["Authorization: Bearer {$deeprajToken}"]), 404, 'BLOCK_NOT_FOUND');

    // Blocker unblocks successfully, friendship does NOT auto-restore
    $unblkRes = httpRequest('POST', "{$baseUrl}/unblock_user.php", ['blockedUserId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    $aadiFriendsAfterUnblk = httpRequest('GET', "{$baseUrl}/get_friends.php", null, ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P6.38 Blocker unblocks cleanly without auto-restoring old friendship',
        $unblkRes['status'] === 200
            && (($unblkRes['json']['data']['status'] ?? '') === 'unblocked')
            && empty($aadiFriendsAfterUnblk['json']['data']['friends']),
        $unblkRes['raw']
    );

    // ------------------------------------------------------------------
    // 5. Guardian Restrictions & Atomic Safety Events
    // ------------------------------------------------------------------
    assertStatusCode(
        'P6.39 Unrelated guardian cannot create restriction on Aadi (403 FORBIDDEN_CHILD_ACCESS)',
        httpRequest('POST', "{$baseUrl}/restrict_contact.php", [
            'childId' => $aadiId,
            'contactId' => $shardulId,
            'reason' => 'Unauthorized',
        ], ["Authorization: Bearer {$p2Token}"]),
        403,
        'FORBIDDEN_CHILD_ACCESS'
    );

    $rcRes = httpRequest('POST', "{$baseUrl}/restrict_contact.php", [
        'childId' => $aadiId,
        'contactId' => $shardulId,
        'reason' => 'Phase6 restriction test',
    ], ["Authorization: Bearer {$p1Token}"]);
    $rcEventId = (string)($rcRes['json']['data']['event']['id'] ?? '');
    assertCase(
        'P6.40 Linked guardian creates restriction atomically with persistent safety_event',
        $rcRes['status'] === 200 && (($rcRes['json']['data']['status'] ?? '') === 'active') && $rcEventId !== '',
        $rcRes['raw']
    );

    // Enforced in friend requests!
    assertStatusCode('P6.41 Guardian restriction blocks friend request from restricted peer (403 CONTACT_RESTRICTED)', httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $aadiId], ["Authorization: Bearer {$shardulToken}"]), 403, 'CONTACT_RESTRICTED');

    // Update safety event workflow
    $evUpd = httpRequest('POST', "{$baseUrl}/update_safety_event.php", [
        'id' => $rcEventId,
        'status' => 'reviewed',
        'reviewDecision' => 'contact_restricted',
    ], ["Authorization: Bearer {$p1Token}"]);
    assertCase('P6.42 Linked guardian marks safety event reviewed (200)', $evUpd['status'] === 200 && (($evUpd['json']['data']['status'] ?? '') === 'reviewed'), $evUpd['raw']);

    // Unrelated guardian cannot lift restriction
    assertStatusCode(
        'P6.43 Unrelated guardian cannot lift Aadi\'s restriction (403 FORBIDDEN_CHILD_ACCESS)',
        httpRequest('POST', "{$baseUrl}/unrestrict_contact.php", [
            'childId' => $aadiId,
            'contactId' => $shardulId,
        ], ["Authorization: Bearer {$p2Token}"]),
        403,
        'FORBIDDEN_CHILD_ACCESS'
    );

    $unrcRes = httpRequest('POST', "{$baseUrl}/unrestrict_contact.php", [
        'childId' => $aadiId,
        'contactId' => $shardulId,
    ], ["Authorization: Bearer {$p1Token}"]);
    assertCase('P6.44 Linked guardian lifts restriction to lifted status cleanly', $unrcRes['status'] === 200 && (($unrcRes['json']['data']['status'] ?? '') === 'lifted'), $unrcRes['raw']);

} finally {
    try {
        $pdo->exec("UPDATE `users` SET `require_guardian_friend_approval` = 1 WHERE `role` = 'child'");
        $pdo->exec("DELETE FROM `reports` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `messages` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `comments` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `post_likes` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `posts` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `story_likes` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `stories` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `file_access_permissions` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `file_metadata` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `restricted_contacts` WHERE `created_at` >= " . $pdo->quote($testStart));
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
