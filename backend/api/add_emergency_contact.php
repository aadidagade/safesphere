<?php
// backend/api/add_emergency_contact.php - Linked guardian adds a trusted emergency contact
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput();

    $name = validateRequiredString($input, ['name'], 'Contact name', 2, 120);
    $relation = validateRequiredString($input, ['relation'], 'Relationship', 2, 80);
    $rawPhone = validateRequiredString($input, ['phone'], 'Phone number', 5, 40);
    $phone = validateEmergencyContactPhone($rawPhone);
    $rawEmail = validateOptionalString($input, ['email'], 'Email address', 150, '');
    $email = $rawEmail !== '' ? validateEmailAddress($rawEmail, 'contact email') : null;
    $childId = validateOptionalString($input, ['childId', 'child_id'], 'childId', 64, '');
    $notifyOnSos = array_key_exists('notifyOnSos', $input)
        ? (bool)$input['notifyOnSos']
        : (array_key_exists('notify_on_sos', $input) ? (bool)$input['notify_on_sos'] : true);
    $preferredChannel = validateEnumValue(
        validateOptionalString($input, ['preferredChannel', 'preferred_channel'], 'Preferred channel', 20, 'sms'),
        ['in_app', 'sms', 'email', 'push'],
        'preferred channel'
    );

    if ($preferredChannel === 'email' && ($email === null || $email === '')) {
        sendError('An email address is required when Email is selected as the preferred alert channel.', 400, 'VALIDATION_ERROR');
    }

    if ($childId !== '') {
        validateIdentifierId($childId, 'childId');
        assertGuardianOwnsChild($pdo, $authUser['id'], $childId);
    }

    $requestedPriority = isset($input['priorityOrder'])
        ? (int)$input['priorityOrder']
        : (isset($input['priority_order']) ? (int)$input['priority_order'] : 0);

    $pdo->beginTransaction();

    if ($requestedPriority > 0) {
        $priorityOrder = $requestedPriority;
        // Shift contacts at or below requested priority so ordering remains clean
        $shiftStmt = $pdo->prepare("
            UPDATE `emergency_contacts`
            SET `priority_order` = `priority_order` + 1
            WHERE `guardian_id` = ? AND `deleted_at` IS NULL AND `priority_order` >= ?
        ");
        $shiftStmt->execute([$authUser['id'], $priorityOrder]);
    } else {
        $priorityStmt = $pdo->prepare("
            SELECT COALESCE(MAX(`priority_order`), 0) + 1
            FROM `emergency_contacts`
            WHERE `guardian_id` = ? AND `deleted_at` IS NULL
        ");
        $priorityStmt->execute([$authUser['id']]);
        $priorityOrder = max(1, (int)$priorityStmt->fetchColumn());
    }

    $id = 'ec_' . bin2hex(random_bytes(8));
    $verifiedFlag = 1;
    $verificationStatus = 'verified';

    $stmt = $pdo->prepare("
        INSERT INTO `emergency_contacts`
        (`id`, `guardian_id`, `child_id`, `name`, `relation`, `phone`, `email`, `priority_order`, `notify_on_sos`, `preferred_channel`, `verified`, `verification_status`, `verified_at`, `status`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'active')
    ");
    $stmt->execute([
        $id,
        $authUser['id'],
        $childId !== '' ? $childId : null,
        $name,
        $relation,
        $phone,
        $email,
        $priorityOrder,
        $notifyOnSos ? 1 : 0,
        $preferredChannel,
        $verifiedFlag,
        $verificationStatus,
    ]);

    recordAuditLog($pdo, $authUser, 'ADD_EMERGENCY_CONTACT', 'emergency_contacts', $id, $childId !== '' ? $childId : null, 'success', [
        'priorityOrder' => $priorityOrder,
        'notifyOnSos' => $notifyOnSos,
        'preferredChannel' => $preferredChannel,
    ]);

    $fetchStmt = $pdo->prepare("
        SELECT `id`, `guardian_id` AS `guardianId`, `child_id` AS `childId`, `name`, `relation`, `phone`, `email`,
               `priority_order` AS `priorityOrder`, `notify_on_sos` AS `notifyOnSos`, `preferred_channel` AS `preferredChannel`,
               `verified`, `verification_status` AS `verificationStatus`, `verified_at` AS `verifiedAt`, `created_at` AS `createdAt`
        FROM `emergency_contacts`
        WHERE `id` = ?
        LIMIT 1
    ");
    $fetchStmt->execute([$id]);
    $row = $fetchStmt->fetch(PDO::FETCH_ASSOC);

    $pdo->commit();

    sendSuccess('Emergency contact added.', [
        'contact' => formatEmergencyContactDto($row),
    ], 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('add_emergency_contact', $e);
    sendError('Failed to add emergency contact.', 500, 'INTERNAL_ERROR');
}
