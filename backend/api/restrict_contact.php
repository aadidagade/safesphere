<?php
// backend/api/restrict_contact.php - Linked guardian restricts a contact for their child atomically
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput();

    $contactId = validateIdentifierId(
        validateRequiredString($input, ['contactId', 'contact_id'], 'contactId', 1, 64),
        'contactId'
    );
    $reason = validateOptionalString($input, ['reason'], 'Reason', 255, 'Guardian policy restriction');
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

    if ($contactId === $childId) {
        sendError('Cannot restrict a child against themselves.', 400, 'VALIDATION_ERROR');
    }

    $cStmt = $pdo->prepare("
        SELECT `id`, `name`, `role`, `account_status`, `deleted_at`
        FROM `users`
        WHERE `id` = ?
        LIMIT 1
    ");
    $cStmt->execute([$contactId]);
    $contactUser = $cStmt->fetch(PDO::FETCH_ASSOC);
    if (!$contactUser || !empty($contactUser['deleted_at']) || ($contactUser['account_status'] ?? 'active') !== 'active') {
        sendError('Target contact account not found.', 404, 'NOT_FOUND');
    }
    if (($contactUser['role'] ?? '') !== 'child') {
        sendError('Restrictions can only be applied to student contacts.', 400, 'VALIDATION_ERROR');
    }

    $contactName = (string)($contactUser['name'] ?: validateOptionalString($input, ['contactName', 'contact_name'], 'contactName', 120, 'Contact'));
    $guardianId = $authUser['id'];

    $pdo->beginTransaction();

    $check = $pdo->prepare("
        SELECT `id`
        FROM `restricted_contacts`
        WHERE `contact_id` = ? AND `child_id` = ? AND `status` = 'active'
        LIMIT 1
        FOR UPDATE
    ");
    $check->execute([$contactId, $childId]);
    $existingId = (string)$check->fetchColumn();

    $createdEvent = null;
    if ($existingId === '') {
        $restrictionId = 'rc_' . bin2hex(random_bytes(8));
        $stmt = $pdo->prepare("
            INSERT INTO `restricted_contacts` (`id`, `guardian_id`, `child_id`, `contact_id`, `contact_name`, `reason`, `status`)
            VALUES (?, ?, ?, ?, ?, ?, 'active')
        ");
        $stmt->execute([$restrictionId, $guardianId, $childId, $contactId, $contactName, $reason]);

        $eventId = 'ev_' . bin2hex(random_bytes(8));
        $title = "Contact Restricted: {$contactName}";
        $detail = "Guardian placed communication restrictions on {$contactName}. Direct messaging and friend invites are paused.";
        $signals = ['Guardian-initiated contact restriction', "Reason: {$reason}"];
        $recAction = 'Review contact relationship or lift restrictions in Connections tab.';

        $evStmt = $pdo->prepare("
            INSERT INTO `safety_events`
            (`id`, `child_id`, `type`, `title`, `category`, `detail`, `severity`, `status`, `signals`, `recommended_action`, `related_contact_id`, `related_contact_name`, `source_type`, `source_id`)
            VALUES (?, ?, 'info', ?, 'Guardian Restriction', ?, 'medium', 'open', ?, ?, ?, ?, 'restricted_contact', ?)
        ");
        $evStmt->execute([
            $eventId,
            $childId,
            $title,
            $detail,
            json_encode($signals, JSON_UNESCAPED_UNICODE),
            $recAction,
            $contactId,
            $contactName,
            $restrictionId,
        ]);

        createUserNotification(
            $pdo,
            $childId,
            $guardianId,
            'safety_alert',
            "Messaging Paused: {$contactName}",
            "Your guardian restricted communication with {$contactName}.",
            'safety_event',
            $eventId
        );

        recordAuditLog($pdo, $authUser, 'RESTRICT_CONTACT', 'restricted_contacts', $restrictionId, $contactId, 'success', [
            'childId' => $childId,
            'reason' => $reason,
        ]);

        $createdEvent = [
            'id' => $eventId,
            'childId' => $childId,
            'type' => 'info',
            'title' => $title,
            'category' => 'Guardian Restriction',
            'detail' => $detail,
            'timestamp' => 'Just now',
            'severity' => 'medium',
            'status' => 'open',
            'signals' => $signals,
            'recommendedAction' => $recAction,
            'relatedContactId' => $contactId,
            'relatedContactName' => $contactName,
            'sourceType' => 'restricted_contact',
            'sourceId' => $restrictionId,
        ];
    } else {
        $restrictionId = $existingId;
    }

    $pdo->commit();

    sendSuccess('Contact restricted successfully.', [
        'restrictionId' => $restrictionId,
        'childId' => $childId,
        'contactId' => $contactId,
        'contactName' => $contactName,
        'status' => 'active',
        'event' => $createdEvent,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('restrict_contact', $e);
    sendError('Failed to restrict contact.', 500, 'INTERNAL_ERROR');
}
