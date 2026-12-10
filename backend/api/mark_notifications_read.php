<?php
// backend/api/mark_notifications_read.php - Mark persisted notifications as read strictly for authenticated user
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $input = readJsonInput(true);
    $notificationId = validateOptionalString($input, ['notificationId', 'id'], 'notificationId', 64, '');

    if ($notificationId !== '') {
        validateIdentifierId($notificationId, 'notificationId');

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
        assertResourceOwner((string)$row['user_id'], (string)$authUser['id'], 'Forbidden: You can only update your own notifications.');

        $stmt = $pdo->prepare("
            UPDATE `notifications`
            SET `is_read` = 1, `read_at` = COALESCE(`read_at`, NOW())
            WHERE `id` = ? AND `user_id` = ? AND `deleted_at` IS NULL
        ");
        $stmt->execute([$notificationId, $authUser['id']]);
    } else {
        $stmt = $pdo->prepare("
            UPDATE `notifications`
            SET `is_read` = 1, `read_at` = COALESCE(`read_at`, NOW())
            WHERE `user_id` = ? AND `is_read` = 0 AND `deleted_at` IS NULL AND `archived_at` IS NULL
        ");
        $stmt->execute([$authUser['id']]);
    }

    $cntStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `notifications`
        WHERE `user_id` = ? AND `is_read` = 0 AND `deleted_at` IS NULL AND `archived_at` IS NULL
    ");
    $cntStmt->execute([$authUser['id']]);
    $unreadCount = (int)$cntStmt->fetchColumn();

    sendSuccess('Notifications marked as read.', [
        'updatedCount' => $stmt->rowCount(),
        'unreadCount' => $unreadCount,
    ]);
} catch (Throwable $e) {
    safeLogException('mark_notifications_read', $e);
    sendError('Failed to update notification state.', 500, 'INTERNAL_ERROR');
}
