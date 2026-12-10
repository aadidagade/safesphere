<?php
// backend/api/upload_file.php - Authenticated multipart file upload into private storage outside public web root
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    if (empty($_FILES['file']) || !is_array($_FILES['file'])) {
        sendError('No file payload received. Please select a file to upload.', 400, 'VALIDATION_ERROR');
    }

    $uploaded = $_FILES['file'];
    $uploadErr = (int)($uploaded['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($uploadErr !== UPLOAD_ERR_OK) {
        if ($uploadErr === UPLOAD_ERR_INI_SIZE || $uploadErr === UPLOAD_ERR_FORM_SIZE) {
            sendError('File exceeds maximum server upload size limit.', 413, 'FILE_TOO_LARGE');
        }
        if ($uploadErr === UPLOAD_ERR_NO_FILE) {
            sendError('Please select a non-empty file to upload.', 400, 'VALIDATION_ERROR');
        }
        sendError('File upload failed during transfer.', 400, 'UPLOAD_ERROR');
    }

    $sourceContext = validateEnumValue(
        trim((string)($_POST['sourceContext'] ?? $_POST['source_context'] ?? 'vault')),
        ['vault', 'post', 'chat'],
        'source context'
    );

    $defaultVis = $sourceContext === 'chat' ? 'shared_friends' : 'circle';
    $visibility = validateEnumValue(
        trim((string)($_POST['visibility'] ?? $defaultVis)),
        ['private', 'shared_friends', 'circle'],
        'file visibility'
    );

    $course = trim((string)($_POST['course'] ?? ($sourceContext === 'chat' ? 'Shared File' : 'General Study')));
    if ($course === '') {
        $course = 'General Study';
    }
    $course = substr($course, 0, 100);

    $recipientId = trim((string)($_POST['recipientId'] ?? $_POST['recipient_id'] ?? ''));
    if ($recipientId !== '') {
        validateIdentifierId($recipientId, 'recipientId');
        assertUsersFriends($pdo, (string)$authUser['id'], $recipientId);
        assertMessagingNotRestricted($pdo, (string)$authUser['id'], $recipientId);
    }

    $tmpPath = (string)($uploaded['tmp_name'] ?? '');
    $clientFilename = (string)($uploaded['name'] ?? 'attachment');

    // Never trust client MIME type or client paths: inspect via finfo, verify content structure, store under randomized key
    $storedMeta = inspectAndStoreFileUpload($tmpPath, $clientFilename, true);

    $pdo->beginTransaction();

    $fileId = recordFileMetadata(
        $pdo,
        (string)$authUser['id'],
        $storedMeta['originalName'],
        $storedMeta['sizeLabel'],
        $storedMeta['fileType'],
        $course,
        $sourceContext,
        null,
        $visibility,
        $recipientId !== '' ? $recipientId : null,
        $storedMeta
    );

    if ($recipientId !== '' && $recipientId !== $authUser['id']) {
        $dispatcher = new NotificationDispatcher($pdo);
        $dispatcher->dispatchNotification([
            'recipientId' => $recipientId,
            'actorUserId' => $authUser['id'],
            'type' => 'file_share',
            'title' => "{$authUser['name']} shared a file with you",
            'body' => "{$storedMeta['originalName']} ({$storedMeta['sizeLabel']})",
            'referenceType' => 'file',
            'referenceId' => $fileId,
        ], ['in_app']);
    }

    recordAuditLog($pdo, $authUser, 'UPLOAD_PRIVATE_FILE', 'file_metadata', $fileId, $recipientId !== '' ? $recipientId : null, 'success', [
        'fileType' => $storedMeta['fileType'],
        'mimeType' => $storedMeta['mimeType'],
        'sizeBytes' => $storedMeta['sizeBytes'],
        'visibility' => $visibility,
        'sourceContext' => $sourceContext,
        'scanStatus' => $storedMeta['scanStatus'],
    ]);

    $pdo->commit();

    sendSuccess('File uploaded securely.', [
        'file' => [
            'id' => $fileId,
            'ownerId' => $authUser['id'],
            'name' => $storedMeta['originalName'],
            'size' => $storedMeta['sizeLabel'],
            'sizeBytes' => $storedMeta['sizeBytes'],
            'mimeType' => $storedMeta['mimeType'],
            'type' => $storedMeta['fileType'],
            'uploader' => 'You',
            'time' => 'Just now',
            'course' => $course,
            'visibility' => $visibility,
            'sourceContext' => $sourceContext,
            'hasBinary' => true,
            'isOwner' => true,
            'scanStatus' => $storedMeta['scanStatus'],
            'scanConfigured' => $storedMeta['scanConfigured'],
            'downloadUrl' => "/api/download_file.php?id={$fileId}",
        ],
    ], 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('upload_file', $e);
    sendError('Failed to upload file securely.', 500, 'INTERNAL_ERROR');
}
