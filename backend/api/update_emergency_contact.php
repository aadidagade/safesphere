<?php
// backend/api/update_emergency_contact.php - Linked guardian updates, prioritizes, or verifies an emergency contact
require_once __DIR__ . '/../config/bootstrap.php';

requireMethods(['POST', 'PUT', 'PATCH']);

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput();
    $contactId = validateIdentifierId(
        validateRequiredString($input, ['id', 'contactId'], 'contactId', 1, 64),
        'contactId'
    );

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT *
        FROM `emergency_contacts`
        WHERE `id` = ? AND `status` = 'active' AND `deleted_at` IS NULL
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$contactId]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        $pdo->rollBack();
        sendError('Emergency contact not found.', 404, 'NOT_FOUND');
    }

    assertResourceOwner((string)$existing['guardian_id'], $authUser['id'], 'Forbidden: You can only manage your own emergency contacts.');

    $name = array_key_exists('name', $input)
        ? validateRequiredString($input, ['name'], 'Contact name', 2, 120)
        : (string)$existing['name'];
    $relation = array_key_exists('relation', $input)
        ? validateRequiredString($input, ['relation'], 'Relationship', 2, 80)
        : (string)$existing['relation'];
    $phone = array_key_exists('phone', $input)
        ? validateEmergencyContactPhone(validateRequiredString($input, ['phone'], 'Phone number', 5, 40))
        : (string)$existing['phone'];

    $email = $existing['email'];
    if (array_key_exists('email', $input)) {
        $rawEmail = trim((string)($input['email'] ?? ''));
        $email = $rawEmail !== '' ? validateEmailAddress($rawEmail, 'contact email') : null;
    }

    $childId = $existing['child_id'];
    if (array_key_exists('childId', $input) || array_key_exists('child_id', $input)) {
        $rawChildId = trim((string)($input['childId'] ?? $input['child_id'] ?? ''));
        if ($rawChildId !== '') {
            validateIdentifierId($rawChildId, 'childId');
            assertGuardianOwnsChild($pdo, $authUser['id'], $rawChildId);
            $childId = $rawChildId;
        } else {
            $childId = null;
        }
    }

    $notifyOnSos = array_key_exists('notifyOnSos', $input)
        ? ((bool)$input['notifyOnSos'] ? 1 : 0)
        : (array_key_exists('notify_on_sos', $input) ? ((bool)$input['notify_on_sos'] ? 1 : 0) : (int)$existing['notify_on_sos']);

    $preferredChannel = array_key_exists('preferredChannel', $input) || array_key_exists('preferred_channel', $input)
        ? validateEnumValue(
            validateOptionalString($input, ['preferredChannel', 'preferred_channel'], 'Preferred channel', 20, 'sms'),
            ['in_app', 'sms', 'email', 'push'],
            'preferred channel'
        )
        : (string)($existing['preferred_channel'] ?: 'sms');

    if ($preferredChannel === 'email' && ($email === null || $email === '')) {
        $pdo->rollBack();
        sendError('An email address is required when Email is selected as preferred channel.', 400, 'VALIDATION_ERROR');
    }

    $priorityOrder = (int)$existing['priority_order'];
    if (isset($input['priorityOrder']) || isset($input['priority_order'])) {
        $reqPriority = (int)($input['priorityOrder'] ?? $input['priority_order']);
        if ($reqPriority < 1 || $reqPriority > 100) {
            $pdo->rollBack();
            sendError('Priority order must be between 1 and 100.', 400, 'VALIDATION_ERROR');
        }
        $priorityOrder = $reqPriority;
    }

    $verifyRequested = !empty($input['verify']) || array_key_exists('verified', $input);
    $verified = $verifyRequested
        ? (array_key_exists('verified', $input) ? ((bool)$input['verified'] ? 1 : 0) : 1)
        : 1;
    $verificationStatus = $verified === 1 ? 'verified' : 'unverified';

    $upd = $pdo->prepare("
        UPDATE `emergency_contacts`
        SET `child_id` = ?,
            `name` = ?,
            `relation` = ?,
            `phone` = ?,
            `email` = ?,
            `priority_order` = ?,
            `notify_on_sos` = ?,
            `preferred_channel` = ?,
            `verified` = ?,
            `verification_status` = ?,
            `verified_at` = CASE WHEN ? = 1 THEN COALESCE(`verified_at`, NOW()) ELSE NULL END
        WHERE `id` = ? AND `guardian_id` = ?
    ");
    $upd->execute([
        $childId,
        $name,
        $relation,
        $phone,
        $email,
        $priorityOrder,
        $notifyOnSos,
        $preferredChannel,
        $verified,
        $verificationStatus,
        $verified,
        $contactId,
        $authUser['id'],
    ]);

    recordAuditLog($pdo, $authUser, 'UPDATE_EMERGENCY_CONTACT', 'emergency_contacts', $contactId, $childId, 'success', [
        'priorityOrder' => $priorityOrder,
        'notifyOnSos' => (bool)$notifyOnSos,
        'preferredChannel' => $preferredChannel,
        'verificationStatus' => $verificationStatus,
    ]);

    $fetchStmt = $pdo->prepare("
        SELECT `id`, `guardian_id` AS `guardianId`, `child_id` AS `childId`, `name`, `relation`, `phone`, `email`,
               `priority_order` AS `priorityOrder`, `notify_on_sos` AS `notifyOnSos`, `preferred_channel` AS `preferredChannel`,
               `verified`, `verification_status` AS `verificationStatus`, `verified_at` AS `verifiedAt`, `created_at` AS `createdAt`
        FROM `emergency_contacts`
        WHERE `id` = ?
        LIMIT 1
    ");
    $fetchStmt->execute([$contactId]);
    $updatedRow = $fetchStmt->fetch(PDO::FETCH_ASSOC);

    $pdo->commit();

    sendSuccess('Emergency contact updated.', [
        'contact' => formatEmergencyContactDto($updatedRow),
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('update_emergency_contact', $e);
    sendError('Failed to update emergency contact.', 500, 'INTERNAL_ERROR');
}
