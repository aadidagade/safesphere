<?php
// backend/api/download_file.php - Authorized private file streaming endpoint (no public storage paths exposed)
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $fileId = validateIdentifierId(
        validateRequiredString($_GET, ['id', 'file_id', 'fileId'], 'fileId', 1, 64),
        'fileId'
    );
    $inlineRequested = isset($_GET['inline']) && in_array((string)$_GET['inline'], ['1', 'true'], true);

    $stmt = $pdo->prepare("
        SELECT *
        FROM `file_metadata`
        WHERE `id` = ?
        LIMIT 1
    ");
    $stmt->execute([$fileId]);
    $fileRow = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$fileRow) {
        sendError('File not found.', 404, 'NOT_FOUND');
    }

    $access = canUserAccessFile($pdo, $authUser, $fileRow);
    if (!$access['allowed']) {
        recordAuditLog($pdo, $authUser, 'DOWNLOAD_FILE_DENIED', 'file_metadata', $fileId, (string)$fileRow['owner_id'], 'denied', [
            'reasonCode' => $access['code'],
        ]);
        sendError($access['reason'], $access['status'], $access['code']);
    }

    $storageKey = (string)($fileRow['storage_key'] ?? '');
    if ($storageKey === '') {
        sendError('No binary file payload exists for this metadata item.', 404, 'FILE_BINARY_NOT_FOUND');
    }

    $driver = getFileStorageDriver();
    if (!$driver->exists($storageKey)) {
        sendError('Stored file payload is no longer available.', 404, 'FILE_BINARY_NOT_FOUND');
    }

    $mimeType = trim((string)($fileRow['mime_type'] ?? 'application/octet-stream'));
    if ($mimeType === '') {
        $mimeType = 'application/octet-stream';
    }

    // Inline disposition strictly allowed only for safe raster images and PDFs
    $inlineSafeMimes = ['application/pdf', 'image/png', 'image/jpeg', 'image/webp', 'image/gif'];
    $disposition = ($inlineRequested && in_array($mimeType, $inlineSafeMimes, true)) ? 'inline' : 'attachment';

    $safeFilename = sanitizeDisplayFilename((string)($fileRow['original_name'] ?? 'safesphere-file'));
    $asciiFallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $safeFilename) ?: 'safesphere-file';
    $utf8Encoded = rawurlencode($safeFilename);
    $sizeBytes = (int)($fileRow['size_bytes'] ?? 0);

    recordAuditLog($pdo, $authUser, 'DOWNLOAD_FILE', 'file_metadata', $fileId, (string)$fileRow['owner_id'], 'success', [
        'disposition' => $disposition,
        'mimeType' => $mimeType,
    ]);

    while (ob_get_level() > 0) {
        @ob_end_clean();
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header("Content-Type: {$mimeType}");
    header("Content-Disposition: {$disposition}; filename=\"{$asciiFallback}\"; filename*=UTF-8''{$utf8Encoded}");
    if ($sizeBytes > 0) {
        header("Content-Length: {$sizeBytes}");
    }

    $driver->streamToOutput($storageKey);
    exit();
} catch (Throwable $e) {
    safeLogException('download_file', $e);
    sendError('Failed to download file.', 500, 'INTERNAL_ERROR');
}
