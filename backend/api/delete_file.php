<?php
// backend/api/delete_file.php - Authorized file deletion removing permissions and private stored object
require_once __DIR__ . '/../config/bootstrap.php';

requireMethods(['POST', 'DELETE']);

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $input = readJsonInput(true);
    $fileId = validateIdentifierId(
        validateRequiredString($input ?: $_GET, ['fileId', 'id', 'file_id'], 'fileId', 1, 64),
        'fileId'
    );

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT *
        FROM `file_metadata`
        WHERE `id` = ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$fileId]);
    $fileRow = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$fileRow || ($fileRow['status'] ?? '') === 'deleted' || !empty($fileRow['deleted_at'])) {
        $pdo->rollBack();
        sendError('File not found.', 404, 'NOT_FOUND');
    }

    assertResourceOwner((string)$fileRow['owner_id'], (string)$authUser['id'], 'Forbidden: You can only delete files you own.');

    $pdo->prepare("
        UPDATE `file_metadata`
        SET `status` = 'deleted',
            `deleted_at` = NOW()
        WHERE `id` = ?
    ")->execute([$fileId]);

    $pdo->prepare("
        UPDATE `file_access_permissions`
        SET `revoked_at` = COALESCE(`revoked_at`, NOW())
        WHERE `file_id` = ? AND `revoked_at` IS NULL
    ")->execute([$fileId]);

    $storageKey = (string)($fileRow['storage_key'] ?? '');
    $blobRemoved = true;
    if ($storageKey !== '') {
        $blobRemoved = getFileStorageDriver()->delete($storageKey);
    }

    recordAuditLog($pdo, $authUser, 'DELETE_PRIVATE_FILE', 'file_metadata', $fileId, null, 'success', [
        'blobRemoved' => $blobRemoved,
    ]);

    $pdo->commit();

    sendSuccess('File deleted securely.', [
        'fileId' => $fileId,
        'deleted' => true,
        'blobRemoved' => $blobRemoved,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('delete_file', $e);
    sendError('Failed to delete file.', 500, 'INTERNAL_ERROR');
}
