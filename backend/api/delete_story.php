<?php
// backend/api/delete_story.php - Delete a story slide owned by the authenticated child
require_once __DIR__ . '/../config/bootstrap.php';

requireMethods(['POST', 'DELETE']);

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $input = readJsonInput();
    $storyId = validateIdentifierId(
        validateRequiredString($input, ['storyId', 'story_id'], 'storyId', 1, 64),
        'storyId'
    );

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT `id`, `user_id` FROM `stories` WHERE `id` = ? FOR UPDATE");
    $stmt->execute([$storyId]);
    $story = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$story) {
        $pdo->rollBack();
        sendError('Story not found.', 404, 'NOT_FOUND');
    }

    assertResourceOwner($story['user_id'], $authUser['id'], 'Forbidden: You can only delete your own story slides.');

    $pdo->prepare("DELETE FROM `story_likes` WHERE `story_id` = ?")->execute([$storyId]);
    $pdo->prepare("DELETE FROM `stories` WHERE `id` = ?")->execute([$storyId]);

    $pdo->commit();

    sendSuccess('Story deleted successfully.', [
        'storyId' => $storyId,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('delete_story', $e);
    sendError('Failed to delete story.', 500, 'INTERNAL_ERROR');
}
