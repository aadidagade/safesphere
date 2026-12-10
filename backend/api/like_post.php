<?php
// backend/api/like_post.php - Transactional like toggle using authenticated child ID
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $input = readJsonInput();
    $postId = validateIdentifierId(
        validateRequiredString($input, ['postId', 'post_id'], 'postId', 1, 64),
        'postId'
    );
    $userId = $authUser['id'];

    $pdo->beginTransaction();

    $postStmt = $pdo->prepare("SELECT `id`, `author_id`, `likes` FROM `posts` WHERE `id` = ? AND `deleted_at` IS NULL FOR UPDATE");
    $postStmt->execute([$postId]);
    $post = $postStmt->fetch(PDO::FETCH_ASSOC);

    if (!$post) {
        $pdo->rollBack();
        sendError('Post not found.', 404, 'NOT_FOUND');
    }

    if (isUserBlocked($pdo, $userId, (string)$post['author_id'])) {
        $pdo->rollBack();
        sendError('Action disabled because one of you has blocked the other.', 403, 'USER_BLOCKED');
    }

    $check = $pdo->prepare("SELECT 1 FROM `post_likes` WHERE `post_id` = ? AND `user_id` = ? LIMIT 1");
    $check->execute([$postId, $userId]);
    $alreadyLiked = (bool)$check->fetchColumn();

    if ($alreadyLiked) {
        $del = $pdo->prepare("DELETE FROM `post_likes` WHERE `post_id` = ? AND `user_id` = ?");
        $del->execute([$postId, $userId]);

        $upd = $pdo->prepare("UPDATE `posts` SET `likes` = GREATEST(0, `likes` - 1) WHERE `id` = ?");
        $upd->execute([$postId]);
        $isLiked = false;
    } else {
        $ins = $pdo->prepare("INSERT IGNORE INTO `post_likes` (`post_id`, `user_id`) VALUES (?, ?)");
        $ins->execute([$postId, $userId]);

        $upd = $pdo->prepare("UPDATE `posts` SET `likes` = `likes` + 1 WHERE `id` = ?");
        $upd->execute([$postId]);
        $isLiked = true;
    }

    $cntStmt = $pdo->prepare("SELECT `likes` FROM `posts` WHERE `id` = ?");
    $cntStmt->execute([$postId]);
    $likes = (int)$cntStmt->fetchColumn();

    $pdo->commit();

    sendSuccess($isLiked ? 'Post liked.' : 'Post unliked.', [
        'isLiked' => $isLiked,
        'likes' => $likes,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('like_post', $e);
    sendError('Failed to toggle post like.', 500, 'INTERNAL_ERROR');
}
