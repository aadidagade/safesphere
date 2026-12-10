<?php
// backend/helpers/screen_time_service.php - Session tracking, timeout recovery, timezone-aware daily/weekly aggregation

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

function canonicalizeTimezoneIdentifier(string $tz): string {
    static $aliases = [
        'Asia/Calcutta' => 'Asia/Kolkata',
        'Asia/Saigon' => 'Asia/Ho_Chi_Minh',
        'Asia/Katmandu' => 'Asia/Kathmandu',
        'Europe/Kiev' => 'Europe/Kyiv',
        'America/Buenos_Aires' => 'America/Argentina/Buenos_Aires',
        'US/Eastern' => 'America/New_York',
        'US/Central' => 'America/Chicago',
        'US/Mountain' => 'America/Denver',
        'US/Pacific' => 'America/Los_Angeles',
    ];
    return $aliases[$tz] ?? $tz;
}

function getValidTimezoneIdentifierSet(): array {
    static $validSet = null;
    if ($validSet === null) {
        $validSet = array_flip(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC));
    }
    return $validSet;
}

function normalizeOptionalTimezone(?string $tz, string $fallback = 'UTC'): string {
    $candidate = trim((string)($tz ?? ''));
    if ($candidate === '') {
        return $fallback;
    }
    $validSet = getValidTimezoneIdentifierSet();
    if (!isset($validSet[$candidate])) {
        return $fallback;
    }
    return canonicalizeTimezoneIdentifier($candidate);
}

function validateStrictTimezone(string $tz): string {
    $clean = trim($tz);
    $validSet = getValidTimezoneIdentifierSet();
    if ($clean === '' || !isset($validSet[$clean])) {
        sendError('Invalid IANA timezone identifier.', 400, 'VALIDATION_ERROR');
    }
    return canonicalizeTimezoneIdentifier($clean);
}

function getServerTimezone(): DateTimeZone {
    return new DateTimeZone(date_default_timezone_get() ?: 'UTC');
}

function computeLocalDateFromServerDatetime(string $serverDatetime, string $targetTimezone): string {
    $tz = new DateTimeZone(normalizeOptionalTimezone($targetTimezone));
    $dt = new DateTimeImmutable($serverDatetime, getServerTimezone());
    return $dt->setTimezone($tz)->format('Y-m-d');
}

function getTodayDateInTimezone(string $targetTimezone): string {
    $tz = new DateTimeZone(normalizeOptionalTimezone($targetTimezone));
    return (new DateTimeImmutable('now', $tz))->format('Y-m-d');
}

function mapScreenTimeCategoryToBucket(string $category): string {
    return match ($category) {
        'study', 'files' => 'study',
        'messaging' => 'messaging',
        'social_feed' => 'social',
        default => 'other',
    };
}

function getChildEffectiveScreenTimePolicy(PDO $pdo, string $childId, ?string $guardianId = null): array {
    $stmt = $pdo->prepare("
        SELECT `daily_limit_minutes`, `curfew_time`
        FROM `screen_time_daily_summaries`
        WHERE `child_id` = ?
        ORDER BY `updated_at` DESC, `summary_date` DESC
        LIMIT 1
    ");
    $stmt->execute([$childId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        return [
            'dailyLimitMinutes' => max(15, (int)$row['daily_limit_minutes']),
            'curfewTime' => substr((string)($row['curfew_time'] ?: '21:00:00'), 0, 5),
        ];
    }

    if ($guardianId !== null && $guardianId !== '') {
        $pStmt = $pdo->prepare("
            SELECT `default_daily_limit_minutes`, `default_curfew_time`
            FROM `guardian_preferences`
            WHERE `guardian_id` = ?
            LIMIT 1
        ");
        $pStmt->execute([$guardianId]);
        $pref = $pStmt->fetch(PDO::FETCH_ASSOC);
        if ($pref) {
            return [
                'dailyLimitMinutes' => max(15, (int)$pref['default_daily_limit_minutes']),
                'curfewTime' => substr((string)($pref['default_curfew_time'] ?: '21:00:00'), 0, 5),
            ];
        }
    }

    return [
        'dailyLimitMinutes' => 240,
        'curfewTime' => '21:00',
    ];
}

function recomputeDailyScreenTimeSummary(
    PDO $pdo,
    string $childId,
    string $localDate,
    string $timezone,
    ?string $guardianId = null
): array {
    $tzName = normalizeOptionalTimezone($timezone);
    $tz = new DateTimeZone($tzName);
    $serverTz = getServerTimezone();

    $localStart = new DateTimeImmutable("{$localDate} 00:00:00", $tz);
    $localEnd = $localStart->modify('+1 day');
    $queryStart = $localStart->setTimezone($serverTz)->format('Y-m-d H:i:s');
    $queryEnd = $localEnd->setTimezone($serverTz)->format('Y-m-d H:i:s');

    $sStmt = $pdo->prepare("
        SELECT `activity_category`, `duration_seconds`
        FROM `screen_time_sessions`
        WHERE `child_id` = ?
          AND `started_at` >= ?
          AND `started_at` < ?
    ");
    $sStmt->execute([$childId, $queryStart, $queryEnd]);

    $totalsSec = [
        'total' => 0,
        'study' => 0,
        'messaging' => 0,
        'social' => 0,
    ];
    foreach ($sStmt->fetchAll(PDO::FETCH_ASSOC) as $sRow) {
        $sec = max(0, (int)$sRow['duration_seconds']);
        $totalsSec['total'] += $sec;
        $bucket = mapScreenTimeCategoryToBucket((string)$sRow['activity_category']);
        if (isset($totalsSec[$bucket])) {
            $totalsSec[$bucket] += $sec;
        }
    }

    $totalMinutes = $totalsSec['total'] > 0 ? max(1, (int)round($totalsSec['total'] / 60)) : 0;
    $studyMinutes = $totalsSec['study'] > 0 ? max(1, (int)round($totalsSec['study'] / 60)) : 0;
    $messagingMinutes = $totalsSec['messaging'] > 0 ? max(1, (int)round($totalsSec['messaging'] / 60)) : 0;
    $socialMinutes = $totalsSec['social'] > 0 ? max(1, (int)round($totalsSec['social'] / 60)) : 0;

    $curStmt = $pdo->prepare("
        SELECT `id`, `daily_limit_minutes`, `curfew_time`
        FROM `screen_time_daily_summaries`
        WHERE `child_id` = ? AND `summary_date` = ?
        LIMIT 1
    ");
    $curStmt->execute([$childId, $localDate]);
    $existing = $curStmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        $limitMinutes = max(15, (int)$existing['daily_limit_minutes']);
        $curfewSql = (string)($existing['curfew_time'] ?: '21:00:00');
    } else {
        $policy = getChildEffectiveScreenTimePolicy($pdo, $childId, $guardianId);
        $limitMinutes = $policy['dailyLimitMinutes'];
        $curfewSql = $policy['curfewTime'] . ':00';
    }

    $exceeded = $totalMinutes > $limitMinutes ? 1 : 0;

    $upsert = $pdo->prepare("
        INSERT INTO `screen_time_daily_summaries`
        (`id`, `child_id`, `summary_date`, `total_minutes`, `study_minutes`, `messaging_minutes`, `social_minutes`, `daily_limit_minutes`, `curfew_time`, `limit_exceeded`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            `total_minutes` = VALUES(`total_minutes`),
            `study_minutes` = VALUES(`study_minutes`),
            `messaging_minutes` = VALUES(`messaging_minutes`),
            `social_minutes` = VALUES(`social_minutes`),
            `limit_exceeded` = VALUES(`limit_exceeded`)
    ");
    $upsert->execute([
        'st_' . bin2hex(random_bytes(8)),
        $childId,
        $localDate,
        $totalMinutes,
        $studyMinutes,
        $messagingMinutes,
        $socialMinutes,
        $limitMinutes,
        $curfewSql,
        $exceeded,
    ]);

    return [
        'summaryDate' => $localDate,
        'totalMinutes' => $totalMinutes,
        'studyMinutes' => $studyMinutes,
        'messagingMinutes' => $messagingMinutes,
        'socialMinutes' => $socialMinutes,
        'dailyLimitMinutes' => $limitMinutes,
        'curfewTime' => substr($curfewSql, 0, 5),
        'limitExceeded' => (bool)$exceeded,
    ];
}

function closeStaleScreenTimeSessions(PDO $pdo, string $childId, int $staleAfterSeconds = 300, ?string $guardianId = null): int {
    $stmt = $pdo->prepare("
        SELECT `id`, `started_at`, `last_heartbeat_at`, `duration_seconds`, `timezone`
        FROM `screen_time_sessions`
        WHERE `child_id` = ?
          AND `status` = 'active'
          AND TIMESTAMPDIFF(SECOND, COALESCE(`last_heartbeat_at`, `started_at`), NOW()) > ?
        FOR UPDATE
    ");
    $stmt->execute([$childId, max(60, $staleAfterSeconds)]);
    $staleRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($staleRows)) {
        return 0;
    }

    $upd = $pdo->prepare("
        UPDATE `screen_time_sessions`
        SET `status` = 'timed_out',
            `ended_at` = COALESCE(`last_heartbeat_at`, `started_at`)
        WHERE `id` = ? AND `status` = 'active'
    ");

    $touchedDates = [];
    foreach ($staleRows as $row) {
        $upd->execute([$row['id']]);
        $tz = normalizeOptionalTimezone((string)($row['timezone'] ?? 'UTC'));
        $localDate = computeLocalDateFromServerDatetime((string)$row['started_at'], $tz);
        $touchedDates[$localDate] = $tz;
    }

    foreach ($touchedDates as $localDate => $tz) {
        recomputeDailyScreenTimeSummary($pdo, $childId, $localDate, $tz, $guardianId);
    }

    return count($staleRows);
}

function fetchScreenTimeAnalytics(PDO $pdo, string $childId, ?string $guardianId = null, ?string $requestedTimezone = null): array {
    $tz = normalizeOptionalTimezone($requestedTimezone);
    $todayDate = getTodayDateInTimezone($tz);
    $policy = getChildEffectiveScreenTimePolicy($pdo, $childId, $guardianId);

    $stmt = $pdo->prepare("
        SELECT `summary_date`, `total_minutes`, `study_minutes`, `messaging_minutes`, `social_minutes`,
               `daily_limit_minutes`, `curfew_time`, `limit_exceeded`
        FROM `screen_time_daily_summaries`
        WHERE `child_id` = ?
        ORDER BY `summary_date` DESC
        LIMIT 7
    ");
    $stmt->execute([$childId]);
    $rows = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));

    $latestLimitMinutes = $policy['dailyLimitMinutes'];
    $latestCurfew = $policy['curfewTime'];
    $days = [];
    $hasUsageData = false;
    $todaySummary = [
        'totalMinutes' => 0,
        'studyMinutes' => 0,
        'messagingMinutes' => 0,
        'socialMinutes' => 0,
    ];

    foreach ($rows as $row) {
        $latestLimitMinutes = max(15, (int)$row['daily_limit_minutes']);
        $latestCurfew = substr((string)($row['curfew_time'] ?: '21:00:00'), 0, 5);
        $totalMin = (int)$row['total_minutes'];
        $studyMin = (int)$row['study_minutes'];
        $msgMin = (int)$row['messaging_minutes'];
        $socialMin = (int)$row['social_minutes'];

        if ($totalMin > 0 || $studyMin > 0 || $msgMin > 0 || $socialMin > 0) {
            $hasUsageData = true;
            $ts = strtotime((string)$row['summary_date']);
            $dayLabel = $row['summary_date'] === $todayDate
                ? date('l', $ts) . ' (Today)'
                : date('l', $ts);

            $days[] = [
                'date' => $row['summary_date'],
                'name' => $dayLabel,
                'shortName' => date('D', $ts),
                'totalHours' => round($totalMin / 60, 1),
                'studyHours' => round($studyMin / 60, 1),
                'chatHours' => round($msgMin / 60, 1),
                'socialHours' => round($socialMin / 60, 1),
                'totalMinutes' => $totalMin,
                'studyMinutes' => $studyMin,
                'messagingMinutes' => $msgMin,
                'socialMinutes' => $socialMin,
                'limitExceeded' => (bool)$row['limit_exceeded'],
            ];
        }

        if ($row['summary_date'] === $todayDate) {
            $todaySummary = [
                'totalMinutes' => $totalMin,
                'studyMinutes' => $studyMin,
                'messagingMinutes' => $msgMin,
                'socialMinutes' => $socialMin,
            ];
        }
    }

    $activeSessStmt = $pdo->prepare("
        SELECT `id`, `activity_category` AS `activityCategory`, `started_at` AS `startedAt`,
               `last_heartbeat_at` AS `lastHeartbeatAt`, `duration_seconds` AS `durationSeconds`
        FROM `screen_time_sessions`
        WHERE `child_id` = ? AND `status` = 'active'
        ORDER BY `started_at` DESC
        LIMIT 1
    ");
    $activeSessStmt->execute([$childId]);
    $activeSession = $activeSessStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    return [
        'childId' => $childId,
        'timezone' => $tz,
        'todayDate' => $todayDate,
        'dailyLimitHours' => round($latestLimitMinutes / 60, 1),
        'dailyLimitMinutes' => $latestLimitMinutes,
        'curfewTime' => $latestCurfew,
        'hasUsageData' => $hasUsageData,
        'limitExceededToday' => $todaySummary['totalMinutes'] > $latestLimitMinutes,
        'today' => $todaySummary,
        'days' => $days,
        'activeSession' => $activeSession,
        'scopeNotice' => 'Measures observed in-app SafeSphere sessions only; does not track external device apps.',
    ];
}
