<?php
// backend/api/get_notifications.php - Fetch persisted notifications and unread count strictly for authenticated user
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $filter = validateEnumValue(
        validateOptionalString($_GET, ['filter'], 'Filter', 20, 'active'),
        ['active', 'unread', 'archived', 'all'],
        'notification filter'
    );
    $limit = isset($_GET['limit']) ? max(1, min(100, (int)$_GET['limit'])) : 60;

    $whereClause = "`user_id` = ? AND `deleted_at` IS NULL";
    if ($filter === 'active') {
        $whereClause .= " AND `archived_at` IS NULL";
    } elseif ($filter === 'unread') {
        $whereClause .= " AND `archived_at` IS NULL AND `is_read` = 0";
    } elseif ($filter === 'archived') {
        $whereClause .= " AND `archived_at` IS NOT NULL";
    }

    $stmt = $pdo->prepare("
        SELECT `id`, `type`, `title`, `body`, `reference_type`, `reference_id`, `is_read`, `read_at`, `archived_at`, `created_at`
        FROM `notifications`
        WHERE {$whereClause}
        ORDER BY `created_at` DESC
        LIMIT {$limit}
    ");
    $stmt->execute([$authUser['id']]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $unreadStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `notifications`
        WHERE `user_id` = ?
          AND `is_read` = 0
          AND `deleted_at` IS NULL
          AND `archived_at` IS NULL
    ");
    $unreadStmt->execute([$authUser['id']]);
    $unreadCount = (int)$unreadStmt->fetchColumn();

    $notifications = [];
    foreach ($rows as $r) {
        $rawType = (string)$r['type'];
        if (in_array($rawType, ['friend_request', 'friend_accepted', 'guardian_approval_required'], true)) {
            $uiType = 'request';
        } elseif ($rawType === 'message') {
            $uiType = 'message';
        } elseif ($rawType === 'file_share') {
            $uiType = 'file';
        } else {
            $uiType = 'safety';
        }

        $ts = strtotime((string)$r['created_at']);
        $diff = time() - $ts;
        if ($diff < 60) {
            $timeLabel = 'Just now';
        } elseif ($diff < 3600) {
            $timeLabel = floor($diff / 60) . 'm ago';
        } elseif ($diff < 86400) {
            $timeLabel = floor($diff / 3600) . 'h ago';
        } else {
            $timeLabel = date('M j', $ts);
        }

        $notifications[] = [
            'id' => $r['id'],
            'type' => $uiType,
            'rawType' => $rawType,
            'title' => $r['title'],
            'body' => $r['body'],
            'referenceType' => $r['reference_type'] ?? null,
            'referenceId' => $r['reference_id'] ?? null,
            'time' => $timeLabel,
            'createdAt' => $r['created_at'],
            'read' => (bool)$r['is_read'],
            'archived' => !empty($r['archived_at']),
        ];
    }

    sendSuccess('Notifications retrieved.', [
        'notifications' => $notifications,
        'unreadCount' => $unreadCount,
        'filter' => $filter,
    ]);
} catch (Throwable $e) {
    safeLogException('get_notifications', $e);
    sendError('Failed to fetch notifications.', 500, 'INTERNAL_ERROR');
}
