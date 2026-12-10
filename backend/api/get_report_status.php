<?php
// backend/api/get_report_status.php - Retrieve status and review decision for a specific report
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $reportId = isset($_GET['report_id']) ? trim((string)$_GET['report_id']) : '';
    if ($reportId === '' && isset($_GET['id'])) {
        $reportId = trim((string)$_GET['id']);
    }
    if ($reportId === '') {
        sendError('report_id query parameter is required.', 400, 'VALIDATION_ERROR');
    }
    validateIdentifierId($reportId, 'report_id');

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
            r.`created_at`,
            se.`child_id` AS `event_child_id`
        FROM `reports` r
        LEFT JOIN `safety_events` se ON se.`id` = r.`safety_event_id`
        LEFT JOIN `users` ru ON ru.`id` = r.`reported_user_id`
        WHERE r.`id` = ? AND r.`deleted_at` IS NULL
        LIMIT 1
    ");
    $stmt->execute([$reportId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        sendError('Report not found.', 404, 'NOT_FOUND');
    }

    $linkedChildIds = [];
    if ($authUser['role'] === 'child') {
        if ((string)$row['reporter_id'] !== (string)$authUser['id']) {
            sendError('Forbidden: You can only check the status of your own reports.', 403, 'FORBIDDEN_REPORT_ACCESS');
        }
    } else {
        $linkedChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
        $isLinked = (!empty($row['event_child_id']) && in_array((string)$row['event_child_id'], $linkedChildIds, true))
            || in_array((string)$row['reporter_id'], $linkedChildIds, true)
            || (!empty($row['reported_user_id']) && in_array((string)$row['reported_user_id'], $linkedChildIds, true));
        if (!$isLinked) {
            sendError('Forbidden: You are not authorized to inspect this report.', 403, 'FORBIDDEN_REPORT_ACCESS');
        }
    }

    sendSuccess('Report status retrieved.', [
        'report' => formatReportDto($row, (string)$authUser['role'], $linkedChildIds),
    ]);
} catch (Throwable $e) {
    safeLogException('get_report_status', $e);
    sendError('Failed to fetch report status.', 500, 'INTERNAL_ERROR');
}
