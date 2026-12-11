<?php
// backend/api/get_guardian_audit_logs.php - Family-scoped privacy & audit log endpoint for guardians
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $guardianId = (string)$authUser['id'];
    $requestedChildId = validateOptionalString($_GET, ['child_id', 'childId'], 'child_id', 64, '');
    if ($requestedChildId !== '') {
        validateIdentifierId($requestedChildId, 'child_id');
        assertGuardianOwnsChild($pdo, $guardianId, $requestedChildId);
        $linkedChildIds = [$requestedChildId];
        $familyIds = [$requestedChildId];
    } else {
        $linkedChildIds = getGuardianLinkedChildIds($pdo, $guardianId);
        $familyIds = array_values(array_unique(array_merge([$guardianId], $linkedChildIds)));
    }

    $actionFilter = validateEnumValue(
        validateOptionalString($_GET, ['actionCategory', 'action_category'], 'Action category', 30, 'all'),
        ['all', 'safety', 'access_denied', 'child_management', 'sos', 'account'],
        'actionCategory'
    );
    $statusFilter = validateEnumValue(
        validateOptionalString($_GET, ['status'], 'Status', 20, 'all'),
        ['all', 'success', 'denied', 'error'],
        'audit status'
    );
    $dateFrom = validateOptionalString($_GET, ['dateFrom', 'date_from'], 'Start date', 20, '');
    $dateTo = validateOptionalString($_GET, ['dateTo', 'date_to'], 'End date', 20, '');
    if ($dateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        sendError('dateFrom must be YYYY-MM-DD.', 422, 'INVALID_DATE');
    }
    if ($dateTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        sendError('dateTo must be YYYY-MM-DD.', 422, 'INVALID_DATE');
    }
    $limit = isset($_GET['limit']) ? max(1, min(100, (int)$_GET['limit'])) : 50;

    // Resolve family member names for privacy-safe actor labels (never expose external families)
    $familyNameMap = [$guardianId => 'You (Guardian)'];
    if (!empty($linkedChildIds)) {
        $cPh = implode(',', array_fill(0, count($linkedChildIds), '?'));
        $cStmt = $pdo->prepare("SELECT `id`, `name` FROM `users` WHERE `id` IN ($cPh) AND `deleted_at` IS NULL");
        $cStmt->execute($linkedChildIds);
        foreach ($cStmt->fetchAll(PDO::FETCH_ASSOC) as $cRow) {
            $familyNameMap[(string)$cRow['id']] = (string)$cRow['name'];
        }
    }

    $scopePh = implode(',', array_fill(0, count($familyIds), '?'));
    $params = array_merge($familyIds, $familyIds);
    $whereExtra = '';

    if ($statusFilter !== 'all') {
        $whereExtra .= ' AND al.`status` = ?';
        $params[] = $statusFilter;
    }
    if ($dateFrom !== '') {
        $whereExtra .= ' AND al.`created_at` >= ?';
        $params[] = $dateFrom . ' 00:00:00';
    }
    if ($dateTo !== '') {
        $whereExtra .= ' AND al.`created_at` <= ?';
        $params[] = $dateTo . ' 23:59:59';
    }
    if ($actionFilter === 'safety') {
        $whereExtra .= " AND (al.`action` LIKE '%safety%' OR al.`action` LIKE '%report%' OR al.`resource_type` IN ('safety_event', 'safety_events', 'report', 'reports'))";
    } elseif ($actionFilter === 'access_denied') {
        $whereExtra .= " AND (al.`status` = 'denied' OR al.`action` LIKE '%denied%')";
    } elseif ($actionFilter === 'child_management') {
        $whereExtra .= " AND (al.`action` LIKE '%child%' OR al.`action` LIKE '%friend%' OR al.`action` LIKE '%restrict%' OR al.`action` LIKE '%block%')";
    } elseif ($actionFilter === 'sos') {
        $whereExtra .= " AND (al.`action` LIKE '%sos%' OR al.`resource_type` = 'sos_request')";
    } elseif ($actionFilter === 'account') {
        $whereExtra .= " AND (al.`action` LIKE '%login%' OR al.`action` LIKE '%settings%' OR al.`action` LIKE '%consent%')";
    }

    $sql = "
        SELECT al.`id`,
               al.`actor_user_id` AS `actorUserId`,
               al.`actor_role` AS `actorRole`,
               al.`action`,
               al.`resource_type` AS `resourceType`,
               al.`resource_id` AS `resourceId`,
               al.`target_user_id` AS `targetUserId`,
               al.`status`,
               al.`metadata_json` AS `metadataJson`,
               al.`created_at` AS `createdAt`
        FROM `audit_logs` al
        WHERE (al.`actor_user_id` IN ($scopePh) OR al.`target_user_id` IN ($scopePh))
          {$whereExtra}
        ORDER BY al.`created_at` DESC
        LIMIT {$limit}
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $actionDescriptions = [
        'safety_events_viewed' => 'Guardian viewed safety event summaries',
        'safety_event_updated' => 'Guardian updated safety event review decision',
        'update_safety_event' => 'Guardian updated safety event review decision',
        'update_report_status' => 'Guardian updated safety report decision',
        'guardian_child_access_denied' => 'Cross-family child access attempt blocked',
        'child_registered' => 'Guardian created a linked child account',
        'guardian_consent_granted' => 'Guardian consent decision recorded',
        'guardian_consent_recorded' => 'Guardian consent decision recorded',
        'guardian_consent_withdrawn' => 'Guardian consent withdrawn',
        'restrict_contact' => 'Guardian restricted a child contact',
        'unrestrict_contact' => 'Guardian removed a contact restriction',
        'contact_restricted' => 'Guardian restricted a child contact',
        'contact_unrestricted' => 'Guardian removed a contact restriction',
        'block_user' => 'User block applied',
        'unblock_user' => 'User block removed',
        'user_blocked' => 'User block applied',
        'user_unblocked' => 'User block removed',
        'login_success' => 'Account signed in',
        'login_failed' => 'Failed sign-in attempt',
        'trigger_sos' => 'Emergency SOS request triggered',
        'acknowledge_sos' => 'Emergency SOS acknowledged by guardian',
        'resolve_sos' => 'Emergency SOS resolved',
        'sos_triggered' => 'Emergency SOS request triggered',
        'sos_acknowledged' => 'Emergency SOS acknowledged by guardian',
        'sos_resolved' => 'Emergency SOS resolved',
        'save_guardian_settings' => 'Guardian safety preferences updated',
        'guardian_settings_updated' => 'Guardian safety preferences updated',
    ];

    $logs = [];
    $deniedCount = 0;
    $safetyAccessCount = 0;
    $reviewActionsCount = 0;

    foreach ($rows as $r) {
        $act = (string)$r['action'];
        $actLower = strtolower($act);
        $st = (string)$r['status'];
        if ($st === 'denied') {
            $deniedCount++;
        }
        if (str_contains($actLower, 'safety_events_viewed')) {
            $safetyAccessCount++;
        }
        if (
            str_contains($actLower, 'safety_event_updated')
            || str_contains($actLower, 'update_safety_event')
            || str_contains($actLower, 'report_status')
        ) {
            $reviewActionsCount++;
        }

        $actorId = (string)($r['actorUserId'] ?? '');
        $actorLabel = $actorId !== '' && isset($familyNameMap[$actorId])
            ? $familyNameMap[$actorId]
            : ((string)$r['actorRole'] === 'guardian' ? 'External Guardian (Blocked)' : ucfirst((string)$r['actorRole']));

        $meta = [];
        if (!empty($r['metadataJson'])) {
            $decoded = json_decode((string)$r['metadataJson'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $k => $v) {
                    if (in_array((string)$k, ['count', 'reason', 'status', 'reviewWorkflowStatus', 'severity'], true) && is_scalar($v)) {
                        $meta[(string)$k] = (string)$v;
                    }
                }
            }
        }

        $summaryParts = [];
        foreach ($meta as $k => $v) {
            $summaryParts[] = "{$k}: {$v}";
        }

        $logs[] = [
            'id' => (string)$r['id'],
            'actorUserId' => $actorId !== '' ? $actorId : null,
            'actorRole' => (string)$r['actorRole'],
            'actorLabel' => $actorLabel,
            'action' => $act,
            'actionLabel' => $actionDescriptions[$actLower] ?? ucwords(str_replace('_', ' ', $actLower)),
            'resourceType' => (string)$r['resourceType'],
            'resourceId' => $r['resourceId'] !== null ? (string)$r['resourceId'] : null,
            'targetUserId' => $r['targetUserId'] !== null ? (string)$r['targetUserId'] : null,
            'status' => $st,
            'summary' => implode(' · ', $summaryParts),
            'createdAt' => (string)$r['createdAt'],
        ];
    }

    sendSuccess('Guardian audit logs retrieved.', [
        'logs' => $logs,
        'summary' => [
            'totalLogs' => count($logs),
            'deniedCount' => $deniedCount,
            'safetyAccessCount' => $safetyAccessCount,
            'reviewActionsCount' => $reviewActionsCount,
        ],
        'transparency' => [
            'loggedActionsNote' => 'Events shown below reflect actual entries recorded in audit_logs for your linked family scope.',
            'verifiedProtections' => [
                'PII redaction strips emails, phone numbers, addresses, and credentials before AI context submission.',
                'Cross-family access attempts are blocked server-side with HTTP 403 and logged as denied.',
                'Guardian safety summaries omit unrestricted private chat transcripts.',
            ],
            'configuredPolicies' => [
                'safetyAssistantRetentionDays' => 30,
                'analysisContextWindowLimit' => 10,
                'analysisExpirationHours' => 72,
                'humanReviewRequired' => true,
            ],
        ],
    ]);
} catch (InvalidArgumentException $e) {
    sendError($e->getMessage(), 422, 'VALIDATION_ERROR');
} catch (Throwable $e) {
    safeLogException('get_guardian_audit_logs', $e);
    sendError('Failed to retrieve guardian audit logs.', 500, 'INTERNAL_ERROR');
}
