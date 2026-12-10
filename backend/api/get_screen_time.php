<?php
// backend/api/get_screen_time.php - Retrieve real persisted screen-time summaries & limits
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

    if ($requestedChildId !== '') {
        validateIdentifierId($requestedChildId, 'child_id');
        assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
        $childId = $requestedChildId;
    } else {
        $linked = getGuardianLinkedChildIds($pdo, $authUser['id']);
        if (empty($linked)) {
            sendSuccess('No linked children found.', [
                'childId' => null,
                'timezone' => $timezone,
                'dailyLimitHours' => $prefs['defaultDailyLimitHours'],
                'curfewTime' => $prefs['defaultCurfewTime'],
                'hasUsageData' => false,
                'limitExceededToday' => false,
                'today' => [
                    'totalMinutes' => 0,
                    'studyMinutes' => 0,
                    'messagingMinutes' => 0,
                    'socialMinutes' => 0,
                ],
                'days' => [],
                'activeSession' => null,
                'scopeNotice' => 'Measures observed in-app SafeSphere sessions only; does not track external device apps.',
            ]);
        }
        $childId = $linked[0];
    }

    $pdo->beginTransaction();
    closeStaleScreenTimeSessions($pdo, $childId, 300, $authUser['id']);
    $pdo->commit();

    $analytics = fetchScreenTimeAnalytics($pdo, $childId, $authUser['id'], $timezone);
    sendSuccess('Screen-time summaries retrieved.', $analytics);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    safeLogException('get_screen_time', $e);
    sendError('Failed to fetch screen-time summaries.', 500, 'INTERNAL_ERROR');
}
