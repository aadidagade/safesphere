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
    $decision = validateEnumValue(
        validateOptionalString($input, ['reviewDecision', 'review_decision', 'decision'], 'Review decision', 40, ''),
        ['', 'none', 'acknowledged', 'warning_issued', 'contact_restricted', 'user_blocked', 'content_removed', 'dismissed'],
        'review decision'
    );
    $resolutionNotes = validateOptionalString($input, ['resolutionNotes', 'resolution_notes'], 'Resolution notes', 500, '');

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

    $upd = $pdo->prepare("
        UPDATE `safety_events`
        SET `status` = ?,
            `reviewed_by` = ?,
            `reviewed_at` = COALESCE(`reviewed_at`, NOW()),
            `resolved_at` = CASE WHEN ? = 'resolved' THEN NOW() ELSE `resolved_at` END
        WHERE `id` = ?
    ");
    $upd->execute([$status, $authUser['id'], $status, $id]);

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
        'reportStatus' => $syncedReportStatus,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('update_safety_event', $e);
    sendError('Failed to update safety event.', 500, 'INTERNAL_ERROR');
}
