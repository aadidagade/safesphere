<?php
// backend/api/retry_sos_dispatch.php - Retry failed or queued SOS notification dispatch attempts
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $input = readJsonInput(true);
    $sosId = validateIdentifierId(
        validateRequiredString($input, ['sosId', 'id'], 'sosId', 1, 64),
        'sosId'
    );
    $simulateFailure = !empty($input['simulateDeliveryFailure']);

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT s.*, u.`name` AS `childName`
        FROM `sos_requests` s
        INNER JOIN `users` u ON u.`id` = s.`child_id`
        WHERE s.`id` = ? AND s.`deleted_at` IS NULL
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$sosId]);
    $sosRow = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sosRow) {
        $pdo->rollBack();
        sendError('SOS request not found.', 404, 'NOT_FOUND');
    }

    if ($authUser['role'] === 'child') {
        assertResourceOwner((string)$sosRow['child_id'], $authUser['id'], 'Forbidden: You can only retry your own SOS alert.');
    } else {
        assertGuardianOwnsChild($pdo, $authUser['id'], (string)$sosRow['child_id']);
    }

    if (in_array((string)$sosRow['status'], ['resolved', 'cancelled', 'false_alarm'], true)) {
        $pdo->rollBack();
        sendError('Cannot retry dispatch for a closed SOS request.', 409, 'INVALID_STATUS_TRANSITION');
    }

    $dispatcher = new NotificationDispatcher($pdo);
    $retryRes = $dispatcher->retryFailedDispatches($sosId, [
        'type' => 'sos',
        'actorUserId' => (string)$sosRow['child_id'],
        'title' => "RETRY: EMERGENCY SOS from {$sosRow['childName']}",
        'body' => 'Retried emergency alert delivery.',
        'simulateFailure' => $simulateFailure,
    ]);

    $logsBySos = fetchSosDispatchLogs($pdo, [$sosId]);
    $allLogs = $logsBySos[$sosId] ?? [];

    $hasSuccess = false;
    foreach ($allLogs as $l) {
        if (in_array($l['status'], ['sent', 'simulated'], true)) {
            $hasSuccess = true;
            break;
        }
    }

    $nextStatus = (string)$sosRow['status'];
    if ($nextStatus !== 'acknowledged') {
        $nextStatus = $hasSuccess ? 'dispatched' : 'failed';
    }

    $pdo->prepare("
        UPDATE `sos_requests`
        SET `status` = ?,
            `dispatch_attempts` = `dispatch_attempts` + 1,
            `last_dispatch_at` = NOW()
        WHERE `id` = ?
    ")->execute([$nextStatus, $sosId]);

    $refetch = $pdo->prepare("
        SELECT s.*,
               u.`name` AS `childName`,
               ack.`name` AS `acknowledgedByName`,
               res.`name` AS `resolvedByName`,
               DATE_FORMAT(s.`triggered_at`, '%h:%i %p') AS `sentAt`
        FROM `sos_requests` s
        INNER JOIN `users` u ON u.`id` = s.`child_id`
        LEFT JOIN `users` ack ON ack.`id` = s.`acknowledged_by`
        LEFT JOIN `users` res ON res.`id` = s.`resolved_by`
        WHERE s.`id` = ?
        LIMIT 1
    ");
    $refetch->execute([$sosId]);
    $updatedRow = $refetch->fetch(PDO::FETCH_ASSOC);

    $dto = formatSosRequestDto($updatedRow, $allLogs);

    recordAuditLog($pdo, $authUser, 'RETRY_SOS_DISPATCH', 'sos_requests', $sosId, (string)$sosRow['child_id'], $hasSuccess ? 'success' : 'error', [
        'retriedCount' => $retryRes['retriedCount'],
        'succeededCount' => $retryRes['succeededCount'],
        'failedCount' => $retryRes['failedCount'],
    ]);

    $pdo->commit();

    sendSuccess('SOS dispatch retry completed.', [
        'sosId' => $sosId,
        'status' => $dto['status'],
        'retrySummary' => $retryRes,
        'sos' => $dto,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('retry_sos_dispatch', $e);
    sendError('Failed to retry SOS dispatch.', 500, 'INTERNAL_ERROR');
}
