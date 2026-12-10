<?php
// backend/api/create_story.php - Add story authored strictly by authenticated child
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $input = readJsonInput();

    $type = validateEnumValue(
        validateOptionalString($input, ['type'], 'Story type', 16, 'text'),
        ['text', 'photo'],
        'story type'
    );
    $maxContentLen = $type === 'text' ? 500 : 60000;
    $content = validateRequiredString($input, ['content'], 'Story content', 1, $maxContentLen);
    $caption = validateOptionalString($input, ['caption'], 'Caption', 255, '');
    $bg = validateOptionalString($input, ['backgroundGradient'], 'Background theme', 120, 'from-indigo-600 to-purple-600');
    $tag = validateOptionalString($input, ['tag'], 'Topic tag', 50, 'General');

    $storyId = 'story_' . bin2hex(random_bytes(8));
    $userId = $authUser['id'];
    $userName = $authUser['name'];
    $username = $authUser['username'];
    $initials = $authUser['initials'] ?: sanitizeInitials($userName, 'CH');
    $color = $authUser['avatar_color'] ?: 'bg-indigo-600';
    $school = $authUser['school'] ?: 'SafeSphere Circle';
    $grade = $authUser['grade'] ?: 'Age 13';

    $stmt = $pdo->prepare("
        INSERT INTO `stories`
        (`id`, `user_id`, `user_name`, `user_username`, `user_initials`, `avatar_color`, `school`, `grade`, `type`, `content`, `caption`, `background_gradient`, `tag`, `likes`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
    ");
    $stmt->execute([
        $storyId, $userId, $userName, $username, $initials, $color, $school, $grade, $type, $content, $caption, $bg, $tag,
    ]);

    sendSuccess('Story created successfully.', [
        'storyId' => $storyId,
    ], 201);
} catch (Throwable $e) {
    safeLogException('create_story', $e);
    sendError('Failed to create story.', 500, 'INTERNAL_ERROR');
}
