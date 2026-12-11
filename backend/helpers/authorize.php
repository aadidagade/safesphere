<?php
// backend/helpers/authorize.php - Reusable authorization helpers

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

require_once __DIR__ . '/response.php';

function requireRole(array $authUser, array $allowedRoles): void {
    $role = $authUser['role'] ?? '';
    if (!in_array($role, $allowedRoles, true)) {
        sendError('Forbidden: You do not have permission to perform this action.', 403, 'FORBIDDEN_ROLE');
    }
}

function getGuardianLinkedChildIds(PDO $pdo, string $guardianId): array {
    $stmt = $pdo->prepare("
        SELECT `id`
        FROM `users`
        WHERE `role` = 'child' AND `guardian_id` = ?
    ");
    $stmt->execute([$guardianId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function isGuardianOfChild(PDO $pdo, string $guardianId, string $childId): bool {
    if ($guardianId === '' || $childId === '') {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT 1
        FROM `users`
        WHERE `id` = ? AND `role` = 'child' AND `guardian_id` = ?
        LIMIT 1
    ");
    $stmt->execute([$childId, $guardianId]);
    return (bool)$stmt->fetchColumn();
}

function assertGuardianOwnsChild(PDO $pdo, string $guardianId, string $childId): void {
    if (!isGuardianOfChild($pdo, $guardianId, $childId)) {
        if (function_exists('recordAuditLog')) {
            recordAuditLog(
                $pdo,
                ['id' => $guardianId, 'role' => 'guardian'],
                'guardian_child_access_denied',
                'child',
                $childId !== '' ? $childId : null,
                $childId !== '' ? $childId : null,
                'denied',
                ['reason' => 'FORBIDDEN_CHILD_ACCESS']
            );
        }
        sendError('Forbidden: You are not authorized to access this child account.', 403, 'FORBIDDEN_CHILD_ACCESS');
    }
}

function isGuardianAuthorizedToInspectChild(PDO $pdo, string $guardianId, string $targetChildId): bool {
    if (isGuardianOfChild($pdo, $guardianId, $targetChildId)) {
        return true;
    }

    $childIds = getGuardianLinkedChildIds($pdo, $guardianId);
    if (empty($childIds)) {
        return false;
    }

    $placeholders = implode(',', array_fill(0, count($childIds), '?'));

    // Check active friendship with any of this guardian's children
    $friendSql = "
        SELECT 1
        FROM `friends`
        WHERE `status` = 'active'
          AND ((`user1_id` IN ($placeholders) AND `user2_id` = ?)
           OR (`user2_id` IN ($placeholders) AND `user1_id` = ?))
        LIMIT 1
    ";
    $friendStmt = $pdo->prepare($friendSql);
    $friendStmt->execute(array_merge($childIds, [$targetChildId], $childIds, [$targetChildId]));
    if ($friendStmt->fetchColumn()) {
        return true;
    }

    // Check pending/active friend request involving any of this guardian's children
    $reqSql = "
        SELECT 1
        FROM `friend_requests`
        WHERE (
            (`receiver_id` IN ($placeholders) AND `sender_id` = ?)
            OR (`sender_id` IN ($placeholders) AND `receiver_id` = ?)
        )
          AND `status` IN ('pending', 'pending_parent', 'pending_child', 'accepted_pending_guardian', 'accepted')
        LIMIT 1
    ";
    $reqStmt = $pdo->prepare($reqSql);
    $reqStmt->execute(array_merge($childIds, [$targetChildId], $childIds, [$targetChildId]));
    return (bool)$reqStmt->fetchColumn();
}

function assertResourceOwner(
    string $ownerId,
    string $authUserId,
    string $message = 'Forbidden: You do not own this resource.'
): void {
    if ($ownerId === '' || $ownerId !== $authUserId) {
        sendError($message, 403, 'FORBIDDEN_RESOURCE_OWNER');
    }
}

function areUsersFriends(PDO $pdo, string $userAId, string $userBId): bool {
    if ($userAId === '' || $userBId === '' || $userAId === $userBId) {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT 1
        FROM `friends`
        WHERE `status` = 'active'
          AND ((`user1_id` = ? AND `user2_id` = ?)
           OR (`user1_id` = ? AND `user2_id` = ?))
        LIMIT 1
    ");
    $stmt->execute([$userAId, $userBId, $userBId, $userAId]);
    return (bool)$stmt->fetchColumn();
}

function assertUsersFriends(PDO $pdo, string $userAId, string $userBId): void {
    if (!areUsersFriends($pdo, $userAId, $userBId)) {
        sendError('Forbidden: Direct communication is only permitted between connected friends.', 403, 'NOT_FRIENDS');
    }
}

function isContactRestricted(PDO $pdo, string $childId, string $partnerId): bool {
    if ($childId === '' || $partnerId === '') {
        return false;
    }

    // Resolve usernames as well so restrictions stored by either user ID or username match reliably
    $uStmt = $pdo->prepare("SELECT `id`, `username` FROM `users` WHERE `id` IN (?, ?)");
    $uStmt->execute([$childId, $partnerId]);
    $userMap = [];
    foreach ($uStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $userMap[$row['id']] = $row['username'];
    }

    $childTerms = array_values(array_unique(array_filter([$childId, $userMap[$childId] ?? null])));
    $partnerTerms = array_values(array_unique(array_filter([$partnerId, $userMap[$partnerId] ?? null])));

    $cPlace = implode(',', array_fill(0, count($childTerms), '?'));
    $pPlace = implode(',', array_fill(0, count($partnerTerms), '?'));

    $stmt = $pdo->prepare("
        SELECT 1
        FROM `restricted_contacts`
        WHERE `status` = 'active'
          AND ((`child_id` IN ($cPlace) AND `contact_id` IN ($pPlace))
           OR (`child_id` IN ($pPlace) AND `contact_id` IN ($cPlace)))
        LIMIT 1
    ");
    $stmt->execute(array_merge($childTerms, $partnerTerms, $partnerTerms, $childTerms));
    return (bool)$stmt->fetchColumn();
}

function isUserBlocked(PDO $pdo, string $userAId, string $userBId): bool {
    if ($userAId === '' || $userBId === '' || $userAId === $userBId) {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT 1
        FROM `user_blocks`
        WHERE `status` = 'active'
          AND ((`blocker_id` = ? AND `blocked_user_id` = ?)
           OR (`blocker_id` = ? AND `blocked_user_id` = ?))
        LIMIT 1
    ");
    $stmt->execute([$userAId, $userBId, $userBId, $userAId]);
    return (bool)$stmt->fetchColumn();
}

function assertNotBlocked(
    PDO $pdo,
    string $userAId,
    string $userBId,
    string $message = 'Action disabled because one of you has blocked the other.'
): void {
    if (isUserBlocked($pdo, $userAId, $userBId)) {
        sendError($message, 403, 'USER_BLOCKED');
    }
}

function assertMessagingNotRestricted(PDO $pdo, string $childId, string $partnerId): void {
    if (isUserBlocked($pdo, $childId, $partnerId)) {
        sendError('Direct messaging is disabled because one of you has blocked the other.', 403, 'USER_BLOCKED');
    }
    if (isContactRestricted($pdo, $childId, $partnerId)) {
        sendError('Direct messaging with this contact is paused under guardian policy.', 403, 'CONTACT_RESTRICTED');
    }
}
