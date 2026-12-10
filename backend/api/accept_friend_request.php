<?php
// backend/api/accept_friend_request.php - Receiver child accepts an incoming friend request; applies policy gate
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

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

    assertResourceOwner((string)$req['receiver_id'], (string)$authUser['id'], 'Forbidden: You can only accept friend requests sent to you.');

    $status = (string)$req['status'];
    if ($status === 'accepted') {
        $pdo->rollBack();
        sendError('Friend request was already accepted.', 409, 'ALREADY_ACCEPTED');
    }
    if ($status === 'accepted_pending_guardian' || $status === 'pending_parent') {
        $pdo->rollBack();
        sendError('You already accepted this request. It is currently awaiting guardian approval.', 409, 'ALREADY_AWAITING_GUARDIAN');
    }
    if (!in_array($status, ['pending_child', 'pending'], true)) {
        $pdo->rollBack();
        sendError('Cannot accept a friend request that has already been declined, rejected, or cancelled.', 409, 'INVALID_STATUS_TRANSITION');
    }

    $senderId = (string)$req['sender_id'];
    $receiverId = (string)$authUser['id'];

    if (isUserBlocked($pdo, $senderId, $receiverId)) {
        $pdo->rollBack();
        sendError('Cannot accept request because one of you has blocked the other.', 403, 'USER_BLOCKED');
    }
    if (isContactRestricted($pdo, $senderId, $receiverId)) {
        $pdo->rollBack();
        sendError('Connection with this peer is restricted under guardian policy.', 403, 'CONTACT_RESTRICTED');
    }

    $uStmt = $pdo->prepare("
        SELECT `id`, `name`, `username`, `initials`, `avatar_color`, `school`, `grade`,
               `verified`, `status`, `guardian_id`, `require_guardian_friend_approval`, `account_status`, `deleted_at`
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
    if (!$senderUser || !$receiverUser || !empty($senderUser['deleted_at']) || ($senderUser['account_status'] ?? 'active') !== 'active') {
        $pdo->rollBack();
        sendError('Sender account is no longer active.', 404, 'NOT_FOUND');
    }

    // Evaluate applicable child policy strictly from receiver user record
    $requiresGuardian = doesChildRequireGuardianApproval($receiverUser);

    if ($requiresGuardian) {
        $upd = $pdo->prepare("
            UPDATE `friend_requests`
            SET `status` = 'accepted_pending_guardian',
                `parent_approved` = 0,
                `child_responded_at` = NOW()
            WHERE `id` = ?
        ");
        $upd->execute([$requestId]);

        (new NotificationDispatcher($pdo))->dispatchNotification([
            'recipientId' => (string)$receiverUser['guardian_id'],
            'actorUserId' => $receiverId,
            'type' => 'guardian_approval_required',
            'title' => "{$receiverUser['name']} accepted a friend request from {$senderUser['name']} — your approval is required.",
            'body' => 'Open Connections in your Guardian Dashboard to approve or decline.',
            'referenceType' => 'friend_request',
            'referenceId' => $requestId,
        ], ['in_app']);

        recordAuditLog($pdo, $authUser, 'CHILD_ACCEPT_PENDING_GUARDIAN', 'friend_requests', $requestId, $senderId, 'success');

        $pdo->commit();

        sendSuccess('Request accepted! Waiting for your guardian to approve this connection.', [
            'requestId' => $requestId,
            'status' => 'accepted_pending_guardian',
            'requiresGuardianApproval' => true,
            'parentApproved' => false,
            'friend' => null,
            'request' => [
                'id' => $requestId,
                'senderId' => $senderId,
                'name' => $senderUser['name'],
                'username' => $senderUser['username'],
                'initials' => $senderUser['initials'] ?: 'ST',
                'avatarColor' => $senderUser['avatar_color'] ?: 'bg-indigo-600',
                'school' => $senderUser['school'] ?: 'SafeSphere Circle',
                'grade' => $senderUser['grade'] ?: 'Age 13',
                'note' => $req['note'],
                'status' => 'accepted_pending_guardian',
                'parentApproved' => false,
                'requiresGuardianApproval' => true,
                'verified' => (bool)$senderUser['verified'],
                'mutual' => 0,
            ],
        ]);
    }

    // Guardian approval is NOT required -> activate friendship immediately inside this transaction
    $upd = $pdo->prepare("
        UPDATE `friend_requests`
        SET `status` = 'accepted',
            `parent_approved` = 1,
            `child_responded_at` = NOW()
        WHERE `id` = ?
    ");
    $upd->execute([$requestId]);

    activateCanonicalFriendship($pdo, $senderUser, $receiverUser, $senderId, $requestId);

    recordAuditLog($pdo, $authUser, 'CHILD_ACCEPT_FRIEND_ACTIVE', 'friend_requests', $requestId, $senderId, 'success');

    $pdo->commit();

    sendSuccess("You are now friends with {$senderUser['name']}!", [
        'requestId' => $requestId,
        'status' => 'accepted',
        'requiresGuardianApproval' => false,
        'parentApproved' => true,
        'friend' => formatFriendRowPayload($senderUser),
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('accept_friend_request', $e);
    sendError('Failed to accept friend request.', 500, 'INTERNAL_ERROR');
}
