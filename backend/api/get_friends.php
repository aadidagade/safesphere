<?php
// backend/api/get_friends.php - Fetch accepted friends with strict role & ownership checks
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $requestedChildId = isset($_GET['child_id']) ? trim((string)$_GET['child_id']) : '';
    if ($requestedChildId === '' && isset($_GET['user_id'])) {
        $requestedChildId = trim((string)$_GET['user_id']);
    }

    $targetChildIds = [];

    if ($authUser['role'] === 'child') {
        if ($requestedChildId !== '' && $requestedChildId !== $authUser['id']) {
            sendError('Forbidden: Children cannot view another child\'s friend list.', 403, 'FORBIDDEN_CHILD_ACCESS');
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
        sendSuccess('Friends retrieved.', ['friends' => []]);
    }

    $placeholders = implode(',', array_fill(0, count($targetChildIds), '?'));
    $stmt = $pdo->prepare("
        SELECT
               COALESCE(u.`id`, CASE WHEN f.`user1_id` = c.`id` THEN f.`user2_id` ELSE f.`user1_id` END) AS `id`,
               COALESCE(u.`name`, CASE WHEN f.`user1_id` = c.`id` THEN f.`user2_name` ELSE 'Friend' END) AS `name`,
               COALESCE(u.`username`, CASE WHEN f.`user1_id` = c.`id` THEN f.`user2_username` ELSE '' END) AS `username`,
               COALESCE(u.`initials`, CASE WHEN f.`user1_id` = c.`id` THEN f.`user2_initials` ELSE 'FR' END) AS `initials`,
               COALESCE(u.`avatar_color`, CASE WHEN f.`user1_id` = c.`id` THEN f.`user2_color` ELSE 'bg-indigo-600' END) AS `avatarColor`,
               COALESCE(u.`school`, CASE WHEN f.`user1_id` = c.`id` THEN f.`user2_school` ELSE 'SafeSphere Circle' END) AS `school`,
               COALESCE(u.`grade`, 'Age 13') AS `grade`,
               COALESCE(u.`verified`, 1) AS `verified`,
               COALESCE(u.`status`, 'Active now') AS `status`,
               c.`id` AS `forChildId`,
               c.`name` AS `forChildName`
        FROM `friends` f
        INNER JOIN `users` c
            ON c.`id` IN ($placeholders)
           AND (f.`user1_id` = c.`id` OR f.`user2_id` = c.`id`)
        LEFT JOIN `users` u
            ON u.`id` = CASE WHEN f.`user1_id` = c.`id` THEN f.`user2_id` ELSE f.`user1_id` END
        WHERE f.`status` = 'active'
          AND NOT EXISTS (
              SELECT 1
              FROM `user_blocks` b
              WHERE b.`status` = 'active'
                AND ((b.`blocker_id` = c.`id` AND b.`blocked_user_id` = COALESCE(u.`id`, CASE WHEN f.`user1_id` = c.`id` THEN f.`user2_id` ELSE f.`user1_id` END))
                 OR (b.`blocker_id` = COALESCE(u.`id`, CASE WHEN f.`user1_id` = c.`id` THEN f.`user2_id` ELSE f.`user1_id` END) AND b.`blocked_user_id` = c.`id`))
          )
        ORDER BY f.`created_at` DESC
    ");
    $stmt->execute($targetChildIds);
    $friends = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $mutualStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM (
            SELECT CASE WHEN f1.`user1_id` = ? THEN f1.`user2_id` ELSE f1.`user1_id` END AS `fid`
            FROM `friends` f1
            WHERE f1.`status` = 'active' AND (f1.`user1_id` = ? OR f1.`user2_id` = ?)
        ) a
        INNER JOIN (
            SELECT CASE WHEN f2.`user1_id` = ? THEN f2.`user2_id` ELSE f2.`user1_id` END AS `fid`
            FROM `friends` f2
            WHERE f2.`status` = 'active' AND (f2.`user1_id` = ? OR f2.`user2_id` = ?)
        ) b ON a.`fid` = b.`fid`
    ");

    $seenPairs = [];
    $formatted = [];
    foreach ($friends as $row) {
        $childOwnerId = (string)($row['forChildId'] ?? '');
        $peerId = (string)($row['id'] ?? '');
        $pairKey = $childOwnerId . ':' . $peerId;
        if (isset($seenPairs[$pairKey])) {
            continue;
        }
        $seenPairs[$pairKey] = true;
        $row['verified'] = (bool)$row['verified'];
        $mutualStmt->execute([$childOwnerId, $childOwnerId, $childOwnerId, $peerId, $peerId, $peerId]);
        $row['mutual'] = (int)$mutualStmt->fetchColumn();
        $formatted[] = $row;
    }

    sendSuccess('Friends retrieved.', [
        'friends' => $formatted,
    ]);
} catch (Throwable $e) {
    safeLogException('get_friends', $e);
    sendError('Failed to fetch friends list.', 500, 'INTERNAL_ERROR');
}
