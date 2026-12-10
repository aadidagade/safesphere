<?php
// backend/api/create_safety_event.php - Record an authorized safety event without exposing raw private chat text
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $input = readJsonInput();

    $title = validateRequiredString($input, ['title'], 'Event title', 1, 255);
    $detail = validateRequiredString($input, ['detail'], 'Event detail', 1, 2000);
    $category = validateOptionalString($input, ['category'], 'Event category', 100, 'Safety Advisory');
    $severity = validateEnumValue(
        validateOptionalString($input, ['severity'], 'Severity', 20, 'low'),
        ['low', 'medium', 'high'],
        'severity'
    );
    $type = validateEnumValue(
        validateOptionalString($input, ['type'], 'Event type', 32, 'info'),
        ['report', 'sos', 'contextual_risk', 'info'],
        'event type'
    );
    $status = validateEnumValue(
        validateOptionalString($input, ['status'], 'Status', 20, 'open'),
        ['open', 'reviewed', 'resolved'],
        'event status'
    );
    $recAction = validateOptionalString($input, ['recommendedAction', 'recommended_action'], 'Recommended action', 1000, '');
    $contactId = validateOptionalString($input, ['relatedContactId', 'related_contact_id'], 'Related contact ID', 64, '');
    $contactName = validateOptionalString($input, ['relatedContactName', 'related_contact_name'], 'Related contact name', 120, '');

    if ($contactId !== '') {
        validateIdentifierId($contactId, 'relatedContactId');
    }

    // Derive target childId strictly from role/ownership
    if ($authUser['role'] === 'child') {
        $requestedChildId = validateOptionalString($input, ['childId', 'child_id'], 'childId', 64, '');
        if ($requestedChildId !== '' && $requestedChildId !== $authUser['id']) {
            sendError('Forbidden: Child accounts cannot log safety events for another child.', 403, 'FORBIDDEN_CHILD_ACCESS');
        }
        $childId = $authUser['id'];
    } else {
        $childId = validateOptionalString($input, ['childId', 'child_id'], 'childId', 64, '');
        if ($childId === '') {
            $linked = getGuardianLinkedChildIds($pdo, $authUser['id']);
            if (empty($linked)) {
                sendError('No linked child found for this guardian account.', 400, 'NO_LINKED_CHILD');
            }
            $childId = $linked[0];
        } else {
            validateIdentifierId($childId, 'childId');
            assertGuardianOwnsChild($pdo, $authUser['id'], $childId);
        }
    }

    $signalsJson = null;
    if (isset($input['signals'])) {
        if (is_array($input['signals'])) {
            $cleanSignals = array_values(array_map(static function ($s): string {
                return substr(trim((string)$s), 0, 255);
            }, array_slice($input['signals'], 0, 10)));
            $signalsJson = json_encode($cleanSignals, JSON_UNESCAPED_UNICODE);
        } elseif (is_string($input['signals'])) {
            $signalsJson = json_encode([substr(trim($input['signals']), 0, 255)], JSON_UNESCAPED_UNICODE);
        } else {
            sendError('signals must be an array or string.', 400, 'VALIDATION_ERROR');
        }
    }

    $id = 'ev_' . bin2hex(random_bytes(8));

    $stmt = $pdo->prepare("
        INSERT INTO `safety_events`
        (`id`, `child_id`, `type`, `title`, `category`, `detail`, `severity`, `status`, `signals`, `recommended_action`, `related_contact_id`, `related_contact_name`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $id,
        $childId,
        $type,
        $title,
        $category,
        $detail,
        $severity,
        $status,
        $signalsJson,
        $recAction,
        $contactId !== '' ? $contactId : null,
        $contactName !== '' ? $contactName : null,
    ]);

    if ($authUser['role'] === 'child' && !empty($authUser['guardian_id']) && in_array($severity, ['high', 'medium'], true)) {
        (new NotificationDispatcher($pdo))->dispatchNotification([
            'recipientId' => (string)$authUser['guardian_id'],
            'actorUserId' => $childId,
            'type' => 'guardian_alert',
            'title' => "Guardian Safety Alert: {$title}",
            'body' => "{$authUser['name']} triggered a {$severity}-severity {$category} advisory.",
            'referenceType' => 'safety_event',
            'referenceId' => $id,
        ], ['in_app']);
    }

    sendSuccess('Safety event recorded.', [
        'eventId' => $id,
        'childId' => $childId,
    ], 201);
} catch (Throwable $e) {
    safeLogException('create_safety_event', $e);
    sendError('Failed to record safety event.', 500, 'INTERNAL_ERROR');
}
