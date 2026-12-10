<?php
// backend/api/get_stories.php - Get friend-scoped stories for the authenticated child
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $requestedUserId = isset($_GET['user_id']) ? trim((string)$_GET['user_id']) : '';
    if ($requestedUserId !== '' && $requestedUserId !== $authUser['id']) {
        sendError('Forbidden: You cannot fetch stories under another user identity.', 403, 'FORBIDDEN_CHILD_ACCESS');
    }

    $currentUserId = $authUser['id'];

    $stmt = $pdo->prepare("
        SELECT s.`id`, s.`user_id` AS `userId`, s.`user_name` AS `userName`, s.`user_username` AS `userUsername`,
               s.`user_initials` AS `userInitials`, s.`avatar_color` AS `avatarColor`, s.`school`, s.`grade`,
               s.`type`, s.`content`, s.`caption`, s.`background_gradient` AS `backgroundGradient`,
               s.`tag`, s.`likes`, s.`created_at` AS `createdAt`,
               CASE WHEN sl.`user_id` IS NOT NULL THEN 1 ELSE 0 END AS `is_liked`
        FROM `stories` s
        LEFT JOIN `story_likes` sl ON s.`id` = sl.`story_id` AND sl.`user_id` = ?
        WHERE s.`deleted_at` IS NULL
          AND s.`status` = 'active'
          AND NOT EXISTS (
              SELECT 1
              FROM `user_blocks` b
              WHERE b.`status` = 'active'
                AND ((b.`blocker_id` = ? AND b.`blocked_user_id` = s.`user_id`)
                 OR (b.`blocker_id` = s.`user_id` AND b.`blocked_user_id` = ?))
          )
          AND (
              s.`user_id` = ?
              OR s.`user_id` IN (
                  SELECT `user2_id` FROM `friends` WHERE `status` = 'active' AND `user1_id` = ?
                  UNION
                  SELECT `user1_id` FROM `friends` WHERE `status` = 'active' AND `user2_id` = ?
              )
          )
        ORDER BY s.`created_at` DESC
    ");
    $stmt->execute([$currentUserId, $currentUserId, $currentUserId, $currentUserId, $currentUserId, $currentUserId]);
    $rawStories = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $grouped = [];
    foreach ($rawStories as $row) {
        $uId = $row['userId'];
        if (!isset($grouped[$uId])) {
            $isSelf = ($uId === $currentUserId);
            $grouped[$uId] = [
                'id' => 'story-group-' . $uId,
                'userId' => $uId,
                'userName' => $row['userName'],
                'userUsername' => $row['userUsername'],
                'userInitials' => $row['userInitials'] ?: strtoupper(substr((string)$row['userName'], 0, 2)),
                'avatarColor' => $row['avatarColor'] ?: 'bg-indigo-600',
                'school' => $row['school'] ?: 'SafeSphere Circle',
                'grade' => $row['grade'] ?: 'Age 13',
                'hasUnviewed' => true,
                'isSelf' => $isSelf,
                'items' => [],
            ];
        }

        $createdTime = strtotime((string)$row['createdAt']);
        $diff = time() - $createdTime;
        if ($diff < 60) {
            $timeAgo = 'Just now';
        } elseif ($diff < 3600) {
            $timeAgo = floor($diff / 60) . 'm ago';
        } elseif ($diff < 86400) {
            $timeAgo = floor($diff / 3600) . 'h ago';
        } else {
            $timeAgo = floor($diff / 86400) . 'd ago';
        }

        $grouped[$uId]['items'][] = [
            'id' => $row['id'],
            'type' => $row['type'],
            'content' => $row['content'],
            'caption' => $row['caption'],
            'backgroundGradient' => $row['backgroundGradient'] ?: 'from-indigo-600 to-purple-600',
            'tag' => $row['tag'] ?: 'General',
            'createdAt' => $row['createdAt'],
            'timeAgo' => $timeAgo,
            'likes' => (int)$row['likes'],
            'isLiked' => (bool)$row['is_liked'],
        ];
    }

    sendSuccess('Stories retrieved.', [
        'stories' => array_values($grouped),
    ]);
} catch (Throwable $e) {
    safeLogException('get_stories', $e);
    sendError('Failed to fetch stories.', 500, 'INTERNAL_ERROR');
}
