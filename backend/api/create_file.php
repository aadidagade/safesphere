<?php
// backend/api/create_file.php - Persist file metadata and access permissions for authenticated child
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $input = readJsonInput();

    $name = validateRequiredString($input, ['name', 'originalName'], 'File name', 1, 255);
    $sizeLabel = validateOptionalString($input, ['size', 'sizeLabel'], 'File size', 50, '1.0 MB');
    $type = validateEnumValue(
        validateOptionalString($input, ['type', 'fileType'], 'File type', 20, 'doc'),
        ['pdf', 'ppt', 'image', 'doc', 'other'],
        'file type'
    );
    $course = validateOptionalString($input, ['course'], 'Category / course', 100, 'General Study');
    $visibility = validateEnumValue(
        validateOptionalString($input, ['visibility'], 'Visibility', 30, 'circle'),
        ['private', 'shared_friends', 'circle'],
        'file visibility'
    );

    $pdo->beginTransaction();

    $fileId = recordFileMetadata(
        $pdo,
        $authUser['id'],
        $name,
        $sizeLabel,
        $type,
        $course,
        'vault',
        null,
        $visibility
    );

    recordAuditLog($pdo, $authUser, 'SHARE_FILE_METADATA', 'file_metadata', $fileId, null, 'success', [
        'type' => $type,
        'visibility' => $visibility,
    ]);

    $pdo->commit();

    sendSuccess('File shared to circle.', [
        'file' => [
            'id' => $fileId,
            'ownerId' => $authUser['id'],
            'name' => $name,
            'size' => $sizeLabel,
            'type' => $type,
            'uploader' => 'You',
            'time' => 'Just now',
            'course' => $course,
            'visibility' => $visibility,
        ],
    ], 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('create_file', $e);
    sendError('Failed to save file metadata.', 500, 'INTERNAL_ERROR');
}
