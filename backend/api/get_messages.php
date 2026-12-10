<?php
// backend/api/get_messages.php - Paginated direct conversation history with strict membership & safety validation
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $chatId = isset($_GET['chat_id']) ? trim((string)$_GET['chat_id']) : '';
    $partnerId = isset($_GET['partner_id']) ? trim((string)$_GET['partner_id']) : '';
    $beforeId = isset($_GET['before_id']) ? trim((string)$_GET['before_id']) : '';
    $limit = isset($_GET['limit']) ? max(1, min(100, (int)$_GET['limit'])) : 30;

    if ($beforeId !== '') {
        validateIdentifierId($beforeId, 'before_id');
    }

    $ctx = resolveAuthorizedConversation($pdo, $authUser, $chatId, $partnerId);
    $canonicalChatId = $ctx['chatId'];
    $partner = $ctx['partner'];
    $userId = (string)$authUser['id'];

    // Mark incoming sent messages in this conversation as delivered upon participant retrieval
    $delivStmt = $pdo->prepare("
        UPDATE `messages`
        SET `delivery_status` = 'delivered',
            `delivered_at` = COALESCE(`delivered_at`, NOW())
        WHERE `chat_id` = ?
          AND `receiver_id` = ?
          AND `delivery_status` = 'sent'
          AND `deleted_at` IS NULL
    ");
    $delivStmt->execute([$canonicalChatId, $userId]);

    $cursorClause = '';
    $params = [$canonicalChatId, $userId, $userId];

    if ($beforeId !== '') {
        $cStmt = $pdo->prepare("
            SELECT `id`, `seq`
            FROM `messages`
            WHERE `id` = ? AND `chat_id` = ? AND `deleted_at` IS NULL
            LIMIT 1
        ");
        $cStmt->execute([$beforeId, $canonicalChatId]);
        $cursorRow = $cStmt->fetch(PDO::FETCH_ASSOC);
        if (!$cursorRow) {
            sendError('Pagination cursor message not found in this conversation.', 404, 'CURSOR_NOT_FOUND');
        }
        $cursorClause = " AND m.`seq` < ?";
        $params[] = (int)$cursorRow['seq'];
    }

    $mStmt = $pdo->prepare("
        SELECT m.*, DATE_FORMAT(m.`created_at`, '%h:%i %p') AS `time`,
               fm.`storage_key` AS `file_storage_key`, fm.`mime_type` AS `file_mime_type`,
               fm.`status` AS `file_status`, fm.`scan_status` AS `file_scan_status`
        FROM `messages` m
        LEFT JOIN `file_metadata` fm ON fm.`id` = m.`attachment_file_id`
        WHERE m.`chat_id` = ?
          AND m.`deleted_at` IS NULL
          AND (
              (m.`sender_id` = ? AND m.`deleted_by_sender_at` IS NULL)
              OR (m.`receiver_id` = ? AND m.`deleted_by_receiver_at` IS NULL)
          )
          {$cursorClause}
        ORDER BY m.`seq` DESC
        LIMIT " . ($limit + 1) . "
    ");
    $mStmt->execute($params);
    $descRows = $mStmt->fetchAll(PDO::FETCH_ASSOC);

    $hasMore = count($descRows) > $limit;
    if ($hasMore) {
        array_pop($descRows);
    }
    $ascRows = array_reverse($descRows);

    $messages = [];
    foreach ($ascRows as $rm) {
        $messages[] = formatMessageDto($rm, $userId);
    }

    $nextBeforeId = ($hasMore && !empty($messages)) ? $messages[0]['id'] : null;

    $unreadStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `messages`
        WHERE `chat_id` = ?
          AND `receiver_id` = ?
          AND `is_read` = 0
          AND `deleted_at` IS NULL
          AND `deleted_by_receiver_at` IS NULL
    ");
    $unreadStmt->execute([$canonicalChatId, $userId]);
    $unreadCount = (int)$unreadStmt->fetchColumn();

    sendSuccess('Conversation history retrieved.', [
        'chatId' => $canonicalChatId,
        'partner' => [
            'id' => $partner['id'],
            'name' => $partner['name'],
            'username' => $partner['username'],
            'initials' => $partner['initials'] ?: 'ST',
            'avatarColor' => $partner['avatar_color'] ?: 'bg-indigo-600',
            'status' => $partner['status'] ?: 'Active now',
            'verified' => (bool)$partner['verified'],
        ],
        'messages' => $messages,
        'hasMore' => $hasMore,
        'nextBeforeId' => $nextBeforeId,
        'unreadCount' => $unreadCount,
    ]);
} catch (Throwable $e) {
    safeLogException('get_messages', $e);
    sendError('Failed to fetch conversation messages.', 500, 'INTERNAL_ERROR');
}
