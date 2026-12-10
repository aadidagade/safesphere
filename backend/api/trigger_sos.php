<?php
// backend/api/trigger_sos.php - Trigger persistent SOS lifecycle, safety event, and simulated/in-app notification dispatch
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);
    recordRateLimitHit($pdo, buildRateLimitBucketKey('trigger_sos', (string)$authUser['id']), 20, 60, true);

    $input = readJsonInput(true);
    // Privacy-first default: do NOT collect or mark location shared unless explicitly opted in
    $locationShared = isset($input['locationShared']) ? (bool)$input['locationShared'] : false;
    $locationSummary = $locationShared
        ? validateOptionalString($input, ['locationSummary'], 'Location summary', 255, 'Permission-based emergency location shared by sender')
        : 'Location sharing not enabled';
    $note = validateOptionalString($input, ['note'], 'SOS note', 500, '');
    $clientRequestId = validateOptionalString($input, ['clientRequestId', 'client_request_id'], 'clientRequestId', 64, '');
    $simulateFailure = !empty($input['simulateDeliveryFailure']);

    if ($clientRequestId !== '') {
        validateIdentifierId($clientRequestId, 'clientRequestId');
    }

    if ($authUser['role'] === 'child') {
        $childId = (string)$authUser['id'];
        $childName = (string)$authUser['name'];
        $guardianId = !empty($authUser['guardian_id']) ? (string)$authUser['guardian_id'] : null;
    } else {
        $requestedChildId = validateOptionalString($input, ['childId', 'child_id'], 'childId', 64, '');
        if ($requestedChildId !== '') {
            validateIdentifierId($requestedChildId, 'childId');
            assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
            $childId = $requestedChildId;
        } else {
            $linked = getGuardianLinkedChildIds($pdo, $authUser['id']);
            if (empty($linked)) {
                sendError('No linked child found for this guardian account.', 400, 'NO_LINKED_CHILD');
            }
            $childId = $linked[0];
        }
        $cStmt = $pdo->prepare("SELECT `name` FROM `users` WHERE `id` = ? LIMIT 1");
        $cStmt->execute([$childId]);
        $childName = (string)($cStmt->fetchColumn() ?: 'Child');
        $guardianId = (string)$authUser['id'];
    }

    $pdo->beginTransaction();

    // 1. Check idempotency key or existing open SOS for this child
    $existingRow = null;
    if ($clientRequestId !== '') {
        $idempStmt = $pdo->prepare("
            SELECT s.*, u.`name` AS `childName`
            FROM `sos_requests` s
            INNER JOIN `users` u ON u.`id` = s.`child_id`
            WHERE s.`child_id` = ? AND s.`client_request_id` = ? AND s.`deleted_at` IS NULL
            LIMIT 1
            FOR UPDATE
        ");
        $idempStmt->execute([$childId, $clientRequestId]);
        $existingRow = $idempStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if (!$existingRow) {
        $activeStmt = $pdo->prepare("
            SELECT s.*, u.`name` AS `childName`
            FROM `sos_requests` s
            INNER JOIN `users` u ON u.`id` = s.`child_id`
            WHERE s.`child_id` = ?
              AND s.`status` IN ('created', 'dispatch_pending', 'dispatched', 'active', 'acknowledged')
              AND s.`deleted_at` IS NULL
            ORDER BY s.`triggered_at` DESC
            LIMIT 1
            FOR UPDATE
        ");
        $activeStmt->execute([$childId]);
        $existingRow = $activeStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if ($existingRow) {
        $logsBySos = fetchSosDispatchLogs($pdo, [(string)$existingRow['id']]);
        $dto = formatSosRequestDto($existingRow, $logsBySos[(string)$existingRow['id']] ?? []);
        $pdo->commit();

        sendSuccess('Active SOS alert is already recorded.', array_merge([
            'active' => $dto['active'],
            'duplicate' => true,
            'sosId' => $dto['id'],
            'safetyEventId' => $dto['safetyEventId'],
            'sentAt' => $dto['sentAt'],
            'locationShared' => $dto['locationShared'],
            'childId' => $dto['childId'],
            'status' => $dto['status'],
            'sos' => $dto,
        ]));
    }

    // 2. Create safety_event + initial CREATED sos_request
    $sosId = 'sos_' . bin2hex(random_bytes(8));
    $eventId = 'ev_' . bin2hex(random_bytes(8));

    $detail = "{$childName} triggered an Emergency SOS alert. "
        . ($locationShared ? 'Explicit emergency location sharing was enabled by user. ' : 'Location sharing was kept off. ')
        . 'Notification dispatch has been queued for guardian and designated emergency contacts.';

    $evStmt = $pdo->prepare("
        INSERT INTO `safety_events`
        (`id`, `child_id`, `type`, `title`, `category`, `detail`, `severity`, `status`, `signals`, `recommended_action`, `source_type`, `source_id`)
        VALUES (?, ?, 'sos', 'EMERGENCY SOS ALERT TRIGGERED', 'Emergency SOS', ?, 'high', 'open', ?, ?, 'sos', ?)
    ");
    $evStmt->execute([
        $eventId,
        $childId,
        $detail,
        json_encode([
            'Emergency SOS request created',
            $locationShared ? 'Explicit emergency location permission granted' : 'Location sharing disabled by default',
        ], JSON_UNESCAPED_UNICODE),
        "Acknowledge the SOS immediately and check responder dispatch status.",
        $sosId,
    ]);

    $sosStmt = $pdo->prepare("
        INSERT INTO `sos_requests`
        (`id`, `client_request_id`, `child_id`, `guardian_id`, `status`, `location_shared`, `location_summary`, `note`, `safety_event_id`, `dispatch_attempts`)
        VALUES (?, ?, ?, ?, 'created', ?, ?, ?, ?, 0)
    ");
    $sosStmt->execute([
        $sosId,
        $clientRequestId !== '' ? $clientRequestId : null,
        $childId,
        $guardianId,
        $locationShared ? 1 : 0,
        $locationSummary,
        $note !== '' ? $note : null,
        $eventId,
    ]);

    // 3. Transition CREATED -> DISPATCH_PENDING and assemble delivery targets
    $pdo->prepare("UPDATE `sos_requests` SET `status` = 'dispatch_pending' WHERE `id` = ?")->execute([$sosId]);

    $targets = [];
    if ($guardianId !== null && $guardianId !== '') {
        $gStmt = $pdo->prepare("SELECT `id`, `name`, `phone`, `email` FROM `users` WHERE `id` = ? LIMIT 1");
        $gStmt->execute([$guardianId]);
        $gRow = $gStmt->fetch(PDO::FETCH_ASSOC);
        $guardianName = (string)($gRow['name'] ?? 'Primary Guardian');

        $targets[] = [
            'recipientType' => 'guardian',
            'recipientId' => $guardianId,
            'recipientName' => $guardianName,
            'destination' => $guardianId,
            'channel' => 'in_app',
            'type' => 'sos',
            'actorUserId' => $childId,
            'title' => "EMERGENCY SOS from {$childName}",
            'body' => $detail,
            'referenceType' => 'sos_request',
            'referenceId' => $sosId,
            'simulateFailure' => $simulateFailure,
        ];

        if (!empty($gRow['phone'])) {
            $targets[] = [
                'recipientType' => 'guardian',
                'recipientId' => $guardianId,
                'recipientName' => $guardianName,
                'destination' => (string)$gRow['phone'],
                'channel' => 'sms',
                'simulateFailure' => $simulateFailure,
            ];
        }
    }

    if ($guardianId !== null && $guardianId !== '') {
        $ecStmt = $pdo->prepare("
            SELECT `id`, `name`, `phone`, `email`, `preferred_channel`
            FROM `emergency_contacts`
            WHERE `guardian_id` = ?
              AND `status` = 'active'
              AND `deleted_at` IS NULL
              AND `notify_on_sos` = 1
              AND (`child_id` IS NULL OR `child_id` = ?)
            ORDER BY `priority_order` ASC, `created_at` ASC
        ");
        $ecStmt->execute([$guardianId, $childId]);
        foreach ($ecStmt->fetchAll(PDO::FETCH_ASSOC) as $ec) {
            $chan = (string)($ec['preferred_channel'] ?: 'sms');
            if ($chan === 'in_app') {
                // External emergency contacts don't hold app accounts -> simulate SMS unless email selected
                $chan = !empty($ec['phone']) ? 'sms' : (!empty($ec['email']) ? 'email' : 'push');
            }
            $dest = ($chan === 'email') ? ($ec['email'] ?: $ec['phone']) : ($ec['phone'] ?: $ec['email']);
            $targets[] = [
                'recipientType' => 'emergency_contact',
                'recipientId' => (string)$ec['id'],
                'recipientName' => (string)$ec['name'],
                'destination' => (string)$dest,
                'channel' => $chan,
                'simulateFailure' => $simulateFailure,
            ];
        }
    }

    $dispatcher = new NotificationDispatcher($pdo);
    $dispatchResult = $dispatcher->dispatchSosTargets($sosId, $targets, 1);

    $finalStatus = $dispatchResult['allFailed'] || empty($targets) ? 'failed' : 'dispatched';
    $pdo->prepare("
        UPDATE `sos_requests`
        SET `status` = ?,
            `dispatch_attempts` = 1,
            `last_dispatch_at` = NOW()
        WHERE `id` = ?
    ")->execute([$finalStatus, $sosId]);

    $selSos = $pdo->prepare("
        SELECT s.*, u.`name` AS `childName`
        FROM `sos_requests` s
        INNER JOIN `users` u ON u.`id` = s.`child_id`
        WHERE s.`id` = ?
        LIMIT 1
    ");
    $selSos->execute([$sosId]);
    $sosRow = $selSos->fetch(PDO::FETCH_ASSOC);

    $dto = formatSosRequestDto($sosRow, $dispatchResult['logs']);

    recordAuditLog($pdo, $authUser, 'TRIGGER_SOS', 'sos_requests', $sosId, $childId, $finalStatus === 'failed' ? 'error' : 'success', [
        'status' => $finalStatus,
        'locationShared' => $locationShared,
        'sentCount' => $dispatchResult['sentCount'],
        'simulatedCount' => $dispatchResult['simulatedCount'],
        'failedCount' => $dispatchResult['failedCount'],
    ]);

    $pdo->commit();

    $message = $finalStatus === 'failed'
        ? 'SOS request recorded, but all notification delivery attempts failed.'
        : 'Emergency SOS recorded and alert channels processed.';

    sendSuccess($message, [
        'active' => $dto['active'],
        'duplicate' => false,
        'sosId' => $sosId,
        'safetyEventId' => $eventId,
        'sentAt' => $dto['sentAt'],
        'locationShared' => $locationShared,
        'childId' => $childId,
        'status' => $finalStatus,
        'sos' => $dto,
    ], 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('trigger_sos', $e);
    sendError('Failed to trigger Emergency SOS.', 500, 'INTERNAL_ERROR');
}
