<?php
// backend/api/create_post.php - Create post authored strictly by authenticated child
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $input = readJsonInput();

    $content = validateOptionalString($input, ['content'], 'Post content', 3000, '');
    $attachment = $input['attachment'] ?? null;

    if ($content === '' && empty($attachment)) {
        sendError('Post content or an attachment is required.', 400, 'VALIDATION_ERROR');
    }

    $attFileIdInput = '';
    $attName = null;
    $attSize = null;
    $attType = null;
    $attCourse = null;
    $cleanAttachment = null;

    if (!empty($attachment)) {
        if (!is_array($attachment)) {
            sendError('Invalid attachment format.', 400, 'VALIDATION_ERROR');
        }
        $attFileIdInput = validateOptionalString($attachment, ['fileId', 'file_id', 'id'], 'Attachment fileId', 64, '');
        if ($attFileIdInput !== '') {
            validateIdentifierId($attFileIdInput, 'attachment.fileId');
        }
        $attName = validateOptionalString($attachment, ['name'], 'Attachment name', 255, '');
        if ($attFileIdInput === '' && $attName === '') {
            sendError('Attachment name or fileId is required.', 400, 'VALIDATION_ERROR');
        }
        $attSize = validateOptionalString($attachment, ['size'], 'Attachment size', 50, '1.0 MB');
        $attType = validateEnumValue(
            validateOptionalString($attachment, ['type'], 'Attachment type', 20, 'doc'),
            ['pdf', 'ppt', 'image', 'doc'],
            'attachment type'
        );
        $attCourse = validateOptionalString($attachment, ['course'], 'Attachment category', 100, 'General');
    }

    $postId = 'post_' . bin2hex(random_bytes(8));
    $authorId = $authUser['id'];
    $authorName = $authUser['name'];
    $authorUsername = $authUser['username'];
    $authorInitials = $authUser['initials'] ?: sanitizeInitials($authorName, 'ST');
    $authorColor = $authUser['avatar_color'] ?: 'bg-indigo-600';
    $verified = (int)($authUser['verified'] ?? 1);

    $pdo->beginTransaction();

    $attachmentFileId = null;
    if ($attFileIdInput !== '') {
        $linkedFile = attachUploadedFileToContext($pdo, $attFileIdInput, $authorId, 'post', $postId, 'circle');
        $attachmentFileId = (string)$linkedFile['id'];
        $attName = (string)$linkedFile['original_name'];
        $attSize = (string)($linkedFile['size_label'] ?: $attSize);
        $attType = in_array((string)$linkedFile['file_type'], ['pdf', 'ppt', 'image', 'doc'], true) ? (string)$linkedFile['file_type'] : 'doc';
        $hasBinary = !empty($linkedFile['storage_key']);
        $cleanAttachment = [
            'fileId' => $attachmentFileId,
            'name' => $attName,
            'size' => $attSize,
            'type' => $attType,
            'course' => $attCourse,
            'mimeType' => $linkedFile['mime_type'] ?? null,
            'hasBinary' => $hasBinary,
            'scanStatus' => $linkedFile['scan_status'] ?? 'not_scanned',
            'downloadUrl' => $hasBinary ? "/api/download_file.php?id={$attachmentFileId}" : null,
        ];
    } elseif ($attName !== null && $attName !== '') {
        $attachmentFileId = recordFileMetadata(
            $pdo,
            $authorId,
            $attName,
            (string)$attSize,
            (string)$attType,
            (string)$attCourse,
            'post',
            $postId,
            'circle'
        );
        $cleanAttachment = [
            'fileId' => $attachmentFileId,
            'name' => $attName,
            'size' => $attSize,
            'type' => $attType,
            'course' => $attCourse,
            'hasBinary' => false,
            'scanStatus' => 'not_scanned',
            'downloadUrl' => null,
        ];
    }

    $stmt = $pdo->prepare("
        INSERT INTO `posts`
        (`id`, `author_id`, `author_name`, `author_username`, `author_initials`, `author_color`, `verified`, `content`, `attachment_name`, `attachment_size`, `attachment_type`, `attachment_course`, `attachment_file_id`, `likes`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
    ");
    $stmt->execute([
        $postId,
        $authorId,
        $authorName,
        $authorUsername,
        $authorInitials,
        $authorColor,
        $verified,
        $content,
        $attName,
        $attSize,
        $attType,
        $attCourse,
        $attachmentFileId,
    ]);

    $pdo->commit();

    sendSuccess('Post created successfully.', [
        'post' => [
            'id' => $postId,
            'authorId' => $authorId,
            'authorName' => $authorName,
            'authorUsername' => $authorUsername,
            'authorInitials' => $authorInitials,
            'authorColor' => $authorColor,
            'verified' => (bool)$verified,
            'time' => 'Just now',
            'content' => $content,
            'attachment' => $cleanAttachment,
            'likes' => 0,
            'isLiked' => false,
            'comments' => [],
        ],
    ], 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('create_post', $e);
    sendError('Failed to create post.', 500, 'INTERNAL_ERROR');
}
