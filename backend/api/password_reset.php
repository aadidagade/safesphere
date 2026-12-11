<?php
// backend/api/password_reset.php - Expiring password reset request & confirmation (no user enumeration)
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $input = readJsonInput();
    $action = validateEnumValue(
        validateRequiredString($input, ['action'], 'action', 1, 20),
        ['request', 'confirm'],
        'action'
    );

    if ($action === 'request') {
        $email = strtolower(validateEmailAddress(validateRequiredString($input, ['email'], 'email', 5, 190)));
        recordRateLimitHit($pdo, buildRateLimitBucketKey('pwd_reset_req', getClientIpAddress()), 5, 300);

        $stmt = $pdo->prepare("SELECT `id`, `email`, `role` FROM `users` WHERE LOWER(`email`) = ? AND `role` = 'guardian' AND `deleted_at` IS NULL LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            $token = NotificationDispatcher::createVerificationToken($pdo, (string)$user['id'], 'password_reset', 15);
            (new NotificationDispatcher($pdo))->dispatchWithReliability([
                'type' => 'password_reset',
                'recipientId' => (string)$user['id'],
                'destination' => (string)$user['email'],
                'title' => 'SafeSphere Password Reset',
                'body' => "Reset token (valid for 15 minutes): {$token}",
            ], ['email']);
        }

        // Never leak whether email exists in database
        sendSuccess('If a matching guardian account exists, password reset instructions have been processed.', [
            'isSimulated' => !NotificationDispatcher::isRealDeliveryEnabled(),
        ]);
    }

    $token = validateRequiredString($input, ['token'], 'token', 16, 128);
    $newPassword = validateRequiredString($input, ['newPassword', 'new_password', 'password'], 'newPassword', 8, 128);
    if (!preg_match('/[A-Z]/', $newPassword) || !preg_match('/[a-z]/', $newPassword) || !preg_match('/\d/', $newPassword)) {
        sendError('Password must contain at least one uppercase letter, one lowercase letter, and one digit.', 422, 'WEAK_PASSWORD');
    }

    $consumed = NotificationDispatcher::consumeVerificationToken($pdo, $token, 'password_reset');
    if (!$consumed) {
        sendError('Password reset token is invalid or expired.', 400, 'INVALID_OR_EXPIRED_TOKEN');
    }

    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $pdo->prepare("UPDATE `users` SET `password_hash` = ? WHERE `id` = ?")->execute([$hash, (string)$consumed['user_id']]);
    // Revoke existing sessions on password reset
    $pdo->prepare("UPDATE `user_sessions` SET `revoked_at` = UTC_TIMESTAMP() WHERE `user_id` = ? AND `revoked_at` IS NULL")
        ->execute([(string)$consumed['user_id']]);

    sendSuccess('Password updated successfully. Please sign in with your new password.', ['passwordReset' => true]);
} catch (Throwable $e) {
    safeLogException('password_reset', $e);
    sendError('Failed to process password reset.', 500, 'INTERNAL_ERROR');
}
