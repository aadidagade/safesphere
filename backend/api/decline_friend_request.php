<?php
// backend/api/decline_friend_request.php - Receiver child declines a friend request sent to them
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

    assertResourceOwner((string)$req['receiver_id'], (string)$authUser['id'], 'Forbidden: You can only decline friend requests sent to you.');

    if (!in_array((string)$req['status'], ['pending_child', 'pending', 'accepted_pending_guardian', 'pending_parent'], true)) {
        $pdo->rollBack();
        sendError('Cannot decline a friend request that has already been finalized.', 409, 'INVALID_STATUS_TRANSITION');
    }

    $upd = $pdo->prepare("
        UPDATE `friend_requests`
        SET `status` = 'declined',
            `parent_approved` = 0,
            `child_responded_at` = COALESCE(`child_responded_at`, NOW())
        WHERE `id` = ?
    ");
    $upd->execute([$requestId]);

    recordAuditLog($pdo, $authUser, 'CHILD_DECLINE_FRIEND_REQUEST', 'friend_requests', $requestId, (string)$req['sender_id'], 'success');

    $pdo->commit();

    sendSuccess('Friend request declined.', [
        'requestId' => $requestId,
        'status' => 'declined',
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('decline_friend_request', $e);
    sendError('Failed to decline friend request.', 500, 'INTERNAL_ERROR');
}
