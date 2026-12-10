<?php
// backend/api/like_story.php - Transactional like toggle on accessible stories
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $input = readJsonInput();
    $storyId = validateIdentifierId(
        validateRequiredString($input, ['storyId', 'story_id'], 'storyId', 1, 64),
        'storyId'
    );
    $userId = $authUser['id'];

    $pdo->beginTransaction();

    $storyStmt = $pdo->prepare("SELECT `id`, `user_id`, `likes` FROM `stories` WHERE `id` = ? AND `deleted_at` IS NULL FOR UPDATE");
    $storyStmt->execute([$storyId]);
    $story = $storyStmt->fetch(PDO::FETCH_ASSOC);

    if (!$story) {
        $pdo->rollBack();
        sendError('Story not found.', 404, 'NOT_FOUND');
    }

    if (isUserBlocked($pdo, $userId, (string)$story['user_id'])) {
        $pdo->rollBack();
        sendError('Action disabled because one of you has blocked the other.', 403, 'USER_BLOCKED');
    }

    if ($story['user_id'] !== $userId && !areUsersFriends($pdo, $userId, $story['user_id'])) {
        $pdo->rollBack();
        sendError('Forbidden: You can only interact with stories from yourself or connected friends.', 403, 'NOT_FRIENDS');
    }

    $check = $pdo->prepare("SELECT 1 FROM `story_likes` WHERE `story_id` = ? AND `user_id` = ? LIMIT 1");
    $check->execute([$storyId, $userId]);
    $liked = (bool)$check->fetchColumn();

    if ($liked) {
        $pdo->prepare("DELETE FROM `story_likes` WHERE `story_id` = ? AND `user_id` = ?")->execute([$storyId, $userId]);
        $pdo->prepare("UPDATE `stories` SET `likes` = GREATEST(0, `likes` - 1) WHERE `id` = ?")->execute([$storyId]);
        $isLiked = false;
    } else {
        $pdo->prepare("INSERT IGNORE INTO `story_likes` (`story_id`, `user_id`) VALUES (?, ?)")->execute([$storyId, $userId]);
        $pdo->prepare("UPDATE `stories` SET `likes` = `likes` + 1 WHERE `id` = ?")->execute([$storyId]);
        $isLiked = true;
    }

    $countStmt = $pdo->prepare("SELECT `likes` FROM `stories` WHERE `id` = ?");
    $countStmt->execute([$storyId]);
    $likesCount = (int)$countStmt->fetchColumn();

    $pdo->commit();

    sendSuccess($isLiked ? 'Story liked.' : 'Story unliked.', [
        'isLiked' => $isLiked,
        'likes' => $likesCount,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('like_story', $e);
    sendError('Failed to toggle story like.', 500, 'INTERNAL_ERROR');
}
