<?php
// backend/api/resolve_sos.php - Cancel (child) or resolve (guardian) an open/acknowledged/failed SOS alert
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $input = readJsonInput(true);
    $sosId = validateOptionalString($input, ['sosId', 'id'], 'sosId', 64, '');

    if ($authUser['role'] === 'child') {
        $targetChildIds = [$authUser['id']];
        $nextStatus = 'cancelled';
    } else {
        $requestedChildId = validateOptionalString($input, ['childId', 'child_id'], 'childId', 64, '');
        if ($requestedChildId !== '') {
            validateIdentifierId($requestedChildId, 'childId');
            assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
            $targetChildIds = [$requestedChildId];
        } else {
            $targetChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
        }
        $requestedResolution = validateEnumValue(
            validateOptionalString($input, ['status'], 'Resolution status', 20, 'resolved'),
            ['resolved', 'false_alarm'],
            'resolution status'
        );
        $nextStatus = $requestedResolution;
    }

    if (empty($targetChildIds)) {
        sendSuccess('No active SOS alert to clear.', [
            'active' => false,
            'resolvedCount' => 0,
        ]);
    }

    $openStatuses = ['created', 'dispatch_pending', 'dispatched', 'active', 'acknowledged', 'failed'];
    $openSqlList = "'" . implode("','", $openStatuses) . "'";

    $pdo->beginTransaction();

    $affectedRows = [];
    if ($sosId !== '') {
        validateIdentifierId($sosId, 'sosId');
        $check = $pdo->prepare("
            SELECT `id`, `child_id`, `safety_event_id`, `status`
            FROM `sos_requests`
            WHERE `id` = ? AND `deleted_at` IS NULL
            LIMIT 1
            FOR UPDATE
        ");
        $check->execute([$sosId]);
        $row = $check->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $pdo->rollBack();
            sendError('SOS request not found.', 404, 'NOT_FOUND');
        }
        if ($authUser['role'] === 'child') {
            assertResourceOwner((string)$row['child_id'], (string)$authUser['id'], 'Forbidden: You can only cancel your own SOS alert.');
        } else {
            assertGuardianOwnsChild($pdo, (string)$authUser['id'], (string)$row['child_id']);
        }

        $upd = $pdo->prepare("
            UPDATE `sos_requests`
            SET `status` = ?, `resolved_at` = NOW(), `resolved_by` = ?
            WHERE `id` = ? AND `status` IN ({$openSqlList})
        ");
        $upd->execute([$nextStatus, $authUser['id'], $sosId]);
        $affected = $upd->rowCount();
        if ($affected > 0) {
            $affectedRows[] = $row;
        }
    } else {
        $placeholders = implode(',', array_fill(0, count($targetChildIds), '?'));
        $findOpen = $pdo->prepare("
            SELECT `id`, `child_id`, `safety_event_id`, `status`
            FROM `sos_requests`
            WHERE `child_id` IN ($placeholders) AND `status` IN ({$openSqlList}) AND `deleted_at` IS NULL
            FOR UPDATE
        ");
        $findOpen->execute($targetChildIds);
        $affectedRows = $findOpen->fetchAll(PDO::FETCH_ASSOC);

        $upd = $pdo->prepare("
            UPDATE `sos_requests`
            SET `status` = ?, `resolved_at` = NOW(), `resolved_by` = ?
            WHERE `child_id` IN ($placeholders) AND `status` IN ({$openSqlList}) AND `deleted_at` IS NULL
        ");
        $upd->execute(array_merge([$nextStatus, $authUser['id']], $targetChildIds));
        $affected = $upd->rowCount();
    }

    foreach ($affectedRows as $ar) {
        if (!empty($ar['safety_event_id'])) {
            $evUpd = $pdo->prepare("
                UPDATE `safety_events`
                SET `status` = 'resolved',
                    `reviewed_by` = COALESCE(`reviewed_by`, ?),
                    `reviewed_at` = COALESCE(`reviewed_at`, NOW()),
                    `resolved_at` = COALESCE(`resolved_at`, NOW())
                WHERE `id` = ?
            ");
            $evUpd->execute([$authUser['id'], $ar['safety_event_id']]);
        }
        if ($authUser['role'] === 'guardian') {
            createUserNotification(
                $pdo,
                (string)$ar['child_id'],
                $authUser['id'],
                'sos',
                'SOS Alert Marked Resolved',
                "{$authUser['name']} marked your SOS alert as {$nextStatus}.",
                'sos_request',
                (string)$ar['id']
            );
        }
    }

    recordAuditLog($pdo, $authUser, 'RESOLVE_SOS', 'sos_requests', $sosId !== '' ? $sosId : null, null, 'success', [
        'status' => $nextStatus,
        'affected' => $affected,
    ]);

    $pdo->commit();

    sendSuccess('SOS alert cleared.', [
        'active' => false,
        'status' => $nextStatus,
        'resolvedCount' => $affected,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('resolve_sos', $e);
    sendError('Failed to resolve Emergency SOS.', 500, 'INTERNAL_ERROR');
}
