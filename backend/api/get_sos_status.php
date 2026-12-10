<?php
// backend/api/get_sos_status.php - Retrieve active or latest failed SOS status & dispatch logs scoped to child/guardian
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    if ($authUser['role'] === 'child') {
        $targetChildIds = [$authUser['id']];
    } else {
        $requestedChildId = isset($_GET['child_id']) ? trim((string)$_GET['child_id']) : '';
        if ($requestedChildId !== '') {
            validateIdentifierId($requestedChildId, 'child_id');
            assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
            $targetChildIds = [$requestedChildId];
        } else {
            $targetChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
        }
    }

    if (empty($targetChildIds)) {
        sendSuccess('SOS status retrieved.', [
            'active' => false,
            'sos' => null,
        ]);
    }

    $placeholders = implode(',', array_fill(0, count($targetChildIds), '?'));
    $stmt = $pdo->prepare("
        SELECT s.*,
               u.`name` AS `childName`,
               ack.`name` AS `acknowledgedByName`,
               res.`name` AS `resolvedByName`,
               DATE_FORMAT(s.`triggered_at`, '%h:%i %p') AS `sentAt`
        FROM `sos_requests` s
        INNER JOIN `users` u ON u.`id` = s.`child_id`
        LEFT JOIN `users` ack ON ack.`id` = s.`acknowledged_by`
        LEFT JOIN `users` res ON res.`id` = s.`resolved_by`
        WHERE s.`child_id` IN ($placeholders)
          AND s.`status` IN ('created', 'dispatch_pending', 'dispatched', 'active', 'acknowledged', 'failed')
          AND s.`deleted_at` IS NULL
        ORDER BY s.`triggered_at` DESC
        LIMIT 1
    ");
    $stmt->execute($targetChildIds);
    $sosRow = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sosRow) {
        sendSuccess('SOS status retrieved.', [
            'active' => false,
            'sos' => null,
        ]);
    }

    $logsBySos = fetchSosDispatchLogs($pdo, [(string)$sosRow['id']]);
    $dto = formatSosRequestDto($sosRow, $logsBySos[(string)$sosRow['id']] ?? []);

    sendSuccess('SOS status retrieved.', [
        'active' => $dto['active'],
        'sos' => $dto,
    ]);
} catch (Throwable $e) {
    safeLogException('get_sos_status', $e);
    sendError('Failed to fetch SOS status.', 500, 'INTERNAL_ERROR');
}
