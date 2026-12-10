<?php
// backend/api/cancel_friend_request.php - Sender child cancels their own open outgoing friend request
require_once __DIR__ . '/../config/bootstrap.php';

requireMethods(['POST', 'DELETE']);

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

    assertResourceOwner((string)$req['sender_id'], (string)$authUser['id'], 'Forbidden: You can only cancel your own outgoing friend requests.');

    if (!in_array((string)$req['status'], ['pending_child', 'pending', 'accepted_pending_guardian', 'pending_parent'], true)) {
        $pdo->rollBack();
        sendError('Only pending outgoing friend requests can be cancelled.', 409, 'INVALID_STATUS_TRANSITION');
    }

    $upd = $pdo->prepare("
        UPDATE `friend_requests`
        SET `status` = 'cancelled',
            `parent_approved` = 0
        WHERE `id` = ?
    ");
    $upd->execute([$requestId]);

    recordAuditLog($pdo, $authUser, 'CANCEL_FRIEND_REQUEST', 'friend_requests', $requestId, (string)$req['receiver_id'], 'success');

    $pdo->commit();

    sendSuccess('Outgoing friend request cancelled.', [
        'requestId' => $requestId,
        'status' => 'cancelled',
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('cancel_friend_request', $e);
    sendError('Failed to cancel outgoing friend request.', 500, 'INTERNAL_ERROR');
}
