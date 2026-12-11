<?php
// backend/api/get_safety_events.php - Retrieve safety events scoped strictly to guardian's linked children
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $requestedChildId = isset($_GET['child_id']) ? trim((string)$_GET['child_id']) : '';
    $severityFilter = isset($_GET['severity']) ? trim((string)$_GET['severity']) : '';
    $statusFilter = isset($_GET['status']) ? trim((string)$_GET['status']) : '';

    if ($severityFilter !== '') {
        validateEnumValue($severityFilter, ['low', 'medium', 'high'], 'severity');
    }
    if ($statusFilter !== '') {
        validateEnumValue($statusFilter, ['open', 'reviewed', 'resolved'], 'status');
    }

    if ($requestedChildId !== '') {
        validateIdentifierId($requestedChildId, 'child_id');
        assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
        $targetChildIds = [$requestedChildId];
    } else {
        $targetChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
    }

    if (empty($targetChildIds)) {
        sendSuccess('Safety events retrieved.', ['events' => []]);
    }

    $placeholders = implode(',', array_fill(0, count($targetChildIds), '?'));
    $params = $targetChildIds;
    $whereExtra = '';
    if ($severityFilter !== '') {
        $whereExtra .= ' AND se.`severity` = ?';
        $params[] = $severityFilter;
    }
    if ($statusFilter !== '') {
        $whereExtra .= ' AND se.`status` = ?';
        $params[] = $statusFilter;
    }

    $stmt = $pdo->prepare("
        SELECT se.`id`,
               se.`child_id` AS `childId`,
               c.`name` AS `childName`,
               se.`type`,
               se.`title`,
               se.`category`,
               se.`detail`,
               se.`severity`,
               se.`risk_score` AS `riskScore`,
               se.`risk_band` AS `riskBand`,
               se.`confidence_score` AS `confidenceScore`,
               se.`status`,
               se.`review_workflow_status` AS `reviewWorkflowStatus`,
               se.`signals`,
               se.`evidence_references` AS `evidenceReferences`,
               se.`recommended_action` AS `recommendedAction`,
               se.`related_contact_id` AS `relatedContactId`,
               se.`related_contact_name` AS `relatedContactName`,
               se.`source_type` AS `sourceType`,
               se.`source_id` AS `sourceId`,
               se.`model_version` AS `modelVersion`,
               se.`analysis_version` AS `analysisVersion`,
               se.`scoring_version` AS `scoringVersion`,
               se.`reviewed_by` AS `reviewedBy`,
               se.`assigned_reviewer` AS `assignedReviewer`,
               se.`review_notes` AS `reviewNotes`,
               se.`resolution`,
               se.`incident_count` AS `incidentCount`,
               se.`reviewed_at` AS `reviewedAt`,
               se.`resolved_at` AS `resolvedAt`,
               se.`created_at` AS `createdAt`,
               se.`updated_at` AS `updatedAt`,
               DATE_FORMAT(se.`created_at`, '%h:%i %p') AS `time`,
               r.`status` AS `reportStatus`,
               r.`review_decision` AS `reviewDecision`,
               r.`resolution_notes` AS `resolutionNotes`
        FROM `safety_events` se
        LEFT JOIN `users` c ON c.`id` = se.`child_id`
        LEFT JOIN `reports` r ON se.`source_type` = 'report' AND r.`id` = se.`source_id` AND r.`deleted_at` IS NULL
        WHERE se.`child_id` IN ($placeholders)
          AND se.`deleted_at` IS NULL
          {$whereExtra}
        ORDER BY se.`created_at` DESC
        LIMIT 100
    ");
    $stmt->execute($params);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $formatted = array_map(static fn (array $e): array => formatSafetyEventDto($e), $events);

    recordAuditLog(
        $pdo,
        $authUser,
        'safety_events_viewed',
        'safety_event',
        $requestedChildId !== '' ? $requestedChildId : null,
        $requestedChildId !== '' ? $requestedChildId : null,
        'success',
        ['count' => count($formatted)]
    );

    sendSuccess('Safety events retrieved.', [
        'events' => $formatted,
    ]);
} catch (Throwable $e) {
    safeLogException('get_safety_events', $e);
    sendError('Failed to fetch safety events.', 500, 'INTERNAL_ERROR');
}
