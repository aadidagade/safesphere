<?php
// backend/api/register_child.php - Authenticated guardian creates a linked child account
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $data = readJsonInput();

    $name = validateRequiredString($data, ['name', 'fullName'], 'Child full name', 2, 120);
    $cleanUsername = validateUsernameFormat(validateRequiredString($data, ['username'], 'Student username', 3, 50));
    $password = validateRequiredString($data, ['password'], 'Initial password', 6, 255);
    $school = validateOptionalString($data, ['school'], 'School or community', 150, 'SafeSphere Circle');
    $grade = validateOptionalString($data, ['grade'], 'Age or grade', 50, 'Age 13');
    $rawEmail = validateOptionalString($data, ['email'], 'Email address', 150, '');
    $email = $rawEmail !== '' ? validateEmailAddress($rawEmail, 'child email address') : ($cleanUsername . '@safesphere.me');
    $requireGuardianApproval = array_key_exists('requireGuardianFriendApproval', $data)
        ? (bool)$data['requireGuardianFriendApproval']
        : true;

    // Guardian identity and family code strictly derived from authenticated session
    $guardianId = $authUser['id'];
    $familyCode = trim((string)($authUser['family_code'] ?? ''));

    if ($familyCode === '') {
        sendError('Guardian account does not have an assigned Family Code.', 400, 'MISSING_FAMILY_CODE');
    }

    $pdo->beginTransaction();

    $checkUser = $pdo->prepare("SELECT 1 FROM `users` WHERE LOWER(`username`) = LOWER(?) LIMIT 1");
    $checkUser->execute([$cleanUsername]);
    if ($checkUser->fetchColumn()) {
        $pdo->rollBack();
        sendError("The username '{$cleanUsername}' is already taken.", 409, 'USERNAME_EXISTS');
    }

    $checkEmail = $pdo->prepare("SELECT 1 FROM `users` WHERE LOWER(`email`) = LOWER(?) LIMIT 1");
    $checkEmail->execute([$email]);
    if ($checkEmail->fetchColumn()) {
        $pdo->rollBack();
        sendError('An account with this email address already exists.', 409, 'EMAIL_EXISTS');
    }

    $childId = 'c_' . bin2hex(random_bytes(8));
    $initials = sanitizeInitials($name, 'ST');
    $colors = ['bg-indigo-600', 'bg-blue-600', 'bg-purple-600', 'bg-teal-600', 'bg-emerald-600', 'bg-violet-600'];
    $avatarColor = $colors[random_int(0, count($colors) - 1)];
    $passwordHash = password_hash($password, PASSWORD_BCRYPT);

    $insertChild = $pdo->prepare("
        INSERT INTO `users` (`id`, `role`, `name`, `email`, `username`, `password_hash`, `school`, `grade`, `family_code`, `guardian_id`, `avatar_color`, `initials`, `verified`, `require_guardian_friend_approval`, `status`)
        VALUES (?, 'child', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 'Active now')
    ");
    $insertChild->execute([
        $childId,
        $name,
        $email,
        $cleanUsername,
        $passwordHash,
        $school,
        $grade,
        $familyCode,
        $guardianId,
        $avatarColor,
        $initials,
        $requireGuardianApproval ? 1 : 0,
    ]);

    $pdo->commit();

    sendSuccess("Your child's account is created successfully.", [
        'child' => [
            'id' => $childId,
            'role' => 'child',
            'name' => $name,
            'username' => $cleanUsername,
            'email' => $email,
            'school' => $school,
            'grade' => $grade,
            'familyCode' => $familyCode,
            'avatarColor' => $avatarColor,
            'initials' => $initials,
            'verified' => true,
            'requireGuardianFriendApproval' => $requireGuardianApproval,
            'status' => 'Active now',
        ],
    ], 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('register_child', $e);
    sendError('Failed to register child account.', 500, 'INTERNAL_ERROR');
}
