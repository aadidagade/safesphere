<?php
// backend/api/block_user.php - Block a peer in user_blocks, sever friendship, and log safety record
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $input = readJsonInput();
    $blockedUserId = validateIdentifierId(
        validateRequiredString($input, ['blockedUserId', 'userId', 'contactId'], 'blockedUserId', 1, 64),
        'blockedUserId'
    );
    $reason = validateOptionalString($input, ['reason'], 'Block reason', 255, 'User-initiated block');

    if ($authUser['role'] === 'child') {
        $blockerId = $authUser['id'];
    } else {
        $requestedChildId = validateOptionalString($input, ['childId', 'child_id'], 'childId', 64, '');
        if ($requestedChildId !== '') {
            validateIdentifierId($requestedChildId, 'childId');
            assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
            $blockerId = $requestedChildId;
        } else {
            $linked = getGuardianLinkedChildIds($pdo, $authUser['id']);
            if (empty($linked)) {
                sendError('No linked child found for this guardian account.', 400, 'NO_LINKED_CHILD');
            }
            $blockerId = $linked[0];
        }
    }

    if ($blockedUserId === $blockerId) {
        sendError('Cannot block the same account.', 400, 'VALIDATION_ERROR');
    }

    $uStmt = $pdo->prepare("SELECT `id`, `name`, `role`, `account_status`, `deleted_at` FROM `users` WHERE `id` = ? LIMIT 1");
    $uStmt->execute([$blockedUserId]);
    $targetUser = $uStmt->fetch(PDO::FETCH_ASSOC);
    if (!$targetUser || !empty($targetUser['deleted_at']) || ($targetUser['account_status'] ?? 'active') !== 'active') {
        sendError('Target user account not found.', 404, 'NOT_FOUND');
    }
    if (($targetUser['role'] ?? '') !== 'child') {
        sendError('You can only block peer student accounts.', 400, 'VALIDATION_ERROR');
    }

    $lowId = strcmp($blockerId, $blockedUserId) < 0 ? $blockerId : $blockedUserId;
    $highId = strcmp($blockerId, $blockedUserId) < 0 ? $blockedUserId : $blockerId;

    $pdo->beginTransaction();

    $existStmt = $pdo->prepare("
        SELECT `id`
        FROM `user_blocks`
        WHERE `blocker_id` = ? AND `blocked_user_id` = ? AND `status` = 'active'
        LIMIT 1
    ");
    $existStmt->execute([$blockerId, $blockedUserId]);
    $blockId = (string)$existStmt->fetchColumn();

    if ($blockId === '') {
        $blockId = 'blk_' . bin2hex(random_bytes(8));
        $ins = $pdo->prepare("
            INSERT INTO `user_blocks` (`id`, `blocker_id`, `blocked_user_id`, `initiated_by_role`, `reason`, `status`)
            VALUES (?, ?, ?, ?, ?, 'active')
        ");
        $ins->execute([
            $blockId,
            $blockerId,
            $blockedUserId,
            $authUser['role'] === 'guardian' ? 'guardian' : 'child',
            $reason,
        ]);
    }

    // Remove any active friendship and cancel pending requests between the pair
    $delFr = $pdo->prepare("DELETE FROM `friends` WHERE `user_low_id` = ? AND `user_high_id` = ?");
    $delFr->execute([$lowId, $highId]);

    $cancelReq = $pdo->prepare("
        UPDATE `friend_requests`
        SET `status` = 'cancelled'
        WHERE ((`sender_id` = ? AND `receiver_id` = ?) OR (`sender_id` = ? AND `receiver_id` = ?))
          AND `status` IN ('pending', 'pending_parent', 'pending_child', 'accepted_pending_guardian')
    ");
    $cancelReq->execute([$blockerId, $blockedUserId, $blockedUserId, $blockerId]);

    $evId = 'ev_' . bin2hex(random_bytes(8));
    $evStmt = $pdo->prepare("
        INSERT INTO `safety_events`
        (`id`, `child_id`, `type`, `title`, `category`, `detail`, `severity`, `status`, `signals`, `recommended_action`, `related_contact_id`, `related_contact_name`, `source_type`, `source_id`)
        VALUES (?, ?, 'info', ?, 'Account Restriction', ?, 'low', 'resolved', ?, 'No further action needed. User cannot send messages.', ?, ?, 'user_block', ?)
    ");
    $evStmt->execute([
        $evId,
        $blockerId,
        "User Blocked ({$targetUser['name']})",
        "User {$targetUser['name']} was blocked. Direct messaging and friend invites are disabled.",
        json_encode([$authUser['role'] === 'guardian' ? 'Guardian-initiated block' : 'Child-initiated block']),
        $targetUser['id'],
        $targetUser['name'],
        $blockId,
    ]);

    recordAuditLog($pdo, $authUser, 'BLOCK_USER', 'user_blocks', $blockId, $blockedUserId, 'success');

    $pdo->commit();

    sendSuccess("User {$targetUser['name']} has been blocked.", [
        'blockId' => $blockId,
        'blockedUserId' => $blockedUserId,
        'childId' => $blockerId,
        'eventId' => $evId,
        'status' => 'active',
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('block_user', $e);
    sendError('Failed to block user.', 500, 'INTERNAL_ERROR');
}
