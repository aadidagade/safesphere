<?php
// backend/api/get_blocked_users.php - List active blocked users scoped to authenticated child or linked children
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $requestedChildId = isset($_GET['child_id']) ? trim((string)$_GET['child_id']) : '';

    if ($authUser['role'] === 'child') {
        if ($requestedChildId !== '' && $requestedChildId !== $authUser['id']) {
            sendError('Forbidden: You cannot inspect another child\'s blocked list.', 403, 'FORBIDDEN_CHILD_ACCESS');
        }
        $targetChildIds = [$authUser['id']];
    } else {
        if ($requestedChildId !== '') {
            validateIdentifierId($requestedChildId, 'child_id');
            assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
            $targetChildIds = [$requestedChildId];
        } else {
            $targetChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
        }
    }

    if (empty($targetChildIds)) {
        sendSuccess('Blocked users retrieved.', [
            'blockedUsers' => [],
            'blockedIds' => [],
        ]);
    }

    $placeholders = implode(',', array_fill(0, count($targetChildIds), '?'));
    $stmt = $pdo->prepare("
        SELECT
            b.`id` AS `blockId`,
            b.`blocker_id` AS `childId`,
            c.`name` AS `childName`,
            b.`blocked_user_id` AS `id`,
            COALESCE(u.`name`, 'User') AS `name`,
            COALESCE(u.`username`, b.`blocked_user_id`) AS `username`,
            COALESCE(u.`initials`, 'US') AS `initials`,
            COALESCE(u.`avatar_color`, 'bg-slate-600') AS `avatarColor`,
            COALESCE(u.`school`, 'SafeSphere Circle') AS `school`,
            b.`initiated_by_role` AS `initiatedByRole`,
            b.`reason`,
            b.`created_at` AS `createdAt`
        FROM `user_blocks` b
        INNER JOIN `users` c ON c.`id` = b.`blocker_id`
        LEFT JOIN `users` u ON u.`id` = b.`blocked_user_id`
        WHERE b.`blocker_id` IN ($placeholders)
          AND b.`status` = 'active'
        ORDER BY b.`created_at` DESC
    ");
    $stmt->execute($targetChildIds);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $blockedIds = array_values(array_unique(array_map(
        static fn (array $r): string => (string)$r['id'],
        $rows
    )));

    sendSuccess('Blocked users retrieved.', [
        'blockedUsers' => $rows,
        'blockedIds' => $blockedIds,
    ]);
} catch (Throwable $e) {
    safeLogException('get_blocked_users', $e);
    sendError('Failed to fetch blocked users.', 500, 'INTERNAL_ERROR');
}
