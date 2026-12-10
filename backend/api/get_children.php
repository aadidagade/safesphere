<?php
// backend/api/get_children.php - Retrieve ONLY children linked to the authenticated guardian
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $guardianId = $authUser['id'];
    $requestedChildId = isset($_GET['child_id']) ? trim((string)$_GET['child_id']) : '';

    if ($requestedChildId !== '') {
        validateIdentifierId($requestedChildId, 'child_id');
        assertGuardianOwnsChild($pdo, $guardianId, $requestedChildId);

        $stmt = $pdo->prepare("
            SELECT `id`, `role`, `name`, `email`, `username`, `school`, `grade`, `family_code`, `avatar_color`, `initials`, `verified`, `require_guardian_friend_approval`, `status`, `created_at`
            FROM `users`
            WHERE `role` = 'child' AND `guardian_id` = ? AND `id` = ?
            LIMIT 1
        ");
        $stmt->execute([$guardianId, $requestedChildId]);
    } else {
        $stmt = $pdo->prepare("
            SELECT `id`, `role`, `name`, `email`, `username`, `school`, `grade`, `family_code`, `avatar_color`, `initials`, `verified`, `require_guardian_friend_approval`, `status`, `created_at`
            FROM `users`
            WHERE `role` = 'child' AND `guardian_id` = ?
            ORDER BY `created_at` DESC
        ");
        $stmt->execute([$guardianId]);
    }

    $children = $stmt->fetchAll(PDO::FETCH_ASSOC);

    sendSuccess('Linked children retrieved.', [
        'children' => array_map(static function (array $c): array {
            return [
                'id' => $c['id'],
                'role' => 'child',
                'name' => $c['name'],
                'username' => $c['username'],
                'email' => $c['email'],
                'school' => $c['school'] ?: 'SafeSphere Circle',
                'grade' => $c['grade'] ?: 'Age 13',
                'familyCode' => $c['family_code'],
                'avatarColor' => $c['avatar_color'] ?: 'bg-indigo-600',
                'initials' => $c['initials'] ?: 'ST',
                'verified' => (bool)$c['verified'],
                'requireGuardianFriendApproval' => (bool)($c['require_guardian_friend_approval'] ?? 1),
                'status' => $c['status'] ?: 'Active now',
                'createdAt' => $c['created_at'],
            ];
        }, $children),
    ]);
} catch (Throwable $e) {
    safeLogException('get_children', $e);
    sendError('Failed to retrieve linked children.', 500, 'INTERNAL_ERROR');
}
