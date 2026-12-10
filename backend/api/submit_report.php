<?php
// backend/api/submit_report.php - Persist safety/abuse report for user, message reference, post, comment, or story
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);
    recordRateLimitHit($pdo, buildRateLimitBucketKey('submit_report', (string)$authUser['id']), 20, 60, true);

    $input = readJsonInput();

    $category = validateRequiredString($input, ['category', 'reason'], 'Report reason', 2, 100);
    $notes = validateOptionalString($input, ['notes', 'detail', 'description'], 'Report description', 1500, '');
    $targetType = validateEnumValue(
        validateOptionalString($input, ['targetType', 'target_type'], 'Target type', 32, 'user'),
        ['user', 'post', 'comment', 'story', 'message_reference'],
        'target type'
    );
    $reportedUserId = validateOptionalString($input, ['reportedUserId', 'userId', 'targetUserId'], 'Reported user ID', 64, '');
    $targetId = validateOptionalString($input, ['targetId', 'target_id'], 'Target ID', 64, '');

    if ($reportedUserId !== '') {
        validateIdentifierId($reportedUserId, 'reportedUserId');
    }
    if ($targetId !== '') {
        validateIdentifierId($targetId, 'targetId');
    }

    // Resolve and validate content target & minimal evidence without exposing raw private chat logs
    $evidence = [
        'targetType' => $targetType,
        'reportedAt' => gmdate('c'),
    ];
    $derivedUserId = '';

    if ($targetType === 'post') {
        if ($targetId === '') {
            sendError('targetId is required when reporting a post.', 400, 'VALIDATION_ERROR');
        }
        $pStmt = $pdo->prepare("
            SELECT `id`, `author_id`, `content`, `created_at`
            FROM `posts`
            WHERE `id` = ? AND `deleted_at` IS NULL
            LIMIT 1
        ");
        $pStmt->execute([$targetId]);
        $postRow = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$postRow) {
            sendError('Reported post not found.', 404, 'NOT_FOUND');
        }
        $derivedUserId = (string)$postRow['author_id'];
        if ($reportedUserId !== '' && $reportedUserId !== $derivedUserId) {
            sendError('Reported user does not match post author.', 400, 'VALIDATION_ERROR');
        }
        $reportedUserId = $derivedUserId;
        $excerpt = trim((string)($postRow['content'] ?? ''));
        $evidence['targetId'] = (string)$postRow['id'];
        $evidence['excerpt'] = function_exists('mb_substr') ? mb_substr($excerpt, 0, 120) : substr($excerpt, 0, 120);
        $evidence['contentCreatedAt'] = $postRow['created_at'] ?? null;
    } elseif ($targetType === 'comment') {
        if ($targetId === '') {
            sendError('targetId is required when reporting a comment.', 400, 'VALIDATION_ERROR');
        }
        $cStmt = $pdo->prepare("
            SELECT `id`, `post_id`, `author_id`, `text`, `created_at`
            FROM `comments`
            WHERE `id` = ? AND `deleted_at` IS NULL
            LIMIT 1
        ");
        $cStmt->execute([$targetId]);
        $commentRow = $cStmt->fetch(PDO::FETCH_ASSOC);
        if (!$commentRow) {
            sendError('Reported comment not found.', 404, 'NOT_FOUND');
        }
        $derivedUserId = (string)($commentRow['author_id'] ?? '');
        if ($derivedUserId !== '') {
            if ($reportedUserId !== '' && $reportedUserId !== $derivedUserId) {
                sendError('Reported user does not match comment author.', 400, 'VALIDATION_ERROR');
            }
            $reportedUserId = $derivedUserId;
        }
        $excerpt = trim((string)($commentRow['text'] ?? ''));
        $evidence['targetId'] = (string)$commentRow['id'];
        $evidence['postId'] = (string)$commentRow['post_id'];
        $evidence['excerpt'] = function_exists('mb_substr') ? mb_substr($excerpt, 0, 120) : substr($excerpt, 0, 120);
        $evidence['contentCreatedAt'] = $commentRow['created_at'] ?? null;
    } elseif ($targetType === 'story') {
        if ($targetId === '') {
            sendError('targetId is required when reporting a story.', 400, 'VALIDATION_ERROR');
        }
        $sStmt = $pdo->prepare("
            SELECT `id`, `user_id`, `type`, `tag`, `created_at`
            FROM `stories`
            WHERE `id` = ? AND `deleted_at` IS NULL
            LIMIT 1
        ");
        $sStmt->execute([$targetId]);
        $storyRow = $sStmt->fetch(PDO::FETCH_ASSOC);
        if (!$storyRow) {
            sendError('Reported story not found.', 404, 'NOT_FOUND');
        }
        $derivedUserId = (string)$storyRow['user_id'];
        if ($reportedUserId !== '' && $reportedUserId !== $derivedUserId) {
            sendError('Reported user does not match story author.', 400, 'VALIDATION_ERROR');
        }
        $reportedUserId = $derivedUserId;
        $evidence['targetId'] = (string)$storyRow['id'];
        $evidence['storyType'] = (string)($storyRow['type'] ?? 'text');
        $evidence['tag'] = $storyRow['tag'] ?? null;
        $evidence['contentCreatedAt'] = $storyRow['created_at'] ?? null;
    } elseif ($targetType === 'message_reference') {
        if ($targetId === '') {
            sendError('targetId (message ID) is required when reporting a message.', 400, 'VALIDATION_ERROR');
        }
        $mStmt = $pdo->prepare("
            SELECT `id`, `chat_id`, `sender_id`, `receiver_id`, `attachment_type`, `created_at`
            FROM `messages`
            WHERE `id` = ? AND `deleted_at` IS NULL
            LIMIT 1
        ");
        $mStmt->execute([$targetId]);
        $msgRow = $mStmt->fetch(PDO::FETCH_ASSOC);
        if (!$msgRow) {
            sendError('Referenced message not found.', 404, 'NOT_FOUND');
        }
        // Only message participants (or linked guardian acting on behalf of participant child) may reference it
        $senderId = (string)$msgRow['sender_id'];
        $receiverId = (string)$msgRow['receiver_id'];
        if ($authUser['role'] === 'child') {
            if ($authUser['id'] !== $senderId && $authUser['id'] !== $receiverId) {
                sendError('Forbidden: You cannot report a message outside your conversation.', 403, 'FORBIDDEN_CHAT_ACCESS');
            }
            $derivedUserId = ($authUser['id'] === $senderId) ? $receiverId : $senderId;
        } else {
            $linkedIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
            $hasParticipant = in_array($senderId, $linkedIds, true) || in_array($receiverId, $linkedIds, true);
            if (!$hasParticipant) {
                sendError('Forbidden: You cannot reference messages outside your linked children.', 403, 'FORBIDDEN_CHILD_ACCESS');
            }
            $derivedUserId = in_array($senderId, $linkedIds, true) ? $receiverId : $senderId;
        }
        if ($reportedUserId !== '' && $reportedUserId !== $derivedUserId) {
            sendError('Reported user does not match message participant.', 400, 'VALIDATION_ERROR');
        }
        $reportedUserId = $derivedUserId;
        // Privacy rule: NEVER copy raw private chat text into evidence_json or guardian-facing safety_events
        $evidence['messageId'] = (string)$msgRow['id'];
        $evidence['chatId'] = (string)$msgRow['chat_id'];
        $evidence['hasAttachment'] = !empty($msgRow['attachment_type']);
        $evidence['sentAt'] = $msgRow['created_at'] ?? null;
        $evidence['transcriptRedacted'] = true;
    }

    $reportedUser = null;
    if ($reportedUserId !== '') {
        if ($reportedUserId === $authUser['id']) {
            sendError('You cannot report your own account.', 400, 'VALIDATION_ERROR');
        }
        $uStmt = $pdo->prepare("SELECT `id`, `name`, `role`, `guardian_id` FROM `users` WHERE `id` = ? AND `deleted_at` IS NULL LIMIT 1");
        $uStmt->execute([$reportedUserId]);
        $reportedUser = $uStmt->fetch(PDO::FETCH_ASSOC);
        if (!$reportedUser) {
            sendError('Reported user account not found.', 404, 'NOT_FOUND');
        }
        if ($targetId === '') {
            $targetId = $reportedUserId;
        }
        $evidence['reportedUserId'] = (string)$reportedUser['id'];
    } elseif ($targetType === 'user') {
        sendError('A valid reportedUserId is required when reporting a user.', 400, 'VALIDATION_ERROR');
    }

    if ($targetId !== '' && empty($evidence['targetId']) && empty($evidence['messageId'])) {
        $evidence['targetId'] = $targetId;
    }

    if ($authUser['role'] === 'child') {
        $subjectChildId = (string)$authUser['id'];
        $guardianToNotify = !empty($authUser['guardian_id']) ? (string)$authUser['guardian_id'] : null;
    } else {
        $requestedChildId = validateOptionalString($input, ['childId', 'child_id'], 'childId', 64, '');
        if ($requestedChildId !== '') {
            validateIdentifierId($requestedChildId, 'childId');
            assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
            $subjectChildId = $requestedChildId;
        } else {
            $linked = getGuardianLinkedChildIds($pdo, $authUser['id']);
            if (empty($linked)) {
                sendError('No linked child found for this guardian account.', 400, 'NO_LINKED_CHILD');
            }
            $subjectChildId = $linked[0];
        }
        $guardianToNotify = null;
    }

    $highCategories = ['Grooming concern', 'Threats'];
    $lowCategories = ['Something else'];
    $severity = in_array($category, $highCategories, true)
        ? 'high'
        : (in_array($category, $lowCategories, true) ? 'low' : 'medium');

    $reportId = 'rep_' . bin2hex(random_bytes(8));
    $eventId = 'ev_' . bin2hex(random_bytes(8));
    $reportedName = $reportedUser['name'] ?? validateOptionalString($input, ['reportedUserName', 'targetUserName'], 'Reported name', 120, 'Peer');

    $targetDescriptor = match ($targetType) {
        'post' => 'post',
        'comment' => 'comment',
        'story' => 'story',
        'message_reference' => 'direct message reference',
        default => 'account behavior',
    };

    $detail = "Safety report submitted regarding {$reportedName}'s {$targetDescriptor} ({$category}). ";
    if ($notes !== '' && $targetType !== 'message_reference') {
        $detail .= 'Reporter description: "' . substr($notes, 0, 200) . '". ';
    } elseif ($notes !== '') {
        $detail .= 'Reporter provided additional contextual notes (stored securely for reviewer review). ';
    }
    $detail .= 'Raw private conversation logs remain protected.';

    $signals = [
        "Report category: {$category}",
        "Target type: {$targetType}",
        $notes !== '' ? 'Description attached (' . strlen($notes) . ' chars)' : 'No optional description provided',
    ];
    if ($targetType === 'message_reference') {
        $signals[] = 'Referenced message ID: ' . ($evidence['messageId'] ?? $targetId) . ' (transcript protected)';
    }

    $recAction = 'Review the report status and signals. Consider restricting contact or blocking the peer if needed.';
    $evidenceJson = json_encode($evidence, JSON_UNESCAPED_UNICODE);

    $pdo->beginTransaction();

    $evStmt = $pdo->prepare("
        INSERT INTO `safety_events`
        (`id`, `child_id`, `type`, `title`, `category`, `detail`, `severity`, `status`, `signals`, `recommended_action`, `related_contact_id`, `related_contact_name`, `source_type`, `source_id`)
        VALUES (?, ?, 'report', ?, ?, ?, ?, 'open', ?, ?, ?, ?, 'report', ?)
    ");
    $evStmt->execute([
        $eventId,
        $subjectChildId,
        "User Report: {$category}",
        $category,
        $detail,
        $severity,
        json_encode($signals, JSON_UNESCAPED_UNICODE),
        $recAction,
        $reportedUser ? $reportedUser['id'] : null,
        $reportedUser ? $reportedUser['name'] : $reportedName,
        $reportId,
    ]);

    $repStmt = $pdo->prepare("
        INSERT INTO `reports`
        (`id`, `reporter_id`, `reported_user_id`, `target_type`, `target_id`, `category`, `notes`, `evidence_json`, `severity`, `status`, `review_decision`, `safety_event_id`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted', 'none', ?)
    ");
    $repStmt->execute([
        $reportId,
        $authUser['id'],
        $reportedUser ? $reportedUser['id'] : null,
        $targetType,
        $targetId !== '' ? $targetId : null,
        $category,
        $notes !== '' ? $notes : null,
        $evidenceJson,
        $severity,
        $eventId,
    ]);

    if ($guardianToNotify !== null && $guardianToNotify !== '') {
        createUserNotification(
            $pdo,
            $guardianToNotify,
            $authUser['id'],
            'safety_alert',
            "New Safety Report: {$category}",
            "A {$severity}-severity safety report ({$targetDescriptor}) requires your review.",
            'safety_event',
            $eventId
        );
    }

    recordAuditLog($pdo, $authUser, 'SUBMIT_REPORT', 'reports', $reportId, $reportedUser['id'] ?? null, 'success', [
        'targetType' => $targetType,
        'targetId' => $targetId !== '' ? $targetId : null,
        'category' => $category,
        'severity' => $severity,
    ]);

    $pdo->commit();

    sendSuccess('Report submitted safely for review.', [
        'reportId' => $reportId,
        'eventId' => $eventId,
        'targetType' => $targetType,
        'targetId' => $targetId !== '' ? $targetId : null,
        'severity' => $severity,
        'status' => 'submitted',
        'reviewDecision' => 'none',
    ], 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('submit_report', $e);
    sendError('Failed to submit safety report.', 500, 'INTERNAL_ERROR');
}
