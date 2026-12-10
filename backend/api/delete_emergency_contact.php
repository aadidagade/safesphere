<?php
// backend/api/delete_emergency_contact.php - Linked guardian removes an emergency contact
require_once __DIR__ . '/../config/bootstrap.php';

requireMethods(['POST', 'DELETE']);

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput();
    $contactId = validateIdentifierId(
        validateRequiredString($input, ['id', 'contactId'], 'contactId', 1, 64),
        'contactId'
    );

    $check = $pdo->prepare("
        SELECT `id`, `guardian_id`
        FROM `emergency_contacts`
        WHERE `id` = ? AND `deleted_at` IS NULL
        LIMIT 1
    ");
    $check->execute([$contactId]);
    $row = $check->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        sendError('Emergency contact not found.', 404, 'NOT_FOUND');
    }

    assertResourceOwner($row['guardian_id'], $authUser['id'], 'Forbidden: You can only remove your own emergency contacts.');

    $upd = $pdo->prepare("
        UPDATE `emergency_contacts`
        SET `status` = 'inactive', `deleted_at` = NOW()
        WHERE `id` = ? AND `guardian_id` = ?
    ");
    $upd->execute([$contactId, $authUser['id']]);

    recordAuditLog($pdo, $authUser, 'REMOVE_EMERGENCY_CONTACT', 'emergency_contacts', $contactId);

    sendSuccess('Emergency contact removed.', [
        'id' => $contactId,
    ]);
} catch (Throwable $e) {
    safeLogException('delete_emergency_contact', $e);
    sendError('Failed to remove emergency contact.', 500, 'INTERNAL_ERROR');
}
