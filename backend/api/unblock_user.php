<?php
// backend/api/unblock_user.php - Lift an active block placed by the caller (or authorized guardian)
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

    if ($authUser['role'] === 'child') {
        $blockerId = (string)$authUser['id'];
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
            $placeholders = implode(',', array_fill(0, count($linked), '?'));
            $findBlk = $pdo->prepare("
                SELECT `blocker_id`
                FROM `user_blocks`
                WHERE `blocker_id` IN ($placeholders)
                  AND `blocked_user_id` = ?
                  AND `status` = 'active'
                LIMIT 1
            ");
            $findBlk->execute(array_merge($linked, [$blockedUserId]));
            $foundBlocker = $findBlk->fetchColumn();
            $blockerId = $foundBlocker ? (string)$foundBlocker : $linked[0];
        }
    }

    if ($blockedUserId === $blockerId) {
        sendError('Invalid user target.', 400, 'VALIDATION_ERROR');
    }

    $pdo->beginTransaction();

    $sel = $pdo->prepare("
        SELECT b.`id`, b.`blocker_id`, b.`blocked_user_id`, u.`name` AS `blocked_name`
        FROM `user_blocks` b
        LEFT JOIN `users` u ON u.`id` = b.`blocked_user_id`
        WHERE b.`blocker_id` = ? AND b.`blocked_user_id` = ? AND b.`status` = 'active'
        LIMIT 1
        FOR UPDATE
    ");
    $sel->execute([$blockerId, $blockedUserId]);
    $blockRow = $sel->fetch(PDO::FETCH_ASSOC);

    if (!$blockRow) {
        $pdo->rollBack();
        sendError('No active block record found that you are authorized to lift.', 404, 'BLOCK_NOT_FOUND');
    }

    $upd = $pdo->prepare("
        UPDATE `user_blocks`
        SET `status` = 'unblocked',
            `unblocked_at` = NOW()
        WHERE `id` = ? AND `status` = 'active'
    ");
    $upd->execute([$blockRow['id']]);

    $blockedName = (string)($blockRow['blocked_name'] ?: 'User');
    $evId = 'ev_' . bin2hex(random_bytes(8));
    $evStmt = $pdo->prepare("
        INSERT INTO `safety_events`
        (`id`, `child_id`, `type`, `title`, `category`, `detail`, `severity`, `status`, `signals`, `recommended_action`, `related_contact_id`, `related_contact_name`, `source_type`, `source_id`)
        VALUES (?, ?, 'info', ?, 'Account Restriction', ?, 'low', 'resolved', ?, 'No further action needed. Friend connection must be re-requested if desired.', ?, ?, 'user_unblock', ?)
    ");
    $evStmt->execute([
        $evId,
        $blockerId,
        "User Unblocked ({$blockedName})",
        "Block lifted on {$blockedName}. Prior friendships remain disconnected unless re-requested.",
        json_encode([$authUser['role'] === 'guardian' ? 'Guardian-initiated unblock' : 'Child-initiated unblock']),
        $blockedUserId,
        $blockedName,
        $blockRow['id'],
    ]);

    recordAuditLog($pdo, $authUser, 'UNBLOCK_USER', 'user_blocks', $blockRow['id'], $blockedUserId, 'success', [
        'childId' => $blockerId,
    ]);

    $pdo->commit();

    sendSuccess("User {$blockedName} has been unblocked.", [
        'blockId' => $blockRow['id'],
        'blockedUserId' => $blockedUserId,
        'childId' => $blockerId,
        'status' => 'unblocked',
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('unblock_user', $e);
    sendError('Failed to unblock user.', 500, 'INTERNAL_ERROR');
}
