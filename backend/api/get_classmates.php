<?php
// backend/api/get_classmates.php - Directory of verified child peers for discovery
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $stmt = $pdo->prepare("
        SELECT u.`id`, u.`name`, u.`username`, u.`initials`, u.`avatar_color` AS `avatarColor`, u.`school`, u.`grade`, u.`verified`, u.`status`
        FROM `users` u
        WHERE u.`role` = 'child'
          AND u.`id` != ?
          AND u.`deleted_at` IS NULL
          AND u.`account_status` = 'active'
          AND NOT EXISTS (
              SELECT 1
              FROM `user_blocks` b
              WHERE b.`status` = 'active'
                AND ((b.`blocker_id` = ? AND b.`blocked_user_id` = u.`id`)
                 OR (b.`blocker_id` = u.`id` AND b.`blocked_user_id` = ?))
          )
        ORDER BY u.`name` ASC
    ");
    $stmt->execute([$authUser['id'], $authUser['id'], $authUser['id']]);
    $registered = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $classmates = array_map(static function (array $row): array {
        $row['verified'] = (bool)$row['verified'];
        return $row;
    }, $registered);

    sendSuccess('Classmates directory retrieved.', [
        'classmates' => $classmates,
    ]);
} catch (Throwable $e) {
    safeLogException('get_classmates', $e);
    sendError('Failed to fetch classmates directory.', 500, 'INTERNAL_ERROR');
}
