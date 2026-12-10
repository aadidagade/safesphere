<?php
// backend/api/get_chats.php - Retrieve authorized conversation list, unread counts & latest page for authenticated child
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    // Strict privacy rule: guardians cannot directly access private child conversations
    requireRole($authUser, ['child']);

    $requestedUserId = isset($_GET['user_id']) ? trim((string)$_GET['user_id']) : '';
    $requestedUsername = isset($_GET['username']) ? trim((string)$_GET['username']) : '';

    if ($requestedUserId !== '' && $requestedUserId !== $authUser['id']) {
        sendError('Forbidden: You cannot access another child\'s private conversations.', 403, 'FORBIDDEN_CHAT_ACCESS');
    }
    if ($requestedUsername !== '' && strcasecmp($requestedUsername, (string)$authUser['username']) !== 0) {
        sendError('Forbidden: You cannot access another child\'s private conversations.', 403, 'FORBIDDEN_CHAT_ACCESS');
    }

    $userId = (string)$authUser['id'];
    $msgPageLimit = isset($_GET['limit']) ? max(1, min(100, (int)$_GET['limit'])) : 30;

    $stmt = $pdo->prepare("
        SELECT `chat_id`,
               CASE WHEN `sender_id` = ? THEN `receiver_id` ELSE `sender_id` END AS `partner_id`,
               MAX(`created_at`) AS `last_activity`
        FROM `messages`
        WHERE `deleted_at` IS NULL
          AND (
              (`sender_id` = ? AND `deleted_by_sender_at` IS NULL)
              OR (`receiver_id` = ? AND `deleted_by_receiver_at` IS NULL)
          )
        GROUP BY `chat_id`, `partner_id`
        ORDER BY `last_activity` DESC
    ");
    $stmt->execute([$userId, $userId, $userId]);
    $rawChats = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $chats = [];
    foreach ($rawChats as $rc) {
        $chatId = (string)$rc['chat_id'];
        $partnerId = (string)$rc['partner_id'];

        $uStmt = $pdo->prepare("
            SELECT `id`, `name`, `username`, `initials`, `avatar_color`, `status`, `verified`, `account_status`, `deleted_at`
            FROM `users`
            WHERE `id` = ? AND `role` = 'child'
            LIMIT 1
        ");
        $uStmt->execute([$partnerId]);
        $partnerUser = $uStmt->fetch(PDO::FETCH_ASSOC);

        if (!$partnerUser || !empty($partnerUser['deleted_at']) || ($partnerUser['account_status'] ?? 'active') !== 'active') {
            continue;
        }

        // Only expose active friend threads without user blocks
        if (!areUsersFriends($pdo, $userId, $partnerId) || isUserBlocked($pdo, $userId, $partnerId)) {
            continue;
        }

        $isRestricted = isContactRestricted($pdo, $userId, $partnerId);

        if ($isRestricted) {
            // Do not expose raw chat messages while guardian restriction prevents communication
            $chats[] = [
                'id' => computeCanonicalChatId((string)$authUser['username'], (string)$partnerUser['username']),
                'partnerId' => $partnerId,
                'partnerName' => $partnerUser['name'],
                'partnerUsername' => $partnerUser['username'],
                'partnerInitials' => $partnerUser['initials'] ?: 'ST',
                'partnerColor' => $partnerUser['avatar_color'] ?: 'bg-indigo-600',
                'partnerStatus' => $partnerUser['status'] ?: 'Active now',
                'verified' => (bool)$partnerUser['verified'],
                'isRestricted' => true,
                'unreadCount' => 0,
                'lastMessage' => null,
                'lastActivityAt' => $rc['last_activity'],
                'hasMore' => false,
                'nextBeforeId' => null,
                'messages' => [],
            ];
            continue;
        }

        $canonicalChatId = computeCanonicalChatId((string)$authUser['username'], (string)$partnerUser['username']);

        // Mark incoming sent messages as delivered upon authenticated retrieval by recipient
        $delivUpd = $pdo->prepare("
            UPDATE `messages`
            SET `delivery_status` = 'delivered',
                `delivered_at` = COALESCE(`delivered_at`, NOW())
            WHERE `chat_id` = ?
              AND `receiver_id` = ?
              AND `delivery_status` = 'sent'
              AND `deleted_at` IS NULL
        ");
        $delivUpd->execute([$chatId, $userId]);

        $unreadStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM `messages`
            WHERE `chat_id` = ?
              AND `receiver_id` = ?
              AND `is_read` = 0
              AND `deleted_at` IS NULL
              AND `deleted_by_receiver_at` IS NULL
        ");
        $unreadStmt->execute([$chatId, $userId]);
        $unreadCount = (int)$unreadStmt->fetchColumn();

        // Fetch latest N+1 messages in descending order so we know hasMore cleanly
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
            ORDER BY m.`seq` DESC
            LIMIT " . ($msgPageLimit + 1) . "
        ");
        $mStmt->execute([$chatId, $userId, $userId]);
        $descRows = $mStmt->fetchAll(PDO::FETCH_ASSOC);

        $hasMore = count($descRows) > $msgPageLimit;
        if ($hasMore) {
            array_pop($descRows);
        }
        $ascRows = array_reverse($descRows);

        $messages = [];
        foreach ($ascRows as $rm) {
            $messages[] = formatMessageDto($rm, $userId);
        }

        $lastMsg = !empty($messages) ? $messages[count($messages) - 1] : null;
        $nextBeforeId = ($hasMore && !empty($messages)) ? $messages[0]['id'] : null;

        $chats[] = [
            'id' => $canonicalChatId,
            'partnerId' => $partnerId,
            'partnerName' => $partnerUser['name'],
            'partnerUsername' => $partnerUser['username'],
            'partnerInitials' => $partnerUser['initials'] ?: 'ST',
            'partnerColor' => $partnerUser['avatar_color'] ?: 'bg-indigo-600',
            'partnerStatus' => $partnerUser['status'] ?: 'Active now',
            'verified' => (bool)$partnerUser['verified'],
            'isRestricted' => false,
            'unreadCount' => $unreadCount,
            'lastMessage' => $lastMsg,
            'lastActivityAt' => $rc['last_activity'],
            'hasMore' => $hasMore,
            'nextBeforeId' => $nextBeforeId,
            'messages' => $messages,
        ];
    }

    sendSuccess('Conversations retrieved.', [
        'chats' => $chats,
    ]);
} catch (Throwable $e) {
    safeLogException('get_chats', $e);
    sendError('Failed to fetch conversations.', 500, 'INTERNAL_ERROR');
}
