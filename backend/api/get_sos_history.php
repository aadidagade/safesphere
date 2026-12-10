<?php
// backend/api/get_sos_history.php - Retrieve persistent SOS request history & dispatch logs for authorized guardians
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $requestedChildId = isset($_GET['child_id']) ? trim((string)$_GET['child_id']) : '';
    $statusFilter = isset($_GET['status']) ? trim((string)$_GET['status']) : '';

    if ($statusFilter !== '') {
        validateEnumValue($statusFilter, ['created', 'dispatch_pending', 'dispatched', 'active', 'acknowledged', 'resolved', 'cancelled', 'failed', 'false_alarm'], 'SOS status');
    }

    if ($requestedChildId !== '') {
        validateIdentifierId($requestedChildId, 'child_id');
        assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
        $targetChildIds = [$requestedChildId];
    } else {
        $targetChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
    }

    if (empty($targetChildIds)) {
        sendSuccess('SOS history retrieved.', ['history' => []]);
    }

    $placeholders = implode(',', array_fill(0, count($targetChildIds), '?'));
    $params = $targetChildIds;
    $statusSql = '';
    if ($statusFilter !== '') {
        $statusSql = ' AND s.`status` = ?';
        $params[] = $statusFilter;
    }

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
          AND s.`deleted_at` IS NULL
          {$statusSql}
        ORDER BY s.`triggered_at` DESC
        LIMIT 50
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $sosIds = array_map(static fn (array $r): string => (string)$r['id'], $rows);
    $logsBySos = fetchSosDispatchLogs($pdo, $sosIds);

    $history = array_map(
        static fn (array $r): array => formatSosRequestDto($r, $logsBySos[(string)$r['id']] ?? []),
        $rows
    );

    sendSuccess('SOS history retrieved.', [
        'history' => $history,
    ]);
} catch (Throwable $e) {
    safeLogException('get_sos_history', $e);
    sendError('Failed to fetch SOS history.', 500, 'INTERNAL_ERROR');
}
