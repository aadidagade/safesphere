<?php
// backend/api/get_guardian_activity.php - Privacy-preserving activity aggregation & summaries for authorized guardians
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $prefs = getGuardianPreferencesDto($pdo, $authUser['id']);
    $requestedTz = isset($_GET['timezone']) ? trim((string)$_GET['timezone']) : '';
    $timezone = $requestedTz !== ''
        ? validateStrictTimezone($requestedTz)
        : normalizeOptionalTimezone($prefs['timezone'] ?? 'UTC');

    $period = isset($_GET['period']) ? trim((string)$_GET['period']) : 'weekly';
    $period = validateEnumValue($period, ['daily', 'weekly'], 'activity period');

    $requestedChildId = isset($_GET['child_id']) ? trim((string)$_GET['child_id']) : '';
    if ($requestedChildId !== '') {
        validateIdentifierId($requestedChildId, 'child_id');
        assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
        $targetChildIds = [$requestedChildId];
    } else {
        $targetChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
    }

    if (empty($targetChildIds)) {
        sendSuccess('Guardian activity summary retrieved.', [
            'timezone' => $timezone,
            'period' => $period,
            'childOverviews' => [],
            'childAggregates' => [],
            'summaries' => [],
        ]);
    }

    $placeholders = implode(',', array_fill(0, count($targetChildIds), '?'));
    $overviewStmt = $pdo->prepare("
        SELECT `guardian_id` AS `guardianId`,
               `child_id` AS `childId`,
               `child_name` AS `childName`,
               `child_username` AS `childUsername`,
               `child_school` AS `childSchool`,
               `child_grade` AS `childGrade`,
               `account_status` AS `accountStatus`,
               `presence_status` AS `presenceStatus`,
               `active_friends_count` AS `activeFriendsCount`,
               `pending_guardian_requests_count` AS `pendingGuardianRequestsCount`,
               `active_safety_events_count` AS `activeSafetyEventsCount`,
               `active_sos_count` AS `activeSosCount`
        FROM `v_guardian_child_overview`
        WHERE `guardian_id` = ? AND `child_id` IN ($placeholders)
        ORDER BY `child_name` ASC
    ");
    $overviewStmt->execute(array_merge([$authUser['id']], $targetChildIds));
    $childOverviews = $overviewStmt->fetchAll(PDO::FETCH_ASSOC);

    $childNames = [];
    foreach ($childOverviews as $co) {
        $childNames[(string)$co['childId']] = (string)$co['childName'];
    }

    $pdo->beginTransaction();
    $childAggregates = [];
    foreach ($targetChildIds as $cid) {
        $agg = aggregateGuardianActivityForChild($pdo, $authUser['id'], $cid, $timezone, $period);
        $agg['childName'] = $childNames[$cid] ?? 'Child';
        $childAggregates[] = $agg;
    }
    $pdo->commit();

    $summaryStmt = $pdo->prepare("
        SELECT `id`, `child_id` AS `childId`, `summary_date` AS `summaryDate`, `period_type` AS `periodType`,
               `approved_connections_count` AS `approvedConnectionsCount`,
               `new_connections_count` AS `newConnectionsCount`,
               `pending_approvals_count` AS `pendingApprovalsCount`,
               `friend_requests_count` AS `friendRequestsCount`,
               `posts_count` AS `postsCount`,
               `messages_count` AS `messagesCount`,
               `files_shared_count` AS `filesSharedCount`,
               `safety_alerts_count` AS `safetyAlertsCount`,
               `high_severity_alerts_count` AS `highSeverityAlertsCount`,
               `study_minutes` AS `studyMinutes`,
               `messaging_minutes` AS `messagingMinutes`,
               `summary_note` AS `summaryNote`,
               `generated_at` AS `generatedAt`
        FROM `guardian_activity_summaries`
        WHERE `guardian_id` = ? AND `child_id` IN ($placeholders)
        ORDER BY `summary_date` DESC, `generated_at` DESC
        LIMIT 20
    ");
    $summaryStmt->execute(array_merge([$authUser['id']], $targetChildIds));
    $summaries = $summaryStmt->fetchAll(PDO::FETCH_ASSOC);

    sendSuccess('Guardian activity summary retrieved.', [
        'timezone' => $timezone,
        'period' => $period,
        'childOverviews' => $childOverviews,
        'childAggregates' => $childAggregates,
        'summaries' => $summaries,
        'privacyNotice' => 'High-level aggregate counts only. Private message transcripts are never included.',
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('get_guardian_activity', $e);
    sendError('Failed to fetch guardian activity summaries.', 500, 'INTERNAL_ERROR');
}
