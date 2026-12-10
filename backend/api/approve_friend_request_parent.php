<?php
// backend/api/approve_friend_request_parent.php - Linked guardian approves child-accepted request & activates friendship
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput();
    $requestId = validateIdentifierId(
        validateRequiredString($input, ['requestId', 'request_id'], 'requestId', 1, 64),
        'requestId'
    );

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT * FROM `friend_requests` WHERE `id` = ? FOR UPDATE");
    $stmt->execute([$requestId]);
    $req = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$req) {
        $pdo->rollBack();
        sendError('Friend request not found.', 404, 'NOT_FOUND');
    }

    assertGuardianOwnsChild($pdo, $authUser['id'], (string)$req['receiver_id']);

    $status = (string)$req['status'];
    if ($status === 'declined') {
        $pdo->rollBack();
        sendError('Cannot approve a friend request that your child declined.', 409, 'INVALID_STATUS_TRANSITION');
    }
    if (in_array($status, ['pending_child', 'pending'], true)) {
        $pdo->rollBack();
        sendError('Your child must accept this friend request before guardian approval can activate it.', 409, 'CHILD_DECISION_REQUIRED');
    }
    if ($status === 'accepted') {
        $pdo->rollBack();
        sendError('This friend request has already been accepted and activated.', 409, 'ALREADY_ACCEPTED');
    }
    if (!in_array($status, ['accepted_pending_guardian', 'pending_parent'], true)) {
        $pdo->rollBack();
        sendError('This friend request is not awaiting guardian approval.', 409, 'INVALID_STATUS_TRANSITION');
    }

    $senderId = (string)$req['sender_id'];
    $receiverId = (string)$req['receiver_id'];

    if (isUserBlocked($pdo, $senderId, $receiverId)) {
        $pdo->rollBack();
        sendError('Cannot activate friendship because one peer has blocked the other.', 403, 'USER_BLOCKED');
    }
    if (isContactRestricted($pdo, $senderId, $receiverId)) {
        $pdo->rollBack();
        sendError('Cannot activate friendship because this contact is restricted.', 403, 'CONTACT_RESTRICTED');
    }

    $uStmt = $pdo->prepare("
        SELECT `id`, `name`, `username`, `initials`, `avatar_color`, `school`, `grade`,
               `verified`, `status`, `account_status`, `deleted_at`
        FROM `users`
        WHERE `id` IN (?, ?)
    ");
    $uStmt->execute([$senderId, $receiverId]);
    $usersById = [];
    foreach ($uStmt->fetchAll(PDO::FETCH_ASSOC) as $u) {
        $usersById[$u['id']] = $u;
    }

    $senderUser = $usersById[$senderId] ?? null;
    $receiverUser = $usersById[$receiverId] ?? null;
    if (!$senderUser || !$receiverUser || !empty($senderUser['deleted_at']) || !empty($receiverUser['deleted_at'])) {
        $pdo->rollBack();
        sendError('One of the child accounts is no longer active.', 404, 'NOT_FOUND');
    }

    $upd = $pdo->prepare("
        UPDATE `friend_requests`
        SET `status` = 'accepted',
            `parent_approved` = 1,
            `guardian_reviewer_id` = ?,
            `guardian_responded_at` = NOW()
        WHERE `id` = ?
    ");
    $upd->execute([$authUser['id'], $requestId]);

    activateCanonicalFriendship($pdo, $senderUser, $receiverUser, $senderId, $requestId);

    recordAuditLog($pdo, $authUser, 'GUARDIAN_APPROVE_FRIEND_REQUEST', 'friend_requests', $requestId, $receiverId, 'success');

    $pdo->commit();

    sendSuccess('Friend request approved. Friendship is now active.', [
        'requestId' => $requestId,
        'status' => 'accepted',
        'parentApproved' => true,
        'childId' => $receiverId,
        'friend' => formatFriendRowPayload($senderUser),
        'request' => [
            'id' => $req['id'],
            'senderId' => $senderId,
            'name' => $senderUser['name'],
            'username' => $senderUser['username'],
            'school' => $senderUser['school'] ?: 'SafeSphere Circle',
            'note' => $req['note'],
            'parentApproved' => true,
            'status' => 'accepted',
        ],
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('approve_friend_request_parent', $e);
    sendError('Failed to approve friend request.', 500, 'INTERNAL_ERROR');
}
