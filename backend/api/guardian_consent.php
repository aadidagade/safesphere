<?php
// backend/api/guardian_consent.php - Guardian consent management, withdrawal & child account erasure
require_once __DIR__ . '/../config/bootstrap.php';

$method = requireMethods(['GET', 'POST']);

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);
    $guardianId = (string)$authUser['id'];

    if ($method === 'GET') {
        $childId = isset($_GET['childId']) ? trim((string)$_GET['childId']) : '';
        if ($childId !== '') {
            assertGuardianOwnsChild($pdo, $guardianId, $childId);
            $stmt = $pdo->prepare("
                SELECT `id`, `child_id`, `consent_type`, `consent_version`, `status`, `granted_at`, `withdrawn_at`, `withdrawal_reason`
                FROM `guardian_consent_records`
                WHERE `guardian_id` = ? AND `child_id` = ?
                ORDER BY `granted_at` DESC
            ");
            $stmt->execute([$guardianId, $childId]);
        } else {
            $stmt = $pdo->prepare("
                SELECT `id`, `child_id`, `consent_type`, `consent_version`, `status`, `granted_at`, `withdrawn_at`, `withdrawal_reason`
                FROM `guardian_consent_records`
                WHERE `guardian_id` = ?
                ORDER BY `granted_at` DESC
            ");
            $stmt->execute([$guardianId]);
        }

        $records = array_map(static function (array $r): array {
            return [
                'id' => (string)$r['id'],
                'childId' => (string)$r['child_id'],
                'consentType' => (string)$r['consent_type'],
                'consentVersion' => (string)$r['consent_version'],
                'status' => (string)$r['status'],
                'grantedAt' => $r['granted_at'],
                'withdrawnAt' => $r['withdrawn_at'],
                'withdrawalReason' => $r['withdrawal_reason'],
            ];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));

        sendSuccess('Consent records retrieved.', ['records' => $records]);
    }

    $input = readJsonInput();
    $action = validateEnumValue(
        validateRequiredString($input, ['action'], 'action', 1, 32),
        ['grant', 'withdraw', 'delete_child_account'],
        'action'
    );
    $childId = validateIdentifierId(validateRequiredString($input, ['childId', 'child_id'], 'childId', 2, 64), 'childId');
    assertGuardianOwnsChild($pdo, $guardianId, $childId);

    if ($action === 'grant') {
        $consentType = validateEnumValue(
            validateOptionalString($input, ['consentType'], 'consentType', 48, 'account_creation'),
            ['account_creation', 'ai_safety_analysis', 'emergency_location'],
            'consentType'
        );
        $version = validateOptionalString($input, ['consentVersion'], 'consentVersion', 32, 'v1.0-draft');
        $id = 'gcr_' . bin2hex(random_bytes(8));
        $pdo->prepare("
            INSERT INTO `guardian_consent_records` (`id`, `guardian_id`, `child_id`, `consent_type`, `consent_version`, `status`)
            VALUES (?, ?, ?, ?, ?, 'granted')
        ")->execute([$id, $guardianId, $childId, $consentType, $version]);

        recordAuditLog($pdo, $authUser, 'GUARDIAN_CONSENT_GRANTED', 'guardian_consent_records', $id, $childId, 'success', [
            'consentType' => $consentType,
            'consentVersion' => $version,
        ]);

        sendSuccess('Guardian consent recorded.', ['id' => $id, 'status' => 'granted', 'consentType' => $consentType], 201);
    }

    if ($action === 'withdraw') {
        $consentType = validateOptionalString($input, ['consentType'], 'consentType', 48, '');
        $reason = validateOptionalString($input, ['reason'], 'reason', 255, 'Withdrawn by guardian');

        if ($consentType !== '') {
            $upd = $pdo->prepare("
                UPDATE `guardian_consent_records`
                SET `status` = 'withdrawn', `withdrawn_at` = UTC_TIMESTAMP(), `withdrawal_reason` = ?
                WHERE `guardian_id` = ? AND `child_id` = ? AND `consent_type` = ? AND `status` = 'granted'
            ");
            $upd->execute([$reason, $guardianId, $childId, $consentType]);
        } else {
            $upd = $pdo->prepare("
                UPDATE `guardian_consent_records`
                SET `status` = 'withdrawn', `withdrawn_at` = UTC_TIMESTAMP(), `withdrawal_reason` = ?
                WHERE `guardian_id` = ? AND `child_id` = ? AND `status` = 'granted'
            ");
            $upd->execute([$reason, $guardianId, $childId]);
        }

        recordAuditLog($pdo, $authUser, 'GUARDIAN_CONSENT_WITHDRAWN', 'guardian_consent_records', $childId, $childId, 'success', [
            'consentType' => $consentType !== '' ? $consentType : 'all',
            'updatedRows' => $upd->rowCount(),
        ]);

        sendSuccess('Guardian consent withdrawn.', [
            'childId' => $childId,
            'withdrawnCount' => $upd->rowCount(),
        ]);
    }

    // action === 'delete_child_account'
    $reason = validateOptionalString($input, ['reason'], 'reason', 255, 'Guardian requested account deletion');
    $pdo->beginTransaction();

    $pdo->prepare("
        UPDATE `guardian_consent_records`
        SET `status` = 'withdrawn', `withdrawn_at` = UTC_TIMESTAMP(), `withdrawal_reason` = ?
        WHERE `guardian_id` = ? AND `child_id` = ? AND `status` = 'granted'
    ")->execute([$reason, $guardianId, $childId]);

    $pdo->prepare("
        UPDATE `user_sessions`
        SET `revoked_at` = UTC_TIMESTAMP()
        WHERE `user_id` = ? AND `revoked_at` IS NULL
    ")->execute([$childId]);

    $anonEmail = 'deleted_' . bin2hex(random_bytes(6)) . '@anonymized.local';
    $anonUsername = 'deleted_' . bin2hex(random_bytes(6));
    $pdo->prepare("
        UPDATE `users`
        SET `deleted_at` = UTC_TIMESTAMP(),
            `account_status` = 'deactivated',
            `name` = 'Deleted Account',
            `email` = ?,
            `username` = ?,
            `phone` = NULL,
            `password_hash` = ''
        WHERE `id` = ? AND `guardian_id` = ? AND `role` = 'child'
    ")->execute([$anonEmail, $anonUsername, $childId, $guardianId]);

    recordAuditLog($pdo, $authUser, 'CHILD_ACCOUNT_DELETED', 'users', $childId, $childId, 'success', [
        'reason' => $reason,
    ]);

    $pdo->commit();
    sendSuccess('Child account deleted and sessions revoked.', ['childId' => $childId, 'deleted' => true]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('guardian_consent', $e);
    sendError('Failed to process guardian consent request.', 500, 'INTERNAL_ERROR');
}
