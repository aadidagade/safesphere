<?php
// backend/api/login.php - Server-validated authentication with cryptographic sessions
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');
$data = readJsonInput();

$role = validateEnumValue(
    validateRequiredString($data, ['role'], 'Account role', 1, 20),
    ['child', 'guardian'],
    'account role'
);
$identifier = validateRequiredString($data, ['identifier', 'username', 'email'], 'Username or email', 1, 150);
$password = validateRequiredString($data, ['password'], 'Password', 1, 255);

try {
    $pdo = getDbConnection();
    $clientIp = getClientIpAddress();
    $acctFailKey = buildRateLimitBucketKey('login_fail_acct', "{$clientIp}:{$role}:{$identifier}");
    $ipFailKey = buildRateLimitBucketKey('login_fail_ip', $clientIp);

    // Block repeated failed authentication attempts (5 fails / 300s per account, 25 / 300s per IP)
    assertRateLimitNotExceeded($pdo, $acctFailKey, 5);
    assertRateLimitNotExceeded($pdo, $ipFailKey, 25);

    $stmt = $pdo->prepare("
        SELECT *
        FROM `users`
        WHERE `role` = ?
          AND (LOWER(`username`) = LOWER(?) OR LOWER(`email`) = LOWER(?))
        LIMIT 1
    ");
    $stmt->execute([$role, $identifier, $identifier]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$user
        || !empty($user['deleted_at'])
        || ($user['account_status'] ?? 'active') !== 'active'
        || empty($user['password_hash'])
        || !password_verify($password, (string)$user['password_hash'])
    ) {
        recordRateLimitHit($pdo, $acctFailKey, 5, 300, false);
        recordRateLimitHit($pdo, $ipFailKey, 25, 300, false);
        recordAuditLog($pdo, null, 'LOGIN_FAILED', 'users', $user['id'] ?? null, null, 'denied', [
            'role' => $role,
            'ip' => $clientIp,
        ]);
        sendError('Invalid credentials. Please check your username/email, password, and account type.', 401, 'INVALID_CREDENTIALS');
    }

    clearRateLimitBucket($pdo, $acctFailKey);

    // Rehash automatically if algorithm cost/default changes
    if (password_needs_rehash((string)$user['password_hash'], PASSWORD_BCRYPT)) {
        $newHash = password_hash($password, PASSWORD_BCRYPT);
        $rehashStmt = $pdo->prepare("UPDATE `users` SET `password_hash` = ? WHERE `id` = ?");
        $rehashStmt->execute([$newHash, $user['id']]);
    }

    $session = createUserSession($pdo, $user);

    $payload = [
        'user' => formatAuthenticatedUser($user),
        'expiresAt' => $session['expiresAt'],
        'authMode' => $session['authMode'],
    ];
    if ($session['token'] !== null) {
        $payload['token'] = $session['token'];
    }

    sendSuccess('Signed in successfully.', $payload);
} catch (Throwable $e) {
    safeLogException('login', $e);
    sendError('Authentication service encountered an error.', 500, 'INTERNAL_ERROR');
}
