<?php

declare(strict_types=1);

/**
 * Phase 24: Child Privacy, Age Eligibility, Guardian Consent & Account Erasure Tests
 */

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/db.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

function assertEq($actual, $expected, string $label): void {
    global $passed, $failed;
    if ($actual === $expected) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label} (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")\n";
    }
}

function apiCall(string $method, string $path, ?array $body = null, ?string $token = null): array {
    $base = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:80/api', '/');
    $ch = curl_init($base . '/' . ltrim($path, '/'));
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'body' => json_decode($raw, true)];
}

$pdo = getDbConnection();
$cleanupUserIds = [];

try {
    echo "\n=== Phase 24: Child Privacy, Consent & Erasure Tests ===\n";

    // Create two isolated guardians (G1 and G2) to avoid rate-limiting/mutating seeded accounts
    $g1Id = 'usr_p24_g1_' . bin2hex(random_bytes(4));
    $g2Id = 'usr_p24_g2_' . bin2hex(random_bytes(4));
    $g1Email = 'p24g1_' . bin2hex(random_bytes(3)) . '@safesphere.test';
    $g2Email = 'p24g2_' . bin2hex(random_bytes(3)) . '@safesphere.test';
    $pass = 'GuardP24!123';
    $hash = password_hash($pass, PASSWORD_DEFAULT);

    $pdo->prepare("INSERT INTO users (id, role, name, email, username, password_hash, family_code, account_status) VALUES (?, 'guardian', 'P24 Guardian 1', ?, ?, ?, ?, 'active')")
        ->execute([$g1Id, $g1Email, 'p24g1_' . bin2hex(random_bytes(2)), $hash, 'SAFE-P241']);
    $pdo->prepare("INSERT INTO users (id, role, name, email, username, password_hash, family_code, account_status) VALUES (?, 'guardian', 'P24 Guardian 2', ?, ?, ?, ?, 'active')")
        ->execute([$g2Id, $g2Email, 'p24g2_' . bin2hex(random_bytes(2)), $hash, 'SAFE-P242']);
    $cleanupUserIds[] = $g1Id;
    $cleanupUserIds[] = $g2Id;

    $g1Token = apiCall('POST', 'login.php', ['role' => 'guardian', 'identifier' => $g1Email, 'password' => $pass])['body']['data']['token'] ?? '';
    $g2Token = apiCall('POST', 'login.php', ['role' => 'guardian', 'identifier' => $g2Email, 'password' => $pass])['body']['data']['token'] ?? '';
    assertTrue($g1Token !== '' && $g2Token !== '', 'Isolated guardians authenticated');

    // 1. Age eligibility validation
    $tooOld = apiCall('POST', 'register_child.php', [
        'name' => 'Adult User',
        'username' => 'p24old_' . bin2hex(random_bytes(3)),
        'password' => 'ChildPass!123',
        'ageYears' => 19,
    ], $g1Token);
    assertEq($tooOld['status'], 422, 'register_child.php rejects ageYears=19 with 422');

    $tooYoung = apiCall('POST', 'register_child.php', [
        'name' => 'Toddler User',
        'username' => 'p24young_' . bin2hex(random_bytes(3)),
        'password' => 'ChildPass!123',
        'ageYears' => 4,
    ], $g1Token);
    assertEq($tooYoung['status'], 422, 'register_child.php rejects ageYears=4 with 422');

    // 2. Valid child registration records consent automatically
    $childUsername = 'p24child_' . bin2hex(random_bytes(3));
    $childPass = 'ChildPass!123';
    $regChild = apiCall('POST', 'register_child.php', [
        'name' => 'Aarav P24',
        'username' => $childUsername,
        'password' => $childPass,
        'ageYears' => 13,
        'consentVersion' => 'v1.0-draft',
    ], $g1Token);
    assertEq($regChild['status'], 201, 'register_child.php creates eligible 13yo child (201)');
    $childId = $regChild['body']['data']['child']['id'] ?? '';
    assertTrue($childId !== '', 'Child ID returned');
    $cleanupUserIds[] = $childId;

    $childToken = apiCall('POST', 'login.php', ['role' => 'child', 'identifier' => $childUsername, 'password' => $childPass])['body']['data']['token'] ?? '';
    assertTrue($childToken !== '', 'Newly created child can log in');

    // 3. Access control on guardian_consent.php
    $childAttempt = apiCall('GET', 'guardian_consent.php', null, $childToken);
    assertEq($childAttempt['status'], 403, 'Child blocked from guardian_consent.php (403)');

    $crossFamily = apiCall('GET', 'guardian_consent.php?childId=' . urlencode($childId), null, $g2Token);
    assertEq($crossFamily['status'], 403, 'Unrelated guardian blocked from child consent records (403)');

    $ownConsent = apiCall('GET', 'guardian_consent.php?childId=' . urlencode($childId), null, $g1Token);
    assertEq($ownConsent['status'], 200, 'Linked guardian retrieves consent records (200)');
    assertEq(count($ownConsent['body']['data']['records'] ?? []), 1, 'Initial account_creation consent recorded');
    assertEq($ownConsent['body']['data']['records'][0]['status'] ?? null, 'granted', 'Initial consent status is granted');

    // 4. Grant & withdraw consent
    $grantAi = apiCall('POST', 'guardian_consent.php', [
        'action' => 'grant',
        'childId' => $childId,
        'consentType' => 'ai_safety_analysis',
        'consentVersion' => 'v1.0-draft',
    ], $g1Token);
    assertEq($grantAi['status'], 201, 'Guardian can record optional AI safety consent (201)');

    $withdrawAi = apiCall('POST', 'guardian_consent.php', [
        'action' => 'withdraw',
        'childId' => $childId,
        'consentType' => 'ai_safety_analysis',
        'reason' => 'Testing withdrawal',
    ], $g1Token);
    assertEq($withdrawAi['status'], 200, 'Guardian can withdraw consent (200)');
    assertEq($withdrawAi['body']['data']['withdrawnCount'] ?? 0, 1, 'Withdrawn count equals 1');

    // 5. Child account deletion & PII anonymization + session revocation
    $deleteChild = apiCall('POST', 'guardian_consent.php', [
        'action' => 'delete_child_account',
        'childId' => $childId,
        'reason' => 'Phase 24 erasure verification',
    ], $g1Token);
    assertEq($deleteChild['status'], 200, 'Guardian executes child account deletion (200)');

    $childMeAfterDelete = apiCall('GET', 'me.php', null, $childToken);
    assertEq($childMeAfterDelete['status'], 401, 'Deleted child session is immediately revoked (401)');

    $dbRow = $pdo->prepare("SELECT name, account_status, deleted_at FROM users WHERE id = ?");
    $dbRow->execute([$childId]);
    $u = $dbRow->fetch(PDO::FETCH_ASSOC);
    assertEq($u['account_status'] ?? null, 'deactivated', 'Child account_status marked deactivated');
    assertEq($u['name'] ?? null, 'Deleted Account', 'Child name anonymized');
    assertTrue(!empty($u['deleted_at']), 'Child deleted_at timestamp recorded');

} finally {
    foreach ($cleanupUserIds as $uid) {
        $pdo->prepare("DELETE FROM guardian_consent_records WHERE guardian_id = ? OR child_id = ?")->execute([$uid, $uid]);
        $pdo->prepare("DELETE FROM audit_logs WHERE actor_user_id = ? OR target_user_id = ?")->execute([$uid, $uid]);
        $pdo->prepare("DELETE FROM user_sessions WHERE user_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
    }
}

echo "\n=== Phase 24 Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
