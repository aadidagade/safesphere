<?php
// backend/api/get_restricted_contacts.php - Get restricted contacts scoped to authenticated family/child
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $requestedChildId = isset($_GET['child_id']) ? trim((string)$_GET['child_id']) : '';

    if ($authUser['role'] === 'child') {
        if ($requestedChildId !== '' && $requestedChildId !== $authUser['id']) {
            sendError('Forbidden: You cannot inspect another child\'s restrictions.', 403, 'FORBIDDEN_CHILD_ACCESS');
        }

        $stmt = $pdo->prepare("
            SELECT `child_id`, `contact_id`, `contact_name`, `reason`
            FROM `restricted_contacts`
            WHERE `child_id` = ? AND `status` = 'active'
        ");
        $stmt->execute([$authUser['id']]);
    } else {
        if ($requestedChildId !== '') {
            validateIdentifierId($requestedChildId, 'child_id');
            assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);

            $stmt = $pdo->prepare("
                SELECT `child_id`, `contact_id`, `contact_name`, `reason`
                FROM `restricted_contacts`
                WHERE `child_id` = ?
                  AND `status` = 'active'
                  AND (`guardian_id` = ? OR `guardian_id` IS NULL OR `guardian_id` = '')
            ");
            $stmt->execute([$requestedChildId, $authUser['id']]);
        } else {
            $linkedChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
            if (empty($linkedChildIds)) {
                sendSuccess('Restricted contacts retrieved.', [
                    'restrictedIds' => [],
                    'restrictions' => [],
                ]);
            }
            $placeholders = implode(',', array_fill(0, count($linkedChildIds), '?'));
            $stmt = $pdo->prepare("
                SELECT `child_id`, `contact_id`, `contact_name`, `reason`
                FROM `restricted_contacts`
                WHERE `status` = 'active'
                  AND (`guardian_id` = ? OR `child_id` IN ($placeholders))
            ");
            $stmt->execute(array_merge([$authUser['id']], $linkedChildIds));
        }
    }

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $ids = array_values(array_unique(array_map(static function (array $r): string {
        return (string)$r['contact_id'];
    }, $rows)));

    sendSuccess('Restricted contacts retrieved.', [
        'restrictedIds' => $ids,
        'restrictions' => $rows,
    ]);
} catch (Throwable $e) {
    safeLogException('get_restricted_contacts', $e);
    sendError('Failed to fetch restricted contacts.', 500, 'INTERNAL_ERROR');
}
