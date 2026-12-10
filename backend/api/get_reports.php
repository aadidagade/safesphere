<?php
// backend/api/get_reports.php - Retrieve safety reports authorized for reporter (child) or reviewer (guardian)
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $statusFilter = isset($_GET['status']) ? trim((string)$_GET['status']) : '';
    if ($statusFilter !== '') {
        validateEnumValue($statusFilter, ['submitted', 'under_review', 'action_taken', 'dismissed'], 'report status');
    }

    $severityFilter = isset($_GET['severity']) ? trim((string)$_GET['severity']) : '';
    if ($severityFilter !== '') {
        validateEnumValue($severityFilter, ['low', 'medium', 'high'], 'severity');
    }

    $requestedChildId = isset($_GET['child_id']) ? trim((string)$_GET['child_id']) : '';

    $params = [];
    $where = ["r.`deleted_at` IS NULL"];

    if ($statusFilter !== '') {
        $where[] = "r.`status` = ?";
        $params[] = $statusFilter;
    }
    if ($severityFilter !== '') {
        $where[] = "r.`severity` = ?";
        $params[] = $severityFilter;
    }

    $linkedChildIds = [];

    if ($authUser['role'] === 'child') {
        if ($requestedChildId !== '' && $requestedChildId !== $authUser['id']) {
            sendError('Forbidden: You cannot inspect another child\'s reports.', 403, 'FORBIDDEN_CHILD_ACCESS');
        }
        $where[] = "r.`reporter_id` = ?";
        $params[] = $authUser['id'];
    } else {
        if ($requestedChildId !== '') {
            validateIdentifierId($requestedChildId, 'child_id');
            assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
            $linkedChildIds = [$requestedChildId];
        } else {
            $linkedChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
        }

        if (empty($linkedChildIds)) {
            sendSuccess('Reports retrieved.', ['reports' => []]);
        }

        $placeholders = implode(',', array_fill(0, count($linkedChildIds), '?'));
        $where[] = "(se.`child_id` IN ($placeholders) OR r.`reporter_id` IN ($placeholders) OR r.`reported_user_id` IN ($placeholders))";
        $params = array_merge($params, $linkedChildIds, $linkedChildIds, $linkedChildIds);
    }

    $whereSql = implode(' AND ', $where);

    $stmt = $pdo->prepare("
        SELECT
            r.`id`,
            r.`reporter_id`,
            r.`reported_user_id`,
            ru.`name` AS `reported_user_name`,
            r.`target_type`,
            r.`target_id`,
            r.`category`,
            r.`notes`,
            r.`evidence_json`,
            r.`severity`,
            r.`status`,
            r.`review_decision`,
            r.`resolution_notes`,
            r.`safety_event_id`,
            r.`reviewed_at`,
            r.`created_at`
        FROM `reports` r
        LEFT JOIN `safety_events` se ON se.`id` = r.`safety_event_id`
        LEFT JOIN `users` ru ON ru.`id` = r.`reported_user_id`
        WHERE {$whereSql}
        ORDER BY r.`created_at` DESC
        LIMIT 100
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $formatted = array_map(
        static fn (array $r): array => formatReportDto($r, (string)$authUser['role'], $linkedChildIds),
        $rows
    );

    sendSuccess('Reports retrieved.', [
        'reports' => $formatted,
    ]);
} catch (Throwable $e) {
    safeLogException('get_reports', $e);
    sendError('Failed to fetch reports.', 500, 'INTERNAL_ERROR');
}
