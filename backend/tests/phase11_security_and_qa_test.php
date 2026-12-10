<?php
// backend/tests/phase11_security_and_qa_test.php
// Automated Phase 11 Security Audit, Abuse Resilience & Full Workflow QA Test Suite.
// Usage:
//   1. Start PHP backend server: php -S 127.0.0.1:8000 -t backend
//   2. Run suite: php backend/tests/phase11_security_and_qa_test.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/env.php';
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/helpers/rate_limit.php';

$baseUrl = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:8000/api', '/');
$pdo = getDbConnection();

$passed = 0;
$failed = 0;
$createdSessionIds = [];
$createdUserIds = [];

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
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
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
    return ['status' => $status, 'headers' => $rawHeaders, 'raw' => $rawBody, 'json' => json_decode($rawBody, true)];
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

function loginUser(string $baseUrl, string $username, string $password, string $role): array {
    global $createdSessionIds;
    $res = httpRequest('POST', "{$baseUrl}/login.php", [
        'username' => $username,
        'password' => $password,
        'role' => $role,
    ]);
    if ($res['status'] !== 200 || empty($res['json']['data']['token'])) {
        throw new RuntimeException("Login failed for {$username}: {$res['raw']}");
    }
    $sessId = (string)($res['json']['data']['session']['id'] ?? '');
    if ($sessId !== '') {
        $createdSessionIds[] = $sessId;
    }
    return ['token' => (string)$res['json']['data']['token'], 'user' => $res['json']['data']['user']];
}

echo "==============================================================\n";
echo "SafeSphere Phase 11 Security Audit & QA Integration Tests\n";
echo "Target: {$baseUrl}\n";
echo "==============================================================\n\n";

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

    // 1. SQL Injection Tests
    $sqliLogin = httpRequest('POST', "{$baseUrl}/login.php", [
        'username' => "aadi' OR '1'='1' -- ",
        'password' => "' OR '1'='1",
        'role' => 'child',
    ]);
    $sqliProfile = httpRequest('GET', "{$baseUrl}/get_child_profile.php?user_id=" . urlencode("usr_student_aadi' OR 1=1--"), null, ["Authorization: Bearer {$shardulToken}"]);
    $sqliCode = httpRequest('GET', "{$baseUrl}/validate_code.php?code=" . urlencode("SAFE-1' OR 1=1--"));
    $sqliCodeLong = httpRequest('GET', "{$baseUrl}/validate_code.php?code=" . urlencode("SAFE-1001' UNION SELECT 1,2--"));
    assertCase(
        'P11.1 SQL injection attempts fail safely without SQL error leaks',
        $sqliLogin['status'] === 401
            && $sqliProfile['status'] === 400
            && ($sqliCode['status'] === 200 && ($sqliCode['json']['data']['valid'] ?? true) === false)
            && $sqliCodeLong['status'] === 400
            && !str_contains($sqliLogin['raw'] . $sqliProfile['raw'] . $sqliCode['raw'] . $sqliCodeLong['raw'], 'SQLSTATE')
            && !str_contains($sqliLogin['raw'] . $sqliProfile['raw'] . $sqliCode['raw'] . $sqliCodeLong['raw'], 'PDOException'),
        json_encode(['login' => $sqliLogin['status'], 'prof' => $sqliProfile['status'], 'code' => $sqliCode['json']])
    );

    // 2. XSS payload stored cleanly without raw HTML execution or JSON leakage; Content-Type stays application/json + nosniff
    $xssPayload = '<script>window.__xss=1</script><img src=x onerror=alert(1)>';
    $xssPost = httpRequest('POST', "{$baseUrl}/create_post.php", ['content' => $xssPayload], ["Authorization: Bearer {$aadiToken}"]);
    assertCase(
        'P11.2 XSS payload in post returns strict JSON + X-Content-Type-Options: nosniff',
        $xssPost['status'] === 201
            && stripos($xssPost['headers'], 'Content-Type: application/json') !== false
            && stripos($xssPost['headers'], 'X-Content-Type-Options: nosniff') !== false
            && ($xssPost['json']['data']['post']['content'] ?? '') === $xssPayload,
        "status={$xssPost['status']}"
    );

    // 3. CORS Security Checks (no wildcard *, untrusted OPTIONS rejected)
    $untrustedCors = httpRequest('OPTIONS', "{$baseUrl}/me.php", null, ['Origin: https://evil.attacker.example']);
    $trustedCors = httpRequest('OPTIONS', "{$baseUrl}/me.php", null, ['Origin: http://localhost:3000']);
    assertCase(
        'P11.3 Untrusted CORS Origin blocked (403); trusted Origin allowed cleanly without wildcard *',
        $untrustedCors['status'] === 403
            && stripos($untrustedCors['headers'], 'Access-Control-Allow-Origin: *') === false
            && $trustedCors['status'] === 204
            && stripos($trustedCors['headers'], 'Access-Control-Allow-Origin: http://localhost:3000') !== false,
        "untrusted={$untrustedCors['status']}, trusted={$trustedCors['status']}"
    );

    // 4. CSRF Referer & Origin checks on cookie-authenticated mutations
    $cookieLogin = httpRequest('POST', "{$baseUrl}/login.php", ['username' => 'deepraj', 'password' => 'Deepraj@123', 'role' => 'child']);
    preg_match('/Set-Cookie:\s*(safesphere_session=[^;\r\n]+)/i', $cookieLogin['headers'], $mCookie);
    $cookiePair = $mCookie[1] ?? '';
    $csrfBadOrigin = httpRequest('POST', "{$baseUrl}/create_post.php", ['content' => 'csrf'], ["Cookie: {$cookiePair}", 'Origin: https://evil.example']);
    $csrfBadReferer = httpRequest('POST', "{$baseUrl}/create_post.php", ['content' => 'csrf'], ["Cookie: {$cookiePair}", 'Referer: https://evil.example/attack.html']);
    assertCase(
        'P11.4 Cookie-authenticated CSRF blocked on untrusted Origin OR Referer (403 CSRF_ORIGIN_FORBIDDEN)',
        $cookiePair !== ''
            && $csrfBadOrigin['status'] === 403 && (($csrfBadOrigin['json']['code'] ?? '') === 'CSRF_ORIGIN_FORBIDDEN')
            && $csrfBadReferer['status'] === 403 && (($csrfBadReferer['json']['code'] ?? '') === 'CSRF_ORIGIN_FORBIDDEN'),
        json_encode(['origin' => $csrfBadOrigin['json'], 'ref' => $csrfBadReferer['json']])
    );

    // 5. Inactive / Suspended User Session Immediate Invalidation
    $pdo->prepare("UPDATE `users` SET `account_status` = 'suspended' WHERE `id` = ?")->execute([$shardulId]);
    $suspendedMe = httpRequest('GET', "{$baseUrl}/me.php", null, ["Authorization: Bearer {$shardulToken}"]);
    $suspendedLogin = httpRequest('POST', "{$baseUrl}/login.php", ['username' => 'shardul', 'password' => 'Shardul@123', 'role' => 'child']);
    $pdo->prepare("UPDATE `users` SET `account_status` = 'active' WHERE `id` = ?")->execute([$shardulId]);
    assertCase(
        'P11.5 Suspended account immediately loses existing session & cannot log in',
        $suspendedMe['status'] === 401 && $suspendedLogin['status'] === 401,
        "me={$suspendedMe['status']} login={$suspendedLogin['status']}"
    );

    // 6. Brute-force login rate limiting (5 failed attempts -> 6th blocked with HTTP 429 RATE_LIMIT_EXCEEDED)
    $bruteUser = 'brute_target_' . bin2hex(random_bytes(3));
    $got429 = false;
    $lastBrute = null;
    for ($i = 1; $i <= 7; $i++) {
        $lastBrute = httpRequest('POST', "{$baseUrl}/login.php", [
            'username' => $bruteUser,
            'password' => 'WrongPass!' . $i,
            'role' => 'child',
        ]);
        if ($lastBrute['status'] === 429 && (($lastBrute['json']['code'] ?? '') === 'RATE_LIMIT_EXCEEDED')) {
            $got429 = true;
            break;
        }
    }
    assertCase(
        'P11.6 Brute-force login throttling locks out after repeated failures (429 RATE_LIMIT_EXCEEDED + Retry-After)',
        $got429 && stripos((string)($lastBrute['headers'] ?? ''), 'Retry-After:') !== false,
        json_encode($lastBrute['json'] ?? $lastBrute)
    );

    // 7. Family code enumeration rate limit check (20 hits allowed, 21st returns 429)
    // Clear existing IP bucket first to make threshold deterministic in repeated runs
    clearRateLimitBucket($pdo, buildRateLimitBucketKey('validate_code_ip', '127.0.0.1'));
    $codeGot429 = false;
    for ($i = 1; $i <= 22; $i++) {
        $cRes = httpRequest('GET', "{$baseUrl}/validate_code.php?code=SAFE-9999");
        if ($cRes['status'] === 429) {
            $codeGot429 = true;
            break;
        }
    }
    clearRateLimitBucket($pdo, buildRateLimitBucketKey('validate_code_ip', '127.0.0.1'));
    assertCase('P11.7 Family code validation enforces brute-force rate limiting (429 RATE_LIMIT_EXCEEDED)', $codeGot429);

    // 8. IDOR & Privacy Leakage Scan Across Major Endpoints
    $leakCheckResps = [
        httpRequest('GET', "{$baseUrl}/me.php", null, ["Authorization: Bearer {$aadiToken}"]),
        httpRequest('GET', "{$baseUrl}/get_classmates.php", null, ["Authorization: Bearer {$aadiToken}"]),
        httpRequest('GET', "{$baseUrl}/get_posts.php", null, ["Authorization: Bearer {$aadiToken}"]),
        httpRequest('GET', "{$baseUrl}/get_guardian_overview.php", null, ["Authorization: Bearer {$p1Token}"]),
        httpRequest('GET', "{$baseUrl}/get_guardian_activity.php", null, ["Authorization: Bearer {$p1Token}"]),
        httpRequest('GET', "{$baseUrl}/get_safety_analysis_status.php", null, ["Authorization: Bearer {$p1Token}"]),
    ];
    $noSecretLeaks = true;
    foreach ($leakCheckResps as $resp) {
        $raw = $resp['raw'];
        if (
            str_contains($raw, 'password_hash')
            || str_contains($raw, 'token_hash')
            || str_contains($raw, '$2y$10$')
            || str_contains($raw, 'private_storage')
            || str_contains($raw, 'DB_PASS')
        ) {
            $noSecretLeaks = false;
        }
    }
    assertCase('P11.8 No password_hash, token_hash, bcrypt hashes, storage paths, or env secrets leak in API payloads', $noSecretLeaks);

    // 9. Unauthorized cross-family IDOR matrix check
    $cross1 = httpRequest('GET', "{$baseUrl}/get_guardian_overview.php?child_id={$shardulId}", null, ["Authorization: Bearer {$p1Token}"]);
    $cross2 = httpRequest('GET', "{$baseUrl}/get_child_profile.php?user_id={$aadiId}", null, ["Authorization: Bearer {$p2Token}"]);
    $cross3 = httpRequest('GET', "{$baseUrl}/get_screen_time.php?child_id={$aadiId}", null, ["Authorization: Bearer {$p2Token}"]);
    $cross4 = httpRequest('GET', "{$baseUrl}/get_sos_status.php?child_id={$aadiId}", null, ["Authorization: Bearer {$p2Token}"]);
    assertCase(
        'P11.9 Cross-family IDOR strictly blocked (403 FORBIDDEN_CHILD_ACCESS)',
        $cross1['status'] === 403 && $cross2['status'] === 403 && $cross3['status'] === 403 && $cross4['status'] === 403,
        json_encode([$cross1['status'], $cross2['status'], $cross3['status'], $cross4['status']])
    );

    // 10. Clean logout revokes session cleanly
    $logoutRes = httpRequest('POST', "{$baseUrl}/logout.php", null, ["Authorization: Bearer {$shardulToken}"]);
    $afterLogout = httpRequest('GET', "{$baseUrl}/me.php", null, ["Authorization: Bearer {$shardulToken}"]);
    assertCase(
        'P11.10 Logout revokes token cleanly & subsequent request rejected (401 TOKEN_REVOKED)',
        $logoutRes['status'] === 200 && $afterLogout['status'] === 401 && (($afterLogout['json']['code'] ?? '') === 'TOKEN_REVOKED'),
        $afterLogout['raw']
    );

} finally {
    try {
        $pdo->prepare("UPDATE `users` SET `account_status` = 'active' WHERE `role` = 'child'")->execute();
        $pdo->exec("DELETE FROM `rate_limits`");
        $pdo->exec("DELETE FROM `posts` WHERE `created_at` >= " . $pdo->quote($testStart));
        $pdo->exec("DELETE FROM `audit_logs` WHERE `created_at` >= " . $pdo->quote($testStart));
        foreach ($createdSessionIds as $sessId) {
            $pdo->prepare('DELETE FROM `user_sessions` WHERE `id` = ?')->execute([$sessId]);
        }
    } catch (Throwable $cleanupErr) {
        fwrite(STDERR, "Cleanup warning: {$cleanupErr->getMessage()}\n");
    }
}

echo "\n--------------------------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "--------------------------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
