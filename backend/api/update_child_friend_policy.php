<?php
// backend/api/update_child_friend_policy.php - Linked guardian configures whether friend approval is required
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput();
    $childId = validateIdentifierId(
        validateRequiredString($input, ['childId', 'child_id'], 'childId', 1, 64),
        'childId'
    );

    if (!array_key_exists('requireGuardianFriendApproval', $input)) {
        sendError('requireGuardianFriendApproval is required.', 400, 'VALIDATION_ERROR');
    }
    $requireApproval = filter_var($input['requireGuardianFriendApproval'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    if ($requireApproval === null) {
        sendError('requireGuardianFriendApproval must be a boolean.', 400, 'VALIDATION_ERROR');
    }

    assertGuardianOwnsChild($pdo, $authUser['id'], $childId);

    $pdo->beginTransaction();

    $upd = $pdo->prepare("
        UPDATE `users`
        SET `require_guardian_friend_approval` = ?
        WHERE `id` = ? AND `role` = 'child' AND `guardian_id` = ?
    ");
    $upd->execute([$requireApproval ? 1 : 0, $childId, $authUser['id']]);

    recordAuditLog($pdo, $authUser, 'UPDATE_CHILD_FRIEND_POLICY', 'users', $childId, $childId, 'success', [
        'requireGuardianFriendApproval' => $requireApproval,
    ]);

    $pdo->commit();

    sendSuccess(
        $requireApproval
            ? 'Guardian approval is now required for this child\'s accepted friend requests.'
            : 'Direct child friend acceptance enabled without secondary guardian approval.',
        [
            'childId' => $childId,
            'requireGuardianFriendApproval' => $requireApproval,
        ]
    );
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('update_child_friend_policy', $e);
    sendError('Failed to update friend approval policy.', 500, 'INTERNAL_ERROR');
}
