<?php
// backend/api/acknowledge_sos.php - Authorized guardian acknowledges an active SOS alert and notifies child
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput(true);
    $sosId = validateOptionalString($input, ['sosId', 'id'], 'sosId', 64, '');
    $childIdParam = validateOptionalString($input, ['childId', 'child_id'], 'childId', 64, '');

    $pdo->beginTransaction();

    if ($sosId !== '') {
        validateIdentifierId($sosId, 'sosId');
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
    } else {
        if ($childIdParam !== '') {
            validateIdentifierId($childIdParam, 'childId');
            assertGuardianOwnsChild($pdo, $authUser['id'], $childIdParam);
            $targetIds = [$childIdParam];
        } else {
            $targetIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
        }
        if (empty($targetIds)) {
            $pdo->rollBack();
            sendError('No linked child found for this guardian account.', 400, 'NO_LINKED_CHILD');
        }
        $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
        $stmt = $pdo->prepare("
            SELECT s.*, u.`name` AS `childName`
            FROM `sos_requests` s
            INNER JOIN `users` u ON u.`id` = s.`child_id`
            WHERE s.`child_id` IN ($placeholders)
              AND s.`status` IN ('created', 'dispatch_pending', 'dispatched', 'active', 'acknowledged')
              AND s.`deleted_at` IS NULL
            ORDER BY s.`triggered_at` DESC
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute($targetIds);
        $sosRow = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$sosRow) {
        $pdo->rollBack();
        sendError('SOS request not found.', 404, 'NOT_FOUND');
    }

    assertGuardianOwnsChild($pdo, $authUser['id'], (string)$sosRow['child_id']);

    $currentStatus = (string)$sosRow['status'];
    if (in_array($currentStatus, ['resolved', 'cancelled', 'false_alarm'], true)) {
        $pdo->rollBack();
        sendError('Cannot acknowledge an SOS alert that has already been closed.', 409, 'INVALID_STATUS_TRANSITION');
    }

    $targetSosId = (string)$sosRow['id'];
    if ($currentStatus !== 'acknowledged') {
        $upd = $pdo->prepare("
            UPDATE `sos_requests`
            SET `status` = 'acknowledged',
                `acknowledged_at` = COALESCE(`acknowledged_at`, NOW()),
                `acknowledged_by` = ?
            WHERE `id` = ?
        ");
        $upd->execute([$authUser['id'], $targetSosId]);

        if (!empty($sosRow['safety_event_id'])) {
            $evUpd = $pdo->prepare("
                UPDATE `safety_events`
                SET `status` = 'reviewed',
                    `reviewed_by` = ?,
                    `reviewed_at` = COALESCE(`reviewed_at`, NOW())
                WHERE `id` = ? AND `status` = 'open'
            ");
            $evUpd->execute([$authUser['id'], $sosRow['safety_event_id']]);
        }

        // Notify the child so they know their guardian saw and acknowledged the SOS
        createUserNotification(
            $pdo,
            (string)$sosRow['child_id'],
            $authUser['id'],
            'sos',
            "{$authUser['name']} acknowledged your SOS",
            'Your guardian has seen your Emergency SOS alert and is responding.',
            'sos_request',
            $targetSosId
        );
    }

    recordAuditLog($pdo, $authUser, 'ACKNOWLEDGE_SOS', 'sos_requests', $targetSosId, (string)$sosRow['child_id']);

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
    $refetch->execute([$targetSosId]);
    $updatedRow = $refetch->fetch(PDO::FETCH_ASSOC);

    $logsBySos = fetchSosDispatchLogs($pdo, [$targetSosId]);
    $dto = formatSosRequestDto($updatedRow, $logsBySos[$targetSosId] ?? []);

    $pdo->commit();

    sendSuccess('SOS alert acknowledged.', [
        'sosId' => $targetSosId,
        'status' => $dto['status'],
        'acknowledgedAt' => $dto['acknowledgedAt'],
        'sos' => $dto,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('acknowledge_sos', $e);
    sendError('Failed to acknowledge Emergency SOS.', 500, 'INTERNAL_ERROR');
}
