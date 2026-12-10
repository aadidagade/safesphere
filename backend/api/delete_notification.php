<?php
// backend/api/delete_notification.php - Archive or soft-delete a notification owned strictly by authenticated user
require_once __DIR__ . '/../config/bootstrap.php';

requireMethods(['POST', 'DELETE']);

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $input = readJsonInput(true);
    $notificationId = validateIdentifierId(
        validateRequiredString($input ?: $_GET, ['notificationId', 'id'], 'notificationId', 1, 64),
        'notificationId'
    );
    $mode = validateEnumValue(
        validateOptionalString($input ?: $_GET, ['mode', 'action'], 'Action mode', 20, 'delete'),
        ['delete', 'archive', 'unarchive'],
        'notification action mode'
    );

    $sel = $pdo->prepare("
        SELECT `id`, `user_id`, `deleted_at`
        FROM `notifications`
        WHERE `id` = ?
        LIMIT 1
    ");
    $sel->execute([$notificationId]);
    $row = $sel->fetch(PDO::FETCH_ASSOC);

    if (!$row || !empty($row['deleted_at'])) {
        sendError('Notification not found.', 404, 'NOT_FOUND');
    }

    assertResourceOwner((string)$row['user_id'], (string)$authUser['id'], 'Forbidden: You can only manage your own notifications.');

    if ($mode === 'archive') {
        $pdo->prepare("
            UPDATE `notifications`
            SET `archived_at` = COALESCE(`archived_at`, NOW()),
                `is_read` = 1,
                `read_at` = COALESCE(`read_at`, NOW())
            WHERE `id` = ? AND `user_id` = ?
        ")->execute([$notificationId, $authUser['id']]);
    } elseif ($mode === 'unarchive') {
        $pdo->prepare("
            UPDATE `notifications`
            SET `archived_at` = NULL
            WHERE `id` = ? AND `user_id` = ?
        ")->execute([$notificationId, $authUser['id']]);
    } else {
        $pdo->prepare("
            UPDATE `notifications`
            SET `deleted_at` = NOW()
            WHERE `id` = ? AND `user_id` = ?
        ")->execute([$notificationId, $authUser['id']]);
    }

    $cntStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `notifications`
        WHERE `user_id` = ? AND `is_read` = 0 AND `deleted_at` IS NULL AND `archived_at` IS NULL
    ");
    $cntStmt->execute([$authUser['id']]);
    $unreadCount = (int)$cntStmt->fetchColumn();

    sendSuccess(
        $mode === 'archive' ? 'Notification archived.' : ($mode === 'unarchive' ? 'Notification restored.' : 'Notification deleted.'),
        [
            'notificationId' => $notificationId,
            'mode' => $mode,
            'unreadCount' => $unreadCount,
        ]
    );
} catch (Throwable $e) {
    safeLogException('delete_notification', $e);
    sendError('Failed to update notification.', 500, 'INTERNAL_ERROR');
}
