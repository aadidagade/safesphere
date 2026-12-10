<?php
// backend/api/update_report_status.php - Authorized reviewer updates report status and records review decision
require_once __DIR__ . '/../config/bootstrap.php';

requireMethods(['POST', 'PUT', 'PATCH']);

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput();
    $reportId = validateIdentifierId(
        validateRequiredString($input, ['reportId', 'report_id', 'id'], 'reportId', 1, 64),
        'reportId'
    );
    $newStatus = validateEnumValue(
        validateRequiredString($input, ['status'], 'Report status', 2, 32),
        ['under_review', 'action_taken', 'dismissed'],
        'report status'
    );
    $decision = validateEnumValue(
        validateOptionalString($input, ['reviewDecision', 'review_decision', 'decision'], 'Review decision', 40, ''),
        ['', 'none', 'acknowledged', 'warning_issued', 'contact_restricted', 'user_blocked', 'content_removed', 'dismissed'],
        'review decision'
    );
    if ($decision === '') {
        $decision = match ($newStatus) {
            'under_review' => 'acknowledged',
            'dismissed' => 'dismissed',
            'action_taken' => 'warning_issued',
        };
    }
    $resolutionNotes = validateOptionalString($input, ['resolutionNotes', 'resolution_notes', 'notes'], 'Resolution notes', 500, '');

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT r.*, se.`child_id` AS `event_child_id`
        FROM `reports` r
        LEFT JOIN `safety_events` se ON se.`id` = r.`safety_event_id`
        WHERE r.`id` = ? AND r.`deleted_at` IS NULL
        FOR UPDATE
    ");
    $stmt->execute([$reportId]);
    $report = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$report) {
        $pdo->rollBack();
        sendError('Report not found.', 404, 'NOT_FOUND');
    }

    $linkedChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
    $subjectChildId = (string)($report['event_child_id'] ?? '');
    $isAuthorized = ($subjectChildId !== '' && in_array($subjectChildId, $linkedChildIds, true))
        || in_array((string)$report['reporter_id'], $linkedChildIds, true)
        || (!empty($report['reported_user_id']) && in_array((string)$report['reported_user_id'], $linkedChildIds, true));

    if (!$isAuthorized) {
        $pdo->rollBack();
        sendError('Forbidden: You are not authorized to review this report.', 403, 'FORBIDDEN_CHILD_ACCESS');
    }

    $currentStatus = (string)$report['status'];
    if (in_array($currentStatus, ['action_taken', 'dismissed'], true) && $newStatus === 'under_review') {
        $pdo->rollBack();
        sendError('Cannot reopen a finalized report back to under_review.', 409, 'INVALID_STATUS_TRANSITION');
    }

    $upd = $pdo->prepare("
        UPDATE `reports`
        SET `status` = ?,
            `review_decision` = ?,
            `resolution_notes` = CASE WHEN ? != '' THEN ? ELSE `resolution_notes` END,
            `reviewed_by` = ?,
            `reviewed_at` = COALESCE(`reviewed_at`, NOW())
        WHERE `id` = ?
    ");
    $upd->execute([
        $newStatus,
        $decision,
        $resolutionNotes,
        $resolutionNotes,
        $authUser['id'],
        $reportId,
    ]);

    if (!empty($report['safety_event_id'])) {
        $mappedEventStatus = ($newStatus === 'under_review') ? 'reviewed' : 'resolved';
        $evUpd = $pdo->prepare("
            UPDATE `safety_events`
            SET `status` = ?,
                `reviewed_by` = ?,
                `reviewed_at` = COALESCE(`reviewed_at`, NOW()),
                `resolved_at` = CASE WHEN ? = 'resolved' THEN NOW() ELSE `resolved_at` END
            WHERE `id` = ?
        ");
        $evUpd->execute([
            $mappedEventStatus,
            $authUser['id'],
            $mappedEventStatus,
            $report['safety_event_id'],
        ]);
    }

    // Notify reporter if the reporter is a linked child under this guardian
    if (in_array((string)$report['reporter_id'], $linkedChildIds, true)) {
        $statusLabel = match ($newStatus) {
            'under_review' => 'is under review',
            'action_taken' => 'was reviewed and action was taken',
            'dismissed' => 'was reviewed and closed',
        };
        (new NotificationDispatcher($pdo))->dispatchNotification([
            'recipientId' => (string)$report['reporter_id'],
            'actorUserId' => $authUser['id'],
            'type' => 'report_update',
            'title' => 'Safety Report Status Updated',
            'body' => "Your safety report regarding {$report['category']} {$statusLabel}.",
            'referenceType' => 'report',
            'referenceId' => $reportId,
        ], ['in_app']);
    }

    recordAuditLog($pdo, $authUser, 'UPDATE_REPORT_STATUS', 'reports', $reportId, $report['reported_user_id'] ?? null, 'success', [
        'fromStatus' => $currentStatus,
        'toStatus' => $newStatus,
        'decision' => $decision,
    ]);

    $fetchStmt = $pdo->prepare("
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
        LEFT JOIN `users` ru ON ru.`id` = r.`reported_user_id`
        WHERE r.`id` = ?
        LIMIT 1
    ");
    $fetchStmt->execute([$reportId]);
    $updatedRow = $fetchStmt->fetch(PDO::FETCH_ASSOC);

    $pdo->commit();

    sendSuccess('Report review status updated.', [
        'reportId' => $reportId,
        'status' => $newStatus,
        'reviewDecision' => $decision,
        'report' => $updatedRow ? formatReportDto($updatedRow, 'guardian', $linkedChildIds) : null,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('update_report_status', $e);
    sendError('Failed to update report review status.', 500, 'INTERNAL_ERROR');
}
