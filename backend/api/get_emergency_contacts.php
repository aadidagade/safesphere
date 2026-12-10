<?php
// backend/api/get_emergency_contacts.php - Fetch configured emergency contacts for guardian family
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    if ($authUser['role'] === 'guardian') {
        $guardianId = $authUser['id'];
        $childFilterId = isset($_GET['child_id']) ? trim((string)$_GET['child_id']) : '';
        if ($childFilterId !== '') {
            validateIdentifierId($childFilterId, 'child_id');
            assertGuardianOwnsChild($pdo, $guardianId, $childFilterId);
        }
    } else {
        $guardianId = (string)($authUser['guardian_id'] ?? '');
        $childFilterId = $authUser['id'];
        if ($guardianId === '') {
            sendSuccess('No linked guardian emergency contacts yet.', [
                'contacts' => [],
            ]);
        }
    }

    if ($childFilterId !== '') {
        $stmt = $pdo->prepare("
            SELECT `id`, `guardian_id` AS `guardianId`, `child_id` AS `childId`, `name`, `relation`, `phone`, `email`,
                   `priority_order` AS `priorityOrder`, `notify_on_sos` AS `notifyOnSos`, `preferred_channel` AS `preferredChannel`,
                   `verified`, `verification_status` AS `verificationStatus`, `verified_at` AS `verifiedAt`, `created_at` AS `createdAt`
            FROM `emergency_contacts`
            WHERE `guardian_id` = ?
              AND `status` = 'active'
              AND `deleted_at` IS NULL
              AND (`child_id` IS NULL OR `child_id` = ?)
            ORDER BY `priority_order` ASC, `created_at` ASC
        ");
        $stmt->execute([$guardianId, $childFilterId]);
    } else {
        $stmt = $pdo->prepare("
            SELECT `id`, `guardian_id` AS `guardianId`, `child_id` AS `childId`, `name`, `relation`, `phone`, `email`,
                   `priority_order` AS `priorityOrder`, `notify_on_sos` AS `notifyOnSos`, `preferred_channel` AS `preferredChannel`,
                   `verified`, `verification_status` AS `verificationStatus`, `verified_at` AS `verifiedAt`, `created_at` AS `createdAt`
            FROM `emergency_contacts`
            WHERE `guardian_id` = ?
              AND `status` = 'active'
              AND `deleted_at` IS NULL
            ORDER BY `priority_order` ASC, `created_at` ASC
        ");
        $stmt->execute([$guardianId]);
    }

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $contacts = array_map(static fn (array $r): array => formatEmergencyContactDto($r), $rows);

    sendSuccess('Emergency contacts retrieved.', [
        'contacts' => $contacts,
    ]);
} catch (Throwable $e) {
    safeLogException('get_emergency_contacts', $e);
    sendError('Failed to fetch emergency contacts.', 500, 'INTERNAL_ERROR');
}
