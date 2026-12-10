<?php
// backend/api/get_posts.php - Retrieve social feed posts for authenticated children
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $userId = $authUser['id'];

    $stmt = $pdo->prepare("
        SELECT
            p.*,
            fm.`storage_key` AS `file_storage_key`,
            fm.`mime_type` AS `file_mime_type`,
            fm.`status` AS `file_status`,
            fm.`scan_status` AS `file_scan_status`
        FROM `posts` p
        LEFT JOIN `file_metadata` fm ON fm.`id` = p.`attachment_file_id`
        WHERE p.`deleted_at` IS NULL
          AND p.`status` = 'active'
          AND NOT EXISTS (
              SELECT 1
              FROM `user_blocks` b
              WHERE b.`status` = 'active'
                AND ((b.`blocker_id` = ? AND b.`blocked_user_id` = p.`author_id`)
                 OR (b.`blocker_id` = p.`author_id` AND b.`blocked_user_id` = ?))
          )
        ORDER BY p.`created_at` DESC
        LIMIT 100
    ");
    $stmt->execute([$userId, $userId]);
    $rawPosts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $posts = [];
    foreach ($rawPosts as $rp) {
        $postId = $rp['id'];

        $cStmt = $pdo->prepare("
            SELECT c.`id`, c.`author`, c.`author_initials` AS `authorInitials`, c.`text`, DATE_FORMAT(c.`created_at`, '%h:%i %p') AS `time`
            FROM `comments` c
            WHERE c.`post_id` = ?
              AND c.`deleted_at` IS NULL
              AND c.`status` = 'active'
              AND (
                  c.`author_id` IS NULL
                  OR NOT EXISTS (
                      SELECT 1
                      FROM `user_blocks` b
                      WHERE b.`status` = 'active'
                        AND ((b.`blocker_id` = ? AND b.`blocked_user_id` = c.`author_id`)
                         OR (b.`blocker_id` = c.`author_id` AND b.`blocked_user_id` = ?))
                  )
              )
            ORDER BY c.`created_at` ASC
        ");
        $cStmt->execute([$postId, $userId, $userId]);
        $comments = $cStmt->fetchAll(PDO::FETCH_ASSOC);

        $likeCheck = $pdo->prepare("SELECT 1 FROM `post_likes` WHERE `post_id` = ? AND `user_id` = ? LIMIT 1");
        $likeCheck->execute([$postId, $userId]);
        $isLiked = (bool)$likeCheck->fetchColumn();

        $attachment = null;
        if (!empty($rp['attachment_name'])) {
            $attFileId = $rp['attachment_file_id'] ?? null;
            $hasBinary = !empty($attFileId) && !empty($rp['file_storage_key']) && ($rp['file_status'] ?? 'active') === 'active';
            $attachment = [
                'fileId' => $attFileId,
                'name' => $rp['attachment_name'],
                'size' => $rp['attachment_size'] ?? '1.2 MB',
                'type' => $rp['attachment_type'] ?? 'doc',
                'course' => $rp['attachment_course'] ?? 'General Study',
                'mimeType' => $rp['file_mime_type'] ?? null,
                'hasBinary' => $hasBinary,
                'scanStatus' => $rp['file_scan_status'] ?? 'not_scanned',
                'downloadUrl' => $hasBinary ? "/api/download_file.php?id={$attFileId}" : null,
            ];
        }

        $createdAt = strtotime((string)$rp['created_at']);
        $diff = time() - $createdAt;
        if ($diff < 60) {
            $timeAgo = 'Just now';
        } elseif ($diff < 3600) {
            $timeAgo = floor($diff / 60) . 'm ago';
        } elseif ($diff < 86400) {
            $timeAgo = floor($diff / 3600) . 'h ago';
        } else {
            $timeAgo = date('M j', $createdAt);
        }

        $posts[] = [
            'id' => $rp['id'],
            'authorId' => $rp['author_id'],
            'authorName' => $rp['author_name'],
            'authorUsername' => $rp['author_username'],
            'authorInitials' => $rp['author_initials'],
            'authorColor' => $rp['author_color'],
            'verified' => (bool)$rp['verified'],
            'time' => $timeAgo,
            'content' => $rp['content'],
            'attachment' => $attachment,
            'likes' => (int)$rp['likes'],
            'isLiked' => $isLiked,
            'comments' => $comments,
        ];
    }

    sendSuccess('Posts retrieved.', [
        'posts' => $posts,
    ]);
} catch (Throwable $e) {
    safeLogException('get_posts', $e);
    sendError('Failed to fetch posts.', 500, 'INTERNAL_ERROR');
}
