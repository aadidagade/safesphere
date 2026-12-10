<?php
// backend/api/send_friend_request.php - Authenticated child sends a friend request (child decides first)
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $input = readJsonInput();

    $receiverId = validateOptionalString($input, ['receiverId', 'receiver_id'], 'Receiver ID', 64, '');
    $receiverUsername = validateOptionalString($input, ['receiverUsername', 'receiver_username'], 'Receiver username', 80, '');
    $note = validateOptionalString($input, ['note'], 'Request note', 255, "Hi! Let's connect on SafeSphere!");

    if ($receiverId === '' && $receiverUsername === '') {
        sendError('Receiver ID or username is required.', 400, 'VALIDATION_ERROR');
    }

    if ($receiverId !== '') {
        validateIdentifierId($receiverId, 'receiverId');
    }
    if ($receiverUsername !== '') {
        validateUsernameFormat($receiverUsername);
    }

    // Resolve recipient strictly from database
    $rStmt = $pdo->prepare("
        SELECT `id`, `role`, `name`, `username`, `initials`, `avatar_color`, `school`, `grade`,
               `guardian_id`, `require_guardian_friend_approval`, `account_status`, `deleted_at`
        FROM `users`
        WHERE `role` = 'child'
          AND `deleted_at` IS NULL
          AND ((? != '' AND `id` = ?) OR (? != '' AND LOWER(`username`) = LOWER(?)))
        LIMIT 1
    ");
    $rStmt->execute([$receiverId, $receiverId, $receiverUsername, $receiverUsername]);
    $receiver = $rStmt->fetch(PDO::FETCH_ASSOC);

    if (!$receiver || ($receiver['account_status'] ?? 'active') !== 'active') {
        sendError('Recipient student account not found.', 404, 'RECEIVER_NOT_FOUND');
    }

    $senderId = (string)$authUser['id'];
    if ($senderId === (string)$receiver['id']) {
        sendError('You cannot send a friend request to yourself.', 400, 'SELF_REQUEST');
    }

    if (areUsersFriends($pdo, $senderId, (string)$receiver['id'])) {
        sendError('You are already connected as friends.', 409, 'ALREADY_FRIENDS');
    }

    if (isUserBlocked($pdo, $senderId, (string)$receiver['id'])) {
        sendError('Connection is disabled because one of you has blocked the other.', 403, 'USER_BLOCKED');
    }

    if (isContactRestricted($pdo, $senderId, (string)$receiver['id'])) {
        sendError('Connection with this user is restricted under safety policy.', 403, 'CONTACT_RESTRICTED');
    }

    $pdo->beginTransaction();

    $dupStmt = $pdo->prepare("
        SELECT `id`, `sender_id`, `status`
        FROM `friend_requests`
        WHERE (
            (`sender_id` = ? AND `receiver_id` = ?)
            OR (`sender_id` = ? AND `receiver_id` = ?)
        )
          AND `status` IN ('pending', 'pending_parent', 'pending_child', 'accepted_pending_guardian')
        LIMIT 1
        FOR UPDATE
    ");
    $dupStmt->execute([$senderId, $receiver['id'], $receiver['id'], $senderId]);
    $dup = $dupStmt->fetch(PDO::FETCH_ASSOC);
    if ($dup) {
        $pdo->rollBack();
        $msg = ($dup['sender_id'] === $senderId)
            ? 'You already have an active friend request to this user.'
            : 'This classmate has already sent you a friend request. Check your incoming requests!';
        sendError($msg, 409, 'REQUEST_EXISTS');
    }

    $requestId = 'req_' . bin2hex(random_bytes(8));
    $senderName = (string)$authUser['name'];
    $senderUsername = (string)$authUser['username'];
    $senderInitials = $authUser['initials'] ?: sanitizeInitials($senderName, 'ST');
    $senderColor = $authUser['avatar_color'] ?: 'bg-indigo-600';
    $senderSchool = $authUser['school'] ?: 'SafeSphere Circle';
    $receiverRequiresGuardian = doesChildRequireGuardianApproval($receiver);

    $ins = $pdo->prepare("
        INSERT INTO `friend_requests`
        (`id`, `sender_id`, `sender_name`, `sender_username`, `sender_initials`, `sender_color`, `sender_school`, `receiver_id`, `receiver_username`, `note`, `parent_approved`, `status`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'pending_child')
    ");
    $ins->execute([
        $requestId,
        $senderId,
        $senderName,
        $senderUsername,
        $senderInitials,
        $senderColor,
        $senderSchool,
        $receiver['id'],
        $receiver['username'],
        $note,
    ]);

    createUserNotification(
        $pdo,
        (string)$receiver['id'],
        $senderId,
        'friend_request',
        "{$senderName} sent you a friend request!",
        null,
        'friend_request',
        $requestId
    );

    recordAuditLog($pdo, $authUser, 'SEND_FRIEND_REQUEST', 'friend_requests', $requestId, (string)$receiver['id'], 'success');

    $pdo->commit();

    sendSuccess('Friend request sent successfully.', [
        'request' => [
            'id' => $requestId,
            'senderId' => $senderId,
            'name' => $senderName,
            'username' => $senderUsername,
            'initials' => $senderInitials,
            'avatarColor' => $senderColor,
            'school' => $senderSchool,
            'receiverId' => $receiver['id'],
            'receiverName' => $receiver['name'],
            'receiverUsername' => $receiver['username'],
            'receiverInitials' => $receiver['initials'] ?: sanitizeInitials((string)$receiver['name'], 'ST'),
            'receiverAvatarColor' => $receiver['avatar_color'] ?: 'bg-indigo-600',
            'receiverSchool' => $receiver['school'] ?: 'SafeSphere Circle',
            'receiverGrade' => $receiver['grade'] ?: 'Age 13',
            'note' => $note,
            'parentApproved' => false,
            'requiresGuardianApproval' => $receiverRequiresGuardian,
            'status' => 'pending_child',
            'verified' => true,
            'mutual' => 0,
            'direction' => 'outgoing',
            'createdAt' => date('Y-m-d H:i:s'),
        ],
    ], 201);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((string)$e->getCode() === '23000') {
        sendError('An active friend request already exists between you and this user.', 409, 'REQUEST_EXISTS');
    }
    safeLogException('send_friend_request', $e);
    sendError('Failed to send friend request.', 500, 'INTERNAL_ERROR');
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('send_friend_request', $e);
    sendError('Failed to send friend request.', 500, 'INTERNAL_ERROR');
}
