<?php
// backend/api/update_safety_event.php - Linked guardian updates safety event status & syncs linked report decision
require_once __DIR__ . '/../config/bootstrap.php';

requireMethods(['POST', 'PUT', 'PATCH']);

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput();
    $id = validateIdentifierId(
        validateRequiredString($input, ['id', 'eventId', 'event_id'], 'eventId', 1, 64),
        'eventId'
    );
    $status = validateEnumValue(
        validateOptionalString($input, ['status'], 'Status', 20, 'reviewed'),
        ['open', 'reviewed', 'resolved'],
        'safety event status'
    );
    $workflowInput = validateOptionalString($input, ['reviewWorkflowStatus', 'review_workflow_status'], 'Review workflow status', 32, '');
    $workflowStatus = $workflowInput !== ''
        ? validateEnumValue($workflowInput, ['new', 'under_review', 'escalated', 'resolved', 'dismissed', 'false_positive'], 'review workflow status')
        : match ($status) {
            'open' => 'new',
            'resolved' => 'resolved',
            default => 'under_review',
        };
    $decision = validateEnumValue(
        validateOptionalString($input, ['reviewDecision', 'review_decision', 'decision'], 'Review decision', 40, ''),
        ['', 'none', 'acknowledged', 'warning_issued', 'contact_restricted', 'user_blocked', 'content_removed', 'dismissed'],
        'review decision'
    );
    $resolutionNotes = validateOptionalString($input, ['reviewNotes', 'review_notes', 'resolutionNotes', 'resolution_notes'], 'Review notes', 1000, '');
    $resolution = validateOptionalString($input, ['resolution'], 'Resolution', 255, '');
    $assignedReviewer = validateOptionalString($input, ['assignedReviewer', 'assigned_reviewer'], 'Assigned reviewer', 64, '');
    if ($assignedReviewer !== '') {
        validateIdentifierId($assignedReviewer, 'assignedReviewer');
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT `id`, `child_id`, `source_type`, `source_id`, `status`
        FROM `safety_events`
        WHERE `id` = ? AND `deleted_at` IS NULL
        FOR UPDATE
    ");
    $stmt->execute([$id]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$event) {
        $pdo->rollBack();
        sendError('Safety event not found.', 404, 'NOT_FOUND');
    }

    assertGuardianOwnsChild($pdo, $authUser['id'], (string)($event['child_id'] ?? ''));

    $reviewResult = (new SafetyEventService())->recordReviewDecision(
        $pdo,
        $id,
        (string)$authUser['id'],
        $workflowStatus,
        $resolutionNotes,
        $resolution,
        $assignedReviewer !== '' ? $assignedReviewer : null
    );
    $status = (string)$reviewResult['status'];

    $syncedReportStatus = null;
    if (($event['source_type'] ?? '') === 'report' && !empty($event['source_id'])) {
        $mappedReportStatus = match ($status) {
            'reviewed' => 'under_review',
            'resolved' => ($decision === 'dismissed') ? 'dismissed' : 'action_taken',
            default => null,
        };
        $effectiveDecision = $decision !== '' ? $decision : match ($status) {
            'reviewed' => 'acknowledged',
            'resolved' => 'warning_issued',
            default => 'none',
        };
        if ($mappedReportStatus !== null) {
            $rUpd = $pdo->prepare("
                UPDATE `reports`
                SET `status` = ?,
                    `review_decision` = ?,
                    `resolution_notes` = CASE WHEN ? != '' THEN ? ELSE `resolution_notes` END,
                    `reviewed_by` = ?,
                    `reviewed_at` = COALESCE(`reviewed_at`, NOW())
                WHERE `id` = ? AND `deleted_at` IS NULL
            ");
            $rUpd->execute([
                $mappedReportStatus,
                $effectiveDecision,
                $resolutionNotes,
                $resolutionNotes,
                $authUser['id'],
                $event['source_id'],
            ]);
            $syncedReportStatus = $mappedReportStatus;
        }
    }

    recordAuditLog($pdo, $authUser, 'UPDATE_SAFETY_EVENT', 'safety_events', $id, $event['child_id'] ?? null, 'success', [
        'status' => $status,
        'decision' => $decision !== '' ? $decision : null,
        'syncedReportStatus' => $syncedReportStatus,
    ]);

    $pdo->commit();

    sendSuccess('Safety event updated.', [
        'eventId' => $id,
        'status' => $status,
        'reviewWorkflowStatus' => $workflowStatus,
        'assignedReviewer' => $reviewResult['assignedReviewer'],
        'reportStatus' => $syncedReportStatus,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('update_safety_event', $e);
    sendError('Failed to update safety event.', 500, 'INTERNAL_ERROR');
}
