<?php
// backend/api/delete_post.php - Delete a post owned by the authenticated child
require_once __DIR__ . '/../config/bootstrap.php';

requireMethods(['POST', 'DELETE']);

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $input = readJsonInput();
    $postId = validateIdentifierId(
        validateRequiredString($input, ['postId', 'post_id'], 'postId', 1, 64),
        'postId'
    );

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT `id`, `author_id` FROM `posts` WHERE `id` = ? FOR UPDATE");
    $stmt->execute([$postId]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$post) {
        $pdo->rollBack();
        sendError('Post not found.', 404, 'NOT_FOUND');
    }

    assertResourceOwner($post['author_id'], $authUser['id'], 'Forbidden: You can only delete your own posts.');

    $pdo->prepare("DELETE FROM `comments` WHERE `post_id` = ?")->execute([$postId]);
    $pdo->prepare("DELETE FROM `post_likes` WHERE `post_id` = ?")->execute([$postId]);
    $pdo->prepare("DELETE FROM `posts` WHERE `id` = ?")->execute([$postId]);

    $pdo->commit();

    sendSuccess('Post deleted successfully.', [
        'postId' => $postId,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('delete_post', $e);
    sendError('Failed to delete post.', 500, 'INTERNAL_ERROR');
}
