<?php
// backend/helpers/activity_service.php - Privacy-preserving guardian activity aggregation & settings helpers

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

function getGuardianPreferencesDto(PDO $pdo, string $guardianId): array {
    $stmt = $pdo->prepare("SELECT * FROM `guardian_preferences` WHERE `guardian_id` = ? LIMIT 1");
    $stmt->execute([$guardianId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        return [
            'guardianId' => $guardianId,
            'smsAlertsEnabled' => true,
            'pushAlertsEnabled' => true,
            'emailDigestEnabled' => true,
            'sosInstantAlert' => true,
            'weeklyActivityDigest' => true,
            'defaultDailyLimitHours' => 4.0,
            'defaultDailyLimitMinutes' => 240,
            'defaultCurfewTime' => '21:00',
            'timezone' => 'UTC',
            'requireApprovalForNewChildren' => true,
            'persisted' => false,
        ];
    }

    $limitMin = (int)($row['default_daily_limit_minutes'] ?? 240);
    return [
        'guardianId' => $guardianId,
        'smsAlertsEnabled' => (bool)$row['sms_alerts_enabled'],
        'pushAlertsEnabled' => (bool)$row['push_alerts_enabled'],
        'emailDigestEnabled' => (bool)$row['email_digest_enabled'],
        'sosInstantAlert' => (bool)$row['sos_instant_alert'],
        'weeklyActivityDigest' => (bool)$row['weekly_activity_digest'],
        'defaultDailyLimitHours' => round($limitMin / 60, 1),
        'defaultDailyLimitMinutes' => $limitMin,
        'defaultCurfewTime' => substr((string)($row['default_curfew_time'] ?: '21:00:00'), 0, 5),
        'timezone' => normalizeOptionalTimezone((string)($row['timezone'] ?? 'UTC')),
        'requireApprovalForNewChildren' => (bool)$row['require_approval_for_new_children'],
        'persisted' => true,
        'updatedAt' => $row['updated_at'] ?? null,
    ];
}

/**
 * Compute and persist privacy-preserving high-level activity aggregates for a child.
 * Never reads or exposes private message bodies/transcripts.
 */
function aggregateGuardianActivityForChild(
    PDO $pdo,
    string $guardianId,
    string $childId,
    string $timezone = 'UTC',
    string $periodType = 'daily'
): array {
    $tzName = normalizeOptionalTimezone($timezone);
    $tz = new DateTimeZone($tzName);
    $serverTz = getServerTimezone();

    $todayLocal = new DateTimeImmutable('today', $tz);
    $todayStr = $todayLocal->format('Y-m-d');
    if ($periodType === 'weekly') {
        $windowStartLocal = $todayLocal->modify('-6 days');
    } else {
        $windowStartLocal = $todayLocal;
    }
    $windowEndLocal = $todayLocal->modify('+1 day');

    $utcStart = $windowStartLocal->setTimezone($serverTz)->format('Y-m-d H:i:s');
    $utcEnd = $windowEndLocal->setTimezone($serverTz)->format('Y-m-d H:i:s');
    $startDateStr = $windowStartLocal->format('Y-m-d');

    // Active approved connections (total current)
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `friends`
        WHERE `status` = 'active'
          AND (`user1_id` = ? OR `user2_id` = ?)
    ");
    $stmt->execute([$childId, $childId]);
    $approvedConnections = (int)$stmt->fetchColumn();

    // New connections created in period
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `friends`
        WHERE `status` = 'active'
          AND (`user1_id` = ? OR `user2_id` = ?)
          AND `created_at` >= ? AND `created_at` < ?
    ");
    $stmt->execute([$childId, $childId, $utcStart, $utcEnd]);
    $newConnections = (int)$stmt->fetchColumn();

    // Pending guardian friend approvals currently awaiting decision
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `friend_requests`
        WHERE `receiver_id` = ?
          AND `status` IN ('accepted_pending_guardian', 'pending_parent')
    ");
    $stmt->execute([$childId]);
    $pendingApprovals = (int)$stmt->fetchColumn();

    // Friend requests sent or received during period
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `friend_requests`
        WHERE (`sender_id` = ? OR `receiver_id` = ?)
          AND `created_at` >= ? AND `created_at` < ?
    ");
    $stmt->execute([$childId, $childId, $utcStart, $utcEnd]);
    $friendRequestsCount = (int)$stmt->fetchColumn();

    // Posts created during period
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `posts`
        WHERE `author_id` = ? AND `deleted_at` IS NULL
          AND `created_at` >= ? AND `created_at` < ?
    ");
    $stmt->execute([$childId, $utcStart, $utcEnd]);
    $postsCount = (int)$stmt->fetchColumn();

    // Aggregate messaging volume count ONLY (never reading private message text)
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `messages`
        WHERE (`sender_id` = ? OR `receiver_id` = ?)
          AND `deleted_at` IS NULL
          AND `created_at` >= ? AND `created_at` < ?
    ");
    $stmt->execute([$childId, $childId, $utcStart, $utcEnd]);
    $messagesCount = (int)$stmt->fetchColumn();

    // Files shared during period
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `file_metadata`
        WHERE `owner_id` = ? AND `deleted_at` IS NULL
          AND `created_at` >= ? AND `created_at` < ?
    ");
    $stmt->execute([$childId, $utcStart, $utcEnd]);
    $filesSharedCount = (int)$stmt->fetchColumn();

    // Safety events in period
    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS `total_cnt`,
               SUM(CASE WHEN `severity` = 'high' THEN 1 ELSE 0 END) AS `high_cnt`
        FROM `safety_events`
        WHERE `child_id` = ? AND `deleted_at` IS NULL
          AND `created_at` >= ? AND `created_at` < ?
    ");
    $stmt->execute([$childId, $utcStart, $utcEnd]);
    $seRow = $stmt->fetch(PDO::FETCH_ASSOC);
    $safetyAlertsCount = (int)($seRow['total_cnt'] ?? 0);
    $highSeverityCount = (int)($seRow['high_cnt'] ?? 0);

    // Screen time breakdown across summary dates in window
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(`study_minutes`), 0) AS `study_m`,
               COALESCE(SUM(`messaging_minutes`), 0) AS `msg_m`,
               COALESCE(SUM(`total_minutes`), 0) AS `total_m`
        FROM `screen_time_daily_summaries`
        WHERE `child_id` = ?
          AND `summary_date` >= ? AND `summary_date` <= ?
    ");
    $stmt->execute([$childId, $startDateStr, $todayStr]);
    $stRow = $stmt->fetch(PDO::FETCH_ASSOC);
    $studyMinutes = (int)($stRow['study_m'] ?? 0);
    $messagingMinutes = (int)($stRow['msg_m'] ?? 0);

    $label = $periodType === 'weekly' ? '7-day aggregate' : 'Daily aggregate';
    $summaryNote = "{$label}: {$postsCount} posts, {$newConnections} new connections, {$messagesCount} message events (count only), {$filesSharedCount} files, {$safetyAlertsCount} safety events.";

    $id = 'gas_' . bin2hex(random_bytes(8));
    $upsert = $pdo->prepare("
        INSERT INTO `guardian_activity_summaries`
        (`id`, `guardian_id`, `child_id`, `summary_date`, `period_type`,
         `approved_connections_count`, `new_connections_count`, `pending_approvals_count`, `friend_requests_count`,
         `posts_count`, `messages_count`, `files_shared_count`, `safety_alerts_count`, `high_severity_alerts_count`,
         `study_minutes`, `messaging_minutes`, `summary_note`, `generated_at`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE
            `approved_connections_count` = VALUES(`approved_connections_count`),
            `new_connections_count` = VALUES(`new_connections_count`),
            `pending_approvals_count` = VALUES(`pending_approvals_count`),
            `friend_requests_count` = VALUES(`friend_requests_count`),
            `posts_count` = VALUES(`posts_count`),
            `messages_count` = VALUES(`messages_count`),
            `files_shared_count` = VALUES(`files_shared_count`),
            `safety_alerts_count` = VALUES(`safety_alerts_count`),
            `high_severity_alerts_count` = VALUES(`high_severity_alerts_count`),
            `study_minutes` = VALUES(`study_minutes`),
            `messaging_minutes` = VALUES(`messaging_minutes`),
            `summary_note` = VALUES(`summary_note`),
            `generated_at` = NOW()
    ");
    $upsert->execute([
        $id,
        $guardianId,
        $childId,
        $todayStr,
        $periodType,
        $approvedConnections,
        $newConnections,
        $pendingApprovals,
        $friendRequestsCount,
        $postsCount,
        $messagesCount,
        $filesSharedCount,
        $safetyAlertsCount,
        $highSeverityCount,
        $studyMinutes,
        $messagingMinutes,
        $summaryNote,
    ]);

    return [
        'childId' => $childId,
        'summaryDate' => $todayStr,
        'periodType' => $periodType,
        'timezone' => $tzName,
        'approvedConnectionsCount' => $approvedConnections,
        'newConnectionsCount' => $newConnections,
        'pendingApprovalsCount' => $pendingApprovals,
        'friendRequestsCount' => $friendRequestsCount,
        'postsCount' => $postsCount,
        'messagesCount' => $messagesCount,
        'filesSharedCount' => $filesSharedCount,
        'safetyAlertsCount' => $safetyAlertsCount,
        'highSeverityAlertsCount' => $highSeverityCount,
        'studyMinutes' => $studyMinutes,
        'messagingMinutes' => $messagingMinutes,
        'summaryNote' => $summaryNote,
    ];
}
