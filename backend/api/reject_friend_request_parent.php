<?php
// backend/api/reject_friend_request_parent.php - Linked guardian rejects child-accepted request & prevents activation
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
        sendError('Your child already declined this friend request.', 409, 'INVALID_STATUS_TRANSITION');
    }
    if (in_array($status, ['pending_child', 'pending'], true)) {
        $pdo->rollBack();
        sendError('Your child must make the initial accept or decline decision first.', 409, 'CHILD_DECISION_REQUIRED');
    }
    if (!in_array($status, ['accepted_pending_guardian', 'pending_parent'], true)) {
        $pdo->rollBack();
        sendError('This friend request has already been processed.', 409, 'INVALID_STATUS_TRANSITION');
    }

    $upd = $pdo->prepare("
        UPDATE `friend_requests`
        SET `status` = 'rejected_by_parent',
            `parent_approved` = 0,
            `guardian_reviewer_id` = ?,
            `guardian_responded_at` = NOW()
        WHERE `id` = ?
    ");
    $upd->execute([$authUser['id'], $requestId]);

    createUserNotification(
        $pdo,
        (string)$req['receiver_id'],
        $authUser['id'],
        'friend_request',
        "Your guardian did not approve the friend request from {$req['sender_name']}.",
        null,
        'friend_request',
        $requestId
    );

    recordAuditLog($pdo, $authUser, 'GUARDIAN_REJECT_FRIEND_REQUEST', 'friend_requests', $requestId, (string)$req['receiver_id'], 'success');

    $pdo->commit();

    sendSuccess('Friend request rejected by guardian.', [
        'requestId' => $requestId,
        'status' => 'rejected_by_parent',
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('reject_friend_request_parent', $e);
    sendError('Failed to reject friend request.', 500, 'INTERNAL_ERROR');
}
