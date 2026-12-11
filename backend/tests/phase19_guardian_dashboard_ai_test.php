<?php
// backend/tests/phase19_guardian_dashboard_ai_test.php
// Automated Phase 19 Guardian Safety Dashboard, AI Summary Grounding & Notification Threshold Tests.
// Usage: php backend/tests/phase19_guardian_dashboard_ai_test.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/env.php';
loadSafeSphereEnv();
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/helpers/domain.php';
require_once dirname(__DIR__) . '/helpers/authorize.php';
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
require_once dirname(__DIR__) . '/helpers/safety/RiskScoringService.php';
require_once dirname(__DIR__) . '/helpers/safety/GuardianSummaryService.php';
require_once dirname(__DIR__) . '/helpers/safety/ContextBuilderService.php';
require_once dirname(__DIR__) . '/helpers/safety/AnalysisResultNormalizer.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyEventService.php';
require_once dirname(__DIR__) . '/helpers/safety/AnalysisQueueService.php';
require_once dirname(__DIR__) . '/helpers/safety/MessageAnalysisService.php';

$baseUrl = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:8000/api', '/');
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

function httpJson(string $method, string $url, ?array $body = null, array $headers = []): array {
    $ch = curl_init($url);
    $hdrs = $headers;
    if ($body !== null) {
        $hdrs[] = 'Content-Type: application/json';
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $hdrs,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'json' => is_string($raw) ? json_decode($raw, true) : null];
}

echo "=================================================================\n";
echo "SafeSphere Phase 19 Guardian Safety Dashboard & Summary Tests\n";
echo "=================================================================\n\n";

$summaryService = new GuardianSummaryService();
$ruleEngine = new SafetyRuleEngine();

// -----------------------------------------------------------
// 1. Empty state safetySummary
// -----------------------------------------------------------
$emptyOverview = $summaryService->buildGuardianSafetyOverview($pdo, [], 0, 0, 0);
assertTrue(
    $emptyOverview['overallSafetyStatus'] === 'ALL_CLEAR'
    && $emptyOverview['eventsRequiringReviewCount'] === 0
    && $emptyOverview['resolvedEventsCount'] === 0
    && empty($emptyOverview['riskCategories'])
    && !array_key_exists('childSafetyScore', $emptyOverview),
    'P19.1 Empty state returns ALL_CLEAR summary with zero counts and no single numerical safety score'
);

// -----------------------------------------------------------
// 2. Notification threshold (suppress LOW) & throttling
// -----------------------------------------------------------
$lowNotif = $ruleEngine->decideGuardianNotification(
    ['risk_detected' => true, 'severity' => 'LOW', 'confidence' => 0.90],
    ['effectiveSeverity' => 'LOW'],
    ['createEvent' => true, 'eventSeverity' => 'low'],
    ['minNotificationSeverity' => 'medium']
);
$highNotif = $ruleEngine->decideGuardianNotification(
    ['risk_detected' => true, 'severity' => 'HIGH', 'confidence' => 0.90],
    ['effectiveSeverity' => 'HIGH'],
    ['createEvent' => true, 'eventSeverity' => 'high'],
    ['minNotificationSeverity' => 'medium']
);
assertTrue(
    $lowNotif['notifyGuardian'] === false && $lowNotif['reason'] === 'BELOW_GUARDIAN_NOTIFICATION_THRESHOLD'
    && $highNotif['notifyGuardian'] === true && $highNotif['priority'] === 'high',
    'P19.2 Notification policy suppresses LOW alerts and prioritizes HIGH alerts'
);

// -----------------------------------------------------------
// 3. Guardian isolation, Overview fields, AI summary grounding & hallucination rejection
// -----------------------------------------------------------
$evId = 'ev_p19_' . bin2hex(random_bytes(5));
$msgIdRef = 'msg_p19_ref_' . bin2hex(random_bytes(3));
try {
    $pdo->prepare("
        INSERT INTO `safety_events`
        (`id`, `child_id`, `type`, `title`, `category`, `detail`, `severity`, `risk_score`, `risk_band`, `confidence_score`,
         `status`, `review_workflow_status`, `signals`, `evidence_references`, `recommended_action`, `source_type`)
        VALUES (?, 'usr_student_aadi', 'analysis_alert', 'Secrecy Manipulation Advisory', 'Secrecy Manipulation',
                'Possible secrecy cues detected; human review required.', 'high', 72, 'high', 0.88,
                'open', 'new', ?, ?, 'Review in Guardian Safety Queue.', 'analysis_result')
    ")->execute([$evId, json_encode(['Secrecy cue']), json_encode([$msgIdRef])]);

    $g1Login = httpJson('POST', "{$baseUrl}/login.php", ['role' => 'guardian', 'username' => 'parent1', 'password' => 'Parent1@123']);
    $g2Login = httpJson('POST', "{$baseUrl}/login.php", ['role' => 'guardian', 'username' => 'parent2', 'password' => 'Parent2@123']);
    $g1Token = (string)($g1Login['json']['data']['token'] ?? '');
    $g1UserId = (string)($g1Login['json']['data']['user']['id'] ?? '');
    $g2Token = (string)($g2Login['json']['data']['token'] ?? '');

    // Overview includes safetySummary with riskCategories & review counts
    $ovRes = httpJson('GET', "{$baseUrl}/get_guardian_overview.php?child_id=usr_student_aadi", null, ["Authorization: Bearer {$g1Token}"]);
    $ss = $ovRes['json']['data']['safetySummary'] ?? null;

    // Cross-guardian isolation on summarize_safety_event.php
    $g2SummaryRes = httpJson('POST', "{$baseUrl}/summarize_safety_event.php", ['eventId' => $evId], ["Authorization: Bearer {$g2Token}"]);

    // Disabled-by-default summary via API for parent1
    $g1SummaryDisabled = httpJson('POST', "{$baseUrl}/summarize_safety_event.php", ['eventId' => $evId], ["Authorization: Bearer {$g1Token}"]);

    if ($g1Token !== '') httpJson('POST', "{$baseUrl}/logout.php", [], ["Authorization: Bearer {$g1Token}"]);
    if ($g2Token !== '') httpJson('POST', "{$baseUrl}/logout.php", [], ["Authorization: Bearer {$g2Token}"]);

    assertTrue(
        $ovRes['status'] === 200
        && is_array($ss)
        && ($ss['overallSafetyStatus'] ?? '') === 'ATTENTION_NEEDED'
        && ($ss['eventsRequiringReviewCount'] ?? 0) >= 1
        && !empty($ss['riskCategories'])
        && $g2SummaryRes['status'] === 403
        && $g1SummaryDisabled['status'] === 200
        && ($g1SummaryDisabled['json']['data']['aiGenerated'] ?? true) === false,
        'P19.3 Overview returns safetySummary, blocks cross-guardian summary (403), and discloses disabled AI honestly'
    );

    // Mocked DeepSeek valid summary (evidence-grounded)
    $validAiSummary = $summaryService->summarizeEvent(
        $pdo,
        $evId,
        $g1UserId,
        static function () use ($evId, $msgIdRef): array {
            return [
                'status' => 200,
                'errno' => 0,
                'error' => '',
                'body' => json_encode([
                    'model' => 'deepseek-flash',
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'summary' => 'Event flagged potential secrecy manipulation cues for guardian review without exposing private transcripts.',
                                'confirmed_facts' => ["Event {$evId} was logged with high severity."],
                                'possible_concerns' => ['Possible secrecy manipulation indicator requires human review.'],
                                'referenced_event_id' => $evId,
                                'grounded_evidence_refs' => [$msgIdRef],
                                'ai_disclosed' => true,
                            ]),
                        ],
                    ]],
                ]),
            ];
        },
        ['enabled' => true, 'mode' => 'provider', 'provider' => 'deepseek', 'apiKey' => 'sk-test-p19']
    );

    // Mocked DeepSeek hallucinated message ID MUST be rejected
    $hallucinationRejected = false;
    try {
        $summaryService->summarizeEvent(
            $pdo,
            $evId,
            $g1UserId,
            static function () use ($evId): array {
                return [
                    'status' => 200,
                    'errno' => 0,
                    'error' => '',
                    'body' => json_encode([
                        'model' => 'deepseek-flash',
                        'choices' => [[
                            'message' => [
                                'content' => json_encode([
                                    'summary' => 'Invented summary citing fake message.',
                                    'confirmed_facts' => ['Fact'],
                                    'possible_concerns' => ['Concern'],
                                    'referenced_event_id' => $evId,
                                    'grounded_evidence_refs' => ['msg_hallucinated_999'],
                                    'ai_disclosed' => true,
                                ]),
                            ],
                        ]],
                    ]),
                ];
            },
            ['enabled' => true, 'mode' => 'provider', 'provider' => 'deepseek', 'apiKey' => 'sk-test-p19']
        );
    } catch (InvalidArgumentException $e) {
        $hallucinationRejected = str_contains($e->getMessage(), 'INVALID_SUMMARY_OUTPUT');
    }

    assertTrue(
        $validAiSummary['aiGenerated'] === true
        && $validAiSummary['referencedEventId'] === $evId
        && in_array($msgIdRef, $validAiSummary['groundedEvidenceRefs'], true)
        && str_contains($validAiSummary['aiDisclosure'], 'AI-generated')
        && $hallucinationRejected,
        'P19.4 DeepSeek summary grounds to real evidence, discloses AI origin, and rejects hallucinated references'
    );
} finally {
    $pdo->prepare("DELETE FROM `safety_events` WHERE `id` = ?")->execute([$evId]);
}

echo "\n-----------------------------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "-----------------------------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
