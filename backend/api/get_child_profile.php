<?php
// backend/api/get_child_profile.php - Authorized child profile inspection
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);

    $rawUserId = isset($_GET['user_id']) ? trim((string)$_GET['user_id']) : '';
    $rawUsername = isset($_GET['username']) ? trim((string)$_GET['username']) : '';

    if ($rawUserId === '' && $rawUsername === '') {
        sendError('Either user_id or username is required.', 400, 'VALIDATION_ERROR');
    }

    if ($rawUserId !== '') {
        validateIdentifierId($rawUserId, 'user_id');
    }
    if ($rawUsername !== '') {
        validateUsernameFormat($rawUsername);
    }

    if ($rawUserId !== '' && $rawUsername !== '') {
        $stmt = $pdo->prepare("
            SELECT `id`, `name`, `username`, `initials`, `avatar_color` AS `avatarColor`, `school`, `grade`, `verified`, `status`, `guardian_id`, `created_at` AS `createdAt`
            FROM `users`
            WHERE `role` = 'child' AND (`id` = ? OR LOWER(`username`) = LOWER(?))
            LIMIT 1
        ");
        $stmt->execute([$rawUserId, $rawUsername]);
    } elseif ($rawUserId !== '') {
        $stmt = $pdo->prepare("
            SELECT `id`, `name`, `username`, `initials`, `avatar_color` AS `avatarColor`, `school`, `grade`, `verified`, `status`, `guardian_id`, `created_at` AS `createdAt`
            FROM `users`
            WHERE `role` = 'child' AND `id` = ?
            LIMIT 1
        ");
        $stmt->execute([$rawUserId]);
    } else {
        $stmt = $pdo->prepare("
            SELECT `id`, `name`, `username`, `initials`, `avatar_color` AS `avatarColor`, `school`, `grade`, `verified`, `status`, `guardian_id`, `created_at` AS `createdAt`
            FROM `users`
            WHERE `role` = 'child' AND LOWER(`username`) = LOWER(?)
            LIMIT 1
        ");
        $stmt->execute([$rawUsername]);
    }

    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        sendError('Child profile not found.', 404, 'NOT_FOUND');
    }

    // Strict authorization check by caller role
    if ($authUser['role'] === 'guardian') {
        if (!isGuardianAuthorizedToInspectChild($pdo, $authUser['id'], $user['id'])) {
            sendError('Forbidden: You are not authorized to inspect this child profile.', 403, 'FORBIDDEN_CHILD_ACCESS');
        }
    } elseif ($authUser['role'] === 'child') {
        $isSelf = ($user['id'] === $authUser['id']);
        if (!$isSelf) {
            assertNotBlocked($pdo, $authUser['id'], (string)$user['id'], 'Forbidden: Profile access is disabled due to an active block.');
        }
        $isFriend = areUsersFriends($pdo, $authUser['id'], $user['id']);
        if (!$isSelf && !$isFriend) {
            sendError('Forbidden: You may only view full profiles of yourself or connected friends.', 403, 'FORBIDDEN_PROFILE_ACCESS');
        }
    } else {
        sendError('Forbidden.', 403, 'FORBIDDEN_ROLE');
    }

    // Compute real mutual friend count symmetrically across canonical friends table
    $mutualCount = 0;
    $mutualSql = "
        SELECT COUNT(*)
        FROM (
            SELECT CASE WHEN f1.`user1_id` = ? THEN f1.`user2_id` ELSE f1.`user1_id` END AS `friend_id`
            FROM `friends` f1
            WHERE f1.`status` = 'active' AND (f1.`user1_id` = ? OR f1.`user2_id` = ?)
        ) a
        INNER JOIN (
            SELECT CASE WHEN f2.`user1_id` = ? THEN f2.`user2_id` ELSE f2.`user1_id` END AS `friend_id`
            FROM `friends` f2
            WHERE f2.`status` = 'active' AND (f2.`user1_id` = ? OR f2.`user2_id` = ?)
        ) b ON a.`friend_id` = b.`friend_id`
    ";
    if ($authUser['role'] === 'guardian') {
        $linkedChildren = getGuardianLinkedChildIds($pdo, $authUser['id']);
        if (!empty($linkedChildren)) {
            $primaryChildId = $linkedChildren[0];
            $mStmt = $pdo->prepare($mutualSql);
            $mStmt->execute([
                $primaryChildId, $primaryChildId, $primaryChildId,
                $user['id'], $user['id'], $user['id'],
            ]);
            $mutualCount = (int)$mStmt->fetchColumn();
        }
    } elseif ($authUser['role'] === 'child' && $user['id'] !== $authUser['id']) {
        $mStmt = $pdo->prepare($mutualSql);
        $mStmt->execute([
            $authUser['id'], $authUser['id'], $authUser['id'],
            $user['id'], $user['id'], $user['id'],
        ]);
        $mutualCount = (int)$mStmt->fetchColumn();
    }

    sendSuccess('Child profile retrieved.', [
        'profile' => [
            'id' => $user['id'],
            'name' => $user['name'],
            'username' => $user['username'],
            'initials' => $user['initials'] ?: 'CH',
            'avatarColor' => $user['avatarColor'] ?: 'bg-indigo-600',
            'school' => $user['school'] ?: 'SafeSphere Circle',
            'grade' => $user['grade'] ?: 'Age 13',
            'bio' => 'Verified SafeSphere Circle member.',
            'verified' => (bool)$user['verified'],
            'status' => $user['status'] ?: 'Active now',
            'mutual' => $mutualCount,
            'familyLinked' => !empty($user['guardian_id']),
            'accountStatus' => !empty($user['guardian_id']) ? 'Parent-Supervised Account' : 'Unlinked Account',
            'createdAt' => $user['createdAt'],
        ],
    ]);
} catch (Throwable $e) {
    safeLogException('get_child_profile', $e);
    sendError('Failed to fetch child profile.', 500, 'INTERNAL_ERROR');
}
