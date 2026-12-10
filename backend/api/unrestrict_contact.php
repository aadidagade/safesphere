<?php
// backend/api/unrestrict_contact.php - Linked guardian lifts messaging and friend request restriction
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
    $childId = validateOptionalString($input, ['childId', 'child_id'], 'childId', 64, '');

    $pdo->beginTransaction();

    if ($childId !== '') {
        validateIdentifierId($childId, 'childId');
        assertGuardianOwnsChild($pdo, $authUser['id'], $childId);

        $stmt = $pdo->prepare("
            UPDATE `restricted_contacts`
            SET `status` = 'lifted',
                `lifted_at` = NOW(),
                `lifted_by` = ?
            WHERE `contact_id` = ? AND `child_id` = ? AND `status` = 'active'
        ");
        $stmt->execute([$authUser['id'], $contactId, $childId]);
    } else {
        $linkedChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
        if (empty($linkedChildIds)) {
            $stmt = $pdo->prepare("
                UPDATE `restricted_contacts`
                SET `status` = 'lifted',
                    `lifted_at` = NOW(),
                    `lifted_by` = ?
                WHERE `contact_id` = ? AND `guardian_id` = ? AND `status` = 'active'
            ");
            $stmt->execute([$authUser['id'], $contactId, $authUser['id']]);
        } else {
            $placeholders = implode(',', array_fill(0, count($linkedChildIds), '?'));
            $stmt = $pdo->prepare("
                UPDATE `restricted_contacts`
                SET `status` = 'lifted',
                    `lifted_at` = NOW(),
                    `lifted_by` = ?
                WHERE `contact_id` = ?
                  AND `status` = 'active'
                  AND (`guardian_id` = ? OR `child_id` IN ($placeholders))
            ");
            $stmt->execute(array_merge([$authUser['id'], $contactId, $authUser['id']], $linkedChildIds));
        }
    }

    $removedCount = $stmt->rowCount();
    recordAuditLog($pdo, $authUser, 'UNRESTRICT_CONTACT', 'restricted_contacts', null, $contactId, 'success', [
        'childId' => $childId !== '' ? $childId : null,
        'liftedCount' => $removedCount,
    ]);

    $pdo->commit();

    sendSuccess('Restriction lifted successfully.', [
        'contactId' => $contactId,
        'childId' => $childId !== '' ? $childId : null,
        'removedCount' => $removedCount,
        'status' => 'lifted',
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('unrestrict_contact', $e);
    sendError('Failed to lift restriction.', 500, 'INTERNAL_ERROR');
}
