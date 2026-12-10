<?php
// backend/api/get_unread_notifications_count.php - Retrieve unread non-archived notification count strictly for authenticated user
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `notifications`
        WHERE `user_id` = ?
          AND `is_read` = 0
          AND `deleted_at` IS NULL
          AND `archived_at` IS NULL
    ");
    $stmt->execute([$authUser['id']]);
    $unreadCount = (int)$stmt->fetchColumn();

    sendSuccess('Unread notification count retrieved.', [
        'unreadCount' => $unreadCount,
    ]);
} catch (Throwable $e) {
    safeLogException('get_unread_notifications_count', $e);
    sendError('Failed to fetch unread notification count.', 500, 'INTERNAL_ERROR');
}
