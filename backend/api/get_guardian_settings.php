<?php
// backend/api/get_guardian_settings.php - Retrieve persisted guardian safety and notification preferences
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $preferences = getGuardianPreferencesDto($pdo, $authUser['id']);

    $cStmt = $pdo->prepare("
        SELECT `id`, `name`, `username`, `school`, `grade`, `require_guardian_friend_approval` AS `requireGuardianFriendApproval`
        FROM `users`
        WHERE `role` = 'child' AND `guardian_id` = ? AND `deleted_at` IS NULL
        ORDER BY `name` ASC
    ");
    $cStmt->execute([$authUser['id']]);
    $childrenPolicies = array_map(static function (array $row): array {
        $row['requireGuardianFriendApproval'] = (bool)$row['requireGuardianFriendApproval'];
        return $row;
    }, $cStmt->fetchAll(PDO::FETCH_ASSOC));

    sendSuccess('Guardian preferences retrieved.', [
        'preferences' => $preferences,
        'childrenPolicies' => $childrenPolicies,
    ]);
} catch (Throwable $e) {
    safeLogException('get_guardian_settings', $e);
    sendError('Failed to fetch guardian preferences.', 500, 'INTERNAL_ERROR');
}
