<?php
// backend/api/email_verification.php - Guardian email verification token request & confirmation
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput();
    $action = validateEnumValue(
        validateRequiredString($input, ['action'], 'action', 1, 20),
        ['request', 'verify'],
        'action'
    );

    if ($action === 'request') {
        $email = trim((string)($authUser['email'] ?? ''));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            sendError('Guardian account does not have a valid email address.', 400, 'INVALID_EMAIL');
        }

        recordRateLimitHit($pdo, buildRateLimitBucketKey('email_verif_req', (string)$authUser['id']), 5, 300);

        $token = NotificationDispatcher::createVerificationToken($pdo, (string)$authUser['id'], 'email_verification', 30);
        $dispatcher = new NotificationDispatcher($pdo);
        $delivery = $dispatcher->dispatchWithReliability([
            'type' => 'account_verification',
            'recipientId' => (string)$authUser['id'],
            'destination' => $email,
            'title' => 'Verify your SafeSphere Guardian email',
            'body' => "Use your verification code within 30 minutes to verify your SafeSphere Guardian account: {$token}",
        ], ['email']);

        $respData = [
            'email' => $email,
            'deliveryStatus' => $delivery['email']['status'] ?? 'simulated',
            'isSimulated' => (bool)($delivery['email']['isSimulated'] ?? true),
        ];
        if (!NotificationDispatcher::isRealDeliveryEnabled()) {
            $respData['devTokenPreview'] = $token;
        }
        sendSuccess('Verification email processed.', $respData);
    }

    $token = validateRequiredString($input, ['token'], 'token', 16, 128);
    $consumed = NotificationDispatcher::consumeVerificationToken($pdo, $token, 'email_verification');
    if (!$consumed || (string)$consumed['user_id'] !== (string)$authUser['id']) {
        sendError('Verification token is invalid or expired.', 400, 'INVALID_OR_EXPIRED_TOKEN');
    }

    $pdo->prepare("UPDATE `users` SET `email_verified` = 1, `email_verified_at` = UTC_TIMESTAMP() WHERE `id` = ?")
        ->execute([(string)$authUser['id']]);

    recordAuditLog($pdo, $authUser, 'VERIFY_GUARDIAN_EMAIL', 'users', (string)$authUser['id'], null, 'success');
    sendSuccess('Guardian email verified successfully.', ['emailVerified' => true]);
} catch (Throwable $e) {
    safeLogException('email_verification', $e);
    sendError('Failed to process email verification.', 500, 'INTERNAL_ERROR');
}
