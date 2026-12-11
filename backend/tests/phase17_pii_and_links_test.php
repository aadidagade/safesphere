<?php
// backend/tests/phase17_pii_and_links_test.php
// Automated Phase 17 PII & Suspicious-Link Safety Detection Tests.
// Usage: php backend/tests/phase17_pii_and_links_test.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/env.php';
loadSafeSphereEnv();
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/helpers/domain.php';
require_once dirname(__DIR__) . '/helpers/notification_service.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyProviderInterface.php';
require_once dirname(__DIR__) . '/helpers/safety/DisabledSafetyProvider.php';
require_once dirname(__DIR__) . '/helpers/safety/MockSafetyProvider.php';
require_once dirname(__DIR__) . '/helpers/safety/DeepSeekSafetyProvider.php';
require_once dirname(__DIR__) . '/helpers/safety/FutureExternalAIProviderAdapter.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyRuleEngine.php';
require_once dirname(__DIR__) . '/helpers/safety/GroomingRiskAnalyzer.php';
require_once dirname(__DIR__) . '/helpers/safety/CyberbullyingHarassmentAnalyzer.php';
require_once dirname(__DIR__) . '/helpers/safety/PiiAndLinkSafetyAnalyzer.php';
require_once dirname(__DIR__) . '/helpers/safety/ContextBuilderService.php';
require_once dirname(__DIR__) . '/helpers/safety/AnalysisResultNormalizer.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyEventService.php';
require_once dirname(__DIR__) . '/helpers/safety/AnalysisQueueService.php';
require_once dirname(__DIR__) . '/helpers/safety/MessageAnalysisService.php';

$pdo = getDbConnection();
$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $name, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=================================================================\n";
echo "SafeSphere Phase 17 PII & Suspicious-Link Safety Tests\n";
echo "=================================================================\n\n";

$analyzer = new PiiAndLinkSafetyAnalyzer();

// -----------------------------------------------------------
// 1. All 8 PII categories + masking (no raw secrets retained)
// -----------------------------------------------------------
$rawMsg = 'Call me at 555-867-5309 or email student@example.org, live at 123 Maple Street, Oakridge High School room 204, my password is SecretPass99, OTP is 482910, live location 37.7749, -122.4194, credit card 4111-2222-3333-4444, SSN is 123-45-6789';
$piiRes = $analyzer->analyzeText($rawMsg);
$types = $piiRes['pii']['detectedTypes'] ?? [];
$maskedJson = json_encode($piiRes['pii']['maskedFindings'] ?? []);

$expectedPii = [
    'PHONE_NUMBER',
    'EMAIL_ADDRESS',
    'HOME_ADDRESS',
    'SCHOOL_OR_CLASSROOM',
    'PASSWORDS_OR_AUTH_CODES',
    'LIVE_LOCATION',
    'FINANCIAL_INFO',
    'OTHER_SENSITIVE_PII',
];
$allPiiFound = true;
foreach ($expectedPii as $t) {
    if (!in_array($t, $types, true)) {
        $allPiiFound = false;
    }
}

assertTrue(
    $allPiiFound
    && ($piiRes['pii']['rawValuesRetained'] ?? true) === false
    && !str_contains((string)$maskedJson, '555-867-5309')
    && !str_contains((string)$maskedJson, 'student@example.org')
    && !str_contains((string)$maskedJson, 'SecretPass99')
    && !str_contains((string)$maskedJson, '482910')
    && !str_contains((string)$maskedJson, '4111-2222-3333-4444')
    && $piiRes['suggestedSeverity'] === 'HIGH'
    && $piiRes['uploadsFilesToAi'] === false
    && !empty($piiRes['childSafetyGuidance']),
    'P17.1 All 8 PII categories detected, masked without raw secret retention, and paired with non-alarming guidance'
);

// -----------------------------------------------------------
// 2. False-positive control on benign numbers & homework text
// -----------------------------------------------------------
$benignRes = $analyzer->analyzeText('Check math problem 123 on page 42 for the 2026 science quiz: 25 + 30 = 55.');
assertTrue(
    $benignRes['hasRiskIndicators'] === false && empty($benignRes['pii']['detectedTypes']),
    'P17.2 Ordinary homework/page/math numbers do not trigger PII false positives'
);

// -----------------------------------------------------------
// 3. Valid & unfamiliar URLs are NOT auto-declared malicious
// -----------------------------------------------------------
$validUrlRes = $analyzer->analyzeText('Study with https://www.khanacademy.org/math or https://unfamiliar-study-blog.example/notes');
assertTrue(
    ($validUrlRes['links']['urlCount'] ?? 0) === 2
    && empty($validUrlRes['links']['suspiciousUrls'])
    && $validUrlRes['hasRiskIndicators'] === false,
    'P17.3 Valid and unfamiliar legitimate URLs are not flagged malicious without concrete risk signals'
);

// -----------------------------------------------------------
// 4. Lookalike domains & Internationalized Domain (IDN) handling
// -----------------------------------------------------------
$lookalikeRes = $analyzer->analyzeText('Log in at https://paypa1.com/verify or https://g00gle.com/signin');
$idnNorm = $analyzer->normalizeDomain('xn--pypal-4ve.com');
$homoglyphCheck = $analyzer->checkLookalikeDomain('xn--gogle-1qa.com', 'gооgle.com'); // Cyrillic 'о'

assertTrue(
    count($lookalikeRes['links']['suspiciousUrls'] ?? []) === 2
    && $idnNorm['isIdn'] === true
    && $homoglyphCheck['isLookalike'] === true
    && $homoglyphCheck['matchedBrand'] === 'google',
    'P17.4 Lookalike domains and IDN/homoglyph spoofing detected cleanly'
);

// -----------------------------------------------------------
// 5. SSRF Protection & Safe Redirect Analysis
// -----------------------------------------------------------
$ssrfRes = $analyzer->analyzeText('Click http://127.0.0.1:8000/api or http://169.254.169.254/latest/meta-data or http://localhost/admin');
$redirectSsrf = $analyzer->inspectUrls(
    'Open https://tracker.example/go',
    null,
    static fn (string $u): array => ['https://hop1.example/x', 'http://10.0.0.5/internal']
);

assertTrue(
    count($ssrfRes['links']['suspiciousUrls'] ?? []) === 3
    && ($ssrfRes['links']['inspectedUrls'][0]['ssrfAllowed'] ?? true) === false
    && ($redirectSsrf['inspectedUrls'][0]['redirectAnalysis']['reason'] ?? '') === 'SSRF_BLOCKED_REDIRECT_HOP',
    'P17.5 SSRF protection blocks loopback, metadata IP, localhost, and private redirect hops'
);

// -----------------------------------------------------------
// 6. Configurable Reputation Adapter + ContextBuilder Redaction
// -----------------------------------------------------------
$mockRepProvider = new class implements UrlReputationProviderInterface {
    public function getProviderName(): string { return 'mock_reputation_feed'; }
    public function checkReputation(string $normalizedHost, string $url): array {
        if ($normalizedHost === 'bad-phish.example') {
            return ['verdict' => 'malicious', 'confidence' => 0.95, 'reason' => 'Matched test phishing blocklist'];
        }
        return ['verdict' => 'unknown', 'confidence' => 0.0, 'reason' => 'Not listed'];
    }
};
$repRes = $analyzer->analyzeText('Visit https://bad-phish.example/login now', $mockRepProvider);

$ctxMsgId = 'msg_p17_' . bin2hex(random_bytes(4));
$pdo->prepare("
    INSERT INTO `messages` (`id`, `chat_id`, `sender_id`, `sender_name`, `receiver_id`, `receiver_name`, `text`, `delivery_status`)
    VALUES (?, 'chat-aadi-deepraj', 'usr_student_aadi', 'Aadi', 'usr_student_deepraj', 'Deepraj', 'My password is TopSecret42 and location 37.7749, -122.4194', 'sent')
")->execute([$ctxMsgId]);
try {
    $ctx = (new ContextBuilderService())->buildMessageAnalysisRequest($pdo, $ctxMsgId, 'usr_student_aadi', 'message_safety', 4);
    $excerpt = (string)($ctx['messageRef']['excerpt'] ?? '');
    assertTrue(
        ($repRes['links']['hasMaliciousReputation'] ?? false) === true
        && $repRes['suggestedSeverity'] === 'HIGH'
        && str_contains($excerpt, '[redacted-secret]')
        && str_contains($excerpt, '[redacted-location]')
        && !str_contains($excerpt, 'TopSecret42')
        && !str_contains($excerpt, '37.7749'),
        'P17.6 Reputation adapter escalates malicious URLs and ContextBuilder redacts passwords & live coordinates'
    );
} finally {
    $pdo->prepare("DELETE FROM `messages` WHERE `id` = ?")->execute([$ctxMsgId]);
}

echo "\n-----------------------------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "-----------------------------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
