<?php
// backend/api/push_subscriptions.php - Authenticated browser Web Push subscription management
require_once __DIR__ . '/../config/bootstrap.php';

requireMethods(['GET', 'POST']);

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    $userId = (string)$authUser['id'];

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare("
            SELECT `id`, `endpoint`, `status`, `last_used_at` AS `lastUsedAt`, `created_at` AS `createdAt`
            FROM `push_subscriptions`
            WHERE `user_id` = ? AND `status` != 'revoked'
            ORDER BY `created_at` DESC
        ");
        $stmt->execute([$userId]);
        sendSuccess('Push subscriptions retrieved.', [
            'vapidPublicKey' => (string)envValue('WEB_PUSH_VAPID_PUBLIC_KEY', ''),
            'subscriptions' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    $input = readJsonInput();
    $action = validateEnumValue(
        validateOptionalString($input, ['action'], 'action', 20, 'subscribe'),
        ['subscribe', 'unsubscribe'],
        'action'
    );
    $endpoint = validateRequiredString($input, ['endpoint'], 'endpoint', 10, 500);
    if (!preg_match('/^https:\/\//i', $endpoint)) {
        sendError('Push subscription endpoint must use HTTPS.', 400, 'INVALID_ENDPOINT');
    }

    if ($action === 'unsubscribe') {
        $pdo->prepare("UPDATE `push_subscriptions` SET `status` = 'revoked' WHERE `user_id` = ? AND `endpoint` = ?")
            ->execute([$userId, $endpoint]);
        sendSuccess('Push subscription revoked.', ['revoked' => true]);
    }

    $p256dh = validateRequiredString($input, ['p256dh', 'p256dhKey'], 'p256dh', 16, 255);
    $authSecret = validateRequiredString($input, ['auth', 'authSecret'], 'auth', 8, 255);
    $subId = 'psub_' . bin2hex(random_bytes(8));

    $pdo->prepare("
        INSERT INTO `push_subscriptions` (`id`, `user_id`, `endpoint`, `p256dh_key`, `auth_secret`, `status`, `last_used_at`)
        VALUES (?, ?, ?, ?, ?, 'active', UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE
            `p256dh_key` = VALUES(`p256dh_key`),
            `auth_secret` = VALUES(`auth_secret`),
            `status` = 'active',
            `last_used_at` = UTC_TIMESTAMP()
    ")->execute([$subId, $userId, $endpoint, $p256dh, $authSecret]);

    sendSuccess('Push subscription saved.', ['subscribed' => true, 'status' => 'active'], 201);
} catch (Throwable $e) {
    safeLogException('push_subscriptions', $e);
    sendError('Failed to manage push subscription.', 500, 'INTERNAL_ERROR');
}
