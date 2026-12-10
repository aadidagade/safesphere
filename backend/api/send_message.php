<?php
// backend/api/send_message.php - Direct messaging between verified, unrestricted friends with deduplication
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $input = readJsonInput();

    $receiverId = validateIdentifierId(
        validateRequiredString($input, ['receiverId', 'receiver_id'], 'receiverId', 1, 64),
        'receiverId'
    );
    $text = validateOptionalString($input, ['text'], 'Message text', 2000, '');
    $attachment = $input['attachment'] ?? null;
    $clientMessageId = validateOptionalString($input, ['clientMessageId', 'client_message_id'], 'clientMessageId', 64, '');

    if ($clientMessageId !== '' && !preg_match('/^[A-Za-z0-9_.:-]+$/', $clientMessageId)) {
        sendError('Invalid clientMessageId format.', 400, 'VALIDATION_ERROR');
    }

    if ($text === '' && empty($attachment)) {
        sendError('Message text or an attachment is required.', 400, 'VALIDATION_ERROR');
    }

    $senderId = (string)$authUser['id'];
    if ($receiverId === $senderId) {
        sendError('You cannot send direct messages to yourself.', 400, 'SELF_MESSAGE');
    }

    // Verify recipient exists and is an active child account
    $rStmt = $pdo->prepare("
        SELECT `id`, `name`, `username`, `account_status`, `deleted_at`
        FROM `users`
        WHERE `id` = ? AND `role` = 'child'
        LIMIT 1
    ");
    $rStmt->execute([$receiverId]);
    $receiver = $rStmt->fetch(PDO::FETCH_ASSOC);
    if (!$receiver || !empty($receiver['deleted_at']) || ($receiver['account_status'] ?? 'active') !== 'active') {
        sendError('Recipient student account not found.', 404, 'RECEIVER_NOT_FOUND');
    }

    // Enforce verified friendship, no block in either direction, and no guardian restriction
    assertUsersFriends($pdo, $senderId, (string)$receiver['id']);
    assertMessagingNotRestricted($pdo, $senderId, (string)$receiver['id']);

    $attFileIdInput = '';
    $attName = null;
    $attSize = null;
    $attType = null;
    $attCourse = null;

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
            ['pdf', 'ppt', 'image', 'doc', 'other'],
            'attachment type'
        );
        $attCourse = validateOptionalString($attachment, ['course'], 'Attachment category', 100, 'Shared File');
    }

    // Derive deterministic canonical chat_id server-side (never trust client-supplied chatId/senderId)
    $canonicalChatId = computeCanonicalChatId((string)$authUser['username'], (string)$receiver['username']);

    $pdo->beginTransaction();

    // Prevent duplicate submissions when clientMessageId is reused
    if ($clientMessageId !== '') {
        $dupStmt = $pdo->prepare("
            SELECT *, DATE_FORMAT(`created_at`, '%h:%i %p') AS `time`
            FROM `messages`
            WHERE `sender_id` = ? AND `client_message_id` = ?
            LIMIT 1
            FOR UPDATE
        ");
        $dupStmt->execute([$senderId, $clientMessageId]);
        $existingMsg = $dupStmt->fetch(PDO::FETCH_ASSOC);
        if ($existingMsg) {
            $pdo->commit();
            sendSuccess('Message already recorded.', [
                'msgId' => $existingMsg['id'],
                'chatId' => $existingMsg['chat_id'],
                'duplicate' => true,
                'message' => formatMessageDto($existingMsg, $senderId),
            ], 200);
        }
    }

    $msgId = 'msg_' . bin2hex(random_bytes(8));

    $attachmentFileId = null;
    if ($attFileIdInput !== '') {
        $linkedFile = attachUploadedFileToContext(
            $pdo,
            $attFileIdInput,
            $senderId,
            'chat',
            $msgId,
            'shared_friends',
            (string)$receiver['id']
        );
        $attachmentFileId = (string)$linkedFile['id'];
        $attName = (string)$linkedFile['original_name'];
        $attSize = (string)($linkedFile['size_label'] ?: $attSize);
        $attType = (string)($linkedFile['file_type'] ?: $attType);
    } elseif ($attName !== null && $attName !== '') {
        $attachmentFileId = recordFileMetadata(
            $pdo,
            $senderId,
            $attName,
            (string)$attSize,
            (string)$attType,
            (string)$attCourse,
            'chat',
            $msgId,
            'shared_friends',
            (string)$receiver['id']
        );
    }

    $stmt = $pdo->prepare("
        INSERT INTO `messages`
        (`id`, `client_message_id`, `chat_id`, `sender_id`, `sender_name`, `receiver_id`, `receiver_name`, `text`, `attachment_name`, `attachment_size`, `attachment_type`, `attachment_course`, `attachment_file_id`, `is_read`, `delivery_status`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'sent')
    ");
    $stmt->execute([
        $msgId,
        $clientMessageId !== '' ? $clientMessageId : null,
        $canonicalChatId,
        $senderId,
        $authUser['name'],
        $receiver['id'],
        $receiver['name'],
        $text,
        $attName,
        $attSize,
        $attType,
        $attCourse,
        $attachmentFileId,
    ]);

    createUserNotification(
        $pdo,
        (string)$receiver['id'],
        $senderId,
        'message',
        "New message from {$authUser['name']}",
        null,
        'chat',
        $canonicalChatId
    );

    recordAuditLog($pdo, $authUser, 'SEND_DIRECT_MESSAGE', 'messages', $msgId, (string)$receiver['id'], 'success', [
        'chatId' => $canonicalChatId,
        'hasAttachment' => $attName !== null,
    ]);

    $fetchStmt = $pdo->prepare("
        SELECT m.*, DATE_FORMAT(m.`created_at`, '%h:%i %p') AS `time`,
               fm.`storage_key` AS `file_storage_key`, fm.`mime_type` AS `file_mime_type`,
               fm.`status` AS `file_status`, fm.`scan_status` AS `file_scan_status`
        FROM `messages` m
        LEFT JOIN `file_metadata` fm ON fm.`id` = m.`attachment_file_id`
        WHERE m.`id` = ? LIMIT 1
    ");
    $fetchStmt->execute([$msgId]);
    $createdRow = $fetchStmt->fetch(PDO::FETCH_ASSOC);

    $pdo->commit();

    // Non-blocking post-persistence analysis hook (with default disabled mode, records skipped job & never invokes AI)
    $analysisDispatch = (new MessageAnalysisService())->dispatchAfterMessagePersist(
        $pdo,
        is_array($createdRow) ? $createdRow : ['id' => $msgId, 'text' => $text],
        $senderId
    );

    sendSuccess('Message sent successfully.', [
        'msgId' => $msgId,
        'chatId' => $canonicalChatId,
        'duplicate' => false,
        'message' => formatMessageDto($createdRow, $senderId),
        'analysisJob' => $analysisDispatch['job'] ?? null,
    ], 201);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((string)$e->getCode() === '23000' && !empty($clientMessageId) && isset($senderId)) {
        $dupStmt = $pdo->prepare("SELECT *, DATE_FORMAT(`created_at`, '%h:%i %p') AS `time` FROM `messages` WHERE `sender_id` = ? AND `client_message_id` = ? LIMIT 1");
        $dupStmt->execute([$senderId, $clientMessageId]);
        $existingMsg = $dupStmt->fetch(PDO::FETCH_ASSOC);
        if ($existingMsg) {
            sendSuccess('Message already recorded.', [
                'msgId' => $existingMsg['id'],
                'chatId' => $existingMsg['chat_id'],
                'duplicate' => true,
                'message' => formatMessageDto($existingMsg, $senderId),
            ], 200);
        }
    }
    safeLogException('send_message', $e);
    sendError('Failed to send message.', 500, 'INTERNAL_ERROR');
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('send_message', $e);
    sendError('Failed to send message.', 500, 'INTERNAL_ERROR');
}
