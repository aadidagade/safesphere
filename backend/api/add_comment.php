<?php
// backend/api/add_comment.php - Add authenticated child comment to a post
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
    $text = validateRequiredString($input, ['text'], 'Comment text', 1, 1000);

    // Ensure post exists and caller is not blocked with author
    $postCheck = $pdo->prepare("SELECT `id`, `author_id` FROM `posts` WHERE `id` = ? AND `deleted_at` IS NULL LIMIT 1");
    $postCheck->execute([$postId]);
    $postRow = $postCheck->fetch(PDO::FETCH_ASSOC);
    if (!$postRow) {
        sendError('Post not found.', 404, 'NOT_FOUND');
    }
    assertNotBlocked($pdo, (string)$authUser['id'], (string)$postRow['author_id']);

    $commentId = 'c_' . bin2hex(random_bytes(8));
    $authorName = $authUser['name'];
    $authorInitials = $authUser['initials'] ?: sanitizeInitials($authorName, 'ST');

    $stmt = $pdo->prepare("
        INSERT INTO `comments` (`id`, `post_id`, `author_id`, `author`, `author_initials`, `text`)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$commentId, $postId, $authUser['id'], $authorName, $authorInitials, $text]);

    sendSuccess('Comment added.', [
        'comment' => [
            'id' => $commentId,
            'postId' => $postId,
            'author' => $authorName,
            'authorInitials' => $authorInitials,
            'text' => $text,
            'time' => 'Just now',
        ],
    ], 201);
} catch (Throwable $e) {
    safeLogException('add_comment', $e);
    sendError('Failed to add comment.', 500, 'INTERNAL_ERROR');
}
