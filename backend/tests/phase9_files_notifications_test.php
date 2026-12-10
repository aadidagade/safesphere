<?php
// backend/tests/phase9_files_notifications_test.php
// Automated Phase 9 Secure File Sharing & Persistent Notifications Test Suite.
// Usage:
//   1. Start PHP backend server: php -S 127.0.0.1:8000 -t backend
//   2. Run suite: php backend/tests/phase9_files_notifications_test.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/env.php';
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/helpers/domain.php';
require_once dirname(__DIR__) . '/helpers/notification_service.php';
require_once dirname(__DIR__) . '/helpers/storage_service.php';

$baseUrl = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:8000/api', '/');
$pdo = getDbConnection();

$passed = 0;
$failed = 0;
$createdSessionIds = [];
$tempFilesToClean = [];
$storageKeysToClean = [];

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

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $reqHeaders);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $bodyStr);
    }

    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    if ($resp === false) {
        return ['status' => 0, 'headers' => '', 'raw' => $err, 'json' => null];
    }

    $rawHeaders = substr($resp, 0, $headerSize);
    $rawBody = substr($resp, $headerSize);
    $json = json_decode($rawBody, true);
    return ['status' => $status, 'headers' => $rawHeaders, 'raw' => $rawBody, 'json' => $json];
}

function httpUploadMultipart(string $url, string $filePath, string $clientFilename, string $clientMime, array $fields = [], array $headers = []): array {
    $postFields = $fields;
    $postFields['file'] = new CURLFile($filePath, $clientMime, $clientFilename);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);

    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    if ($resp === false) {
        return ['status' => 0, 'headers' => '', 'raw' => $err, 'json' => null];
    }

    $rawHeaders = substr($resp, 0, $headerSize);
    $rawBody = substr($resp, $headerSize);
    $json = json_decode($rawBody, true);
    return ['status' => $status, 'headers' => $rawHeaders, 'raw' => $rawBody, 'json' => $json];
}

function assertCase(string $label, bool $condition, string $details = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($details !== '' ? " -> {$details}" : '') . "\n";
    }
}

function assertStatusCode(string $label, array $res, int $expectedStatus, ?string $expectedCode = null): void {
    $ok = ($res['status'] === $expectedStatus);
    if ($expectedCode !== null) {
        $ok = $ok && (($res['json']['code'] ?? '') === $expectedCode);
    }
    assertCase($label, $ok, "HTTP={$res['status']}, body=" . substr((string)$res['raw'], 0, 260));
}

function loginUser(string $baseUrl, string $username, string $password, string $role = 'child'): array {
    global $createdSessionIds;
    $res = httpRequest('POST', "{$baseUrl}/login.php", [
        'username' => $username,
        'password' => $password,
        'role' => $role,
    ]);
    if ($res['status'] !== 200 || empty($res['json']['data']['token'])) {
        throw new RuntimeException("Login failed for {$username}: HTTP {$res['status']} {$res['raw']}");
    }
    $token = (string)$res['json']['data']['token'];
    $sessId = (string)($res['json']['data']['session']['id'] ?? '');
    if ($sessId !== '') {
        $createdSessionIds[] = $sessId;
    }
    return ['token' => $token, 'user' => $res['json']['data']['user']];
}

function makeTempBinaryFile(string $bytes, string $suffix = '.tmp'): string {
    global $tempFilesToClean;
    $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ss_p9_' . bin2hex(random_bytes(5)) . $suffix;
    file_put_contents($path, $bytes);
    $tempFilesToClean[] = $path;
    return $path;
}

echo "==========================================================\n";
echo "SafeSphere Phase 9 File Sharing & Notifications Tests\n";
echo "Target: {$baseUrl}\n";
echo "==========================================================\n\n";

$testStart = (string)$pdo->query('SELECT NOW()')->fetchColumn();

try {
    $aadiLogin = loginUser($baseUrl, 'aadi', 'Aadi@123', 'child');
    $deeprajLogin = loginUser($baseUrl, 'deepraj', 'Deepraj@123', 'child');
    $shardulLogin = loginUser($baseUrl, 'shardul', 'Shardul@123', 'child');
    $p1Login = loginUser($baseUrl, 'parent1', 'Parent1@123', 'guardian');
    $p2Login = loginUser($baseUrl, 'parent2', 'Parent2@123', 'guardian');

    $aadiToken = $aadiLogin['token'];
    $deeprajToken = $deeprajLogin['token'];
    $shardulToken = $shardulLogin['token'];
    $p1Token = $p1Login['token'];
    $p2Token = $p2Login['token'];

    $aadiId = (string)$aadiLogin['user']['id'];
    $deeprajId = (string)$deeprajLogin['user']['id'];
    $shardulId = (string)$shardulLogin['user']['id'];
    $p1Id = (string)$p1Login['user']['id'];

    // Valid minimal payloads
    $validPdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    // Valid 1x1 PNG (67 bytes)
    $validPngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');

    $pdfPath = makeTempBinaryFile($validPdfBytes, '.pdf');
    $pngPath = makeTempBinaryFile($validPngBytes, '.png');
    $htmlSpoofPath = makeTempBinaryFile("<!DOCTYPE html><html><script>alert(1)</script></html>", '.pdf');
    $badPngPath = makeTempBinaryFile("\x89PNG\r\n\x1a\nCORRUPTED_DATA_NOT_AN_IMAGE", '.png');
    $svgPath = makeTempBinaryFile('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', '.svg');
    $emptyPath = makeTempBinaryFile('', '.pdf');

    // ------------------------------------------------------------------
    // PART A: File Upload, Validation, Storage & Access Control
    // ------------------------------------------------------------------
    assertStatusCode(
        'P9.1 Unauthenticated upload_file.php rejected (401)',
        httpUploadMultipart("{$baseUrl}/upload_file.php", $pdfPath, 'note.pdf', 'application/pdf'),
        401
    );
    assertStatusCode(
        'P9.2 Unauthenticated download_file.php rejected (401)',
        httpRequest('GET', "{$baseUrl}/download_file.php?id=file_fake123"),
        401
    );
    assertStatusCode(
        'P9.3 Unauthenticated delete_file.php rejected (401)',
        httpRequest('POST', "{$baseUrl}/delete_file.php", ['fileId' => 'file_fake123']),
        401
    );
    assertStatusCode(
        'P9.4 Guardian blocked from child-only upload_file.php (403 FORBIDDEN_ROLE)',
        httpUploadMultipart("{$baseUrl}/upload_file.php", $pdfPath, 'note.pdf', 'application/pdf', [], ["Authorization: Bearer {$p1Token}"]),
        403,
        'FORBIDDEN_ROLE'
    );
    assertStatusCode(
        'P9.5 SVG/HTML upload rejected even with spoofed MIME (400 UNSUPPORTED_FILE_TYPE)',
        httpUploadMultipart("{$baseUrl}/upload_file.php", $svgPath, 'diagram.svg', 'application/pdf', [], ["Authorization: Bearer {$aadiToken}"]),
        400,
        'UNSUPPORTED_FILE_TYPE'
    );
    assertStatusCode(
        'P9.6 HTML disguised as .pdf rejected by finfo MIME verification (400 MIME_TYPE_MISMATCH)',
        httpUploadMultipart("{$baseUrl}/upload_file.php", $htmlSpoofPath, 'homework.pdf', 'application/pdf', [], ["Authorization: Bearer {$aadiToken}"]),
        400,
        'MIME_TYPE_MISMATCH'
    );
    assertStatusCode(
        'P9.7 Corrupted image bytes rejected cleanly (400)',
        httpUploadMultipart("{$baseUrl}/upload_file.php", $badPngPath, 'broken.png', 'image/png', [], ["Authorization: Bearer {$aadiToken}"]),
        400
    );
    assertStatusCode(
        'P9.8 Empty file rejected cleanly (400 EMPTY_FILE)',
        httpUploadMultipart("{$baseUrl}/upload_file.php", $emptyPath, 'empty.pdf', 'application/pdf', [], ["Authorization: Bearer {$aadiToken}"]),
        400,
        'EMPTY_FILE'
    );

    // Oversized file check using storage helper boundary (> getMaxUploadBytes)
    $oversizeBytes = getMaxUploadBytes() + 1024;
    $bigPath = makeTempBinaryFile(str_repeat('A', $oversizeBytes), '.txt');
    $bigRes = httpUploadMultipart("{$baseUrl}/upload_file.php", $bigPath, 'huge.txt', 'text/plain', [], ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P9.8b Oversized upload exceeding limit rejected cleanly (413 FILE_TOO_LARGE)',
        $bigRes['status'] === 413 && (($bigRes['json']['code'] ?? '') === 'FILE_TOO_LARGE'),
        $bigRes['raw']
    );

    // Valid private PDF upload with adversarial traversal filename -> randomized server key & private storage outside backend web root
    $privUp = httpUploadMultipart(
        "{$baseUrl}/upload_file.php",
        $pdfPath,
        '../../etc/secret_notes.pdf',
        'application/octet-stream',
        ['course' => 'Math Vault', 'visibility' => 'private', 'sourceContext' => 'vault'],
        ["Authorization: Bearer {$aadiToken}"]
    );
    $privFileId = (string)($privUp['json']['data']['file']['id'] ?? '');
    $privRow = $pdo->query("SELECT * FROM `file_metadata` WHERE `id` = " . $pdo->quote($privFileId))->fetch(PDO::FETCH_ASSOC);
    if (!empty($privRow['storage_key'])) {
        $storageKeysToClean[] = (string)$privRow['storage_key'];
    }
    $driver = getFileStorageDriver();
    $storageRoot = $driver instanceof LocalPrivateStorageDriver ? str_replace('\\', '/', $driver->getRootDir()) : '';
    $backendRoot = str_replace('\\', '/', dirname(__DIR__));
    assertCase(
        'P9.9 Private PDF uploaded to isolated private_storage outside backend root with randomized key & honest not_scanned status',
        $privUp['status'] === 201
            && $privFileId !== ''
            && !empty($privRow['storage_key'])
            && !str_contains((string)$privRow['storage_key'], 'secret_notes')
            && !str_contains((string)$privRow['storage_key'], '..')
            && ($privRow['mime_type'] ?? '') === 'application/pdf'
            && ($privRow['scan_status'] ?? '') === 'not_scanned'
            && ($privUp['json']['data']['file']['scanConfigured'] ?? true) === false
            && $driver->exists((string)$privRow['storage_key'])
            && $storageRoot !== '' && !str_starts_with($storageRoot, $backendRoot)
            && !str_contains($privUp['raw'], 'private_storage')
            && !str_contains($privUp['raw'], (string)$privRow['storage_key']),
        json_encode(['res' => $privUp['json'], 'row' => $privRow, 'root' => $storageRoot])
    );

    // Malware scanner adapter interface check (unconfigured stays not_scanned; configured infected triggers quarantine block)
    $defaultScannerOut = getMalwareScanner()->scanFile($pdfPath, 'application/pdf');
    $customScannerOut = (new CallableMalwareScanner(static fn () => ['configured' => true, 'status' => 'infected', 'scanner' => 'test_av', 'detail' => 'EICAR test']))
        ->scanFile($pdfPath, 'application/pdf');
    $qFileId = 'file_quar_' . bin2hex(random_bytes(4));
    $pdo->prepare("INSERT INTO `file_metadata` (`id`, `owner_id`, `original_name`, `storage_key`, `mime_type`, `file_type`, `size_bytes`, `visibility`, `status`, `scan_status`) VALUES (?, ?, 'bad.txt', ?, 'text/plain', 'doc', 10, 'circle', 'quarantined', 'quarantined')")
        ->execute([$qFileId, $aadiId, $privRow['storage_key']]);
    $qDl = httpRequest('GET', "{$baseUrl}/download_file.php?id={$qFileId}", null, ["Authorization: Bearer {$aadiToken}"]);
    $pdo->prepare("DELETE FROM `file_metadata` WHERE `id` = ?")->execute([$qFileId]);
    assertCase(
        'P9.10 Malware scanner adapter reports not_scanned when unconfigured & quarantined file download is blocked (403 FILE_QUARANTINED)',
        ($defaultScannerOut['configured'] ?? true) === false
            && ($defaultScannerOut['status'] ?? '') === 'not_scanned'
            && ($customScannerOut['status'] ?? '') === 'infected'
            && $qDl['status'] === 403
            && (($qDl['json']['code'] ?? '') === 'FILE_QUARANTINED'),
        json_encode(['default' => $defaultScannerOut, 'dl' => $qDl['status'], 'raw' => $qDl['raw']])
    );

    // Private file access checks
    $ownDl = httpRequest('GET', "{$baseUrl}/download_file.php?id={$privFileId}", null, ["Authorization: Bearer {$aadiToken}"]);
    $deepPrivDl = httpRequest('GET', "{$baseUrl}/download_file.php?id={$privFileId}", null, ["Authorization: Bearer {$deeprajToken}"]);
    $shardPrivDl = httpRequest('GET', "{$baseUrl}/download_file.php?id={$privFileId}", null, ["Authorization: Bearer {$shardulToken}"]);
    $p1PrivDl = httpRequest('GET', "{$baseUrl}/download_file.php?id={$privFileId}", null, ["Authorization: Bearer {$p1Token}"]);
    assertCase(
        'P9.11 Owner downloads private PDF bytes with nosniff header (200), others blocked (403)',
        $ownDl['status'] === 200
            && $ownDl['raw'] === $validPdfBytes
            && stripos($ownDl['headers'], 'X-Content-Type-Options: nosniff') !== false
            && $deepPrivDl['status'] === 403
            && $shardPrivDl['status'] === 403
            && $p1PrivDl['status'] === 403,
        "own={$ownDl['status']} deep={$deepPrivDl['status']} shard={$shardPrivDl['status']} p1={$p1PrivDl['status']}"
    );

    // Make Aadi & Deepraj friends (set policy=0 temporarily so direct accept activates cleanly)
    $pdo->prepare("UPDATE `users` SET `require_guardian_friend_approval` = 0 WHERE `id` = ?")->execute([$deeprajId]);
    $frRes = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $deeprajId, 'note' => 'Study partner'], ["Authorization: Bearer {$aadiToken}"]);
    $frId = (string)($frRes['json']['data']['request']['id'] ?? $frRes['json']['data']['requestId'] ?? '');
    $accRes = httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $frId], ["Authorization: Bearer {$deeprajToken}"]);
    $pdo->prepare("UPDATE `users` SET `require_guardian_friend_approval` = 1 WHERE `id` = ?")->execute([$deeprajId]);

    // Chat PNG upload + message attachment linkage
    $chatUp = httpUploadMultipart(
        "{$baseUrl}/upload_file.php",
        $pngPath,
        'science_chart.png',
        'image/png',
        ['course' => 'Biology Chat', 'visibility' => 'shared_friends', 'sourceContext' => 'chat', 'recipientId' => $deeprajId],
        ["Authorization: Bearer {$aadiToken}"]
    );
    $chatFileId = (string)($chatUp['json']['data']['file']['id'] ?? '');
    $chatStorageKey = (string)$pdo->query("SELECT `storage_key` FROM `file_metadata` WHERE `id` = " . $pdo->quote($chatFileId))->fetchColumn();
    if ($chatStorageKey !== '') {
        $storageKeysToClean[] = $chatStorageKey;
    }

    // Outsider Shardul cannot steal Aadi's fileId onto a post or message
    assertStatusCode(
        'P9.12a Non-owner cannot attach another user fileId onto post (403 FORBIDDEN_RESOURCE_OWNER)',
        httpRequest('POST', "{$baseUrl}/create_post.php", ['content' => 'Steal attempt', 'attachment' => ['fileId' => $chatFileId]], ["Authorization: Bearer {$shardulToken}"]),
        403,
        'FORBIDDEN_RESOURCE_OWNER'
    );

    $msgRes = httpRequest('POST', "{$baseUrl}/send_message.php", [
        'receiverId' => $deeprajId,
        'text' => 'Check this diagram!',
        'attachment' => ['fileId' => $chatFileId, 'course' => 'Biology Chat'],
    ], ["Authorization: Bearer {$aadiToken}"]);

    $deepDlChat = httpRequest('GET', "{$baseUrl}/download_file.php?id={$chatFileId}", null, ["Authorization: Bearer {$deeprajToken}"]);
    $shardDlChat = httpRequest('GET', "{$baseUrl}/download_file.php?id={$chatFileId}", null, ["Authorization: Bearer {$shardulToken}"]);
    $p1DlChat = httpRequest('GET', "{$baseUrl}/download_file.php?id={$chatFileId}", null, ["Authorization: Bearer {$p1Token}"]);
    assertCase(
        'P9.12b Friend downloads chat PNG attachment (200 exact bytes); non-friend & guardian blocked from private chat attachment (403)',
        $chatUp['status'] === 201
            && $msgRes['status'] === 201
            && ($msgRes['json']['data']['message']['attachment']['hasBinary'] ?? false) === true
            && $deepDlChat['status'] === 200
            && $deepDlChat['raw'] === $validPngBytes
            && $shardDlChat['status'] === 403
            && $p1DlChat['status'] === 403,
        json_encode(['msg' => $msgRes['status'], 'deep' => $deepDlChat['status'], 'shard' => $shardDlChat['status'], 'p1' => $p1DlChat['status']])
    );

    // Block user revokes access to shared file cleanly
    $blockRes = httpRequest('POST', "{$baseUrl}/block_user.php", ['blockedUserId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    $blockedDl = httpRequest('GET', "{$baseUrl}/download_file.php?id={$chatFileId}", null, ["Authorization: Bearer {$deeprajToken}"]);
    $unblockRes = httpRequest('POST', "{$baseUrl}/unblock_user.php", ['blockedUserId' => $deeprajId], ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P9.13 Blocking user prevents downloading shared files (403 USER_BLOCKED)',
        $blockRes['status'] === 200 && $blockedDl['status'] === 403 && (($blockedDl['json']['code'] ?? '') === 'USER_BLOCKED') && $unblockRes['status'] === 200,
        $blockedDl['raw']
    );

    // Post attachment upload & circle download
    $postUp = httpUploadMultipart(
        "{$baseUrl}/upload_file.php",
        $pdfPath,
        'solar_system.pdf',
        'application/pdf',
        ['course' => 'Astronomy', 'visibility' => 'circle', 'sourceContext' => 'post'],
        ["Authorization: Bearer {$aadiToken}"]
    );
    $postFileId = (string)($postUp['json']['data']['file']['id'] ?? '');
    $postStorageKey = (string)$pdo->query("SELECT `storage_key` FROM `file_metadata` WHERE `id` = " . $pdo->quote($postFileId))->fetchColumn();
    if ($postStorageKey !== '') {
        $storageKeysToClean[] = $postStorageKey;
    }
    $postRes = httpRequest('POST', "{$baseUrl}/create_post.php", [
        'content' => 'My solar system project PDF!',
        'attachment' => ['fileId' => $postFileId, 'course' => 'Astronomy'],
    ], ["Authorization: Bearer {$aadiToken}"]);
    $getPostsRes = httpRequest('GET', "{$baseUrl}/get_posts.php", null, ["Authorization: Bearer {$deeprajToken}"]);
    $postFound = null;
    foreach ($getPostsRes['json']['data']['posts'] ?? [] as $p) {
        if (($p['id'] ?? '') === ($postRes['json']['data']['post']['id'] ?? '')) {
            $postFound = $p;
            break;
        }
    }
    $circleDl = httpRequest('GET', "{$baseUrl}/download_file.php?id={$postFileId}", null, ["Authorization: Bearer {$shardulToken}"]);
    assertCase(
        'P9.14 Post attachment links binary file metadata & allows authorized circle download cleanly',
        $postRes['status'] === 201
            && ($postFound['attachment']['fileId'] ?? '') === $postFileId
            && ($postFound['attachment']['hasBinary'] ?? false) === true
            && $circleDl['status'] === 200
            && $circleDl['raw'] === $validPdfBytes,
        json_encode(['post' => $postFound, 'dl' => $circleDl['status']])
    );

    // Delete file permissions & physical blob removal
    assertStatusCode(
        'P9.15a Non-owner cannot delete another child uploaded file (403 FORBIDDEN_RESOURCE_OWNER)',
        httpRequest('POST', "{$baseUrl}/delete_file.php", ['fileId' => $privFileId], ["Authorization: Bearer {$deeprajToken}"]),
        403,
        'FORBIDDEN_RESOURCE_OWNER'
    );
    $delRes = httpRequest('POST', "{$baseUrl}/delete_file.php", ['fileId' => $privFileId], ["Authorization: Bearer {$aadiToken}"]);
    $afterDelDl = httpRequest('GET', "{$baseUrl}/download_file.php?id={$privFileId}", null, ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P9.15b Owner delete removes physical blob from private storage & blocks subsequent downloads (404)',
        $delRes['status'] === 200
            && ($delRes['json']['data']['deleted'] ?? false) === true
            && !$driver->exists((string)$privRow['storage_key'])
            && $afterDelDl['status'] === 404,
        json_encode(['del' => $delRes['json'], 'afterDl' => $afterDelDl['status']])
    );

    // ------------------------------------------------------------------
    // PART B & C: Persistent Notifications & Channel Delivery Service
    // ------------------------------------------------------------------
    assertStatusCode(
        'P9.16a Unauthenticated get_unread_notifications_count.php rejected (401)',
        httpRequest('GET', "{$baseUrl}/get_unread_notifications_count.php"),
        401
    );
    assertStatusCode(
        'P9.16b Unauthenticated delete_notification.php rejected (401)',
        httpRequest('POST', "{$baseUrl}/delete_notification.php", ['notificationId' => 'notif_fake']),
        401
    );

    // Test NotificationDispatcher abstraction across in_app + mocked email/sms/push
    $dispatcher = new NotificationDispatcher($pdo);
    $dispatchOut = $dispatcher->dispatchNotification([
        'recipientId' => $aadiId,
        'actorUserId' => $p1Id,
        'type' => 'guardian_alert',
        'title' => 'Delivery Abstraction Check',
        'body' => 'Testing real in-app + mocked external adapters.',
        'referenceType' => 'system',
        'referenceId' => 'p9_dispatch',
        'destination' => 'parent1@example.com',
    ], ['in_app', 'email', 'push']);
    $smsMock = $dispatcher->dispatchNotification([
        'recipientId' => $p1Id,
        'destination' => '+919876543210',
    ], ['sms']);
    assertCase(
        'P9.17 NotificationDispatcher persists real in_app DB row & runs mocked external email/sms/push adapters cleanly',
        ($dispatchOut['in_app']['ok'] ?? false) === true
            && ($dispatchOut['in_app']['isSimulated'] ?? true) === false
            && ($dispatchOut['email']['status'] ?? '') === 'simulated'
            && ($dispatchOut['email']['isSimulated'] ?? false) === true
            && ($dispatchOut['push']['status'] ?? '') === 'simulated'
            && ($smsMock['sms']['status'] ?? '') === 'simulated',
        json_encode(['multi' => $dispatchOut, 'sms' => $smsMock])
    );

    // Produce guardian_approval_required + friend_accepted + report_update + guardian_alert lifecycle notifications
    $fr2 = httpRequest('POST', "{$baseUrl}/send_friend_request.php", ['receiverId' => $shardulId], ["Authorization: Bearer {$aadiToken}"]);
    $fr2Id = (string)($fr2['json']['data']['request']['id'] ?? $fr2['json']['data']['requestId'] ?? '');
    httpRequest('POST', "{$baseUrl}/accept_friend_request.php", ['requestId' => $fr2Id], ["Authorization: Bearer {$shardulToken}"]);
    httpRequest('POST', "{$baseUrl}/approve_friend_request_parent.php", ['requestId' => $fr2Id], ["Authorization: Bearer {$p2Token}"]);

    // Child safety event triggers guardian_alert on parent1
    httpRequest('POST', "{$baseUrl}/create_safety_event.php", [
        'type' => 'contextual_risk',
        'title' => 'High-Risk Privacy Signal',
        'category' => 'Personal Information Inquiries',
        'detail' => 'Detected risky inquiry signal.',
        'severity' => 'high',
    ], ["Authorization: Bearer {$aadiToken}"]);

    // Verify notification ownership & unread counts
    $aadiNotifs = httpRequest('GET', "{$baseUrl}/get_notifications.php?filter=active", null, ["Authorization: Bearer {$aadiToken}"]);
    $aadiCountRes = httpRequest('GET', "{$baseUrl}/get_unread_notifications_count.php", null, ["Authorization: Bearer {$aadiToken}"]);
    $p2Notifs = httpRequest('GET', "{$baseUrl}/get_notifications.php?filter=active", null, ["Authorization: Bearer {$p2Token}"]);
    $p1Notifs = httpRequest('GET', "{$baseUrl}/get_notifications.php?filter=active", null, ["Authorization: Bearer {$p1Token}"]);

    $aadiNotifList = $aadiNotifs['json']['data']['notifications'] ?? [];
    $firstAadiNotifId = (string)($aadiNotifList[0]['id'] ?? '');
    $hasFriendAccepted = false;
    foreach ($aadiNotifList as $n) {
        if (($n['rawType'] ?? '') === 'friend_accepted') {
            $hasFriendAccepted = true;
        }
    }
    $hasApprovalReqP2 = false;
    foreach ($p2Notifs['json']['data']['notifications'] ?? [] as $n) {
        if (($n['rawType'] ?? '') === 'guardian_approval_required') {
            $hasApprovalReqP2 = true;
        }
    }
    $hasGuardianAlertP1 = false;
    foreach ($p1Notifs['json']['data']['notifications'] ?? [] as $n) {
        if (($n['rawType'] ?? '') === 'guardian_alert') {
            $hasGuardianAlertP1 = true;
        }
    }
    assertCase(
        'P9.18 Lifecycle notifications (friend_accepted, guardian_approval_required, guardian_alert) persisted accurately',
        $hasFriendAccepted && $hasApprovalReqP2 && $hasGuardianAlertP1 && ($aadiCountRes['json']['data']['unreadCount'] ?? 0) >= 2,
        json_encode(['aadiCount' => $aadiCountRes['json'], 'friendAcc' => $hasFriendAccepted, 'p2Approval' => $hasApprovalReqP2, 'p1Alert' => $hasGuardianAlertP1])
    );

    // Ownership isolation on mark/archive/delete
    assertStatusCode(
        'P9.19a Another user cannot mark Aadi notification read (403 FORBIDDEN_RESOURCE_OWNER)',
        httpRequest('POST', "{$baseUrl}/mark_notifications_read.php", ['notificationId' => $firstAadiNotifId], ["Authorization: Bearer {$deeprajToken}"]),
        403,
        'FORBIDDEN_RESOURCE_OWNER'
    );
    assertStatusCode(
        'P9.19b Another user cannot delete/archive Aadi notification (403 FORBIDDEN_RESOURCE_OWNER)',
        httpRequest('POST', "{$baseUrl}/delete_notification.php", ['notificationId' => $firstAadiNotifId, 'mode' => 'delete'], ["Authorization: Bearer {$deeprajToken}"]),
        403,
        'FORBIDDEN_RESOURCE_OWNER'
    );

    // Single read, archive filter, delete, and mark-all-read
    $beforeUnread = (int)($aadiCountRes['json']['data']['unreadCount'] ?? 0);
    $singleReadRes = httpRequest('POST', "{$baseUrl}/mark_notifications_read.php", ['notificationId' => $firstAadiNotifId], ["Authorization: Bearer {$aadiToken}"]);
    $afterSingleUnread = (int)($singleReadRes['json']['data']['unreadCount'] ?? -1);

    $archRes = httpRequest('POST', "{$baseUrl}/delete_notification.php", ['notificationId' => $firstAadiNotifId, 'mode' => 'archive'], ["Authorization: Bearer {$aadiToken}"]);
    $archList = httpRequest('GET', "{$baseUrl}/get_notifications.php?filter=archived", null, ["Authorization: Bearer {$aadiToken}"]);
    $foundInArchive = false;
    foreach ($archList['json']['data']['notifications'] ?? [] as $n) {
        if (($n['id'] ?? '') === $firstAadiNotifId && ($n['archived'] ?? false) === true) {
            $foundInArchive = true;
        }
    }

    $delNotifRes = httpRequest('POST', "{$baseUrl}/delete_notification.php", ['notificationId' => $firstAadiNotifId, 'mode' => 'delete'], ["Authorization: Bearer {$aadiToken}"]);
    $archAfterDel = httpRequest('GET', "{$baseUrl}/get_notifications.php?filter=archived", null, ["Authorization: Bearer {$aadiToken}"]);
    $stillInArchive = false;
    foreach ($archAfterDel['json']['data']['notifications'] ?? [] as $n) {
        if (($n['id'] ?? '') === $firstAadiNotifId) {
            $stillInArchive = true;
        }
    }

    $markAllRes = httpRequest('POST', "{$baseUrl}/mark_notifications_read.php", [], ["Authorization: Bearer {$aadiToken}"]);
    $finalUnreadRes = httpRequest('GET', "{$baseUrl}/get_unread_notifications_count.php", null, ["Authorization: Bearer {$aadiToken}"]);

    assertCase(
        'P9.20 Mark-one-read, archive, delete, and mark-all-read keep unreadCount & views consistent',
        $singleReadRes['status'] === 200
            && $afterSingleUnread === ($beforeUnread - 1)
            && $archRes['status'] === 200
            && $foundInArchive
            && $delNotifRes['status'] === 200
            && !$stillInArchive
            && $markAllRes['status'] === 200
            && ((int)($finalUnreadRes['json']['data']['unreadCount'] ?? -1)) === 0,
        json_encode(['before' => $beforeUnread, 'afterSingle' => $afterSingleUnread, 'foundArch' => $foundInArchive, 'stillArch' => $stillInArchive, 'finalUnread' => $finalUnreadRes['json']])
    );

} finally {
    foreach ($tempFilesToClean as $tf) {
        if (is_file($tf)) {
            @unlink($tf);
        }
    }
    try {
        $drv = getFileStorageDriver();
        foreach ($storageKeysToClean as $sk) {
            $drv->delete($sk);
        }
    } catch (Throwable $e) {
        // Ignore
    }
    try {
        $pdo->exec("UPDATE `users` SET `require_guardian_friend_approval` = 1 WHERE `role` = 'child'");
        $pdo->exec("DELETE FROM `notifications` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `safety_events` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `user_blocks` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `messages` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `posts` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `file_access_permissions` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `file_metadata` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `friends` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `friend_requests` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `audit_logs` WHERE `created_at` >= " . $pdo->quote($testStart));
        foreach ($createdSessionIds as $sessId) {
            $pdo->prepare('DELETE FROM `user_sessions` WHERE `id` = ?')->execute([$sessId]);
        }
    } catch (Throwable $cleanupErr) {
        fwrite(STDERR, "Cleanup warning: {$cleanupErr->getMessage()}\n");
    }
}

echo "\n----------------------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "----------------------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
