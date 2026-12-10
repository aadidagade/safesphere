<?php
// backend/api/remove_friend.php - Authenticated child or linked guardian removes an active friendship
require_once __DIR__ . '/../config/bootstrap.php';

requireMethods(['POST', 'DELETE']);

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $input = readJsonInput();
    $friendId = validateIdentifierId(
        validateRequiredString($input, ['friendId', 'userId', 'partnerId'], 'friendId', 1, 64),
        'friendId'
    );

    if ($authUser['role'] === 'child') {
        $subjectChildId = (string)$authUser['id'];
    } else {
        $requestedChildId = validateOptionalString($input, ['childId', 'child_id'], 'childId', 64, '');
        if ($requestedChildId !== '') {
            validateIdentifierId($requestedChildId, 'childId');
            assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
            $subjectChildId = $requestedChildId;
        } else {
            $linked = getGuardianLinkedChildIds($pdo, $authUser['id']);
            if (empty($linked)) {
                sendError('No linked child found for this guardian account.', 400, 'NO_LINKED_CHILD');
            }
            // Pick the linked child who currently has this active friendship
            $subjectChildId = '';
            foreach ($linked as $cid) {
                if ($cid !== $friendId && areUsersFriends($pdo, $cid, $friendId)) {
                    $subjectChildId = $cid;
                    break;
                }
            }
            if ($subjectChildId === '') {
                $subjectChildId = $linked[0];
            }
        }
    }

    if ($friendId === $subjectChildId) {
        sendError('Cannot remove yourself as a friend.', 400, 'VALIDATION_ERROR');
    }

    $lowId = strcmp($subjectChildId, $friendId) < 0 ? $subjectChildId : $friendId;
    $highId = strcmp($subjectChildId, $friendId) < 0 ? $friendId : $subjectChildId;

    $pdo->beginTransaction();

    $checkStmt = $pdo->prepare("
        SELECT `id`
        FROM `friends`
        WHERE `user_low_id` = ? AND `user_high_id` = ? AND `status` = 'active'
        LIMIT 1
        FOR UPDATE
    ");
    $checkStmt->execute([$lowId, $highId]);
    $friendshipId = $checkStmt->fetchColumn();

    if (!$friendshipId) {
        $pdo->rollBack();
        sendError('Active friendship not found.', 404, 'NOT_FRIENDS');
    }

    // Delete canonical row so unique canonical pair constraint allows clean future re-requests
    $delStmt = $pdo->prepare("DELETE FROM `friends` WHERE `id` = ?");
    $delStmt->execute([$friendshipId]);

    recordAuditLog($pdo, $authUser, 'REMOVE_FRIEND', 'friends', (string)$friendshipId, $friendId, 'success', [
        'childId' => $subjectChildId,
    ]);

    $pdo->commit();

    sendSuccess('Friend connection removed.', [
        'removedFriendId' => $friendId,
        'childId' => $subjectChildId,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('remove_friend', $e);
    sendError('Failed to remove friend.', 500, 'INTERNAL_ERROR');
}
