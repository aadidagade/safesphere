<?php
// backend/api/mark_messages_read.php - Mark incoming messages in an authorized conversation as read
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $input = readJsonInput();
    $chatId = validateOptionalString($input, ['chatId', 'chat_id'], 'chatId', 160, '');
    $partnerId = validateOptionalString($input, ['partnerId', 'partner_id'], 'partnerId', 64, '');

    $ctx = resolveAuthorizedConversation($pdo, $authUser, $chatId, $partnerId);
    $canonicalChatId = $ctx['chatId'];
    $userId = (string)$authUser['id'];

    $pdo->beginTransaction();

    $upd = $pdo->prepare("
        UPDATE `messages`
        SET `is_read` = 1,
            `read_at` = COALESCE(`read_at`, NOW()),
            `delivery_status` = 'read',
            `delivered_at` = COALESCE(`delivered_at`, NOW())
        WHERE `chat_id` = ?
          AND `receiver_id` = ?
          AND `is_read` = 0
          AND `deleted_at` IS NULL
          AND `deleted_by_receiver_at` IS NULL
    ");
    $upd->execute([$canonicalChatId, $userId]);
    $markedCount = $upd->rowCount();

    $pdo->commit();

    sendSuccess('Messages marked as read.', [
        'chatId' => $canonicalChatId,
        'markedReadCount' => $markedCount,
        'unreadCount' => 0,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('mark_messages_read', $e);
    sendError('Failed to mark conversation messages as read.', 500, 'INTERNAL_ERROR');
}
