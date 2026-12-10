<?php
// backend/api/save_guardian_settings.php - Persist and validate guardian notification preferences & safety policies
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput();
    $current = getGuardianPreferencesDto($pdo, $authUser['id']);

    $boolFields = [
        'smsAlertsEnabled' => 'sms_alerts_enabled',
        'pushAlertsEnabled' => 'push_alerts_enabled',
        'emailDigestEnabled' => 'email_digest_enabled',
        'sosInstantAlert' => 'sos_instant_alert',
        'weeklyActivityDigest' => 'weekly_activity_digest',
        'requireApprovalForNewChildren' => 'require_approval_for_new_children',
    ];

    $values = [];
    foreach ($boolFields as $camel => $col) {
        if (array_key_exists($camel, $input)) {
            $parsed = filter_var($input[$camel], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed === null) {
                sendError("{$camel} must be a boolean.", 400, 'VALIDATION_ERROR');
            }
            $values[$camel] = $parsed ? 1 : 0;
        } else {
            $values[$camel] = !empty($current[$camel]) ? 1 : 0;
        }
    }

    $limitHours = $current['defaultDailyLimitHours'];
    if (array_key_exists('defaultDailyLimitHours', $input)) {
        if (!is_numeric($input['defaultDailyLimitHours'])) {
            sendError('defaultDailyLimitHours must be numeric.', 400, 'VALIDATION_ERROR');
        }
        $limitHours = (float)$input['defaultDailyLimitHours'];
        if ($limitHours < 1.0 || $limitHours > 12.0) {
            sendError('defaultDailyLimitHours must be between 1.0 and 12.0 hours.', 400, 'VALIDATION_ERROR');
        }
    }
    $limitMinutes = (int)round($limitHours * 60);

    $curfewDisplay = $current['defaultCurfewTime'];
    if (array_key_exists('defaultCurfewTime', $input)) {
        $rawCurfew = trim((string)$input['defaultCurfewTime']);
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $rawCurfew, $m)) {
            sendError('defaultCurfewTime must be in HH:MM 24-hour format.', 400, 'VALIDATION_ERROR');
        }
        $curfewDisplay = sprintf('%s:%s', $m[1], $m[2]);
    }
    $curfewSql = $curfewDisplay . ':00';

    $timezone = $current['timezone'];
    if (array_key_exists('timezone', $input)) {
        $timezone = validateStrictTimezone((string)$input['timezone']);
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO `guardian_preferences`
        (`guardian_id`, `sms_alerts_enabled`, `push_alerts_enabled`, `email_digest_enabled`,
         `sos_instant_alert`, `weekly_activity_digest`, `default_daily_limit_minutes`,
         `default_curfew_time`, `timezone`, `require_approval_for_new_children`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            `sms_alerts_enabled` = VALUES(`sms_alerts_enabled`),
            `push_alerts_enabled` = VALUES(`push_alerts_enabled`),
            `email_digest_enabled` = VALUES(`email_digest_enabled`),
            `sos_instant_alert` = VALUES(`sos_instant_alert`),
            `weekly_activity_digest` = VALUES(`weekly_activity_digest`),
            `default_daily_limit_minutes` = VALUES(`default_daily_limit_minutes`),
            `default_curfew_time` = VALUES(`default_curfew_time`),
            `timezone` = VALUES(`timezone`),
            `require_approval_for_new_children` = VALUES(`require_approval_for_new_children`)
    ");
    $stmt->execute([
        $authUser['id'],
        $values['smsAlertsEnabled'],
        $values['pushAlertsEnabled'],
        $values['emailDigestEnabled'],
        $values['sosInstantAlert'],
        $values['weeklyActivityDigest'],
        $limitMinutes,
        $curfewSql,
        $timezone,
        $values['requireApprovalForNewChildren'],
    ]);

    recordAuditLog($pdo, $authUser, 'SAVE_GUARDIAN_SETTINGS', 'guardian_preferences', $authUser['id'], null, 'success', [
        'timezone' => $timezone,
        'defaultDailyLimitMinutes' => $limitMinutes,
        'defaultCurfewTime' => $curfewDisplay,
    ]);

    $pdo->commit();

    sendSuccess('Guardian preferences saved.', [
        'preferences' => getGuardianPreferencesDto($pdo, $authUser['id']),
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('save_guardian_settings', $e);
    sendError('Failed to save guardian preferences.', 500, 'INTERNAL_ERROR');
}
