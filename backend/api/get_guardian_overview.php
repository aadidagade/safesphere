<?php
// backend/api/get_guardian_overview.php - Unified privacy-preserving overview summary for authorized guardians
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

    $requestedChildId = isset($_GET['child_id']) ? trim((string)$_GET['child_id']) : '';
    $linkedChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);

    if ($requestedChildId !== '') {
        validateIdentifierId($requestedChildId, 'child_id');
        assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
        $scopeChildIds = [$requestedChildId];
    } else {
        $scopeChildIds = $linkedChildIds;
    }

    if (empty($scopeChildIds)) {
        sendSuccess('Guardian overview retrieved.', [
            'timezone' => $timezone,
            'selectedChildId' => null,
            'childProfiles' => [],
            'totals' => [
                'activeConnectionsCount' => 0,
                'pendingFriendApprovalsCount' => 0,
                'openSafetyEventsCount' => 0,
                'reportsRequiringReviewCount' => 0,
                'activeSosCount' => 0,
            ],
            'recentSafetyEvents' => [],
            'recentReportsRequiringReview' => [],
            'screenTimeSummary' => fetchScreenTimeAnalytics($pdo, '', $authUser['id'], $timezone),
            'sosStatus' => ['active' => false, 'sos' => null],
            'alerts' => [],
            'safetySummary' => (new GuardianSummaryService())->buildGuardianSafetyOverview($pdo, [], 0, 0, 0),
        ]);
    }

    $placeholders = implode(',', array_fill(0, count($scopeChildIds), '?'));

    // 1. Child profile summaries + per-child scoped counts
    $childStmt = $pdo->prepare("
        SELECT `id`, `name`, `username`, `school`, `grade`, `family_code` AS `familyCode`,
               `avatar_color` AS `avatarColor`, `initials`, `verified`,
               `require_guardian_friend_approval` AS `requireGuardianFriendApproval`,
               `status`, `account_status` AS `accountStatus`, `created_at` AS `createdAt`
        FROM `users`
        WHERE `id` IN ($placeholders) AND `role` = 'child' AND `deleted_at` IS NULL
        ORDER BY `name` ASC
    ");
    $childStmt->execute($scopeChildIds);
    $childRows = $childStmt->fetchAll(PDO::FETCH_ASSOC);

    $childProfiles = [];
    $totalConnections = 0;
    $totalPendingApprovals = 0;
    $totalOpenSafetyEvents = 0;
    $totalReportsReview = 0;
    $totalActiveSos = 0;

    foreach ($childRows as $c) {
        $cid = (string)$c['id'];

        $fCnt = $pdo->prepare("SELECT COUNT(*) FROM `friends` WHERE `status` = 'active' AND (`user1_id` = ? OR `user2_id` = ?)");
        $fCnt->execute([$cid, $cid]);
        $connCount = (int)$fCnt->fetchColumn();

        $pCnt = $pdo->prepare("SELECT COUNT(*) FROM `friend_requests` WHERE `receiver_id` = ? AND `status` IN ('accepted_pending_guardian', 'pending_parent')");
        $pCnt->execute([$cid]);
        $pendingCount = (int)$pCnt->fetchColumn();

        $sCnt = $pdo->prepare("SELECT COUNT(*) FROM `safety_events` WHERE `child_id` = ? AND `status` = 'open' AND `deleted_at` IS NULL");
        $sCnt->execute([$cid]);
        $openEventsCount = (int)$sCnt->fetchColumn();

        $rCnt = $pdo->prepare("
            SELECT COUNT(*)
            FROM `reports` r
            LEFT JOIN `safety_events` se ON se.`id` = r.`safety_event_id`
            WHERE r.`deleted_at` IS NULL
              AND r.`status` IN ('submitted', 'under_review')
              AND (se.`child_id` = ? OR r.`reporter_id` = ? OR r.`reported_user_id` = ?)
        ");
        $rCnt->execute([$cid, $cid, $cid]);
        $reportsCount = (int)$rCnt->fetchColumn();

        $sosCnt = $pdo->prepare("
            SELECT COUNT(*)
            FROM `sos_requests`
            WHERE `child_id` = ?
              AND `status` IN ('created', 'dispatch_pending', 'dispatched', 'active', 'acknowledged')
              AND `deleted_at` IS NULL
        ");
        $sosCnt->execute([$cid]);
        $activeSos = (int)$sosCnt->fetchColumn();

        $totalConnections += $connCount;
        $totalPendingApprovals += $pendingCount;
        $totalOpenSafetyEvents += $openEventsCount;
        $totalReportsReview += $reportsCount;
        $totalActiveSos += $activeSos;

        $childProfiles[] = [
            'id' => $cid,
            'name' => (string)$c['name'],
            'username' => (string)$c['username'],
            'school' => (string)($c['school'] ?: 'SafeSphere Circle'),
            'grade' => (string)($c['grade'] ?: 'Age 13'),
            'familyCode' => (string)($c['familyCode'] ?: ''),
            'avatarColor' => (string)($c['avatarColor'] ?: 'bg-indigo-600'),
            'initials' => (string)($c['initials'] ?: 'CH'),
            'verified' => (bool)$c['verified'],
            'requireGuardianFriendApproval' => (bool)$c['requireGuardianFriendApproval'],
            'status' => (string)($c['status'] ?: 'Active now'),
            'accountStatus' => (string)($c['accountStatus'] ?: 'active'),
            'activeConnectionsCount' => $connCount,
            'pendingFriendApprovalsCount' => $pendingCount,
            'openSafetyEventsCount' => $openEventsCount,
            'reportsRequiringReviewCount' => $reportsCount,
            'activeSosCount' => $activeSos,
        ];
    }

    // 2. Recent safety events (top 5, prioritizing high severity & open)
    $evStmt = $pdo->prepare("
        SELECT se.`id`, se.`child_id` AS `childId`, c.`name` AS `childName`,
               se.`type`, se.`title`, se.`category`, se.`detail`, se.`severity`,
               se.`risk_band` AS `riskBand`, se.`confidence_score` AS `confidenceScore`,
               se.`status`, se.`review_workflow_status` AS `reviewWorkflowStatus`,
               se.`signals`, se.`evidence_references` AS `evidenceReferences`,
               se.`recommended_action` AS `recommendedAction`,
               se.`related_contact_id` AS `relatedContactId`, se.`related_contact_name` AS `relatedContactName`,
               se.`source_type` AS `sourceType`, se.`source_id` AS `sourceId`,
               se.`model_version` AS `modelVersion`, se.`analysis_version` AS `analysisVersion`,
               se.`review_notes` AS `reviewNotes`, se.`resolution`, se.`incident_count` AS `incidentCount`,
               se.`reviewed_by` AS `reviewedBy`, se.`reviewed_at` AS `reviewedAt`, se.`resolved_at` AS `resolvedAt`,
               se.`created_at` AS `createdAt`, DATE_FORMAT(se.`created_at`, '%h:%i %p') AS `time`,
               r.`status` AS `reportStatus`, r.`review_decision` AS `reviewDecision`, r.`resolution_notes` AS `resolutionNotes`
        FROM `safety_events` se
        LEFT JOIN `users` c ON c.`id` = se.`child_id`
        LEFT JOIN `reports` r ON se.`source_type` = 'report' AND r.`id` = se.`source_id` AND r.`deleted_at` IS NULL
        WHERE se.`child_id` IN ($placeholders) AND se.`deleted_at` IS NULL
        ORDER BY FIELD(se.`status`, 'open', 'reviewed', 'resolved'), FIELD(se.`severity`, 'high', 'medium', 'low'), se.`created_at` DESC
        LIMIT 5
    ");
    $evStmt->execute($scopeChildIds);
    $recentSafetyEvents = array_map(static fn (array $e): array => formatSafetyEventDto($e), $evStmt->fetchAll(PDO::FETCH_ASSOC));

    // 3. Recent reports requiring review (privacy-redacted reporter identity)
    $repStmt = $pdo->prepare("
        SELECT r.`id`, r.`reporter_id`, r.`reported_user_id`, ru.`name` AS `reported_user_name`,
               r.`target_type`, r.`target_id`, r.`category`, r.`notes`, r.`evidence_json`,
               r.`severity`, r.`status`, r.`review_decision`, r.`resolution_notes`,
               r.`safety_event_id`, r.`reviewed_at`, r.`created_at`
        FROM `reports` r
        LEFT JOIN `safety_events` se ON se.`id` = r.`safety_event_id`
        LEFT JOIN `users` ru ON ru.`id` = r.`reported_user_id`
        WHERE r.`deleted_at` IS NULL
          AND r.`status` IN ('submitted', 'under_review')
          AND (se.`child_id` IN ($placeholders) OR r.`reporter_id` IN ($placeholders) OR r.`reported_user_id` IN ($placeholders))
        ORDER BY FIELD(r.`severity`, 'high', 'medium', 'low'), r.`created_at` DESC
        LIMIT 5
    ");
    $repStmt->execute(array_merge($scopeChildIds, $scopeChildIds, $scopeChildIds));
    $recentReports = array_map(
        static fn (array $r): array => formatReportDto($r, 'guardian', $linkedChildIds),
        $repStmt->fetchAll(PDO::FETCH_ASSOC)
    );

    // 4. Primary child's screen time summary (close stale sessions first inside brief transaction)
    $primaryChildId = $scopeChildIds[0];
    $pdo->beginTransaction();
    closeStaleScreenTimeSessions($pdo, $primaryChildId, 300, $authUser['id']);
    $pdo->commit();
    $screenTimeSummary = fetchScreenTimeAnalytics($pdo, $primaryChildId, $authUser['id'], $timezone);

    // 5. SOS status
    $sosStmt = $pdo->prepare("
        SELECT s.*, u.`name` AS `childName`, ack.`name` AS `acknowledgedByName`, res.`name` AS `resolvedByName`,
               DATE_FORMAT(s.`triggered_at`, '%h:%i %p') AS `sentAt`
        FROM `sos_requests` s
        INNER JOIN `users` u ON u.`id` = s.`child_id`
        LEFT JOIN `users` ack ON ack.`id` = s.`acknowledged_by`
        LEFT JOIN `users` res ON res.`id` = s.`resolved_by`
        WHERE s.`child_id` IN ($placeholders)
          AND s.`status` IN ('created', 'dispatch_pending', 'dispatched', 'active', 'acknowledged', 'failed')
          AND s.`deleted_at` IS NULL
        ORDER BY s.`triggered_at` DESC
        LIMIT 1
    ");
    $sosStmt->execute($scopeChildIds);
    $sosRow = $sosStmt->fetch(PDO::FETCH_ASSOC);
    $sosStatus = ['active' => false, 'sos' => null];
    if ($sosRow) {
        $logsBySos = fetchSosDispatchLogs($pdo, [(string)$sosRow['id']]);
        $sosDto = formatSosRequestDto($sosRow, $logsBySos[(string)$sosRow['id']] ?? []);
        $sosStatus = ['active' => $sosDto['active'], 'sos' => $sosDto];
    }

    // 6. Actionable account alerts
    $alerts = [];
    if ($totalActiveSos > 0) {
        $alerts[] = [
            'id' => 'alert_sos',
            'level' => 'critical',
            'title' => 'Active Emergency SOS Alert',
            'message' => 'A linked child has an open SOS alert awaiting guardian response.',
            'targetTab' => 'emergency_contacts',
        ];
    }
    if ($totalPendingApprovals > 0) {
        $alerts[] = [
            'id' => 'alert_friend_approvals',
            'level' => 'warning',
            'title' => "{$totalPendingApprovals} Friend Approval" . ($totalPendingApprovals > 1 ? 's' : '') . ' Waiting',
            'message' => 'Your child accepted a friend request that requires your approval.',
            'targetTab' => 'connections',
        ];
    }
    if ($totalReportsReview > 0) {
        $alerts[] = [
            'id' => 'alert_reports',
            'level' => 'warning',
            'title' => "{$totalReportsReview} Safety Report" . ($totalReportsReview > 1 ? 's' : '') . ' Requiring Review',
            'message' => 'Open safety reports are awaiting guardian review and decision.',
            'targetTab' => 'safety_events',
        ];
    }
    if (!empty($screenTimeSummary['limitExceededToday'])) {
        $alerts[] = [
            'id' => 'alert_screen_time',
            'level' => 'info',
            'title' => 'Daily Screen-Time Goal Reached',
            'message' => "Observed SafeSphere usage exceeded the configured {$screenTimeSummary['dailyLimitHours']}h goal today.",
            'targetTab' => 'screen_time',
        ];
    }

    $ecCntStmt = $pdo->prepare("SELECT COUNT(*) FROM `emergency_contacts` WHERE `guardian_id` = ? AND `status` = 'active' AND `deleted_at` IS NULL");
    $ecCntStmt->execute([$authUser['id']]);
    if ((int)$ecCntStmt->fetchColumn() === 0) {
        $alerts[] = [
            'id' => 'alert_no_ec',
            'level' => 'info',
            'title' => 'No Secondary Emergency Contacts Configured',
            'message' => 'Add a trusted adult responder in Emergency Contacts for backup SOS alerts.',
            'targetTab' => 'emergency_contacts',
        ];
    }

    $safetySummary = (new GuardianSummaryService())->buildGuardianSafetyOverview(
        $pdo,
        $scopeChildIds,
        $totalPendingApprovals,
        $totalActiveSos,
        $totalReportsReview
    );

    sendSuccess('Guardian overview retrieved.', [
        'timezone' => $timezone,
        'selectedChildId' => $primaryChildId,
        'childProfiles' => $childProfiles,
        'totals' => [
            'activeConnectionsCount' => $totalConnections,
            'pendingFriendApprovalsCount' => $totalPendingApprovals,
            'openSafetyEventsCount' => $totalOpenSafetyEvents,
            'reportsRequiringReviewCount' => $totalReportsReview,
            'activeSosCount' => $totalActiveSos,
        ],
        'recentSafetyEvents' => $recentSafetyEvents,
        'recentReportsRequiringReview' => $recentReports,
        'screenTimeSummary' => $screenTimeSummary,
        'sosStatus' => $sosStatus,
        'alerts' => $alerts,
        'safetySummary' => $safetySummary,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('get_guardian_overview', $e);
    sendError('Failed to fetch guardian overview.', 500, 'INTERNAL_ERROR');
}
