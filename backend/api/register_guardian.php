<?php
// backend/api/register_guardian.php - Transactional guardian registration & session creation
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');
$data = readJsonInput();

$name = validateRequiredString($data, ['name'], 'Full name', 2, 120);
$email = validateEmailAddress(validateRequiredString($data, ['email'], 'Email address', 3, 150));
$phone = validateOptionalString($data, ['phone'], 'Phone number', 40, '+91 98765 00000');
$password = validateRequiredString($data, ['password'], 'Password', 6, 255);

try {
    $pdo = getDbConnection();
    $regKey = buildRateLimitBucketKey('register_guardian_ip', getClientIpAddress());
    recordRateLimitHit($pdo, $regKey, 20, 300, true);

    $pdo->beginTransaction();

    // Check existing email inside transaction
    $emailStmt = $pdo->prepare("SELECT `id` FROM `users` WHERE LOWER(`email`) = LOWER(?) LIMIT 1");
    $emailStmt->execute([$email]);
    if ($emailStmt->fetch()) {
        $pdo->rollBack();
        sendError('A user account with this email address already exists. Please sign in instead.', 409, 'EMAIL_EXISTS');
    }

    // Generate unique family code using CSPRNG
    $familyCode = '';
    for ($i = 0; $i < 10; $i++) {
        $candidate = 'SAFE-' . random_int(1000, 9999);
        $check = $pdo->prepare("SELECT 1 FROM `family_codes` WHERE `code` = ? LIMIT 1");
        $check->execute([$candidate]);
        if (!$check->fetchColumn()) {
            $familyCode = $candidate;
            break;
        }
    }
    if ($familyCode === '') {
        $pdo->rollBack();
        sendError('Unable to allocate unique family code. Please try again.', 500, 'CODE_GENERATION_FAILED');
    }

    // Generate unique guardian username
    $baseUsername = 'g_' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $name));
    if ($baseUsername === 'g_') {
        $baseUsername = 'guardian';
    }
    $username = substr($baseUsername, 0, 32) . '_' . bin2hex(random_bytes(3));

    $guardianId = 'g_' . bin2hex(random_bytes(8));
    $initials = sanitizeInitials($name, 'G');
    $passwordHash = password_hash($password, PASSWORD_BCRYPT);

    $insertUser = $pdo->prepare("
        INSERT INTO `users` (`id`, `role`, `name`, `email`, `username`, `password_hash`, `phone`, `family_code`, `avatar_color`, `initials`, `verified`, `status`)
        VALUES (?, 'guardian', ?, ?, ?, ?, ?, ?, 'bg-emerald-600', ?, 1, 'Active now')
    ");
    $insertUser->execute([
        $guardianId,
        $name,
        $email,
        $username,
        $passwordHash,
        $phone,
        $familyCode,
        $initials,
    ]);

    $insertCode = $pdo->prepare("
        INSERT INTO `family_codes` (`code`, `guardian_id`, `guardian_name`, `guardian_email`)
        VALUES (?, ?, ?, ?)
    ");
    $insertCode->execute([$familyCode, $guardianId, $name, $email]);

    $userRow = [
        'id' => $guardianId,
        'role' => 'guardian',
        'name' => $name,
        'username' => $username,
        'email' => $email,
        'phone' => $phone,
        'school' => 'SafeSphere Circle',
        'grade' => 'Guardian',
        'family_code' => $familyCode,
        'guardian_id' => null,
        'avatar_color' => 'bg-emerald-600',
        'initials' => $initials,
        'verified' => 1,
        'status' => 'Active now',
    ];

    $session = createUserSession($pdo, $userRow);
    $pdo->commit();

    $payload = [
        'familyCode' => $familyCode,
        'user' => formatAuthenticatedUser($userRow),
        'expiresAt' => $session['expiresAt'],
        'authMode' => $session['authMode'],
    ];
    if ($session['token'] !== null) {
        $payload['token'] = $session['token'];
    }

    sendSuccess('Guardian registered successfully.', $payload, 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('register_guardian', $e);
    sendError('Registration failed. Please try again later.', 500, 'INTERNAL_ERROR');
}
