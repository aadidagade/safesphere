<?php
// backend/api/screen_time_session.php - Child in-app screen-time session start, heartbeat, and close
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $input = readJsonInput();
    $action = validateEnumValue(
        validateRequiredString($input, ['action'], 'Session action', 3, 20),
        ['start', 'heartbeat', 'end'],
        'screen-time session action'
    );
    $category = validateEnumValue(
        validateOptionalString($input, ['activityCategory', 'category'], 'Activity category', 30, 'study'),
        ['study', 'social_feed', 'messaging', 'files', 'other'],
        'activity category'
    );
    $source = validateEnumValue(
        validateOptionalString($input, ['source'], 'Session source', 20, 'web'),
        ['web', 'mobile', 'system'],
        'session source'
    );

    $rawTz = validateOptionalString($input, ['timezone'], 'Timezone', 64, '');
    if ($rawTz !== '') {
        $timezone = validateStrictTimezone($rawTz);
    } else {
        $guardianId = !empty($authUser['guardian_id']) ? (string)$authUser['guardian_id'] : '';
        if ($guardianId !== '') {
            $gPrefs = getGuardianPreferencesDto($pdo, $guardianId);
            $timezone = normalizeOptionalTimezone($gPrefs['timezone'] ?? 'UTC');
        } else {
            $timezone = 'UTC';
        }
    }

    $childId = (string)$authUser['id'];
    $guardianId = !empty($authUser['guardian_id']) ? (string)$authUser['guardian_id'] : null;
    $sessionId = validateOptionalString($input, ['sessionId', 'id'], 'sessionId', 64, '');
    $clientSessionKey = validateOptionalString($input, ['clientSessionKey', 'client_session_key'], 'clientSessionKey', 64, '');

    if ($sessionId !== '') {
        validateIdentifierId($sessionId, 'sessionId');
    }
    if ($clientSessionKey !== '') {
        validateIdentifierId($clientSessionKey, 'clientSessionKey');
    }

    for ($txAttempt = 1; $txAttempt <= 3; $txAttempt++) {
        try {
            $pdo->beginTransaction();

    // Auto-close abandoned active sessions whose heartbeat went quiet (> 5 minutes)
    closeStaleScreenTimeSessions($pdo, $childId, 300, $guardianId);

    if ($action === 'start') {
        // Idempotent duplicate start via clientSessionKey
        if ($clientSessionKey !== '') {
            $dupStmt = $pdo->prepare("
                SELECT *
                FROM `screen_time_sessions`
                WHERE `child_id` = ? AND `client_session_key` = ?
                LIMIT 1
                FOR UPDATE
            ");
            $dupStmt->execute([$childId, $clientSessionKey]);
            $existing = $dupStmt->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $localDate = computeLocalDateFromServerDatetime((string)$existing['started_at'], (string)$existing['timezone']);
                $summary = recomputeDailyScreenTimeSummary($pdo, $childId, $localDate, (string)$existing['timezone'], $guardianId);
                $pdo->commit();
                sendSuccess('Screen-time session already recorded.', [
                    'duplicate' => true,
                    'session' => [
                        'id' => $existing['id'],
                        'clientSessionKey' => $existing['client_session_key'],
                        'activityCategory' => $existing['activity_category'],
                        'status' => $existing['status'],
                        'durationSeconds' => (int)$existing['duration_seconds'],
                        'timezone' => $existing['timezone'],
                        'startedAt' => $existing['started_at'],
                    ],
                    'todaySummary' => $summary,
                ]);
            }
        }

        // Cleanly close any earlier active session for this child before opening a new category/window
        $openStmt = $pdo->prepare("
            SELECT `id`, `started_at`, `timezone`
            FROM `screen_time_sessions`
            WHERE `child_id` = ? AND `status` = 'active'
            FOR UPDATE
        ");
        $openStmt->execute([$childId]);
        $prevActive = $openStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($prevActive as $prev) {
            $pdo->prepare("UPDATE `screen_time_sessions` SET `status` = 'ended', `ended_at` = NOW() WHERE `id` = ?")
                ->execute([$prev['id']]);
            $prevDate = computeLocalDateFromServerDatetime((string)$prev['started_at'], (string)$prev['timezone']);
            recomputeDailyScreenTimeSummary($pdo, $childId, $prevDate, (string)$prev['timezone'], $guardianId);
        }

        $newId = 'sts_' . bin2hex(random_bytes(8));
        $ins = $pdo->prepare("
            INSERT INTO `screen_time_sessions`
            (`id`, `client_session_key`, `child_id`, `activity_category`, `started_at`, `last_heartbeat_at`, `status`, `duration_seconds`, `source`, `timezone`)
            VALUES (?, ?, ?, ?, NOW(), NOW(), 'active', 0, ?, ?)
        ");
        $ins->execute([
            $newId,
            $clientSessionKey !== '' ? $clientSessionKey : null,
            $childId,
            $category,
            $source,
            $timezone,
        ]);

        $selNew = $pdo->prepare("SELECT * FROM `screen_time_sessions` WHERE `id` = ? LIMIT 1");
        $selNew->execute([$newId]);
        $newRow = $selNew->fetch(PDO::FETCH_ASSOC);
        $localDate = computeLocalDateFromServerDatetime((string)$newRow['started_at'], $timezone);
        $summary = recomputeDailyScreenTimeSummary($pdo, $childId, $localDate, $timezone, $guardianId);

        $pdo->commit();

        sendSuccess('Screen-time session started.', [
            'duplicate' => false,
            'session' => [
                'id' => $newId,
                'clientSessionKey' => $clientSessionKey !== '' ? $clientSessionKey : null,
                'activityCategory' => $category,
                'status' => 'active',
                'durationSeconds' => 0,
                'timezone' => $timezone,
                'startedAt' => $newRow['started_at'],
            ],
            'todaySummary' => $summary,
        ], 201);
    }

    // Heartbeat or End: locate session strictly owned by caller
    $targetRow = null;
    if ($sessionId !== '') {
        $fStmt = $pdo->prepare("SELECT * FROM `screen_time_sessions` WHERE `id` = ? LIMIT 1 FOR UPDATE");
        $fStmt->execute([$sessionId]);
        $targetRow = $fStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } elseif ($clientSessionKey !== '') {
        $fStmt = $pdo->prepare("SELECT * FROM `screen_time_sessions` WHERE `child_id` = ? AND `client_session_key` = ? LIMIT 1 FOR UPDATE");
        $fStmt->execute([$childId, $clientSessionKey]);
        $targetRow = $fStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } else {
        $pdo->rollBack();
        sendError('sessionId or clientSessionKey is required for heartbeat/end.', 400, 'VALIDATION_ERROR');
    }

    if (!$targetRow) {
        $pdo->rollBack();
        sendError('Screen-time session not found.', 404, 'NOT_FOUND');
    }

    assertResourceOwner((string)$targetRow['child_id'], $childId, 'Forbidden: You can only update your own screen-time session.');

    $currentStatus = (string)$targetRow['status'];
    if ($action === 'heartbeat' && $currentStatus !== 'active') {
        $pdo->rollBack();
        sendError('Cannot heartbeat a screen-time session that has already ended or timed out.', 409, 'SESSION_CLOSED');
    }

    $oldDuration = (int)$targetRow['duration_seconds'];
    if (isset($input['elapsedSeconds'])) {
        if (!is_numeric($input['elapsedSeconds']) || (int)$input['elapsedSeconds'] < 0) {
            $pdo->rollBack();
            sendError('elapsedSeconds must be a non-negative integer.', 400, 'VALIDATION_ERROR');
        }
        $requestedTotal = (int)$input['elapsedSeconds'];
        // Monotonic & clamped: duplicate same elapsedSeconds is idempotent; single-call spike capped at +300s
        $newDuration = max($oldDuration, min($requestedTotal, $oldDuration + 300));
    } else {
        $elStmt = $pdo->prepare("SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, `started_at`, NOW())) FROM `screen_time_sessions` WHERE `id` = ?");
        $elStmt->execute([$targetRow['id']]);
        $wallElapsed = (int)$elStmt->fetchColumn();
        $newDuration = max($oldDuration, min($wallElapsed, $oldDuration + 300));
    }

    $nextCategory = array_key_exists('activityCategory', $input) || array_key_exists('category', $input)
        ? $category
        : (string)$targetRow['activity_category'];

    if ($action === 'end') {
        $upd = $pdo->prepare("
            UPDATE `screen_time_sessions`
            SET `duration_seconds` = ?,
                `activity_category` = ?,
                `last_heartbeat_at` = NOW(),
                `ended_at` = COALESCE(`ended_at`, NOW()),
                `status` = 'ended'
            WHERE `id` = ?
        ");
        $upd->execute([$newDuration, $nextCategory, $targetRow['id']]);
        $finalStatus = 'ended';
    } else {
        $upd = $pdo->prepare("
            UPDATE `screen_time_sessions`
            SET `duration_seconds` = ?,
                `activity_category` = ?,
                `last_heartbeat_at` = NOW()
            WHERE `id` = ?
        ");
        $upd->execute([$newDuration, $nextCategory, $targetRow['id']]);
        $finalStatus = 'active';
    }

    $sessTz = normalizeOptionalTimezone((string)($targetRow['timezone'] ?: $timezone));
    $localDate = computeLocalDateFromServerDatetime((string)$targetRow['started_at'], $sessTz);
    $summary = recomputeDailyScreenTimeSummary($pdo, $childId, $localDate, $sessTz, $guardianId);

    $pdo->commit();

    sendSuccess($action === 'end' ? 'Screen-time session ended.' : 'Screen-time heartbeat recorded.', [
        'session' => [
            'id' => (string)$targetRow['id'],
            'clientSessionKey' => $targetRow['client_session_key'],
            'activityCategory' => $nextCategory,
            'status' => $finalStatus,
            'durationSeconds' => $newDuration,
            'timezone' => $sessTz,
        ],
        'todaySummary' => $summary,
    ]);
        } catch (PDOException $txEx) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $sqlState = (string)$txEx->getCode();
            $driverCode = (int)($txEx->errorInfo[1] ?? 0);
            if (($sqlState === '40001' || $driverCode === 1213) && $txAttempt < 3) {
                usleep(25000 * $txAttempt);
                continue;
            }
            throw $txEx;
        }
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('screen_time_session', $e);
    sendError('Failed to process screen-time session.', 500, 'INTERNAL_ERROR');
}
