<?php
// backend/api/validate_code.php - Validate Family Code against MySQL database
require_once __DIR__ . '/../config/bootstrap.php';

$method = requireMethods(['GET', 'POST']);
$rawCode = '';

if ($method === 'POST') {
    $data = readJsonInput();
    $rawCode = validateRequiredString($data, ['code'], 'Family code', 3, 20);
} else {
    $rawCode = trim((string)($_GET['code'] ?? ''));
    if ($rawCode === '' || safeStrLen($rawCode) > 20) {
        sendError('Valid family code parameter is required.', 400, 'VALIDATION_ERROR');
    }
}

$code = strtoupper($rawCode);

try {
    $pdo = getDbConnection();
    $ipKey = buildRateLimitBucketKey('validate_code_ip', getClientIpAddress());
    recordRateLimitHit($pdo, $ipKey, 20, 300, true);

    $stmt = $pdo->prepare("SELECT `code`, `guardian_name` FROM `family_codes` WHERE UPPER(`code`) = UPPER(?) LIMIT 1");
    $stmt->execute([$code]);
    $found = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($found) {
        sendSuccess('Family code is valid.', [
            'valid' => true,
            'guardianName' => $found['guardian_name'],
        ]);
    }

    sendSuccess('Invalid family code.', [
        'valid' => false,
    ]);
} catch (Throwable $e) {
    safeLogException('validate_code', $e);
    sendError('Unable to validate family code.', 500, 'INTERNAL_ERROR');
}
