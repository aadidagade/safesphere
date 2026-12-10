<?php
// backend/api/save_screen_time_settings.php - Persist guardian daily limit & curfew for linked children
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput();

    if (!isset($input['dailyLimitHours']) || !is_numeric($input['dailyLimitHours'])) {
        sendError('dailyLimitHours must be a number between 1 and 12.', 400, 'VALIDATION_ERROR');
    }
    $dailyLimitHours = (float)$input['dailyLimitHours'];
    if ($dailyLimitHours < 1.0 || $dailyLimitHours > 12.0) {
        sendError('dailyLimitHours must be between 1 and 12 hours.', 400, 'VALIDATION_ERROR');
    }
    $dailyLimitMinutes = (int)round($dailyLimitHours * 60);

    $curfewRaw = validateRequiredString($input, ['curfewTime', 'curfewHour'], 'Curfew time', 4, 8);
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $curfewRaw, $m)) {
        sendError('curfewTime must be in HH:MM 24-hour format.', 400, 'VALIDATION_ERROR');
    }
    $curfewSql = sprintf('%s:%s:00', $m[1], $m[2]);
    $curfewDisplay = sprintf('%s:%s', $m[1], $m[2]);

    $prefs = getGuardianPreferencesDto($pdo, $authUser['id']);
    $requestedTz = validateOptionalString($input, ['timezone'], 'Timezone', 64, '');
    $timezone = $requestedTz !== ''
        ? validateStrictTimezone($requestedTz)
        : normalizeOptionalTimezone($prefs['timezone'] ?? 'UTC');

    $requestedChildId = validateOptionalString($input, ['childId', 'child_id'], 'childId', 64, '');
    if ($requestedChildId !== '') {
        validateIdentifierId($requestedChildId, 'childId');
        assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
        $targetChildIds = [$requestedChildId];
    } else {
        $targetChildIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
        if (empty($targetChildIds)) {
            sendError('No linked child accounts found to configure screen-time boundaries.', 400, 'NO_LINKED_CHILD');
        }
    }

    $today = getTodayDateInTimezone($timezone);
    $todayUtc = getTodayDateInTimezone('UTC');
    $syncFromDate = $today < $todayUtc ? $today : $todayUtc;

    $pdo->beginTransaction();

    $syncFuture = $pdo->prepare("
        UPDATE `screen_time_daily_summaries`
        SET `daily_limit_minutes` = ?,
            `curfew_time` = ?,
            `limit_exceeded` = CASE WHEN `total_minutes` > ? THEN 1 ELSE 0 END
        WHERE `child_id` = ? AND `summary_date` >= ?
    ");

    $upsert = $pdo->prepare("
        INSERT INTO `screen_time_daily_summaries`
        (`id`, `child_id`, `summary_date`, `total_minutes`, `study_minutes`, `messaging_minutes`, `social_minutes`, `daily_limit_minutes`, `curfew_time`, `limit_exceeded`)
        VALUES (?, ?, ?, 0, 0, 0, 0, ?, ?, 0)
        ON DUPLICATE KEY UPDATE
            `daily_limit_minutes` = VALUES(`daily_limit_minutes`),
            `curfew_time` = VALUES(`curfew_time`),
            `limit_exceeded` = CASE WHEN `total_minutes` > VALUES(`daily_limit_minutes`) THEN 1 ELSE 0 END
    ");

    foreach ($targetChildIds as $cid) {
        $syncFuture->execute([$dailyLimitMinutes, $curfewSql, $dailyLimitMinutes, $cid, $syncFromDate]);
        $upsert->execute([
            'st_' . bin2hex(random_bytes(8)),
            $cid,
            $today,
            $dailyLimitMinutes,
            $curfewSql,
        ]);
    }

    // Persist guardian default boundary preference as well so future days inherit cleanly
    $prefUpsert = $pdo->prepare("
        INSERT INTO `guardian_preferences`
        (`guardian_id`, `default_daily_limit_minutes`, `default_curfew_time`, `timezone`)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            `default_daily_limit_minutes` = VALUES(`default_daily_limit_minutes`),
            `default_curfew_time` = VALUES(`default_curfew_time`)
    ");
    $prefUpsert->execute([$authUser['id'], $dailyLimitMinutes, $curfewSql, $timezone]);

    recordAuditLog($pdo, $authUser, 'SAVE_SCREEN_TIME_POLICY', 'screen_time_daily_summaries', $targetChildIds[0], $targetChildIds[0], 'success', [
        'dailyLimitMinutes' => $dailyLimitMinutes,
        'curfewTime' => $curfewDisplay,
        'timezone' => $timezone,
    ]);

    $pdo->commit();

    sendSuccess('Family screen-time boundaries saved.', [
        'dailyLimitHours' => round($dailyLimitMinutes / 60, 1),
        'dailyLimitMinutes' => $dailyLimitMinutes,
        'curfewTime' => $curfewDisplay,
        'timezone' => $timezone,
        'childIds' => $targetChildIds,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('save_screen_time_settings', $e);
    sendError('Failed to save screen-time settings.', 500, 'INTERNAL_ERROR');
}
